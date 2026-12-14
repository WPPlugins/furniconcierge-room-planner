/* Exports use only the server-rendered, validated composition. */
(()=>{
  'use strict';
  const filename=(name,ext='.png')=>'plan-'+String(name||'composition').normalize('NFD').replace(/[\u0300-\u036f]/g,
    '').replace(/[^a-zA-Z0-9-]/g,'-').replace(/-+/g,'-').slice(0,65)+ext;
/* rc90 : messages en français par défaut (simulateur : traduits à l'écran par i18n.js) ; l'aperçu de l'administration fournit les siens (WordPress). */
  async function png(svg,msg={}){
    if(typeof svg!=='string'||!svg.startsWith('<svg '))throw Error(msg.missing||'Aperçu du plan indisponible.');
    const url=URL.createObjectURL(new Blob([svg],{
      type:'image/svg+xml;charset=utf-8'
    }));
    try{
      const img=new Image();
      await new Promise((resolve,reject)=>{
        img.onload=resolve;
        img.onerror=()=>reject(Error(msg.prepare||'Impossible de préparer l’image.'));
        img.src=url;
      });
      const canvas=document.createElement('canvas');
      canvas.width=img.naturalWidth;
      canvas.height=img.naturalHeight;
      const ctx=canvas.getContext('2d');
      if(!ctx)throw Error(msg.export||'Export image indisponible.');
      ctx.drawImage(img,0,0);
      return await new Promise((resolve,reject)=>canvas.toBlob(b=>b?resolve(b):reject(Error(msg.export||
        'Export image indisponible.')),'image/png'));
    }finally{
      URL.revokeObjectURL(url);
    }
  }
  function download(blob,name,ext){
    const url=URL.createObjectURL(blob),a=document.createElement('a');
    a.href=url;
    a.download=filename(name,ext);
    document.body.append(a);
    a.click();
    a.remove();
    setTimeout(()=>URL.revokeObjectURL(url),30000);
  }
  async function exportPlan(svg,name,share=false,msg={}){
    const blob=await png(svg,msg);
    if(share&&typeof File==='function'){
      const file=new File([blob],filename(name),{type:'image/png'});
      if(navigator.canShare?.({files:[file]})){
        try{
          await navigator.share({files:[file],title:(store()?store()+' — ':'')+name});
          return 'Plan partagé.';
        }catch(e){
          if(e.name==='AbortError')return 'Partage annulé.';
        }
      }
    }
    download(blob,name);
    return share?'Image téléchargée : vous pouvez la joindre à WhatsApp ou à un message.':(msg.downloaded||
      'Image du plan téléchargée.');
  }
/* rc90 : nom réglé de la boutique (plus de nom écrit en dur dans le titre de partage). 2.0.0-rc2 (A3) : boutique réglée dans la 2D. */
  function store(){
    return String(window.furnicPlanner?.plannerLanguage?.brand?.names?.fr||'').trim();
  }
/* 2.0.0-rc3 (A2) : plan vérifié en SVG (2D seule), même image que le PNG. */
  function exportSvg(svg,name,msg={}){
    if(typeof svg!=='string'||!svg.startsWith('<svg '))throw Error(msg.missing||'Aperçu du plan indisponible.');
    download(new Blob([svg],{
      type:'image/svg+xml;charset=utf-8'
    }),name,'.svg');
    return 'Plan SVG téléchargé.';
  }
  window.FurnicPlanExport={exportPlan,png,exportSvg};
  document.querySelectorAll('[data-furnic-plan-preview]').forEach(box=>{
    const img=box.querySelector('img'),status=box.querySelector('[role="status"]');
    box.querySelectorAll('[data-plan-action]').forEach(button=>button.onclick=async()=>{
      if(button.dataset.planAction==='expand'){
        const expanded=box.classList.toggle(
          'furnic-preview-large');/* rc86 : libellés traduits par l'administration (data-label-*) */
        button.textContent=expanded?(button.dataset.labelShrink||'Réduire le plan'):(button.dataset.labelExpand||
          'Agrandir le plan');
        return;
      }
      button.disabled=true;
      try{
        const svg=new TextDecoder().decode(Uint8Array.from(atob(img.src.split(',')[1]),c=>c.charCodeAt(0)));
        const d=box.dataset;
        status.textContent=await exportPlan(svg,d.planName,false,{
          missing:d.msgMissing,prepare:d.msgPrepare,export:d.msgExport,downloaded:box.dataset.msgDownloaded
        });
      }catch(e){
        status.textContent=e.message;
      }finally{
        button.disabled=false;
      }
    });
  });
})();
