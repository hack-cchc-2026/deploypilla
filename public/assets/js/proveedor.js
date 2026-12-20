'use strict';
(() => {
    const el = id => document.getElementById(id);
    const token = location.hash.slice(1);
    const etapas = {
        APROBADA: ['Orden recibida', 'Iniciar revisión de stock'],
        EN_REVISION_ORIGEN: ['Revisión de stock', 'Confirmar stock e iniciar preparación'],
        EN_PREPARACION: ['En preparación', 'Confirmar empacado'],
        EMPACADO: ['Empacado', 'Marcar listo para retiro'],
        LISTO_PARA_RETIRO: ['Listo para retiro', 'Confirmar entrega al transportista'],
        ENTREGADO_A_TRANSPORTISTA: ['Entregado al transportista', ''],
    };
    let etapa, timer;
    const fecha = new Intl.DateTimeFormat('es-CL', {dateStyle:'medium', timeStyle:'short', timeZone:'America/Santiago'});
    async function solicitar(ruta = '', datos = {}) {
        const r = await fetch('/api/enlace/proveedor' + ruta, {
            method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({token, ...datos})
        });
        const j = await r.json();
        if (!r.ok || !j.success) {
            if ([403,404,409].includes(r.status)) cerrar(j.message);
            throw new Error(Object.values(j.errors || {}).join(' ') || j.message);
        }
        return j.data;
    }

    function cerrar(mensaje) {
        clearInterval(timer);
        el('pedido').hidden = true;
        el('qr').replaceChildren();
        el('mensaje').textContent = mensaje;
    }

    function chofer() {
        el('nombre').hidden = el('chofer').disabled = !!el('repartidor').value;
    }

    function pintar(d) {
        if (d.finalizado) return cerrar('La gestión de este pedido ya finalizó.');
        etapa = d.estado;
        const parcial = etapa === 'REVISION_CON_DIFERENCIAS';
        const actual = parcial ? 'EN_REVISION_ORIGEN' : etapa;
        const revision = etapa === 'EN_REVISION_ORIGEN';
        const fin = etapa === 'ENTREGADO_A_TRANSPORTISTA';
        el('mensaje').textContent = el('error').textContent = el('comentario').value = '';
        el('pedido').hidden = false;
        el('numero').textContent = d.numero;
        el('obra').textContent = d.obra;
        el('ventana').textContent = fecha.formatRange(new Date(d.desde), new Date(d.hasta)) + ' · Chile';
        el('pasos').replaceChildren();
        const indice = Object.keys(etapas).indexOf(actual);
        Object.keys(etapas).forEach((clave, i) => {
            const li = document.createElement('li');
            li.textContent = parcial && clave === actual ? 'Stock con diferencias' : etapas[clave][0];
            li.dataset.paso = i + 1;
            if (i < indice || fin) li.className = 'hecho';
            else if (i === indice) li.setAttribute('aria-current', 'step');
            el('pasos').append(li);
        });
        el('form').hidden = fin;
        el('salida').hidden = !fin;
        if (fin) return mostrarQr();
        el('titulo').textContent = revision ? 'Cantidad disponible por producto' : 'Materiales';
        el('items').replaceChildren();
        el('confirmar').textContent = parcial ? 'Preparar con el stock disponible' : etapas[actual][1];
        d.items.forEach(it => {
            const fila = document.createElement('label');
            fila.textContent = `${it.sku} · ${it.descripcion} (${it.cantidad} de ${it.solicitada})`;
            if (revision) {
                fila.textContent = `${it.sku} · ${it.descripcion} · Pedido: ${it.solicitada}`;
                const input = document.createElement('input');
                Object.assign(input, {type:'number', min:0, max:it.solicitada, step:'0.01', required:true, value:it.solicitada});
                input.dataset.sku = it.sku;
                fila.append(input);
            }
            el('items').append(fila);
        });
        el('entrega').disabled = el('entrega').hidden = !d.repartidores;
        if (d.repartidores) {
            el('seleccion').hidden = !d.repartidores.length;
            el('repartidor').replaceChildren(new Option('Ingresar nombre', ''));
            d.repartidores.forEach(u => el('repartidor').add(new Option(u.nombre, u.id)));
            chofer();
        }
    }

    async function mostrarQr() {
        try {
            const {ruta} = await solicitar('/qr');
            const qr = qrcode(0, 'M');
            qr.addData(new URL(ruta, location.origin).href);
            qr.make();
            el('qr').innerHTML = qr.createSvgTag({cellSize:4, margin:16, scalable:true});
            timer = setInterval(verificarSalida, 15000);
        } catch (e) {
            el('qr').textContent = 'No se pudo cargar el QR. Actualice la página.';
        }
    }
    async function verificarSalida() {
        if (!timer || document.hidden) return;
        try {
            if ((await solicitar()).finalizado) cerrar('La gestión del proveedor ha finalizado.');
        } catch {
            // Los fallos transitorios se vuelven a consultar en el próximo ciclo.
        }
    }
    document.addEventListener('visibilitychange', verificarSalida);
    const cantidades = () => [...el('items').querySelectorAll('input')];
    const parcial = () => cantidades().some(i => Number(i.value) < Number(i.max));
    el('items').oninput = () => {
        el('confirmar').textContent = parcial() ? 'Informar diferencias de stock' : etapas[etapa][1];
    };
    el('repartidor').onchange = chofer;
    el('form').onsubmit = async event => {
        event.preventDefault();
        if (el('confirmar').disabled) return;
        const datos = {etapa, comentario:el('comentario').value};
        if (etapa === 'EN_REVISION_ORIGEN') {
            datos.items = cantidades().map(i => ({sku:i.dataset.sku, cantidadDespachada:i.value}));
            datos.diferencias = parcial();
        } else if (etapa === 'LISTO_PARA_RETIRO') {
            datos.idRepartidor = el('repartidor').value;
            datos.transportista = datos.idRepartidor ? '' : el('chofer').value;
            datos.numeroGuia = el('guia').value;
        }
        el('confirmar').disabled = true;
        try {
            pintar(await solicitar('/confirmar', datos));
            (el('form').hidden ? el('salida') : el('pasos')).scrollIntoView();
        } catch (e) {
            el('error').textContent = e.message;
        } finally {
            el('confirmar').disabled = false;
        }
    };
    solicitar().then(pintar).catch(e => cerrar(e.message));
})();
