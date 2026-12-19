"""Gmail IMAP. EXAMINE + BODY.PEEK, UID persistente por cuenta y carpeta."""
import base64
import imaplib
import os
import re
import ssl
import time
from datetime import datetime
from gmail import decode, allowed_mailbox
from extract import digest


def configured():
    return bool(os.getenv('GMAIL_IMAP_PASSWORD') and allowed_mailbox(os.getenv('GMAIL_IMAP_USER','')))


def checked(result):
    status,data=result
    if status!='OK':
        raise RuntimeError('IMAP no disponible')
    return data


class GmailIMAP:
    def __init__(self):
        self.addr=os.environ['GMAIL_IMAP_USER'].lower()
        self.folder=os.getenv('GMAIL_IMAP_FOLDER') or 'INBOX'
        if not configured() or not re.fullmatch(r'[a-zA-Z0-9_./-]+',self.folder):
            raise ValueError('Revisar cuenta o carpeta')

    def connect(self):
        client=imaplib.IMAP4_SSL('imap.gmail.com',993,ssl_context=ssl.create_default_context(),timeout=25)
        try:
            checked(client.login(self.addr,os.environ['GMAIL_IMAP_PASSWORD']))
            checked(client.select(self.folder,readonly=True))
            return client
        except Exception:
            client.shutdown()
            raise

    def sync(self,db):
        from main import setting,save,enqueue
        key='imap:'+digest(self.addr+':'+self.folder)
        with self.connect() as client:
            epoch=str(int(client.response('UIDVALIDITY')[1][0]))
            end=int(client.response('UIDNEXT')[1][0])
            start=int(setting(db,key+':next',end))
            if setting(db,key+':epoch',epoch)!=epoch:
                raise RuntimeError('UIDVALIDITY cambió, revisar cursor')
            with db:
                if start<end:
                    ids=checked(client.uid('SEARCH',None,'UID',f'{start}:{end-1}'))[0].split()
                    for uid in sorted(map(int,ids)):
                        if start<=uid<end:
                            enqueue(db,digest(key+':'+epoch+':'+str(uid)),'gmail',
                                    dict(mailbox=self.addr,id=str(uid),epoch=epoch,folder=self.folder,
                                         received=f'{uid:020d}'))
                save(db,key+':epoch',epoch)
                save(db,key+':next',str(max(start,end)))
                save(db,'gmail_sync',str(int(time.time())))
                save(db,'imap_error','')

    def message(self,job):
        if job.get('mailbox')!=self.addr or job.get('folder')!=self.folder:
            raise ValueError('Buzón o protocolo distinto')
        with self.connect() as client:
            if str(int(client.response('UIDVALIDITY')[1][0]))!=job['epoch']:
                raise ValueError('UID no vigente')
            rows=checked(client.uid('FETCH',job['id'],'(X-GM-THRID INTERNALDATE BODY.PEEK[])'))
            pair=next((x for x in rows if isinstance(x,tuple)),None)
            if not pair:
                raise ValueError('Mensaje no accesible')
            info,raw=pair
            thread=re.search(rb'X-GM-THRID (\d+)',info)[1].decode()
            stamp=re.search(rb'INTERNALDATE "([^"]+)"',info)[1].decode().strip()
            timestamp=datetime.strptime(stamp,'%d-%b-%Y %H:%M:%S %z').timestamp()
            related=checked(client.uid('SEARCH',None,'X-GM-THRID',thread))[0].decode().split()
        row=dict(id=job['epoch']+':'+job['id'],threadId=thread,internalDate=int(timestamp*1000),
                 raw=base64.urlsafe_b64encode(raw).decode())
        return decode(row,self.addr,related)
