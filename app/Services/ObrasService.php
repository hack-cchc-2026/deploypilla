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
use App\Models\PedidosModel;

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
    // CALENDARIO DE RECEPCIONES (reservas por obra, sin choques)
    // ========================================================

    private const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    private const TZ = 'America/Santiago';

    private static function aFecha(mixed $v): \DateTimeImmutable
    {
        return (new \DateTimeImmutable((string) $v))->setTimezone(new \DateTimeZone(self::TZ));
    }

    /** "lunes 21 de diciembre" */
    public static function diaHumano(\DateTimeInterface $d): string
    {
        return self::DIAS[(int) $d->format('N')] . ' ' . $d->format('j') . ' de ' . self::MESES[(int) $d->format('n') - 1];
    }

    public function capacidadDe(int $idObra): ?int
    {
        $o = $this->model->ficha($idObra);
        return $o && $o['CapacidadRecepcion'] !== null ? (int) $o['CapacidadRecepcion'] : null;
    }

    /** Máximo de recepciones simultáneas dentro de [desde, hasta) dadas estas reservas. */
    private static function maxSimultaneas(array $reservas, \DateTimeImmutable $desde, \DateTimeImmutable $hasta): int
    {
        $rangos = array_map(fn($r) => [self::aFecha($r['VentanaDesde']), self::aFecha($r['VentanaHasta'])], $reservas);
        $puntos = [$desde];
        foreach ($rangos as [$i, $f]) {
            if ($i > $desde && $i < $hasta) {
                $puntos[] = $i;
            }
        }
        $max = 0;
        foreach ($puntos as $t) {
            $n = 0;
            foreach ($rangos as [$i, $f]) {
                if ($i <= $t && $f > $t) {
                    $n++;
                }
            }
            $max = max($max, $n);
        }
        return $max;
    }

    /** ¿Cabe una recepción en [desde, hasta) sin superar la capacidad de la obra? */
    private function hayLugar(int $idObra, int $capacidad, \DateTimeImmutable $desde, \DateTimeImmutable $hasta, ?int $exceptoOc, ?array &$reservas = null): bool
    {
        $reservas = $this->model->reservas($idObra, $desde->format('c'), $hasta->format('c'), $exceptoOc);
        return self::maxSimultaneas($reservas, $desde, $hasta) < $capacidad;
    }

    /** Próximo espacio libre de la misma duración, dentro de los horarios de la obra (08:00–18:00 si no define). */
    public function proponerHueco(int $idObra, \DateTimeImmutable $desde, \DateTimeImmutable $hasta, ?int $exceptoOc = null): ?array
    {
        $capacidad = $this->capacidadDe($idObra);
        if ($capacidad === null) {
            return null;
        }
        $dur = $hasta->getTimestamp() - $desde->getTimestamp();
        $ventanas = $this->ventanasDe($idObra) ?: array_map(fn($d) => ['DiaSemana' => $d, 'HoraDesde' => '08:00', 'HoraHasta' => '18:00'], range(1, 7));
        $ahora = new \DateTimeImmutable('now', new \DateTimeZone(self::TZ));
        for ($off = 0; $off <= 14; $off++) {
            $dia = $desde->setTime(0, 0)->modify("+{$off} days");
            foreach ($ventanas as $v) {
                if ($v['DiaSemana'] !== (int) $dia->format('N')) {
                    continue;
                }
                [$hi, $mi] = array_map('intval', explode(':', $v['HoraDesde']));
                [$hf, $mf] = array_map('intval', explode(':', $v['HoraHasta']));
                $fin = $dia->setTime($hf, $mf);
                $s = max($dia->setTime($hi, $mi), $off === 0 ? $desde : $dia->setTime($hi, $mi), $ahora);
                for ($iter = 0; $iter < 40; $iter++) {
                    $e = $s->modify("+{$dur} seconds");
                    if ($e > $fin) {
                        break;
                    }
                    $res = [];
                    if ($this->hayLugar($idObra, $capacidad, $s, $e, $exceptoOc, $res)) {
                        return ['desde' => $s, 'hasta' => $e];
                    }
                    $fines = array_filter(array_map(fn($r) => self::aFecha($r['VentanaHasta']), $res), fn($f) => $f > $s);
                    if (!$fines) {
                        break;
                    }
                    $s = min($fines);
                }
            }
        }
        return null;
    }

    /**
     * La ventana pedida choca con otras recepciones de la obra (según su capacidad)? null si no hay choque o la obra no controla.
     * @return array{mensaje:string, conflictos:array, sugerencia:?array}|null
     */
    public function validarReserva(int $idObra, \DateTimeInterface $desde, \DateTimeInterface $hasta, ?int $exceptoOc = null): ?array
    {
        $capacidad = $this->capacidadDe($idObra);
        if ($capacidad === null) {
            return null;
        }
        $d = \DateTimeImmutable::createFromInterface($desde);
        $h = \DateTimeImmutable::createFromInterface($hasta);
        $res = [];
        if ($this->hayLugar($idObra, $capacidad, $d, $h, $exceptoOc, $res)) {
            return null;
        }
        $lista = array_map(function ($r) {
            $i = self::aFecha($r['VentanaDesde']);
            $f = self::aFecha($r['VentanaHasta']);
            return $r['NumeroOC'] . ' (' . self::diaHumano($i) . ' ' . $i->format('H:i') . '–' . $f->format('H:i') . ', ' . $r['Proveedor'] . ')';
        }, $res);
        $sug = $this->proponerHueco($idObra, $d, $h, $exceptoOc);
        $msg = 'Esa ventana choca con otra recepción de la obra (recibe ' . ($capacidad === 1 ? 'una a la vez' : "{$capacidad} a la vez") . '): ' . implode('; ', $lista) . '.';
        $msg .= $sug
            ? ' Próximo espacio libre: ' . self::diaHumano($sug['desde']) . ' de ' . $sug['desde']->format('H:i') . ' a ' . $sug['hasta']->format('H:i') . '.'
            : ' No encontré espacio libre en los próximos 14 días.';
        return ['mensaje' => $msg, 'conflictos' => $res, 'sugerencia' => $sug];
    }

    /**
     * Comprobación definitiva dentro de la transacción: bloquea la obra (serializa a quienes reservan a la vez) y
     * vuelve a validar el choque. @throws PedidosException 409 si alguien tomó el espacio en el intertanto
     */
    public function exigirLibre(int $idObra, string $desdeIso, string $hastaIso, ?int $exceptoOc = null): void
    {
        if ($this->capacidadDe($idObra) === null) {
            return;
        }
        $this->model->bloquear($idObra);
        $r = $this->validarReserva($idObra, new \DateTimeImmutable($desdeIso), new \DateTimeImmutable($hastaIso), $exceptoOc);
        if ($r !== null) {
            throw new PedidosException($r['mensaje'], 409, ['ventanaEntrega' => $r['mensaje']]);
        }
    }

    /** Vista semanal: horarios de recepción y reservas. $semana = cualquier día de la semana (YYYY-MM-DD). */
    public function calendario(array $ctx, int $id, ?string $semana, ?int $exceptoOc = null): array
    {
        $this->exigirPermiso($ctx);
        $o = $this->model->ficha($id);
        if (!$o) {
            throw new PedidosException('Obra no encontrada.', 404);
        }
        try {
            $base = ($semana !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana))
                ? new \DateTimeImmutable($semana, new \DateTimeZone(self::TZ)) : new \DateTimeImmutable('now', new \DateTimeZone(self::TZ));
        } catch (\Throwable) {
            throw new PedidosException('Fecha inválida.', 422);
        }
        $lunes = $base->modify('monday this week')->setTime(0, 0);
        $fin = $lunes->modify('+7 days');
        $reservas = $this->model->reservas($id, $lunes->format('c'), $fin->format('c'), $exceptoOc);
        return [
            'obra' => ['id' => (int) $o['IdObra'], 'nombre' => $o['Nombre'], 'capacidad' => $o['CapacidadRecepcion'] !== null ? (int) $o['CapacidadRecepcion'] : null],
            'semana' => ['inicio' => $lunes->format('Y-m-d'), 'fin' => $fin->modify('-1 day')->format('Y-m-d')],
            'ventanas' => array_map(fn($v) => ['dia' => $v['DiaSemana'], 'desde' => $v['HoraDesde'], 'hasta' => $v['HoraHasta']], $this->ventanasDe($id)),
            'reservas' => array_map(fn($r) => [
                'id' => (int) $r['IdOrdenCompra'], 'numeroOC' => $r['NumeroOC'], 'proveedor' => $r['Proveedor'],
                'estado' => PedidosService::etiquetaEstado($r['EstadoActual']),
                'desde' => self::aFecha($r['VentanaDesde'])->format('c'), 'hasta' => self::aFecha($r['VentanaHasta'])->format('c'),
            ], $reservas),
        ];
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

    /** @return array{nombre:?string, direccion:?string, capacidad:?int, ventanas:array, errores:string[], valida:bool} */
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
        $capacidad = null;
        $cap = $d['capacidad'] ?? null;
        if ($cap !== null && $cap !== '') {
            if (!is_numeric($cap) || (float) $cap != (int) $cap || (int) $cap < 1 || (int) $cap > 20) {
                $errores[] = 'La capacidad de recepción debe estar entre 1 y 20 recepciones a la vez (o sin control).';
            } else {
                $capacidad = (int) $cap;
            }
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
            'ventanas' => $ventanas, 'capacidad' => $capacidad,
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
            'capacidad' => $o['CapacidadRecepcion'] !== null ? (int) $o['CapacidadRecepcion'] : null,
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
            'idResponsableRecepcion' => $o['IdResponsableRecepcion'],
            'ventanas' => array_map(fn($v) => ['dia' => (int) $v['DiaSemana'], 'desde' => $v['HoraDesde'], 'hasta' => $v['HoraHasta']], $this->model->ventanas($id)),
            'ordenesActivas' => $this->model->ordenesActivas($id),
            'ordenes' => array_map(fn($x) => [
                'id' => (int) $x['IdOrdenCompra'], 'numeroOC' => $x['NumeroOC'], 'proveedor' => $x['Proveedor'],
                'estadoEtiqueta' => PedidosService::etiquetaEstado($x['EstadoActual']),
                'ventanaDesde' => PedidosService::iso($x['VentanaDesde']), 'ventanaHasta' => PedidosService::iso($x['VentanaHasta']),
            ], $this->model->ordenes($id)),
        ];
    }

    public function recepcionistas(array $ctx): array
    {
        $this->exigirPermiso($ctx);
        $usuarios = [];
        foreach ((new PedidosModel())->usuariosConRol('Recepcionista') as $u) {
            $usuarios[$u['IdUsuario']] = [
                'id' => $u['IdUsuario'], 'nombre' => $u['Nombre'] ?: $u['Email'], 'email' => $u['Email'],
            ];
        }
        return array_values($usuarios);
    }

    private function asignacion(array $ctx, array $d): array
    {
        // Omitir el campo conserva el valor histórico; null lo quita expresamente.
        if (!array_key_exists('idResponsableRecepcion', $d)) {
            if (!empty($d['responsable'])) {
                throw new PedidosException('Seleccione un recepcionista del listado.', 422);
            }
            return [];
        }
        $id = $d['idResponsableRecepcion'];
        if ($id === null) {
            return ['idResponsableRecepcion' => null, 'responsable' => null];
        }
        foreach ($this->recepcionistas($ctx) as $u) {
            if (is_string($id) && strcasecmp($id, $u['id']) === 0) {
                return ['idResponsableRecepcion' => $u['id'], 'responsable' => self::texto($u['nombre'], 150)];
            }
        }
        throw new PedidosException('El responsable debe ser un usuario activo con rol Recepcionista.', 422);
    }

    public function crear(array $ctx, array $d): array
    {
        $this->exigirPermiso($ctx);
        $v = $this->validar($d);
        if (!$v['valida']) {
            throw new PedidosException('No se pudo guardar la obra.', 422, $v['errores']);
        }
        $id = $this->model->db()->transaction(function () use ($v, $ctx, $d) {
            $id = $this->model->crear($v + $this->asignacion($ctx, $d), $ctx['idUsuario']);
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
        $this->model->db()->transaction(function () use ($id, $v, $ctx, $d) {
            $this->model->actualizar($id, $v + $this->asignacion($ctx, $d));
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
