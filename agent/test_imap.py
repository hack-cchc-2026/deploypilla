import os
import sqlite3
from unittest.mock import MagicMock, patch
from email.message import EmailMessage
from tempfile import TemporaryDirectory
from pathlib import Path
import main
from gmail_imap import GmailIMAP
os.environ.update(GMAIL_IMAP_USER='test@example.org',GMAIL_MAILBOX='test@example.org',GMAIL_IMAP_PASSWORD='fake')
with TemporaryDirectory() as path, patch('gmail_imap.imaplib.IMAP4_SSL') as mock:
    main.DATA=Path(path)
    db=main.queue()
    server=mock.return_value
    server.login.return_value=server.select.return_value=('OK',[])
    server.__enter__.return_value=server
    end=101
    server.response.side_effect=lambda key:(key,[b'1' if key=='UIDVALIDITY' else str(end).encode()])
    agent=GmailIMAP()
    agent.sync(db)
    assert not server.uid.called
    server.select.assert_called_with('INBOX',readonly=True)
    end=102
    server.uid.return_value=('OK',[b'101'])
    agent.sync(db)
    agent.sync(db)
    import json
    jobs=db.execute('SELECT payload FROM jobs').fetchall()
    assert len(jobs)==1
    msg=EmailMessage()
    msg['From']='test@example.org'
    msg['Subject']='Prueba'
    msg.set_content('Obra: Cerro Verde')
    server.uid.side_effect=[('OK',[(b'1 (X-GM-THRID 333 INTERNALDATE "19-Dec-2026 10:00:00 -0300"',msg.as_bytes())]),('OK',[b'101'])]
    m=agent.message(json.loads(jobs[0][0]))
    assert m['fields']['obra']=='Cerro Verde' and not m['trusted']
    assert 'BODY.PEEK[]' in server.uid.call_args_list[-2].args[-1]
    print('IMAP OK')
