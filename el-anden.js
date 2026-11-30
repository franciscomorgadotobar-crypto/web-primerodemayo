/* El Andén: reproductor exclusivamente de audio autorizado. Los enlaces de YouTube
   son referencias de artistas; nunca se incrustan ni se convierten a audio. */
(() => {
  "use strict";
  const catalogo = [
    {id:"iaW8hyvSEOk",titulo:"KILA (Prod. Keyjay)",artista:"Xina Le Fleur",audio:null},
    {id:"me064JElUW8",titulo:"Selección local 02",artista:"Artistas de San Bernardo",audio:null},
    {id:"M_YxgOf60j8",titulo:"Selección local 03",artista:"Artistas de San Bernardo",audio:null},
    {id:"tWJjlt5uh-Y",titulo:"Selección local 04",artista:"Artistas de San Bernardo",audio:null}
  ];
  // audio: URL directa del archivo autorizado, por ejemplo /media/anden/pista.mp3.
  const pistas = catalogo.filter(p => typeof p.audio === "string" && p.audio.length > 0);
  const $ = s => document.querySelector(s);
  const enabled = window.CCPM_DATOS?.secciones_home?.el_anden !== false;
  const audio = new Audio(); audio.preload="none";
  let indice=0, iniciada=false, estado="idle";
  const esc = s => String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
  const mensaje = () => !pistas.length?"Audios pendientes de incorporación":estado==="playing"?"Está sonando en El Andén":estado==="paused"?"En pausa":estado==="error"?"No se pudo reproducir el audio":"Selecciones del Andén";
  function actualizar(aviso) {
    const p=pistas[indice], playing=estado==="playing", barra=$("#andenEstadoBarra"), b=$("#andenSonar");
    if(barra)barra.textContent=p&&iniciada?p.titulo+" · "+p.artista:!pistas.length?"Audios próximamente":"Música · Cultura · Patrimonio";
    if(b){b.setAttribute("aria-label",playing?"Pausar":"Reproducir");b.title=playing?"Pausar":"Reproducir";}
    $("#andenPlayIcon")?.setAttribute("d",playing?"M6 4h4v16H6zm8 0h4v16h-4z":"M8 4v16l13-8z");
    const status=$("#andenAviso");if(status)status.textContent=aviso||mensaje();
    const detalle=$("#andenEstado");if(detalle)detalle.textContent=aviso||mensaje();
    const actual=$("#andenTitulo");if(actual)actual.textContent=p?.titulo||"Música · Cultura · Patrimonio";
    const autor=$("#andenArtista");if(autor)autor.textContent=p?.artista||"La música tiene su lugar de encuentro.";
    const acc=$("#andenAccion");if(acc)acc.textContent=playing?"Pausar":"Escuchar";
    for(const id of ["andenSonar","andenBarraAnterior","andenBarraSiguiente","andenAccion","andenAnterior","andenSiguiente"]){const el=$("#"+id);if(el)el.disabled=!pistas.length;}
  }
  function iniciar(i){
    if(!enabled||!pistas.length)return;
    indice=(i+pistas.length)%pistas.length;
    iniciada=true;estado="loading";audio.src=pistas[indice].audio;actualizar();
    audio.play().catch(()=>{estado="error";actualizar();});
  }
  function alternar(){
    if(!enabled||!pistas.length)return;
    if(!iniciada){iniciar(indice);return;}
    if(!audio.paused){audio.pause();return;}
    audio.play().catch(()=>{estado="error";actualizar();});
  }
  audio.addEventListener("playing",()=>{estado="playing";actualizar();});
  audio.addEventListener("pause",()=>{if(iniciada){estado="paused";actualizar();}});
  audio.addEventListener("ended",()=>iniciar(indice+1));
  audio.addEventListener("error",()=>{estado="error";actualizar();});
  function pagina(){
    if(!enabled)return null;
    return `<section class="anden-portada"><div class="contenedor"><p class="migas"><a href="/#/">Inicio</a> / El Andén</p><div class="anden-identidad"><img src="/img/el-anden.svg" alt="" width="88" height="88"><div><h1>El Andén</h1><p>Música · Cultura · Patrimonio</p></div></div><p class="anden-intro">La música tiene su lugar de encuentro. Descubre las voces y los sonidos de San Bernardo.</p></div></section>
    <section class="seccion anden-contenido"><div class="contenedor anden-layout"><div class="anden-reproductor"><div class="anden-ahora"><span id="andenEstado" role="status"></span><h2 id="andenTitulo"></h2><p id="andenArtista"></p></div><div class="anden-audio-arte"><img src="/img/el-anden.svg" alt="" width="84" height="84"></div><div class="anden-controles"><button type="button" class="btn btn-borde" id="andenAnterior">‹ Anterior</button><button type="button" class="btn btn-rojo" id="andenAccion">Escuchar</button><button type="button" class="btn btn-borde" id="andenSiguiente">Siguiente ›</button></div>${pistas.length?"":'<p class="anden-pendiente">Estamos incorporando los archivos de audio de los artistas. Los enlaces de YouTube se conservan como referencias externas.</p>'}</div><div class="anden-seleccion"><h2 class="titulo">Llegan al Andén</h2><p>Artistas de San Bernardo</p><div class="anden-lista">${catalogo.map(p=>`<div class="anden-referencia"><span><strong>${esc(p.titulo)}</strong><small>${esc(p.artista)}</small></span><small>${p.audio?"Audio disponible":"Audio pendiente"}</small><a href="https://www.youtube.com/watch?v=${encodeURIComponent(p.id)}" target="_blank" rel="noopener noreferrer">YouTube ↗</a></div>`).join("")}</div></div></div></section>`;
  }
  function montar(){
    $("#andenAccion")?.addEventListener("click",alternar);
    $("#andenAnterior")?.addEventListener("click",()=>iniciar(indice-1));
    $("#andenSiguiente")?.addEventListener("click",()=>iniciar(indice+1));
    actualizar();
  }
  const barra=$("#andenBarra");
  if(barra){barra.hidden=!enabled;$("#andenSonar")?.addEventListener("click",alternar);$("#andenBarraAnterior")?.addEventListener("click",()=>iniciar(indice-1));$("#andenBarraSiguiente")?.addEventListener("click",()=>iniciar(indice+1));}
  actualizar();
  window.CCPMAnden={pagina,montar,desmontar:()=>{},enabled,activo:()=>iniciada};
})();
