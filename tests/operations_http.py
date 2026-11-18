"""Pruebas HTTP exclusivas del servidor de pruebas local 8089."""
import urllib.request,urllib.parse,urllib.error,http.cookiejar,re,json,subprocess
from pathlib import Path
base='http://127.0.0.1:8089/index.php?route='
count=0
def check(ok,label):
 global count
 if not ok:raise AssertionError(label)
 count+=1;print('PASS',label)
def client():
 jar=http.cookiejar.CookieJar();c=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar));c.jar=jar;return c
def call(c,route,data=None):
 try:r=c.open(base+route,urllib.parse.urlencode(data,doseq=True).encode() if data is not None else None)
 except urllib.error.HTTPError as e:r=e
 return r.status,r.read(),r.geturl()
def field(h,n):return re.search(r'name="'+n+r'" value="([^"]*)"',h).group(1)
def login(user,password):
 c=client();_,b,_=call(c,'login');h=b.decode();cookie=next(x for x in c.jar if x.name.startswith('PIPAS_TLALPAN_'));ident=field(h,'captcha_id')
 subprocess.run(['php','tests/captcha_fixture.php',cookie.name,cookie.value,ident],check=True,capture_output=True)
 code,b,url=call(c,'login',{'csrf':field(h,'csrf'),'usuario':user,'password':password,'captcha_id':ident,'captcha_input':'ABC23'});check(code==200 and 'dashboard' in url,'login '+user);return c
c=login('pruebas','Test-only-password');f=json.loads(Path('tmp/operations-fixtures.json').read_text())
out=Path('tmp/operations-ui');out.mkdir(exist_ok=True)
routes=['op-inicio','op-entregas','op-facturas','op-reportes','op-config','op-importar','op-pendientes','op-verificar','op-corregir','op-factura&id='+str(f['invoice'])]
routes+=['op-catalogos&tipo='+k for k in ['organizacion','zona','garza','territorio','vehiculo','tarifa','contrato','periodo']]
for route in routes:
 code,b,_=call(c,route);h=b.decode();check(code==200 and 'error interno' not in h and 'Warning' not in h,'render '+route);(out/(route.replace('&','-').replace('=','-')+'.html')).write_text(h,encoding='utf-8')
code,b,_=call(c,'op-catalogos&tipo=vehiculo&id='+str(f['vehicle']));h=b.decode();check(code==200 and 'Editar registro' in h,'edición precarga datos')
code,b,_=call(c,'op-config',{'accion':'permiso','csrf':'bad','id_usuario':2,'finanzas':1});check(code==419,'CSRF protege configuración')
code,b,_=call(c,'op-inicio',{'accion':'guardar','csrf':field(h,'csrf'),'nombre':'No escribir'});check(code==422,'acción no válida para la ruta rechazada')
code,b,_=call(c,'op-reportes&desde=2026-02-30');check(code==422,'fecha imposible rechazada')
for route in ['op-excel','padron-excel?']:
 route='padron-excel&caja=1' if route.startswith('padron') else route
 code,b,_=call(c,route);check(code==200 and b.startswith(b'PK'),'XLSX real '+route)
code,b,_=call(c,'op-pdf&id='+str(f['invoice']));check(code==200 and b.startswith(b'%PDF'),'PDF autenticado')
code,b,_=call(c,'op-respaldo&id='+str(f['invoice']));check(code==422,'no ofrece cancelación de soporte vigente')
code,b,_=call(c,'op-verificar&codigo=2195451');check(code==422,'QR legado no se interpreta como soporte nuevo')
a=login('altas_test','Test-only-altas-2026')
for route in ['op-inicio','op-config','op-entregas','op-pdf&id='+str(f['invoice']),'op-excel']:
 code,b,_=call(a,route);check(code==403,'sin permiso rechazado '+route)
code,b,url=call(client(),'op-pdf&id='+str(f['invoice']));check('route=login' in url,'anónimo no descarga soporte')
print('TOTAL',count,'HTTP Operación')
