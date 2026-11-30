/* El Andén — selección musical local. El reproductor oficial de YouTube siempre es visible. */
(() => {
  "use strict";
  const pistas = [
    {tipo:"youtube",id:"iaW8hyvSEOk"},
    {tipo:"youtube",id:"me064JElUW8"},
    {tipo:"youtube",id:"M_YxgOf60j8"},
    {tipo:"youtube",id:"tWJjlt5uh-Y"}
  ];
  const $ = s => document.querySelector(s);
  const enabled = window.CCPM_DATOS?.secciones_home?.el_anden !== false;
  let indice=0, player=null, audio=null, estado="idle", quiereSonar=false, montado=false, generacion=0, apiPromesa=null;
  const nombres = new Map();
  const titulo = i => nombres.get(i)?.titulo || "Selección local " + String(i+1).padStart(2,"0");
  const artista = i => nombres.get(i)?.artista || "Artistas de San Bernardo";
  const enlace = p => "https://www.youtube.com/watch?v="+encodeURIComponent(p.id);
  const ruta = () => location.hash.replace(/^#\/?/,"").split("/")[0];
  function actualizar(texto) {
    const b=$("#andenSonar"), t=$("#andenEstadoBarra"), detalle=$("#andenEstado"), actual=$("#andenTitulo"), autor=$("#andenArtista"), acc=$("#andenAccion");
    if(b){b.classList.toggle("sonando",estado==="playing");b.setAttribute("aria-pressed",String(estado==="playing"));b.setAttribute("aria-label",estado==="playing"?"Pausar El Andén":"Escuchar El Andén");}
    if(t)t.textContent=estado==="idle"?"Música · Cultura · Patrimonio":titulo(indice);
    const dockEstado=$("#andenDockEstado"), dockYoutube=$("#andenDockYoutube");
    if(dockEstado)dockEstado.textContent=texto||({playing:"Está sonando · "+titulo(indice),paused:"En pausa · "+titulo(indice),loading:"Cargando…",error:"Video no disponible"}[estado]||"");
    if(dockYoutube){dockYoutube.hidden=pistas[indice].tipo!=="youtube";if(!dockYoutube.hidden)dockYoutube.href=enlace(pistas[indice]);}
    if(detalle)detalle.textContent=texto||({playing:"Está sonando en El Andén",paused:"En pausa",loading:"Cargando reproducción…",idle:"Selecciones del Andén",error:"Reproducción no disponible"}[estado]||"");
    if(actual)actual.textContent=titulo(indice);
    if(autor)autor.textContent=artista(indice);
    if(acc)acc.textContent=estado==="playing"?"Pausar":"Escuchar";
    const abrir=$("#andenExterno");if(abrir){abrir.hidden=pistas[indice].tipo!=="youtube";if(!abrir.hidden)abrir.href=enlace(pistas[indice]);}
    document.querySelectorAll("[data-anden-pista]").forEach(b=>{const i=Number(b.dataset.andenPista);b.classList.toggle("actual",i===indice);b.setAttribute("aria-pressed",String(i===indice));const label=b.querySelector(".anden-pista-titulo");if(label)label.textContent=titulo(i);});
  }
  function apiYT(){
    if(window.YT?.Player)return Promise.resolve(window.YT);
    if(apiPromesa)return apiPromesa;
    apiPromesa=new Promise((resolve,reject)=>{
      const anterior=window.onYouTubeIframeAPIReady;
      const timer=setTimeout(()=>reject(Error("YouTube no responde")),12000);
      window.onYouTubeIframeAPIReady=()=>{clearTimeout(timer);if(typeof anterior==="function")anterior();resolve(window.YT);};
      const script=document.createElement("script");script.src="https://www.youtube.com/iframe_api";script.async=true;
      script.onerror=()=>{clearTimeout(timer);reject(Error("YouTube no disponible"));};
      document.head.append(script);
    }).catch(e=>{apiPromesa=null;throw e;});
    return apiPromesa;
  }
  function limpiarPlayer(){
    generacion++;
    if(player){try{player.destroy();}catch(_){}player=null;}
    if(audio){audio.pause();audio.removeAttribute("src");audio.load();audio=null;}
  }
  function datosVideo(){
    try{
      const d=player?.getVideoData?.();
      if(d?.video_id===pistas[indice].id && d.title)nombres.set(indice,{titulo:d.title,artista:d.author||""});
    }catch(_){}
  }
  function ir(i){
    indice=(i+pistas.length)%pistas.length;
    if(!enabled)return;
    montado=true;
    const dock=$("#andenDock");if(dock)dock.hidden=false;
    limpiarPlayer();
    const actual=pistas[indice], cont=$("#andenMedia");
    if(!cont)return;
    const turno=generacion;estado="loading";quiereSonar=true;actualizar();
    cont.replaceChildren();
    if(actual.tipo==="mp3"){
      audio=document.createElement("audio");audio.controls=true;audio.preload="metadata";audio.src=actual.url;
      audio.addEventListener("playing",()=>{estado="playing";actualizar();});
      audio.addEventListener("pause",()=>{estado="paused";actualizar();});
      audio.addEventListener("ended",()=>ir(indice+1));cont.append(audio);
      audio.play().catch(()=>{estado="paused";actualizar("Pulsa reproducir para comenzar.");});return;
    }
    const marco=document.createElement("div");marco.id="andenYT";cont.append(marco);
    apiYT().then(YT=>{
      if(!montado||turno!==generacion)return;
      player=new YT.Player("andenYT",{
        width:"100%",height:"100%",videoId:actual.id,
        playerVars:{autoplay:1,controls:1,playsinline:1,rel:0,origin:location.origin},
        events:{
          onReady:e=>{if(turno!==generacion)return;datosVideo();estado="paused";actualizar("Pulsa reproducir en el video si no comienza automáticamente.");if(quiereSonar)e.target.playVideo();},
          onStateChange:e=>{
            if(turno!==generacion)return;datosVideo();
            if(e.data===YT.PlayerState.ENDED){ir(indice+1);return;}
            if(e.data===YT.PlayerState.PLAYING)estado="playing";
            else if(e.data===YT.PlayerState.PAUSED)estado="paused";
            else if(e.data===YT.PlayerState.BUFFERING)estado="loading";
            actualizar();
          },
          onError:()=>{if(turno!==generacion)return;estado="error";actualizar("Este video no se puede reproducir aquí. Ábrelo en YouTube o pasa a la siguiente canción.");}
        }
      });
    }).catch(()=>{
      if(!montado||turno!==generacion)return;
      // Reproductor oficial alternativo cuando la API de control no está disponible.
      const iframe=document.createElement("iframe");iframe.src="https://www.youtube.com/embed/"+actual.id+"?autoplay=1&playsinline=1";
      iframe.title="Video de la selección musical de El Andén";iframe.allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture; web-share";iframe.allowFullscreen=true;
      cont.replaceChildren(iframe);estado="paused";actualizar("Usa los controles del video. Puedes elegir la siguiente pista manualmente.");
    });
  }
  function alternar(){
    if(!enabled)return;
    if(!montado){ir(indice);return;}
    if(estado==="playing"){quiereSonar=false;if(player?.pauseVideo)player.pauseVideo();else if(audio)audio.pause();return;}
    quiereSonar=true;
    if(player?.playVideo&&estado!=="error"){player.playVideo();return;}
    if(audio){audio.play().catch(()=>actualizar("Pulsa reproducir en el audio."));return;}
    if(estado==="loading")return;
    ir(indice);
  }
  function pagina(){
    if(!enabled)return null;
    return `<section class="anden-portada"><div class="contenedor"><p class="migas"><a href="/#/">Inicio</a> / El Andén</p><div class="anden-identidad"><img src="/img/el-anden.svg" alt="" width="88" height="88"><div><h1>El Andén</h1><p>Música · Cultura · Patrimonio</p></div></div><p class="anden-intro">La música tiene su lugar de encuentro. Descubre las voces y los sonidos de San Bernardo.</p></div></section>
    <section class="seccion anden-contenido"><div class="contenedor anden-layout"><div class="anden-reproductor"><div class="anden-ahora"><span id="andenEstado" role="status">Selecciones del Andén</span><h2 id="andenTitulo"></h2><p id="andenArtista"></p></div><div class="anden-media"><button type="button" class="anden-iniciar" id="andenIniciar"><img src="/img/el-anden.svg" alt="" width="84" height="84"><strong>Escuchar El Andén</strong><small>Controla la reproducción desde la barra superior.</small></button></div><div class="anden-controles"><button type="button" class="btn btn-borde" id="andenAnterior" aria-label="Pista anterior">‹ Anterior</button><button type="button" class="btn btn-rojo" id="andenAccion">Escuchar</button><button type="button" class="btn btn-borde" id="andenSiguiente" aria-label="Pista siguiente">Siguiente ›</button></div><a id="andenExterno" class="anden-youtube" target="_blank" rel="noopener noreferrer">Abrir video en YouTube ↗</a></div><div class="anden-seleccion"><div class="seccion-cab"><h2 class="titulo">Selecciones del Andén</h2></div><p>Artistas de San Bernardo · ${pistas.length} videos</p><div class="anden-lista">${pistas.map((p,i)=>`<button type="button" data-anden-pista="${i}" aria-pressed="false"><img src="https://i.ytimg.com/vi/${p.id}/mqdefault.jpg" alt="" loading="lazy" width="120" height="68"><span><strong class="anden-pista-titulo">Selección local ${String(i+1).padStart(2,"0")}</strong><small>YouTube · Ver y escuchar</small></span><span aria-hidden="true">›</span></button>`).join("")}</div></div></div></section>`;
  }
  function detener(){
    montado=false;quiereSonar=false;limpiarPlayer();estado="idle";
    $("#andenMedia")?.replaceChildren();const dock=$("#andenDock");if(dock)dock.hidden=true;actualizar();
  }
  function desmontar(){ /* El reproductor vive fuera de #app y conserva la pista. */ }
  function montar(){
    if(!enabled||!$("#andenIniciar"))return;
    $("#andenIniciar").addEventListener("click",alternar);
    $("#andenAccion").addEventListener("click",alternar);
    $("#andenAnterior").addEventListener("click",()=>ir(indice-1));
    $("#andenSiguiente").addEventListener("click",()=>ir(indice+1));
    document.querySelectorAll("[data-anden-pista]").forEach(b=>b.addEventListener("click",()=>ir(Number(b.dataset.andenPista))));
    actualizar();
  }
  const barra=$("#andenBarra");
  if(barra){barra.hidden=!enabled;$("#andenSonar").addEventListener("click",alternar);}
  $("#andenBarraSiguiente")?.addEventListener("click",()=>ir(indice+1));
  $("#andenDockCerrar")?.addEventListener("click",detener);
  window.CCPMAnden={pagina,montar,desmontar,enabled,activo:()=>montado};
})();
