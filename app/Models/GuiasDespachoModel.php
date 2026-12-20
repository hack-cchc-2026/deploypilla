<?php
/**
 * ObraSync - Modelo del módulo Guías de despacho (schema prc)
 *
 * Solo lectura: proyecta prc.DocumentosCorreo (Tipo='GUIA') con su OC/retiro
 * asociado, proveedor, obra y el correo de origen. El texto extraído del PDF
 * se enlaza desde CorreosAI.Datos por hash = Huella (en el controlador).
 * La visibilidad por fila de la OC asociada la verifica PedidosService
 * (misma regla que el módulo Pedidos).
 */

namespace App\Models;

use App\Core\Database;

class GuiasDespachoModel
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Listado de guías recibidas. Incluye IdProveedor e IdRepartidor de la OC
     * para que el controlador pueda aplicar PedidosService::visible por fila.
     */
    public function listar(): array
    {
        return $this->db->fetchAll(
            'SELECT d.IdDocumentoCorreo, d.Folio, d.Huella, d.FechaCreacion,
                    oc.IdOrdenCompra, oc.NumeroOC, oc.Tipo, oc.EstadoActual,
                    oc.IdProveedor, oc.IdRepartidor,
                    pa.NumeroOC AS NumeroPadre,
                    o.Nombre AS ObraNombre,
                    ct.Organizacion AS ProveedorNombre,
                    c.Remitente, c.Asunto, c.FechaCreacion AS FechaCorreo
             FROM prc.DocumentosCorreo d
             JOIN prc.OrdenesCompra oc ON oc.IdOrdenCompra = d.IdOrdenCompra AND oc.Activo = 1
             LEFT JOIN prc.OrdenesCompra pa ON pa.IdOrdenCompra = oc.IdOrdenCompraPadre
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             JOIN prc.CorreosAI c ON c.IdCorreoAI = d.IdCorreoAI
             WHERE d.Tipo = \'GUIA\' AND d.Activo = 1
             ORDER BY d.IdDocumentoCorreo DESC'
        );
    }

    /**
     * Detalle de una guía para el documento: mismos datos del listado más
     * los campos de la OC/retiro y el JSON del correo (Datos) para enlazar
     * el texto extraído del adjunto por hash.
     */
    public function guia(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT d.IdDocumentoCorreo, d.Folio, d.Huella, d.FechaCreacion,
                    oc.IdOrdenCompra, oc.NumeroOC, oc.Tipo, oc.EstadoActual,
                    oc.VentanaDesde, oc.VentanaHasta, oc.ResponsableRecepcion,
                    oc.IdProveedor, oc.IdRepartidor,
                    pa.NumeroOC AS NumeroPadre,
                    o.Nombre AS ObraNombre, o.Direccion AS ObraDireccion,
                    ct.Organizacion AS ProveedorNombre, ct.Nombre AS ProveedorContacto,
                    ct.Rut AS ProveedorRut,
                    c.IdCorreoAI, c.Remitente, c.Asunto, c.FechaCreacion AS FechaCorreo, c.Datos
             FROM prc.DocumentosCorreo d
             JOIN prc.OrdenesCompra oc ON oc.IdOrdenCompra = d.IdOrdenCompra AND oc.Activo = 1
             LEFT JOIN prc.OrdenesCompra pa ON pa.IdOrdenCompra = oc.IdOrdenCompraPadre
             JOIN prc.Obras o ON o.IdObra = oc.IdObra
             JOIN prc.Contactos ct ON ct.IdContacto = oc.IdProveedor
             JOIN prc.CorreosAI c ON c.IdCorreoAI = d.IdCorreoAI
             WHERE d.IdDocumentoCorreo = :id AND d.Tipo = \'GUIA\' AND d.Activo = 1',
            [':id' => $id]
        );
    }
}
