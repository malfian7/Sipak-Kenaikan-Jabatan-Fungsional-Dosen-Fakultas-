# Persiapan bersama untuk semua uji (dibaca lewat exec dari tiap berkas uji).
import os, re, sys, glob, subprocess, tempfile, requests
B = os.environ.get('TES_BASE', 'http://127.0.0.1:8099')
DBN = os.environ.get('TES_DB', 'sipak_tes')
WORK = os.environ.get('TES_WORK', '')          # salinan aplikasi yang sedang diuji
TMPD = os.environ.get('TES_TMP', tempfile.gettempdir())
MYSQL_CMD = [os.environ.get('TES_MYSQL', 'mysql'), '-h', os.environ.get('TES_HOST', '127.0.0.1')]
if os.environ.get('TES_PORT'): MYSQL_CMD += ['-P', os.environ['TES_PORT']]
MYSQL_CMD += ['-u', os.environ.get('TES_USER', 'root')]
if os.environ.get('TES_PASS'): MYSQL_CMD.append('-p' + os.environ['TES_PASS'])
if not DBN.startswith('sipak_tes'): sys.exit('Nama database uji harus diawali "sipak_tes" (pengaman).')
def mysql_run(q=None, db='__uji__', data=None):
    cmd = MYSQL_CMD + ['--default-character-set=utf8mb4']
    d = DBN if db == '__uji__' else db
    if d: cmd.append(d)
    if q is not None: cmd += ['-N', '-e', q]
    p = subprocess.run(cmd, input=data, capture_output=True)
    return p
def sql(q, db='__uji__'):
    return mysql_run(q, db).stdout.decode('utf-8', 'replace').strip()
ok=0; bad=0
def check(name, cond, extra=''):
    global ok,bad
    if cond: ok+=1; print('  PASS', name)
    else: bad+=1; print('  FAIL', name, extra)
def tok(html):
    m=re.search(r'name="_csrf" value="([^"]+)"',html) or re.search(r'name="csrf-token" content="([^"]+)"',html); return m.group(1) if m else ''
def login(role,nip,pw):
    s=requests.Session(); s.allow_redirects=False
    r=s.get(f'{B}/{role}/{role}_login.php',allow_redirects=False)
    r=s.post(f'{B}/{role}/{role}_login_code.php',data={'_csrf':tok(r.text),f'nip_{role}':nip,f'password_{role}':pw},allow_redirects=False)
    return s,r
def page(s,path,**kw): return s.get(B+path,allow_redirects=False,**kw)
def post(s,path,page_for_token,data=None,token=True):
    d=dict(data or {})
    if token:
        d['_csrf']=tok(s.get(B+page_for_token,allow_redirects=False).text)
    return s.post(B+path,data=d,allow_redirects=False)
