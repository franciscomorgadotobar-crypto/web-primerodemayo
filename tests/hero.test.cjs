const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(require('node:path').join(__dirname,'../app.js'),'utf8');
test('El carrusel rota todos los fondos y avanza de actividad sin detener su reloj',()=>{
  const start=source.indexOf('        // El tren usa una animación CSS nativa');
  const end=source.indexOf('        return;\n      }\n      if (diapos.length < 2)',start);
  assert(start>=0 && end>start);
  const photos=n=>Array.from({length:n},()=>({visible:false,classList:{toggle(_,v){this.owner.visible=v}}})).map(p=>{p.classList.owner=p;return p});
  const diapos=[{photos:photos(3)},{photos:photos(2)},{photos:[]}];
  const anim={animationName:'viaContinua',currentTime:0};
  const loco={style:{removeProperty(){},setProperty(){}},getAnimations:()=>[anim]};
  let tick, active=0;
  vm.runInNewContext(source.slice(start,end),{caja:{dataset:{intervalo:'12000'}},diapos,$:()=>loco,$$:(selector,d)=>d.photos,performance:{now:()=>0},rotaTimers:[],setInterval:f=>{tick=f;return 1},clave:()=>'',activar:(_,__,i)=>{active=i},reconciliar:()=>{}});
  const check=(time,i,f)=>{anim.currentTime=time;tick();assert.equal(active,i);assert.deepEqual(diapos[i].photos.map(p=>p.visible),diapos[i].photos.map((_,j)=>j===f));};
  check(0,0,0);check(4100,0,1);check(8100,0,2);check(12001,1,0);check(18100,1,1);check(24001,2,-1);check(36001,0,0);
});
