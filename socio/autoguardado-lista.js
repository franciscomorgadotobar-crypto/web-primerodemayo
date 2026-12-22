/* Permite localizar una copia local que aún no alcanzó a sincronizarse. */
(function(){
  "use strict";
  const panel=document.getElementById("copias"), cont=document.getElementById("copiasDispositivo");
  if(!panel||!cont) return;
  const prefijo="ccpm-copia-v1:"+panel.dataset.usuario+":";
  try {
    if(panel.dataset.descartada) localStorage.removeItem(prefijo+panel.dataset.descartada);
    const copias=[];
    for(let i=0;i<localStorage.length;i++){
      const k=localStorage.key(i);
      if(!k||!k.startsWith(prefijo)) continue;
      try {
        const c=JSON.parse(localStorage.getItem(k));
        if(c && c.tipo===panel.dataset.tipo && /^[a-f0-9]{32}$/.test(c.token)) {
          const servidor=panel.querySelector('a[href="editar.php?recuperar='+c.token+'"]');
          if(!servidor || Number(c.fecha)>Number(servidor.dataset.fecha)) copias.push(c);
        }
      } catch (_) {}
    }
    for(const c of copias.sort((a,b)=>b.fecha-a.fecha).slice(0,30)){
      const fila=document.createElement("div");
      fila.className="mini"; fila.style.marginTop="8px";
      const a=document.createElement("a");
      const id=Number(c.id);
      a.href=id>0?"editar.php?id="+id:"editar.php?tipo="+encodeURIComponent(c.tipo)+(c.vista==="asi-fue"?"&vista=asi-fue":"");
      a.textContent="Abrir respaldo de este dispositivo: "+(c.campos.titulo||"Sin título");
      fila.append(a,document.createTextNode(" · "+new Date(c.fecha).toLocaleString("es-CL")));
      cont.append(fila);
    }
  } catch (_) {}
})();
