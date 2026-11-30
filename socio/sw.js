/* Service worker: red para toda información viva. Solo se guarda la pantalla neutra sin conexión. */
'use strict';
const PREFIX='ccpm-socio-offline-';
const CACHE=PREFIX+'__VERSION__';
const OFFLINE='/socio/offline.html';
self.addEventListener('install', event => {
  event.waitUntil((async () => {
    const cache=await caches.open(CACHE);
    const response=await fetch(OFFLINE,{cache:'reload',credentials:'omit'});
    if(!response.ok || response.redirected || !response.headers.get('content-type')?.includes('text/html')) throw new Error('Pantalla offline no disponible');
    await cache.put(OFFLINE,response);
    await self.skipWaiting();
  })());
});
self.addEventListener('activate', event => {
  event.waitUntil((async () => {
    const keys=await caches.keys();
    await Promise.all(keys.filter(k=>k.startsWith(PREFIX)&&k!==CACHE).map(k=>caches.delete(k)));
    await self.clients.claim();
  })());
});
self.addEventListener('fetch', event => {
  const req=event.request;
  if(req.method!=='GET' || req.mode!=='navigate' || new URL(req.url).origin!==self.location.origin || !new URL(req.url).pathname.startsWith('/socio/')) return;
  // No almacenar páginas, respuestas de API, documentos privados ni datos de usuarios.
  event.respondWith((async () => {
    try { return await fetch(req); }
    catch {
      const cache=await caches.open(CACHE);
      const fallback=await cache.match(OFFLINE);
      return fallback || new Response('Sin conexión. Vuelve a intentarlo cuando tengas internet.',{status:503,headers:{'Content-Type':'text/plain; charset=utf-8','Cache-Control':'no-store'}});
    }
  })());
});
