// Chrome de pruebas en 8093, sin usar el perfil personal del navegador.
import fs from 'node:fs';
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
let tabs;
for(let attempt=0;attempt<30;attempt++){
 try{tabs=await(await fetch('http://127.0.0.1:8093/json')).json();break;}
 catch(e){if(attempt===29)throw e;await sleep(200);}
}
const tab=tabs.find(t=>t.type==='page');const ws=new WebSocket(tab.webSocketDebuggerUrl);await new Promise((r,j)=>{ws.onopen=r;ws.onerror=j;});
let id=0;const pending=new Map();ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p?.reject(Error(m.error.message)):p?.resolve(m.result);}};
function send(method,params={}){return new Promise((resolve,reject)=>{const n=++id;pending.set(n,{resolve,reject});ws.send(JSON.stringify({id:n,method,params}));});}
await send('Page.enable');await send('Network.enable');
for(const c of JSON.parse(fs.readFileSync('tmp/demo-browser-session.json','utf8')))await send('Network.setCookie',{...c,url:'http://127.0.0.1:8088'});
fs.mkdirSync('tmp/demo-visual',{recursive:true});
const views=['preparacion','op-inicio','op-catalogos&tipo=vehiculo','op-entregas','op-facturas'];
for(const width of [1440,390]){
 await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
 for(const route of views){
  await send('Page.navigate',{url:'http://127.0.0.1:8088/index.php?entorno=demo&route='+route});
  for(let n=0;n<40;n++){await sleep(100);const r=await send('Runtime.evaluate',{expression:'document.readyState',returnByValue:true});if(r.result.value==='complete')break;}
  await sleep(350);
  const state=await send('Runtime.evaluate',{expression:`JSON.stringify({route:location.search,title:document.querySelector('h1')?.textContent,overflow:document.documentElement.scrollWidth>innerWidth+1,padding:document.querySelector('.op-panel')?getComputedStyle(document.querySelector('.op-panel')).paddingLeft:null,mapCanvas:!!document.querySelector('#op-map canvas'),css:[...document.styleSheets].filter(s=>s.href).map(s=>s.href)})`,returnByValue:true});
  const data=JSON.parse(state.result.value);if(!data.title || data.overflow || data.route.includes('route=login'))throw Error('Layout inválido '+JSON.stringify(data));
  if(route==='op-inicio' && !data.mapCanvas)throw Error('Falta la capa visible de servicios');
  const metrics=await send('Page.getLayoutMetrics');const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width,height:metrics.cssContentSize.height,scale:1}});
  fs.writeFileSync('tmp/demo-visual/'+route.replaceAll('&','-').replaceAll('=','-')+'-'+width+'.png',Buffer.from(shot.data,'base64'));console.log('PASS visual',width,route,'padding',data.padding);
 }
}
await send('Browser.close');
