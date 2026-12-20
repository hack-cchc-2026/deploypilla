/**
 * ObraSync - Página de enlace de acción (celular)
 *
 * Una persona, un pedido, sin contraseña. Según el estado del pedido muestra:
 *   - CHECK:    botón grande de check (el paso no necesita datos).
 *   - FORMULARIO: el paso necesita ETA, cantidades o motivo.
 *   - CONSULTA: solo consultar el estado.
 *   - FINAL:    pedido cerrado.
 */

'use strict';

(() => {
    const token = location.pathname === '/o/recepcion/gestion'
        ? location.hash.slice(1)
        : (location.pathname.match(/^\/o\/([a-f0-9]{64})\/?$/) || [])[1] || '';
    const raiz = document.getElementById('en-raiz');

    const ESTADOS = {
        PENDIENTE_APROBACION: 'Pendiente de aprobación', APROBADA: 'Aprobada', EN_REVISION_ORIGEN: 'En revisión en origen',
        REVISION_CON_DIFERENCIAS: 'Revisión con diferencias', EN_PREPARACION: 'En preparación', EMPACADO: 'Empacado',
        LISTO_PARA_RETIRO: 'Listo para retiro', ENTREGADO_A_TRANSPORTISTA: 'Entregado al transportista', EN_RUTA: 'En ruta',
        REPROGRAMADO: 'Reprogramado', INCIDENCIA_RUTA: 'Incidencia en ruta', ENTREGADO_EN_DESTINO: 'Entregado en destino',
        EN_INSPECCION_RECEPCION: 'En inspección', RECEPCION_CONFORME: 'Recepción conforme', RECEPCION_PARCIAL: 'Recepción parcial',
        RECEPCION_RECHAZADA: 'Recepción rechazada', EN_DISPUTA_O_REPOSICION: 'En disputa / reposición',
        INGRESADO_A_BODEGA: 'Ingresado a bodega', RECHAZADA: 'Rechazada', DEVUELTA_EMISOR: 'Devuelta al emisor', BORRADOR: 'Borrador',
    };
    // Camino normal de un pedido: cada paso es el estado que se alcanza y quién lo hace
    const RUTA = [
        ['PENDIENTE_APROBACION', 'Enviada a validación', 'el comprador'],
        ['APROBADA', 'Validada', 'el aprobador'],
        ['EN_REVISION_ORIGEN', 'Revisión de stock en origen', 'el proveedor'],
        ['EN_PREPARACION', 'En preparación', 'el proveedor'],
        ['EMPACADO', 'Empacado', 'el proveedor'],
        ['LISTO_PARA_RETIRO', 'Listo para retiro', 'el proveedor'],
        ['ENTREGADO_A_TRANSPORTISTA', 'Entregado al transportista', 'el proveedor'],
        ['EN_RUTA', 'En ruta', 'el proveedor'],
        ['ENTREGADO_EN_DESTINO', 'Entregado en la obra', 'el proveedor lo informa y la obra lo confirma'],
    ];
    // Estados fuera del camino normal, ubicados en el paso donde ocurren
    const EQUIVALE = {
        REVISION_CON_DIFERENCIAS: 'EN_REVISION_ORIGEN', REPROGRAMADO: 'EN_RUTA', INCIDENCIA_RUTA: 'EN_RUTA',
        EN_INSPECCION_RECEPCION: 'ENTREGADO_EN_DESTINO', RECEPCION_CONFORME: 'ENTREGADO_EN_DESTINO',
        RECEPCION_PARCIAL: 'ENTREGADO_EN_DESTINO', RECEPCION_RECHAZADA: 'ENTREGADO_EN_DESTINO',
        EN_DISPUTA_O_REPOSICION: 'ENTREGADO_EN_DESTINO', INGRESADO_A_BODEGA: 'ENTREGADO_EN_DESTINO',
    };
    const ACTORES = { EMISOR: 'el comprador', APROBADOR: 'el aprobador', BODEGA_ORIGEN: 'la bodega', REPARTIDOR: 'el repartidor', RECEPCIONISTA: 'el recepcionista' };

    const est = {
        d: null, armado: null, ocupado: false,
    };

    const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const fmt = (iso) => { const d = iso ? new Date(iso) : null; return d && !isNaN(d) ? d.toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }) : '—'; };
    const estado = (e) => ESTADOS[e] || e;

    async function api(ruta, cuerpo) {
        try {
            const r = await fetch(ruta, {
                method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ token, ...cuerpo }),
            });
            const j = await r.json().catch(() => ({ success: false, message: 'Respuesta inválida del servidor.' }));
            j.http = r.status;
            return j;
        } catch {
            return { success: false, message: 'No hay conexión con el servidor. Intente de nuevo.', http: 0 };
        }
    }

    async function cargar() {
        const r = await api('/api/enlace/estado', {});
        if (!r.success) {
            raiz.innerHTML = `<div class="en-vacio"><h2>Enlace no disponible</h2><p style="margin-top:10px">${esc(r.message || 'No se pudo abrir el enlace.')}</p></div>`;
            return false;
        }
        est.d = r.data;
        pintar();
        return true;
    }

    function pintar() {
        const d = est.d, p = d.pedido;
        const riesgo = { OK: ['ok', 'A tiempo'], EN_RIESGO: ['warn', 'En riesgo'], ATRASADO: ['err', 'Atrasado'] }[p.riesgo] || ['', p.riesgo];

        let cuerpo = '';
        if (p.inspeccion) {
            cuerpo = '<div class="en-card" id="en-inspeccion"></div>';
        } else if (d.modo === 'FINAL') {
            cuerpo = '<div class="en-card"><div class="en-exito">Pedido cerrado ✔</div><p class="en-ayuda">Ya no requiere acciones. Puede consultar su historial abajo.</p></div>';
        } else if (d.modo === 'CHECK' || d.modo === 'FORMULARIO') {
            cuerpo = `<div class="en-card"><h3 class="en-h">Le toca a usted</h3>${d.acciones.map(a => a.simple ? botonCheck(a) : formAccion(a)).join('')}</div>`;
        } else {
            cuerpo = '<div class="en-card"><p class="en-ayuda" style="margin:0">Ahora no le toca actuar. Puede consultar el estado cuando quiera.</p></div>';
        }

        raiz.innerHTML = `
            <header class="en-cab"><strong>ObraSync</strong><small>${esc(d.usuario || '')}</small></header>
            <div class="en-card">
                <div class="en-titulo">${esc(p.numeroOC)}</div>
                <div class="en-sub">${esc(p.obra)} · ${esc(p.proveedor)}</div>
                <div class="en-fila"><span class="en-badge">${esc(estado(p.estado))}</span><span class="en-badge ${riesgo[0]}">${riesgo[1]}</span></div>
                <div class="en-datos">
                    <div><small>Ventana de entrega</small>${esc(fmt(p.ventanaDesde))}<br>→ ${esc(fmt(p.ventanaHasta))}</div>
                    <div><small>Hora estimada de entrega</small>${esc(fmt(p.eta))}</div>
                    <div><small>Recibe en obra</small>${esc(p.responsableRecepcion)}</div>
                    <div><small>Espera a</small>${esc(p.siguienteActor.map(a => ACTORES[a] || a).join(' / ') || '—')}</div>
                </div>
                ${p.alertas.map(a => `<div class="en-alerta ${p.riesgo === 'ATRASADO' ? 'critica' : ''}">⚠ ${esc(a.mensaje)}</div>`).join('')}
            </div>
            <div id="en-progreso">${progresoHtml(p)}</div>
            <div id="en-exito"></div>
            ${cuerpo}
            <div class="en-card"><h3 class="en-h">Últimos movimientos</h3><ul class="en-linea">
                ${p.eventos.map(e => `<li><strong>${esc(estado(e.estadoNuevo))}</strong><small>${esc(fmt(e.fecha))} · ${esc(e.actor)}${e.observaciones ? ' · ' + esc(e.observaciones) : ''}</small></li>`).join('') || '<li>Sin movimientos.</li>'}
            </ul></div>`;
        if (p.inspeccion) montarInspeccion(document.getElementById('en-inspeccion'), p, datos => ejecutar(datos, null));
        enlazar();
    }

    /** Avance del pedido por su camino normal: qué se hizo, qué toca ahora y qué sigue (con quién). */
    function progresoHtml(p) {
        const clave = EQUIVALE[p.estado] || p.estado;
        const actual = RUTA.findIndex(r => r[0] === clave);
        if (actual < 0) return '';   // rechazada, devuelta, en ejecución…: no hay camino lineal que mostrar
        const fin = actual === RUTA.length - 1;
        const ahora = p.siguienteActor.map(a => ACTORES[a] || a).join(' / ');
        const pct = Math.round(((actual + (fin ? 1 : 0)) / RUTA.length) * 100);
        const fila = (r, i) => {
            const cls = i < actual || (fin && i === actual) ? 'hecho' : i === actual ? 'ahora' : 'falta';
            const marca = cls === 'hecho' ? '✔' : String(i + 1);
            const quien = cls === 'ahora' && !fin ? (ahora ? 'espera a ' + ahora : '') : (cls === 'falta' ? r[2] : '');
            return `<li class="en-paso ${cls}"><span class="en-paso-n">${marca}</span><span class="en-paso-t">${esc(r[1])}${quien ? `<small>${esc(quien)}</small>` : ''}</span></li>`;
        };
        const todos = !!est.verPasos;
        // Resumen: lo que ya se hizo (último), el paso actual y los dos siguientes
        const visibles = RUTA.map((r, i) => [r, i]).filter(([, i]) => todos || (i >= actual - 1 && i <= actual + 2));
        const nota = p.estado === 'REVISION_CON_DIFERENCIAS' ? '<p class="en-ayuda">Hay diferencias de stock por resolver antes de preparar el pedido.</p>'
            : p.estado === 'INCIDENCIA_RUTA' || p.estado === 'REPROGRAMADO' ? '<p class="en-ayuda">El traslado tiene una incidencia o fue reprogramado.</p>'
            : ['RECEPCION_PARCIAL', 'RECEPCION_RECHAZADA', 'EN_DISPUTA_O_REPOSICION'].includes(p.estado) ? '<p class="en-ayuda">La recepción tuvo diferencias: se resuelve con reposición o disputa.</p>' : '';
        return `<div class="en-card">
            <h3 class="en-h">Avance del pedido · ${fin ? 'completo' : 'paso ' + (actual + 1) + ' de ' + RUTA.length}</h3>
            <div class="en-barra" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"><span style="width:${pct}%"></span></div>
            ${nota}
            <ol class="en-pasos">${visibles.map(([r, i]) => fila(r, i)).join('')}</ol>
            <button class="en-btn sec" id="en-ver-pasos" type="button">${todos ? 'Ver menos' : 'Ver todos los pasos'}</button>
        </div>`;
    }

    /** Formulario de un paso que necesita datos (hora de entrega, cantidades, motivo, guía…). Se abre al tocar su título. */
    function formAccion(a) {
        const p = est.d.pedido;
        const campo = (txt, html) => `<label class="en-lbl">${txt}${html}</label>`;
        const partes = [];
        if (a.requiereRepartidor) {
            partes.push(campo('Quién retira (transportista) *', `<input type="text" class="en-select f-transp" maxlength="150" autocomplete="off" placeholder="Nombre de la persona o empresa" value="${esc(p.transportista || '')}">`));
        }
        if (a.requiereEta) {
            partes.push(campo('Hora estimada de entrega *', `<input type="datetime-local" class="en-select f-eta" value="${esc(aInput(p.eta))}">`));
        }
        if (a.items !== 'NINGUNO') {
            const rec = a.items === 'RECEPCION';
            const filas = p.items.map(i => `<tr data-sku="${esc(i.sku)}"><td>${esc(i.sku)}<small>${esc(i.descripcion)}</small></td>
                <td class="der">${esc(String(Number(i.solicitada)))}</td>
                <td><input type="number" class="en-cant f-cant" min="0" step="any" inputmode="decimal" value="${esc(String(Number((rec ? i.recibida : i.despachada) ?? i.solicitada)))}" aria-label="Cantidad de ${esc(i.sku)}"></td>
                ${rec ? '<td><label class="en-dan"><input type="checkbox" class="f-dan"> dañado</label></td>' : ''}</tr>`).join('');
            partes.push(`<div class="en-lbl">${rec ? 'Cantidades recibidas *' : 'Cantidades que puede despachar *'}</div>
                <table class="en-tabla"><thead><tr><th>Producto</th><th class="der">Pedido</th><th>${rec ? 'Recibido' : 'Despachar'}</th>${rec ? '<th></th>' : ''}</tr></thead><tbody>${filas}</tbody></table>`);
        }
        if (a.requiereObservacion) {
            partes.push(campo('Motivo *', '<textarea class="en-select f-obs" rows="2" maxlength="500" placeholder="Cuéntenos qué pasó"></textarea>'));
        } else if (a.requiereEta) {
            partes.push(campo('Observaciones (obligatorio si la hora queda fuera de la ventana de entrega)', '<textarea class="en-select f-obs" rows="2" maxlength="500" placeholder="Motivo del cambio, si corresponde"></textarea>'));
        }
        if (a.requiereEvidencia) {
            partes.push(campo('Número de guía', '<input type="text" class="en-select f-guia" maxlength="100" autocomplete="off">'));
            partes.push(campo('o enlace a una foto', '<input type="url" class="en-select f-foto" maxlength="500" placeholder="https://…">'));
        }
        return `<details class="en-form" data-form="${esc(a.estadoNuevo)}">
            <summary>${esc(a.etiqueta)}</summary>
            ${partes.join('')}
            <button class="en-check en-enviar-form" type="button" data-enviar="${esc(a.estadoNuevo)}"><span class="en-tic">✔</span><span>Confirmar: ${esc(a.etiqueta)}</span></button>
        </details>`;
    }

    /** Valor de un datetime-local a partir de un ISO con zona (hora local del navegador). */
    function aInput(iso) {
        if (!iso) return '';
        const d = new Date(iso);
        if (isNaN(d)) return '';
        const z = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${z(d.getMonth() + 1)}-${z(d.getDate())}T${z(d.getHours())}:${z(d.getMinutes())}`;
    }

    function enviarForm(btn) {
        if (est.ocupado) return;
        const a = est.d.acciones.find(x => x.estadoNuevo === btn.dataset.enviar);
        const f = btn.closest('.en-form');
        if (!a || !f) return;
        const v = sel => f.querySelector(sel);
        const cuerpo = { estadoNuevo: a.estadoNuevo };
        if (a.requiereRepartidor) {
            const t = v('.f-transp').value.trim();
            if (!t) return mostrarError('Escriba el nombre de quien retira el pedido.');
            cuerpo.transportista = t;
        }
        if (a.requiereEta) {
            const e = v('.f-eta').value;
            const dt = e ? new Date(e) : null;
            if (!dt || isNaN(dt)) return mostrarError('Indique la hora estimada de entrega.');
            cuerpo.fechaEstimadaEntrega = dt.toISOString();
        }
        if (a.items !== 'NINGUNO') {
            const campo = a.items === 'RECEPCION' ? 'cantidadRecibida' : 'cantidadDespachada';
            cuerpo.items = [...f.querySelectorAll('tr[data-sku]')].map(tr => {
                const it = { sku: tr.dataset.sku, [campo]: tr.querySelector('.f-cant').value };
                if (tr.querySelector('.f-dan')?.checked) it.estadoItem = 'DANADO';
                return it;
            });
        }
        const campoObs = v('.f-obs');
        if (campoObs) {
            const o = campoObs.value.trim();
            if (!o && a.requiereObservacion) return mostrarError('Escriba el motivo.');
            if (o) cuerpo.observaciones = o;
        }
        if (a.requiereEvidencia) {
            const guia = v('.f-guia').value.trim(), foto = v('.f-foto').value.trim();
            if (!guia && !foto) return mostrarError('Indique el número de guía o el enlace a una foto.');
            cuerpo.evidencia = { numeroGuia: guia, urlFoto: foto };
        }
        ejecutar(cuerpo, btn);
    }

    function botonCheck(a) {
        const rep = a.requiereRepartidor
            ? `<input type="text" class="en-select" id="en-rep" maxlength="150" autocomplete="off" placeholder="¿Quién retira? Nombre del transportista" aria-label="Transportista" value="${esc(est.d.pedido.transportista || '')}">` : '';
        return `${rep}<button class="en-check" data-check="${esc(a.estadoNuevo)}"><span class="en-tic">✔</span><span>${esc(a.etiqueta)}</span></button>`;
    }

    function enlazar() {
        document.querySelectorAll('[data-check]').forEach(b => b.addEventListener('click', () => check(b)));
        document.querySelectorAll('[data-enviar]').forEach(b => b.addEventListener('click', () => enviarForm(b)));
        document.getElementById('en-progreso').addEventListener('click', e => {
            if (!e.target.closest('#en-ver-pasos')) return;
            est.verPasos = !est.verPasos;
            e.currentTarget.innerHTML = progresoHtml(est.d.pedido);
        });
    }

    // ========================================================
    // CHECK
    // ========================================================
    function check(btn) {
        if (est.ocupado) return;
        const a = est.d.acciones.find(x => x.estadoNuevo === btn.dataset.check);
        if (!a) return;
        const rep = document.getElementById('en-rep');
        if (a.requiereRepartidor && (!rep || !rep.value)) { mostrarError('Escriba el nombre de quien retira el pedido.'); return; }
        // Doble toque para confirmar (evita registrar por accidente)
        if (est.armado !== a.estadoNuevo) {
            est.armado = a.estadoNuevo;
            btn.classList.add('confirmar');
            btn.querySelector('span:last-child').textContent = 'Toque de nuevo para confirmar: ' + a.etiqueta;
            const rotulo = btn.querySelector('span:last-child');
            setTimeout(() => {
                if (est.armado === a.estadoNuevo) { est.armado = null; }
                if (btn.isConnected) { btn.classList.remove('confirmar'); rotulo.textContent = a.etiqueta; }
            }, 5000);
            return;
        }
        est.armado = null;
        ejecutar({ estadoNuevo: a.estadoNuevo, transportista: rep ? rep.value.trim() : undefined }, btn);
    }

    async function ejecutar(cuerpo, btn) {
        est.ocupado = true;
        if (btn) btn.disabled = true;
        const r = await api('/api/enlace/accion', cuerpo);
        est.ocupado = false;
        if (btn) btn.disabled = false;
        if (!r.success) {
            mostrarError(r.message + (r.errors ? ' ' + Object.values(r.errors).join(' ') : ''));
            return false;
        }
        est.d = r.data.estado;
        pintar();
        const ok = '✔ Registrado: ' + estado(r.data.resultado.estadoActual);
        const ex = document.getElementById('en-exito');
        if (ex) ex.innerHTML = `<div class="en-card"><div class="en-exito">${esc(ok)}</div></div>`;
        return true;
    }

    function mostrarError(msg) {
        const ex = document.getElementById('en-exito');
        if (ex) { ex.innerHTML = `<div class="en-card"><div class="en-error">${esc(msg)}</div></div>`; ex.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    }

    if (!token) {
        raiz.innerHTML = '<div class="en-vacio"><h2>Enlace no válido</h2></div>';
    } else {
        cargar();
    }
})();
