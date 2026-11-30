(() => {
  'use strict';
  const folders = Array.from(document.querySelectorAll('.med-carpeta'));
  const normalize = s => s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
  const load = async folder => {
    if (folder.dataset.loading === '1') return;
    const page = Number(folder.dataset.pagina || 0) + 1;
    const button=folder.querySelector('.med-cargar'), status=folder.querySelector('.med-estado'), grid=folder.querySelector('.med-grid');
    if (button.hidden) return;
    folder.dataset.loading='1'; button.disabled=true; status.textContent='Cargando fotos…';
    try {
      const url=new URL('medios.php',location.href); url.search=new URLSearchParams({lote:'1',carpeta:folder.dataset.carpeta,pagina:String(page)});
      const response=await fetch(url,{credentials:'same-origin',cache:'no-store'});
      if(!response.ok)throw Error('No disponible');
      const result=await response.json();
      if(typeof result.html!=='string'||!Number.isFinite(result.total))throw Error('Respuesta no válida');
      grid.insertAdjacentHTML('beforeend',result.html);
      folder.dataset.pagina=String(page);
      status.textContent=grid.querySelectorAll('.med-mini').length+' fotos visibles · '+result.total+' en carpeta';
      button.textContent='Ver más'; button.hidden=result.mostradas>=result.total;
    } catch { status.textContent='No se pudieron cargar las fotos. Vuelve a intentarlo.'; button.textContent='Reintentar'; }
    finally {folder.dataset.loading='0';button.disabled=false;}
  };
  for(const folder of folders){
    folder.addEventListener('toggle',()=>{if(folder.open){
      for(const other of folders)if(other!==folder)other.open=false;
      if(Number(folder.dataset.pagina)===0)load(folder);
    }});
    folder.querySelector('.med-cargar').addEventListener('click',()=>load(folder));
  }
  document.getElementById('medBuscar')?.addEventListener('input',e=>{
    const q=normalize(e.target.value.trim());let found=0;
    for(const folder of folders){const visible=normalize(folder.querySelector('summary').textContent).includes(q);folder.hidden=!visible;if(visible)found++;else folder.open=false;}
    document.getElementById('medVacio').hidden=found>0;
  });
})();
