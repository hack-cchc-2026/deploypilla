"""Extracción local de documentos y mensajes. Cualquier ambigüedad requiere revisión."""
import base64
import hashlib
import re
import subprocess
import tempfile
import unicodedata
from datetime import datetime, timedelta
from pathlib import Path
from zoneinfo import ZoneInfo

TZ = ZoneInfo("America/Santiago")


def digest(value):
    return hashlib.sha256(value if isinstance(value, bytes) else value.encode()).hexdigest()


def normal(value):
    return ''.join(c for c in unicodedata.normalize("NFD", value.lower())
                   if not unicodedata.combining(c))


def run(*args):
    return subprocess.run(args, timeout=40, capture_output=True, check=True).stdout.decode()


def pdf(data):
    if len(data) > 12_000_000 or not data.startswith(b'%PDF-'):
        raise ValueError('PDF inválido o mayor a 12 MB')
    with tempfile.TemporaryDirectory() as folder:
        path = Path(folder) / 'oc.pdf'
        path.write_bytes(data)
        pages = int(re.search(r'Pages:\s+(\d+)', run('pdfinfo', path))[1])
        if not 0 < pages <= 25:
            raise ValueError('PDF fuera del límite de páginas')
        parts = []
        for n in range(1, pages+1):
            page = ('-f', str(n), '-l', str(n))
            text = run('pdftotext', '-layout', *page, path, '-')
            if len(text.strip()) < 30:
                image = Path(folder) / 'page'
                run('pdftoppm', *page, '-singlefile', '-scale-to', '2400', '-png', path, image)
                text = run('tesseract', image.with_suffix('.png'), 'stdout', '-l', 'spa')
            if not text.strip():
                raise ValueError('Página sin texto legible')
            parts.append(text)
        return '\n'.join(parts)


def day(text, today):
    text = normal(text)
    dates = re.findall(r'\b(?:\d{4}-\d\d-\d\d|\d\d/\d\d/\d{4})\b', text)
    if dates:
        return datetime.strptime(dates[0], '%d/%m/%Y' if '/' in dates[0] else '%Y-%m-%d').date()
    if re.search(r'\bmanana\b', text):
        return today + timedelta(days=1)
    if re.search(r'\bhoy\b', text):
        return today
    for i, name in enumerate('lunes martes miercoles jueves viernes sabado domingo'.split()):
        if re.search(r'\b'+name+r'\b', text):
            return today + timedelta(days=(i-today.weekday()) % 7)
    return None


def canonical(line):
    """Solo frases afirmativas completas. No inferir de preguntas, negaciones ni citas."""
    phrase = normal(line).rstrip('.')
    statuses = {
        'iniciamos la revision de stock': 'EN_REVISION_ORIGEN',
        'estamos preparando el pedido': 'EN_PREPARACION',
        'el pedido esta empacado': 'EMPACADO',
        'el pedido esta listo para retiro': 'LISTO_PARA_RETIRO',
        'el pedido fue entregado al transportista': 'ENTREGADO_A_TRANSPORTISTA',
    }
    if phrase in statuses:
        return 'Estado: '+statuses[phrase]
    match = re.fullmatch(r'(?:confirmamos (?:la )?entrega|entregaremos|entrega reprogramada|nueva entrega) (?:para )?(?:el )?(.+?) (?:a las |a la )?(\d{1,2}:\d\d)(?: hrs)?', phrase)
    if match and day(match[1],datetime.now(TZ).date()):
        return 'Entrega: '+match[1]+' '+match[2]
    doc = re.fullmatch(r'(orden de compra|orden de retiro|guia de despacho|oc)\s*(?:n[°ºo.]*)?\s*[:#-]?\s+([\w./-]+)',phrase)
    if doc and any(ch.isdigit() for ch in doc[2]):
        return doc[1]+': '+doc[2].upper()
    item = re.fullmatch(r'([A-Za-z0-9._-]+)\s{2,}(.+?)\s{2,}(\d+(?:[.,]\d+)?)',line)
    if item:
        return 'Item: '+' | '.join(item.groups())
    return line


def extract(envelope, files):
    m = dict(envelope, fields={}, docs=[], issue='')
    m['body'] = re.sub(r'(/o/(?:(?:proveedor|recepcion)/gestion|despacho/iniciar))#[a-f0-9]{64}', r'\1', m.get('body') or '', flags=re.I)
    a = m['fields']
    def put(k, v):
        if k in a and a[k] != v:
            raise ValueError('Valores contradictorios en '+k)
        a[k] = v

    def parse(text, fingerprint=None):
        text = '\n'.join(canonical(line.strip()) for line in text.splitlines())
        doc_count = len(m['docs'])
        for line in text.splitlines():
            raw = line.strip()
            if not raw:
                continue
            label, _, value = raw.partition(':')
            label, value = normal(label.strip()), value.strip()
            if label in ('oc','orden de compra','orden de retiro','retiro','guia de despacho','guia'):
                field = {'orden de compra':'oc','orden de retiro':'retiro','guia de despacho':'guia'}.get(label,label)
                if not re.fullmatch(r'[\w./-]{2,50}', value):
                    raise ValueError('Folio no reconocido')
                put(field, value.upper())
            elif label in ('obra','faena','tienda','proyecto'):
                put('obra',value)
            elif label in ('proveedor','repartidor','transportista'):
                put('repartidor' if label=='transportista' else label, value.lower())
            elif label in ('responsable','responsable recepcion'):
                put('responsable',value)
            elif label in ('plazo','plazo pago'):
                put('plazo',int(value.split()[0]))
            elif label in ('entrega','ventana','eta','fecha de entrega','nueva entrega'):
                ref = datetime.fromisoformat(m['received']).astimezone(TZ).date()
                date = day(value,ref)
                times = re.findall(r'\b(\d{1,2}:\d\d)\b',value)
                if not date or len(times) not in (1,2):
                    raise ValueError('Fecha u hora ambigua')
                for k,t in zip(['eta'] if len(times)==1 else ['desde','hasta'],times):
                    put(k,datetime.combine(date,datetime.strptime(t,'%H:%M').time(),TZ).isoformat())
            elif label in ('item','material','despacho','cantidad'):
                cols = [c.strip() for c in value.split('|')]
                qty = cols[-1].replace(',','.')
                if not re.fullmatch(r'\d{1,10}(?:\.\d{1,2})?',qty):
                    raise ValueError('Cantidad no válida')
                if label in ('item','material') and len(cols)==3:
                    a.setdefault('items',[]).append(dict(sku=cols[0],descripcion=cols[1],cantidad=float(qty)))
                elif label in ('despacho','cantidad') and len(cols)==2:
                    a.setdefault('cantidades',[]).append(dict(sku=cols[0],cantidadDespachada=float(qty)))
                else:
                    raise ValueError('Línea de materiales incompleta')
            elif label=='estado':
                put('estado',normal(value).upper().replace(' ','_'))
        if fingerprint:
            for field,pattern in [('retiro','orden de retiro|retiro'),('guia','guia de despacho|guia'),('oc','orden de compra|oc')]:
                if re.search(r'(?m)^\s*(?:'+pattern+r')\s*:',normal(text)):
                    if field=='oc' and len(m['docs'])>doc_count:
                        continue
                    m['docs'].append(dict(type=field.upper(), number=a[field], hash=fingerprint))
            if len(m['docs'])==doc_count:
                raise ValueError('Adjunto sin tipo de documento verificable')
    try:
        body = re.split(r'(?im)^(?:>+|From:|De:|-----Original Message-----|El .+ escribió:)',m['body'])[0]
        for code in re.findall(r'\bOC-[\w-]+',m['subject'],re.I):
            put('oc',code.upper())
        parse(body)
        for f in files:
            data = f['data'] if isinstance(f, dict) else f
            name = f.get('name', 'adjunto.pdf')[:80] if isinstance(f, dict) else 'adjunto.pdf'
            text = pdf(data)
            m.setdefault('attachments',[]).append({'hash':digest(data),'name':name,'text':text[:6000],
                                                   'content':base64.b64encode(data).decode()})
            parse(text, digest(data))
        if any(k in a and k.upper() not in [d['type'] for d in m['docs']] for k in ('retiro','guia')):
            raise ValueError('Falta documento adjunto')
        if 'desde' in a and 'proveedor' not in a:
            raise ValueError('Cambio de ventana requiere revisión de calendario')
        if 'items' in a and 'proveedor' not in a:
            raise ValueError('OC sin proveedor')
        if 'proveedor' in a and not all(k in a for k in ('oc','obra','items','desde','hasta','responsable','plazo')):
            raise ValueError('Faltan datos obligatorios de la OC')
    except (ValueError,IndexError,TypeError,subprocess.SubprocessError,UnicodeError) as exc:
        m['issue'] = str(exc)[:200] if type(exc) is ValueError else 'No se pudo interpretar el adjunto o la fecha'
    return m
