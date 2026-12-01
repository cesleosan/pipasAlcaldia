"""Matriz de autorización real, exclusivamente contra QA local 8089."""
import urllib.request, urllib.parse, urllib.error, http.cookiejar, re, json, subprocess
from pathlib import Path
accounts=json.loads(Path('storage/qa-accounts.json').read_text(encoding='utf-8'))
assert re.fullmatch(r'pipas_tlalpan_test_\d+', accounts['database'])
base='http://127.0.0.1:8089/index.php?route='
count=0
def check(ok,label):
 global count
 if not ok: raise AssertionError(label)
 count+=1
def call(c,route,data=None):
 try: r=c.open(base+route,urllib.parse.urlencode(data,doseq=True).encode() if data is not None else None)
 except urllib.error.HTTPError as e: r=e
 return r.status,r.read().decode('utf-8'),r.geturl()
def field(h,n): return re.search(r'name="'+n+r'" value="([^"]*)"',h).group(1)
def login(a):
 jar=http.cookiejar.CookieJar();c=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
 _,h,_=call(c,'login');cookie=next(x for x in jar if x.name.startswith('PIPAS_TLALPAN_'));ident=field(h,'captcha_id')
 subprocess.run(['php','tests/captcha_fixture.php',cookie.name,cookie.value,ident],check=True,capture_output=True)
 code,h,url=call(c,'login',{'csrf':field(h,'csrf'),'usuario':a['user'],'password':a['password'],'captcha_id':ident,'captcha_input':'ABC23'})
 check(code==200,a['user']+' inicia sesión');return c,h,url
routes=['padron','nuevo','editar&id=1','usuarios','ps-inicio','ps-config','op-inicio','op-facturas','op-config','cuenta']
matrix={
 'root':[200]*10,
 'altas':[200,403,200,403,403,403,403,403,403,200],
 'consulta_padron':[200,403,403,403,403,403,403,403,403,200],
 'caja':[403,403,403,403,200,403,403,403,403,200],
 'entregas':[403,403,403,403,403,403,200,403,403,200],
 'finanzas':[403,403,403,403,403,403,200,200,403,200],
 'consulta_operacion':[403,403,403,403,403,403,200,403,403,200],
}
routes.append('preparacion')
for key in matrix: matrix[key].append(200 if key=='root' else 403)
for key,a in accounts['accounts'].items():
 c,landing,url=login(a)
 expected='ps-inicio' if key=='caja' else ('op-inicio' if key in ['entregas','finanzas','consulta_operacion'] else 'dashboard')
 check('route='+expected in url,key+' inicio por función')
 check('Warning' not in landing,key+' sin avisos PHP')
 for route,status in zip(routes,matrix[key]):
  code,h,_=call(c,route);check(code==status,f'{key} {route}: {code}, esperado {status}')
  if code==200: check('Warning' not in h and 'error interno' not in h,key+' vista válida '+route)
 # Ocultación de enlaces además de la protección de URL.
 if key in ['caja','entregas','finanzas','consulta_operacion']:
  check('href="/index.php?route=padron"' not in landing,key+' sin menú padrón')
 if key not in ['root','finanzas']:
  check('href="/index.php?route=op-facturas"' not in landing,key+' sin menú financiero')
 _,h,_=call(c,'cuenta');csrf=field(h,'csrf')
 if key not in ['root','altas']:
  code,_,_=call(c,'editar&id=1',{'csrf':csrf});check(code==403,key+' POST padrón rechazado')
 if key not in ['root','entregas']:
  code,_,_=call(c,'op-entregas',{'csrf':csrf,'accion':'entregar'});check(code==403,key+' POST entrega rechazado')
 if key not in ['root','finanzas']:
  code,_,_=call(c,'op-facturas',{'csrf':csrf,'accion':'emitir'});check(code==403,key+' POST soporte rechazado')
 if key!='root':
  code,_,_=call(c,'usuarios',{'csrf':csrf,'plantilla':'root'});check(code==403,key+' no se eleva a ROOT')
 code,_,url=call(c,'logout',{'csrf':csrf});check('route=login' in url,key+' cierra sesión')
 print('PASS',key)
print('TOTAL',count,'comprobaciones QA de perfiles')
