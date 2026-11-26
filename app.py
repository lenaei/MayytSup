"""MayttSup, application SQLite locale. Python 3.9 ou plus récent."""
import contextlib
import datetime as dt
import getpass
import hashlib
import hmac
import json
import os
import re
import secrets
import sqlite3
import sys
import time
import webbrowser
from html import escape
from http.cookies import SimpleCookie
from pathlib import Path
from urllib.parse import parse_qs
from wsgiref.simple_server import make_server
from threading import Timer

ROOT = Path(__file__).resolve().parent
DB = Path(os.environ.get('MAYTTSUP_DB', str(ROOT / 'donnees' / 'mayttsup.sqlite3')))
PAGE = (ROOT / 'page.html').read_text(encoding='utf8')
STEPS = json.loads((ROOT / 'demarches.json').read_text(encoding='utf8'))
DOCS = set(re.findall(r'data-document="([^"]+)"', PAGE))
STATUSES = ('À faire', 'En cours', 'En attente de réponse', 'Terminée', 'Non concerné')
MODES = {'fixe':'Date fixe', 'ouverture':'Depuis l’ouverture de la démarche', 'realisation':'Depuis une démarche réalisée par l’étudiant'}
SCHEMA = """
CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY,first TEXT NOT NULL,last TEXT NOT NULL,email TEXT NOT NULL UNIQUE,salt BLOB NOT NULL,pw BLOB NOT NULL,admin INTEGER NOT NULL DEFAULT 0);
CREATE TABLE IF NOT EXISTS sessions(token TEXT PRIMARY KEY,uid INTEGER REFERENCES users ON DELETE CASCADE,csrf TEXT NOT NULL,expires INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS calendar(step TEXT PRIMARY KEY,mode TEXT NOT NULL,opening TEXT,fixed TEXT,source TEXT,days INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS progress(uid INTEGER REFERENCES users ON DELETE CASCADE,step TEXT,status TEXT NOT NULL,done TEXT,PRIMARY KEY(uid,step));
CREATE TABLE IF NOT EXISTS documents(uid INTEGER REFERENCES users ON DELETE CASCADE,item TEXT,PRIMARY KEY(uid,item));
CREATE TABLE IF NOT EXISTS help_requests(uid INTEGER PRIMARY KEY REFERENCES users ON DELETE CASCADE,requested TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS failures(key TEXT PRIMARY KEY,attempts INTEGER NOT NULL,expires INTEGER NOT NULL);
"""
def connect():
    db = sqlite3.connect(DB, timeout=5)
    db.row_factory = sqlite3.Row
    db.execute('PRAGMA foreign_keys=ON')
    return db

def setup():
    os.umask(0o077)
    DB.parent.mkdir(parents=True, exist_ok=True)
    with contextlib.closing(connect()) as db:
        db.executescript(SCHEMA)

class Problem(Exception):
    def __init__(self, message, panel='connexion', status='400 Bad Request'):
        self.message, self.panel, self.status = message, panel, status

def digest(value):
    return hashlib.sha256(value.encode()).hexdigest()

PBKDF2_TAG = b'pbkdf2-sha256:600000:'

def password_hash(password, salt):
    key = hashlib.pbkdf2_hmac('sha256', password.encode(), salt, 600000)
    return PBKDF2_TAG + key

def matches_password(password, user, panel='connexion'):
    stored = user['pw']
    if len(stored) == len(PBKDF2_TAG) + 32 and stored.startswith(PBKDF2_TAG):
        candidate = password_hash(password, user['salt'])
    else:
        try:
            candidate = hashlib.scrypt(password.encode(), salt=user['salt'], n=32768,
                                       r=8, p=1, maxmem=64*1024**2)
        except (AttributeError, ValueError):
            raise Problem('Ce compte utilise l’ancien format de mot de passe. Pour l’ouvrir, relance MayttSup avec une installation Python prenant en charge scrypt.', panel)
    return hmac.compare_digest(candidate, stored)

def identity(f, panel):
    first,last,email = (f.get(k,'').strip() for k in ('first','last','email'))
    email=email.casefold()
    if not first or not last or max(len(first),len(last))>100 or len(email)>254 or not re.fullmatch(r'[^\s@]+@[^\s@]+\.[^\s@]+',email):
        raise Problem('Vérifie ton nom, ton prénom et ton adresse e-mail.',panel)
    return first,last,email

def create_user(db,f,admin=False):
    first,last,email=identity(f,'inscription')
    pw=f.get('password','')
    if not 12<=len(pw)<=128 or not all((any(c.islower() for c in pw),any(c.isupper() for c in pw),any(c.isdigit() for c in pw),any(not c.isalnum() and not c.isspace() for c in pw))):
        raise Problem('Utilise 12 à 128 caractères avec majuscule, minuscule, chiffre et caractère spécial.','inscription')
    if pw!=f.get('confirm'):
        raise Problem('Les deux mots de passe doivent être identiques.','inscription')
    salt=secrets.token_bytes(16)
    try:
        return db.execute('INSERT INTO users(first,last,email,salt,pw,admin) VALUES(?,?,?,?,?,?)',(first,last,email,salt,password_hash(pw,salt),int(admin))).lastrowid
    except sqlite3.IntegrityError:
        raise Problem('Création impossible avec cette adresse. Si tu as déjà un compte, connecte-toi.','inscription')

def session(db,uid=None):
    token=secrets.token_urlsafe(32)
    db.execute('INSERT INTO sessions VALUES(?,?,?,?)',(digest(token),uid,secrets.token_urlsafe(32),int(time.time())+8*3600))
    return token

def get_tracking(db,uid):
    return {r['step']:{'status':r['status'],'done':r['done']} for r in db.execute('SELECT step,status,done FROM progress WHERE uid=?',(uid,))}

def due(rule,tracking):
    if not rule: return None
    if rule['mode']=='fixe': return rule['fixed']
    base=rule['opening'] if rule['mode']=='ouverture' else tracking.get(rule['source'],{}).get('done')
    if not base: return None
    return (dt.date.fromisoformat(base)+dt.timedelta(days=rule['days'])).isoformat()

def calendar_update(db,f):
    step,mode=f.get('step'),f.get('mode')
    if step not in STEPS or mode not in MODES: raise Problem('Démarche ou règle inconnue.','admin')
    source=f.get('source') if mode=='realisation' else None
    if mode=='realisation' and source not in STEPS: raise Problem('Choisis la démarche de référence.','admin')
    def date_value(key):
        raw=f.get(key,'')
        if not raw: return None
        try:
            day=dt.date.fromisoformat(raw)
            if not 1900<=day.year<=9900: raise ValueError()
        except ValueError: raise Problem('Vérifie la date saisie.','admin')
        return day.isoformat()
    try:
        days=int(f.get('days','0') or 0) if mode!='fixe' else 0
        if not 0<=days<=3650: raise ValueError()
    except ValueError: raise Problem('Le délai doit être compris entre 0 et 3 650 jours.','admin')
    db.execute('INSERT OR REPLACE INTO calendar VALUES(?,?,?,?,?,?)',(step,mode,date_value('opening'),date_value('fixed') if mode=='fixe' else None,source,days))

def field(label,name,kind='text',value='',extra=''):
    return f'<label>{label}<input type="{kind}" name="{name}" value="{escape(str(value),quote=True)}" {extra}></label>'

def panel(key,title,body):
    return f'<section class="panel" id="{key}" hidden><h1>{title}</h1>{body}</section>'

def options(values,selected):
    return ''.join(f'<option value="{escape(k)}" {"selected" if k==selected else ""}>{escape(v)}</option>' for k,v in values.items())

def form(action,body,button,csrf):
    return f'<form class="account-form" method="post" action="/{action}"><input type="hidden" name="csrf" value="{csrf}">{body}<button class="cta" type="submit">{button}</button></form>'

def student_state(db,uid):
    tracking=get_tracking(db,uid)
    rules={r['step']:r for r in db.execute('SELECT * FROM calendar')}
    return {'tracking':tracking,'dates':{k:due(rules.get(k),tracking) for k in STEPS},'documents':[r[0] for r in db.execute('SELECT item FROM documents WHERE uid=?',(uid,))]}

def render(db,sess,user,error=None):
    uid=user['id'] if user else None
    csrf=sess['csrf']
    state=student_state(db,uid)
    state.update(csrf=csrf,signedIn=bool(user))
    rules={r['step']:r for r in db.execute('SELECT * FROM calendar')}
    privacy='<h2>Pourquoi ces données ?</h2><p>Le prénom, le nom, l’adresse e-mail et le mot de passe sont obligatoires pour créer et gérer le compte. La confirmation sert uniquement à vérifier la saisie. Le serveur conserve une empreinte salée du mot de passe, tes statuts, les dates de réalisation et les cases cochées dans une base SQLite locale. Aucun justificatif ni numéro de sécurité sociale n’est demandé.</p><h2>Accès et conservation</h2><p>Le suivi est visible dans ta session. L’administrateur du calendrier configure les échéances. Les personnes ayant accès au fichier de base de données peuvent accéder aux données. Le cookie technique de session expire après huit heures. Les comptes et suivis sont conservés jusqu’à leur suppression dans cette version locale.</p><h2>Tes droits</h2><p>Depuis Mon profil, tu peux consulter, corriger ou supprimer tes données. Tu peux adresser une réclamation à la CNIL. Avant une ouverture au public, l’éditeur doit préciser son identité, son contact, le fondement juridique, la politique de conservation et les modalités d’exercice des droits.</p>'
    pwd=field('Mot de passe','password','password',extra='required autocomplete="current-password" maxlength="128"')
    def names():
        return ''.join(field(label,key,kind,user[key] if user else '',f'required autocomplete="{ac}" maxlength="{limit}"') for label,key,kind,ac,limit in [('Prénom','first','text','given-name',100),('Nom','last','text','family-name',100),('Adresse e-mail','email','email','email',254)])
    request=db.execute('SELECT requested FROM help_requests WHERE uid=?',(uid,)).fetchone()
    help_box=('<p role="status">Ta demande de renseignements est enregistrée.</p>' if request else
              '<p>Demande les tarifs avant de décider. Cette demande est gratuite et transmet ton nom et ton e-mail à l’administrateur.</p>'+form('accompagnement','','Demander les tarifs',csrf))
    if not user:
        nav='<a href="#connexion">Connexion</a>'
        panels=panel('connexion','Connexion',form('connexion',field('Adresse e-mail','email','email',extra='required autocomplete="username"')+pwd,'Se connecter',csrf)+'<p>Première visite ? <a href="#inscription">Créer un compte</a></p>')
        newpw=field('Mot de passe','password','password',extra='required minlength="12" maxlength="128" autocomplete="new-password"')
        confirm=field('Confirmer le mot de passe','confirm','password',extra='required maxlength="128" autocomplete="new-password"')
        panels+=panel('inscription','Créer mon compte',form('inscription',names()+'<small>12 à 128 caractères avec majuscule, minuscule, chiffre et caractère spécial.</small>'+newpw+confirm+'<small>Ces champs servent à créer ton compte local et conserver ton suivi. <a href="#confidentialite">Utilisation de tes données</a></small>','Créer mon compte',csrf)+'<p><a href="#connexion">Déjà inscrit ? Se connecter</a></p>')
    else:
        nav='<a href="#profil">Mon profil</a>'+('<a href="#admin">Administration</a>' if user['admin'] else '')+form('deconnexion','','Déconnexion',csrf)
        initials = escape((user['first'][:1] + user['last'][:1]).upper())
        full_name = escape(user['first'] + ' ' + user['last'])
        badge = '<span class="profile-role">Administrateur</span>' if user['admin'] else ""
        banner = f'<div class="profile-banner">{badge}</div>'
        identity_card = f'<div class="profile-identity"><span class="profile-avatar" aria-hidden="true">{initials}</span><div><h2>{full_name}</h2><p>{escape(user["email"])}</p></div></div>'
        edit = form('profil',names()+pwd,'Enregistrer les modifications',csrf)
        remove = form('supprimer',pwd+'<label><input type="checkbox" required name="accord" value="oui"> Je confirme la suppression définitive.</label>','Supprimer définitivement',csrf)
        actions = '<div class="profile-actions"><details><summary>Modifier mon profil</summary>'+edit+'</details><details class="profile-delete"><summary>Supprimer mon compte</summary><p>La suppression efface le compte et son suivi.</p>'+remove+'</details></div>'
        panels=panel('profil','Mon profil',banner+'<div class="profile-lower">'+identity_card+actions+'</div>')
        if user['admin']:
            body='<p>Choisis une règle par démarche. Une date manquante apparaît comme « Indéterminée » dans les fiches et le suivi.</p>'
            for key,title in STEPS.items():
                r=dict(rules[key]) if key in rules else {}
                conf=f'<input type="hidden" name="step" value="{key}"><label>Type d’échéance<select name="mode">{options(MODES,r.get("mode","fixe"))}</select></label>'
                conf+=field('Ouverture','opening','date',r.get('opening') or '')+field('Échéance fixe','fixed','date',r.get('fixed') or '')
                conf+=f'<label>Démarche de référence<select name="source">{options(STEPS,r.get("source") or key)}</select></label>'+field('Délai en jours','days','number',r.get('days',0),'min="0" max="3650"')
                body+=f'<fieldset class="schedule"><legend>{escape(title)}</legend>'+form('calendrier',conf,'Enregistrer',csrf)+'</fieldset>'
            requests=db.execute('SELECT first,last,email FROM help_requests JOIN users ON users.id=help_requests.uid ORDER BY requested DESC').fetchall()
            if requests:
                items=''.join('<li>'+escape(r['first']+' '+r['last']+' · '+r['email'])+'</li>' for r in requests)
                body='<h2>Demandes d’accompagnement</h2><ul>'+items+'</ul>'+body
            panels+=panel('admin','Calendrier des démarches',body)
    if error:
        msg=f'<p class="error" role="alert">{escape(error.message)}</p>'
        panels=panels.replace(f'id="{error.panel}" hidden>',f'id="{error.panel}" hidden>'+msg)
    out=PAGE.replace('{{NAV}}',nav).replace('{{PANELS}}',panels).replace('{{PRIVACY}}',privacy).replace('{{STATE}}',json.dumps(state,ensure_ascii=True).replace('<','\\u003c'))
    out=out.replace('{{FULLNAME}}',escape(user['first']+' '+user['last']) if user else '').replace('{{HELP}}',help_box if user else '')
    script="""document.querySelectorAll('.schedule form').forEach(f=>{function show(){const m=f.elements.mode.value;for(const [k,on] of Object.entries({fixed:m==='fixe',source:m==='realisation',days:m!=='fixe'})){f.elements[k].closest('label').hidden=!on;}} f.elements.mode.onchange=show;show();});"""
    if error: script+=f"location.hash='{error.panel}';"
    return out.replace('routePreview();\n</script>',script+'routePreview();\n</script>')

def serve(env,start):
    method,path=env['REQUEST_METHOD'],env['PATH_INFO']
    headers=[('Cache-Control','no-store'),('X-Content-Type-Options','nosniff'),('Referrer-Policy','no-referrer'),('X-Frame-Options','DENY')]
    def reply(status,body='',typ='text/html; charset=utf-8'):
        start(status,headers+[('Content-Type',typ)])
        return [body.encode('utf8')]
    # Restrict this development server to its loopback origin (including Host checks).
    port=env['SERVER_PORT']
    if env.get('HTTP_HOST') not in (f'127.0.0.1:{port}',f'localhost:{port}'):
        return reply('403 Forbidden','Hôte non autorisé.')
    if path not in ('/','/export','/inscription','/connexion','/deconnexion','/profil','/supprimer','/suivi','/calendrier','/accompagnement'):
        return reply('404 Not Found','Page inconnue.')
    if method!=('GET' if path in ('/','/export') else 'POST'):
        return reply('405 Method Not Allowed','Méthode indisponible.')
    cookie=SimpleCookie()
    try: cookie.load(env.get('HTTP_COOKIE',''))
    except ValueError: pass
    sid=cookie.get('mayttsup')
    with contextlib.closing(connect()) as db,db:
        now=int(time.time())
        db.execute('DELETE FROM sessions WHERE expires<=?',(now,))
        db.execute('DELETE FROM failures WHERE expires<=?',(now,))
        def set_session(uid=None):
            token=session(db,uid)
            headers.append(('Set-Cookie',f'mayttsup={token}; Path=/; HttpOnly; SameSite=Strict; Max-Age=28800'))
            return db.execute('SELECT * FROM sessions WHERE token=?',(digest(token),)).fetchone()
        sess=db.execute('SELECT * FROM sessions WHERE token=?',(digest(sid.value),)).fetchone() if sid else None
        if sess is None: sess=set_session()
        uid=sess['uid']
        user=db.execute('SELECT * FROM users WHERE id=?',(uid,)).fetchone()
        if path=='/': return reply('200 OK',render(db,sess,user))
        if path=='/export':
            if not user: return reply('403 Forbidden','Connexion requise.')
            data={k:user[k] for k in ('first','last','email')}
            request=db.execute('SELECT requested FROM help_requests WHERE uid=?',(uid,)).fetchone()
            data['demande_accompagnement']=request[0] if request else None
            data['demarches']=get_tracking(db,uid)
            data['documents']=[r[0] for r in db.execute('SELECT item FROM documents WHERE uid=?',(uid,))]
            headers.append(('Content-Disposition','attachment; filename="mes-donnees.json"'))
            return reply('200 OK',json.dumps(data,ensure_ascii=False,indent=2),'application/json')
        try: length=int(env.get('CONTENT_LENGTH') or 0)
        except ValueError: length=-1
        if not 0<=length<=16384: return reply('413 Payload Too Large','Formulaire trop long.')
        try: f={k:v[-1] for k,v in parse_qs(env['wsgi.input'].read(length).decode(),keep_blank_values=True,max_num_fields=24).items()}
        except ValueError: return reply('400 Bad Request','Formulaire invalide.')
        if not hmac.compare_digest(f.get('csrf','').encode(),sess['csrf'].encode()):
            return reply('403 Forbidden','Session expirée. <a href="/">Revenir à MayttSup</a>')
        dest='suivi'
        try:
            if path in ('/inscription','/connexion'):
                if user: return reply('403 Forbidden','Déconnecte-toi pour changer de compte.')
                if path=='/inscription': uid=create_user(db,f)
                else:
                    email=f.get('email','').strip().casefold()
                    key=digest(email)
                    count=db.execute('SELECT attempts FROM failures WHERE key=?',(key,)).fetchone()
                    if count and count[0]>=5: raise Problem('Réessaie après 15 minutes.','connexion','429 Too Many Requests')
                    found=db.execute('SELECT * FROM users WHERE email=?',(email,)).fetchone()
                    if found:
                        valid=matches_password(f.get('password',''),found)
                    else:
                        password_hash(f.get('password',''),bytes(16))
                        valid=False
                    if not valid:
                        db.execute('INSERT INTO failures VALUES(?,1,?) ON CONFLICT(key) DO UPDATE SET attempts=attempts+1',(key,now+900))
                        raise Problem('Adresse e-mail ou mot de passe incorrect.','connexion','403 Forbidden')
                    uid=found['id']
                    db.execute('DELETE FROM failures WHERE key=?',(key,))
                    dest='accueil'
                db.execute('DELETE FROM sessions WHERE token=?',(sess['token'],))
                set_session(uid)
            elif not user: return reply('403 Forbidden','Connexion requise. <a href="/#connexion">Se connecter</a>')
            elif path=='/deconnexion':
                db.execute('DELETE FROM sessions WHERE token=?',(sess['token'],));set_session();dest='accueil'
            elif path=='/accompagnement':
                db.execute('INSERT OR IGNORE INTO help_requests VALUES(?,?)',(uid,dt.date.today().isoformat()))
            elif path=='/calendrier':
                if not user['admin']: return reply('403 Forbidden','Accès réservé à l’administration.')
                calendar_update(db,f);dest='admin'
            elif path in ('/profil','/supprimer'):
                if not matches_password(f.get('password',''),user,'profil'):
                    raise Problem('Vérifie ton mot de passe.','profil','403 Forbidden')
                if path=='/supprimer':
                    if f.get('accord')!='oui': raise Problem('Confirme la suppression.','profil')
                    db.execute('DELETE FROM users WHERE id=?',(uid,));set_session();dest='accueil'
                else:
                    vals=identity(f,'profil')
                    try: db.execute('UPDATE users SET first=?,last=?,email=? WHERE id=?',(*vals,uid))
                    except sqlite3.IntegrityError: raise Problem('Cette adresse est indisponible.','profil')
                    dest='profil'
            elif path=='/suivi':
                if 'document' in f:
                    doc=f['document']
                    if doc not in DOCS or f.get('checked') not in ('1','0'): return reply('400 Bad Request','Document invalide.')
                    if f['checked']=='1': db.execute('INSERT OR IGNORE INTO documents VALUES(?,?)',(uid,doc))
                    else: db.execute('DELETE FROM documents WHERE uid=? AND item=?',(uid,doc))
                else:
                    step,status=f.get('step'),f.get('status')
                    if step not in STEPS or status not in STATUSES: return reply('400 Bad Request','Statut invalide.')
                    old=get_tracking(db,uid).get(step,{})
                    done=(old.get('done') or dt.date.today().isoformat()) if status=='Terminée' else None
                    db.execute('INSERT OR REPLACE INTO progress VALUES(?,?,?,?)',(uid,step,status,done))
                if env.get('HTTP_ACCEPT')=='application/json':
                    return reply('200 OK',json.dumps(student_state(db,uid)),'application/json')
            headers.append(('Location','/#'+dest))
            return reply('303 See Other')
        except Problem as error:
            return reply(error.status,render(db,sess,user,error))

def main():
    setup()
    if '--admin' in sys.argv:
        f={k:input(label+' : ').strip() for k,label in [('first','Prénom'),('last','Nom'),('email','E-mail administrateur')]}
        f['password']=getpass.getpass('Mot de passe (12 caractères, majuscule, minuscule, chiffre, symbole) : ')
        f['confirm']=getpass.getpass('Confirmation : ')
        try:
            with contextlib.closing(connect()) as db,db: create_user(db,f,True)
        except Problem as err: sys.exit(err.message)
        print('Compte administrateur créé.')
        return
    with make_server('127.0.0.1',0,serve) as server:
        url=f'http://127.0.0.1:{server.server_port}/'
        print('MayttSup est ouvert sur '+url+' — Ctrl+C pour arrêter.',flush=True)
        Timer(.4,webbrowser.open,args=(url,)).start()
        server.serve_forever()

if __name__=='__main__': main()
