/**
 * ObraSync - Voz para el chat de los agentes (dentro de la aplicación, con sesión)
 *
 * Conversación continua: el agente habla y vuelve a escuchar solo, hasta que la persona apaga la voz.
 *  - Con modelo de audio (servidor con LLM_VOZ_MODEL): se graba el micrófono (corte automático al callar),
 *    el servidor transcribe y el modelo habla. Respaldo: voz del navegador.
 *  - Sin él: reconocimiento y síntesis nativos del navegador.
 * No decide nada: solo convierte voz en texto y texto en voz. La lógica y las validaciones están en el servidor.
 * Requiere HTTPS o localhost para usar el micrófono.
 */

'use strict';

const ObraVoz = {
    SR: window.SpeechRecognition || window.webkitSpeechRecognition,
    TTS: 'speechSynthesis' in window,
    PUEDE_GRABAR: !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.MediaRecorder),

    /**
     * @param {object} o
     * @param {(ruta:string, opciones:object)=>Promise<object>} o.api   función de llamadas (SGR.api)
     * @param {string}  o.rutaHablar     POST {texto}  → {audio: base64 wav}
     * @param {string}  o.rutaEscuchar   POST {audio}  → {texto}
     * @param {boolean} o.modelo         true si el servidor tiene modelo de audio
     * @param {(texto:string)=>void} o.onTexto   lo que dijo la persona (ya transcrito)
     * @param {(texto:string)=>void} o.onEstado  línea de estado (hablando, escuchando…)
     * @param {(msg:string)=>void}   o.onError
     */
    crear(o) {
        const V = this;
        const s = { voz: false, escuchando: false, audio: null, rec: null, detener: null, sinHabla: 0 };
        const modelo = () => !!o.modelo;
        const estado = (t) => o.onEstado && o.onEstado(t || '');

        function micDisponible() { return modelo() ? V.PUEDE_GRABAR : !!V.SR; }

        function desbloquear() {
            try { new Audio('data:audio/wav;base64,UklGRiQAAABXQVZFZm10IBAAAAABAAEAESsAACJWAAACABAAZGF0YQAAAAA=').play().catch(() => {}); } catch { /* nada */ }
            if (V.TTS) { try { speechSynthesis.resume(); } catch { /* nada */ } }
        }

        function parar() {
            if (s.audio) { try { s.audio.pause(); } catch { /* nada */ } s.audio = null; }
            if (V.TTS) speechSynthesis.cancel();
        }

        // Pequeña espera antes de escuchar: el parlante del celular todavía "suena" un instante y el micrófono lo captaría
        function seguir() { if (s.voz) setTimeout(() => { if (s.voz) escuchar(); }, 450); }

        function hablarNavegador(texto) {
            if (!V.TTS) { seguir(); return; }
            speechSynthesis.cancel();
            const u = new SpeechSynthesisUtterance(texto);
            u.lang = 'es-CL';
            u.onend = seguir;
            u.onerror = seguir;
            speechSynthesis.speak(u);
        }

        async function hablarModelo(texto) {
            parar();
            const r = await o.api(o.rutaHablar, { method: 'POST', body: { texto } });
            if (!s.voz) return;
            if (!r || !r.success) { hablarNavegador(texto); return; }
            const a = new Audio('data:audio/wav;base64,' + r.data.audio);
            s.audio = a;
            a.onended = () => { s.audio = null; seguir(); };
            a.onerror = () => { s.audio = null; hablarNavegador(texto); };
            a.play().catch(() => { s.audio = null; hablarNavegador(texto); });
        }

        /** El agente habla (solo con la voz activada). Al terminar, vuelve a escuchar. */
        function hablar(texto) {
            if (!s.voz || !texto) return;
            estado('🔊 El asistente está hablando…');
            if (modelo()) hablarModelo(texto); else hablarNavegador(texto);
        }

        function sinHabla() {
            s.sinHabla++;
            if (s.voz && s.sinHabla < 3) { setTimeout(seguir, 400); return; }
            s.sinHabla = 0;
            estado('⏸ En pausa. Toque el micrófono 🎤 para seguir hablando.');
        }

        function escuchar() {
            if (modelo()) grabar(); else escucharNavegador();
        }

        function escucharNavegador() {
            if (!V.SR || s.escuchando) return;
            const rec = new V.SR();
            rec.lang = 'es-CL';
            rec.interimResults = false;
            let oyo = false;
            rec.onresult = (e) => { oyo = true; s.sinHabla = 0; o.onTexto(e.results[0][0].transcript); };
            rec.onerror = () => { s.escuchando = false; if (!oyo) sinHabla(); };
            rec.onend = () => { s.escuchando = false; if (!oyo) sinHabla(); };
            s.rec = rec;
            s.escuchando = true;
            estado('🎙 Escuchando… hable ahora');
            try { rec.start(); } catch { s.escuchando = false; }
        }

        async function grabar() {
            if (s.escuchando) { if (s.detener) s.detener(); return; }
            parar();
            let stream;
            try {
                // Cancelación de eco, reducción de ruido y control de volumen del propio celular
                stream = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true } });
            }
            catch { o.onError && o.onError('Permita el uso del micrófono para hablar, o escriba su mensaje.'); estado(''); return; }

            const trozos = [];
            const mr = new MediaRecorder(stream);
            const ac = new (window.AudioContext || window.webkitAudioContext)();
            const an = ac.createAnalyser();
            an.fftSize = 1024;
            ac.createMediaStreamSource(stream).connect(an);
            const muestra = new Float32Array(an.fftSize);
            const nivelActual = () => {
                an.getFloatTimeDomainData(muestra);
                let acum = 0;
                for (const v of muestra) acum += v * v;
                return Math.sqrt(acum / muestra.length);
            };
            // Umbral que se adapta al ruido del lugar: los primeros 0,5 s miden el ruido de fondo; se habla cuando se supera ~2,5 veces ese nivel.
            // Termina tras 2 s de silencio (las pausas normales al pensar no cortan la frase) y descarta ruidos sueltos de menos de 0,25 s.
            let ruido = 1, hablo = false, silencio = 0, vozMs = 0;
            const inicio = Date.now();
            const PASO = 80;
            s.escuchando = true;

            const detener = () => { if (mr.state !== 'inactive') mr.stop(); };
            s.detener = detener;
            const reloj = setInterval(() => {
                const t = Date.now() - inicio;
                const nivel = nivelActual();
                if (t < 500) { ruido = Math.min(ruido, Math.max(nivel, 0.002)); return; }
                const umbral = Math.max(0.012, Math.min(ruido, 0.05) * 2.5);
                if (nivel > umbral) {
                    vozMs += PASO; silencio = 0;
                    if (!hablo && vozMs >= 250) { hablo = true; estado('🎙 Le escucho… siga hablando'); }
                } else {
                    if (hablo) silencio += PASO;
                    else { vozMs = 0; ruido = ruido * 0.95 + Math.max(nivel, 0.002) * 0.05; }
                }
                if ((hablo && silencio >= 2000) || t > 25000 || (!hablo && t > 9000)) detener();
            }, PASO);

            mr.ondataavailable = (e) => { if (e.data.size) trozos.push(e.data); };
            mr.onstop = async () => {
                clearInterval(reloj);
                stream.getTracks().forEach(t => t.stop());
                ac.close().catch(() => {});
                s.escuchando = false;
                s.detener = null;
                if (!hablo) { sinHabla(); return; }
                s.sinHabla = 0;
                estado('⏳ Entendiendo lo que dijo…');
                try {
                    const wav = await aWav16k(new Blob(trozos));
                    const r = await o.api(o.rutaEscuchar, { method: 'POST', body: { audio: wav } });
                    if (!r || !r.success) { o.onError && o.onError((r && r.message) || 'No pude entender el audio.'); estado(''); return; }
                    if (!r.data.texto) { o.onError && o.onError('No alcancé a escucharlo. Intente de nuevo.'); sinHabla(); return; }
                    o.onTexto(r.data.texto);
                } catch {
                    o.onError && o.onError('No pude procesar el audio. Intente de nuevo o escriba.');
                    estado('');
                }
            };
            mr.start();
            estado('🎙 Escuchando… hable ahora');
        }

        async function aWav16k(blob) {
            const buf = await blob.arrayBuffer();
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const dec = await ctx.decodeAudioData(buf);
            ctx.close().catch(() => {});
            const off = new OfflineAudioContext(1, Math.max(1, Math.ceil(dec.duration * 16000)), 16000);
            const src = off.createBufferSource();
            src.buffer = dec;
            src.connect(off.destination);
            src.start();
            const pcm = (await off.startRendering()).getChannelData(0);
            // Voz baja o micrófono lejano: se sube el volumen (hasta 10 veces) para que el pico quede cerca del máximo
            let pico = 0;
            for (let i = 0; i < pcm.length; i++) pico = Math.max(pico, Math.abs(pcm[i]));
            if (pico > 0.003 && pico < 0.7) {
                const g = Math.min(10, 0.9 / pico);
                for (let i = 0; i < pcm.length; i++) pcm[i] *= g;
            }
            const wav = new DataView(new ArrayBuffer(44 + pcm.length * 2));
            const txt = (p, t) => { for (let i = 0; i < t.length; i++) wav.setUint8(p + i, t.charCodeAt(i)); };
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

        return {
            micDisponible,
            activa: () => s.voz,
            /** Enciende la conversación por voz (debe llamarse desde un toque del usuario). */
            activar(saludo) { s.voz = true; s.sinHabla = 0; desbloquear(); if (saludo) hablar(saludo); else escuchar(); },
            apagar() {
                s.voz = false; estado(''); parar();
                if (s.rec) { try { s.rec.abort(); } catch { /* nada */ } }
                if (s.detener) s.detener();
                s.escuchando = false;
            },
            /** Toque del micrófono: escuchar una vez (o terminar de grabar). */
            micro() { desbloquear(); s.sinHabla = 0; if (s.escuchando && !modelo()) return; escuchar(); },
            hablar,
            escuchando: () => s.escuchando,
        };
    },
};
