// Papel del menú, accesibilidad, guía, filtros y ancho a partir del PHP renderizado.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { chromium } from 'playwright';

const [fixture, capturas] = process.argv.slice(2);
let tourPosts = 0;
const files = {
  '/socio/socio.css': ['socio/socio.css', 'text/css; charset=utf-8'],
  '/socio/tour.js': ['socio/tour.js', 'text/javascript; charset=utf-8'],
};
const server = createServer(async (req,res) => {
  try {
    const url = new URL(req.url, 'http://localhost');
    const rol = req.headers.cookie?.match(/rol=(admin|editor|socio)/)?.[1] || 'socio';
    if (url.pathname === '/socio/tour.php' && req.method === 'POST') { tourPosts++; res.writeHead(204); return res.end(); }
    if (files[url.pathname]) {
      const [path, mime] = files[url.pathname];
      res.setHeader('Content-Type',mime); return res.end(await readFile(path));
    }
    let page;
    if(url.pathname === '/socio/index.php') page = 'anon-login';
    if(url.pathname === '/socio/solicitudes.php') page = rol+'-solicitudes';
    if(url.pathname === '/socio/visitas.php') page = rol+'-visitas';
    if(url.pathname === '/socio/inicio.php' && url.searchParams.get('vista')==='bienvenida'){
      const paso = url.searchParams.get('paso') || '1';
      assert.ok(['1','2','3'].includes(paso));
      page = rol+'-guia-'+paso;
    }
    if (!page) { res.writeHead(404); return res.end(); }
    res.setHeader('Content-Type','text/html; charset=utf-8');
    res.end(await readFile(join(fixture,page+'.html')));
  } catch(error) { res.writeHead(500);res.end(error.message); }
});
await new Promise(resolve => server.listen(0,'127.0.0.1',resolve));
const origin = 'http://127.0.0.1:'+server.address().port;
let browser;
try {
  browser = await chromium.launch({headless:true,executablePath:process.env.CCPM_CHROMIUM || undefined});
  for (const width of [320,390,1200]) {
    const context = await browser.newContext({viewport:{width,height:800}});
    await context.route('https://**/*', route => route.abort());
    const page = await context.newPage(), errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const ancho = async () => assert.ok(await page.evaluate(
      () => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Desborde en '+page.url()+' / '+width);
    await page.goto(origin+'/socio/index.php');
    await page.getByRole('heading',{name:'Soy socio',exact:true}).waitFor();
    await ancho();
    await page.goto(origin+'/socio/solicitudes.php');
    await page.getByRole('heading',{name:'Solicitudes de espacios',exact:true}).waitFor();
    await page.getByRole('button',{name:'Más tarde',exact:true}).click();
    await ancho();
    await page.keyboard.press('Tab');
    assert.equal(await page.evaluate(()=>document.activeElement.textContent.trim()),'Ir al contenido');
    await page.keyboard.press('Enter');
    assert.equal(await page.evaluate(()=>document.activeElement.id),'contenido');
    if(capturas) await page.screenshot({path:join(capturas,'solicitudes-'+width+'.png'),fullPage:true});
    const menu = page.getByRole('navigation',{name:'Menú del panel'});
    assert.equal(await menu.getByRole('link',{name:'Agenda y actividades',exact:true}).count(),1);
    assert.equal(await menu.getByRole('link',{name:'Así fue',exact:true}).getAttribute('href'),'contenidos.php?tipo=evento&vista=asi-fue');
    for (const removed of ['Inicio','Actividades','Publicaciones']) assert.equal(await menu.getByRole('link',{name:removed,exact:true}).count(),0);
    await menu.getByRole('link',{name:'Estadísticas web',exact:true}).click();
    await page.getByRole('heading',{name:'Estadísticas web',exact:true}).waitFor();
    await ancho();
    await page.getByRole('combobox',{name:'Días a analizar'}).selectOption('90');
    await page.getByRole('button',{name:'Actualizar',exact:true}).click();
    await page.waitForURL('**/visitas.php?dias=90');
    await menu.getByRole('link',{name:'Guía rápida',exact:true}).click();
    await page.getByText('Paso 1 de 3',{exact:true}).waitFor();
    await menu.getByRole('button',{name:'Tutorial guiado',exact:true}).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByRole('heading',{name:'¿Qué quieres repasar?'}).waitFor();
    assert.equal(await dialog.getByRole('checkbox',{checked:true}).count(),0);
    await dialog.getByRole('button',{name:'Cancelar',exact:true}).click();
    await page.getByRole('link',{name:'Siguiente',exact:true}).click();
    await page.getByText('Paso 2 de 3',{exact:true}).waitFor();
    await page.getByRole('link',{name:'Siguiente',exact:true}).click();
    await page.getByText('Paso 3 de 3',{exact:true}).waitFor();
    await ancho();
    await page.getByRole('link',{name:'Ir al panel',exact:true}).click();
    await page.waitForURL('**/solicitudes.php');
    assert.deepEqual(errors,[]);
    await context.close();
  }
  assert.equal(tourPosts,0,'La guía rápida y «Más tarde» no cambian asignaciones.');
  console.log('Trasbambalinas: recorrido y ancho verificados a 320, 390 y 1200 px.');
} finally {
  if (browser) await browser.close();
  await new Promise(resolve => server.close(resolve));
}
