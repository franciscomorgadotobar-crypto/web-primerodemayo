/* El Andén: MP3 persistente en el sitio; videos oficiales visibles solo en su apartado. */
(() => {
  "use strict";
  const publicados = Array.isArray(window.CCPM_DATOS?.anden) ? window.CCPM_DATOS.anden : [];
  const pistas = publicados.map(p=>({...p,tipo:p.tipo||"mp3"})).filter(p=>
    p.tipo==="youtube" ? /^[A-Za-z0-9_-]{11}$/.test(p.youtube||"") :
    p.tipo==="mp3" && typeof p.audio==="string" && /^\/api\/anden-audio\.php\?id=[1-9][0-9]*$/.test(p.audio));
  const catalogo = pistas;
  const $ = s => document.querySelector(s);
  const enabled = window.CCPM_DATOS?.secciones_home?.el_anden !== false;
  const audio = new Audio(); audio.preload="none";
  let indice=Math.max(0,pistas.findIndex(p=>p.tipo==="mp3")), iniciada=false, estado="idle";
  let enPagina=false, video=null, videoListo=false, turnoVideo=0, apiYT=null, quiereVideo=false;
  const esVideo=()=>pistas[indice]?.tipo==="youtube";
  function disponible(i){return !!pistas[i]&&(enPagina||pistas[i].tipo==="mp3");}
  function vecino(desde,paso){
    for(let n=1;n<=pistas.length;n++){const i=(desde+paso*n+pistas.length*2)%pistas.length;if(disponible(i))return i;}
    return -1;
  }
  function destruirVideo(){
    turnoVideo++;quiereVideo=false;videoListo=false;
    const anterior=video;video=null;
    try{anterior?.destroy();}catch(_){}
    const marco=$("#andenVideo");if(marco){marco.replaceChildren();marco.hidden=true;}
  }
  function cargarYT(){
    if(window.YT?.Player)return Promise.resolve(window.YT);
    if(apiYT)return apiYT;
    apiYT=new Promise((resolve,reject)=>{
      const anterior=window.onYouTubeIframeAPIReady;
      const script=document.createElement("script");
      let timer;
      function fallo(){clearTimeout(timer);script.remove();reject(Error("YouTube no disponible"));}
      window.onYouTubeIframeAPIReady=()=>{clearTimeout(timer);try{if(typeof anterior==="function")anterior();}catch(_){}if(window.YT?.Player)resolve(window.YT);else fallo();};
      script.src="https://www.youtube.com/iframe_api";script.async=true;script.onerror=fallo;
      timer=setTimeout(fallo,15000);document.head.append(script);
    }).catch(e=>{apiYT=null;throw e;});
    return apiYT;
  }
  function empezarVideo(){
    const marco=$("#andenVideo"), p=pistas[indice];
    if(!enPagina||!marco||!p||p.tipo!=="youtube")return;
    destruirVideo();audio.pause();audio.removeAttribute("src");audio.load();
    if(sesion){try{sesion.metadata=null;sesion.playbackState="none";sesion.setPositionState();}catch(_){}}
    const turno=turnoVideo;quiereVideo=true;marco.hidden=false;
    const nodo=document.createElement("div");marco.append(nodo);
    cargarYT().then(YT=>{
      if(turno!==turnoVideo||!enPagina||!esVideo())return;
      video=new YT.Player(nodo,{
        width:"100%",height:"100%",videoId:p.youtube,
        playerVars:{autoplay:0,controls:1,playsinline:1,rel:0,origin:location.origin},
        events:{
          onReady:e=>{if(turno!==turnoVideo)return;videoListo=true;estado="paused";actualizar();if(quiereVideo)e.target.playVideo();},
          onStateChange:e=>{
            if(turno!==turnoVideo)return;
            if(e.data===0){avanzar(1);return;}
            if(e.data===1){estado="playing";quiereVideo=true;}
            else if(e.data===2){estado="paused";quiereVideo=false;}
            else if(e.data===3){estado="loading";}
            else if(e.data===5){estado="paused";}
            else return;
            actualizar();
          },
          onAutoplayBlocked:()=>{if(turno!==turnoVideo)return;estado="paused";quiereVideo=false;actualizar("Pulsa reproducir en el video.");},
          onError:()=>{if(turno!==turnoVideo)return;estado="error";quiereVideo=false;actualizar("Video no disponible aquí. Puedes abrirlo en YouTube o pasar al siguiente.");}
        }
      });
    }).catch(()=>{if(turno!==turnoVideo)return;estado="error";quiereVideo=false;actualizar("No se pudo cargar YouTube. Intenta nuevamente o abre el enlace.");});
  }
  // Media Session: controles nativos de Android, pantalla bloqueada y otros navegadores.
  const sesion = typeof navigator !== "undefined" ? navigator.mediaSession : null;
  const logoAnden = "/img/el-anden.svg";
  let arteAnden = [{src:logoAnden,sizes:"any",type:"image/svg+xml"}];
  let claveMetadata = "";
  function posicionMedia(){
    if(esVideo()||!sesion || typeof sesion.setPositionState!=="function")return;
    try {
      if(Number.isFinite(audio.duration)&&audio.duration>0&&Number.isFinite(audio.currentTime)){
        sesion.setPositionState({duration:audio.duration,position:Math.max(0,Math.min(audio.duration,audio.currentTime)),playbackRate:audio.playbackRate||1});
      }else sesion.setPositionState();
    }catch(_){}
  }
  function sincronizarMedia(forzar=false){
    if(!sesion||!iniciada||!pistas[indice]||esVideo())return;
    const p=pistas[indice], clave=String(indice)+"|"+p.titulo+"|"+p.artista;
    try{
      if(typeof MediaMetadata==="function"&&(forzar||clave!==claveMetadata)){
        sesion.metadata=new MediaMetadata({
          title:"Suena en El Andén · "+p.titulo,
          artist:p.artista,
          album:"El Andén",
          artwork:arteAnden
        });
        claveMetadata=clave;
      }
      sesion.playbackState=estado==="playing"?"playing":estado==="paused"?"paused":"none";
    }catch(_){}
    posicionMedia();
  }
  function prepararMedia(){
    if(!enabled||!sesion||!pistas.length)return;
    const acciones={
      play:()=>{if(estado!=="playing")alternar();},
      pause:()=>{if(esVideo())video?.pauseVideo();else audio.pause();},
      previoustrack:()=>avanzar(-1),
      nexttrack:()=>avanzar(1),
      seekto:e=>{
        if(!esVideo()&&Number.isFinite(e.seekTime)&&Number.isFinite(audio.duration)){
          const t=Math.max(0,Math.min(audio.duration,e.seekTime));
          if(e.fastSeek&&typeof audio.fastSeek==="function")audio.fastSeek(t);else audio.currentTime=t;
          posicionMedia();
        }
      },
      seekbackward:e=>{if(!esVideo()&&Number.isFinite(audio.duration)){audio.currentTime=Math.max(0,audio.currentTime-(e.seekOffset||10));posicionMedia();}},
      seekforward:e=>{if(!esVideo()&&Number.isFinite(audio.duration)){audio.currentTime=Math.min(audio.duration,audio.currentTime+(e.seekOffset||10));posicionMedia();}}
    };
    for(const [accion,fn] of Object.entries(acciones)){try{sesion.setActionHandler(accion,fn);}catch(_){}}
    // Generar PNG a partir del mismo emblema para clientes que no admiten SVG en la carátula.
    if(typeof Image==="function"){
      const img=new Image();
      img.onload=()=>{
        try{
          const lienzo=document.createElement("canvas");lienzo.width=lienzo.height=512;
          const ctx=lienzo.getContext("2d");if(!ctx)return;
          ctx.fillStyle="#0b0b0b";ctx.fillRect(0,0,512,512);ctx.drawImage(img,16,16,480,480);
          const png=lienzo.toDataURL("image/png");
          arteAnden=[{src:png,sizes:"512x512",type:"image/png"},{src:logoAnden,sizes:"any",type:"image/svg+xml"}];
          sincronizarMedia(true);
        }catch(_){}
      };
      img.src=logoAnden;
    }
    for(const evento of ["loadedmetadata","durationchange","seeked","ratechange","timeupdate"])audio.addEventListener(evento,posicionMedia);
  }
  const esc = s => String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
  const mensaje = () => !pistas.length?"Audios pendientes de incorporación":estado==="playing"?"Suena en El Andén":estado==="paused"?"En pausa":estado==="error"?"No se pudo reproducir el audio":"Selecciones del Andén";
  function medirTicker() {
    const viewport=$("#andenTicker"), principal=$("#andenEstadoBarra"), copia=$("#andenEstadoCopia");
    if(!viewport||!principal||!copia)return;
    const ancho=principal.getBoundingClientRect().width;
    const animar=viewport.clientWidth>0 && ancho>0 && estado==="playing";
    viewport.classList.toggle("desplaza",animar);
    viewport.style.setProperty("--anden-distancia", (ancho+24)+"px");
    viewport.style.setProperty("--anden-tiempo", Math.max(6,(ancho+24)/30)+"s");
  }
  function actualizar(aviso) {
    const p=pistas[indice], playing=estado==="playing", barra=$("#andenEstadoBarra"), b=$("#andenSonar");
    const marca="Suena en El Andén";
    const cancion=p&&iniciada?[p.titulo,p.artista].filter(Boolean).join(" · "):"";
    const texto=playing&&cancion?marca+"     •     "+cancion:cancion||marca;
    if(barra&&barra.textContent!==texto){
      barra.textContent=texto;
      const copia=$("#andenEstadoCopia");if(copia)copia.textContent=texto;
    }
    $("#andenBarra")?.classList.toggle("sonando",playing);
    const ticker=$("#andenTicker");if(ticker){ticker.title=cancion||marca;ticker.setAttribute("aria-label",marca+(cancion?". "+cancion:"")+". Ver más de El Andén");}
    medirTicker();
    sincronizarMedia();
    if(b){b.setAttribute("aria-label",playing?"Pausar":"Reproducir");b.title=playing?"Pausar":"Reproducir";}
    $("#andenPlayIcon")?.setAttribute("d",playing?"M6 4h4v16H6zm8 0h4v16h-4z":"M8 4v16l13-8z");
    const status=$("#andenAviso");if(status)status.textContent=aviso||mensaje();
    const detalle=$("#andenEstado");if(detalle)detalle.textContent=aviso||mensaje();
    const actual=$("#andenTitulo");if(actual)actual.textContent=p?.titulo||"";
    const autor=$("#andenArtista");if(autor)autor.textContent=p?.artista||"";
    const meta=$("#andenMetaActual");if(meta)meta.hidden=!(p&&iniciada);
    const acc=$("#andenAccion");if(acc)acc.textContent=playing?"Pausar":esVideo()?"Ver video":"Escuchar";
    document.querySelectorAll("[data-anden-audio]").forEach(b=>{const active=Number(b.dataset.andenAudio)===indice&&iniciada;b.setAttribute("aria-pressed",String(active));b.classList.toggle("actual",active);b.textContent=active&&playing?"Pausar":pistas[Number(b.dataset.andenAudio)]?.tipo==="youtube"?"Ver video":"Escuchar";});
    const hay=pistas.some((_,i)=>disponible(i));
    for(const id of ["andenSonar","andenBarraAnterior","andenBarraSiguiente","andenAccion","andenAnterior","andenSiguiente"]){const el=$("#"+id);if(el)el.disabled=!hay;}
    const link=$("#andenVideoExterno");if(link){link.hidden=!(iniciada&&esVideo());if(!link.hidden)link.href="https://www.youtube.com/watch?v="+encodeURIComponent(p.youtube);}
  }
  function iniciar(i){
    if(!enabled||!pistas.length||!disponible(i))return;
    destruirVideo();
    // Cambiar de fuente antes de los eventos del audio anterior.
    indice=i;iniciada=true;estado="loading";
    if(esVideo()){empezarVideo();actualizar();return;}
    audio.src=pistas[indice].audio;actualizar();
    audio.play().catch(()=>{if(!esVideo()){estado="error";actualizar();}});
  }
  function avanzar(paso){
    const i=vecino(indice,paso);if(i>=0)iniciar(i);
  }
  function alternar(){
    if(!enabled||!pistas.length)return;
    if(!disponible(indice)){const i=vecino(indice,1);if(i>=0)iniciar(i);return;}
    if(!iniciada){iniciar(indice);return;}
    if(esVideo()){
      if(!enPagina)return;
      if(estado==="error"){iniciar(indice);return;}
      if(!videoListo){quiereVideo=!quiereVideo;return;}
      if(estado==="playing"){quiereVideo=false;video.pauseVideo();}
      else {quiereVideo=true;video.playVideo();}
      return;
    }
    if(!audio.paused){audio.pause();return;}
    audio.play().catch(()=>{if(!esVideo()){estado="error";actualizar();}});
  }
  audio.addEventListener("playing",()=>{if(!esVideo()){estado="playing";actualizar();}});
  audio.addEventListener("pause",()=>{if(iniciada&&!esVideo()){estado="paused";actualizar();}});
  audio.addEventListener("ended",()=>{if(!esVideo())avanzar(1);});
  audio.addEventListener("error",()=>{if(!esVideo()){estado="error";actualizar();}});
  function pagina(){
    if(!enabled)return null;
    return `<section class="anden-portada"><div class="contenedor"><p class="migas"><a href="/#/">Inicio</a> / El Andén</p><div class="anden-identidad"><img src="/img/el-anden.svg" alt="" width="88" height="88"><div><h1>El Andén</h1><p>Música · Cultura · Patrimonio</p></div></div><p class="anden-intro">La música tiene su lugar de encuentro. Descubre las voces y los sonidos de San Bernardo.</p></div></section>
    <section class="seccion anden-contenido"><div class="contenedor anden-layout"><div class="anden-reproductor"><div class="anden-ahora" id="andenMetaActual" hidden><span id="andenEstado" role="status"></span><h2 id="andenTitulo"></h2><p id="andenArtista"></p></div><div class="anden-video" id="andenVideo" hidden></div><div class="anden-controles"><button type="button" class="btn btn-borde" id="andenAnterior">‹ Anterior</button><button type="button" class="btn btn-rojo" id="andenAccion">Escuchar</button><button type="button" class="btn btn-borde" id="andenSiguiente">Siguiente ›</button></div><a id="andenVideoExterno" class="anden-youtube" target="_blank" rel="noopener noreferrer" hidden>Abrir video en YouTube ↗</a>${pistas.length?"":'<p class="anden-pendiente">Pronto podrás escuchar nuestra selección musical.</p>'}</div><div class="anden-seleccion"><h2 class="titulo">Llegan al Andén</h2><p>Artistas de San Bernardo</p><div class="anden-lista">${catalogo.map(p=>`<div class="anden-referencia"><span><strong>${esc(p.titulo)}</strong><small>${esc(p.artista)}</small></span><small>${p.tipo==="youtube"?"YouTube · Video":"MP3 · Audio"}</small><button type="button" class="btn btn-borde" data-anden-audio="${pistas.indexOf(p)}" aria-pressed="false">${p.tipo==="youtube"?"Ver video":"Escuchar"}</button></div>`).join("")}</div></div></div></section>`;
  }
  function montar(){
    enPagina=true;
    $("#andenAccion")?.addEventListener("click",alternar);
    $("#andenAnterior")?.addEventListener("click",()=>avanzar(-1));
    $("#andenSiguiente")?.addEventListener("click",()=>avanzar(1));
    document.querySelectorAll("[data-anden-audio]").forEach(b=>b.addEventListener("click",()=>{const i=Number(b.dataset.andenAudio);if(iniciada&&i===indice)alternar();else iniciar(i);}));
    actualizar();
  }
  const barra=$("#andenBarra");
  if(barra){barra.hidden=!enabled;$("#andenSonar")?.addEventListener("click",alternar);$("#andenBarraAnterior")?.addEventListener("click",()=>avanzar(-1));$("#andenBarraSiguiente")?.addEventListener("click",()=>avanzar(1));}
  prepararMedia();
  actualizar();
  const viewport=$("#andenTicker");
  if(viewport&&typeof ResizeObserver==="function"){const observer=new ResizeObserver(medirTicker);observer.observe(viewport);}
  if(typeof document.fonts?.ready?.then==="function")document.fonts.ready.then(medirTicker);
  function desmontar(){
    if(!enPagina)return;
    enPagina=false;
    if(esVideo()){
      destruirVideo();iniciada=false;estado="idle";
      const i=vecino(indice,1);if(i>=0)indice=i;
    }
    actualizar();
  }
  window.CCPMAnden={pagina,montar,desmontar,enabled,activo:()=>iniciada};
})();
