<?php
/**
 * ObraSync - Obras y sus ventanas de entrega
 *
 * Una obra tiene una dirección, un responsable de recepción habitual y, opcionalmente, horarios semanales de
 * recepción ("ventanas de entrega"). Si la obra tiene horarios, toda orden de compra debe pedir una ventana
 * que quepa dentro de uno de ellos; si no tiene, no se restringe nada. Esa regla vive aquí y la usan Pedidos
 * (al validar una orden) y el orquestador (para preguntar lo correcto antes de ingresarla).
 */

namespace App\Services;

use App\Core\Audit;
use App\Models\ObrasModel;

class ObrasService
{
    private const DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
    private const MAX_VENTANAS = 40;

    private ObrasModel $model;

    public function __construct(?ObrasModel $model = null)
    {
        $this->model = $model ?? new ObrasModel();
    }

    public function puedeAdministrar(array $ctx): bool
    {
        return $ctx['esAdmin'] || in_array('EMISOR', $ctx['actores'], true);
    }

    private function exigirPermiso(array $ctx): void
    {
        if (!$this->puedeAdministrar($ctx)) {
            throw new PedidosException('No tiene permiso para administrar obras.', 403);
        }
    }

    // ========================================================
    // REGLA DE VENTANAS (compartida con Pedidos y el orquestador)
    // ========================================================

    /** @return array<int, array{DiaSemana:int, HoraDesde:string, HoraHasta:string}> */
    public function ventanasDe(int $idObra): array
    {
        return array_map(fn($v) => ['DiaSemana' => (int) $v['DiaSemana'], 'HoraDesde' => $v['HoraDesde'], 'HoraHasta' => $v['HoraHasta']], $this->model->ventanas($idObra));
    }

    /** "lunes a viernes 08:00–13:00" no se resume: se lista por día. Ej.: "lunes 08:00–13:00 y 14:00–17:00; martes 08:00–13:00". */
    public static function describirHorarios(array $ventanas): string
    {
        $porDia = [];
        foreach ($ventanas as $v) {
            $porDia[(int) $v['DiaSemana']][] = $v['HoraDesde'] . '–' . $v['HoraHasta'];
        }
        ksort($porDia);
        $partes = [];
        foreach ($porDia as $d => $rangos) {
            $partes[] = self::DIAS[$d] . ' ' . implode(' y ', $rangos);
        }
        return implode('; ', $partes);
    }

    /** null si la obra no tiene horarios o la ventana cabe; si no, el motivo con los horarios válidos. */
    public function validarVentana(int $idObra, \DateTimeInterface $desde, \DateTimeInterface $hasta): ?string
    {
        $ventanas = $this->ventanasDe($idObra);
        if (!$ventanas) {
            return null;
        }
        $horarios = self::describirHorarios($ventanas);
        if ($desde->format('Y-m-d') !== $hasta->format('Y-m-d')) {
            return "La ventana de entrega debe empezar y terminar el mismo día. Horarios de recepción de la obra: {$horarios}.";
        }
        $dia = (int) $desde->format('N');
        $d = $desde->format('H:i');
        $h = $hasta->format('H:i');
        foreach ($ventanas as $v) {
            if ($v['DiaSemana'] === $dia && $v['HoraDesde'] <= $d && $h <= $v['HoraHasta']) {
                return null;
            }
        }
        return "La ventana de entrega no está dentro de los horarios de recepción de la obra: {$horarios}.";
    }

    // ========================================================
    // VALIDACIÓN
    // ========================================================

    private static function texto(mixed $v, int $max): ?string
    {
        if (!is_string($v)) {
            return null;
        }
        $t = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '');
        return $t === '' ? null : mb_substr($t, 0, $max);
    }

    /** @return array{nombre:?string, direccion:?string, responsable:?string, ventanas:array, errores:string[], valida:bool} */
    public function validar(array $d, ?int $exceptoId = null): array
    {
        $errores = [];
        $nombre = self::texto($d['nombre'] ?? null, 150);
        if ($nombre === null || mb_strlen($nombre) < 2) {
            $errores[] = 'El nombre de la obra es obligatorio (mínimo 2 caracteres).';
        } elseif ($this->model->nombreEnUso($nombre, $exceptoId)) {
            $errores[] = 'Ya existe una obra con ese nombre.';
        }

        $ventanas = [];
        $crudas = is_array($d['ventanas'] ?? null) ? $d['ventanas'] : [];
        if (count($crudas) > self::MAX_VENTANAS) {
            $errores[] = 'Demasiados horarios (máximo ' . self::MAX_VENTANAS . ').';
            $crudas = array_slice($crudas, 0, self::MAX_VENTANAS);
        }
        foreach ($crudas as $i => $v) {
            $n = $i + 1;
            $dia = is_array($v) && isset($v['dia']) && is_numeric($v['dia']) ? (int) $v['dia'] : 0;
            $desde = is_array($v) && is_string($v['desde'] ?? null) ? substr(trim($v['desde']), 0, 5) : '';
            $hasta = is_array($v) && is_string($v['hasta'] ?? null) ? substr(trim($v['hasta']), 0, 5) : '';
            $hora = '/^([01]\d|2[0-3]):[0-5]\d$/';
            if ($dia < 1 || $dia > 7 || !preg_match($hora, $desde) || !preg_match($hora, $hasta)) {
                $errores[] = "Horario {$n}: indique día y horas válidas (HH:MM).";
                continue;
            }
            if ($desde >= $hasta) {
                $errores[] = "Horario {$n}: la hora de término debe ser posterior a la de inicio.";
                continue;
            }
            $ventanas[] = ['dia' => $dia, 'desde' => $desde, 'hasta' => $hasta];
        }
        usort($ventanas, fn($a, $b) => [$a['dia'], $a['desde']] <=> [$b['dia'], $b['desde']]);
        for ($i = 1; $i < count($ventanas); $i++) {
            $a = $ventanas[$i - 1];
            $b = $ventanas[$i];
            if ($a['dia'] === $b['dia'] && $b['desde'] < $a['hasta']) {
                $errores[] = 'Hay horarios que se solapan el ' . self::DIAS[$a['dia']] . ' (' . $a['desde'] . '–' . $a['hasta'] . ' y ' . $b['desde'] . '–' . $b['hasta'] . ').';
                break;
            }
        }

        return [
            'nombre' => $nombre, 'direccion' => self::texto($d['direccion'] ?? null, 250),
            'responsable' => self::texto($d['responsable'] ?? null, 150), 'ventanas' => $ventanas,
            'errores' => $errores, 'valida' => !$errores,
        ];
    }

    // ========================================================
    // CRUD
    // ========================================================

    private static function vista(array $o): array
    {
        return [
            'id' => (int) $o['IdObra'], 'nombre' => $o['Nombre'], 'direccion' => $o['Direccion'],
            'responsable' => $o['ResponsableRecepcion'], 'creado' => PedidosService::iso($o['FechaCreacion']),
        ];
    }

    public function listar(array $ctx, ?string $texto): array
    {
        $this->exigirPermiso($ctx);
        $texto = $texto !== null ? mb_substr(trim($texto), 0, 60) : null;
        $porObra = $this->model->ventanasPorObra();
        $filas = array_map(function ($o) use ($porObra) {
            $v = $porObra[(int) $o['IdObra']] ?? [];
            return self::vista($o) + [
                'horarios' => self::describirHorarios($v), 'cantidadHorarios' => (int) $o['Horarios'],
                'ordenesTotal' => (int) $o['OrdenesTotal'], 'ordenesActivas' => (int) $o['OrdenesActivas'],
            ];
        }, $this->model->listar($texto));
        return ['obras' => $filas, 'total' => count($filas)];
    }

    public function detalle(array $ctx, int $id): array
    {
        $this->exigirPermiso($ctx);
        $o = $this->model->ficha($id);
        if (!$o) {
            throw new PedidosException('Obra no encontrada.', 404);
        }
        return self::vista($o) + [
            'ventanas' => array_map(fn($v) => ['dia' => (int) $v['DiaSemana'], 'desde' => $v['HoraDesde'], 'hasta' => $v['HoraHasta']], $this->model->ventanas($id)),
            'ordenesActivas' => $this->model->ordenesActivas($id),
            'ordenes' => array_map(fn($x) => [
                'id' => (int) $x['IdOrdenCompra'], 'numeroOC' => $x['NumeroOC'], 'proveedor' => $x['Proveedor'],
                'estadoEtiqueta' => PedidosService::etiquetaEstado($x['EstadoActual']),
                'ventanaDesde' => PedidosService::iso($x['VentanaDesde']), 'ventanaHasta' => PedidosService::iso($x['VentanaHasta']),
            ], $this->model->ordenes($id)),
        ];
    }

    public function crear(array $ctx, array $d): array
    {
        $this->exigirPermiso($ctx);
        $v = $this->validar($d);
        if (!$v['valida']) {
            throw new PedidosException('No se pudo guardar la obra.', 422, $v['errores']);
        }
        $id = $this->model->db()->transaction(function () use ($v, $ctx) {
            $id = $this->model->crear($v, $ctx['idUsuario']);
            $this->model->reemplazarVentanas($id, $v['ventanas'], $ctx['idUsuario']);
            return $id;
        });
        Audit::log('OBRA_CREADA', 'Obra', (string) $id, ['nombre' => $v['nombre'], 'horarios' => count($v['ventanas'])], null, $ctx['idUsuario']);
        return ['id' => $id, 'nombre' => $v['nombre']];
    }

    public function actualizar(array $ctx, int $id, array $d): array
    {
        $this->exigirPermiso($ctx);
        if (!$this->model->ficha($id)) {
            throw new PedidosException('Obra no encontrada.', 404);
        }
        $v = $this->validar($d, $id);
        if (!$v['valida']) {
            throw new PedidosException('No se pudo guardar la obra.', 422, $v['errores']);
        }
        $this->model->db()->transaction(function () use ($id, $v, $ctx) {
            $this->model->actualizar($id, $v);
            $this->model->reemplazarVentanas($id, $v['ventanas'], $ctx['idUsuario']);
        });
        Audit::log('OBRA_EDITADA', 'Obra', (string) $id, ['nombre' => $v['nombre'], 'horarios' => count($v['ventanas'])], null, $ctx['idUsuario']);
        return ['id' => $id];
    }

    public function baja(array $ctx, int $id): array
    {
        $this->exigirPermiso($ctx);
        $o = $this->model->ficha($id);
        if (!$o) {
            throw new PedidosException('Obra no encontrada.', 404);
        }
        $activas = $this->model->ordenesActivas($id);
        if ($activas > 0) {
            throw new PedidosException("No se puede dar de baja: tiene {$activas} orden(es) en curso. Ciérrelas primero.", 409);
        }
        $this->model->baja($id);
        Audit::log('OBRA_BAJA', 'Obra', (string) $id, ['nombre' => $o['Nombre']], null, $ctx['idUsuario']);
        return ['id' => $id];
    }
}
