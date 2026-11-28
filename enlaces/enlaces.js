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
  // Intercalar categorías: nunca dejar noticias y educación detrás de todos los eventos.
  const texto=v=>typeof v==="string"?v.trim():"";
  const conCuerpo=n=>texto(n.cuerpo)!=="";
  const horario=n=>texto(n.hora)? " · "+texto(n.hora)+(texto(n.horaFin)?"–"+texto(n.horaFin):"")+" h":"";
  const futuras=lista("actividades").filter(n=>valido(n)&&diaValido(n.dia)&&n.dia>=hoy).sort((a,b)=>a.dia.localeCompare(b.dia)||texto(a.hora).localeCompare(texto(b.hora))).slice(0,5);
  const noticias=lista("noticias").filter(n=>valido(n)&&conCuerpo(n)).sort((a,b)=>texto(b.fecha).localeCompare(texto(a.fecha))).slice(0,3);
  const educacion=lista("educacion").filter(valido).slice(0,3);
  const exposiciones=lista("exposiciones").filter(n=>valido(n)&&diaValido(n.desde)&&diaValido(n.hasta)&&n.hasta>=hoy).sort((a,b)=>Number(b.desde<=hoy)-Number(a.desde<=hoy)||a.desde.localeCompare(b.desde)).slice(0,3);
  const pasadas=lista("actividades").filter(n=>valido(n)&&diaValido(n.dia)&&n.dia<hoy&&!n.ocultar_asifue).sort((a,b)=>b.dia.localeCompare(a.dia)).slice(0,3);
  const ficha=(n,ruta,tipo,detalle,clase)=>({n,ruta,tipo,detalle,clase});
  const grupos=[
    futuras.map(n=>ficha(n,"actividad",(texto(n.tipo)||"Actividad")+(n.dia===hoy?" · Hoy":""),fechaTxt(n.dia)+horario(n),"evento")),
    noticias.map(n=>ficha(n,"noticia","Noticia",diaValido(n.fecha)?fechaTxt(n.fecha):"","noticia")),
    exposiciones.map(n=>ficha(n,"exposicion",n.desde>hoy?"Próxima exposición":"Exposición",n.desde>hoy?"Desde el "+fechaTxt(n.desde):"Hasta el "+fechaTxt(n.hasta),"expo")),
    educacion.map(n=>ficha(n,"educacion","Educación",texto(n.tipo),"educa")),
    pasadas.map(n=>ficha(n,"actividad","Así fue",fechaTxt(n.dia),"archivo"))
  ];
  const mezcla=[];
  for(let i=0;grupos.some(g=>i<g.length);i++)for(const g of grupos)if(g[i])mezcla.push(g[i]);
  for(const item of mezcla){
    const {n,ruta,tipo,detalle,clase}=item;
    const a=el("a","actividad contenido-"+clase);a.href="/"+ruta+"/"+encodeURIComponent(n.id);
    const foto=el("div","foto"), im=imagen(n);
    if(im){im.addEventListener("error",()=>{im.remove();foto.classList.add("sin-foto")});foto.append(im)}else foto.classList.add("sin-foto");
    const info=el("div","info");
    info.append(el("span","etiqueta",tipo),el("h3","",n.titulo));
    if(detalle)info.append(el("p","fecha",detalle));
    info.append(el("span","mas","Ver más →"));
    a.append(foto,info);$("actividades").append(a);
  }
  if(mezcla.length){
    $("cartelera").hidden=false;
    const c=$("actividades"),prev=$("anterior"),next=$("siguiente"),pausa=$("pausa");
    const motion=window.matchMedia("(prefers-reduced-motion: reduce)");
    let detenido=motion.matches,temporizador=null,visible=true;
    const tarjetas=Array.from(c.children);
    function indice(){return tarjetas.reduce((mejor,t,i)=>Math.abs(t.offsetLeft-tarjetas[0].offsetLeft-c.scrollLeft)<Math.abs(tarjetas[mejor].offsetLeft-tarjetas[0].offsetLeft-c.scrollLeft)?i:mejor,0)}
    function ir(i,automatico=false){
      const t=tarjetas[(i+tarjetas.length)%tarjetas.length];
      c.scrollTo({left:t.offsetLeft-tarjetas[0].offsetLeft,behavior:motion.matches||automatico&&i>=tarjetas.length?"instant":"smooth"});
    }
    function programar(){clearInterval(temporizador);temporizador=null;if(!detenido&&visible&&!document.hidden&&tarjetas.length>1)temporizador=setInterval(()=>ir(indice()+1,true),7000)}
    function estadoPausa(){pausa.textContent=detenido?"▶":"Ⅱ";pausa.setAttribute("aria-label",detenido?"Reproducir carrusel":"Pausar carrusel");pausa.setAttribute("title",detenido?"Reproducir carrusel":"Pausar carrusel");pausa.setAttribute("aria-pressed",String(detenido));programar()}
    function detener(){if(!detenido){detenido=true;estadoPausa()}}
    prev.addEventListener("click",()=>{detener();ir(indice()-1)});
    next.addEventListener("click",()=>{detener();ir(indice()+1)});
    pausa.addEventListener("click",()=>{detenido=!detenido;estadoPausa()});
    c.addEventListener("pointerdown",detener,{passive:true});
    c.addEventListener("keydown",detener);
    c.addEventListener("focusin",detener);
    c.addEventListener("mouseenter",detener);
    document.addEventListener("visibilitychange",programar);
    if(window.IntersectionObserver)new IntersectionObserver(entries=>{visible=entries[0].isIntersecting;programar()},{threshold:.35}).observe(c);
    if(motion.addEventListener)motion.addEventListener("change",e=>{if(e.matches)detener()});
    $("indicacion").hidden=mezcla.length<2;
    prev.parentElement.hidden=mezcla.length<2;
    estadoPausa();
  }
  const share=$("compartir"),msg=$("avisoCompartir"),url="https://culturasanbernardo.cl/enlaces/";
  if(navigator.share||(navigator.clipboard&&navigator.clipboard.writeText)){
    share.hidden=false;share.addEventListener("click",async()=>{try{if(navigator.share)await navigator.share({title:"Centro Cultural Primero de Mayo",url});else{await navigator.clipboard.writeText(url);msg.textContent="Enlace copiado."}}catch(e){if(e.name!=="AbortError")msg.textContent="No se pudo compartir. Copia la dirección de esta página."}});
  }
})();
