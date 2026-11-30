const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../socio/ingreso.js'),'utf8');
function boot({pathname='/socio/',standalone=true,reduced=false,storage=new Map()}={}){
  const classes=new Set(),events={},timers=[];
  const root={classList:{add:(...x)=>x.forEach(v=>classes.add(v)),remove:(...x)=>x.forEach(v=>classes.delete(v))}};
  let layer=null;
  const document={documentElement:root,readyState:'loading',addEventListener:(n,fn)=>events[n]=fn,body:{prepend:x=>{layer=x}},createElement:()=>({setAttribute(){},addEventListener(){},remove(){layer=null}})};
  const window={addEventListener:(n,fn)=>events[n]=fn,removeEventListener(){}};
  vm.runInNewContext(source,{location:{pathname},navigator:{},matchMedia:q=>({matches:q.includes('reduced-motion')?reduced:q.includes('standalone')?standalone:false}),sessionStorage:{getItem:k=>storage.get(k),setItem:(k,v)=>storage.set(k,v)},document,window,setTimeout:f=>{timers.push(f);return 1},clearTimeout(){}});
  return {classes,events,timers,get layer(){return layer}};
}
test('solo PWA administrativa, una vez por sesión, y respeta movimiento reducido',()=>{
  for(const opts of [{pathname:'/'},{standalone:false},{reduced:true}]){
    assert.equal(boot(opts).classes.size,0);
  }
  const storage=new Map(), first=boot({storage});
  assert(first.classes.has('ccpm-ingreso'));
  first.events.DOMContentLoaded();
  assert(first.layer.innerHTML.includes('/img/logo.webp'));
  assert(first.layer.innerHTML.includes('ccpm-ingreso-tren'));
  assert(first.classes.has('ccpm-ingreso-listo'));
  first.timers[0]();
  assert.equal(first.classes.size,0);
  assert.equal(first.layer,null);
  assert.equal(boot({storage,pathname:'/socio/solicitudes.php'}).classes.size,0);
});
