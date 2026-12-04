const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../app.js'),'utf8');
const css=fs.readFileSync(path.join(__dirname,'../styles.css'),'utf8');
function simular(animada=true){
  const start=source.indexOf('        // Un ciclo del tren equivale a una publicación');
  const end=source.indexOf('        return;\n      }\n      if (diapos.length < 2)',start);
  assert(start>=0 && end>start);
  const photos=n=>Array.from({length:n},()=>({visible:false,classList:{toggle(_,v){this.owner.visible=v}}})).map(p=>{p.classList.owner=p;return p});
  const diapos=[{photos:photos(3)},{photos:photos(2)},{photos:photos(1)},{photos:[]}];
  let tick, vuelta, active=0, tiempo=0, duracion;
  const anim={animationName:'viaContinua',currentTime:0,playState:'running'};
  const loco={style:{setProperty(k,v){assert.equal(k,'--duracion-via');duracion=v;}},getAnimations:()=>animada?[anim]:[],addEventListener(k,f){assert.equal(k,'animationiteration');vuelta=f;}};
  vm.runInNewContext(source.slice(start,end),{caja:{dataset:{intervalo:'7000'}},diapos,$:()=>loco,$$:(selector,d)=>d.photos,performance:{now:()=>tiempo},rotaTimers:[],setInterval:f=>{tick=f;return 1},clave:()=>'',activar:(_,__,i)=>{active=i},reconciliar:()=>{}});
  assert.equal(duracion,'7000ms');
  const check=(time,i,f,limite=false)=>{
    anim.currentTime=time;tiempo=animada?time*2:time;
    (limite?vuelta:tick)();
    assert.equal(active,i);assert.deepEqual(diapos[i].photos.map(p=>p.visible),diapos[i].photos.map((_,j)=>j===f));
  };
  check(0,0,0);check(2333,0,0);check(2334,0,1);check(4666,0,1);check(4667,0,2);check(6999,0,2);check(7000,1,0,true);check(10499,1,0);check(10500,1,1);check(13999,1,1);check(14000,2,0,true);check(20999,2,0);check(21000,3,-1,true);check(28000,0,0,true);
}
test('El reloj del tren reparte 1, 2 o 3 fotos en siete segundos y cambia al final de la vuelta',()=>simular());
test('El respaldo conserva los siete segundos si la animación está desactivada',()=>simular(false));
test('La vía llega a los bordes y el tren entra y sale completamente en siete segundos',()=>{
  assert.match(source,/data-rota="asi" data-intervalo="7000"/);
  assert.match(css,/\.rota-via\{position:absolute;left:0;right:0;/);
  assert.match(css,/animation:viaContinua var\(--duracion-via,7000ms\) linear infinite;/);
  assert.match(css,/@keyframes viaContinua\s*\{\s*from\{transform:translate3d\(-100%,0,0\)\}\s*to\{transform:translate3d\(100cqw,0,0\)\}/);
  assert.doesNotMatch(css,/\.hero-rota\[data-rota="asi"\] \.loco\{animation-duration:/);
});

test('Así fue alterna el inicio entre visitas y admite todo el historial sin perder actividades',()=>{
  const start=source.indexOf('  function ordenAsiFue(');
  const end=source.indexOf('  const ordenesAsiFue',start);
  assert(start>=0&&end>start);
  const ordenar=vm.runInNewContext(source.slice(start,end)+'\nordenAsiFue');
  const lista=Array.from({length:12},(_,i)=>({id:String(i+1)}));
  const ids=a=>Array.from(a,x=>x.id);
  let previo=[], vistos=new Set();
  for(let v=0;v<12;v++){
    const actual=ids(ordenar(lista,previo,'',()=>0.42));
    assert.equal(new Set(actual).size,lista.length);
    assert.notEqual(actual[0],previo[0]);vistos.add(actual[0]);previo=actual;
  }
  assert.equal(vistos.size,lista.length);
  const otro=ids(ordenar(lista,[],previo[0],()=>0.42));
  assert.notEqual(otro[0],previo[0]);
  assert.deepEqual(ids(ordenar([{id:'a'}],['a'],'a')),['a']);
  assert.equal(ordenar([],['a']).length,0);
  assert.deepEqual(ids(ordenar([{id:'b'},{id:'c'}],['a','b'])).sort(),['b','c']);
  assert.match(source,/archivoHero\.slice\(0,6\)/);
  assert.match(source,/"Así fue", 4\)/);
  assert.doesNotMatch(source,/data-carrusel-auto|carrusel-pausa/);
});

test('Las actividades sin hora muestran solo la fecha, sin texto de horario pendiente',()=>{
  const start=source.indexOf('  const horaTxt =');
  const end=source.indexOf('\n',source.indexOf('  const fechaHoraTxt =',start));
  assert(start>=0&&end>start);
  const f=vm.runInNewContext(source.slice(start,end)+'\n({horaTxt,fechaHoraTxt})',{textoFecha:()=> '13 de diciembre, 2026'});
  assert.equal(f.horaTxt({hora:''}),'');
  assert.equal(f.fechaHoraTxt({hora:''}),'13 de diciembre, 2026');
  assert.equal(f.fechaHoraTxt({hora:'20:00',horaFin:'22:00'}),'13 de diciembre, 2026 · 20:00–22:00 h');
  assert.equal(f.horaTxt({hora:'20:00'}),'20:00 h');
  assert.doesNotMatch(source,/Horario por confirmar|Hora por confirmar/);
});

test('Las categorías tienen carruseles y el filtro reinicia la página',()=>{
  for(const n of ['En exhibición','Futuras exposiciones','Exposiciones anteriores','Programación','Actividades realizadas','Materiales y programas','Noticias']) assert(source.includes('"' + n + '"'));
  assert.match(source,/pista\.ccpmCarrusel\?\.\(true\)/);
  assert.match(source,/Math\.min\(Number\(pista\.dataset\.columnas\)/);
  assert.match(source,/touchend/);
  assert.match(source,/data-volver/);
  assert.match(source,/history\.back\(\)/);
});
