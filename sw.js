/* Retira el service worker público de versiones anteriores. No intercepta solicitudes. */
'use strict';
self.addEventListener('install', event => event.waitUntil(self.skipWaiting()));
self.addEventListener('activate', event => {
  event.waitUntil((async () => {
    for (const key of await caches.keys()) if (key.startsWith('ccpm-offline-')) await caches.delete(key);
    await self.registration.unregister();
  })());
});
