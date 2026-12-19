<?php
/**
 * ObraSync - Datos de demostración del módulo Pedidos (SOLO para pruebas locales)
 *
 * Crea una obra, un proveedor con cuenta, un usuario por rol y tres órdenes de compra en distintos
 * momentos del flujo, usando el mismo servicio que la aplicación (quedan eventos, avisos y auditoría).
 * Es seguro re-ejecutarlo: si la obra de demostración ya existe, no hace nada.
 *
 *   docker exec sgr_base_app php /var/www/html/scripts/seed_pedidos_demo.php
 *
 * Todos los usuarios usan la contraseña indicada abajo. No usar en producción.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register();

use App\Core\Database;
use App\Services\PedidosService;

$_SESSION = [];
const CLAVE = 'Demo#12345';
const OBRA = 'Torre Norte (demo)';

$db = Database::getInstance();
if ($db->exists('prc.Obras', 'Nombre = :n', [':n' => OBRA])) {
    echo "La demostración ya existe. Nada que hacer.\n";
    exit(0);
}

$roles = [
    'Comprador' => 'E1EEBC99-9C0B-4EF8-BB6D-6BB9BD380A55', 'Aprobador' => 'E2EEBC99-9C0B-4EF8-BB6D-6BB9BD380A56',
    'Repartidor' => 'E3EEBC99-9C0B-4EF8-BB6D-6BB9BD380A57', 'Recepcionista' => 'E4EEBC99-9C0B-4EF8-BB6D-6BB9BD380A58',
    'Proveedor' => 'D0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A44',
];
$usuarios = [
    'comprador'  => ['comprador@demo.cl', 'Carla', 'Compras', 'Comprador'],
    'aprobador'  => ['aprobador@demo.cl', 'Andrés', 'Aprobador', 'Aprobador'],
    'proveedor'  => ['proveedor@demo.cl', 'Pablo', 'Proveedor', 'Proveedor'],
    'repartidor' => ['repartidor@demo.cl', 'Rodrigo', 'Reparto', 'Repartidor'],
    'recepcion'  => ['recepcion@demo.cl', 'Rosa', 'Recepción', 'Recepcionista'],
];

$ids = [];
$hash = password_hash(CLAVE, PASSWORD_BCRYPT, ['cost' => 10]);
foreach ($usuarios as $k => [$email, $nom, $ape, $rol]) {
    $existe = $db->fetchColumn('SELECT CONVERT(varchar(36), IdUsuario) FROM sis.Usuarios WHERE Email = :e', [':e' => $email]);
    if ($existe) {
        $ids[$k] = $existe;
        continue;
    }
    $id = $db->fetchColumn('SELECT CONVERT(varchar(36), NEWID())');
    $db->query('INSERT INTO sis.Usuarios (IdUsuario, Email, PasswordHash, RequiereCambioPassword) VALUES (:i, :e, :h, 0)', [':i' => $id, ':e' => $email, ':h' => $hash]);
    $db->query('INSERT INTO sis.UsuariosPerfiles (IdUsuario, Nombres, Apellidos) VALUES (:i, :n, :a)', [':i' => $id, ':n' => $nom, ':a' => $ape]);
    $db->query('INSERT INTO sis.UsuariosRoles (IdUsuario, IdRol) VALUES (:i, :r)', [':i' => $id, ':r' => $roles[$rol]]);
    $ids[$k] = $id;
}

$contacto = (int) $db->insert('prc.Contactos', [
    'Nombre' => 'Pablo Proveedor', 'Organizacion' => 'Ferretería Demo Ltda.', 'Email' => 'proveedor@demo.cl',
    'IdUsuario' => $ids['proveedor'], 'UsuarioCreacion' => 'demo',
]);

$svc = new PedidosService();
$ctx = fn(string $k) => $svc->contexto($ids[$k]);
$obra = $svc->crearObra($ctx('comprador'), ['nombre' => OBRA, 'direccion' => 'Av. Providencia 1234, Santiago'])['id'];
$en = fn(float $h) => (new DateTimeImmutable('now', new DateTimeZone('America/Santiago')))->modify(sprintf('%+d minutes', (int) ($h * 60)))->format('c');

$crear = function (float $desde, float $hasta, array $items) use ($svc, $ctx, $obra, $contacto, $en): int {
    return $svc->crear($ctx('comprador'), [
        'idObra' => $obra, 'idProveedor' => $contacto, 'ventanaDesde' => $en($desde), 'ventanaHasta' => $en($hasta),
        'responsableRecepcion' => 'Marcela Soto (jefa de bodega)', 'plazoPagoDias' => 30, 'items' => $items,
    ])['id'];
};
$paso = function (string $k, int $id, string $estado, array $extra = []) use ($svc, $ctx): void {
    $svc->transicionar($ctx($k), $id, ['estadoNuevo' => $estado] + $extra);
};

$items1 = [
    ['sku' => 'CEM-25', 'descripcion' => 'Cemento Polpaico 25 kg', 'cantidad' => 40],
    ['sku' => 'FIE-10', 'descripcion' => 'Fierro estriado 10 mm x 12 m', 'cantidad' => 120],
    ['sku' => 'MAL-ACMA', 'descripcion' => 'Malla ACMA C-92', 'cantidad' => 15],
];

// OC 1: ya viajando; le toca al Repartidor entregarla y luego a la Recepcionista recibirla
$a = $crear(3, 7, $items1);
$paso('comprador', $a, 'PENDIENTE_APROBACION');
$paso('aprobador', $a, 'APROBADA');
$paso('proveedor', $a, 'EN_REVISION_ORIGEN');
$paso('proveedor', $a, 'EN_PREPARACION', ['items' => [
    ['sku' => 'CEM-25', 'cantidadDespachada' => 40], ['sku' => 'FIE-10', 'cantidadDespachada' => 120], ['sku' => 'MAL-ACMA', 'cantidadDespachada' => 15]]]);
$paso('proveedor', $a, 'EMPACADO');
$paso('proveedor', $a, 'LISTO_PARA_RETIRO');
$paso('proveedor', $a, 'ENTREGADO_A_TRANSPORTISTA', ['idRepartidor' => $ids['repartidor'], 'evidencia' => ['numeroGuia' => 'GD-48210']]);
$paso('repartidor', $a, 'EN_RUTA', ['fechaEstimadaEntrega' => $en(5)]);

// OC 2: pendiente de aprobación (le toca al Aprobador)
$b = $crear(30, 34, [['sku' => 'LAD-FISC', 'descripcion' => 'Ladrillo fiscal', 'cantidad' => 2000], ['sku' => 'ARE-M3', 'descripcion' => 'Arena gruesa (m3)', 'cantidad' => 12]]);
$paso('comprador', $b, 'PENDIENTE_APROBACION');

// OC 3: aprobada y a pocas horas de su ventana sin despachar → "en riesgo" (le toca al Proveedor)
$c = $crear(4, 8, [['sku' => 'TUB-PVC110', 'descripcion' => 'Tubo PVC 110 mm', 'cantidad' => 60]]);
$paso('comprador', $c, 'PENDIENTE_APROBACION');
$paso('aprobador', $c, 'APROBADA');

echo "Demostración creada.\n\n";
echo "Usuarios (clave " . CLAVE . "):\n";
foreach ($usuarios as [$email, , , $rol]) {
    printf("  %-22s %s\n", $email, $rol);
}
echo "\nÓrdenes: OC en ruta (Repartidor/Recepcionista), OC por aprobar (Aprobador), OC en riesgo por despachar (Proveedor).\n";
