/* Instalación opcional, sin anuncios ni permisos adicionales. */
(() => {
  'use strict';
  if (!location.pathname.startsWith('/socio/')) return;
  let pending = null;
  const installed = () => matchMedia('(display-mode: standalone)').matches ||
    matchMedia('(display-mode: fullscreen)').matches || navigator.standalone === true;
  const controls = () => document.querySelectorAll('[data-pwa-install]');
  const refresh = () => controls().forEach(b => { b.hidden = installed() || !window.isSecureContext; });
  window.addEventListener('beforeinstallprompt', e => {
    e.preventDefault();
    pending = e;
    refresh();
  });
  window.addEventListener('appinstalled', () => {
    pending = null;
    controls().forEach(b => { b.hidden = true; });
  });
  const instructions = () => {
    const ios = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
      (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const inApp = /Instagram|FBAN|FBAV/.test(navigator.userAgent);
    const message = inApp
      ? 'Abre culturasanbernardo.cl/socio/ en el navegador de tu teléfono (Chrome o Safari) y usa la opción para instalar o añadir a la pantalla de inicio.'
      : ios
        ? 'En Safari, toca Compartir y luego Añadir a pantalla de inicio. Si aparece Abrir como app web, actívalo.'
        : 'Abre el menú del navegador y elige Instalar aplicación o Añadir a pantalla de inicio. En computador también puedes usar el icono de instalación de la barra de direcciones.';
    if (typeof HTMLDialogElement === 'undefined') { alert(message); return; }
    const d = document.createElement('dialog');
    if (typeof d.showModal !== 'function') { alert(message); return; }
    d.style.cssText = 'max-width:min(420px,90vw);width:90%;border:1px solid #ddd;border-radius:12px;padding:22px;background:white;color:#171717;font:15px/1.6 system-ui,sans-serif;box-sizing:border-box';
    const title = document.createElement('h2'); title.textContent='Instalar Soy socio'; title.style.cssText='font-size:20px;margin:0 0 10px';
    title.id='pwa-install-title'; d.setAttribute('aria-labelledby',title.id);
    const p=document.createElement('p'); p.textContent=message;
    const b=document.createElement('button'); b.textContent='Entendido'; b.type='button';
    b.style.cssText='background:#c60010;color:white;border:0;border-radius:7px;padding:10px 16px;cursor:pointer';
    b.addEventListener('click',()=>d.close()); d.addEventListener('close',()=>d.remove(),{once:true});
    d.append(title,p,b); document.body.append(d); d.showModal();
  };
  document.addEventListener('click', async e => {
    const b=e.target.closest('[data-pwa-install]'); if (!b || installed()) return;
    if (!pending) { instructions(); return; }
    const prompt=pending; pending=null;
    try { await prompt.prompt(); const choice=await prompt.userChoice; if(choice.outcome==='accepted') controls().forEach(el=>{el.hidden=true;}); }
    catch { instructions(); }
  });
  refresh();
  if (navigator.serviceWorker && window.isSecureContext) {
    navigator.serviceWorker.register('/socio/sw.js', {scope:'/socio/',updateViaCache:'none'})
      .catch(err=>console.warn('No se pudo iniciar la PWA.',err));
  }
})();
