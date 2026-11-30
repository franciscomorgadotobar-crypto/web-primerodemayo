const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const root=path.join(__dirname,'..');
const source=fs.readFileSync(path.join(root,'socio/sw.js'),'utf8');

test('manifest: una app, iconos instalables y accesos internos',()=>{
  const m=JSON.parse(fs.readFileSync(path.join(root,'manifest.webmanifest'),'utf8'));
  assert.equal(m.start_url,'/socio/'); assert.equal(m.scope,'/socio/'); assert.equal(m.display,'standalone');
  for(const size of ['192x192','512x512']) assert(m.icons.some(i=>i.sizes===size&&i.purpose==='any'));
  assert(m.shortcuts.length>0 && m.shortcuts.every(s=>s.url.startsWith('/socio/')));
  for(const p of ['index.html','enlaces/index.html','agendar/index.html','agendar/instagram/index.html','difusion/index.html']) assert(!/rel="manifest"|data-pwa-install|src="\/pwa\.js"/.test(fs.readFileSync(path.join(root,p),'utf8')),p);
});
test('SW: solo almacena fallback neutro y no intercepta POST ni API',async()=>{
  const handlers={},stored=new Map(),writes=[];
  const cache={put:async(k,v)=>{writes.push(k);stored.set(k,v)},match:async k=>stored.get(k)};
  const caches={open:async()=>cache,keys:async()=>['ccpm-socio-offline-antigua','otra-app'],delete:async k=>{assert.equal(k,'ccpm-socio-offline-antigua')}};
  let offline=false;
  const fetch=async req=>{if(offline)throw new Error('offline'); return new Response(req==='/socio/offline.html'?'SIN CONEXIÓN':'RESPUESTA RED',{headers:{'Content-Type':'text/html'}})};
  const self={location:{origin:'https://culturasanbernardo.cl'},addEventListener:(n,fn)=>handlers[n]=fn,skipWaiting:async()=>{},clients:{claim:async()=>{}}};
  vm.runInNewContext(source,{self,caches,fetch,URL,Response});
  let work;handlers.install({waitUntil:p=>{work=p}});await work;
  handlers.activate({waitUntil:p=>{work=p}});await work;
  const request=(pathname,method='GET',mode='navigate')=>{let result;handlers.fetch({request:{url:self.location.origin+pathname,method,mode},respondWith:p=>{result=p}});return result};
  for(const pathname of ['/socio/','/socio/solicitudes.php']) {
    assert.equal(await(await request(pathname)).text(),'RESPUESTA RED');
  }
  assert.equal(request('/'),undefined);
  assert.equal(request('/enlaces/'),undefined);
  assert.equal(request('/entrega/?c=1&t=privado'),undefined);
  assert.equal(request('/agendar/api/solicitar.php','POST','cors'),undefined);
  assert.equal(request('/api/datos.php','GET','cors'),undefined);
  offline=true;
  assert.equal(await(await request('/socio/')).text(),'SIN CONEXIÓN');
  assert.deepEqual(writes,['/socio/offline.html']);
});
