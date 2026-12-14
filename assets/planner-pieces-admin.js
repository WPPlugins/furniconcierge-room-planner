/* rc102 : écran « Pièces du simulateur » — compteur à la demande, plan miniature (pièces côte à côte, à l'échelle, formes du
   simulateur via FurnicGeometry.polygon), confirmation des actions qui écrivent. Aucun moteur de dessin nouveau. */
(function(g){
  'use strict';
  const GAP=20;
/** SVG des pièces côte à côte : [{w,d,shape,cut_x,cut_y,label,ready}] → texte SVG (aussi testé sous Node). */
  function miniature(pieces,geo,width){
    const list=(Array.isArray(pieces)?pieces:[]).filter(p=>p&&isFinite(p.w)&&isFinite(p.d)&&p.w>0&&p.d>0);
    if(!list.length)return '';
    let x=0;
    const polys=list.map(p=>{
      const poly=geo.polygon({
        x,y:0,w:+p.w,d:+p.d,rot:0,shape:p.shape==='bevel'?'bevel':'rect',cut_x:+p.cut_x||0,cut_y:+p.cut_y||0
      });
      x+=+p.w+GAP;
      return {p,poly};
    });
    const total=x-GAP,depth=Math.max(...list.map(p=>+p.d)),k=Math.min(1,(width||600)/total);
    const esc=s=>String(s).replace(/[&<>"]/g,c=>({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'
    }[c]));
    const shapes=polys.map(({p,poly})=>'<polygon class="'+(p.ready?'is-ready':'is-error')+'" points="'+poly.map(v=>(v[
      0]*k).toFixed(1)+','+(v[1]*k).toFixed(1)).join(' ')+'"><title>'+esc(p.label||'')+' — '+(+p.w)+' × '+(+p.d)+
      ' cm</title></polygon>').join('');
    return '<svg xmlns="http://www.w3.org/2000/svg" role="img" width="'+(total*k).toFixed(0)+'" height="'+(
      depth*k).toFixed(0)+'" viewBox="0 0 '+(total*k).toFixed(1)+' '+(depth*k).toFixed(1)+'">'+shapes+'</svg>';
  }
/* 1.9.0-rc2 : vignette d'un modèle prêt à poser (pièces posées comme dans le simulateur, FurnicGeometry.polygon) → texte SVG */
  function presetSvg(model,geo,size){
    if(!model||!Array.isArray(model.pieces)||!model.pieces.length)return '';
    const polys=model.pieces.map(p=>geo.polygon(p)),xs=polys.flat().map(v=>v[0]),ys=polys.flat().map(v=>v[1]),l=
      Math.min(...xs),t=Math.min(...ys),W=Math.max(...xs)-l,D=Math.max(...ys)-t,k=(size||110)/Math.max(W,D,1);
    return '<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" width="'+(W*k).toFixed(0)+'" height="'+(
      D*k).toFixed(0)+'" viewBox="0 0 '+(W*k).toFixed(1)+' '+(D*k).toFixed(1)+'">'+polys.map(poly=>'<polygon points="'+
      poly.map(v=>((v[0]-l)*k).toFixed(1)+','+((v[1]-t)*k).toFixed(1)).join(' ')+'"/>').join('')+'</svg>';
  }
  const api={miniature,presetSvg};
  if(typeof module==='object'){
    module.exports=api;
    return;
  }
  g.FurnicPiecesAdmin=api;
  const d=g.document,cfg=g.furnicPieces||{},i18n=cfg.i18n||{};
/* 1.9.0-rc9 : rubriques de la fiche d'un produit (design Paramètres). Sans JavaScript, toutes les rubriques restent affichées.
   Anciennes ancres (retour d'un enregistrement) → rubrique correspondante ; ?piece=… → « Ajouter / modifier une pièce ». */
  const nav=d.querySelector('.furnic-pieces-nav');
  let show=null;/* 1.11.0-rc1 : rubriques relues à chaque fois (remplacées sans rechargement) */
  if(nav){
    const links=[...nav.querySelectorAll('a[data-section]')];
    const alias={
      'furnic-piece-form':'furnic-sec-add','furnic-editor':'furnic-sec-editor','furnic-presets':'furnic-sec-layouts'
    };
    show=(id,scroll)=>{
      const sections=[...d.querySelectorAll('.furnic-pieces-section')];
      if(!sections.some(s=>s.id===id))id=sections[0]&&sections[0].id;
      sections.forEach(s=>{
        s.hidden=s.id!==id;
      });
      links.forEach(a=>{
        if(a.getAttribute('data-section')===id)a.setAttribute('aria-current','page');
        else a.removeAttribute('aria-current');
      });
      try{
        g.history.replaceState(null,'','#'+id);
      }catch(e){}if(scroll){
        const s=d.getElementById(id);
        if(s)s.scrollIntoView({block:'start'});
      }
    };
    links.forEach(a=>a.addEventListener('click',e=>{
      e.preventDefault();
      show(a.getAttribute('data-section'),false);
    }));
    const h=(g.location.hash||'').slice(1);
    show(alias[h]||(h||(/[?&]piece=/.test(g.location.search)?'furnic-sec-add':'')),false);
  }
/** 1.11.0-rc1 : liaisons des formulaires d'une partie de la page — au chargement (document), puis pour chaque rubrique remplacée
    sans rechargement (refresh). Mêmes comportements qu'avant. */
  function bind(root){
 /* « Modifier dans l'éditeur » / « + Nouveau modèle » : ouvre l'éditeur sur ce modèle */
    if(show)root.querySelectorAll('[data-editor-target]').forEach(b=>b.addEventListener('click',()=>{
      show('furnic-sec-editor',true);
      const pick=d.querySelector('.furnic-editor-bar select');
      const v=b.getAttribute('data-editor-target');
      if(pick&&[...pick.options].some(o=>o.value===v)){
        pick.value=v;
        pick.dispatchEvent(new Event('change'));
      }
    }));
/* 1.9.0-rc9 : type en vignettes — aide du type, côté de l'accoudoir seulement pour une extrémité ou une méridienne */
    root.querySelectorAll('.furnic-pieces-form').forEach(f=>{
      const sync=()=>{
        const r=f.querySelector('input[name$="[type]"]:checked');
        if(!r)return;
        const t=r.value,arm=f.querySelector('[data-arm-row]'),dor=f.querySelector('[data-dormeuse-only]');
        if(arm)arm.hidden=!['end','dormeuse'].includes(t);
        if(dor)dor.hidden=t!=='dormeuse';
        const help=r.closest('.furnic-pieces-row');
        const p=help&&help.querySelector('.furnic-pieces-help');
        if(p)p.textContent=r.getAttribute('data-help')||'';
      };
      f.addEventListener('change',e=>{
        if(e.target&&/\[type\]$/.test(e.target.name||''))sync();
      });
      sync();
    });
    root.querySelectorAll('.furnic-pieces-mini[data-pieces]').forEach(fig=>{
      let pieces=[];
      try{
        pieces=JSON.parse(fig.getAttribute('data-pieces'));
      }catch(e){}const svg=miniature(pieces,g.FurnicGeometry,Math.min(800,fig.clientWidth||600));
      if(svg){
        fig.insertAdjacentHTML('afterbegin',svg);
        const cap=fig.querySelector('figcaption'),el=fig.querySelector('svg');
        if(cap&&el)el.setAttribute('aria-label',cap.textContent);
      }
    });
    root.querySelectorAll('form[data-confirm]').forEach(f=>f.addEventListener('submit',e=>{
      if(!g.confirm(f.getAttribute('data-confirm')))e.preventDefault();
    }));
    root.querySelectorAll('form.furnic-presets-form[data-catalog]').forEach(presetsForm);
    root.querySelectorAll('form.furnic-presets-form [data-preset-custom]').forEach(presetRemove);
    measures(root.querySelector('#furnic-piece-form'));
    root.querySelectorAll('.furnic-pieces-bulk').forEach(bulk);
    productSearch(root);
  }
/** 1.11.0-rc2 : recherche de produit par nom — recherche de produits de WooCommerce (selectWoo, action « woocommerce_json_search_products »).
    Le produit choisi remplit le champ numéro voisin, seul envoyé ; sans cette recherche (ou sans JavaScript), le champ numéro reste seul. */
  function productSearch(root){
    const $=g.jQuery;
    if(!$||!$.fn||!$.fn.selectWoo||!g.wc_enhanced_select_params)return;
    const list=[...root.querySelectorAll('select.furnic-product-search')].filter(s=>!s.hasAttribute(
      'data-furnic-bound')&&d.getElementById(s.getAttribute('data-furnic-target')||''));
    if(!list.length)return;
    list.forEach(s=>{
      s.setAttribute('data-furnic-bound','');
      const w=s.closest('.furnic-product-find');
      if(w)w.hidden=false;
      s.hidden=false;
    });
    $(d.body).trigger('wc-enhanced-select-init');
 /* un numéro retapé efface le choix affiché ; effacer le choix ne vide le numéro que s'il vient de ce choix */
    list.forEach(s=>{
      const t=d.getElementById(s.getAttribute('data-furnic-target'));
      let mine=false,last='';
      $(s).on('change',()=>{
        const v=s.value||'';
        if(v!==''){
          last=v;
          mine=true;
          t.value=v;
          t.dispatchEvent(new Event('input',{bubbles:true}));
          mine=false;
        }else if(t.value===last){
          last='';
          t.value='';
        }
      });
      t.addEventListener('input',()=>{
        if(mine||!s.value)return;
        last='';
        $(s).val(null).trigger('change.select2');
      });
    });
  }
  bind(d);
  const btn=d.getElementById('furnic-pieces-count'),out=d.getElementById('furnic-pieces-count-result');
  if(btn&&out)btn.addEventListener('click',async()=>{
    btn.disabled=true;
    out.textContent=i18n.counting||'…';
    let page=1,ready=0,total=0;
    try{
      for(;;
      ){
        const body=new URLSearchParams({
          action:'furnic_pieces_count',page:String(page),_ajax_nonce:cfg.nonce||''
        });
        const r=await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',body});
        const j=await r.json();
        if(!j||!j.success)throw new Error();
        ready+=j.data.ready;
        total+=j.data.total;
        out.textContent=(i18n.count||'%1$d / %2$d').replace('%1$d',ready).replace('%2$d',total);
        if(j.data.done)break;
        page++;
      }
    }
    catch(e){
      out.textContent=i18n.error||'';
    }
    btn.disabled=false;
  });
/* rc103 : application d'un modèle à toute une catégorie, par paquets (une page à la fois, jusqu'à la dernière) */
  d.querySelectorAll('[data-apply-template]').forEach(b=>b.addEventListener('click',async()=>{
    const res=d.getElementById('furnic-pieces-apply-result');
    b.disabled=true;
    if(res)res.textContent=i18n.applying||'…';
    let page=1,done=0;
    const refused=[];
    try{
      for(;;
      ){
        const body=new URLSearchParams({
          action:'furnic_pieces_apply',template:b.getAttribute('data-apply-template'),cat:b.getAttribute(
            'data-apply-cat'),adjust:b.getAttribute('data-apply-adjust')||'{}',page:String(page),_ajax_nonce:
            cfg.applyNonce||''
        });
        const r=await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',body});
        const j=await r.json();
        if(!j||!j.success)throw new Error();
        done+=j.data.done;
        (j.data.refused||[]).forEach(x=>refused.push(x));
        if(res)res.textContent=(i18n.applied||'%1$d / %2$d').replace('%1$d',done).replace('%2$d',refused.length);
        if(j.data.finished)break;
        page++;
      }
      if(res&&refused.length){
        const ul=d.createElement('ul');
        refused.forEach(t=>{
          const li=d.createElement('li');
          li.textContent=t;
          ul.appendChild(li);
        });
        res.after(ul);
      }
    }
    catch(e){
      if(res)res.textContent=i18n.error||'';
      b.disabled=false;
    }
  }));
/* rc105 : import CSV confirmé, par paquets ; choix par produit (remplacer / ajouter / ne pas importer) */
/* une reprise après erreur reprend au paquet en échec ; le serveur saute les produits déjà traités */
  d.querySelectorAll('[data-csv-token]').forEach(b=>{
    let page=1,done=0;
    const refused=[];
    b.addEventListener('click',async()=>{
      const res=d.getElementById('furnic-csv-result');
      b.disabled=true;
      if(res)res.textContent=i18n.applying||'…';
      const choices={};
      d.querySelectorAll('input[data-csv-product]:checked').forEach(r=>{
        choices[r.getAttribute('data-csv-product')]=r.value;
      });
      try{
        for(;;
        ){
          const body=new URLSearchParams({
            action:'furnic_pieces_csv_import',token:b.getAttribute('data-csv-token'),choices:JSON.stringify(choices),
              page:String(page),_ajax_nonce:cfg.csvNonce||''
          });
          const r=await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',body});
          const j=await r.json();
          if(!j||!j.success)throw new Error(j&&j.data&&j.data.message||'');
          done+=j.data.done;
          (j.data.refused||[]).forEach(x=>refused.push(x));
          if(res)res.textContent=(i18n.imported||'%1$d / %2$d').replace('%1$d',done).replace('%2$d',refused.length);
          if(j.data.finished)break;
          page++;
        }
        if(res&&refused.length){
          const ul=d.createElement('ul');
          refused.forEach(t=>{
            const li=d.createElement('li');
            li.textContent=t;
            ul.appendChild(li);
          });
          res.after(ul);
        }
      }
      catch(e){
        if(res)res.textContent=e.message||i18n.error||'';
        b.disabled=false;
      }
    });
  });
/* 1.9.0-rc2 : modèles prêts à poser — aperçu de chaque modèle automatique et de chaque modèle ajouté, recalculé pendant la saisie
   avec le même calcul que le simulateur (FurnicGeometry.presets / customPreset) ; l'enregistrement reste contrôlé par le serveur. */
/* 2.3.11 : « Retirer ce modèle » coché → limites des champs du modèle (min, max, required) levées : un champ hors limites d'un modèle
   retiré ne bloque plus le formulaire. Les champs restent actifs et envoyés (après un refus pour une autre cause, le modèle est
   réaffiché tel quel). Décoché → limites remises. Le serveur retire le modèle sur la case seule. */
  function presetRemove(box){
    const cb=box.querySelector('input[type="checkbox"][name$="[remove]"]');
    if(!cb||cb.hasAttribute('data-furnic-bound'))return;
    cb.setAttribute('data-furnic-bound','');
    const LIM=['min','max','required'];
    const sync=()=>box.querySelectorAll('input:not([type="hidden"]),select,textarea').forEach(x=>{
      if(x===cb)return;
      if(x.type==='number'){/* pas : décimale tapée à la main acceptée tant que le modèle est retiré */
        if(cb.checked&&!x.hasAttribute('data-furnic-step')){
          x.setAttribute('data-furnic-step',x.getAttribute('step')||'');
          x.setAttribute('step','any');
        }else if(!cb.checked&&x.hasAttribute('data-furnic-step')){
          const s=x.getAttribute('data-furnic-step');
          if(s)x.setAttribute('step',s);else x.removeAttribute('step');
          x.removeAttribute('data-furnic-step');
        }
      }
      LIM.forEach(a=>{
        const k='data-furnic-'+a;
        if(cb.checked&&x.hasAttribute(a)){
          x.setAttribute(k,x.getAttribute(a));
          x.removeAttribute(a);
        }else if(!cb.checked&&x.hasAttribute(k)){
          x.setAttribute(a,x.getAttribute(k));
          x.removeAttribute(k);
        }
      });
    });
    cb.addEventListener('change',sync);
    sync();
  }
  function presetsForm(form){
    const G=g.FurnicGeometry;
    if(!G||!G.presets)return;
    let catalog=[],t={};
    try{
      catalog=JSON.parse(form.getAttribute('data-catalog'))||[];
      t=JSON.parse(form.getAttribute('data-i18n'))||{};
    }catch(e){}
    const fill=(el,model,fail)=>{
      el.textContent='';
      el.classList.toggle('is-off',!model);/* 1.11.0-rc2 : non réalisable → zone grise */
      if(model){
        el.insertAdjacentHTML('afterbegin',presetSvg(model,G,90));
        el.append(' '+(t.ok||'%s').replace('%s',model.w+' × '+model.d));
      }else el.textContent=fail;
    };
 /* 1.9.0-rc3 : modèle non proposé → sa vraie raison (G.presetReasons) */
    const auto=G.presets(catalog,{}),why=G.presetReasons?G.presetReasons(catalog,{}):{};
    form.querySelectorAll('[data-preset-kind]').forEach(el=>{
      const k=el.getAttribute('data-preset-kind');
      fill(el,auto.find(m=>m.kind===k&&!m.variant)||auto.find(m=>m.kind===k),(t.reasons&&t.reasons[why[k]])||t.no||'');
    });
    const refresh=box=>{
      const el=box.querySelector('[data-preset-status]');
      if(!el)return;
      const val=n=>{
        const x=box.querySelector('[name$="['+n+']"]');
        return x?x.value:'';
      },items=[];
      box.querySelectorAll('input[data-ref]').forEach(x=>{
        const q=Number(x.value);
        if(Number.isInteger(q)&&q>0)items.push({ref:x.getAttribute('data-ref'),qty:q});
      });/* référence lue telle quelle (le nom du champ l'encode) */
      if(!items.length){
        el.textContent='';
        el.classList.remove('is-off');
        return;
      }
      fill(el,G.customPreset({
        name:val('name')||'-',layout:val('layout'),passage:Number(val('passage')),items
      },catalog),t.bad||'');
    };
    form.querySelectorAll('[data-preset-custom]').forEach(box=>{
      refresh(box);
      box.addEventListener('input',()=>refresh(box));
      box.addEventListener('change',()=>refresh(box));
    });
  }
/* 1.10.1-rc1 : largeur et profondeur obligatoires — envoi bloqué par le navigateur (sans rechargement), les deux mesures encadrées
   et le message affiché sous la ligne ; tout disparaît dès que les valeurs sont correctes. (1.11.0-rc1 : relié par bind) */
  function measures(f){
    if(!f)return;
    const ms=[...f.querySelectorAll('input[data-furnic-measure]')];
    if(!ms.length)return;
    const msg=d.createElement('p');
    msg.className='furnic-field-msg';
    msg.setAttribute('role','alert');
    msg.hidden=true;
    msg.textContent=f.getAttribute('data-measure-msg')||'';
    const line=ms[0].closest('.furnic-pieces-inline')||ms[0].parentNode;
    line.parentNode.insertBefore(msg,line.nextSibling);
    const update=()=>{
      let bad=false;
      ms.forEach(i=>{
        const ko=!i.validity.valid;
        i.classList.toggle('furnic-field-error',ko);
        i.setAttribute('aria-invalid',ko?'true':'false');
        if(ko)bad=true;
      });
      msg.hidden=!bad;
    };
    ms.forEach(i=>{
      i.addEventListener('invalid',update);
      i.addEventListener('input',()=>{
        if(!msg.hidden||i.classList.contains('furnic-field-error'))update();
      });
    });
  }
/* 1.11.0-rc1 (« Réalise les deux » du 2026-11-20) : pièces cochées → Supprimer / Dupliquer sans recharger la page (admin-ajax
   « furnic_pieces_bulk », mêmes contrôles qu'une pièce à la fois) ; ensuite les rubriques sont relues (refresh). */
  function bulk(box){
    const table=box.parentNode.querySelector('.furnic-pieces-table');
    if(!table)return;
    const all=table.querySelector('[data-pieces-all]'),boxes=()=>[...table.querySelectorAll('input[name="pieces[]"]')],
      btns=[...box.querySelectorAll('[data-bulk]')],count=box.querySelector('.furnic-pieces-bulk-count'),out=
      box.querySelector('.furnic-pieces-bulk-result');
    const say=(t,err)=>{
      if(!out)return;
      out.textContent=t||'';
      out.className='furnic-pieces-bulk-result'+(err?' is-error':'');
      out.setAttribute('role',err?'alert':'status');
    };
    let busy=false;/* une seule action à la fois */
    const sync=()=>{
      const list=boxes(),n=list.filter(c=>c.checked).length;
      btns.forEach(b=>{
        b.disabled=n===0||busy;
      });
      if(count)count.textContent=n?'('+n+')':'';
      if(all){
        all.checked=n>0&&n===list.length;
        all.indeterminate=n>0&&n<list.length;
      }
    };
    table.addEventListener('change',e=>{
      if(e.target===all)boxes().forEach(c=>{
        c.checked=all.checked;
      });
      sync();
    });
    btns.forEach(b=>b.addEventListener('click',async()=>{
      if(busy)return;
      const refs=boxes().filter(c=>c.checked).map(c=>c.value);
      if(!refs.length){
        say(box.getAttribute('data-bulk-none'),true);
        return;
      }
      const op=b.getAttribute('data-bulk'),prem=box.getAttribute('data-bulk-premium')||'';
  /* 1.11.1-rc1 : pièces de la fiche produit → avertissement de copie dans le simulateur, aussi pour Dupliquer ; confirmation envoyée */
      if(op==='remove'&&!g.confirm((box.getAttribute('data-bulk-confirm')||'')+(prem?'\n\n'+prem:'')))return;
      if(op!=='remove'&&prem&&!g.confirm(prem))return;
      busy=true;
      btns.forEach(x=>{
        x.disabled=true;
      });
      say(box.getAttribute('data-bulk-wait'),false);
      const body=new URLSearchParams({
        action:'furnic_pieces_bulk',product:box.getAttribute('data-bulk-product')||'',op,_wpnonce:box.getAttribute(
          'data-bulk-nonce')||''
      });
      if(prem)body.append('premium_ok','1');
      refs.forEach(r=>body.append('refs[]',r));
      try{
        const r=await fetch(cfg.ajax,{method:'POST',credentials:'same-origin',body});
        const j=await r.json();
        if(j&&j.success){
          await refresh({
            section:'furnic-sec-pieces',notices:(j.data&&j.data.notices)||[]
          });
          return;
        }
        say(((j&&j.data&&j.data.errors)||[box.getAttribute('data-bulk-failed')]).join(' '),true);
      }
      catch(e){
        say(box.getAttribute('data-bulk-failed')||'',true);
      }
      busy=false;
      sync();
    }));
    sync();
  }
/** 1.11.0-rc1 : relit la fiche du produit et remplace l'en-tête et les rubriques sans recharger la page ; l'éditeur visuel n'est
    remplacé (puis remonté) que s'il n'a pas de dessin non enregistré (FurnicEditorAdmin.dirty()), sinon il est gardé avec un avis.
    Retourne true si l'éditeur a été remplacé. */
  async function refresh(opts){
    opts=opts||{};
    let html='';
    try{
      const r=await fetch(g.location.href.split('#')[0],{credentials:'same-origin',cache:'no-store'});
      if(!r.ok)throw new Error(String(r.status));
      html=await r.text();
    }catch(e){
      g.location.reload();
      return false;
    }
    const doc=new DOMParser().parseFromString(html,'text/html'),E=g.FurnicEditorAdmin,keep=!opts.force&&!!(E&&E.dirty&&
      E.dirty());
    let replaced=false;
    const kept=[];
 /* une rubrique où une saisie est en cours (champ modifié) est gardée, avec un avis ; la carte « Pièces » est toujours relue */
    const edited=sec=>[...sec.querySelectorAll('input,select,textarea')].some(x=>x.type==='checkbox'||x.type==='radio'?
      x.checked!==x.defaultChecked:x.tagName==='SELECT'?[...x.options].some(o=>o.selected!==o.defaultSelected):
      x.type!=='hidden'&&x.value!==x.defaultValue);
    const head=d.querySelector('.furnic-sh-header'),nh=doc.querySelector('.furnic-sh-header');
    if(head&&nh)head.replaceWith(d.importNode(nh,true));
    doc.querySelectorAll('.furnic-pieces-section').forEach(ns=>{
      const old=d.getElementById(ns.id);
      if(!old||(ns.id==='furnic-sec-editor'&&keep))return;
      if(ns.id!=='furnic-sec-pieces'&&ns.id!=='furnic-sec-editor'&&edited(old)){
        kept.push(ns.id);
        return;
      }
      const node=d.importNode(ns,true);
      node.hidden=old.hidden;
      old.replaceWith(node);
      if(ns.id==='furnic-sec-editor')replaced=true;
      else bind(node);
    });
    if(replaced&&E&&E.mount)E.mount((typeof opts.editor==='function'?opts.editor():opts.editor)||
      {});/* état de l'éditeur lu au dernier moment */
    const note=(id,lines,cls)=>{
      const s=d.getElementById(id),c=s&&s.querySelector('.furnic-sh-content');
      if(!c||!lines||!lines.length)return;
      c.querySelectorAll(':scope > [data-furnic-note]').forEach(x=>x.remove(
        ));/* avis non empilés */
      const div=d.createElement('div');
      div.setAttribute('data-furnic-note','');
      div.className='notice inline '+cls;
      div.setAttribute('role','status');
      lines.forEach(t=>{
        const p=d.createElement('p');
        p.textContent=t;
        div.appendChild(p);
      });
      c.prepend(div);
    };
    if(opts.section)note(opts.section,opts.notices,'notice-success');
    if(keep&&!opts.editor)note('furnic-sec-editor',[i18n.editorKept||''],'notice-info');
 /* une rubrique gardée est périmée — ses enregistrements sont bloqués jusqu'au rechargement (un formulaire
    périmé pourrait effacer un modèle tout juste créé) */
    kept.forEach(id=>{
      note(id,[i18n.sectionKept||''],'notice-warning');
      const s=d.getElementById(id);
      if(s)s.querySelectorAll('form').forEach(f=>{
        f.setAttribute('data-furnic-stale','');
        f.querySelectorAll('button,input[type=submit]').forEach(b=>{
          if(b.type!=='button')b.disabled=true;
        });
        f.addEventListener('submit',e=>e.preventDefault());
      });
    });
    return replaced;
  }
  api.refresh=refresh;
  api.bind=bind;
})(typeof window==='object'?window:globalThis);
