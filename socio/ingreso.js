/* El arranque nativo de Android/iOS permanece estático; esta capa continúa la marca
   cuando ya se ha abierto el documento. Nunca se ejecuta en la web pública. */
(() => {
  'use strict';
  if (!location.pathname.startsWith('/socio/')) return;
  const standalone = matchMedia('(display-mode: standalone)').matches ||
    matchMedia('(display-mode: fullscreen)').matches || navigator.standalone === true;
  if (!standalone || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  // Una vez por sesión de navegación de la app, no en cada módulo ni al iniciar sesión.
  const key='ccpm-ingreso-v1';
  try { if (sessionStorage.getItem(key)) return; sessionStorage.setItem(key,'1'); }
  catch { return; }
  const root=document.documentElement;
  root.classList.add('ccpm-ingreso');
  let layer=null,done=false;
  const finish=()=>{
    if(done)return;done=true;
    if(layer)layer.remove();
    root.classList.remove('ccpm-ingreso','ccpm-ingreso-listo');
    window.removeEventListener('keydown',skip);
  };
  const skip=e=>{if(e.key==='Escape')finish();};
  window.addEventListener('keydown',skip);
  // Límite incluso si falla la imagen, el CSS o la animación.
  const watchdog=setTimeout(finish,3000);
  const start=()=>{
    if(done || !document.body)return;
    layer=document.createElement('div');
    layer.className='ccpm-ingreso-capa';
    layer.setAttribute('aria-hidden','true');
    layer.innerHTML=`<img class="ccpm-ingreso-logo" src="/img/logo.webp" alt="">
    <svg class="ccpm-ingreso-tren" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
      <defs>
        <linearGradient id="ccpm-acero" x1="0" y1="0" x2="1" y2="0"><stop stop-color="#111"/><stop offset=".48" stop-color="#3e3e3e"/><stop offset="1" stop-color="#101010"/></linearGradient>
        <linearGradient id="ccpm-frente" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#252525"/><stop offset="1" stop-color="#090909"/></linearGradient>
      </defs>
      <!-- Locomotora de vapor vista de frente, simétrica y en la paleta institucional. -->
      <path d="M53 44Q53 25 70 24H130Q147 25 147 44V142H53Z" fill="#151515" stroke="#080808" stroke-width="3"/>
      <rect x="62" y="34" width="25" height="30" rx="5" fill="#fff" opacity=".88"/><rect x="113" y="34" width="25" height="30" rx="5" fill="#fff" opacity=".88"/>
      <path d="M83 16H117L111 42H89Z" fill="url(#ccpm-acero)" stroke="#111" stroke-width="3"/>
      <rect x="79" y="12" width="42" height="9" rx="3" fill="#161616"/>
      <path d="M38 133V158H162V133" fill="#191919" stroke="#070707" stroke-width="4"/>
      <path d="M49 149L32 178H168L151 149Z" fill="#a9000c" stroke="#171717" stroke-width="3"/>
      <path d="M48 164H152" stroke="#e92530" stroke-width="3"/>
      <g fill="#242424" stroke="#090909" stroke-width="3"><rect x="34" y="153" width="20" height="23" rx="6"/><rect x="146" y="153" width="20" height="23" rx="6"/></g>
      <path d="M66 177V190M82 177V190M100 177V190M118 177V190M134 177V190" stroke="#1a1a1a" stroke-width="6" stroke-linecap="round"/>
      <circle cx="100" cy="100" r="59" fill="url(#ccpm-acero)" stroke="#080808" stroke-width="4"/>
      <circle cx="100" cy="100" r="51" fill="url(#ccpm-frente)" stroke="#cf111d" stroke-width="3"/>
      <circle cx="100" cy="100" r="44" fill="none" stroke="#393939" stroke-width="1.4"/>
      <g fill="#c4c4c4"><circle cx="100" cy="47" r="2"/><circle cx="153" cy="100" r="2"/><circle cx="100" cy="153" r="2"/><circle cx="47" cy="100" r="2"/><circle cx="137" cy="63" r="2"/><circle cx="63" cy="63" r="2"/><circle cx="137" cy="137" r="2"/><circle cx="63" cy="137" r="2"/></g>
      <circle cx="100" cy="100" r="12" fill="#141414" stroke="#606060" stroke-width="2"/>
      <path d="M91 100H109M100 91V109" stroke="#aaa" stroke-width="2" stroke-linecap="round"/>
      <rect x="84" y="30" width="32" height="23" rx="9" fill="#151515" stroke="#090909" stroke-width="3"/>
      <circle cx="100" cy="41" r="8" fill="#fff1cc" stroke="#a5a5a5" stroke-width="2"/>
    </svg>`;
    layer.addEventListener('animationend', e=>{if(e.target===layer){clearTimeout(watchdog);finish();}});
    layer.addEventListener('click',()=>{clearTimeout(watchdog);finish();},{once:true});
    document.body.prepend(layer);
    root.classList.add('ccpm-ingreso-listo');
  };
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});
  else start();
})();
