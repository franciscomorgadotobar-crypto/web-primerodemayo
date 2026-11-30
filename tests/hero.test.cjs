const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../app.js'),'utf8');
const css=fs.readFileSync(path.join(__dirname,'../styles.css'),'utf8');
test('El carrusel rota todos los fondos y avanza de actividad con su propio reloj',()=>{
  const start=source.indexOf('        // Las fotos y el convoy tienen relojes independientes');
  const end=source.indexOf('        return;\n      }\n      if (diapos.length < 2)',start);
  assert(start>=0 && end>start);
  const photos=n=>Array.from({length:n},()=>({visible:false,classList:{toggle(_,v){this.owner.visible=v}}})).map(p=>{p.classList.owner=p;return p});
  const diapos=[{photos:photos(3)},{photos:photos(2)},{photos:[]}];
  let tick, active=0, tiempo=0;
  vm.runInNewContext(source.slice(start,end),{caja:{dataset:{intervalo:'12000'}},diapos,$$:(selector,d)=>d.photos,performance:{now:()=>tiempo},rotaTimers:[],setInterval:f=>{tick=f;return 1},clave:()=>'',activar:(_,__,i)=>{active=i},reconciliar:()=>{}});
  const check=(time,i,f)=>{tiempo=time;tick();assert.equal(active,i);assert.deepEqual(diapos[i].photos.map(p=>p.visible),diapos[i].photos.map((_,j)=>j===f));};
  check(0,0,0);check(4100,0,1);check(8100,0,2);check(12001,1,0);check(18100,1,1);check(24001,2,-1);check(36001,0,0);
});
test('El tren cubre la vía completa y su recorrido no depende de las fotos',()=>{
  assert.match(css,/\.rota-via\{position:absolute;left:0;right:0;/);
  assert.match(css,/animation:viaContinua 4\.5s linear infinite;/);
  assert.match(css,/animation-duration:3\.2s/);
  assert.match(css,/@keyframes viaContinua\s*\{\s*from\{transform:translate3d\(-100%,0,0\)\}\s*to\{transform:translate3d\(100cqw,0,0\)\}/);
  const start=source.indexOf('        // Las fotos y el convoy tienen relojes independientes');
  const end=source.indexOf('        return;\n      }\n      if (diapos.length < 2)',start);
  assert.doesNotMatch(source.slice(start,end),/getAnimations|\.style\.|--duracion-via/);
});
