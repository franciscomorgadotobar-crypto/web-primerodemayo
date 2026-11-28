/* Enlaces públicos: usa exclusivamente noticias publicadas por Soy socio. */
(function(){
  "use strict";
  const data=window.CCPM_DATOS;
  const noticias=Array.isArray(data && data.noticias)?data.noticias:[];
  const cont=document.getElementById("noticias");
  const publicadas=noticias.filter(n=>n && /^[a-z0-9-]{1,120}$/.test(n.id || "") && typeof n.titulo==="string" && n.titulo.trim() && typeof n.cuerpo==="string" && n.cuerpo.trim()).sort((a,b)=>String(b.fecha || "").localeCompare(String(a.fecha || ""))).slice(0,2);
  for(const n of publicadas){
    const a=document.createElement("a");a.className="noticia";a.href="/noticia/"+encodeURIComponent(n.id);
    const foto=n.img && (n.img.url || n.img.mini);
    if(typeof foto==="string" && /^\/media\/[a-zA-Z0-9_./-]+$/.test(foto) && !foto.includes("..")){
      const im=document.createElement("img");im.src=foto;im.alt="";im.loading="lazy";im.decoding="async";im.addEventListener("error",()=>im.remove());a.append(im);
    }
    const box=document.createElement("div"), h=document.createElement("h3");h.textContent=n.titulo;box.append(h);a.append(box);cont.append(a);
  }
  if(publicadas.length)document.getElementById("actualidad").hidden=false;
  const share=document.getElementById("compartir"), msg=document.getElementById("avisoCompartir"), url="https://culturasanbernardo.cl/enlaces/";
  if(navigator.share || (navigator.clipboard && navigator.clipboard.writeText)){
    share.hidden=false;share.addEventListener("click",async()=>{
      try{if(navigator.share)await navigator.share({title:"Centro Cultural Primero de Mayo",url});else{await navigator.clipboard.writeText(url);msg.textContent="Enlace copiado."}}
      catch(e){if(e.name!=="AbortError")msg.textContent="No se pudo compartir. Copia la dirección de esta página."}
    });
  }
})();
