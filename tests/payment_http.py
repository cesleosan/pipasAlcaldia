"""HTTP contra la base efímera configurada por start-test.ps1; no usa producción."""
import sys, re, json, urllib.request, urllib.parse, urllib.error, http.cookiejar, subprocess, shutil
from pathlib import Path
base='http://127.0.0.1:8089/index.php?route='
checks=0
def check(value,label):
 global checks
 if not value: raise AssertionError(label)
 checks+=1;print('PASS',label)
def client():
 jar=http.cookiejar.CookieJar(); c=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar));c.jar=jar;return c
def call(c,route,data=None,binary=False):
 try:r=c.open(base+route,urllib.parse.urlencode(data).encode() if data is not None else None)
 except urllib.error.HTTPError as e:r=e
 b=r.read();return r.status,b if binary else b.decode(),r.geturl()
def field(h,name):return re.search(r'name="'+name+r'" value="([^"]*)"',h).group(1)
def login(user,password):
 c=client();_,h,_=call(c,'login')
 cookie=next(x for x in c.jar if x.name.startswith('PIPAS_TLALPAN_'))
 ident=field(h,'captcha_id')
 subprocess.run(['php','tests/captcha_fixture.php',cookie.name,cookie.value,ident],check=True,capture_output=True)
 code,h,url=call(c,'login',{'csrf':field(h,'csrf'),'usuario':user,'password':password,'captcha_id':ident,'captcha_input':'ABC23'})
 check(code==200 and 'dashboard' in url,'login '+user);return c
c=login('pruebas','Test-only-password')
fixture=json.loads(Path('tmp/payment-fixtures.json').read_text())
out=Path('tmp/payment-ui');out.mkdir(exist_ok=True)
for folder in ['css','js','logos']:shutil.copytree(Path('public')/folder,out/folder,dirs_exist_ok=True)
routes={'summary':'ps-inicio','folios':'ps-folios','config':'ps-config','search':'ps-buscar&caja=1&q=1','receipt':'ps-recibo&id='+str(fixture['sale']),'verify':'ps-verificar','detail':'detalle&id=1'}
for key,route in routes.items():
 code,h,_=call(c,route);check(code==200 and 'Warning' not in h and 'error interno' not in h,'render '+key)
 h=h.replace('/css/','css/').replace('/js/','js/').replace('/logos/','logos/')
 (out/(key+'.html')).write_text(h,encoding='utf-8')
_,h,_=call(c,routes['search'])
fid=re.search(r'name="folio"><option value="(\d+)"',h).group(1)
checkout='ps-cobrar&id=1&folio='+fid
code,h,_=call(c,checkout);check(code==200 and 'Confirmar cobro' in h and '$$' not in h,'checkout importes y formulario')
(out/'checkout.html').write_text(h.replace('/css/','css/').replace('/js/','js/').replace('/logos/','logos/'),encoding='utf-8')
code,pdf,_=call(c,'ps-preview&id=1&folio='+fid,binary=True);check(code==200 and pdf.startswith(b'%PDF'),'vista previa autenticada sin cobrar')
req={k:field(h,k) for k in ['csrf','accion','id_padron','id_folio','revision','solicitud']};req['telefono']='5512345678';req['accion']='cobrar'
code,_,_=call(c,checkout,{**req,'csrf':'bad'});check(code==419,'cobro exige CSRF')
code,h,url=call(c,checkout,req);check(code==200 and 'ps-recibo' in url,'POST cobro llega al comprobante')
saved=url
code,h,url=call(c,checkout,req);check(code==200 and url==saved,'POST repetido devuelve mismo comprobante')
sale_id=urllib.parse.parse_qs(urllib.parse.urlsplit(url).query)['id'][0]
code,pdf,_=call(c,'ps-pdf&id='+sale_id,binary=True);check(code==200 and pdf.startswith(b'%PDF'),'PDF autenticado')
code,pdf,_=call(c,'ps-pdf&id='+sale_id+'&copias=3',binary=True);check(code==200 and pdf.startswith(b'%PDF'),'tres ejemplares del mismo cobro')
code,_,_=call(c,'ps-pdf&id='+sale_id+'&copias=4');check(code==422,'rechaza más de tres ejemplares')
code,xlsx,_=call(c,'ps-excel',binary=True);check(code==200 and xlsx.startswith(b'PK'),'Excel real XLSX autenticado')
a=login('altas_test','Test-only-altas-2026')
for route in ['ps-inicio','ps-config','ps-folios','ps-pdf&id='+sale_id,'ps-excel','ps-recibo&id='+sale_id,'ps-preview&id=1&folio='+fid]:
 code,_,_=call(a,route);check(code==403,'ALTAS sin permiso rechazado '+route)
code,html,_=call(a,'editar&id=1')
code,_,_=call(a,checkout,{**req,'csrf':field(html,'csrf')});check(code==403,'ALTAS no puede cobrar por POST')
anon=client();code,_,url=call(anon,'ps-pdf&id='+sale_id);check('route=login' in url,'PDF anónimo exige sesión')
code,h,_=call(c,'ps-verificar&codigo=2268825');check(code==422 and 'anterior' in h,'QR legado da explicación')
print('TOTAL',checks,'HTTP Pago Suministro')
