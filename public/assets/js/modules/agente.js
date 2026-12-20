'use strict';

const SGR_Agente = {
    async init() {
        const pagina = document.createElement('section');
        pagina.className = 'agente-config';
        (document.getElementById('dynamic-content') || document.getElementById('app-content')).replaceChildren(pagina);
        pagina.textContent = 'Cargando configuración…';
        const api = '/api/admin/agente';
        const r = await SGR.api(api);
        if (!pagina.isConnected) return;
        if (!r?.success) {
            pagina.textContent = r?.message || 'No se pudo consultar la configuración.';
            return;
        }
        pagina.innerHTML = `
            <section class="card">
                <header class="card-header"><h3>Configuración del agente</h3><span id="ag-estado" role="status"></span></header>
                <form class="card-body">
                    <fieldset>
                        <legend>Recordatorios por correo</legend>
                        <label class="ag-activar"><input name="habilitado" type="checkbox"> Activar seguimiento automático</label>
                        <div class="ag-campos">
                            <label>Intervalo en minutos<input class="form-control" name="intervalo" type="number" min="5" max="10080" required></label>
                            <label>Máximo por etapa<input class="form-control" name="maximo" type="number" min="1" max="10" required></label>
                        </div>
                        <p id="ag-ejemplo" aria-live="polite"></p>
                        <p id="ag-corte"></p>
                        <p>El aviso inicial no cuenta. Si el responsable responde al hilo o completa el paso, cesan los recordatorios de esa etapa. En ruta, el plazo empieza a partir de la llegada estimada.</p>
                        <button class="btn btn-primary" type="submit">Guardar configuración</button>
                    </fieldset>
                </form>
            </section>
            <section class="card">
                <header class="card-header"><h3>Habilidades del agente</h3></header>
                <div class="card-body">
                    <dl>
                        <dt>Ingreso de órdenes</dt><dd>Interpreta correos y adjuntos compatibles. Valida al emisor antes de registrar la compra.</dd>
                        <dt>Preparación</dt><dd>Envía al proveedor el enlace para informar stock, preparar y entregar al transportista.</dd>
                        <dt>Despacho y recepción</dt><dd>Genera el acceso para iniciar la ruta y avisa al recepcionista asignado cuando sale el pedido.</dd>
                        <dt>Seguimiento</dt><dd>Detecta inactividad y atrasos. Con los recordatorios activos, escribe al responsable del paso pendiente. El chofer necesita cuenta y correo válidos; no basta su nombre.</dd>
                    </dl>
                    <h4>Posibles mejoras · No disponibles aún</h4>
                    <ul><li>Definir intervalos distintos por responsable.</li><li>Respetar horarios de contacto por obra.</li><li>Escalar al comprador al alcanzar el límite.</li></ul>
                </div>
            </section>`;

        const form = pagina.querySelector('form');
        const { habilitado, intervalo, maximo } = form.elements;
        const editar = SGR.hasPermission('/admin/agente', 'PUT');
        const guardar = form.querySelector('button');
        guardar.hidden = !editar;
        if (!editar) guardar.remove();
        form.querySelector('fieldset').disabled = !editar;
        const ejemplo = () => {
            const minutos = intervalo.valueAsNumber;
            const periodo = minutos % 60 ? `${minutos} min` : `${minutos / 60} h`;
            pagina.querySelector('#ag-ejemplo').textContent = !form.matches(':valid')
                ? 'Usa entre 5 y 10080 minutos y de 1 a 10 recordatorios.'
                : `Sin respuesta: hasta ${maximo.value} por etapa, con ${periodo} de espera antes de cada envío.`;
        };
        const mostrar = datos => {
            habilitado.checked = datos.habilitado;
            intervalo.value = datos.intervalo;
            maximo.value = datos.maximo;
            const estado = pagina.querySelector('#ag-estado');
            estado.className = `badge ${datos.habilitado ? 'badge-success' : 'badge-warning'}`;
            estado.textContent = datos.habilitado ? 'Activo' : 'Pausado';
            pagina.querySelector('#ag-corte').textContent = datos.desde
                ? `Solo órdenes nuevas desde la primera activación: ${datos.desde.slice(0, 19)} (${datos.desde.slice(-6)}).`
                : 'Solo se incluirán órdenes creadas después de activar el seguimiento por primera vez.';
            ejemplo();
        };
        mostrar(r.data);
        form.oninput = ejemplo;
        form.onsubmit = async event => {
            event.preventDefault();
            if (!editar || guardar.disabled) return;
            const body = { habilitado: habilitado.checked, intervalo: intervalo.valueAsNumber, maximo: maximo.valueAsNumber };
            guardar.disabled = true;
            const res = await SGR.api(api, { method: 'PUT', body });
            guardar.disabled = false;
            if (!res?.success) return SGR.toast(res?.message || 'No se pudo guardar.', 'error');
            mostrar(res.data);
            SGR.toast('Configuración guardada.', 'success');
        };
    },
};
