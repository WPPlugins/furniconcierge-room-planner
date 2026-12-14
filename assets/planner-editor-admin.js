/* 1.9.0-rc3 : éditeur glisser-déposer de l'écran « Pièces du simulateur » (administration). Dessin de la composition de la fiche ou
   d'un modèle ajouté avec les pièces du produit, les places des produits reliés et les pièces standards (dimensions dans leur plage).
   Calculs de géométrie : FurnicGeometry (même code que le simulateur client : polygones, raccords, aimantation, contrôles).
   Le serveur recontrôle tout dessin avant de l'écrire (FurniC_Planner_Editor). Aucune donnée n'est écrite par ce script.
   1.9.0-rc7 (maquette validée « Réalise » du 2026-11-18) : pièces dessinées comme dans le simulateur (FurnicGeometry.furnitureSymbols),
   vignettes dans la bibliothèque, quadrillage, cotes, points de raccord, panneau de la pièce sélectionnée (mesures modifiables pour les
   pièces standards, dans leur plage, voisines recalées par FurnicGeometry.resize), double-clic = ajout à côté de la pièce sélectionnée. */
(function(g){
  'use strict';
  const ROOM=1160,PAD=100,SNAP=60;
/** Pièce standard → pièce du simulateur (mêmes règles que FurniC_Planner_Standard::row_fields : biseau qui suit la taille de l'angle). */
  function stdPiece(s,w,d){
    const join=s.ports==='none'?0:Math.min(s.join,d);
    let shape=s.shape,cx=s.cut_x,cy=s.cut_y;
    if(shape==='bevel'&&s.type==='corner'&&s.join>0){
      cx=w-s.join;
      cy=d-s.join;
    }
    if(shape==='bevel'&&!(cx>0&&cy>0)){
      shape='rect';
      cx=0;
      cy=0;
    }
    return {
      ref:'std:'+s.id,label:s.label,type:s.type,w,d,ports:s.ports==='none'?'':s.ports,join,shape,cut_x:shape==='bevel'?
        cx:0,cut_y:shape==='bevel'?cy:0,standalone:s.ports==='none',ready:true,available:true,max:s.max,std:s
    };
  }
/** Plan d'un dessin (pièces posées, coordonnées en cm) ramené à l'origine, pour les contrôles. */
  function normalized(G,pieces){
    if(!pieces.length)return {room:{w:0,h:0},pieces:[],zones:[]};
    const bs=pieces.map(G.bounds),l=Math.min(...bs.map(b=>b.left)),t=Math.min(...bs.map(b=>b.top));
    const ps=pieces.map(p=>({...p,x:p.x-l+20,y:p.y-t+20}));
    const w=Math.max(...ps.map(p=>G.bounds(p).right))+20,h=Math.max(...ps.map(p=>G.bounds(p).bottom))+20;
    return {
      room:{w:Math.max(150,Math.ceil(w)),h:Math.max(150,Math.ceil(h))},pieces:ps,zones:[]
    };
  }
/** Erreurs d'un dessin : géométrie, raccords, usage, quantités maximales (comme le serveur). */
  function problems(G,pieces,maxOf){
    const plan=normalized(G,pieces),out=[...G.geometryErrors(plan),...G.assemblyErrors(plan),...G.usageErrors(plan)];
    const n={};
    for(const p of pieces)n[p.ref]=(n[p.ref]||0)+1;
    for(const [ref,k] of Object.entries(n))if(maxOf(ref)!==null&&k>maxOf(ref))out.push('max:'+ref);
    for(const p of pieces)if(String(p.ports||'')!==''&&pieces.length>1&&!G.connections(p,pieces).length)out.push(
      'Module à raccorder : '+p.label);
    return [...new Set(out)];
  }
/** Aimantation : essaie les 4 rotations, garde la position raccordée la plus proche (sinon la pièce telle quelle). distance : rayon
    de recherche (pièce lâchée : 60 cm ; bouton « + Ajouter » : tout le plan, raccord libre le plus proche). */
  function snapAny(G,p,pieces,distance=SNAP){
    if(String(p.ports||'')==='')return p;
    let best=null;
    const room={w:ROOM,h:ROOM};
    for(const rot of [p.rot,...[0,90,180,270].filter(r=>r!==p.rot)]){
      const c={...p,rot},plan={room,pieces:[...pieces.filter(q=>q.id!==p.id),c],zones:[]},s=G.snap(c,plan,distance);
      if(G.connections(s,plan.pieces.map(q=>q.id===s.id?s:q)).length){
        const dist=Math.hypot(s.x-p.x,s.y-p.y)+(rot===p.rot?0:30);
        if(!best||dist<best.dist)best={p:s,dist};
      }
    }
    return best?best.p:p;
  }
/** 1.9.0-rc7 : pièce standard d'une pièce posée (pièce de la bibliothèque, ou copie avec lien du produit), sinon null. */
  function stdOf(p,std){
    if(!p)return null;
    if(p.std)return std.find(s=>s.id===p.std.id)||p.std;
    const id=p.std_id||(String(p.ref||'').startsWith('std:')?String(p.ref).slice(4):'');
    return id?std.find(s=>s.id===id)||null:null;
  }
/**
 * 1.9.0-rc7 : nouvelle mesure d'une pièce standard posée. Hors de la plage de la pièce : {error:'range'}. Sinon FurnicGeometry.resize
 * (même calcul que le simulateur client : voisines raccordées recalées, raccords gardés) puis la pièce est recalculée par stdPiece
 * (biseau de l'angle, raccord). Retourne {pieces} ou {error}. Le serveur revérifie la plage et le plan à l'enregistrement.
 */
  function resizeStd(G,pieces,id,s,key,value){
    const p=pieces.find(q=>q.id===id);
    if(!p||!s||!['w','d'].includes(key))return {error:'range'};
    if(!Number.isFinite(value)||value<s[key+'_min']||value>s[key+'_max'])return {error:'range'};
    if(Math.abs(value-p[key])<.01)return {pieces};
    const W=key==='w'?value:p.w,D=key==='d'?value:p.d,n=stdPiece(s,W,D);
 /* « from » = copie du produit remplacée, retirée par le serveur si plus rien ne l'utilise */
    const from=p.from||(String(p.ref||'').startsWith('std:')?'':String(p.ref||''));
 /* recette site rc7 (angle tourné du modèle d'essai) : raccords lus sur le plan d'origine, puis la pièce est
    remplacée par sa nouvelle forme (biseau recalculé) et chaque voisine raccordée est recalée sur le nouveau raccord, de proche en
    proche à partir de la pièce modifiée (même principe que FurnicGeometry.resize, qui lirait les raccords avec le nouveau biseau sur
    les anciennes mesures). Refus si un raccord ne peut pas être gardé ou si un nouveau chevauchement apparaît. */
    const edges=new Map(pieces.map(q=>[q.id,G.connections(q,pieces)]));
    const ps=pieces.map(q=>q.id===id?{...n,id,x:p.x,y:p.y,rot:p.rot,...(from?{from}:{})}:{...q}),by=new Map(ps.map(q=>[
      q.id,q])),seen=new Set([id]),walk=[id];
    for(let i=0;i<walk.length;i++){
      const a0=by.get(walk[i]);
      for(const e of edges.get(a0.id)){
        if(seen.has(e.id))continue;
        const q=by.get(e.id),a=G.ports(a0).find(k=>k.key===e.port),b=G.ports(q).find(k=>k.key===e.other);
        if(!a||!b||!G.compatible(a,b))return {error:'refused'};
        q.x+=a.mid[0]-b.mid[0];
        q.y+=a.mid[1]-b.mid[1];
        seen.add(q.id);
        walk.push(q.id);
      }
    }
    for(const q of ps)for(const e of edges.get(q.id))if(!G.connections(q,ps).some(c=>c.id===e.id&&c.port===e.port&&
      c.other===e.other))return {error:'refused'};
 /* toute erreur de géométrie absente au départ refuse la mesure (pas seulement un nombre d'erreurs plus grand) */
    const room={w:ROOM*4,h:ROOM*4},geo=list=>G.geometryErrors({
      room,pieces:list.map(q=>({...q,x:q.x+ROOM,y:q.y+ROOM})),zones:[]
    }),before=new Set(geo(pieces));
    if(geo(ps).some(m=>!before.has(m)))return {error:'refused'};
    return {pieces:ps};
  }
  const api={stdPiece,normalized,problems,snapAny,stdOf,resizeStd};
  if(typeof module==='object'){
    module.exports=api;
    return;
  }
  g.FurnicEditorAdmin=api;
/* 1.11.0-rc1 (« Réalise les deux » du 2026-11-20) : éditeur monté par mount() — au chargement, puis après une actualisation des
   rubriques sans rechargement (planner-pieces-admin.js) ; brouillon gardé par cible pendant la visite, « Modifications non
   enregistrées », avertissement avant de quitter la page, enregistrement sans rechargement (résultat dans la carte), produit en mode
   classique : passage en mode modulaire proposé (jamais automatique, décision du propriétaire du 2026-11-20). */
  let current=null,leaving=false;
  api.mount=mount;
  api.dirty=()=>!!(current&&current.dirty());
  g.addEventListener('beforeunload',e=>{
    if(leaving||!current||!current.dirty())return;
    e.preventDefault();
    e.returnValue='';
  });
  mount({});
  /* Monte l'éditeur admin de l'ensemble modulaire dans .furnic-editor[data-editor] (configuration JSON) ; sans boîte,
     formulaire ou FurnicGeometry, rien n'est monté. opts : cible, brouillons et messages repris après un enregistrement.
     Construit palette, dessin SVG, undo/redo, brouillons par cible et envoi sans rechargement ; « current » suit l'état. */
  function mount(opts){
    opts=opts||{};
    current=null;
    const d=g.document,G=g.FurnicGeometry,box=d.querySelector('.furnic-editor[data-editor]'),form=d.querySelector(
      'form.furnic-editor-form');
    if(!box||!form||!G)return;
    let cfg={};
    try{
      cfg=JSON.parse(box.getAttribute('data-editor'))||{};
    }catch(e){
      return;
    }
    const t=cfg.i18n||{};
    const own=(cfg.own||[]).map(m=>({...m})),linked=(cfg.linked||[]).map(m=>({...m})),std=cfg.std||[],models=
      cfg.models||[];
    const byRef=new Map([...own,...linked].map(m=>[m.ref,m]));
    const maxOf=ref=>{
      if(ref.startsWith('std:')){
        const s=std.find(x=>'std:'+x.id===ref);
        return s?s.max:null;
      }
      const m=byRef.get(ref);
      return m?Number(m.max):null;
    };
    let target='sheet',pieces=[],sel=null,undo=[],redo=[],nextId=1,panelErr='';
    const drafts=new Map();
    let base='',busy=false;/* 1.11.0-rc1 : brouillons par cible ; busy = enregistrement en cours */
    if(opts.drafts)for(const [k,v] of opts.drafts)drafts.set(k,
      v);/* brouillons repris après un enregistrement */
    const SVG_TAGS=['svg','polygon','g','text','rect','line','circle','path','defs','clipPath','pattern','title',
      'ellipse'];
    const el=(tag,attrs={},txt)=>{
      const e=SVG_TAGS.includes(tag)?d.createElementNS('http://www.w3.org/2000/svg',tag):d.createElement(tag);
      for(const [k,v] of Object.entries(attrs))e.setAttribute(k,v);
      if(txt!==undefined)e.textContent=txt;
      return e;
    };
    const fmt=(s,...a)=>a.reduce((r,v,i)=>r.replace('%'+(i+1)+'$s',String(v)),String(s||''));
    const place=(list,ox=PAD,oy=PAD)=>{
      if(!list||!list.length)return [];
      const bs=list.map(G.bounds),l=Math.min(...bs.map(b=>b.left)),tp=Math.min(...bs.map(b=>b.top));
      return list.map(p=>({...p,id:nextId++,x:p.x-l+ox,y:p.y-tp+oy}));
    };
    function initial(){
      nextId=1;
      if(target==='sheet'){
        const entries=[];
        for(const m of own)for(let i=0;i<Number(m.qty||0);i++)entries.push({...m});
        if(Array.isArray(cfg.start)&&cfg.start.length===entries.length){
          const pool=[...entries],ps=[];
          let ok=true;
          for(const q of cfg.start){
            const k=pool.findIndex(e=>e.ref===q.ref);
            if(k<0){
              ok=false;
              break;
            }
            ps.push({...pool.splice(k,1)[0],x:q.x,y:q.y,rot:q.rot});
          }
          if(ok)return place(ps);
        }
        if(Array.isArray(cfg.start)&&cfg.start.length)note(t.stale||'');
        if(!entries.length)return [];
        const indep=entries.every(p=>String(p.ports||'')==='');
        return place(indep?(G.independent(entries,{w:ROOM,h:ROOM})||G.assemble(entries)):G.assemble(entries));
      }
      const m=models.find(x=>x.id===target);
      if(!m)return [];
      const r=G.customPreset(m,[...own,...linked]);
      return r?place(r.pieces):[];
    }
/* ---------- dessin d'une pièce (même rendu que le simulateur) ---------- */
    let clipN=0;
    function symbols(p,clip,clipId){
      const o=G.point(p,0,0),gd=el('g',{
        transform:`translate(${o[0]} ${o[1]}) rotate(${p.rot||0})`,'pointer-events':'none'
      });
      if(clip){
        const id=clipId||'furnic-ed-clip-'+(++clipN),c=el('clipPath',{id});
        c.append(el('polygon',{
          points:G.polygon({...p,x:0,y:0,rot:0}).map(v=>v.join(',')).join(' ')
        }));
        clip.append(c);
        gd.setAttribute('clip-path',`url(#${id})`);
      }
      for(const s of G.furnitureSymbols(p))gd.append(el(s.tag,s.attrs));
      return gd;
    }
    let thumbN=
      0;/* identifiants des vignettes distincts de ceux du plan (jamais remis à zéro) */
    function thumb(p){
      const q={...p,x:0,y:0,rot:0},k=56/Math.max(q.w,q.d,1),s=el('svg',{
        class:'furnic-editor-thumb',viewBox:`-2 -2 ${q.w+4} ${q.d+4}`,width:Math.round(q.w*k+4),height:Math.round(q.d*k+
          4),'aria-hidden':'true',focusable:'false'
      }),defs=el('defs');
      s.append(defs,el('polygon',{
        points:G.polygon(q).map(v=>v.join(',')).join(' '),fill:'url(#furnic-upholstery)',stroke:'#887767',
          'stroke-width':1.5
      }),symbols(q,defs,'furnic-ed-thumb-'+(++thumbN)));
      return s;
    }
/* ---------- interface ---------- */
    const bar=el('div',{class:'furnic-editor-bar'}),pick=el('select',{'aria-label':t.sheet||''}),name=el('input',{
      type:'text',maxlength:'60',class:'furnic-editor-name','aria-label':t.name||'Nom'
    }),status=el('p',{class:'furnic-editor-status',role:'status'}),msg=el('p',{class:'furnic-editor-note'});
    pick.append(el('option',{value:'sheet'},t.sheet||'sheet'));
    for(const m of models)pick.append(el('option',{value:m.id},m.name));
    pick.append(el('option',{value:'new'},t.new||'new'));
    const btn=(label,fn)=>{
      const b=el('button',{type:'button',class:'button'},label);
      b.addEventListener('click',fn);
      return b;
    };
    const bUndo=btn(t.undo||'↶',()=>{
      if(undo.length){
        redo.push(JSON.stringify(pieces));
        pieces=JSON.parse(undo.pop());
        sel=null;
        draw();
      }
    }),bRedo=btn(t.redo||'↷',()=>{
      if(redo.length){
        undo.push(JSON.stringify(pieces));
        pieces=JSON.parse(redo.pop());
        sel=null;
        draw();
      }
    });
    const bRot=btn(t.rotate||'⟲',()=>{
      const p=pieces.find(q=>q.id===sel);
      if(!p)return;
      change(()=>{
        const b=G.bounds(p);
        const c=G.rotateCentered?G.rotateCentered(p,90):{...p,rot:(p.rot+90)%360};
        Object.assign(p,{x:c.x,y:c.y,rot:c.rot});
        if(!G.rotateCentered){
          const nb=G.bounds(p);
          p.x+=b.left-nb.left;
          p.y+=b.top-nb.top;
        }
        Object.assign(p,snapAny(G,p,pieces));
      });
    });
    const bDel=btn(t.remove||'🗑',()=>{
      if(sel===null)return;
      change(()=>{
        pieces=pieces.filter(q=>q.id!==sel);
        sel=null;
      });
    });
    bDel.classList.add('furnic-editor-remove');
    const dimsBox=el('input',{type:'checkbox',checked:''}),dimsLabel=el('label',{class:'furnic-editor-dims-toggle'});
    dimsLabel.append(dimsBox,' '+(t.dims||''));
    dimsBox.addEventListener('change',()=>draw());
    const spacer=el('span',{class:'furnic-editor-spacer'});
    const unsavedEl=el('span',{class:'furnic-editor-unsaved',hidden:''},t.unsaved||'');/* 1.11.0-rc1 */
    const classicBox=el('div',{class:'furnic-editor-classic',hidden:''}),classicBtn=el('button',{type:'button',class:
      'button'},t.switch||'');
    classicBox.append(el('p',{},t.classic||''),classicBtn);
    const res=el('div',{
      class:'furnic-editor-result',role:'status','aria-live':'polite'
    });
    form.before(classicBox,res);
    bar.append(pick,name,unsavedEl,bUndo,bRedo,spacer,dimsLabel);
    const pal=el('div',{class:'furnic-editor-palette'}),stage=el('div',{class:'furnic-editor-stage'}),svg=el('svg',{
      class:'furnic-editor-svg',role:'img','aria-label':t.sheet||''
    }),panel=el('div',{class:'furnic-editor-panel'});
    stage.append(svg,panel);
    const wrap=el('div',{class:'furnic-editor-wrap'});
    wrap.append(pal,stage);
    box.append(bar,msg,wrap,status);
    function note(s){
      msg.textContent=s||'';
    }
    function change(fn){
      undo.push(JSON.stringify(pieces));
      if(undo.length>60)undo.shift();
      redo=[];
      fn();
      draw();
    }
/** Ajout : pièce lâchée (at) → raccord le plus proche du point ; double-clic / « + Ajouter » → raccord libre le plus proche de la pièce
    sélectionnée (sinon à droite du dessin). */
    function add(proto,at){
      change(()=>{
        const p={...proto,id:nextId++,rot:0,x:0,y:0};
        let x,y;
        const near=pieces.find(q=>q.id===sel);
        if(at){
          x=at.x-p.w/2;
          y=at.y-p.d/2;
        }else if(near){
          const b=G.bounds(near);
          x=b.right+10;
          y=b.top;
        }else{
          const bs=pieces.map(G.bounds);
          x=pieces.length?Math.max(...bs.map(b=>b.right))+10:PAD;
          y=pieces.length?Math.min(...bs.map(b=>b.top)):PAD;
        }
        p.x=Math.max(0,Math.min(ROOM-p.w,x));
        p.y=Math.max(0,Math.min(ROOM-p.d,y));
        /* 2.3.0 : sans pièce sélectionnée, la pièce ajoutée reste au bout de la composition (raccord proche seulement) au
           lieu d'aller au raccord libre le plus proche de tout le dessin */
        const s=snapAny(G,p,pieces,at||!near?SNAP:5000);
        pieces.push(s);
        sel=s.id;
        panelErr='';
      });
    }
    function paletteItem(proto,group,extra){
      const li=el('li',{
        class:'furnic-editor-item',draggable:'true',title:t.dblclick||''
      }),b=el('button',{type:'button',class:'button-link'},'+ '+(t.add||'Add'));
      const art=el('span',{class:'furnic-editor-art'});
      art.append(thumb(proto()));
      const txt=el('span',{class:'furnic-editor-text'});
      txt.append(el('span',{class:'furnic-editor-label'},proto().label),el('small',{},extra||''));
      li.append(art,txt,b);
      const go=()=>{
        if(group==='linked'&&target==='sheet'){
          note(t.linkedSheet||'');
          return;
        }
        add(proto());
      };
      b.addEventListener('click',go);
      li.addEventListener('dblclick',e=>{
        if(e.target.closest('input,button'))return;
        go();
      });
      li.addEventListener('dragstart',e=>{
        if(group==='linked'&&target==='sheet'){
          e.preventDefault();
          note(t.linkedSheet||'');
          return;
        }
        dragProto=proto;
        try{
          e.dataTransfer.setData('text/plain','furnic-piece');
          e.dataTransfer.effectAllowed='copy';
        }catch(x){}
      });
      return li;
    }
    let dragProto=null;
    function palette(){
      pal.replaceChildren();
      pal.append(el('p',{class:'furnic-editor-hint'},t.dblclick||''));
      const section=(title,items)=>{
        if(!items.length)return;
        pal.append(el('h4',{},title));
        const ul=el('ul');
        items.forEach(i=>ul.append(i));
        pal.append(ul);
      };
      /* 2.3.0 : pièces dans l'ordre du plan (comme le simulateur), pas dans l'ordre d'enregistrement */
      const byOrder=list=>list.slice().sort((a,b)=>(a.plan_order||99)-(b.plan_order||99));
      section(t.own||'',byOrder(own).map(m=>paletteItem(()=>({...m}),'own',m.w+' × '+m.d+' cm')));
      section(t.linked||'',byOrder(linked).map(m=>paletteItem(()=>({...m}),'linked',m.w+' × '+m.d+' cm')));
      section(t.std||'',std.map(s=>{
        const w=el('input',{
          type:'number',min:s.w_min,max:s.w_max,step:'1',value:s.w,'aria-label':(t.size||'')+' '+s.label
        }),dd=el('input',{
          type:'number',min:s.d_min,max:s.d_max,step:'1',value:s.d,'aria-label':(t.size||'')+' '+s.label
        });
        const ok=()=>{
          const W=Number(w.value),D=Number(dd.value);
          return W>=s.w_min&&W<=s.w_max&&D>=s.d_min&&D<=s.d_max;
        };
        const proto=()=>stdPiece(s,ok()?Number(w.value):s.w,ok()?Number(dd.value):s.d);
        const li=paletteItem(proto,'std','');
        const sz=el('span',{class:'furnic-editor-size'});
        sz.append(w,' × ',dd,' cm');
        li.querySelector('.furnic-editor-text').append(sz);
        const art=li.querySelector('.furnic-editor-art');
        for(const i of [w,dd])i.addEventListener('change',()=>art.replaceChildren(thumb(proto())));
        return li;
      }));
    }
/* ---------- panneau de la pièce sélectionnée ---------- */
    function resizeSel(key,value){
      const p=pieces.find(q=>q.id===sel),s=stdOf(p,std);
      if(!s)return;
      const r=resizeStd(G,pieces,sel,s,key,value);
      if(r.error){
        panelErr=r.error==='range'?fmt(t.range,s[key+'_min'],s[key+'_max']):(t.refused||r.detail||'');
        draw();
        return;
      }/* texte traduit */
      panelErr='';
      change(()=>{
        pieces=r.pieces;
      });
    }
    function renderPanel(){
      const p=pieces.find(q=>q.id===sel);
      panel.replaceChildren();
      panel.hidden=!p;
      if(!p)return;
      const s=stdOf(p,std);
      panel.append(el('strong',{class:'furnic-editor-panel-title'},p.label));
      for(const [key,lab] of [['w',t.width],['d',t.depth]]){
        const row=el('div',{class:'furnic-editor-dim'}),lb=el('label',{});
        lb.append((lab||key)+' ');
        if(s){
          const i=el('input',{
            type:'number',min:s[key+'_min'],max:s[key+'_max'],step:'1',value:Math.round(p[key]*100)/100
          });
          i.addEventListener('change',()=>resizeSel(key,Number(i.value)));
          lb.append(i,' cm');
          row.append(lb,el('small',{},fmt(t.between,s[key+'_min'],s[key+'_max'])));
        }
        else{
          lb.append(el('b',{},Math.round(p[key]*100)/100+' cm'));
          row.append(lb);
        }
        panel.append(row);
      }
      if(!s)panel.append(el('p',{class:'furnic-editor-hint'},t.fixed||''));
      panel.append(el('p',{class:'furnic-editor-panel-error',role:'alert'},panelErr));
      const acts=el('div',{class:'furnic-editor-panel-actions'});
      acts.append(bRot,bDel);
      panel.append(acts);
    }
/* ---------- dessin ---------- */
    function coords(e){
      const pt=svg.createSVGPoint();
      pt.x=e.clientX;
      pt.y=e.clientY;
      const m=svg.getScreenCTM();
      if(!m)return {x:0,y:0};
      const r=pt.matrixTransform(m.inverse());
      return {x:r.x,y:r.y};
    }
    /* Redessine tout l'éditeur à partir de « pieces » : grille, pièces déplaçables (glisser, clavier), points de raccord, cotes
       si cochées. Met aussi à jour boutons, statut (erreurs ou emprise), panneau et champ caché « drawing » envoyé au serveur ;
       la vue s'agrandit avec l'ensemble (600 × 400 au minimum). */
    /* 2.3.2 : focus rendu à la pièce après redessin (le SVG est reconstruit) */
    function focusPiece(id){
      const g=svg.querySelector('[data-id="'+id+'"]');
      if(g&&typeof g.focus==='function')g.focus();
    }
    function draw(){
      svg.replaceChildren();
      clipN=0;
      const bs=pieces.map(G.bounds),l=bs.length?Math.min(...bs.map(b=>b.left))-60:0,tp=bs.length?Math.min(...bs.map(b=>
        b.top))-60:0,r=bs.length?Math.max(...bs.map(b=>b.right))+60:600,bt=bs.length?Math.max(...bs.map(b=>b.bottom))+
        60:400;
      const vx=Math.min(l,0),vy=Math.min(tp,0),vw=Math.max(600,r-vx),vh=Math.max(400,bt-vy);
      svg.setAttribute('viewBox',`${vx} ${vy} ${vw} ${vh}`);
      const defs=el('defs');
      defs.innerHTML=String(cfg.defs||'');
      const grid=el('pattern',{
        id:'furnic-ed-grid',width:50,height:50,patternUnits:'userSpaceOnUse'
      });
      grid.append(el('path',{
        d:'M50 0 L0 0 0 50',fill:'none',stroke:'#e6dfd0','stroke-width':1
      }));
      defs.append(grid);
      svg.append(defs);
      svg.append(el('rect',{
        x:vx,y:vy,width:vw,height:vh,fill:'url(#furnic-ed-grid)','pointer-events':'none'
      }));
      for(const p of pieces){
        const gp=el('g',{
          class:'furnic-editor-piece'+(p.id===sel?' is-selected':''),tabindex:'0','data-id':p.id,role:'button',
            'aria-label':p.label+' '+Math.round(p.w)+' × '+Math.round(p.d)+' cm'
        });
        gp.append(el('title',{},p.label+' — '+Math.round(p.w*100)/100+' × '+Math.round(p.d*100)/100+' cm'),el('polygon',
          {points:G.polygon(p).map(v=>v.join(',')).join(' ')}),symbols(p,defs));
        gp.addEventListener('pointerdown',e=>{
          e.preventDefault();
          if(sel!==p.id)panelErr='';
          sel=p.id;
          const s=coords(e),ox=p.x,oy=p.y;
          let moved=false;
          undo.push(JSON.stringify(pieces));
          redo=[];
          const mv=ev=>{
            const c=coords(ev);
            p.x=Math.max(0,Math.min(ROOM-G.bounds({...p,x:0,y:0}).right,ox+c.x-s.x));
            p.y=Math.max(0,Math.min(ROOM-G.bounds({...p,x:0,y:0}).bottom,oy+c.y-s.y));
            moved=true;
            draw();
          };
          const up=()=>{
            g.removeEventListener('pointermove',mv);
            g.removeEventListener('pointerup',up);
            if(moved)Object.assign(p,snapAny(G,p,pieces));
            else undo.pop();
            draw();
          };
          g.addEventListener('pointermove',mv);
          g.addEventListener('pointerup',up);
          draw();
        });
  /* pièce atteinte au clavier sans clic → boutons réactivés avant l'action */
        gp.addEventListener('keydown',e=>{
          /* 2.3.2 : Entrée / Espace sélectionnent ; flèches = 1 cm (Maj : 10 cm), annulable ; focus gardé */
          const arrows={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};
          if(e.key==='Enter'||e.key===' '){
            e.preventDefault();
            if(sel!==p.id)panelErr='';
            sel=p.id;
            bRot.disabled=bDel.disabled=false;
            draw();
            focusPiece(p.id);
            return;
          }
          if(arrows[e.key]){
            e.preventDefault();
            if(sel!==p.id)panelErr='';
            sel=p.id;
            const step=e.shiftKey?10:1,[dx,dy]=arrows[e.key];
            undo.push(JSON.stringify(pieces));
            redo=[];
            p.x=Math.max(0,Math.min(ROOM-G.bounds({...p,x:0,y:0}).right,p.x+dx*step));
            p.y=Math.max(0,Math.min(ROOM-G.bounds({...p,x:0,y:0}).bottom,p.y+dy*step));
            draw();
            focusPiece(p.id);
            return;
          }
          if(!['Delete','Backspace','r','R'].includes(e.key))return;
          e.preventDefault();
          sel=p.id;
          bRot.disabled=bDel.disabled=false;
          (e.key==='r'||e.key==='R'?bRot:bDel).click();
        });
        svg.append(gp);
      }
 /* points de raccord : milieu de chaque côté raccordé (un seul point par raccord) */
      const dots=new Set();
      for(const p of pieces)for(const c of G.connections(p,pieces)){
        const port=G.ports(p).find(k=>k.key===c.port);
        if(!port)continue;
        const k=Math.round(port.mid[0])+','+Math.round(port.mid[1]);
        if(dots.has(k))continue;
        dots.add(k);
        svg.append(el('circle',{
          class:'furnic-editor-joint',cx:port.mid[0],cy:port.mid[1],r:4,'pointer-events':'none'
        }));
      }
 /* cotes de l'ensemble */
      if(dimsBox.checked&&bs.length){
        const L=l+60,T=tp+60,R=r-60,B=bt-60,cg=el('g',{class:'furnic-editor-cotes','pointer-events':'none'}),ln=(x1,y1,
          x2,y2)=>cg.append(el('line',{x1,y1,x2,y2}));
        ln(L,T-26,R,T-26);
        ln(L,T-33,L,T-19);
        ln(R,T-33,R,T-19);
        ln(L-28,T,L-28,B);
        ln(L-35,T,L-21,T);
        ln(L-35,B,L-21,B);
        cg.append(el('text',{x:(L+R)/2,y:T-33,'text-anchor':'middle'},Math.round(R-L)+' cm'),el('text',{
          x:L-36,y:(T+B)/2,'text-anchor':'middle',transform:`rotate(-90 ${L-36} ${(T+B)/2})`
        },Math.round(B-T)+' cm'));
        svg.append(cg);
      }
      const errs=problems(G,pieces,maxOf),plan=normalized(G,pieces);
      bUndo.disabled=!undo.length;
      bRedo.disabled=!redo.length;
      bRot.disabled=bDel.disabled=sel===null;
      status.className='furnic-editor-status '+(pieces.length&&!errs.length?'is-ok':'is-error');
      status.textContent=!pieces.length?(t.empty||''):errs.length?errs.map(x=>x.startsWith('max:')?(t.max||'')+' ('+
        x.slice(4)+')':x).join(' · '):(t.ok||'%1$d %2$s').replace('%1$d',pieces.length).replace('%2$s',Math.round(
        r-l-120)+' × '+Math.round(
        bt-tp-120));/* 1.9.0-rc7 : emprise réelle (comme les cotes), plus le minimum de 150 cm de la pièce de contrôle */
      renderPanel();
      const save=form.querySelector('button');
      save.disabled=!!errs.length||!pieces.length||(target!=='sheet'&&!name.value.trim());
      form.querySelector('[name="drawing"]').value=JSON.stringify({
        target,name:name.value.trim(),pieces:plan.pieces.map(p=>({
          ref:p.ref,w:p.w,d:p.d,x:Math.round((p.x-20)*100)/100,y:Math.round((p.y-20)*100)/100,rot:p.rot,...(p.from?
            {from:p.from}:{})
        }))
      });
      syncState();
    }
    svg.addEventListener('dragover',e=>{
      if(!dragProto)return;
      e.preventDefault();
    });
    svg.addEventListener('drop',e=>{
      if(!dragProto)return;
      e.preventDefault();
      const proto=dragProto;
      dragProto=null;
      add(proto(),coords(e));
    });
    svg.addEventListener('pointerdown',e=>{
      if(!e.target.closest||!e.target.closest('.furnic-editor-piece')){
        sel=null;
        panelErr='';
        draw();
      }
    });
/* 1.11.0-rc1 : brouillon par cible — changer de cible garde le dessin non enregistré et le rend au retour (plus de perte silencieuse) */
    const snap=(ps=pieces,nm=name.value)=>JSON.stringify({
      n:String(nm).trim(),p:ps.map(p=>[p.ref,p.w,p.d,Math.round(p.x*100)/100,Math.round(p.y*100)/100,p.rot]).sort()
    });
    const isDirty=()=>snap()!==base;
    function load(){
      note('');
      undo=[];
      redo=[];
      sel=null;
      panelErr='';
      const m=models.find(x=>x.id===target);
      name.hidden=target==='sheet';
      name.value=m?m.name:'';
      const dr=drafts.get(target);
      if(dr){
        drafts.delete(target);
        pieces=dr.pieces.map(p=>({...p}));
        nextId=pieces.reduce((n,p)=>Math.max(n,p.id+1),1);
        name.value=dr.name;
        base=dr.base;
      }else{
        pieces=initial();
        base=snap();
      }
      palette();
      draw();
    }
    pick.addEventListener('change',()=>{
      if(isDirty())drafts.set(target,{pieces:pieces.map(p=>({...p})),name:name.value,base});
      target=pick.value;
      load();
    });
    name.addEventListener('input',()=>draw());
/* reprise après un refus du serveur : le dessin envoyé est remontré */
/* cible de remontage choisie avant le premier chargement (le brouillon de la fiche n'est plus consommé) */
    if(opts.target&&[...pick.options].some(o=>o.value===opts.target)){
      pick.value=opts.target;
      target=opts.target;
    }
    if(cfg.retry&&cfg.retry.drawing){
      try{
        const r=JSON.parse(cfg.retry.drawing);
        if(r&&Array.isArray(r.pieces)){
          target=[...pick.options].some(o=>o.value===r.target)?r.target:'sheet';
          pick.value=target;
          load();
          name.value=r.name||name.value;
          const proto=ref=>ref.startsWith('std:')?(()=>{
            const s=std.find(x=>'std:'+x.id===ref);
            return s?stdPiece(s,0,0):null;
          })():byRef.get(ref);
          const back=r.pieces.map(q=>{
            const b=proto(q.ref);
            return b?{
              ...b,...(q.ref.startsWith('std:')?stdPiece(b.std,q.w,q.d):{}),ref:q.ref,w:q.w,d:q.d,x:q.x+PAD,y:q.y+PAD,
                rot:q.rot,id:nextId++
            }:null;
          }).filter(Boolean);
          if(back.length===r.pieces.length){
            pieces=back;
            draw();
          }
        }
      }catch(e){
        load();
      }
    }
    else load();
/* 1.11.0-rc1 : résultat de l'enregistrement dans la carte, mode classique, brouillons */
    function result(text,kind){
      res.textContent=text||'';
      res.className='furnic-editor-result'+(kind?' is-'+kind:'');
      res.setAttribute('role',kind==='error'?'alert':'status');
      if(text&&res.scrollIntoView)res.scrollIntoView({block:'nearest'});
    }
    function syncState(){
      const dirty=isDirty();
      unsavedEl.hidden=!dirty&&!drafts.size;
      const need=cfg.mode==='classic'&&pieces.some(p=>p.type&&p.type!=='seat');
      classicBox.hidden=!need;
      if(need||busy)form.querySelector('button').disabled=true;
      classicBtn.disabled=busy;
    }
    /* Enregistre le dessin sans recharger : POST du formulaire (ajax=1) plus les champs de « extra » ; ignoré si un envoi est en
       cours. Succès : éditeur remonté sur la cible enregistrée, brouillons repris ; échec : message d'erreur dans la carte.
       Si le serveur demande la confirmation de copie des pièces (premium), nouvel envoi après accord avec premium_ok. */
    async function send(extra){
      if(busy)return;
      busy=true;
      let again=false;
      const save=form.querySelector('button');
      save.disabled=true;
      classicBtn.disabled=true;
      result(t.saving||'…','');
 /* le dessin envoyé (pas celui du moment de la réponse) devient la référence « enregistré » */
      const sent=snap(),sentPieces=pieces.map(p=>({...p})),sentTarget=target;
      const body=new FormData(form);
      body.append('ajax','1');
      Object.keys(extra||{}).forEach(k=>body.append(k,extra[k]));
      try{
        const r=await fetch(form.getAttribute('action'),{method:'POST',credentials:'same-origin',body});
        const j=await r.json();
        if(j&&j.success){
          const tgt=sentTarget==='new'&&j.data&&j.data.model?j.data.model:sentTarget,notes=(j.data&&j.data.notices)||[];
   /* l'éditeur est toujours remonté sur la cible enregistrée (le nouveau modèle a son id) ; les autres
      brouillons et une modification faite pendant l'envoi sont repris comme brouillons (rien n'est perdu ni marqué enregistré à tort) */
   /* « busy » reste vrai jusqu'au remontage ; les brouillons sont calculés juste avant de remplacer
      l'éditeur (une modification faite pendant la relecture de la page est reprise) ; le dessin de la cible enregistrée, modifié
      après l'envoi (ici ou en brouillon), devient le brouillon de la cible enregistrée, comparé au dessin envoyé */
          const state=()=>{
            const carry=new Map();
            for(const [k,v] of drafts){
              if(k===sentTarget){
                if(snap(v.pieces,v.name)!==sent)carry.set(tgt,{...v,base:sent});
              }else carry.set(k,v);
            }
            if(target===sentTarget){
              if(snap()!==sent)carry.set(tgt,{pieces:pieces.map(p=>({...p})),name:name.value,base:sent});
            }else if(isDirty())carry.set(target,{pieces:pieces.map(p=>({...p})),name:name.value,base});
            return {
              target:target===sentTarget?tgt:target,notices:notes,drafts:carry
            };
          };
          const P=g.FurnicPiecesAdmin;
          if(P&&P.refresh&&await P.refresh({force:true,editor:state}))return;
          const st=state();
          base=sent;
          drafts.clear();
          for(const [k,v] of st.drafts)if(k!==target)drafts.set(k,v);
          result(notes.join(' '),'ok');
        }
        else{
          result(((t.notsaved||'')+' '+(((j&&j.data&&j.data.errors)||[t.failed||'']).join(' '))).trim(),'error');
          again=!!(j&&j.data&&j.data.premium)&&!(extra&&extra.premium_ok);
        }
      }
      catch(err){
        result(t.failed||'','error');
      }
      busy=false;
      classicBtn.disabled=false;
      draw();
 /* 1.11.1-rc1 : le serveur demande la confirmation de copie des pièces de la fiche produit → avertissement, puis
    nouvel envoi confirmé ; annulé : rien n'est enregistré (le message du serveur reste affiché) */
      if(again&&cfg.premium&&g.confirm(cfg.premium))send(Object.assign({},extra||{},{premium_ok:'1'}));
    }
    classicBtn.addEventListener('click',()=>{
      draw();
      const p=pieces.length&&!problems(G,pieces,maxOf).length;
      if(p)send({switch_mode:'1'});
    });
    form.addEventListener('submit',e=>{
      draw();
      if(form.querySelector('button').disabled){
        e.preventDefault();
        return;
      }
      if(typeof g.fetch!=='function'||typeof g.FormData!=='function'){
        leaving=true;
        return;
      }
      e.preventDefault();
      send({});
    });
    if(opts.notices&&opts.notices.length)result(opts.notices.join(' '),'ok');
    current={dirty:()=>isDirty()||drafts.size>0};
    draw();
  }
})(typeof window==='object'?window:globalThis);
