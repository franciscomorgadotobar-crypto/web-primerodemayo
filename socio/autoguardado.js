/* Copias privadas por pestaña. No se publica ni se guarda una ficha automáticamente. */
(function () {
  "use strict";
  const panel=document.getElementById("recuperacionEditor"), form=document.getElementById("formEditar");
  if (!panel || !form) return;
  const estado=document.getElementById("estadoCopia"), cont=document.getElementById("copiasLocales");
  const val=n=>form.elements.namedItem(n)?.value || "";
  let token=panel.dataset.token;
  const tipo=val("tipo"), id=val("id"), vista=val("vista"), prefijo="ccpm-copia-v1:"+panel.dataset.usuario+":";
  let clave=prefijo+token;
  const nombres=new Set(["titulo","cuerpo","imagen_id","miniatura_id","portada_id","franja_id","franja_x","franja_y","galeria","portada_fotos"]);
  function campos() {
    const p={};
    for (const el of form.elements) {
      if (!nombres.has(el.name) && !/^d\[[a-zA-Z0-9_]+\]$/.test(el.name)) continue;
      p[el.name]=el.type==="checkbox" ? (el.checked?"1":"") : el.value;
    }
    return p;
  }
  function leer(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (_) { return null; } }
  function borrar(t) { try { localStorage.removeItem(prefijo+t); } catch (_) {} }
  if (panel.dataset.limpiar) borrar(panel.dataset.limpiar);
  function persistir(copia) { try { localStorage.setItem(clave,JSON.stringify(copia)); return true; } catch (_) { return false; } }
  function datos(copia) {
    return new URLSearchParams({csrf:val("csrf"),token:copia.token,tipo:copia.tipo,id:copia.id,vista:copia.vista,campos:JSON.stringify(copia.campos)});
  }
  let anterior=JSON.stringify(campos()), pendiente=null, enviando=false, timer=null, saliendo=false;
  let respaldado=panel.dataset.recuperada==="1", localOk=false, errorRed=false, ultimoIntento=0;
  const nuevos=()=>Array.from(form.querySelectorAll('input[type=file]')).some(el=>el.files?.length);
  function mostrar(texto) {
    estado.textContent=texto+(nuevos()?" Hay archivos nuevos pendientes de subir; guarda el formulario para conservarlos.":"");
  }
  function actualizar(forzar=false) {
    const actual=campos(), json=JSON.stringify(actual);
    if (!forzar && json===anterior) return;
    anterior=json;
    pendiente={token,tipo,id,vista,campos:actual,fecha:Date.now()};
    localOk=persistir(pendiente);
    respaldado=false; errorRed=false;
    mostrar(localOk?"Copia guardada en este navegador. Sincronizando…":"Sincronizando respaldo…");
    clearTimeout(timer); if (!saliendo) timer=setTimeout(enviar,1000);
  }
  async function enviar() {
    if (!pendiente || enviando || saliendo) return;
    const copia=pendiente; enviando=true; ultimoIntento=Date.now();
    try {
      const r=await fetch("autoguardado.php",{method:"POST",body:datos(copia),credentials:"same-origin",cache:"no-store"});
      const j=await r.json();
      if (r.status===409 && pendiente && window.crypto?.getRandomValues) {
        // La misma copia pudo guardarse desde otra pestaña. No desechar lo escrito aquí.
        const viejo=token;
        token=Array.from(crypto.getRandomValues(new Uint8Array(16)),n=>n.toString(16).padStart(2,"0")).join("");
        clave=prefijo+token; form.elements.namedItem("autoguardado_token").value=token;
        pendiente={...pendiente,token,fecha:Date.now()};
        if(persistir(pendiente)) borrar(viejo);
        return;
      }
      if (!r.ok || !j.ok) throw new Error(String(r.status));
      if (pendiente===copia) {
        pendiente=null; respaldado=true; errorRed=false;
        mostrar("Copia respaldada · "+new Date().toLocaleTimeString("es-CL",{hour:"2-digit",minute:"2-digit"}));
      }
    } catch (_) {
      errorRed=true;
      if (pendiente===copia) mostrar(localOk?"Sin conexión al respaldo. Copia disponible en este navegador.":"No se pudo respaldar. Mantén esta página abierta y guarda cuando puedas.");
    } finally { enviando=false; if (pendiente && pendiente!==copia && !saliendo) timer=setTimeout(enviar,300); }
  }
  form.addEventListener("input",()=>actualizar());
  form.addEventListener("change",()=>{actualizar(); if(nuevos()) mostrar("Archivos nuevos sin subir.");});
  // Algunos selectores de imágenes cambian campos ocultos mediante JS sin disparar input.
  setInterval(()=>{actualizar(); if(pendiente && errorRed && !enviando && Date.now()-ultimoIntento>=15000) enviar();},2500);
  window.addEventListener("online",enviar);
  form.addEventListener("submit",e=>{
    if(e.defaultPrevented) return;
    actualizar();
    // pagehide mantiene la copia local aunque falle el guardado o se interrumpa la conexión.
    saliendo=true; clearTimeout(timer);
    if(pendiente) persistir(pendiente);
  });
  window.addEventListener("pagehide",()=>{
    actualizar(); if(pendiente) {
      persistir(pendiente);
      if(!saliendo && navigator.sendBeacon) {
        const body=datos(pendiente);
        if(new TextEncoder().encode(body.toString()).length < 60000) navigator.sendBeacon("autoguardado.php",body);
      }
    }
  });
  window.addEventListener("pageshow",()=>{saliendo=false; if(pendiente) enviar();});
  window.addEventListener("beforeunload",e=>{
    if(!saliendo && (nuevos() || (pendiente && !localOk && !respaldado))) { e.preventDefault(); e.returnValue=""; }
  });
  // Recuperación de respaldo local, incluida la última escritura si se cortó la red.
  try {
    const copias=[];
    for(let i=0;i<localStorage.length;i++) {
      const k=localStorage.key(i);
      if(!k || !k.startsWith(prefijo)) continue;
      const c=leer(k);
      if(k===clave) {
        // Al abrir la copia del servidor, puede haber una escritura local más reciente.
        if(panel.dataset.recuperada!=="1" || !c || !c.campos || !Object.keys(c.campos).some(n=>c.campos[n]!==campos()[n])) continue;
      }
      if(c && c.tipo===tipo && String(c.id)===id && (id!=="0" || c.vista===vista) && /^[a-f0-9]{32}$/.test(c.token)) copias.push(c);
    }
    copias.sort((a,b)=>b.fecha-a.fecha);
    for(const c of copias.slice(0,10)) {
      const b=document.createElement("button");
      b.type="button"; b.className="btn btnline";
      b.textContent=(c.token===token?"Revisar copia de este dispositivo · ":"Recuperar copia local · ")+(c.campos.titulo||"Sin título")+" · "+new Date(c.fecha).toLocaleString("es-CL");
      b.addEventListener("click",async()=>{
        if(!confirm("¿Abrir esta copia para revisar sus cambios? No se publicará nada.")) return;
        actualizar(); if(pendiente) persistir(pendiente);
        b.disabled=true;
        try {
          const r=await fetch("autoguardado.php",{method:"POST",body:datos(c),credentials:"same-origin",cache:"no-store"});
          if(r.status===409) { borrar(c.token); b.remove(); mostrar("Esta copia ya fue guardada."); return; }
          if(!r.ok || !(await r.json()).ok) throw new Error("error");
          saliendo=true; location.href="editar.php?recuperar="+encodeURIComponent(c.token);
        } catch (_) { b.disabled=false; mostrar("No se pudo abrir la copia local. Se conserva en este navegador."); }
      });
      cont.append(b);
    }
  } catch (_) {}
  if(panel.dataset.reintentar==="1") actualizar(true);
})();
