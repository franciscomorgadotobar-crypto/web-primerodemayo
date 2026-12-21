const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../app.js'),'utf8');

function mostrar(e) {
  const lineas=source.split('\n');
  const fecha=lineas.filter(linea=>/^  const (esc|MESES|d|fmt) = /.test(linea)).join('\n');
  const funciones=source.slice(source.indexOf('  function fuentesEducacion('), source.indexOf('  // ---------- Router'));
  return vm.runInNewContext(fecha+'\n'+funciones+'\ndetalleEducacion("orfeon")',{
    URL, EDUCACION:[{titulo:'Orfeón',id:'orfeon',...e}],
    bannerPublicacion:(_titulo,_sub,_fondo,_migas,fecha)=>fecha?'<header>'+fecha+'</header>':'',
    fotoDetalle:()=>'', botonesCompartir:()=>'', parrafos:v=>v||'', galeriaDetalle:()=>''
  });
}
test('Educación muestra fecha de publicación, firma y fuentes en el detalle',()=>{
  const html=mostrar({fecha_publicacion:'2026-12-21',autor:'Centro Cultural & Archivo',fuente:'La Nación, 1934 | https://ejemplo.cl/1934#page=11\r\nFondo vecinal',cuerpo:'<p>Cuerpo</p>'});
  assert.match(html,/<header>21 de diciembre, 2026<\/header>/);
  assert.match(html,/<strong>Autor:<\/strong> Centro Cultural &amp; Archivo/);
  assert.match(html,/<p>Cuerpo<\/p><section class="fuentes-educacion"><h2>Fuentes<\/h2>/);
  assert.match(html,/<a href="https:\/\/ejemplo.cl\/1934#page=11">La Nación, 1934<\/a>/);
  assert.match(html,/<li>Fondo vecinal<\/li>/);
});
test('No añade firma ni referencias a una publicación histórica sin esos datos',()=>{
  assert.doesNotMatch(mostrar({cuerpo:'<p>Histórica</p>'}),/autor-educacion|fuentes-educacion|<header>/);
});
test('La fuente escapa HTML y las rutas no web se mantienen como texto',()=>{
  const html=mostrar({autor:'<b>Nombre</b>',fuente:'<img src=x> | javascript:alert(1)\nReferencia | https://usuario:clave@ejemplo.cl/'});
  assert.match(html,/&lt;b&gt;Nombre&lt;\/b&gt;/);
  assert.match(html,/&lt;img src=x&gt; \| javascript:alert\(1\)/);
  assert.doesNotMatch(html,/<(?:img|a)\b/);
});
