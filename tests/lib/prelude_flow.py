exec(open(os.path.join(HERE, 'lib', 'prelude.py'), encoding='utf-8').read())
DOS='195812311986031025'; PEG='199905042019102001'; P1='195312101987021001'; P2='195912081986011003'
sd,_=login('dosen',DOS,'12345'); sp,_=login('pegawai',PEG,'12345'); s1,_=login('penilai',P1,'12345'); s2,_=login('penilai',P2,'12345')
def act(s,role,path,data=None):
    t=tok(s.get(f'{B}/{role}/{role}_beranda.php?nip_{role}=x',allow_redirects=False).text)
    d=dict(data or {}); d['_csrf']=t
    return s.post(B+path,data=d,allow_redirects=False)
def loc(r): return r.headers.get('Location','')
def flash(s,url):
    r=s.get(B+url,allow_redirects=False); m=re.search(r'id="nx-flash" hidden data-type="(\w+)" data-msg="([^"]*)"',r.text)
    return (m.group(1),m.group(2)) if m else None
