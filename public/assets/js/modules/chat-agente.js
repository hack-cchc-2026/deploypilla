'use strict';

const SGR_ChatAgente = {
    async init() {
        const api = '/api/chat-agente';
        const puedeEnviar = SGR.hasPermission('/chat-agente', 'POST');
        const root = document.createElement('section');
        root.className = 'card chat-oc';
        (document.getElementById('dynamic-content') || document.getElementById('app-content')).replaceChildren(root);
        root.innerHTML = `
            <aside>
                <button class="btn btn-primary" data-nuevo>${SGR.getIcon('plus')} Nuevo chat</button>
                <button class="btn" data-historial aria-expanded="false">${SGR.getIcon('history')} Historial</button>
                <nav aria-label="Mis conversaciones"></nav>
            </aside>
            <section class="co-panel">
                <header>${SGR.getIcon('bot')} <strong>Agente de ObraSync</strong><small>Solo consulta</small></header>
                <div class="co-hilo" role="log" aria-label="Conversación"></div>
                <div class="co-estado" role="status"></div>
                <form>
                    <textarea rows="2" maxlength="1000" required aria-label="Pregunta al agente" placeholder="Pregunta por una orden, obra o proveedor…"></textarea>
                    <button class="btn btn-primary" type="submit" aria-label="Enviar pregunta">${SGR.getIcon('send')}<span>Enviar</span></button>
                </form>
            </section>`;
        const buscar = selector => root.querySelector(selector);
        const nav = buscar('nav'), hilo = buscar('.co-hilo'), estado = buscar('.co-estado');
        const nuevo = buscar('[data-nuevo]'), historial = buscar('[data-historial]');
        const form = buscar('form'), entrada = buscar('textarea');
        const crear = (tag, texto, padre) => {
            const el = document.createElement(tag);
            el.textContent = texto;
            padre.append(el);
            return el;
        };
        let id = null, ocupado = false;
        if (!puedeEnviar) {
            form.remove();
            nuevo.remove();
        }
        function bloquear(valor, texto = '') {
            ocupado = valor;
            estado.textContent = texto;
            nuevo.disabled = entrada.disabled = form.querySelector('button').disabled = valor;
            root.querySelectorAll('nav button, .co-hilo button').forEach(b => b.disabled = valor);
        }
        function mostrarHistorial(abrir) {
            root.classList.toggle('co-abierto', abrir);
            historial.setAttribute('aria-expanded', String(abrir));
        }
        historial.onclick = () => mostrarHistorial(!root.classList.contains('co-abierto'));
        function activar() {
            nav.querySelectorAll('button').forEach(b => b.setAttribute('aria-current', String(Number(b.dataset.id) === id)));
            mostrarHistorial(false);
        }
        function inicio() {
            id = null;
            activar();
            entrada.value = '';
            estado.textContent = '';
            hilo.innerHTML = `<div class="co-inicio">
                <h3>¿Qué quieres revisar?</h3>
                <p>Consulta tus órdenes de compra o compara proveedores con datos del historial logístico.</p>
                <div class="co-ideas"></div>
            </div>`;
            if (puedeEnviar) {
                for (const pregunta of ['¿Qué problemas de proveedores debo revisar primero?', '¿Qué pedidos están en ruta?',
                    '¿Quién informó stock parcial?', '¿Hubo diferencias en recepción?']) {
                    crear('button', pregunta, buscar('.co-ideas')).onclick = () => preguntar(pregunta);
                }
            }
        }
        nuevo.onclick = () => { inicio(); entrada.focus(); };
        function mensaje(texto, mio) {
            const articulo = crear('article', '', hilo);
            articulo.className = mio ? 'co-usuario' : 'co-agente';
            crear('strong', mio ? 'Tú' : 'ObraSync', articulo);
            const cuerpo = crear('p', '', articulo);
            if (mio || !puedeEnviar) {
                cuerpo.textContent = texto;
            } else {
                for (const parte of texto.replace(/\*\*([^*\n]+)\*\*/g, '$1').split(/(\bOC[-_][\p{L}\d][\p{L}\d./_-]*)/iu)) {
                    if (/^OC[-_]/i.test(parte)) {
                        const folio = parte.replace(/\.$/, '');
                        const ver = crear('button', folio, cuerpo);
                        ver.title = 'Consultar esta orden';
                        ver.onclick = () => preguntar(`Detalle de ${folio}`);
                    } else cuerpo.append(parte);
                }
            }
            return articulo;
        }
        async function listar() {
            const r = await SGR.api(api);
            if (!root.isConnected) return;
            if (!r?.success) {
                estado.textContent = r?.message || 'No se pudo cargar el historial.';
                return;
            }
            nav.replaceChildren();
            if (!r.data.length) crear('small', 'Tus conversaciones aparecerán aquí.', nav);
            for (const chat of r.data) {
                const b = crear('button', '', nav);
                b.dataset.id = chat.id;
                crear('span', chat.titulo, b);
                crear('small', chat.fecha.slice(0, 16).replace('T', ' '), b);
                b.onclick = () => abrir(Number(chat.id));
            }
            activar();
        }
        async function abrir(chat) {
            if (ocupado) return;
            bloquear(true, 'Cargando conversación…');
            const r = await SGR.api(`${api}?id=${chat}`);
            if (!root.isConnected) return;
            bloquear(false);
            if (!r?.success) {
                estado.textContent = r?.message || 'No se pudo abrir el chat.';
                return;
            }
            id = chat;
            activar();
            hilo.replaceChildren();
            entrada.value = '';
            for (const turno of r.data) {
                mensaje(turno.pregunta, true);
                mensaje(turno.respuesta, false);
            }
            hilo.lastElementChild?.scrollIntoView({block: 'start'});
        }
        async function preguntar(pregunta) {
            if (!puedeEnviar || ocupado || !pregunta) return;
            buscar('.co-inicio')?.remove();
            const enviado = mensaje(pregunta, true);
            hilo.scrollTop = hilo.scrollHeight;
            entrada.value = '';
            bloquear(true, 'ObraSync está escribiendo…');
            const r = await SGR.api(api, {method: 'POST', body: {id, pregunta}});
            if (!root.isConnected) return;
            if (!r?.success) {
                enviado.remove();
                entrada.value = pregunta;
                bloquear(false, r?.message || 'No se pudo enviar la pregunta.');
                return;
            }
            id = Number(r.data.id);
            const respuesta = mensaje(r.data.respuesta, false);
            bloquear(false);
            respuesta.scrollIntoView({block: 'nearest'});
            if (respuesta.offsetHeight > hilo.clientHeight) hilo.scrollTop = respuesta.offsetTop - hilo.offsetTop;
            await listar();
        }
        form.onsubmit = event => {
            event.preventDefault();
            preguntar(entrada.value.trim());
        };
        entrada.onkeydown = event => {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                form.requestSubmit();
            }
        };
        inicio();
        if (typeof lucide !== 'undefined') lucide.createIcons();
        await listar();
    },
};
