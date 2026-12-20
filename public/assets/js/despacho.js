(() => {
    'use strict';
    const ruta = location.pathname.replace(/\/+$/, '');
    const token = ruta === '/o/despacho/iniciar' ? location.hash.slice(1) : ruta.split('/').pop();
    const form = document.querySelector('form');
    const el = id => document.getElementById(id);
    const eta = el('eta'), nota = el('nota'), aviso = el('aviso');
    const boton = form.querySelector('button');
    let desde, hasta;

    // La recepción puede registrarse después de que venza el permiso para iniciar.
    async function comprobarRecepcion() {
        if (document.hidden || !/^[a-f0-9]{64}$/.test(token)) return;
        try {
            const respuesta = await fetch('/api/enlace/despacho/recepcion', {
                method: 'POST', headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({token}), cache: 'no-store', signal: AbortSignal.timeout(8000)
            });
            if (respuesta.ok && (await respuesta.json()).data?.redirigir === true) {
                form.remove();
                location.replace('/obrasync');
            }
        } catch {
            // Una falla de red no implica recepción. Reintentar al recuperar conexión.
        }
    }
    setInterval(comprobarRecepcion, 20000);
    document.addEventListener('visibilitychange', comprobarRecepcion);
    window.addEventListener('online', comprobarRecepcion);
    window.addEventListener('pageshow', event => {
        if (event.persisted) comprobarRecepcion();
    });

    function mostrarSalida() {
        form.remove();
        el('mensaje').textContent = 'Despacho iniciado. La salida quedó registrada.';
    }

    async function solicitar(datos) {
        const respuesta = await fetch('/api/enlace/despacho' + (datos ? '/iniciar' : ''), {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({token, ...datos}), cache: 'no-store'
        });
        const json = await respuesta.json();
        if (!respuesta.ok || !json.success) {
            if ([403, 404, 409].includes(respuesta.status)) {
                form.hidden = true;
                comprobarRecepcion();
            }
            throw new Error(Object.values(json.errors || {})[0] || json.message);
        }
        return json.data;
    }

    function actualizar() {
        const llegada = new Date(eta.value);
        const estado = !eta.value ? '' : llegada < desde ? 'antes' : llegada > hasta ? 'tarde' : 'ok';
        aviso.dataset.estado = estado;
        aviso.textContent = {antes: 'Llegada anticipada', tarde: 'Llegada atrasada', ok: 'Dentro de la ventana'}[estado] || '';
        nota.required = estado === 'antes' || estado === 'tarde';
        el('requisito').textContent = nota.required ? '(indique el motivo)' : '(opcional)';
        nota.setCustomValidity(nota.required && !nota.value.trim() ? 'Explique el motivo de la llegada fuera de horario.' : '');
        eta.setCustomValidity(llegada <= new Date() ? 'Seleccione una hora futura.' : '');
        el('error').textContent = '';
    }

    form.addEventListener('input', actualizar);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        actualizar();
        if (boton.disabled || !form.reportValidity()) return;
        boton.disabled = true;
        try {
            await solicitar({confirmar: true, fechaEstimadaEntrega: new Date(eta.value).toISOString(), observaciones: nota.value.trim()});
            mostrarSalida();
        } catch (error) {
            el(form.hidden ? 'mensaje' : 'error').textContent = error.message;
            boton.disabled = false;
        }
    });

    solicitar().then(datos => {
        if (datos.iniciado) return mostrarSalida();
        desde = new Date(datos.ventanaDesde);
        hasta = new Date(datos.ventanaHasta);
        const formato = new Intl.DateTimeFormat('es-CL', {dateStyle: 'medium', timeStyle: 'short'});
        el('retiro').textContent = `Retiro ${datos.numeroOC}`;
        el('destino').textContent = `Destino: ${datos.destino}`;
        el('horario').textContent = formato.formatRange(desde, hasta);
        el('zona').textContent = `Hora local · ${formato.resolvedOptions().timeZone}`;
        el('mensaje').textContent = '';
        form.hidden = false;
    }).catch(error => { el('mensaje').textContent = error.message; });
})();
