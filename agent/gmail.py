"""Gmail API de solo lectura. El token no se comparte con PHP ni con el modelo."""
import base64
import json
import os
import re
import time
from datetime import datetime, timezone
from email.parser import BytesParser
from email.policy import default
from html.parser import HTMLParser
from pathlib import Path
from urllib.parse import quote

import requests
from extract import digest, extract

DIRECTORY = Path('/var/www/html/storage/correo-ai')
TOKEN = DIRECTORY / 'gmail-oauth.json'
API = 'https://gmail.googleapis.com/gmail/v1/users/me/'
TOKEN_URL = 'https://oauth2.googleapis.com/token'


class Plain(HTMLParser):
    def __init__(self):
        super().__init__()
        self.text = []
        self.skip = 0

    def handle_starttag(self, tag, attrs):
        if tag in ('script','style'):
            self.skip += 1
        if tag in ('br','p','tr','div','li'):
            self.text.append('\n')
        if tag=='td':
            self.text.append('  ')

    def handle_endtag(self, tag):
        if tag in ('script','style'):
            self.skip=max(0,self.skip-1)

    def handle_data(self, data):
        if not self.skip:
            self.text.append(data)


def decode(row, mailbox, related):
    raw=base64.urlsafe_b64decode(row['raw']+'===')
    msg=BytesParser(policy=default).parsebytes(raw)
    addresses=getattr(msg.get('From'),'addresses',())
    sender=addresses[0].addr_spec.lower() if len(addresses)==1 else ''
    # Solo aceptar el resultado del receptor de Gmail y una identidad explícitamente autorizada.
    checks=msg.get_all('Authentication-Results',[])
    result=str(checks[0]).lower().strip() if checks else ''
    domain=sender.partition('@')[2]
    allowed={x.strip().lower() for x in os.getenv('GMAIL_SENDERS','').split(',') if x.strip()}
    trusted=bool(sender in allowed and domain and len(msg.get_all('From',[]))==1
                 and result.startswith('mx.google.com;') and re.search(
                 r'\bdmarc=pass\b[^;]*\bheader\.from='+re.escape(domain)+r'(?=[;\s]|$)',result))
    part=msg.get_body(preferencelist=('plain','html'))
    body=part.get_content() if part else ''
    if part and part.get_content_type()=='text/html':
        parser=Plain()
        parser.feed(body)
        body=''.join(parser.text)
    meta=dict(id=digest(mailbox+':'+str(msg.get('Message-ID') or row['id'])),
              messageId=str(msg.get('Message-ID') or ''),  # crudo: enhebra el acuse (In-Reply-To/References)
              ack=bool(msg.get('X-ObraSync-Ack')),         # acuse propio del sistema: no responderle
              thread=digest(mailbox+':'+row['threadId']),sender=sender,trusted=trusted,
              body=body,subject=str(msg.get('Subject','')),related=related,
              received=datetime.fromtimestamp(int(row['internalDate'])/1000,timezone.utc).isoformat())
    files=[]
    for f in msg.walk():
        if f is part or f.is_multipart():
            continue
        if f.get_content_type()=='application/pdf' or (f.get_filename() or '').lower().endswith('.pdf'):
            files.append({'name':f.get_filename() or 'adjunto.pdf','data':f.get_payload(decode=True) or b''})
            if len(files)>6:
                return dict(meta,docs=[],fields={},issue='Más de seis documentos')
        elif f.get_content_disposition()=='attachment':
            return dict(meta,docs=[],fields={},issue='Adjunto incompatible')
    return extract(meta,files)


def allowed_mailbox(email):
    expected=os.getenv('GMAIL_MAILBOX','').strip().lower()
    return bool(expected and email.strip().lower()==expected)


def linked():
    if not TOKEN.exists():
        return False
    return allowed_mailbox(json.loads(TOKEN.read_text())['email'])


class Gmail:
    def __init__(self):
        self.auth=json.loads(TOKEN.read_text())
        self.addr=self.auth['email']
        if not allowed_mailbox(self.addr):
            raise ValueError('Cuenta distinta de GMAIL_MAILBOX')
        self.expires=0
        self.label=os.getenv('GMAIL_LABEL') or 'ObraSync'

    def get(self,path,**params):
        if self.expires<time.time():
            data={k:self.auth[k] for k in ('client_id','client_secret','refresh_token')}
            res=requests.post(TOKEN_URL,data=dict(data,grant_type='refresh_token'),timeout=25,allow_redirects=False)
            res.raise_for_status()
            self.access=res.json()['access_token']
            self.expires=time.time()+int(res.json()['expires_in'])-90
        res=requests.get(API+path,params=params,headers={'Authorization':'Bearer '+self.access},
                         timeout=40,allow_redirects=False)
        if res.status_code==401:
            self.expires=0
        res.raise_for_status()
        return res.json()

    def sync(self,db):
        from main import setting, save, enqueue
        profile=self.get('profile')
        if profile['emailAddress'].lower()!=self.addr:
            raise ValueError('Cuenta distinta')
        label=next((r['id'] for r in self.get('labels')['labels'] if r['name']==self.label),None)
        if not label:
            raise ValueError('Etiqueta no disponible')
        key='gmail:'+digest(self.addr+':'+label)
        cursor=setting(db,key)
        fresh=not cursor
        token=None
        high=profile['historyId']
        while True:
            params={'maxResults':100}
            if token:
                params['pageToken']=token
            if fresh:
                # Solo mensajes nuevos a partir de la autorización, incluso al recuperar un cursor vencido.
                page=self.get('messages',labelIds=label,q='after:'+str(self.auth['since']),**params)
                rows=page.get('messages',[])
            else:
                try:
                    page=self.get('history',startHistoryId=cursor,historyTypes=['messageAdded','labelAdded'],**params)
                except requests.HTTPError as exc:
                    if exc.response.status_code!=404:
                        raise
                    with db:
                        db.execute('DELETE FROM settings WHERE k=?',(key,))
                    return self.sync(db)
                rows=[]
                for change in page.get('history',[]):
                    for item in change.get('messagesAdded',[])+change.get('labelsAdded',[]):
                        row=item['message']
                        if label in item.get('labelIds',[]) or label in row.get('labelIds',[]):
                            rows.append(row)
                high=page['historyId']
            token=page.get('nextPageToken')
            with db:
                for row in rows:
                    enqueue(db,digest(key+':'+row['id']),'gmail',
                            dict(mailbox=self.addr,id=row['id'],label=label,received=row['id']))
                if not token:
                    save(db,key,high)
                    save(db,'gmail_sync',str(int(time.time())))
                    return

    def message(self,job):
        if job['mailbox']!=self.addr:
            raise ValueError('Cuenta distinta')
        try:
            row=self.get('messages/'+quote(job['id'],safe=''),format='raw')
        except requests.HTTPError as exc:
            if exc.response.status_code==404:
                return None
            raise
        labels=set(row.get('labelIds',[]))
        if job['label'] not in labels or labels.intersection({'SPAM','TRASH','DRAFT','SENT'}):
            return None
        if int(row['internalDate'])//1000<self.auth['since']:
            return None
        thread=self.get('threads/'+quote(row['threadId'],safe=''),format='minimal',fields='messages(id,labelIds)')
        related=[x['id'] for x in thread.get('messages',[]) if job['label'] in x.get('labelIds',[])]
        return decode(row,self.addr,related)
