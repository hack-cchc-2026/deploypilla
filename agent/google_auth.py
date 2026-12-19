"""Asistente de un solo uso para cliente OAuth de escritorio de Google."""
import base64
import hashlib
import json
import os
import secrets
import sys
import time
from http.server import BaseHTTPRequestHandler, HTTPServer
from urllib.parse import parse_qs, urlencode, urlsplit

import requests
from gmail import API, TOKEN, TOKEN_URL, allowed_mailbox

SCOPE='https://www.googleapis.com/auth/gmail.readonly'
REDIRECT='http://127.0.0.1:8765/'
os.umask(0o077)
client=json.load(sys.stdin)['installed']
verifier=secrets.token_urlsafe(48)
state=secrets.token_urlsafe(32)
challenge=base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).decode().rstrip('=')
params=dict(client_id=client['client_id'],redirect_uri=REDIRECT,response_type='code',
            login_hint=os.environ['GMAIL_MAILBOX'],access_type='offline',prompt='consent',scope=SCOPE,state=state,
            code_challenge=challenge,code_challenge_method='S256')


class Callback(BaseHTTPRequestHandler):
    def log_message(self,*args):
        pass

    def do_GET(self):
        q=parse_qs(urlsplit(self.path).query)
        if q.get('state')!=[state] or self.headers.get('Host')!='127.0.0.1:8765':
            self.send_error(400)
            return
        self.server.finished=True
        try:
            creds={k:client[k] for k in ('client_id','client_secret')}
            res=requests.post(TOKEN_URL,data=dict(creds,code=q['code'][0],redirect_uri=REDIRECT,
                code_verifier=verifier,grant_type='authorization_code'),timeout=20,allow_redirects=False)
            res.raise_for_status()
            token=res.json()
            if SCOPE not in token['scope'].split():
                raise ValueError()
            profile=requests.get(API+'profile',headers={'Authorization':'Bearer '+token['access_token']},
                                 timeout=20,allow_redirects=False)
            profile.raise_for_status()
            email=profile.json()['emailAddress'].lower()
            if not allowed_mailbox(email):
                raise PermissionError()
            tmp=TOKEN.with_suffix('.new')
            tmp.write_text(json.dumps(dict(creds,refresh_token=token['refresh_token'],email=email,since=int(time.time()))))
            tmp.replace(TOKEN)
            self.server.ok=True
            body=b'Gmail conectado a ObraSync en modo de lectura. Puedes cerrar esta ventana.'
        except PermissionError:
            body=b'Cuenta incorrecta. Usa el correo institucional configurado en ObraSync.'
        except Exception:
            body=b'No se completo el acceso. Comprueba Gmail API y los permisos de Google.'
        self.send_response(200 if self.server.ok else 400)
        self.send_header('Content-Type','text/plain')
        self.end_headers()
        self.wfile.write(body)


with HTTPServer(('0.0.0.0',8765),Callback) as server:
    server.timeout=3
    server.ok=False
    server.finished=False
    end=time.time()+300
    print('https://accounts.google.com/o/oauth2/v2/auth?'+urlencode(params),flush=True)
    while time.time()<end and not server.finished:
        server.handle_request()
    sys.exit(0 if server.ok else 1)
