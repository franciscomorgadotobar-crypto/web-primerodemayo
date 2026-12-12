// Chromium contra HTML generado por las rutas PHP reales con sesiones sintéticas.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { chromium } from 'playwright';

const fixture = process.argv[2];
const capturas = process.argv[3];
let tourPosts = 0;
const files = {
  '/socio/socio.css': ['socio/socio.css', 'text/css; charset=utf-8'],
  '/socio/tour.js': ['socio/tour.js', 'text/javascript; charset=utf-8'],
  '/img/logo.webp': ['img/logo.webp', 'image/webp'],
};
const server = createServer(async (req,res) => {
  try {
    const url = new URL(req.url, 'http://localhost');
    const rol = req.headers.cookie?.match(/rol=(admin|editor|socio)/)?.[1] || 'socio';
    if (url.pathname === '/socio/tour.php' && req.method === 'POST') {
      tourPosts++; res.writeHead(204); return res.end();
    }
    if (url.pathname === '/socio/index.php') {
      res.setHeader('Content-Type', 'text/html; charset=utf-8'); return res.end(await readFile(join(fixture,'anon-login.html')));
    }
    if (url.pathname === '/socio/inicio.php') {
      const vista = url.searchParams.get('vista') || 'inicio';
      const permitidas = ['inicio','actividades','publicaciones','comunicaciones','cuenta','ayuda','bienvenida'];
      assert.ok(permitidas.includes(vista));
      const paso = vista === 'bienvenida' ? '-' + (url.searchParams.get('paso') || '1') : '';
      assert.ok(['','-1','-2','-3'].includes(paso));
      const accion = vista === 'publicaciones' && url.searchParams.get('accion') === 'nueva' ? '-nueva' : '';
      res.setHeader('Content-Type','text/html; charset=utf-8');
      return res.end(await readFile(join(fixture,rol+'-'+vista+paso+accion+'.html')));
    }
    if (files[url.pathname]) {
      const [path, mime]=files[url.pathname];res.setHeader('Content-Type',mime);return res.end(await readFile(path));
    }
    if (url.pathname === '/pwa.js') { res.setHeader('Content-Type','text/javascript');return res.end(''); }
    res.writeHead(404);res.end();
  } catch(error) { res.writeHead(500);res.end(error.message); }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const origin = 'http://127.0.0.1:' + server.address().port;
const home = origin + '/socio/inicio.php';
const browser = await chromium.launch({headless:true});
try {
  for (const width of [320,390,1200]) {
    const context = await browser.newContext({viewport:{width,height:800}});
    await context.route('https://**/*', route => route.abort());
    const page = await context.newPage();
    const pageErrors = [];
    page.on('pageerror', error => pageErrors.push(error.message));
    const verificaAncho = async () => assert.ok(await page.evaluate(
      () => document.documentElement.scrollWidth <= window.innerWidth + 1), 'Desborde en '+page.url()+' / '+width);
    await page.goto(origin + '/socio/index.php');
    await page.getByRole('heading',{name:'Trasbambalinas'}).waitFor();
    await verificaAncho();

    await page.goto(home);
    await page.getByRole('heading',{name:'Tu trabajo de hoy'}).waitFor();
    await verificaAncho();
    assert.equal(await page.locator('#tourTitulo').count(),0,'El tutorial largo no debe aparecer automáticamente.');
    if(capturas) await page.screenshot({path:join(capturas,'inicio-'+width+'.png'),fullPage:true});
    await page.keyboard.press('Tab');
    assert.equal(await page.evaluate(()=>document.activeElement.textContent.trim()),'Ir al contenido');
    await page.keyboard.press('Enter');
    assert.equal(await page.evaluate(()=>document.activeElement.id),'contenido');

    const menu = page.getByRole('navigation',{name:'Menú del panel'});
    assert.equal(await menu.getByRole('link').count(),5);
    await menu.getByRole('link',{name:'Actividades',exact:true}).click();
    await page.getByRole('heading',{name:'Actividades',exact:true}).waitFor();
    assert.equal(await page.getByRole('link',{name:/Ver historial editorial.*Así fue/}).getAttribute('href'),'contenidos.php?tipo=evento&vista=asi-fue');
    await verificaAncho();
    await menu.getByRole('link',{name:'Publicaciones',exact:true}).click();
    await page.getByRole('heading',{name:'Publicaciones',exact:true}).waitFor();
    await menu.getByRole('link',{name:'Mi cuenta',exact:true}).click();
    await page.getByRole('heading',{name:'Mi cuenta',exact:true}).waitFor();
    assert.ok(await page.getByRole('button',{name:'Cerrar sesión',exact:true}).filter({visible:true}).count());
    await verificaAncho();

    await page.getByRole('link',{name:'Ayuda',exact:true}).click();
    await page.getByRole('link',{name:/Ver los 3 pasos.*Bienvenida breve/}).click();
    for(let i=1;i<=3;i++){
      await page.getByText('Paso '+i+' de 3',{exact:true}).waitFor();
      await verificaAncho();
      await page.getByRole('link',{name:i<3?'Siguiente':'Ir a Inicio',exact:true}).click();
    }
    await page.getByRole('heading',{name:'Tu trabajo de hoy'}).waitFor();
    assert.equal(tourPosts,0,'La bienvenida breve nunca debe publicar asignaciones.');

    if(width===390){
      await page.getByRole('link',{name:'Ayuda',exact:true}).click();
      await page.getByRole('button',{name:'Tutorial por módulos'}).click();
      const modal=page.getByRole('dialog',{name:'¿Qué quieres repasar?'});
      await modal.waitFor();
      const opciones=modal.getByRole('checkbox');
      for(let i=1;i<await opciones.count();i++) await opciones.nth(i).uncheck();
      await modal.getByRole('button',{name:'Comenzar'}).click();
      await page.getByRole('heading',{name:'Te damos la bienvenida a Trasbambalinas',exact:true}).waitFor();
      assert.equal(new URL(page.url()).search,'','Sale de Ayuda y vuelve al Inicio real.');
      for(const h of ['El menú','Tu nombre y tu rol','Ver el sitio público','Ayuda siempre a mano','Mi cuenta','Cerrar sesión']){
        await page.locator('.tour-globo').getByRole('button',{name:'Siguiente',exact:true}).click();
        await page.getByRole('heading',{name:h,exact:true}).waitFor();
        if(h==='Ayuda siempre a mano') assert.equal(new URL(page.url()).search,'?vista=ayuda');
        if(h==='Mi cuenta') assert.equal(new URL(page.url()).search,'');
      }
      await context.clearCookies();
    }
    assert.deepEqual(pageErrors,[]);
    await context.close();
  }
  const editor = await browser.newContext();
  await editor.route('https://**/*', route => route.abort());
  await editor.addCookies([{name:'rol',value:'editor',url:origin}]);
  const epage = await editor.newPage();
  await epage.goto(home);
  await epage.getByRole('navigation',{name:'Menú del panel'}).getByRole('link',{name:'Comunicaciones'}).click();
  await epage.getByRole('heading',{name:'Cartelera por correo'}).waitFor();
  assert.equal(await epage.getByRole('heading',{name:'Correos automáticos'}).count(),0);
  await editor.close();
  console.log('Chromium 320/390/1200: navegación, teclado, bienvenida y tutorial verificados.');
} finally {
  await browser.close();
  await new Promise(resolve=>server.close(resolve));
}
