/* Portada de enlaces: solo datos publicados por Soy socio; no se usan datos de demostración. */
(function(){
  "use strict";
  const data=window.CCPM_DATOS || {};
  const $=id=>document.getElementById(id);
  const lista=(key)=>Array.isArray(data[key])?data[key]:[];
  const valido=n=>n && /^[a-z0-9-]{1,120}$/.test(n.id||"") && typeof n.titulo==="string" && n.titulo.trim();
  const diaValido=v=>typeof v==="string" && /^\d{4}-\d{2}-\d{2}$/.test(v) && !Number.isNaN(Date.parse(v+"T12:00:00Z")) && new Date(v+"T12:00:00Z").toISOString().slice(0,10)===v;
  const partes=new Intl.DateTimeFormat("en-CA",{timeZone:"America/Santiago",year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(new Date());
  const valor=t=>partes.find(x=>x.type===t).value;
  const hoy=valor("year")+"-"+valor("month")+"-"+valor("day");
  const fechaTxt=v=>new Intl.DateTimeFormat("es-CL",{day:"numeric",month:"long",year:"numeric",timeZone:"UTC"}).format(new Date(v+"T12:00:00Z"));
  function el(tag,clase,txt){const x=document.createElement(tag);if(clase)x.className=clase;if(txt)x.textContent=txt;return x}
  function imagen(n){
    const f=n.img || (Array.isArray(n.galeria)?n.galeria[0]:null);
    const url=f&&(f.url||f.mini);
    if(typeof url!=="string" || !/^\/media\/[a-zA-Z0-9_./-]+$/.test(url)||url.includes(".."))return null;
    const i=el("img");i.src=url;i.alt="";i.loading="lazy";i.decoding="async";return i;
  }
  const futuras=lista("actividades").filter(n=>valido(n)&&diaValido(n.dia)&&n.dia>=hoy).sort((a,b)=>a.dia.localeCompare(b.dia)||String(a.hora||"").localeCompare(String(b.hora||""))).slice(0,5);
  for(const n of futuras){
    const a=el("a","actividad");a.href="/actividad/"+encodeURIComponent(n.id);
    const foto=el("div","foto"), im=imagen(n);
    if(im){im.addEventListener("error",()=>{im.remove();foto.classList.add("sin-foto")});foto.append(im)}else foto.classList.add("sin-foto");
    const info=el("div","info");
    info.append(el("span","etiqueta",n.dia===hoy?"Hoy":"Próxima actividad"),el("h3","",n.titulo));
    const hora=typeof n.hora==="string"&&/^\d{2}:\d{2}$/.test(n.hora)? " · "+n.hora+" h":"";
    info.append(el("p","fecha",fechaTxt(n.dia)+hora),el("span","mas","Ver actividad →"));
    a.append(foto,info);$("actividades").append(a);
  }
  if(futuras.length){
    $("cartelera").hidden=false;
    const c=$("actividades"),prev=$("anterior"),next=$("siguiente");
    const reducir=window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    function estado(){prev.disabled=c.scrollLeft<3;next.disabled=c.scrollLeft+c.clientWidth>=c.scrollWidth-3}
    function mover(n){c.scrollBy({left:n*(c.clientWidth+10),behavior:reducir?"instant":"smooth"})}
    prev.addEventListener("click",()=>mover(-1));next.addEventListener("click",()=>mover(1));
    c.addEventListener("scroll",estado,{passive:true});window.addEventListener("resize",estado);
    $("indicacion").hidden=futuras.length<2;prev.parentElement.hidden=futuras.length<2;estado();
  }
  const publicadas=lista("noticias").filter(n=>valido(n)&&typeof n.cuerpo==="string"&&n.cuerpo.trim()).sort((a,b)=>String(b.fecha||"").localeCompare(String(a.fecha||""))).slice(0,2);
  for(const n of publicadas){
    const a=el("a","noticia");a.href="/noticia/"+encodeURIComponent(n.id);
    const im=imagen(n);if(im){im.addEventListener("error",()=>im.remove());a.append(im)}
    const box=el("div","noticia-texto");box.append(el("span","categoria","Noticia"),el("h3","",n.titulo));a.append(box);$("noticias").append(a);
  }
  if(publicadas.length)$("actualidad").hidden=false;
  const share=$("compartir"),msg=$("avisoCompartir"),url="https://culturasanbernardo.cl/enlaces/";
  if(navigator.share||(navigator.clipboard&&navigator.clipboard.writeText)){
    share.hidden=false;share.addEventListener("click",async()=>{try{if(navigator.share)await navigator.share({title:"Centro Cultural Primero de Mayo",url});else{await navigator.clipboard.writeText(url);msg.textContent="Enlace copiado."}}catch(e){if(e.name!=="AbortError")msg.textContent="No se pudo compartir. Copia la dirección de esta página."}});
  }
})();
