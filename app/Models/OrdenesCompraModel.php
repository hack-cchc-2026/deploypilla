<?php
/**
 * ObraSync - Modelo del módulo Órdenes de compra (schema prc)
 *
 * Solo lectura: proyecta prc.OrdenesCompra con su obra, proveedor y emisor
 * para renderizar el documento imprimible (estándar mínimo CChC-Gemines 2026, cap. 19).
 * La visibilidad por fila la verifica PedidosService (misma regla que el módulo Pedidos).
 */

namespace App\Models;

use App\Core\Database;

class OrdenesCompraModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Datos del documento: cabecera de la OC + obra (con dirección), proveedor
     * (organización, contacto, email, teléfono, RUT, dirección), emisor y,
     * si la fila es un retiro, el número de la OC padre, el transportista
     * informado y el repartidor asignado.
     */
    public function documento(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT oc.IdOrdenCompra, oc.NumeroOC, oc.EstadoActual, oc.FechaCreacion,
                    oc.VentanaDesde, oc.VentanaHasta, oc.ResponsableRecepcion, oc.PlazoPagoDias,
                    oc.Observaciones, oc.Tipo, oc.Transportista, pa.NumeroOC AS NumeroPadre,
                    oc.IdEmisor, oc.IdProveedor, oc.IdRepartidor,
                    o.Nombre AS ObraNombre, o.Direccion AS ObraDireccion,
                    ct.Organizacion AS ProveedorNombre, ct.Nombre AS ProveedorContacto,
                    ct.Email AS ProveedorEmail, ct.Telefono AS ProveedorTelefono,
                    ct.Rut AS ProveedorRut, ct.Direccion AS ProveedorDireccion,
                    e.Email AS EmisorEmail,
                    LTRIM(RTRIM(ISNULL(ep.Nombres, N\'\') + N\' \' + ISNULL(ep.Apellidos, N\'\'))) AS EmisorNombre,
                    rp.Email AS RepartidorEmail,
                    LTRIM(RTRIM(ISNULL(rpp.Nombres, N\'\') + N\' \' + ISNULL(rpp.Apellidos, N\'\'))) AS RepartidorNombre
             FROM prc.OrdenesCompra oc
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             LEFT JOIN prc.OrdenesCompra pa ON pa.IdOrdenCompra = oc.IdOrdenCompraPadre
             LEFT JOIN sis.Usuarios e ON e.IdUsuario = oc.IdEmisor
             LEFT JOIN sis.UsuariosPerfiles ep ON ep.IdUsuario = oc.IdEmisor AND ep.Activo = 1
             LEFT JOIN sis.Usuarios rp ON rp.IdUsuario = oc.IdRepartidor
             LEFT JOIN sis.UsuariosPerfiles rpp ON rpp.IdUsuario = oc.IdRepartidor AND rpp.Activo = 1
             WHERE oc.IdOrdenCompra = :id AND oc.Activo = 1',
            [':id' => $id]
        );
    }
}
