"""Pruebas sin red ni acceso al buzón institucional."""
import base64
import json
import os
import tempfile
from email.message import EmailMessage
from pathlib import Path
from unittest.mock import patch,Mock
import main
import gmail

main.DATA=Path(tempfile.mkdtemp())
db=main.queue()
os.environ.update(GMAIL_SENDERS='compras@example.org',CORREO_IA_SENDERS='compras@example.org',
                  CORREO_IA='openrouter',LLM_MODEL='test',LLM_API_KEY='token-de-prueba',
                  CORREO_OLLAMA_MODEL='local')
msg=EmailMessage()
msg['From']='compras@example.org'
msg['Authentication-Results']='mx.google.com; dmarc=pass header.from=example.org'
msg['To']='compras2@example.org'
msg['Subject']='Cerro Verde'
msg.set_content('Material solicitado para la obra Cerro Verde\nPrivado: no enviar')
raw=base64.urlsafe_b64encode(msg.as_bytes()).decode()
class Fake(gmail.Gmail):
    def __init__(self):
        self.addr='buzon@example.org'
        self.label='ObraSync'
        self.auth={'since':1}
    def get(self,path,**kw):
        if path=='profile':
            return dict(emailAddress=self.addr,historyId='101')
        if path=='labels':
            return {'labels':[dict(name='ObraSync',id='L')]}
        if path=='messages':
            assert kw['labelIds']=='L'
            return {'messages':[{'id':'a'}]}
        if path=='history':
            assert kw['startHistoryId']=='101'
            return dict(historyId='102',history=[dict(labelsAdded=[
                dict(labelIds=['L'],message={'id':'a'}),dict(labelIds=['L'],message={'id':'b'})])])
        if path.startswith('threads/'):
            return dict(messages=[dict(id='a',labelIds=['L']),dict(id='z',labelIds=['X'])])
        return dict(raw=raw,id=path[-1],threadId='1',internalDate='1800000000000',labelIds=['L'])

g=Fake()
g.sync(db)
g.sync(db)
assert db.execute('select count(*) from jobs').fetchone()[0]==2
m=g.message(dict(id='a',mailbox=g.addr,label='L'))
assert m['related']==['a'] and m['trusted']
assert g.message(dict(id='a',mailbox=g.addr,label='no')) is None
with patch('main.requests.post') as post:
    post.return_value.json.return_value={'choices':[{'message':{'content':'{"obra":"Cerro Verde"}'}}]}
    main.suggest(m)
    assert m['suggestion']['modelo']=='test'
    assert 'Privado' not in str(post.call_args.kwargs['json'])
    local=Mock()
    local.json.return_value={'message':{'content':'{"obra":"Cerro Verde"}'}}
    post.side_effect=[main.requests.Timeout(),local]
    main.suggest(m)
    assert m['suggestion']['modelo']=='local' and not post.call_args.kwargs['headers']
    m['trusted']=False
    main.suggest(m)
    assert post.call_count==3
print('OK Gmail incremental, etiqueta, hilo, duplicados, autorización, OpenRouter y respaldo')
