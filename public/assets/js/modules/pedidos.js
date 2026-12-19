'use strict';

const SGR_Pedidos = {
    async init(modulo) {
        const host = document.getElementById('dynamic-content') || document.getElementById('app-content');
        if (!document.getElementById('pedidos-css')) {
            const css = document.createElement('link');
            css.id = 'pedidos-css';
            css.rel = 'stylesheet';
            css.href = '/assets/css/pedidos.css';
            document.head.append(css);
        }
        const root = document.createElement('section');
        host.replaceChildren(root);
        const puedeConsultar = SGR.hasPermission('/pedidos','POST') && SGR.hasPermission('/pedidos','GET');
        this.montar(root, modulo, async () => {
            const respuesta = await SGR.api('/api/' + modulo);
            if (!respuesta?.success) throw new Error();
            return respuesta.data;
        }, puedeConsultar);
    },

    montar(root, modulo, leer, puedeConsultar = false) {
        root.className = 'oc';
        const esc = value => String(value ?? 'Sin informar').replace(/[&<>"']/g,
            c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const fecha = value => value ? new Date(value).toLocaleString('es-CL', {
            day:'numeric', month:'short', hour:'2-digit', minute:'2-digit', timeZone:'America/Santiago'
        }) : 'Por confirmar';
        const buscar = valor => valor.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
        const etiqueta = estado => {
            const color = ({'En ruta':'azul','Entregado':'verde','Atrasado':'rojo','Preparando':'ambar'})[estado] || '';
            return `<span class="oc-tag ${color}">${esc(estado)}</span>`;
        };
        let datos, proveedor = '', estado = '', texto = '';
        let directorio = modulo === 'proveedores';
        const $ = selector => root.querySelector(selector);

        async function cargar() {
            root.innerHTML = '<p role="status">Consultando pedidos…</p>';
            try {
                datos = await leer();
                pintar();
            } catch {
                root.innerHTML = '<p role="alert">No se pudieron consultar los pedidos.</p><button>Reintentar</button>';
                $('button').onclick = cargar;
            }
        }

        function pintar() {
            const lista = datos.pedidos;
            const unicos = campo => [...new Set(lista.map(p => p[campo]))].sort();
            const opciones = (campo, actual) => unicos(campo).map(v =>
                `<option ${actual===v?'selected':''}>${esc(v)}</option>`).join('');
            if (!unicos('proveedor').includes(proveedor)) proveedor = '';
            if (!unicos('estado').includes(estado)) estado = '';
            root.innerHTML = `
                <header><div><small>${esc(datos.empresa)} · SOLO LECTURA ${datos.demo?' · DEMO 19 DIC 2026':''}</small>
                <h2>${directorio?'Proveedores':'Mis pedidos'}</h2></div>
                <button id="oc-refresh">↻ Actualizar</button></header>
                <div class="oc-tabs"><button aria-pressed="${!directorio}">Mis pedidos</button>
                <button aria-pressed="${directorio}">Proveedores</button></div>
                <div class="oc-filtros" ${directorio?'hidden':''}>
                <input type="search" aria-label="Buscar pedido" placeholder="Buscar orden, material u obra" value="${esc(texto)}">
                <select aria-label="Proveedor"><option value="">Todos los proveedores</option>${opciones('proveedor',proveedor)}</select>
                <select aria-label="Estado"><option value="">Todos los estados</option>${opciones('estado',estado)}</select>
                <button>Limpiar</button></div>
                ${puedeConsultar && !directorio ? `<section class="oc-ia">
                    <strong>Agente de pedidos · Ollama local</strong>
                    <div class="oc-acciones">
                        <button>Ver atrasos</button><button>Calcular faltantes por despachar</button><button>Resumen por proveedor</button>
                    </div>
                    <form><input aria-label="Pregunta sobre pedidos" maxlength="500" required
                        placeholder="¿Qué pedidos están atrasados?"><button>Preguntar</button></form>
                    <small></small><div role="status"></div>
                </section>` : ''}
                <div class="oc-lista" aria-live="polite"></div><dialog aria-label="Detalle del pedido"></dialog>`;
            $('#oc-refresh').onclick = cargar;
            function cambiar(verDirectorio, nombre='') {
                directorio = verDirectorio;
                proveedor = nombre;
                estado = texto = '';
                pintar();
            }
            $('.oc-tabs button').onclick = () => cambiar(false);
            $('.oc-tabs button:last-child').onclick = () => cambiar(true);
            $('.oc-filtros button').onclick = () => cambiar(false);
            $('.oc-filtros input').oninput = e => { texto = e.target.value; filas(); };
            $('select').onchange = e => { proveedor = e.target.value; filas(); };
            $('select + select').onchange = e => { estado = e.target.value; filas(); };
            if (!directorio) return filas();
            const nombres = unicos('proveedor');
            $('.oc-lista').innerHTML = '<p>Selecciona un proveedor para consultar sus pedidos.</p><div class="oc-grid">' +
                nombres.map(nombre => {
                    const pedidos = lista.filter(p => p.proveedor === nombre);
                    return `<button><strong>${esc(nombre)} →</strong><br>${pedidos.length} en total · ${pedidos.filter(p=>p.estado!=='Entregado').length} pendientes</button>`;
                }).join('') + '</div>' + (nombres.length?'':'Sin proveedores con pedidos.');
            root.querySelectorAll('.oc-grid button').forEach((b,i) => b.onclick = () => cambiar(false,nombres[i]));
        }

        let consulta = 0;
        function asistente(visibles) {
            const panel = $('.oc-ia');
            if (!panel) return;
            const form = panel.querySelector('form');
            const boton = form.querySelector('button');
            const salida = panel.querySelector('[role=status]');
            const version = ++consulta;
            salida.textContent = '';
            boton.disabled = !visibles.length || visibles.length > 15;
            panel.querySelector('small').textContent = boton.disabled
                ? 'Filtra entre 1 y 15 pedidos para consultar.'
                : `Consulta local sobre ${visibles.length} pedidos visibles. Verifica la respuesta con las fichas.`;
            panel.querySelectorAll('.oc-acciones button').forEach(accion => {
                accion.disabled = boton.disabled;
                accion.onclick = () => {
                    if (boton.disabled) return;
                    form.querySelector('input').value = accion.textContent;
                    form.requestSubmit();
                };
            });
            form.onsubmit = async event => {
                event.preventDefault();
                const pregunta = form.querySelector('input').value.trim();
                if (!pregunta || boton.disabled) return;
                boton.disabled = true;
                salida.textContent = 'Consultando a Ollama…';
                try {
                    const r = await SGR.api('/api/pedidos/consultar', {
                        method:'POST', body:{pregunta, ordenes:visibles.map(p => p.orden)}
                    });
                    if (version !== consulta) return;
                    salida.textContent = r?.success ? r.data.modelo + ' · ' + r.data.herramienta + '\n' + r.data.respuesta
                        : r?.message || 'No se pudo consultar a Ollama.';
                } catch {
                    if (version === consulta) salida.textContent = 'Error al consultar. Vuelve a intentar.';
                } finally {
                    if (version === consulta) boton.disabled = false;
                }
            };
        }

        function filas() {
            const visibles = datos.pedidos.filter(p => (!proveedor || p.proveedor===proveedor)
                && (!estado || p.estado===estado)
                && buscar([p.orden,p.material,p.obra,p.proveedor].join(' ')).includes(buscar(texto.trim())));
            asistente(visibles);
            $('.oc-lista').innerHTML = `<p>${visibles.length} de ${datos.pedidos.length} pedidos · Hora de Santiago</p>` +
                (visibles.length ? `<div class="oc-scroll"><table><thead><tr><th>Orden / Obra</th><th>Proveedor / Material</th>
                <th>Despachado</th><th>Estado</th><th>Llegada</th><th>Detalle</th></tr></thead><tbody>` +
                visibles.map(p => `<tr><td><strong>${esc(p.orden)}</strong><br>${esc(p.obra)}</td>
                <td><strong>${esc(p.proveedor)}</strong><br>${esc(p.material)}</td>
                <td>${esc(p.despachado)} / ${esc(p.cantidad)} ${esc(p.unidad)}</td><td>${etiqueta(p.estado)}</td>
                <td>${fecha(p.llegada)}<br><small>${p.estado==='Entregado'?'Efectiva':'Estimada'}</small></td>
                <td><button aria-label="Ver ${esc(p.orden)}">Ver →</button></td></tr>`).join('') +
                '</tbody></table></div>' : '<p>Sin pedidos para esta selección.</p>');
            root.querySelectorAll('tbody button').forEach((b,i) => b.onclick = () => detalle(visibles[i]));
        }

        function detalle(p) {
            const modal = $('dialog');
            modal.innerHTML = `<header><h2>${esc(p.orden)}</h2><button>Cerrar</button></header>
                ${etiqueta(p.estado)} <strong>${esc(p.proveedor)}</strong>
                <p>Obra ${esc(p.obra)} · ${esc(p.material)}</p>
                <p>Despachado: ${esc(p.despachado)} de ${esc(p.cantidad)} ${esc(p.unidad)}<br>
                Por despachar: ${Number((p.cantidad-p.despachado).toFixed(3))} ${esc(p.unidad)}</p>
                <p>Llegada ${p.estado==='Entregado'?'efectiva':'estimada'}: ${fecha(p.llegada)}</p>
                <p>Conductor: ${esc(p.conductor)}<br>Patente: ${esc(p.patente)}<br>Guía: ${esc(p.guia)}</p>
                <strong>Observaciones</strong><p>${esc(p.nota || 'Sin observaciones')}</p>
                <strong>Historial</strong><ol>${p.historial.map(([t,s])=>`<li>${fecha(t)} · ${esc(s)}</li>`).join('')}</ol>`;
            modal.querySelector('button').onclick = () => modal.close();
            modal.showModal();
        }
        return cargar();
    }
};

