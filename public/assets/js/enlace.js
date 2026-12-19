/**
 * ObraSync - Página de enlace de acción (celular)
 *
 * Una persona, un pedido, sin contraseña. Según el estado del pedido muestra:
 *   - CHECK:    botón grande de check (el paso no necesita datos).
 *   - CHAT:     chat de texto y de voz (el paso necesita ETA, cantidades o motivo).
 *   - CONSULTA: solo consultar el estado.
 *   - FINAL:    pedido cerrado.
 * El asistente solo PROPONE; nada se registra hasta que la persona confirma (botón o diciendo "confirmo").
 * La voz usa las APIs nativas del navegador (reconocimiento y síntesis de voz); requiere HTTPS o localhost.
 */

'use strict';

(() => {
    const token = (location.pathname.match(/^\/o\/([a-f0-9]{64})\/?$/) || [])[1] || '';
    const raiz = document.getElementById('en-raiz');
    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    const TTS = 'speechSynthesis' in window;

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
        d: null, hist: [], propuesta: null, voz: false, usoVoz: false, rec: null, escuchando: false,
        chatVisible: false, armado: null, ocupado: false,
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

    // ========================================================
    // VOZ
    //  - Con modelo de audio (LLM_VOZ_MODEL): se graba el micrófono, el servidor transcribe y el modelo habla.
    //  - Sin él: voz del propio navegador (reconocimiento y síntesis nativos).
    // ========================================================
    const PUEDE_GRABAR = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder);
    const modeloVoz = () => !!(est.d && est.d.vozModelo);
    const micDisponible = () => (modeloVoz() ? PUEDE_GRABAR : !!SR);

    /** Línea de estado visible: qué está haciendo el agente (hablando, escuchando, pausado). */
    function estadoVoz(texto) {
        const e = document.getElementById('en-voz-estado');
        if (e) e.textContent = texto || '';
    }

    /** Los navegadores solo dejan reproducir audio tras un toque: se "desbloquea" con el toque del usuario. */
    function desbloquearAudio() {
        try {
            const mudo = new Audio('data:audio/wav;base64,UklGRiQAAABXQVZFZm10IBAAAAABAAEAESsAACJWAAACABAAZGF0YQAAAAA=');
            mudo.play().catch(() => {});
        } catch { /* nada */ }
        if (TTS) { try { speechSynthesis.resume(); } catch { /* nada */ } }
    }

    /**
     * El agente habla. En modo voz la conversación es continua: al terminar de hablar vuelve a escuchar
     * (hasta que la persona apague la voz o deje de hablar varias veces seguidas).
     */
    function hablar(texto) {
        if (!est.voz) return;
        estadoVoz('🔊 El asistente está hablando…');
        if (modeloVoz()) { hablarModelo(texto); return; }
        hablarNavegador(texto);
    }

    function seguirEscuchando() {
        if (!est.voz) return;
        escuchar();
    }

    function hablarNavegador(texto) {
        if (!TTS) { seguirEscuchando(); return; }
        speechSynthesis.cancel();
        const u = new SpeechSynthesisUtterance(texto);
        u.lang = 'es-CL';
        u.rate = 1.02;
        u.onend = seguirEscuchando;
        u.onerror = seguirEscuchando;
        speechSynthesis.speak(u);
    }

    async function hablarModelo(texto) {
        detenerAudio();
        const r = await api('/api/enlace/hablar', { texto });
        if (!est.voz) return;
        if (!r.success) { hablarNavegador(texto); return; }   // respaldo: voz del navegador
        const a = new Audio('data:audio/wav;base64,' + r.data.audio);
        est.audio = a;
        a.onended = () => { est.audio = null; seguirEscuchando(); };
        a.onerror = () => { est.audio = null; hablarNavegador(texto); };
        a.play().catch(() => { est.audio = null; hablarNavegador(texto); });   // si el navegador bloquea el audio, respaldo
    }

    function detenerAudio() {
        if (est.audio) { try { est.audio.pause(); } catch { /* nada */ } est.audio = null; }
        if (TTS) speechSynthesis.cancel();
    }

    function escuchar() {
        if (modeloVoz()) { grabarModelo(); return; }
        escucharNavegador();
    }

    /** Nadie habló: se vuelve a escuchar un par de veces y luego se pausa para no grabar en vacío. */
    function sinHabla() {
        est.sinHabla = (est.sinHabla || 0) + 1;
        if (est.voz && est.sinHabla < 3) { setTimeout(seguirEscuchando, 400); return; }
        est.sinHabla = 0;
        estadoVoz('⏸ En pausa. Toque el micrófono 🎤 para seguir hablando.');
    }

    function escucharNavegador() {
        if (!SR || est.escuchando) return;
        const rec = new SR();
        rec.lang = 'es-CL';
        rec.interimResults = false;
        rec.maxAlternatives = 1;
        let oyo = false;
        rec.onresult = (e) => { oyo = true; est.sinHabla = 0; est.usoVoz = true; entrada(e.results[0][0].transcript, true); };
        rec.onerror = () => { est.escuchando = false; pintarMic(); if (!oyo) sinHabla(); };
        rec.onend = () => { est.escuchando = false; pintarMic(); if (!oyo) sinHabla(); };
        est.rec = rec;
        est.escuchando = true;
        estadoVoz('🎙 Escuchando… hable ahora');
        pintarMic();
        try { rec.start(); } catch { est.escuchando = false; pintarMic(); }
    }

    /** Graba hasta que la persona calla (o la detiene), lo manda a transcribir y lo trata como un mensaje más. */
    async function grabarModelo() {
        if (est.escuchando) { if (est.detenerGrab) est.detenerGrab(); return; }
        detenerAudio();
        let stream;
        try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); }
        catch { mostrarError('Permita el uso del micrófono para hablar, o escriba su mensaje.'); return; }

        const trozos = [];
        const mr = new MediaRecorder(stream);
        const ac = new (window.AudioContext || window.webkitAudioContext)();
        const an = ac.createAnalyser();
        an.fftSize = 1024;
        ac.createMediaStreamSource(stream).connect(an);
        const muestra = new Uint8Array(an.fftSize);
        let hablo = false, silencio = 0;
        const inicio = Date.now();
        est.escuchando = true;
        estadoVoz('🎙 Escuchando… hable ahora');
        pintarMic();

        const detener = () => { if (mr.state !== 'inactive') mr.stop(); };
        est.detenerGrab = detener;
        const reloj = setInterval(() => {
            an.getByteTimeDomainData(muestra);
            let max = 0;
            for (const v of muestra) max = Math.max(max, Math.abs(v - 128));
            if (max > 14) { hablo = true; silencio = 0; } else if (hablo) { silencio += 100; }
            if ((hablo && silencio >= 1400) || Date.now() - inicio > 20000 || (!hablo && Date.now() - inicio > 8000)) detener();
        }, 100);

        mr.ondataavailable = (e) => { if (e.data.size) trozos.push(e.data); };
        mr.onstop = async () => {
            clearInterval(reloj);
            stream.getTracks().forEach(t => t.stop());
            ac.close().catch(() => {});
            est.escuchando = false;
            est.detenerGrab = null;
            pintarMic();
            if (!hablo) { sinHabla(); return; }   // nadie habló: no se manda nada
            est.sinHabla = 0;
            estadoVoz('⏳ Entendiendo lo que dijo…');
            burbuja('bot', 'Escuchando…');
            const ultima = document.querySelector('#en-msgs .en-msg:last-child');
            try {
                const wav = await aWav16k(new Blob(trozos));
                const r = await api('/api/enlace/escuchar', { audio: wav });
                ultima?.remove();
                if (!r.success) { burbuja('bot', r.message || 'No pude entender el audio.'); return; }
                if (!r.data.texto) { burbuja('bot', 'No alcancé a escucharlo. Intente de nuevo.'); hablar('No alcancé a escucharlo. Intente de nuevo.'); return; }
                est.usoVoz = true;
                entrada(r.data.texto, true);
            } catch {
                ultima?.remove();
                burbuja('bot', 'No pude procesar el audio. Intente de nuevo o escriba.');
            }
        };
        mr.start();
    }

    /** Audio grabado → WAV mono de 16 kHz (base64), el formato que acepta el modelo de audio. */
    async function aWav16k(blob) {
        const buf = await blob.arrayBuffer();
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const dec = await ctx.decodeAudioData(buf);
        ctx.close().catch(() => {});
        const largo = Math.max(1, Math.ceil(dec.duration * 16000));
        const off = new OfflineAudioContext(1, largo, 16000);
        const src = off.createBufferSource();
        src.buffer = dec;
        src.connect(off.destination);
        src.start();
        const pcm = (await off.startRendering()).getChannelData(0);
        const wav = new DataView(new ArrayBuffer(44 + pcm.length * 2));
        const txt = (o, s) => { for (let i = 0; i < s.length; i++) wav.setUint8(o + i, s.charCodeAt(i)); };
        txt(0, 'RIFF'); wav.setUint32(4, 36 + pcm.length * 2, true); txt(8, 'WAVE'); txt(12, 'fmt ');
        wav.setUint32(16, 16, true); wav.setUint16(20, 1, true); wav.setUint16(22, 1, true);
        wav.setUint32(24, 16000, true); wav.setUint32(28, 32000, true); wav.setUint16(32, 2, true); wav.setUint16(34, 16, true);
        txt(36, 'data'); wav.setUint32(40, pcm.length * 2, true);
        for (let i = 0; i < pcm.length; i++) wav.setInt16(44 + i * 2, Math.max(-1, Math.min(1, pcm[i])) * 0x7fff, true);
        let bin = '';
        const bytes = new Uint8Array(wav.buffer);
        for (let i = 0; i < bytes.length; i += 0x8000) bin += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
        return btoa(bin);
    }

    function detenerVoz() {
        est.voz = false;
        estadoVoz('');
        detenerAudio();
        if (est.rec) { try { est.rec.abort(); } catch { /* nada */ } }
        if (est.detenerGrab) est.detenerGrab();
        est.escuchando = false;
    }

    function pintarMic() {
        const b = document.getElementById('en-mic');
        if (b) { b.classList.toggle('escuchando', est.escuchando); b.setAttribute('aria-label', est.escuchando ? 'Escuchando… toque para terminar' : 'Hablar'); }
    }

    // ========================================================
    // CARGA Y RENDER
    // ========================================================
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
        if (d.modo === 'FINAL') {
            cuerpo = '<div class="en-card"><div class="en-exito">Pedido cerrado ✔</div><p class="en-ayuda">Ya no requiere acciones. Puede consultar su historial abajo.</p></div>';
        } else if (d.modo === 'CHECK' || d.modo === 'CHAT') {
            // Todo se resuelve tocando: botón directo si el paso no pide datos, formulario si los pide. El chat es opcional.
            cuerpo = `<div class="en-card"><h3 class="en-h">Le toca a usted</h3>${d.acciones.map(a => a.simple ? botonCheck(a) : formAccion(a)).join('')}
                <div class="en-fila"><button class="en-btn sec" id="en-ver-chat">${est.chatVisible ? 'Ocultar chat' : '💬 Preguntar o hablar (opcional)'}</button></div></div>`;
        } else {
            cuerpo = '<div class="en-card"><p class="en-ayuda" style="margin:0">Ahora no le toca actuar. Puede consultar el estado cuando quiera.</p></div>';
            est.chatVisible = true;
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
            ${progresoHtml(p)}
            <div id="en-exito"></div>
            ${cuerpo}
            ${est.chatVisible && d.modo !== 'FINAL' ? chatHtml() : ''}
            <div class="en-card"><h3 class="en-h">Últimos movimientos</h3><ul class="en-linea">
                ${p.eventos.map(e => `<li><strong>${esc(estado(e.estadoNuevo))}</strong><small>${esc(fmt(e.fecha))} · ${esc(e.actor)}${e.observaciones ? ' · ' + esc(e.observaciones) : ''}</small></li>`).join('') || '<li>Sin movimientos.</li>'}
            </ul></div>`;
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

    /** Qué datos pide cada paso, dicho en lenguaje simple. */
    function guia(d) {
        const partes = d.acciones.filter(a => !a.simple).map(a => {
            const pide = [];
            if (a.requiereEta) pide.push('la hora estimada de entrega (por ejemplo "llego hoy a las 15:00")');
            if (a.items === 'RECEPCION') pide.push('cuántas unidades recibió de cada producto (' + d.pedido.items.map(i => i.sku).join(', ') + ')');
            if (a.items === 'DESPACHO') pide.push('cuántas unidades puede despachar de cada producto (' + d.pedido.items.map(i => i.sku).join(', ') + ')');
            if (a.requiereObservacion) pide.push('el motivo');
            if (a.requiereEvidencia) pide.push('el número de guía o una foto');
            return `«${a.etiqueta}»: dígame ${pide.join(', ')}.`;
        });
        return partes.join(' ');
    }

    function botonCheck(a) {
        const rep = a.requiereRepartidor
            ? `<input type="text" class="en-select" id="en-rep" maxlength="150" autocomplete="off" placeholder="¿Quién retira? Nombre del transportista" aria-label="Transportista" value="${esc(est.d.pedido.transportista || '')}">` : '';
        return `${rep}<button class="en-check" data-check="${esc(a.estadoNuevo)}"><span class="en-tic">✔</span><span>${esc(a.etiqueta)}</span></button>`;
    }

    function chatHtml() {
        const hay = micDisponible() || TTS || modeloVoz();
        return `<div class="en-card en-chat" id="en-chat">
            <h3 class="en-h">Chat${est.d.iaDisponible ? '' : ' (sin asistente: solo consulta)'}</h3>
            <div class="en-msgs" id="en-msgs"></div>
            <div id="en-propuesta"></div>
            <div class="en-entrada">
                <textarea id="en-texto" rows="1" maxlength="1500" placeholder="Escriba aquí…" aria-label="Mensaje"></textarea>
                ${micDisponible() ? '<button class="en-mic" id="en-mic" aria-label="Hablar">🎤</button>' : ''}
                <button class="en-btn p" id="en-enviar">Enviar</button>
            </div>
            <div class="en-voz-estado" id="en-voz-estado" aria-live="polite"></div>
            <div class="en-herr">
                ${hay ? `<button class="en-btn sec" id="en-voz">${est.voz ? '🔊 Voz activada' : '🔈 Conversar por voz'}</button>` : ''}
                ${micDisponible() ? '' : '<span class="en-ayuda">Su navegador no permite dictar por voz: puede escribir.</span>'}
            </div></div>`;
    }

    function enlazar() {
        document.querySelectorAll('[data-check]').forEach(b => b.addEventListener('click', () => check(b)));
        document.querySelectorAll('[data-enviar]').forEach(b => b.addEventListener('click', () => enviarForm(b)));
        document.getElementById('en-ver-chat')?.addEventListener('click', () => { est.chatVisible = !est.chatVisible; pintar(); });
        document.getElementById('en-ver-pasos')?.addEventListener('click', () => { est.verPasos = !est.verPasos; pintar(); });
        if (document.getElementById('en-chat')) {
            const msgs = document.getElementById('en-msgs');
            est.hist = [];
            burbuja('bot', est.d.modo === 'CHAT' ? 'Hola. Puede registrar los pasos con los botones de arriba. Aquí puede preguntar cómo va el pedido o dictar lo que hizo. ' + guia(est.d) : est.d.resumen);
            document.getElementById('en-enviar').addEventListener('click', enviarTexto);
            document.getElementById('en-texto').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); enviarTexto(); } });
            document.getElementById('en-mic')?.addEventListener('click', () => { desbloquearAudio(); est.usoVoz = true; est.sinHabla = 0; if (est.escuchando && !modeloVoz()) return; escuchar(); });
            document.getElementById('en-voz')?.addEventListener('click', alternarVoz);
            msgs.scrollTop = msgs.scrollHeight;
        }
    }

    /** Saludo corto pensado para escucharse (la guía escrita lista SKUs y es larga para leerla en voz alta). */
    function saludoVoz() {
        const d = est.d;
        if (d.modo !== 'CHAT' && d.modo !== 'CHECK') return d.resumen + ' ¿Qué necesita saber?';
        const pasos = d.acciones.map(a => a.etiqueta.replace(/\s*\(.*\)/, '')).join(', o ');
        const datos = [];
        if (d.acciones.some(a => a.requiereEta)) datos.push('la hora de llegada');
        if (d.acciones.some(a => a.items !== 'NINGUNO')) datos.push('las cantidades');
        if (d.acciones.some(a => a.requiereObservacion)) datos.push('el motivo');
        return 'Hola. Ahora le toca: ' + pasos + '.' + (datos.length ? ' Dígame ' + datos.join(', ') + '.' : ' Dígame qué hizo, o pregunte cómo va el pedido.');
    }

    function alternarVoz() {
        est.voz = !est.voz;
        est.sinHabla = 0;
        const b = document.getElementById('en-voz');
        if (b) b.textContent = est.voz ? '🔊 Voz activada (toque para apagar)' : '🔈 Conversar por voz';
        if (est.voz) {
            desbloquearAudio();   // el toque del usuario permite reproducir audio después
            hablar(saludoVoz());
        } else detenerVoz();
    }

    function burbuja(quien, texto) {
        const m = document.getElementById('en-msgs');
        if (!m) return;
        const div = document.createElement('div');
        div.className = 'en-msg ' + quien;
        div.textContent = texto;
        m.appendChild(div);
        m.scrollTop = m.scrollHeight;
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
        est.propuesta = null;
        pintar();
        const ok = '✔ Registrado: ' + estado(r.data.resultado.estadoActual);
        const ex = document.getElementById('en-exito');
        if (ex) ex.innerHTML = `<div class="en-card"><div class="en-exito">${esc(ok)}</div></div>`;
        hablar('Listo. ' + ok.replace('✔ ', ''));
        return true;
    }

    function mostrarError(msg) {
        const ex = document.getElementById('en-exito');
        if (ex) { ex.innerHTML = `<div class="en-card"><div class="en-error">${esc(msg)}</div></div>`; ex.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        hablar(msg);
    }

    // ========================================================
    // CHAT
    // ========================================================
    function enviarTexto() {
        const ta = document.getElementById('en-texto');
        const t = ta.value.trim();
        if (!t) return;
        ta.value = '';
        entrada(t, false);
    }

    /** Entrada de la persona (escrita o dictada). Con una propuesta pendiente, "sí"/"no" la confirman o descartan. */
    async function entrada(texto, porVoz) {
        if (est.propuesta) {
            if (/^\s*(s[ií]|confirmo|confirmado|dale|ok|correcto|adelante|listo)\b/i.test(texto)) { burbuja('yo', texto); confirmar(); return; }
            if (/^\s*(no|cancela|cancelar|espera|descarta)\b/i.test(texto)) { burbuja('yo', texto); cancelar(); return; }
        }
        burbuja('yo', texto);
        est.hist.push(texto);
        est.propuesta = null;
        document.getElementById('en-propuesta').innerHTML = '';
        const espera = document.createElement('div');
        espera.className = 'en-msg bot';
        espera.textContent = 'Pensando…';
        document.getElementById('en-msgs').appendChild(espera);

        const r = await api('/api/enlace/chat', { mensajes: est.hist });
        espera.remove();
        if (!r.success) {
            burbuja('bot', r.message || 'No pude procesar el mensaje.');
            hablar(r.message || 'No pude procesar el mensaje.');
            return;
        }
        const d = r.data;
        burbuja('bot', d.respuesta);
        if (d.tipo === 'propuesta') {
            est.propuesta = d.propuesta;
            document.getElementById('en-propuesta').innerHTML = `<div class="en-propuesta"><strong>${esc(d.propuesta.etiqueta)}</strong>
                <div class="en-fila"><button class="en-btn ok" id="en-confirmar">✔ Confirmar</button><button class="en-btn sec" id="en-cancelar">Cancelar</button></div></div>`;
            document.getElementById('en-confirmar').addEventListener('click', confirmar);
            document.getElementById('en-cancelar').addEventListener('click', cancelar);
            hablar(d.respuesta + ' Diga confirmo o cancela.');
        } else if (d.tipo === 'faltan' || d.tipo === 'no_entendido') {
            hablar(d.respuesta);   // sigue el diálogo: se escucha la respuesta
        } else {
            est.hist = [];
            hablar(d.respuesta);
        }
    }

    async function confirmar() {
        const p = est.propuesta;
        if (!p || est.ocupado) return;
        const a = est.d.acciones.find(x => x.estadoNuevo === p.estadoNuevo);
        const campo = a && a.items === 'RECEPCION' ? 'cantidadRecibida' : 'cantidadDespachada';
        const cuerpo = {
            estadoNuevo: p.estadoNuevo, viaChat: true, voz: est.usoVoz,
            fechaEstimadaEntrega: p.fechaEstimadaEntrega || undefined,
            observaciones: p.observaciones || undefined,
            items: p.items.length ? p.items.map(i => ({ sku: i.sku, [campo]: i.cantidad, estadoItem: i.danado ? 'DANADO' : 'OK' })) : undefined,
            evidencia: p.numeroGuia ? { numeroGuia: p.numeroGuia } : undefined,
        };
        const ok = await ejecutar(cuerpo, null);   // si falla, la propuesta se conserva para reintentar
        if (ok) est.hist = [];
    }

    function cancelar() {
        est.propuesta = null;
        est.hist = [];
        const z = document.getElementById('en-propuesta');
        if (z) z.innerHTML = '';
        burbuja('bot', 'Listo, no registré nada. Cuénteme de nuevo cuando quiera.');
        hablar('Listo, no registré nada.');
    }

    if (!token) {
        raiz.innerHTML = '<div class="en-vacio"><h2>Enlace no válido</h2></div>';
    } else {
        cargar();
    }
})();
