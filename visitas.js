/* Analítica propia: solo contadores agregados, sin identificadores de visitante. */
(() => {
  if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') return;
  const sources = ['Instagram','Facebook','Google','WhatsApp','Otra red','Otro sitio','Directo'];
  const params = new URLSearchParams(location.search);
  const utm = (params.get('utm_source') || '').toLowerCase();
  let ref = '';
  try { ref = new URL(document.referrer).hostname.toLowerCase(); } catch {}
  const social = (s) => /^(ig|instagram)$/.test(s) ? 'Instagram' : /^(fb|facebook|meta)$/.test(s) ? 'Facebook' : /^(google)$/.test(s) ? 'Google' : /^(wa|whatsapp)$/.test(s) ? 'WhatsApp' : s ? 'Otra red' : '';
  let origin = social(utm);
  if (!origin && (location.pathname.startsWith('/agendar/instagram/'))) origin = 'Instagram';
  if (!origin && ref && ref !== location.hostname && !ref.endsWith('.culturasanbernardo.cl')) {
    origin = /(^|\.)instagram\.com$/.test(ref) ? 'Instagram' : /(^|\.)facebook\.com$/.test(ref) ? 'Facebook' : /(^|\.)google\.[a-z.]+$/.test(ref) ? 'Google' : /(^|\.)whatsapp\.com$/.test(ref) ? 'WhatsApp' : 'Otro sitio';
  }
  try {
    if (!origin) origin = sessionStorage.getItem('ccpm_origen') || 'Directo';
    if (!sources.includes(origin)) origin = 'Directo';
    sessionStorage.setItem('ccpm_origen', origin);
  } catch { origin ||= 'Directo'; }
  const route = () => {
    const h = location.hash.startsWith('#/') ? location.hash.slice(1).split('?')[0] : '';
    return (h || location.pathname).replace(/\/$/, '') || '/';
  };
  const send = (evento, ruta) => {
    const body = JSON.stringify({evento,ruta,origen:origin});
    if (navigator.sendBeacon && navigator.sendBeacon('/api/visitas.php', new Blob([body], {type:'application/json'}))) return;
    fetch('/api/visitas.php', {method:'POST',body,headers:{'Content-Type':'application/json'},keepalive:true,credentials:'same-origin'}).catch(()=>{});
  };
  let last = '';
  const page = () => { const p = route(); if (p !== last) { last=p; send('vista',p); } };
  page();
  addEventListener('hashchange', page);
  addEventListener('popstate', page);
  addEventListener('pageshow', e => { if(e.persisted){last='';page();} });
  if(location.pathname.startsWith('/enlaces')) document.addEventListener('click', e => {
    const a=e.target.closest('a[href]'); if(!a) return;
    let u; try{u=new URL(a.href)}catch{return}
    let event = '';
    if(u.origin===location.origin) event = u.pathname.startsWith('/agendar') ? 'solicitar' : 'navegar';
    else if(u.hostname.includes('instagram.com')) event='instagram';
    else if(u.hostname.includes('google.') && u.pathname.includes('maps')) event='mapa';
    else if(u.protocol==='mailto:') event='correo';
    if(event)send(event,'/enlaces');
  },{passive:true});
})();
