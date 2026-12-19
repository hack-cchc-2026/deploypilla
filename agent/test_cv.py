"""Prueba local: Graph y WhatsApp simulados, PDF, OCR, PHP y SQL Server reales."""
import os
import re
import io
import json
import hmac
import base64
import tempfile
import subprocess
from pathlib import Path
from datetime import datetime,timedelta
from email.message import EmailMessage
from email.parser import BytesParser
from email.policy import default
from reportlab.pdfgen.canvas import Canvas
from reportlab.lib.utils import ImageReader
from PIL import Image, ImageDraw, ImageFont
import main as app

if not re.fullmatch('correo_test_[a-z0-9_]+',os.environ['DB_NAME']):
    raise RuntimeError('Se requiere una base aislada')
os.environ.update(GRAPH_MAILBOX='oc@example.invalid',GRAPH_TRUST_STAMP='1',OC_BUYERS='comprador@demo.cl',
                  WA_USERS='{"56900000000":"comprador@demo.cl"}',WA_SECRET='test',WA_TOKEN='test',WA_PHONE_ID='fake',
                  WA_VERSION='test',WA_VERIFY='test')
app.DATA=Path(tempfile.mkdtemp())
db=app.queue()
now=datetime.now(app.TZ)
monday=now.date()+timedelta(days=(7-now.weekday()) or 7)


def fixture(*args):
    return subprocess.check_output(['php','agent/fixture.php',*map(str,args)],text=True)


def pdf(lines,scan=False):
    buf=io.BytesIO()
    c=Canvas(buf,pagesize=(600,800))
    if scan:
        image=Image.new('RGB',(1200,1600),'white')
        draw=ImageDraw.Draw(image)
        font=ImageFont.truetype('/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',36)
        for i,s in enumerate(lines):
            draw.text((70,80+i*70),s,font=font,fill='black')
        c.drawImage(ImageReader(image),0,0,600,800)
    else:
        for i,s in enumerate(lines):
            c.drawString(40,760-24*i,s)
    c.save()
    return buf.getvalue()


class FakeGraph(app.Graph):
    def __init__(self):
        super().__init__()
        self.records=[]

    def get(self,url):
        if '/delta' in url or '/messages/delta' in url:
            n=int(url.split('offset=')[-1]) if 'offset=' in url else 0
            return {'value':self.records[n:],'@odata.deltaLink':self.root+'/delta?offset='+str(len(self.records))}
        if '/messages?' in url:
            return {'value':self.records}
        row=self.records[int(url.split('/messages/')[1].split('?')[0].split('/')[0])]
        if '/attachments/' in url:
            return {'contentBytes':base64.b64encode(row['pdf']).decode()}
        if '/attachments?' in url:
            return {'value':[dict(name='adjunto.pdf',size=len(row['pdf']),id='file')]}
        return row

    def mail(self,sender,body,doc=None,mid=None,verified=True):
        i=len(self.records)
        m=EmailMessage()
        m['To']='proveedor@demo.cl' if not i else 'comprador@demo.cl'
        m['Cc']=self.addr
        m['From']=sender
        m['Subject']='Cerro Verde'
        m['Message-ID']=mid or '<cv-%s@demo.cl>'%i
        if i:
            m['In-Reply-To']='<cv-0@demo.cl>'
        m.set_content(body)
        if doc:
            m.add_attachment(doc,maintype='application',subtype='pdf',filename='adjunto.pdf')
        parsed=BytesParser(policy=default).parsebytes(m.as_bytes())
        assert parsed['Cc']==self.addr
        self.records.append({'id':str(i),'subject':str(parsed['Subject']),'internetMessageId':str(parsed['Message-ID']),
              'conversationId':'Cerro','receivedDateTime':now.isoformat(),'body':{'content':parsed.get_body().get_content()},
              'from':{'emailAddress':{'address':sender}},'sender':{'emailAddress':{'address':sender}},
              'hasAttachments':bool(doc),'pdf':next(parsed.iter_attachments()).get_payload(decode=True) if doc else None,
              'internetMessageHeaders':[{'name':'X-ObraSync-Verified','value':sender}] if verified else []})
        self.sync(db)
        results=app.process(db,self)
        assert results, 'Error de proceso'
        print(results[0])
        return results[0]


fixture('obra')
g=FakeGraph()
doc=pdf(['Orden de compra: OC-CV-101','Obra: Cerro Verde','Proveedor: proveedor@demo.cl',
         'Responsable: Marcela Soto','Plazo: 30',f'Entrega: {monday} 08:00 - 13:00',
         'Item: CEM25 | sacos de cemento 25 kg | 40','Item: PVC | tubos PVC | 12'])
buyer='comprador@demo.cl'
supplier='proveedor@demo.cl'
r=g.mail(buyer,'Orden de compra adjunta',doc)
assert r['status']=='APLICADO'
fixture('approve',r['order'])
assert g.mail(buyer,'Duplicado',doc,'<cv-0@demo.cl>')['status']=='DUPLICADO'
assert g.mail(supplier,'Estado: EN_REVISION_ORIGEN',verified=False)['status']=='REVISION'
for body,attachment in [
    ('Estado: EN_REVISION_ORIGEN\nEntrega: lunes 10:00',None),
    ('Estado: EN_PREPARACION\nDespacho: CEM25 | 40\nDespacho: PVC | 12',None),
    ('El pedido está empacado.',None),
    ('El pedido está listo para retiro.',pdf(['Orden de retiro: RT-482','Materiales Cerro Verde'],True)),
    ('Estado: ENTREGADO_A_TRANSPORTISTA\nRepartidor: repartidor@demo.cl\nConfirmamos la entrega para el lunes a las 11:00',
     pdf(['Guia de despacho: GD-482','Materiales Cerro Verde']))]:
    assert g.mail(supplier,body,attachment)['status']=='APLICADO'
assert g.mail(supplier,'Adjunto',attachment)['status']=='APLICADO'
assert g.mail(supplier,'¿Podrían llamarme?')['status']=='REVISION'
db.close()
db=app.queue()
assert app.setting(db,'delta:'+g.addr).endswith('offset='+str(len(g.records)))
g.sync(db)
assert app.process(db,g)==[]
request={'entry':[{'changes':[{'value':{'metadata':{'phone_number_id':'fake'},'messages':[
    {'from':'56900000000','id':'wa.test','type':'text','timestamp':str(int(now.timestamp())),
     'text':{'body':'¿Qué materiales deberían llegar el lunes a Cerro Verde y en qué estado están?'}}]}}]}]}
raw=json.dumps(request).encode()
assert app.webhook(db,raw,'invalid')==403
assert 'Cerro Verde' not in app.bridge('wa',phone='desconocido',q='OC-CV-101',date=None)['text']
for _ in range(2):
    assert app.webhook(db,raw,'sha256='+hmac.digest(b'test',raw,'sha256').hex())==200
answers=[]
app.process(db,g,lambda phone,text: answers.append(text))
print(answers)
assert len(answers)==1 and all(s in answers[0] for s in ('Cerro Verde','40 sacos','12 tubos','ENTREGADO A TRANSPORTISTA','GD-482','RT-482'))
result=json.loads(fixture('check'))
for key in ('eventos','docs','revisiones','total'):
    result[key]=int(result[key])
print(result)
assert result['estado']=='ENTREGADO_A_TRANSPORTISTA' and result['eventos']>=7
assert result['docs']==3 and result['total']==result['lista']==1 and result['revisiones']==2
print('CERRO VERDE OK')
