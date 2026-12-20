'use strict';
const CorreoAI = {
    init() {
        const host = document.getElementById('dynamic-content') || document.getElementById('app-content');
        const root = document.createElement('section');
        root.className = 'card';
        host.replaceChildren(root);
        const esc = v => SGR_Router.esc(v ?? '');
        const cargar = async () => {
            const r = await SGR.api('/api/correo-ai');
            if (!root.isConnected) return;
            if (!r?.success) {
                root.textContent = 'No se pudo cargar la bandeja.';
                return;
            }
            const d = r.data;
            root.innerHTML = `<div class="card-header"><h3>Correo y revisión</h3>
                <button class="btn btn-secondary" data-refresh>Actualizar</button></div>
                <div class="card-body"><p>${esc(d.Pendientes)} por revisar · ${esc(d.Aplicados)} aplicados · ${esc(d.Total)} recibidos</p>
                ${d.alertas.map(a => '<p><strong>'+esc(a.NumeroOC)+'</strong> · '+[
                  +a.Atraso?'Atrasado':'',+a.Cambio?'Entrega fuera de ventana':'',+a.SinRetiro?'Falta retiro':'',+a.SinGuia?'Falta guía':''
                ].filter(Boolean).join(' · ')+'</p>').join('')}
                <div class="table-container"><table><thead><tr><th>Correo</th><th>Estado</th><th>Resultado</th><th>Revisión</th></tr></thead>
                <tbody>${d.mensajes.map(m => `<tr><td><details><summary>${esc(m.Asunto || '(sin asunto)')}</summary>
                  <p style="white-space:pre-wrap;overflow-wrap:anywhere">${esc(m.Extracto)}</p>
                  <p style="overflow-wrap:anywhere">${esc(m.Campos)}</p>
                  ${m.Sugerencia ? '<p>Sugerencia local sin validar · '+esc(m.Sugerencia)+'</p>' : ''}
                  ${(m.AdjuntosArchivos || []).map(a => `<p><a href="/correo-ai/adjunto?id=${+a.IdAdjuntoCorreo}" target="_blank" rel="noopener">📎 ${esc(a.NombreArchivo)}</a> <small>${esc(a.ContentType)}</small></p>`).join('')}
                  ${JSON.parse(m.Adjuntos || '[]').map(a=>'<pre style="white-space:pre-wrap">'+esc(a.text)+'</pre>').join('')}</details>${esc(m.Remitente)}
                  <br><small>${esc(m.FechaCreacion)}</small></td><td>${esc(m.Estado)}</td>
                  <td>${esc(m.NumeroOC)} ${esc(m.Motivo)}</td><td>
                  ${m.Estado==='REVISION' && SGR.hasPermission('/correo-ai','POST') ?
                    `<button class="btn btn-secondary" data-id="${+m.IdCorreoAI}" data-action="REINTENTAR">Reintentar</button>
                     <button class="btn btn-secondary" data-id="${+m.IdCorreoAI}" data-action="RESUELTO">Marcar revisado</button>` : ''}</td></tr>`).join('')}
                </tbody></table></div>${d.mensajes.length?'Últimos 100 correos, con prioridad para los pendientes.':'Aún no hay mensajes procesados.'}</div>`;
        };
        root.onclick = async e => {
            const b=e.target.closest('button');
            if (!b) return;
            if (b.dataset.action) {
                b.disabled=true;
                const r=await SGR.api('/api/correo-ai',{method:'POST',body:{id:+b.dataset.id,estado:b.dataset.action}});
                if (!r?.success) SGR.toast(r?.message || 'Error de revisión','error');
            }
            await cargar();
        };
        cargar();
        const timer=setInterval(() => {
            if (!root.isConnected) return clearInterval(timer);
            if (!root.querySelector('details[open]')) cargar();
        },30000);
    }
};
