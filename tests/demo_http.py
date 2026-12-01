"""Pruebas y sesión visual de DEMO local; nunca utiliza el servidor dedicado."""
import urllib.request,urllib.parse,urllib.error,http.cookiejar,re,json,subprocess
from html.parser import HTMLParser
from pathlib import Path
base='http://127.0.0.1:8088/index.php?entorno=demo&route='
accounts=json.loads(Path('storage/demo-access.json').read_text(encoding='utf-8'))['accounts']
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

class EditForm(HTMLParser):
 def __init__(self):super().__init__();self.active=False;self.select=None;self.values={}
 def handle_starttag(self,tag,attrs):
  a=dict(attrs)
  if tag=='form':self.active='op-form' in a.get('class','').split()
  if not self.active:return
  if tag=='input' and 'name' in a and a.get('type') not in ['checkbox','radio']:self.values[a['name']]=a.get('value','')
  if tag=='select':self.select=a.get('name')
  if tag=='option' and self.select and ('selected' in a or self.select not in self.values):self.values[self.select]=a.get('value','')
 def handle_endtag(self,tag):
  if tag=='select':self.select=None
  if tag=='form':self.active=False
def login(key):
 c=client();_,b,_=call(c,'login');h=b.decode();cookie=next(x for x in c.jar if x.name.startswith('PIPAS_TLALPAN_'));ident=field(h,'captcha_id')
 subprocess.run(['php','tests/demo_captcha_fixture.php',cookie.name,cookie.value,ident],check=True,capture_output=True)
 a=accounts[key];code,b,url=call(c,'login',{'csrf':field(h,'csrf'),'usuario':a['user'],'password':a['password'],'captcha_id':ident,'captcha_input':'ABC23'})
 check(code==200 and 'entorno=demo' in url and 'route=login' not in url,'login DEMO '+key);return c
c=login('root')
routes=['preparacion','op-inicio','op-catalogos&tipo=vehiculo','op-catalogos&tipo=tarifa','op-catalogos&tipo=contrato','op-entregas','op-facturas','op-reportes','op-config','ps-inicio','ps-buscar&caja=1&q=DEMOSTRACI','usuarios']
for route in routes:
 code,b,_=call(c,route);h=b.decode();check(code==200 and 'Warning' not in h and 'error interno' not in h,'pantalla '+route)
 check('operations.css' not in h,'estilos incluidos en app.css '+route)
 if '<form' in h:check('name="entorno" value="demo"' in h,'formularios conservan DEMO '+route)
 internal=re.findall(r'href="([^"]*index.php\?[^"]*)"',h)
 check(all('entorno=demo' in u or u.endswith('route=login') for u in internal),'enlaces conservan DEMO '+route)
 if route=='preparacion':check('004_operacion_integral.sql' not in h and 'Base conectada' not in h,'sin instrucciones SQL innecesarias')
 if route=='op-inicio':check('op-org-list' in h and 'data-points=' in h,'gráficas y mapa con registros')
 if route=='op-entregas':check('Registrar entrega' in h and 'DEMO-' in h,'recibos pendientes disponibles')
 if route=='op-catalogos&tipo=tarifa':check('name="iva_porcentaje"' in h and 'centésimas' not in h,'IVA en porcentaje comprensible')
for route in ['ps-pdf&id=1','op-pdf&id=1']:
 code,b,_=call(c,route);check(code==200 and b.startswith(b'%PDF'),'PDF demo '+route)
 Path('tmp/'+('demo-recibo.pdf' if route.startswith('ps') else 'demo-soporte.pdf')).write_bytes(b)
for key in ['caja','entregas','finanzas','consulta_operacion']:
 other=login(key);code,_,_=call(other,'usuarios');check(code==403,'DEMO '+key+' no administra')
# Guardar una tarifa utilizada sin modificar su importe comprueba la conversión
# del porcentaje visible a la unidad persistida y la preservación histórica.
edit='op-catalogos&tipo=tarifa&id=1'
_,b,_=call(c,edit);form=EditForm();form.feed(b.decode());values=form.values
check(values['iva_porcentaje']=='16.00','IVA de edición muestra 16.00 por ciento')
code,b,_=call(c,edit,values)
if code!=200:print('Error de formulario:',code,re.findall(r'<div class="alert error"[^>]*>(.*?)</div>',b.decode()))
check(code==200 and 'Registro guardado' in b.decode(),'guardar porcentaje conserva tarifa histórica')
_,b,_=call(c,edit);form=EditForm();form.feed(b.decode());values=form.values
check(values['iva_porcentaje']=='16.00','IVA guardado conserva el porcentaje')
values['iva_porcentaje']='101.00';code,_,_=call(c,edit,values)
check(code==422,'IVA mayor a cien por ciento rechazado')
code,b,_=call(c,'op-excel');check(code==200 and b.startswith(b'PK'),'Excel demo')
css=urllib.request.urlopen('http://127.0.0.1:8088/css/app.css').read().decode();check('.op-welcome{' in css and '.op-launch-grid{' in css,'CSS de operación disponible en URL existente')
# La autenticación de demostración no concede acceso a la base operativa.
r=c.open('http://127.0.0.1:8088/index.php?route=padron')
check('route=login' in r.geturl() and 'entorno=demo' not in r.geturl(),'sesión DEMO aislada del padrón operativo')
for query in ['entorno=otro','entorno[]=demo']:
 try:r=c.open('http://127.0.0.1:8088/index.php?'+query)
 except urllib.error.HTTPError as e:r=e
 check(r.status==404,'entorno inválido rechazado: '+query)
# La sesión visual es exclusiva de esta base DEMO y queda en tmp ignorado por Git.
Path('tmp/demo-browser-session.json').write_text(json.dumps([{'name':x.name,'value':x.value,'domain':x.domain,'path':x.path} for x in c.jar]),encoding='utf-8')
print('TOTAL',count,'comprobaciones DEMO')
