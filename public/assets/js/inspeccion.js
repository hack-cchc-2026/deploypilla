'use strict';

function montarInspeccion(contenedor, pedido, registrar) {
    const lineas = pedido.items.filter(i => i.despachada != null);
    const form = document.createElement('form');
    form.className = 'inspeccion';
    form.innerHTML = `
        <h3>Inspección de recepción</h3>
        ${pedido.inspeccion.parcial ? '<p>Solo se muestran los productos con cantidad despachada informada.</p>' : ''}
        <div class="ins-lineas"></div>
        <div class="ins-acciones">
            <button type="button" data-conforme>Recibo conforme</button>
            <button type="button" data-inconforme>Recibo inconforme</button>
        </div>
        <div role="alert"></div>`;
    contenedor.replaceChildren(form);
    const conforme = form.querySelector('[data-conforme]');
    const inconforme = form.querySelector('[data-inconforme]');
    const error = form.querySelector('[role=alert]');
    const filas = lineas.map(i => {
        const fila = document.createElement('div');
        fila.className = 'ins-linea';
        fila.innerHTML = `<div><strong></strong><small></small></div>
            <label>Recibido<input type="number" required min="0" step="0.01" inputmode="decimal"></label>
            <label><input type="checkbox"> Daño</label>`;
        fila.querySelector('strong').textContent = i.descripcion;
        fila.querySelector('small').textContent = `${i.sku} · Despachado: ${i.despachada}`;
        const [cantidad, dano] = fila.querySelectorAll('input');
        cantidad.value = cantidad.max = String(i.despachada);
        cantidad.setAttribute('aria-label', `Cantidad recibida de ${i.sku}`);
        dano.setAttribute('aria-label', `Daño en ${i.sku}`);
        form.querySelector('.ins-lineas').append(fila);
        return {i, cantidad, dano};
    });
    const diferencia = () => filas.some(({i, cantidad, dano}) =>
        cantidad.valueAsNumber !== i.despachada || dano.checked);
    let enviando = false;
    async function guardar(parcial) {
        if (enviando || !form.reportValidity()) return;
        error.textContent = '';
        const datos = {estadoNuevo: parcial ? 'RECEPCION_PARCIAL' : 'RECEPCION_CONFORME'};
        if (filas.length) {
            if (parcial !== diferencia()) {
                error.textContent = parcial ? 'Corrija una cantidad o marque un daño.' : 'Hay diferencias. Seleccione «Recibo inconforme».';
                return;
            }
            datos.items = filas.map(({i, cantidad, dano}) => ({
                sku: i.sku, cantidadRecibida: cantidad.valueAsNumber, estadoItem: dano.checked ? 'DANADO' : 'OK',
            }));
            if (parcial) {
                datos.observaciones = form.elements.motivo.value.trim();
                datos.evidencia = {numeroGuia: form.elements.guia.value.trim(), urlFoto: form.elements.foto.value.trim()};
                if (!datos.observaciones || (!datos.evidencia.numeroGuia && !datos.evidencia.urlFoto)) {
                    error.textContent = 'Indique el motivo y una guía o foto.';
                    return;
                }
            }
        }
        enviando = true;
        const controles = form.querySelectorAll('button,input,textarea');
        controles.forEach(c => c.disabled = true);
        try {
            await registrar(datos);
        } catch (e) {
            error.textContent = e.message;
        } finally {
            controles.forEach(c => c.disabled = false);
            enviando = false;
        }
    }
    form.onsubmit = ev => ev.preventDefault();
    conforme.onclick = () => guardar(false);
    inconforme.onclick = () => {
        if (!filas.length) return guardar(true);
        form.querySelector('.ins-acciones').hidden = true;
        const panel = document.createElement('div');
        panel.className = 'ins-motivo';
        panel.innerHTML = `<p>Corrija las cantidades o marque los productos dañados.</p>
            <label>Motivo<textarea name="motivo" required maxlength="1000" rows="2"></textarea></label>
            <label>Número de guía<input name="guia" maxlength="50"></label>
            <label>O enlace a una foto<input name="foto" type="url" maxlength="500" placeholder="https://"></label>
            <div class="ins-acciones"><button type="button">Registrar diferencias</button><button type="button">Cancelar</button></div>`;
        error.before(panel);
        panel.querySelector('button').onclick = () => guardar(true);
        panel.querySelector('button:last-child').onclick = () => {
            panel.remove();
            form.querySelector('.ins-acciones').hidden = false;
            error.textContent = '';
        };
    };
}
