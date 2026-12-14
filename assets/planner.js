/* FurniConcierge 2D controller. Product rules come exclusively from the product data endpoint. */
(()=>{
  'use strict';
  const S=String((window.furnicPlanner&&window.furnicPlanner.plannerLanguage&&
    window.furnicPlanner.plannerLanguage.brand&&window.furnicPlanner.plannerLanguage.brand.names&&
    window.furnicPlanner.plannerLanguage.brand.names.fr)||
    '');/* rc58 : nom de la boutique ; 2.0.0-rc2 (A3) : boutique réglée dans la 2D */
  const SH=S.replace(/[&<>"']/g,c=>({
    '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
  })[c]);/* 2.0.0-rc2 : nom échappé dans le HTML */
/* 2.0.0-rc3 (séparation, lot 3, décision A2) : actions fournies par les réglages de la 2D. Mode « premium » (extension de vente) : parcours
   devis / visualisation inchangé. Mode « free » (2D seule) : « Vérifier mon plan », puis téléchargement PNG / SVG et « Demander un prix »
   vers l'adresse réglée, avec un résumé du plan ; rien n'est envoyé par l'extension en dehors de la vérification du plan. */
  const ACT=(window.furnicPlanner&&window.furnicPlanner.plannerLanguage&&window.furnicPlanner.plannerLanguage.actions)||
    {},FREE=ACT.mode==='free',PRICE=FREE&&ACT.price&&typeof ACT.price.url==='string'&&/^(mailto:|https?:\/\/)/i.test(
    ACT.price.url)&&['mailto','message','page'].includes(ACT.price.kind)?ACT.price:null;
  let freeCheck=null;
  const root=document.getElementById('furnic-planner'),toggle=document.getElementById('furnic-planner-toggle'),G=
    window.FurnicGeometry;
  if(!root||!toggle||!G||root.dataset.furnicPlannerReady==='1')return;
  const I=window.FurnicPlannerLanguage||{
    text:s=>s,apply:()=>{},language:'fr',enabled:['fr'],catalogs:{}
  },$=s=>root.querySelector(s),clone=v=>JSON.parse(JSON.stringify(v));
  const backdrop=document.createElement('div');
  backdrop.id='furnic-plan-backdrop';
  backdrop.hidden=true;
  const dialog=document.createElement('section');
  dialog.id='furnic-plan-dialog';
  dialog.setAttribute('role','dialog');
  dialog.setAttribute('aria-modal','true');
  dialog.setAttribute('aria-label',''+S+' Smart Aménagement 2D');
  const header=document.createElement('header');
  header.className='furnic-plan-header';
  header.innerHTML='<strong>'+SH+' · Smart Aménagement 2D</strong><button type="button">✕ Fermer</button>';
  const workspace=document.createElement('div');
  workspace.className='furnic-plan-workspace';
  workspace.append(root);
  dialog.append(header,workspace);
  backdrop.append(dialog);
  document.body.append(backdrop);
  let selected=Number(furnicPlanner.product)>0?{
    id:Number(furnicPlanner.product),name:String(furnicPlanner.productName||'Modèle '+S+'')
  }:null;
  let chatColor='',activeZone=null,showFloating=false,floatingDimensions=true,standardPlan=null,plan=null,catalog=[],
    fingerprint='',focus=null,drag=null,activeId=null,loading=false,sequence=0,notice='',zoneNotice=null,guides=[],
    activeGuide=null,guideDrag=null,validationBusy=false,pendingZone=null,editingZone=null,undoStack=[],redoStack=[];
  const historyByProduct=new Map();
  const productCache=new Map();
  let pendingImport=null,importSequence=0;
/* 2.0.0-rc8 (D13) : texte source français d'une clé (base du catalogue, complétée par les extensions), traduit ensuite comme les autres textes */
  const SRC=(key,html=false)=>{
    const s=String(window.furnicPlanner?.plannerLanguage?.base?.[key]||key);
    return html?s.replace(/[&<>"']/g,c=>({
      '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[c])):s;
  };
  const key=id=>'furnic-plan-v2-'+id,now=()=>Date.now(),ttl=30*24*60*60*1000;
  root.innerHTML=`<div id="mp-language-bar"><label>${SRC('language',true)}<select id="mp-language"></select></label></div><div id="mp-import-choice" hidden role="group"><p>${SRC('import_existing',true)}</p><button type="button" id="mp-import-keep">${SRC('import_keep',true)}</button><button type="button" id="mp-import-load">${SRC('import_load',true)}</button></div><p id="mp-proposal-summary" role="status" hidden></p><p id="mp-example" role="status" hidden></p><p id="mp-too-many" role="status" hidden></p><p class="furnic-plan-selected"><strong id="mp-product-name">Modèle ${SH}</strong></p><div class="furnic-plan-controls"><label>${SRC('room_length',true)}<input id="mp-w" type="number" min="150" max="1200" step="0.1"></label><label>${SRC('room_width',true)}<input id="mp-h" type="number" min="150" max="1200" step="0.1"></label><label>${SRC('element_to_add',true)}<select id="mp-module"></select></label><button type="button" id="mp-add">${SRC('add_element',true)}</button></div><p id="mp-source" class="furnic-plan-help"></p><details id="mp-help"><summary>${SRC('placement_advice',true)}</summary><p class="furnic-plan-help">Déplacez un module près d’un raccord compatible : il s’attache automatiquement. Touchez une pièce pour la sélectionner. Glissez pour la déplacer ; les actions restent sous le plan. Les pièces tournent autour de leur centre ; une rotation provisoire peut être corrigée ensuite. Raccordez les modules avant de valider. Un placement invalide bloque la validation. Retirez et réajoutez les modules à volonté. Les modules isolés non autonomes restent à raccorder ${FREE?'avant la vérification du plan':'avant le devis'}. Les règles sont graduées tous les 10 cm.</p></details><p id="mp-placement-status" role="status" hidden></p><button type="button" id="mp-placement-cancel" hidden>${SRC('cancel_place',true)}</button><div id="mp-presets" class="mp-presets" role="group" aria-label="${SRC('presets_title',true)}" hidden><p class="mp-presets-title">${SRC('presets_title',true)}</p><p class="mp-presets-help">${SRC('presets_help',true)}</p><div id="mp-presets-list"></div><div id="mp-shape" class="mp-shape" role="group" aria-label="${SRC('shape_group',true)}" hidden></div></div><div id="mp-stage"><svg id="mp-svg" role="img" aria-label="${SRC('plan_aria',true)}"></svg></div><div id="mp-guide-tools" class="mp-guide-tools"><label><input type="checkbox" id="mp-guide-snap" checked><span>${SRC('guide_snap',true)}</span></label><label><input type="checkbox" id="mp-dims" checked><span>${SRC('dims_toggle',true)}</span></label><button type="button" id="mp-guide-clear" disabled>${SRC('guide_clear',true)}</button><span id="mp-guide-help">${SRC('guide_help',true)}</span></div><div id="mp-finish" class="mp-finish" role="group" aria-label="${SRC('finish_title',true)}"></div><p id="mp-selection-help" class="furnic-plan-help">${SRC('studio_selection_help',true)}</p><div id="mp-floating" hidden role="group" aria-label="${SRC('selected_actions',true)}"><div class="mp-floating-header"><strong id="mp-floating-title"></strong><button type="button" id="mp-float-close" aria-label="${SRC('close_aria',true)}">${SRC('close_actions',true)}</button></div><p id="mp-floating-size"></p><div class="mp-floating-actions"><button type="button" id="mp-float-left" aria-label="${SRC('turn_left',true)}">${SRC('rot_left',true)}</button><button type="button" id="mp-float-right" aria-label="${SRC('turn_right',true)}">${SRC('rot_right',true)}</button><button type="button" id="mp-float-measures" aria-expanded="true">${SRC('dimensions',true)}</button><button type="button" id="mp-float-duplicate">${SRC('duplicate',true)}</button><button type="button" id="mp-float-remove" aria-label="${SRC('delete_aria',true)}">${SRC('delete',true)}</button></div><div id="mp-float-fields" hidden><label>${SRC('length',true)}<input id="mp-float-w" type="number" step="0.1"></label><label>${SRC('depth',true)}<input id="mp-float-d" type="number" step="0.1"></label><p id="mp-float-limits"></p></div><details id="mp-float-replacement"><summary>${SRC('replace',true)}</summary><select id="mp-replacement"></select><button type="button" id="mp-replace">${SRC('replace',true)}</button></details><details id="mp-float-position"><summary>${SRC('advanced',true)}</summary><label>${SRC('x',true)}<input id="mp-float-x" type="number" min="0" max="1200" step="0.1"></label><label>${SRC('y',true)}<input id="mp-float-y" type="number" min="0" max="1200" step="0.1"></label></details><p id="mp-float-draft" hidden>${SRC('draft',true)}</p></div><section id="mp-zone-editor" hidden aria-label="${SRC('zone_edit',true)}"><div class="mp-floating-header"><strong id="mp-zone-editor-title"></strong><button type="button" id="mp-zone-editor-close">${SRC('close_actions',true)}</button></div><div class="mp-zone-form"><label>${SRC('name',true)}<input id="mp-edit-label" maxlength="120"></label><label id="mp-edit-width-label">${SRC('width',true)}<input id="mp-edit-w" type="number" min="1" max="1200" step="0.1"></label><label id="mp-edit-depth-label">${SRC('depth',true)}<input id="mp-edit-d" type="number" min="1" max="1200" step="0.1"></label></div><button type="button" id="mp-edit-place">${SRC('zone_reposition',true)}</button><button type="button" id="mp-edit-remove">${SRC('remove',true)}</button><details id="mp-edit-advanced"><summary>${SRC('precise_position',true)}</summary><label id="mp-edit-wall-label">${SRC('wall',true)}<select id="mp-edit-wall"><option value="top">${SRC('top',true)}</option><option value="right">${SRC('right',true)}</option><option value="bottom">${SRC('bottom',true)}</option><option value="left">${SRC('left',true)}</option></select></label><label id="mp-edit-offset-label">${SRC('offset',true)}<input id="mp-edit-offset" type="number" min="0" max="1200" step="0.1"></label><label id="mp-edit-x-label">${SRC('x',true)}<input id="mp-edit-x" type="number" min="0" max="1200" step="0.1"></label><label id="mp-edit-y-label">${SRC('y',true)}<input id="mp-edit-y" type="number" min="0" max="1200" step="0.1"></label></details></section><p id="mp-usage" role="alert"></p><p id="mp-warning" role="status"></p><p id="mp-gaps"></p><div class="mp-history"><button type="button" id="mp-undo">${SRC('undo',true)}</button><button type="button" id="mp-redo">${SRC('redo',true)}</button><span id="mp-envelope"></span><span id="mp-area"></span></div><div id="mp-pieces"></div><div id="mp-removed" aria-label="${SRC('removed_modules',true)}"></div><details id="mp-zones-panel"><summary>${SRC('zone_panel',true)}</summary><p>${SRC('zones_help',true)}</p><div id="mp-zone-shortcuts" role="group" aria-label="${SRC('zone_add_group',true)}"><button type="button" data-add-zone="door">${SRC('zone_add_door',true)}</button><button type="button" data-add-zone="obstacle">${SRC('zone_add_obstacle',true)}</button><button type="button" data-add-zone="passage">${SRC('zone_add_passage',true)}</button></div><div class="mp-zone-form"><label>${SRC('type',true)}<select id="mp-zone-type"><option value="door">${SRC('door',true)}</option><option value="obstacle">${SRC('obstacle',true)}</option><option value="passage">${SRC('passage',true)}</option><option value="tv">${SRC('tv',true)}</option><option value="table">${SRC('table',true)}</option><option value="cut">${SRC('cut_option',true)}</option><option value="partition">${SRC('partition_option',true)}</option></select></label><label id="mp-part-angle-label" hidden>${SRC('partition_angle',true)}<input id="mp-part-angle" type="number" min="-360" max="360" step="1" value="0"></label><div id="mp-part-angles" role="group" aria-label="${SRC('partition_angles',true)}" hidden><button type="button" data-angle="0">0°</button><button type="button" data-angle="45">45°</button><button type="button" data-angle="90">90°</button><button type="button" data-angle="135">135°</button></div><label id="mp-cut-corner-label" hidden>${SRC('corner',true)}<select id="mp-cut-corner"><option value="tl">${SRC('corner_tl',true)}</option><option value="tr">${SRC('corner_tr',true)}</option><option value="bl">${SRC('corner_bl',true)}</option><option value="br">${SRC('corner_br',true)}</option></select></label><label id="mp-passage-mode-label" hidden>${SRC('passage_layout',true)}<select id="mp-passage-mode"><option value="free">${SRC('passage_free',true)}</option><option value="wall">${SRC('passage_wall',true)}</option></select></label><label id="mp-table-shape-label" hidden>${SRC('shape',true)}<select id="mp-table-shape"><option value="rect">${SRC('rect',true)}</option><option value="round">${SRC('round',true)}</option><option value="oval">${SRC('oval',true)}</option></select></label><label>${SRC('name',true)}<input id="mp-zone-label" maxlength="120" placeholder="${SRC('entry_placeholder',true)}"></label><details id="mp-wall-position"><summary>${SRC('precise_position',true)}</summary><label data-door>${SRC('wall',true)}<select id="mp-wall"><option value="top">${SRC('top',true)}</option><option value="right">${SRC('right',true)}</option><option value="bottom">${SRC('bottom',true)}</option><option value="left">${SRC('left',true)}</option></select></label><label data-door>${SRC('offset',true)}<input id="mp-offset" type="number" min="0" value="0"></label><button type="button" id="mp-wall-place">${SRC('wall_add_precise',true)}</button></details><p data-zone hidden>${SRC('placement_help',true)}</p><label id="mp-zone-width-label">${SRC('width',true)}<input id="mp-zw" type="number" min="1" placeholder="${SRC('choose',true)}"></label><label id="mp-depth-label">${SRC('clearance',true)}<input id="mp-zd" type="number" min="1" placeholder="${SRC('choose',true)}"></label><button type="button" id="mp-zone-add">${SRC('add_zone',true)}</button><button type="button" id="mp-zone-cancel" hidden>${SRC('cancel_place',true)}</button></div><p id="mp-zone-status" role="status" aria-live="polite"></p><details id="mp-zone-position" hidden><summary>${SRC('advanced',true)}</summary><label>${SRC('x',true)}<input id="mp-zone-x" type="number" min="0" max="1200" step="0.1"></label><label>${SRC('y',true)}<input id="mp-zone-y" type="number" min="0" max="1200" step="0.1"></label><button type="button" id="mp-zone-place-precise">${SRC('zone_place_precise',true)}</button></details><p id="mp-zone-guide"></p><div id="mp-zones"></div></details><p id="mp-status" role="status" aria-live="polite"></p><p id="mp-save-status"></p><button type="button" id="mp-save">${SRC('save',true)}</button><button type="button" id="mp-reset">${SRC('reset',true)}</button><button type="button" id="mp-validate">${SRC('validate',true)}</button><button type="button" id="mp-download">${SRC('download',true)}</button><button type="button" id="mp-share">${SRC('share',true)}</button><button type="button" id="mp-copy">${SRC('copy',true)}</button><button type="button" id="mp-visualisation">${SRC('real',true)}</button><p class="furnic-visualisation-note">La faisabilité et le prix sur mesure seront confirmés par ${SH}. La visualisation sera étudiée par un conseiller.</p>`;/* 2.0.0-rc4 : nom inséré par ${SH} (gabarit à accents graves) ; avant : « '+SH+' » affiché tel quel */
  if(FREE){
    $('#mp-visualisation').hidden=true;
    root.querySelector('.furnic-visualisation-note').hidden=true;
    $('#mp-download').hidden=true;
    $('#mp-download').insertAdjacentHTML('afterend',
      ("<button type=\"button\" id=\"mp-download-svg\" hidden>"+SRC('download_svg',true)+"</button>")+(PRICE?
      ("<button type=\"button\" id=\"mp-price\" hidden>"+SRC('request_price',true)+"</button>"):''));
  }/* 2.0.0-rc3 (A2) : 2D seule */
  const studio=window.FurnicPlannerUI?.mount(root,header);
  const svg=$('#mp-svg'),NS='http://www.w3.org/2000/svg',make=(tag,attrs={},text)=>{
    const n=document.createElementNS(NS,tag);
    for(const [k,v]of Object.entries(attrs))n.setAttribute(k,v);
    if(text!==undefined)n.textContent=text;
    return n;
  };
  const languageSelect=$('#mp-language');
  for(const code of I.enabled){
    const option=document.createElement('option');
    option.value=code;
    option.textContent=I.catalogs[code]?.language_name||code;
    languageSelect.append(option);
  }
  languageSelect.value=I.language;
  languageSelect.onchange=()=>{
    I.set(languageSelect.value);
    render();
  };
  function syncChatLanguage(){
    if(typeof I.followChat==='function')I.followChat();
    languageSelect.value=I.language;
  }
  document.addEventListener('furnic:host-language',()=>{
    if(backdrop.hidden)return;
    syncChatLanguage();
    render();
  });
  function translate(){
    I.apply(root);
    I.apply(header);
    dialog.setAttribute('aria-label',I.text(''+S+' Smart Aménagement 2D'));
    positionFloating();
  }
  function save(){
    if(!plan||loading)return;
    plan.draft=G.geometryErrors(plan).length>0;
    historyByProduct.set(plan.productId,{
      fingerprint,signature:JSON.stringify(payload()),undo:undoStack.map(clone),redo:redoStack.map(clone)
    });
    try{
      localStorage.setItem(key(plan.productId),JSON.stringify({at:now(),fingerprint,plan}));
      $('#mp-save-status').textContent=SRC('saved');
    }catch{
      $('#mp-save-status').textContent=
        SRC('save_fail');
    }
    I.apply($('#mp-save-status'));
  }
/* rc44 : coloris d'aperçu. Clés = couleurs du dictionnaire du chat (validées côté serveur). Teinte indicative, pas un tissu réel. */const FINISHES=
  [['',SRC('finish_neutral'),'#ded2c0'],['beige',SRC('finish_beige'),'#d6c4a4'],['grege',SRC('finish_grege'),'#b9ab97'],['gris',SRC('finish_gris'),'#9b9a96'],['blanc',
  SRC('finish_blanc'),'#ece8df'],['noir',SRC('finish_noir'),'#3d3b3a'],['marron',SRC('finish_marron'),'#7b5b44'],['bleu',SRC('finish_bleu'),'#55708f'],['vert',SRC('finish_vert'),
  '#6e8a69']];
  function mixHex(h,t,a){
    const p=s=>parseInt(s,16),c=[1,3,5].map(i=>p(h.slice(i,i+2))),d=[1,3,5].map(i=>p(t.slice(i,i+2)));
    return '#'+c.map((v,i)=>Math.round(v+(d[i]-v)*a).toString(16).padStart(2,'0')).join('');
  }
  function finishDefs(){
    const k=plan?(plan.finish!==undefined?plan.finish:chatColor):'';
    const f=k?FINISHES.find(x=>x[0]===k):null;
    if(!f)return '';
    const b=f[2],L=a=>mixHex(b,'#ffffff',a),D=a=>mixHex(b,'#000000',a);
    return '<linearGradient id="furnic-upholstery" x2="0" y2="1"><stop stop-color="'+b+
      '"/><stop offset="1" stop-color="'+D(.12)+
      '"/></linearGradient><linearGradient id="furnic-bolster" x2="0" y2="1"><stop stop-color="'+L(.1)+
      '"/><stop offset="1" stop-color="'+D(.15)+
      '"/></linearGradient><linearGradient id="furnic-cushion" x2="0" y2="1"><stop stop-color="'+L(.45)+
      '"/><stop offset=".65" stop-color="'+L(.25)+'"/><stop offset="1" stop-color="'+L(.08)+
      '"/></linearGradient><linearGradient id="furnic-pillow" x2="1" y2="1"><stop stop-color="'+L(.55)+
      '"/><stop offset="1" stop-color="'+L(.15)+
      '"/></linearGradient><linearGradient id="furnic-wood" x2="1" y2="1"><stop stop-color="#dfcfaf"/><stop offset=".5" stop-color="#cdb994"/><stop offset="1" stop-color="#e4d6bb"/></linearGradient>';
  }
  function renderFinish(){
    const box=$('#mp-finish');
    if(!box)return;
    if(plan&&plan.finish===undefined&&chatColor)plan.finish=chatColor;
    const cur=plan&&plan.finish||'';
    if(box.dataset.built!=='1'){
      box.replaceChildren();
      const t=document.createElement('span');
      t.className='mp-finish-title';
      t.textContent=SRC('finish_title');
      box.append(t);
      for(const [k,label,hex] of FINISHES){
        const b=document.createElement('button');
        b.type='button';
        b.className='mp-finish-swatch';
        b.dataset.finish=k;
        b.style.setProperty('--mp-swatch',hex);
        b.setAttribute('aria-label',label);
        b.onclick=()=>{
          if(!plan)return;
          change(()=>{
            plan.finish=k;
          });
        };
        box.append(b);
      }
      const n=document.createElement('span');
      n.className='mp-finish-note';
      n.textContent=SRC('finish_note');
      box.append(n);
      box.dataset.built='1';
    }
    for(const b of box.querySelectorAll('.mp-finish-swatch')){
      const on=b.dataset.finish===cur;
      b.setAttribute('aria-pressed',String(on));
      b.disabled=!plan||loading||validationBusy;
    }
    box.hidden=!plan;
  }
  function payload(){
    return {
      version:2,productId:plan.productId,room:clone(plan.room),pieces:plan.pieces.map(p=>({id:p.id,ref:p.ref,w:p.w,d:
        p.d,x:p.x,y:p.y,rot:p.rot})),zones:clone(plan.zones),example:plan.example||null,...(plan.finish?{finish:
        plan.finish}:{})
    };
  }
  /* Reprend le brouillon du produit gardé dans localStorage s'il est récent (ttl), du même exemple et entièrement valide
     (pièce, pièces du catalogue, quantités, zones) ; sinon renvoie false sans toucher au plan. Catalogue changé : copie de
     secours gardée ; plan avec erreurs géométriques accepté seulement s'il était déjà un brouillon. Renvoie true si repris. */
  function restore(){
    try{
      const d=JSON.parse(localStorage.getItem(key(selected.id))||'null');
      if(!d)return false;
      if(!Number.isFinite(d.at)||now()-d.at>ttl){
        notice=SRC('old_plan');
        return false;
      }
      if(d.fingerprint!==fingerprint)localStorage.setItem('furnic-plan-backup-v2-'+selected.id,JSON.stringify(d));
      const s=d.plan;
      if(!s)return false;
      if(JSON.stringify(s.example||null)!==JSON.stringify(plan.example||null))return false;
      if(!s||s.version!==2||s.productId!==selected.id||!s.room||![s.room.w,s.room.h].every(v=>Number.isFinite(v)&&
        v>=150&&v<=1200)||!Array.isArray(s.pieces)||s.pieces.length>100||!Array.isArray(s.zones)||
        s.zones.length>30)return false;
      const refs=new Map(catalog.map(m=>[m.ref,m])),ids=new Set(),counts={};
      const pieces=[];
      for(const p of s.pieces){
        const m=refs.get(p.ref);
        if(!m||!Number.isInteger(p.id)||p.id<1||ids.has(p.id)||!Number.isFinite(p.x)||!Number.isFinite(p.y)||Math.abs(
          p.x)>2400||Math.abs(p.y)>2400||![0,90,180,270].includes(p.rot)||![p.w,p.d].every(v=>Number.isFinite(v)&&v>=1&&
          v<=500)||!m.width_edit&&p.w!==m.w||!m.depth_edit&&p.d!==m.d||p.w<(m.w_min??1)||p.w>(m.w_max??500)||p.d<(
          m.d_min??1)||p.d>(m.d_max??500))return false;
        ids.add(p.id);
        counts[p.ref]=(counts[p.ref]||0)+1;
        pieces.push({...m,id:p.id,w:p.w,d:p.d,x:p.x,y:p.y,rot:p.rot});
      }
      if(catalog.some(m=>(counts[m.ref]||0)>m.max))return false;
      for(const z of s.zones){
        if(!['door','obstacle','passage','tv','table','cut','partition'].includes(z.type)||typeof z.label!=='string'||
          z.label.length>120)return false;
        if(z.type==='tv'){/* rc93 : meuble TV libre (cx, cy, rot) ou ancien format (mur + décalage) */
          if(z.wall===undefined){
            if(![z.cx,z.cy,z.w,z.d,z.rot].every(Number.isFinite)||z.cx<0||z.cy<0||z.cx>1200||z.cy>1200||z.w<1||z.d<1||
              z.w>1200||z.d>1200||z.rot<-360||z.rot>360)return false;
          }else if(!['top','right','bottom','left'].includes(z.wall)||![z.offset,z.w,z.d].every(Number.isFinite)||
            z.offset<0||z.w<=0||z.d<=0)return false;
        }else if(z.type==='door'){
          if(!['top','right','bottom','left'].includes(z.wall)||![z.offset,z.w,z.clearance].every(Number.isFinite)||
            z.offset<0||z.w<=0||z.clearance<doorMin(z.w))return false;
        }else if(z.type==='partition'){
          if(![z.x,z.y,z.length,z.angle,z.thickness].every(Number.isFinite)||z.x<0||z.y<0||z.x>1200||z.y>1200||
            z.length<1||z.length>1200||z.thickness<1||z.thickness>50||z.angle<-360||z.angle>360)return false;
        }else if(z.type==='cut'){
          if(!['tl','tr','bl','br'].includes(z.corner)||![z.a,z.b].every(v=>Number.isFinite(v)&&v>=1&&
            v<=1200))return false;
        }else if(z.type==='table'){
          if(![z.x,z.y,z.w,z.d].every(Number.isFinite)||!['rect','round','oval'].includes(z.shape)||![0,90,180,
            270].includes(z.rot)||z.w<1||z.d<1||z.w>500||z.d>500||(z.shape==='round'&&z.w!==z.d))return false;
        }else if(![z.x,z.y,z.w,z.d].every(Number.isFinite)||z.x<0||z.y<0||z.w<=0||z.d<=0)return false;
      }
      const candidate={
        version:2,productId:selected.id,room:s.room,pieces,zones:s.zones.map(z=>G.tvFromWall(z,s.room)),example:
          plan.example||null,importSummary:typeof s.importSummary==='string'?s.importSummary.slice(0,2000):'',removed:
          Array.isArray(s.removed)?s.removed.slice(-100):[]
      };
      if(G.geometryErrors(candidate).length&&s.draft!==true)return false;
      candidate.draft=G.geometryErrors(candidate).length>0;
      plan=candidate;
      notice=d.fingerprint===fingerprint?SRC('restored'):
        SRC('restored_update');
      return true;
    }catch{
      return false;
    }
  }
  /* Construit le catalogue (modules, composition, produits liés, formes) et le plan standard à partir des données produit :
     dessin de départ ou assemblage automatique, pièce dimensionnée sur l'ensemble. Sans module, un schéma A/B(/C) est tiré
     des côtés de l'implantation ; la pièce grandit pour accueillir les formes sur mesure. Copie gardée dans standardPlan. */
  function build(data){
    guides=[];
    activeGuide=null;
    guideDrag=null;
    catalog=[...(data.modules?.length?data.modules:data.composition?.map((c,i)=>({
      ...c,ref:'composition-'+i,type:'seat',usage_sofa:/canap[eé]|sofa/i.test(c.label),max:c.qty,width_edit:false,
        depth_edit:false,standalone:true,shape:'rect',cut_x:0,cut_y:0,ports:'',join:0,rotation:0,ready:true
    }))||[]),...(Array.isArray(data.linked)?data.linked:[]),...(Array.isArray(data.shape_modules)?data.shape_modules:[
      ])].sort((a,b)=>(a.plan_order||99)-(b.plan_order||99));
    fingerprint=JSON.stringify(catalog);
    presetOptions=data.presets&&typeof data.presets==='object'?data.presets:{};
    shapeOptions=data.shapes&&typeof data.shapes==='object'&&!Array.isArray(data.shapes)?data.shapes:{};
    shapeError='';
    const entries=[];
    for(const m of catalog)for(let i=0;i<m.qty&&entries.length<100;i++)entries.push({...m});
    /* 2.3.2 : un plan compte 100 pièces au plus ; composition plus grande (données anciennes, refusées
       désormais à l'enregistrement) → avis permanent dans la fenêtre (renderBody, #mp-too-many) au lieu d'une coupure
       silencieuse. */
    const independent=entries.length&&entries.every(p=>p.standalone);
    const defaultRoom={
      w:Math.min(1200,Math.max(400,...entries.map(p=>p.w+100))),h:Math.min(1200,Math.max(400,...entries.map(p=>p.d*2+
        170)))
    };
    const drawn=startDrawn(data,entries),pieces=drawn||(entries.length?(independent?(G.independent(entries,
      defaultRoom)||G.assemble(entries)):G.assemble(entries)):[]);
    const w=Math.max(300,...pieces.map(p=>G.bounds(p).right+20)),h=Math.max(300,...pieces.map(p=>G.bounds(p).bottom+
      20));
    plan={
      version:2,productId:selected.id,room:independent&&!drawn?defaultRoom:{w:Math.min(1200,Math.ceil(w)),h:Math.min(
        1200,Math.ceil(h))},pieces,zones:[],example:data.example||null,removed:[]
    };
    if(!pieces.length&&!catalog.length&&data.layout&&Number(data.layout.seat_depth)>0){
      const l=data.layout,d=Number(l.seat_depth),a=Number(l.sides.a),b=Number(l.sides.b),c=Number(l.sides.c||0);
      if(a>0&&b>d&&(l.shape!=='U'||c>d)){
        const base={
          type:'other',qty:1,max:1,standalone:true,shape:'rect',ports:'',join:0,rotation:0,rot:0,cut_x:0,cut_y:0,
            width_edit:false,depth_edit:false,ready:false
        };
        pieces.push({
          ...base,id:1,ref:'schematic-a',label:'Partie A — schéma',w:a,d,x:10,y:10
        },{
          ...base,id:2,ref:'schematic-b',label:'Retour B — schéma',w:d,d:b-d,x:10,y:10+d
        });
        if(l.shape==='U')pieces.push({
          ...base,id:3,ref:'schematic-c',label:'Retour C — schéma',w:d,d:c-d,x:10+a-d,y:10+d
        });
        plan.room={
          w:Math.min(1200,Math.max(300,a+30)),h:Math.min(1200,Math.max(300,b+30,c+30))
        };
      }
    }/* 1.10.0-rc1 : produit sans pièce posée mais avec formes sur mesure : pièce assez grande pour les poser */
    if(!plan.pieces.length)for(const m of shapeModels()){
      const b=presetBox(m.pieces);
      plan.room.w=Math.min(1200,Math.max(plan.room.w,Math.ceil(b.right-b.left)+60));
      plan.room.h=Math.min(1200,Math.max(plan.room.h,Math.ceil(b.bottom-b.top)+60));
    }
    activeId=plan.pieces[0]?.id||null;
    showFloating=!!activeId;
    standardPlan=clone(plan);
  }
  async function productData(id){
    const cached=productCache.get(id);
    if(cached&&now()-cached.at<15000){
      root.dataset.fetchMs='0';
      root.dataset.cacheHit='1';
      return clone(cached.data);
    }
    root.dataset.cacheHit='0';
    const requested=performance.now();
    const r=await fetch(furnicPlanner.endpoint.replace(/\/$/,'')+'/planner-product?product_id='+id,{credentials:
      'same-origin'});
    const data=await r.json();
    if(!r.ok)throw Error(data.message||SRC('unavailable'));
    root.dataset.fetchMs=String(Math.round(performance.now()-requested));
    productCache.set(id,{at:now(),data:clone(data)});
    return data;
  }
  /* Charge le produit sélectionné : remet l'état à zéro, récupère ses données (cache de 15 s), construit le plan puis
     reprend le brouillon local et son historique s'ils correspondent. Un chargement plus récent annule celui-ci ;
     le message « notice » signale brouillon repris, sauvegarde, schéma seul ou absence de données ; erreur → plan nul. */
  async function load(){
    dropConfirm();
    pendingImport=null;
    const run=++sequence,id=selected?.id;
    if(!id)return;
    activeZone=null;
    showFloating=false;
    loading=true;
    editingZone=null;
    pendingZone=null;
    undoStack=[];
    redoStack=[];
    plan=null;
    catalog=[];
    notice=SRC('loading');
    root.querySelectorAll('.furnic-plan-extension').forEach(x=>x.remove());
    render();
    try{
      const started=performance.now(),data=await productData(id);
      if(run!==sequence||selected.id!==id)return;
      build(data);
      extensionSlot(id,data);
      root.dataset.loadMs=String(Math.round(performance.now()-started));
      selected.name=data.name;
      notice='';
      const restored=restore();
      const frame=historyByProduct.get(id);
      if(restored&&frame&&frame.fingerprint===fingerprint&&frame.signature===JSON.stringify(payload())){
        undoStack=frame.undo.map(clone);
        redoStack=frame.redo.map(clone);
      }
      if(plan.pieces.length&&!catalog.length)notice=FREE?
        SRC('schema_note_free'):
        SRC('schema_note');
      let backupExists=false;
      try{
        backupExists=!!localStorage.getItem('furnic-plan-backup-v2-'+id);
      }catch{}if(!restored&&backupExists)notice=
        SRC('backup');
      if(!plan.pieces.length&&catalog.length)notice=
        SRC('no_standard');
      else if(!plan.pieces.length)notice=
        SRC('no_data');
    }catch(e){
      if(run!==sequence)return;
      notice=e.message;
      plan=null;
    }finally{
      if(run===sequence){
        loading=false;
        render();
      }
    }
  }
/* 2.2.0 (G4) : emplacement d'une extension dans le panneau, créé seulement à sa demande (attach) ; rien sans extension */
  function extensionSlot(id,data){
    let slot=null;
    document.dispatchEvent(new CustomEvent('furnic:planner-extension-slot',{detail:{productId:id,product:clone(data),
      language:()=>I.language,attach:()=>{
        if(slot||selected?.id!==id)return slot;
        slot=document.createElement('div');
        slot.className='furnic-plan-extension';
        slot.dataset.product=String(id);
        /* au-dessus de la barre d'actions du bas (interface.js y range le bouton de vérification), sinon avant le bouton */
        const validateButton=$('#mp-validate');
        (validateButton.closest('.mp-studio-bottom')||validateButton).before(slot);
        return slot;
      }}}));
  }
  function close(){
    dropConfirm();++importSequence;
    toggle.disabled=false;
    pendingImport=null;
    showFloating=false;
    editingZone=null;
    pendingZone=null;
    if(drag){
      Object.assign(drag.p,drag.before);
      drag=null;
      render();
    }
    save();
    backdrop.hidden=true;
    root.hidden=true;
    document.body.classList.remove('furnic-plan-open');
    focus?.focus();
  }
  async function open(){
    if(!selected){
      hint(I.text(SRC('choose_model')))/* 2.0.0-rc8 */;
      return;
    }
    syncChatLanguage();
    focus=document.activeElement;
    backdrop.hidden=false;
    root.hidden=false;
    document.body.classList.add('furnic-plan-open');
    await load();
    header.querySelector('button').focus();
  }
  function importCandidate(data){
    build(data.data);
    const candidate=clone(plan);
    if(data.plan){
      const refs=new Map(catalog.map(m=>[m.ref,m]));
      candidate.pieces=data.plan.pieces.map(p=>({...refs.get(p.ref),...p}));
      candidate.zones=clone(data.plan.zones);
    }
    candidate.room=clone(data.room);
    candidate.importSummary=data.context.summary;
    candidate.draft=G.geometryErrors(candidate).length>0;
    return candidate;
  }
  function commitImport(){
    if(!pendingImport)return;
    const candidate=pendingImport;
    try{
      const old=localStorage.getItem(key(selected.id));
      if(old)localStorage.setItem('furnic-plan-before-chat-v2-'+selected.id,old);
    }catch{}pendingImport=null;
    plan=clone(candidate);
    activeId=plan.pieces[0]?.id||null;
    activeZone=null;
    showFloating=false;
    undoStack=[];
    redoStack=[];
    notice=SRC('import_done');
    save();
    render();
    document.dispatchEvent(new CustomEvent('furnic:planner-loaded',{detail:{productId:selected.id}}));
  }
  $('#mp-import-load').onclick=commitImport;
  $('#mp-import-keep').onclick=()=>{
    pendingImport=null;
    notice=SRC('import_kept');
    render();
  };
/* 2.0.0-rc8 (D13) : « charger un plan fourni » — événement public furnic:planner-load, detail {product_id, load} : load() renvoie (ou promet)
   {product_id, data, room, plan, context:{summary}} ; la 2D ne connaît plus l'adresse ni les textes de l'extension qui fournit le plan. */
  document.addEventListener('furnic:planner-load',async e=>{
    const action=e.detail||{},id=Number(action.product_id),run=++importSequence;
    if(!id||validationBusy)return;
    syncChatLanguage();
    const started=performance.now();
    save();++sequence;
    pendingImport=null;
    selected={id,name:selected?.id===id?selected.name:SRC('chat_proposal')};
    plan=null;
    catalog=[];
    loading=true;
    notice=SRC('import_loading');
    focus=document.activeElement;
    backdrop.hidden=false;
    root.hidden=false;
    document.body.classList.add('furnic-plan-open');
    render();
    header.querySelector('button').focus();
    toggle.disabled=true;
    try{
      if(typeof action.load!=='function')throw Error('Importation indisponible');
      const data=await action.load();
      if(run!==importSequence)return;
      root.dataset.fetchMs=String(Math.round(performance.now()-started));
      root.dataset.cacheHit='0';
      if(!data||data.product_id!==id)throw Error('Produit de la proposition invalide.');
      selected.name=data.data.name;
      const candidate=importCandidate(data);
      loading=false;
      pendingImport=null;
      notice='';
      const restored=restore();
      undoStack=[];
      redoStack=[];
      if(restored){
        pendingImport=candidate;
        notice='';
      }else{
        pendingImport=candidate;
        commitImport();
      }
      root.dataset.loadMs=String(Math.round(performance.now()-started));
      render();
      header.querySelector('button').focus();
    }catch(err){
      if(run!==importSequence)return;
      loading=false;
      plan=null;
      pendingImport=null;
      notice=err.message;
      render();
    }finally{
      if(run===importSequence){
        loading=false;
        toggle.disabled=false;
      }
    }
  });
  header.querySelector('button').onclick=
    close;/* 2.0.0-rc8 (D13, J4) : ouverture annulable — une extension (le chat) peut fournir son plan à la place (preventDefault puis furnic:planner-load) */
  toggle.onclick=()=>{
    if(document.dispatchEvent(new CustomEvent('furnic:planner-before-open',{cancelable:true,detail:{product_id:
      selected?.id||0}})))open();
  };
  backdrop.onclick=e=>{
    if(e.target===backdrop)close();
  };
  document.addEventListener('furnic:product-selected',e=>{
    const d=e.detail||{};
    if(typeof d.color==='string'&&FINISHES.some(f=>f[0]&&f[0]===d.color))chatColor=d.color;
    productCache.delete(Number(d.id));++importSequence;
    toggle.disabled=false;
    pendingImport=null;
    if(Number(d.id)<=0)return;
    if(selected?.id===Number(d.id)){
      selected.name=d.name||selected.name;
      return;
    }
    save();
    selected={id:Number(d.id),name:String(d.name||'Modèle '+S+'')};
    plan=null;
    if(!backdrop.hidden)load();
  });
  document.addEventListener('keydown',e=>{
    if(backdrop.hidden)return;
    if(e.key==='Escape'){
      e.preventDefault();
      if(pendingZone){
        cancelPlacement();
        return;
      }
      if(activeZone!==null&&['door','obstacle','passage','partition'].includes(plan?.zones[
        activeZone]?.type)) {/* rc92 : mur libre sélectionné, Échap le désélectionne */
        dismissFloating(true);
        zoneEditorUI();
        return;
      }
      if(showFloating&&!$('#mp-floating').hidden)dismissFloating(true);
      else close();
    }
    if(e.key==='Tab'){
      const f=[...dialog.querySelectorAll(
        'button:not(:disabled),input:not(:disabled),select:not(:disabled),summary')].filter(n=>n.getClientRects(
        ).length),a=f[0],b=f.at(-1);
      if(e.shiftKey&&document.activeElement===a){
        e.preventDefault();
        b?.focus();
      }else if(!e.shiftKey&&document.activeElement===b){
        e.preventDefault();
        a?.focus();
      }
    }
  });
  function errors(){
    return plan?[...G.geometryErrors(plan),...G.assemblyErrors(plan),...G.usageErrors(plan)]:[
      SRC('unavailable')];
  }
  function remember(before){
    if(JSON.stringify(before)===JSON.stringify(plan))return;
    undoStack.push(before);
    undoStack=undoStack.slice(-40);
    redoStack=[];
  }
  function change(fn,{draft=false}={}){
    if(!plan||loading||validationBusy)return;
    const old=clone(plan);
    fn();
    const invalidDimensions=plan.pieces.some(p=>p.w<(p.w_min??1)||p.w>(p.w_max??500)||p.d<(p.d_min??1)||p.d>(p.d_max??
      500)||(p.shape==='bevel'&&(p.w<=p.cut_x||p.d<=p.cut_y))||p.join>p.d);
    const prior=new Set(G.geometryErrors(old)),fail=invalidDimensions?[
      SRC('edit_bevel')]:G.geometryErrors(plan).filter(e=>!prior.has(e));
    if(fail.length&&(!draft||invalidDimensions)){
      plan=old;
      notice='Modification annulée : '+fail[0];
    }else {
      plan.draft=G.geometryErrors(plan).length>0;
      remember(old);
      notice=plan.draft?'Placement provisoire : '+G.geometryErrors(plan)[0]+
        '. Déplacez ou tournez la pièce pour corriger.':'';
    }
    render();
    save();
  }
  function draw(){
    svg.replaceChildren();
    if(!plan)return;/* rc93 : tout meuble TV à l'ancien format passe au format libre (emprise identique) */
    plan.zones=plan.zones.map(z=>G.tvFromWall(z,plan.room));
    const {room,pieces,zones}=plan,margin=Math.max(45,Math.max(room.w,room.h)/12+10);
    svg.setAttribute('viewBox',`${-margin} ${-margin} ${room.w+2*margin} ${room.h+2*margin}`);
    const defs=make('defs'),pat=make('pattern',{
      id:'mp-hatch',width:12,height:12,patternUnits:'userSpaceOnUse'
    });
    pat.append(make('path',{d:'M0 12 L12 0',stroke:'#bb6558','stroke-width':2}));
    defs.innerHTML=finishDefs()||
      "<linearGradient id=\"furnic-upholstery\" x2=\"0\" y2=\"1\"><stop stop-color=\"#ded2c0\"/><stop offset=\"1\" stop-color=\"#c9bba5\"/></linearGradient><linearGradient id=\"furnic-bolster\" x2=\"0\" y2=\"1\"><stop stop-color=\"#e4dbc9\"/><stop offset=\"1\" stop-color=\"#c4b49d\"/></linearGradient><linearGradient id=\"furnic-cushion\" x2=\"0\" y2=\"1\"><stop stop-color=\"#f4efe5\"/><stop offset=\".65\" stop-color=\"#e8dfcf\"/><stop offset=\"1\" stop-color=\"#d7cbb7\"/></linearGradient><linearGradient id=\"furnic-pillow\" x2=\"1\" y2=\"1\"><stop stop-color=\"#faf6ed\"/><stop offset=\"1\" stop-color=\"#d9ceb9\"/></linearGradient><linearGradient id=\"furnic-wood\" x2=\"1\" y2=\"1\"><stop stop-color=\"#dfcfaf\"/><stop offset=\".5\" stop-color=\"#cdb994\"/><stop offset=\"1\" stop-color=\"#e4d6bb\"/></linearGradient>";
    defs.append(pat);
    svg.append(defs);
    svg.append(make('rect',{
      x:0,y:0,width:room.w,height:room.h,fill:'#f4efe5',stroke:'#aaa8a0','stroke-width':12
    }));
    const step=Math.max(room.w,room.h)>700?100:50,fs=Math.max(room.w,room.h)/36;
    for(let x=0;x<=room.w;x+=10)svg.append(make('path',{
      'data-ruler':'x',d:`M${x} 0 v-${x%50===0?8:4}`,stroke:'#625b51','stroke-width':1
    }));
    for(let y=0;y<=room.h;y+=10)svg.append(make('path',{
      'data-ruler':'y',d:`M0 ${y} h-${y%50===0?8:4}`,stroke:'#625b51','stroke-width':1
    }));/* rc92 : graduations aussi en bas et à droite */
    for(let x=0;x<=room.w;x+=10)svg.append(make('path',{
      'data-ruler':'x2',d:`M${x} ${room.h} v${x%50===0?8:4}`,stroke:'#625b51','stroke-width':1
    }));
    for(let y=0;y<=room.h;y+=10)svg.append(make('path',{
      'data-ruler':'y2',d:`M${room.w} ${y} h${y%50===0?8:4}`,stroke:'#625b51','stroke-width':1
    }));
    for(let x=0;x<=room.w;x+=step){
      svg.append(make('path',{d:`M${x} 0 V${room.h}`,stroke:'#e3dbcd','stroke-width':.55}));
      svg.append(make('text',{x,y:-12,'text-anchor':'middle','font-size':fs},String(x)));
      svg.append(make('text',{
        x,y:room.h+12+fs*.75,'text-anchor':'middle','font-size':fs,'data-ruler-label':'bottom'
      },String(x)));
    }
    for(let y=0;y<=room.h;y+=step){
      svg.append(make('path',{d:`M0 ${y} H${room.w}`,stroke:'#e3dbcd','stroke-width':.55}));
      svg.append(make('text',{x:-10,y:y+4,'text-anchor':'end','font-size':fs},String(y)));
      if(y>0&&y<room.h)svg.append(make('text',{
        x:room.w+10,y:y+4,'text-anchor':'start','font-size':fs,'data-ruler-label':'right'
      },String(y)));/* rc92 : pas de nombre de droite aux coins, déjà donnés en haut et en bas */
    }
    svg.append(make('text',{
      x:room.w/2,y:room.h+fs*2+14,'text-anchor':'middle','font-size':fs
    },`${room.w} × ${room.h} cm`));
    drawGuideHits();
    for(const [i,z]of [...zones.entries()].sort((a,b)=>({cut:2,partition:1}[b[1].type]||0)-({cut:2,partition:1}[a[
      1].type]||0))){
      if(
        z.type==='partition'){/* rc92 : mur libre attrapable et glissable (souris, doigt, clavier) ; zone de prise invisible plus large que le trait. */
        const v=G.zonePolygon(z,room),r=z.angle*Math.PI/180;
        svg.append(make('polygon',{
          points:v.map(t=>t.join(',')).join(' '),fill:'#aaa8a0',stroke:activeZone===i?'#df6b50':'#8f8d86',
            'stroke-width':activeZone===i?2.7:1,'data-partition-index':i,'data-zone-index':i,tabindex:0,role:'button',
            'aria-label':z.label+' — déplacer avec les flèches',style:'touch-action:none;cursor:grab'
        }));
        svg.append(make('line',{
          x1:z.x,y1:z.y,x2:z.x+z.length*Math.cos(r),y2:z.y+z.length*Math.sin(r),stroke:'transparent','stroke-width':
            Math.max(z.thickness+16,fs*1.6),'stroke-linecap':'round','data-zone-index':i,'data-partition-hit':i,style:
            'touch-action:none;cursor:grab'
        }));
        svg.append(make('text',{
          x:(v[0][0]+v[2][0])/2,y:(v[0][1]+v[2][1])/2-z.thickness/2-3,'text-anchor':'middle','font-size':fs*.7,
            'pointer-events':'none'
        },'Z'+(i+1)));
        continue;
      }
      if(z.type==='cut'){
        const v=G.zonePolygon(z,room),[p,q]=[v[1],v[2]];
        svg.append(make('polygon',{
          points:v.map(t=>t.join(',')).join(' '),fill:'#faf7f2',stroke:'#faf7f2','stroke-width':13,'stroke-linejoin':
            'round','pointer-events':'none','data-cut-index':i
        }));
        svg.append(make('line',{
          x1:p[0],y1:p[1],x2:q[0],y2:q[1],stroke:'#aaa8a0','stroke-width':12,'stroke-linecap':'round','pointer-events':
            'none'
        }));
        svg.append(make('text',{
          x:(v[0][0]*2+p[0]+q[0])/4,y:(v[0][1]*2+p[1]+q[1])/4+fs/3,'text-anchor':'middle','font-size':fs*.8,
            'pointer-events':'none'
        },'Z'+(i+1)));
        continue;
      }
      if(z.type==='table'||z.type==='tv'){
        const table=z.type==='table',free=z.type==='tv'&&z.wall===undefined,box=G.zonePolygon(z,room),origin=table?
          G.point(z,0,0):box[0],horizontal=free||['top','bottom'].includes(z.wall),zw=table?z.w:(horizontal?z.w:z.d),zd=
          table?z.d:(horizontal?z.d:z.w);
        const g=make('g',{
          transform:`translate(${origin[0]} ${origin[1]}) rotate(${table||free?z.rot:0})`,'data-zone-symbol':z.type
        }),shape=()=>table&&z.shape!=='rect'?make('ellipse',{cx:zw/2,cy:zd/2,rx:zw/2,ry:zd/2}):make('rect',{width:zw,
          height:zd,rx:table?4:2});
        const top=shape();
        for(const[k,v]of Object.entries({
          fill:'url(#furnic-wood)',stroke:activeZone===i?'#df6b50':'#988568','stroke-width':activeZone===i?2.7:1.3,
            'data-zone-index':i,tabindex:0,role:'button','aria-label':z.label,style:'touch-action:none;cursor:grab'
        }))top.setAttribute(k,v);
        const clip=make('clipPath',{id:'mp-zone-clip-'+i});
        clip.append(shape());
        defs.append(clip);
        const decor=make('g',{
          'pointer-events':'none','clip-path':'url(#mp-zone-clip-'+i+')'
        });
        for(const symbol of G.zoneSymbols(z,room))decor.append(make(symbol.tag,symbol.attrs));
        g.append(top,decor);
        if(!free)g.append(make('text',{
          x:zw/2,y:Math.min(zd-3,fs*.8+3),'font-size':Math.min(fs*.8,zd*.45),'text-anchor':'middle','pointer-events':
            'none',fill:'#4c493d'
        },(table?'TB ':'TV ')+(i+1)));
        svg.append(g);/* marque du meuble TV libre toujours horizontale */
        if(free){
          const size=Math.min(fs*.8,z.d*.45);
          svg.append(make('text',{
            x:z.cx,y:z.cy+size*.35,'font-size':size,'text-anchor':'middle','pointer-events':'none',fill:'#4c493d'
          },'TV '+(i+1)));
        }
        continue;
      }
      svg.append(make('polygon',{
        points:G.zonePolygon(z,room).map(v=>v.join(',')).join(' '),fill:'url(#mp-hatch)',stroke:activeZone===i?
          '#df6b50':'#ab5549','stroke-width':activeZone===i?3:2,'data-zone-index':i,style:
          'touch-action:none;cursor:grab',tabindex:0,role:'button','aria-label':z.label+' — déplacer avec les flèches'
      }));
      const v=G.zonePolygon(z,room);
      svg.append(make('text',{
        x:v[0][0]+4,y:v[0][1]+fs,'font-size':fs,'pointer-events':'none'
      },'Z'+(i+1)));
      if(z.type==='door'){
        const horizontal=['top','bottom'].includes(z.wall),axis=z.wall==='bottom'?room.h:z.wall==='right'?room.w:0;
        svg.append(make('line',{
          x1:horizontal?z.offset:axis,y1:horizontal?axis:z.offset,x2:horizontal?z.offset+z.w:axis,y2:horizontal?axis:
            z.offset+z.w,stroke:'#faf7f2','stroke-width':13,'pointer-events':'none'
        }));
        svg.append(make('text',{
          x:(v[0][0]+v[2][0])/2,y:(v[0][1]+v[2][1])/2,'text-anchor':'middle','font-size':fs*.7,'pointer-events':'none'
        },SRC('door_entry')));
      }
    }
    if(pendingZone&&(pendingZone.placement==='wall'||pendingZone.placement==='band'))for(const [wall,a,b]of [['top',[0,
      0],[room.w,0]],['right',[room.w,0],[room.w,room.h]],['bottom',[0,room.h],[room.w,room.h]],['left',[0,0],[0,
      room.h]]])svg.append(make('line',{
      x1:a[0],y1:a[1],x2:b[0],y2:b[1],stroke:'#28755d','stroke-width':7,'data-placement-wall':wall,'pointer-events':
        'none'
    }));
    const usageWarnings=[...G.usageErrors(plan),...G.geometryErrors(plan)],active=pieces.find(p=>p.id===activeId);
    for(const p of pieces){
      const b=G.bounds(p),el=make('polygon',{
        points:G.polygon(p).map(v=>v.join(',')).join(' '),fill:'url(#furnic-upholstery)',stroke:usageWarnings.some(e=>
          e.includes('#'+p.id+' '))||(plan.draft&&G.geometryErrors(plan).length>0)?'#ba4437':p.id===activeId?'#df6b50':
          '#887767','stroke-width':p.id===activeId?3:1.5,'data-id':p.id,tabindex:0,role:'button','aria-label':p.label+
          ' — déplacer avec les flèches',style:'touch-action:none;cursor:grab'
      });
      svg.append(el);
      const origin=G.point(p,0,0),decor=make('g',{
        transform:`translate(${origin[0]} ${origin[1]}) rotate(${p.rot})`,'pointer-events':'none','data-symbol':p.type
      }),clip=make('clipPath',{id:'mp-clip-'+p.id});
      clip.append(make('polygon',{
        points:G.polygon({...p,x:0,y:0,rot:0}).map(v=>v.join(',')).join(' ')
      }));
      defs.append(clip);
      decor.setAttribute('clip-path','url(#mp-clip-'+p.id+')');
      for(const symbol of G.furnitureSymbols(p))decor.append(make(symbol.tag,symbol.attrs));
      svg.append(decor);
      svg.append(make('text',{
        x:(b.left+b.right)/2,y:(b.top+b.bottom)/2,'text-anchor':'middle','dominant-baseline':'middle','font-size':
          Math.min(fs*1.02,(b.right-b.left)/2),fill:'#3c443b','pointer-events':'none'
      },String(p.id)));
      for(const port of G.ports(p))svg.append(make('line',{
        x1:port.a[0],y1:port.a[1],x2:port.b[0],y2:port.b[1],stroke:active&&p.id!==active.id&&G.ports(active).some(a=>
          G.compatible(a,port))&&!G.connections(p,pieces.filter(q=>q.id!==active.id)).some(c=>c.port===port.key)?
          '#2874b5':'#406655','stroke-width':3,'pointer-events':'none'
      }));
    }
    drawDims();
    const p=pieces.find(p=>p.id===activeId);
    $('#mp-gaps').textContent=p?'Espace libre autour de #'+p.id+' : '+Object.entries(G.gap(p,plan)).map(([k,v])=>k+' '+(
      Math.floor(Math.max(0,v)*10+1e-6)/10).toFixed(1)+' cm').join(' · '):
      SRC('select_gap');
    drawGuides();
    I.apply(svg);
    positionFloating();
  }
  function render(){
    const started=performance.now();
    try{
      renderBody();
      renderFinish();
      renderPresets();
    }finally{
      root.dataset.renderMs=String(Math.round(performance.now()-started));
    }
  }
  /* Met à jour tout le panneau à partir de l'état : messages (statut, usage, exemple, placement), boutons activés ou non,
     dessin, liste des modules à ajouter, pièces posées, pièces retirées à réajouter et liste des zones. Sans plan, vide le
     dessin et les listes puis s'arrête ; actions de partage bloquées tant qu'il reste une erreur ou une zone en attente. */
  function renderBody(){
    zoneEditorUI();
    $('#mp-placement-status').hidden=$('#mp-placement-cancel').hidden=!pendingZone;
    $('#mp-placement-status').textContent=pendingZone?(pendingZone.placement==='wall'||pendingZone.placement==='band'?
      SRC('wall_pick_hint'):SRC('zone_pick_hint')):'';
    $('#mp-import-choice').hidden=!pendingImport;
    $('#mp-proposal-summary').hidden=!plan?.importSummary;
    $('#mp-proposal-summary').textContent=plan?.importSummary||'';
    $('#mp-example').hidden=!plan?.example;
    $('#mp-example').textContent=plan?.example?
      'Exemple d’aménagement — ce produit ne dispose pas encore d’une composition 2D renseignée. Dimensions et composition à confirmer avec '+
      S+'.':'';
    const tooMany=catalog.reduce((n,m)=>n+(Number(m.qty)||0),0)>100;
    $('#mp-too-many').hidden=!tooMany;
    $('#mp-too-many').textContent=tooMany?SRC('too_many_pieces'):'';
    $('#mp-warning').textContent=plan?G.usageWarnings(plan).join(' · '):'';
    $('#mp-usage').textContent=plan?G.usageErrors(plan).join(' · '):'';
    $('#mp-product-name').textContent=selected?.name||'Aucun modèle';
    $('#mp-source').textContent=catalog.length?'Plan à l’échelle · Mesures issues de la fiche du produit.':'';
    {
      const zs=zoneNotice&&notice===zoneNotice?notice:'';
      $('#mp-zone-status').textContent=zs;
      $('#mp-status').setAttribute('aria-live',zs?'off':'polite');/* une seule annonce */
    }
    $('#mp-status').textContent=notice||(!plan?.pieces.length?SRC('empty'):errors().length?errors().slice(0,
      4).join(' · '):(FREE?
      SRC('conform_free'):
      SRC('conform')));
    for(const id of ['mp-add','mp-validate','mp-visualisation','mp-save','mp-reset','mp-download','mp-share'])$('#'+
      id).disabled=loading||validationBusy||!plan;
    $('#mp-zone-cancel').hidden=!pendingZone&&editingZone===null;
    $('#mp-download').disabled=$('#mp-share').disabled=$('#mp-validate').disabled=$('#mp-visualisation').disabled=
      loading||validationBusy||!plan?.pieces.length||errors().length>0||!!pendingZone;
    freeActions();
    if(!plan){
      $('#mp-floating').hidden=true;
      $('#mp-undo').disabled=$('#mp-redo').disabled=true;
      svg.replaceChildren();
      $('#mp-pieces').replaceChildren();
      $('#mp-removed').replaceChildren();
      translate();
      return;
    }
    $('#mp-w').value=plan.room.w;
    $('#mp-h').value=plan.room.h;
    draw();
    const select=$('#mp-module'),previousRef=select.value;
    select.replaceChildren();
    for(const m of catalog.filter(m=>m.available!==false)){
      const option=document.createElement('option');
      option.value=m.ref;
      option.textContent=m.label+(m.seats?' — '+m.seats+' place(s)':'');
      select.append(option);
    }
    if(catalog.some(m=>m.ref===previousRef&&m.available!==false))select.value=previousRef;
    selectionUI();
    const list=$('#mp-pieces');
    list.replaceChildren();
    for(const p of plan.pieces){
      const button=document.createElement('button');
      button.type='button';
      button.className='mp-piece-summary';
      button.dir='auto';
      button.textContent='#'+p.id+' '+p.label+' — '+p.w+' × '+p.d+' cm';
      button.onclick=()=>{
        activeZone=null;
        showFloating=true;
        floatingDimensions=true;
        $('#mp-zones-panel').open=false;
        activeId=p.id;
        draw();
        selectionUI();
      };
      list.append(button);
    }
    const removed=$('#mp-removed');
    removed.replaceChildren();
    if(plan.removed?.length){
      const title=document.createElement('strong');
      title.textContent=SRC('removed');
      removed.append(title);
      for(const ref of new Set(plan.removed.map(p=>p.ref))){
        const m=catalog.find(m=>m.ref===ref);
        if(!m)continue;
        const b=document.createElement('button');
        b.type='button';
        b.textContent='Réajouter '+m.label;
        b.disabled=m.available===false||plan.pieces.filter(p=>p.ref===ref).length>=m.max;
        b.onclick=()=>add(ref);
        removed.append(b);
      }
    }
    const zones=$('#mp-zones');
    zones.replaceChildren();
    /* Une ligne par zone (z, rang i) : libellé « Zi » et mesures selon le type ; bouton « Modifier » qui recharge le
       formulaire de zone (porte, obstacle, passage, cloison, pan coupé, meuble TV mural ou libre) et bouton de retrait. */
    plan.zones.forEach((z,i)=>{
      const row=document.createElement('p');
      row.textContent='Z'+(i+1)+' '+z.label+' — '+(
        z.type==='partition'?`départ (${z.x}, ${z.y}), ${z.length} cm, angle ${z.angle}°, épaisseur ${z.thickness} cm`:
        z.type==='cut'?`${({
        tl:SRC('corner_name_tl'),tr:SRC('corner_name_tr'),bl:SRC('corner_name_bl'),br:SRC('corner_name_br')
      })[z.corner]}, ${z.a} × ${z.b} cm, angle ${G.cutAngle(z.a,z.b)}°`:z.type==='tv'&&
        z.wall===undefined?`${z.w} × ${z.d} cm, centre (${Math.round(z.cx*10)/10}, ${Math.round(z.cy*10)/10}), rotation ${Math.round(z.rot*10)/10}°`:
        ['door','tv'].includes(z.type)?`${({
        top:SRC('wall_top'),right:SRC('wall_right'),bottom:SRC('wall_bottom'),left:SRC('wall_left')
      })[z.wall]}, départ ${z.offset} cm, largeur ${z.w}, ${z.type==='tv'?'profondeur '+z.d:'dégagement '+z.clearance} cm`:`${z.w} × ${z.d} cm, position ${z.x}, ${z.y}`);
      if(['door','obstacle','passage'].includes(z.type)){
        const edit=document.createElement('button');
        edit.type='button';
        edit.textContent='Modifier';
        edit.onclick=()=>selectZone(i);
        row.append(edit);
      }
      if(z.type==='partition'){
        const edit=document.createElement('button');
        edit.type='button';
        edit.textContent='Modifier';
        edit.onclick=()=>{
          $('#mp-zone-type').value='partition';
          $('#mp-zone-type').onchange();
          editingZone=i;
          $('#mp-zw').value=z.length;
          $('#mp-zd').value=z.thickness;
          $('#mp-part-angle').value=z.angle;
          $('#mp-zone-x').value=z.x;
          $('#mp-zone-y').value=z.y;
          $('#mp-zone-label').value=z.label;
          translate();
        };
        row.append(edit);
      }
      if(z.type==='cut'){
        const edit=document.createElement('button');
        edit.type='button';
        edit.textContent='Modifier';
        edit.onclick=()=>{
          $('#mp-zone-type').value='cut';
          $('#mp-zone-type').onchange();
          editingZone=i;
          $('#mp-cut-corner').value=z.corner;
          $('#mp-zw').value=z.a;
          $('#mp-zd').value=z.b;
          $('#mp-zone-label').value=z.label;
          $('#mp-zone-add').textContent=SRC('apply');
          cutGuide();
          translate();
        };
        row.append(edit);
      }
      if(z.type==='tv'){
        const edit=document.createElement('button');
        edit.type='button';
        edit.textContent='Modifier';
        edit.onclick=z.wall===undefined?()=>selectStudioZone(i):()=>{
          editingZone=i;
          $('#mp-zone-type').value='tv';
          $('#mp-zone-type').onchange();
          editingZone=i;
          $('#mp-wall').value=z.wall;
          $('#mp-offset').value=z.offset;
          $('#mp-zw').value=z.w;
          $('#mp-zd').value=z.d;
          $('#mp-zone-label').value=z.label;
          $('#mp-zone-add').textContent=SRC('apply');
          translate();
        };
        row.append(edit);
      }
      const b=document.createElement('button');
      b.type='button';
      b.textContent=SRC('remove');
      b.onclick=()=>{
        editingZone=null;
        activeZone=null;
        showFloating=false;
        change(()=>plan.zones.splice(i,1));
      };
      row.append(b);
      zones.append(row);
    });
    translate();
  }
  /* Ajoute au plan une pièce du module « ref » (max, 100 pièces, 2 angles au plus) ; « source » impose taille, rotation et
     position. Sinon reprend la dernière place de la pièce retirée, puis un raccord compatible libre, puis la première place
     libre (pas de 5 cm) ; aucune place valide → message, rien n'est ajouté. Succès : historique, sélection, sauvegarde. */
  function add(ref,source=null){
    if(!plan)return;
    const m=catalog.find(m=>m.ref===ref);
    if(!m||m.available===false||plan.pieces.length>=100||plan.pieces.filter(p=>p.ref===ref).length>=m.max)return;
    if(m.type==='corner'&&plan.pieces.filter(p=>p.type==='corner').length>=2){
      notice=SRC('corners_max');
      render();
      return;
    }
    const oldIndex=(plan.removed||[]).map(p=>p.ref).lastIndexOf(ref),old=plan.removed?.[oldIndex];
    const p={
      ...m,id:Math.max(0,...plan.pieces.map(p=>p.id))+1,rot:m.rotation||0,x:0,y:0
    };
    if(source){
      Object.assign(p,{w:source.w,d:source.d,rot:source.rot,x:source.x,y:source.y});
    }else if(old&&[old.w,old.d,old.x,old.y].every(Number.isFinite)&&[0,90,180,270].includes(old.rot)){
      p.w=m.width_edit&&old.w>=(m.w_min??1)&&old.w<=(m.w_max??500)?old.w:m.w;
      p.d=m.depth_edit&&old.d>=(m.d_min??1)&&old.d<=(m.d_max??500)?old.d:m.d;
      p.x=old.x;
      p.y=old.y;
      p.rot=old.rot;
    }
    /* 2.3.2 : recherche bornée à 1,5 s, contrôlée avant chaque place essayée (raccords puis grille) : au-delà, un message
       propre au délai (une place peut exister) plutôt qu'une page figée. Si le plan est déjà sans erreur, seules les
       voisines de la place essayée sont contrôlées (même verdict, voir G.placeChecker). Plan déjà en erreur, pièce
       impossible en elle-même ou plus grande que la pièce dans les deux sens : aucune place ne peut convenir, refus
       immédiat (même message qu'avant). */
    const deadline=Date.now()+1500;
    let stopped=false;
    const late=()=>stopped||(stopped=Date.now()>=deadline);
    const room=plan.room,inRoom=(a,b)=>a<=room.w+.01&&b<=room.h+.01;
    const possible=!(p.shape==='bevel'&&(p.w<=p.cut_x||p.d<=p.cut_y))&&p.join<=p.d&&(inRoom(p.w,p.d)||inRoom(p.d,p.w))&&
      !G.geometryErrors(plan).length;
    const checker=possible&&!late()?G.placeChecker(plan):null;
    const fits=()=>!!checker&&checker.piece(p);
    let found=possible&&!source&&!!old&&!late()&&fits();
// Prefer an available compatible connector, without moving the existing furniture.
    if(possible&&!found)for(const rot of (source?[source.rot]:[...new Set([m.rotation||0,0,90,180,270])])){
      p.rot=rot;
      p.x=0;
      p.y=0;
      for(const q of plan.pieces){
        if(late())break;
        const busy=G.connections(q,plan.pieces).map(c=>c.port);
        for(const a of G.ports(p))for(const b of G.ports(q)){
          if(late())break;
          if(busy.includes(b.key)||!G.compatible(a,b))continue;
          const candidate={...p,x:p.x+b.mid[0]-a.mid[0],y:p.y+b.mid[1]-a.mid[1]};
          const previous={...p};
          Object.assign(p,candidate);
          if(fits()){
            found=true;
            break;
          }
          Object.assign(p,previous);
        }
        if(found||stopped)break;
      }
      if(found||stopped)break;
    }
    if(possible&&!found&&!stopped){
      p.rot=source?source.rot:m.rotation||0;
      const width=p.rot%180?p.d:p.w,depth=p.rot%180?p.w:p.d;
      for(let y=0;y<=plan.room.h-depth&&!found&&!stopped;y+=5)for(let x=0;x<=plan.room.w-width&&!late();x+=5){
        p.x=x;
        p.y=y;
        if(fits()){
          found=true;
          break;
        }
      }
    }
    if(!found){
      notice=SRC(stopped&&possible?'search_timeout':'free_fail');
      render();
      return;
    }
    const before=clone(plan);
    plan.pieces.push(p);
    if(oldIndex>=0&&!source)plan.removed.splice(oldIndex,1);
    activeZone=null;
    activeId=p.id;
    remember(before);
    notice=p.standalone?SRC('added'):
      SRC('module_added');
    render();
    save();
  }
  function removePiece(id){
    change(()=>{
      const p=plan.pieces.find(p=>p.id===id);
      if(!p)return;
      (plan.removed||=[]).push(clone(p));
      plan.removed=plan.removed.slice(-100);
      plan.pieces=plan.pieces.filter(p=>p.id!==id);
      if(activeId===id)activeId=plan.pieces[0]?.id||null;
    },{draft:!!plan?.draft});
  }
  function rotatePiece(delta,id=activeId){
    const p=plan?.pieces.find(p=>p.id===id);
    if(!p)return;
    if(p.custom_shape){
      activeId=p.id;
      applyShape(delta<0?'back':'turn');
      return;
    }/* 1.10.0-rc1 : la forme tourne en bloc */
    activeId=p.id;
    change(()=>{
      Object.assign(p,G.rotateCentered(p,delta));
    },{draft:true});
  }
  function selectedItem(){
    if(activeZone!==null){
      const z=plan?.zones[activeZone];
      return z&&['table','tv'].includes(z.type)?{
        ...z,id:(z.type==='tv'?'TV ':'TB ')+(activeZone+1),width_edit:true,depth_edit:z.type==='tv'||z.shape!=='round',
          w_min:1,w_max:z.type==='tv'?1200:500,d_min:1,d_max:z.type==='tv'?1200:500
      }:null;
    }
    return plan?.pieces.find(p=>p.id===activeId);
  }
  function selectionUI(){
    zoneEditorUI();
    const p=selectedItem();
    $('#mp-undo').disabled=loading||validationBusy||!undoStack.length;
    $('#mp-redo').disabled=loading||validationBusy||!redoStack.length;
    const bs=plan?.pieces.map(G.bounds)||[];
    $('#mp-envelope').textContent=bs.length?'Encombrement total : '+(Math.max(...bs.map(b=>b.right))-Math.min(...bs.map(
      b=>b.left))).toFixed(1)+' × '+(Math.max(...bs.map(b=>b.bottom))-Math.min(...bs.map(b=>b.top))).toFixed(1)+' cm':
      '';/* 1.9.0 : surface de la pièce rectangulaire (avant coins coupés et cloisons) */
    $('#mp-area').textContent=plan?'Surface de la pièce : '+(plan.room.w*plan.room.h/10000).toFixed(2)+' m²'+
      ' · Surface libre : '+G.freeAreaM2(plan)+' m²':'';
    if(!p){
      $('#mp-floating').hidden=true;
      return;
    }
    const select=$('#mp-replacement'),prev=select.value;
    select.replaceChildren();
    const options=activeZone===null&&p.replacement_family?catalog.filter(m=>m.ref!==p.ref&&m.ready&&
      m.available!==false&&m.replacement_family===p.replacement_family&&plan.pieces.filter(q=>
      q.ref===m.ref).length<m.max):[];
    for(const m of options){
      const o=document.createElement('option');
      o.value=m.ref;
      o.textContent=m.label+' — '+m.w+' × '+m.d+' cm';
      select.append(o);
    }
    if(options.some(m=>m.ref===prev))select.value=prev;
    $('#mp-float-replacement').hidden=!options.length;
    $('#mp-replace').disabled=loading||validationBusy||!options.length;
    floatingUI(p);
  }
  function dismissFloating(refocus=false){
    const target=activeZone!==null?'[data-zone-index="'+activeZone+'"]':'[data-id="'+activeId+'"]';
    showFloating=false;
    floatingDimensions=true;
    activeId=null;
    activeZone=null;
    $('#mp-floating').hidden=true;
    $('#mp-float-fields').hidden=true;
    $('#mp-float-measures').setAttribute('aria-expanded','false');
    $('#mp-float-replacement').open=false;
    $('#mp-float-position').open=false;
    if(refocus)svg.querySelector(target)?.focus();
    draw();
  }
  $('#mp-float-close').onclick=()=>dismissFloating(true);
  function positionFloating(){
    const panel=$('#mp-floating'),p=selectedItem();
    panel.hidden=!showFloating||!p||!!drag||loading||pendingZone!==null||$('#mp-zones-panel').open;
    studio?.sync(plan,p,selectStudioZone,loading||validationBusy);
  }
  function floatingUI(p){
    $('#mp-floating-title').textContent='#'+p.id+' — '+p.label;
    $('#mp-floating-size').textContent=p.w+' × '+p.d+' cm · '+(p.custom_shape?SRC('shape_group'):p.width_edit||
      p.depth_edit?SRC('custom_short'):SRC('fixed_short'));
    $('#mp-float-position').hidden=p.type==='tv';
    $('#mp-float-w').parentElement.firstChild.textContent=p.type==='table'&&p.shape==='round'?SRC('diameter'):
      SRC('length');
    $('#mp-float-fields').hidden=!floatingDimensions;
    $('#mp-float-measures').setAttribute('aria-expanded',String(floatingDimensions));
    $('#mp-float-draft').hidden=!plan.draft;
    for(const k of ['w','d']){
      const input=$('#mp-float-'+k);
      input.value=p[k];
      input.min=String(p[k+'_min']??1);
      input.max=String(p[k+'_max']??500);
      input.disabled=loading||validationBusy||!!p.custom_shape||!(k==='w'?p.width_edit:p.depth_edit);
      input.parentElement.hidden=!!p.ref&&!(k==='w'?p.width_edit:p.depth_edit);
    }
    for(const [id,t] of [['#mp-float-left',p.type==='tv'?'↶ 15°':SRC('rot_left')],['#mp-float-right',p.type==='tv'?'↷ 15°':
      SRC('rot_right')]]){
      const b=$(id),n=[...b.childNodes].find(x=>x.nodeType===3&&x.data.trim());
      if(n)n.data=t;
      else b.append(t);
    }/* icône du bouton gardée */
    $('#mp-float-limits').textContent=p.type==='tv'?
      SRC('tv_free_hint'):p.type==='table'?(p.shape==='round'?
      SRC('table_round_limits'):SRC('table_limits')):p.custom_shape?
      SRC('shape_piece'):p.width_edit||p.depth_edit?(p.width_edit?
      'Longueur : '+p.w_min+'–'+p.w_max+' cm.':'Longueur fixe.')+' '+(p.depth_edit?'Profondeur : '+p.d_min+'–'+p.d_max+
      ' cm.':'Profondeur fixe.'):'Dimensions du modèle : '+p.w+' × '+p.d+' cm (fixes).';
    for(const k of ['x','y'])$('#mp-float-'+k).value=Number.isFinite(p[k])?p[k]:0;
    $('#mp-float-duplicate').disabled=loading||validationBusy||(activeZone!==null?(p.type==='tv'||
      plan.zones.length>=30):p.type==='tv'||p.available===false||plan.pieces.filter(q=>q.ref===p.ref).length>=p.max);
    for(const id of ['mp-float-left','mp-float-right','mp-float-remove','mp-float-measures'])$('#'+id).disabled=
      loading||validationBusy||(p.type==='tv'&&p.wall!==undefined&&['mp-float-left','mp-float-right'].includes(id));
    positionFloating();
    translate();
  }
  function rotateSelected(delta){
    if(activeZone===null)return rotatePiece(delta);
    const z=plan.zones[activeZone];/* rc93 : meuble TV tourné de 15° autour de son centre */
    if(z?.type==='tv'){
      const tvTurn=Math.sign(delta)*15;
      change(()=>{
        Object.assign(z,G.tvFromWall(z,plan.room));
        delete z.wall;
        delete z.offset;
        z.rot=Math.round(((((z.rot+tvTurn)%360)+360)%360)*1e6)/1e6;
      });
      return;
    }
    if(z?.type==='table')change(()=>Object.assign(z,G.rotateCentered(z,delta)));
  }
  function duplicateSelected(){
    if(activeZone===null){
      const p=selectedItem();
      if(p)add(p.ref,p);
      return;
    }
    const z=plan.zones[activeZone];
    if(z?.type!=='table'||plan.zones.length>=30)return;
    let candidate=null;
    /* 2.3.2 : même règle que add() — plan sans erreur : contrôle de la copie avec ses seules voisines ;
       recherche bornée dans le temps. Une copie qui déborde de la pièce est refusée sans contrôle (toujours une erreur) :
       le délai ne peut plus être atteint après le dernier essai utile. */
    const deadline=Date.now()+1500;
    let stopped=false;
    const late=()=>stopped||(stopped=Date.now()>=deadline);
    const baseOk=!G.geometryErrors(plan).length,checker=baseOk&&!late()?G.placeChecker(plan):null;
    const v=G.zonePolygon({...z,x:0,y:0},plan.room),xs=v.map(q=>q[0]),ys=v.map(q=>q[1]);
    const out=(x,y)=>Math.min(...xs)+x<-.01||Math.max(...xs)+x>plan.room.w+.01||Math.min(...ys)+y<-.01||Math.max(...ys)+y>
      plan.room.h+.01;
    for(let y=0;baseOk&&y<=plan.room.h&&!candidate&&!stopped;y+=5)for(let x=0;x<=plan.room.w;x+=5){
      if(out(x,y))continue;
      if(late())break;
      const copy={...z,x,y};
      if(checker.zone(copy)){
        candidate=copy;
        break;
      }
    }
    if(!candidate){
      notice=SRC(stopped&&baseOk?'search_timeout':'free_element_fail');
      render();
      return;
    }
    change(()=>{
      plan.zones.push(candidate);
      activeZone=plan.zones.length-1;
    });
  }
  $('#mp-float-left').onclick=()=>rotateSelected(-90);
  $('#mp-float-right').onclick=()=>rotateSelected(90);
  $('#mp-float-remove').onclick=()=>{
    if(activeZone===null)removePiece(activeId);
    else change(()=>{
      plan.zones.splice(activeZone,1);
      activeZone=null;
      showFloating=false;
    });
  };
  $('#mp-float-duplicate').onclick=duplicateSelected;
  $('#mp-float-measures').onclick=()=>{
    floatingDimensions=!floatingDimensions;
    selectionUI();
  };
  /* Largeur (k = « w ») ou profondeur (« d ») saisie dans la barre flottante pour l'élément sélectionné. Zone : mesure
     contrôlée, meuble TV recalé dans la pièce (message si déplacé), table ronde gardée ronde. Pièce : G.resize ; refus →
     « Modification annulée » avec la raison, rien n'est changé. */
  for(const k of ['w','d'])$('#mp-float-'+k).onchange=()=>{
    const p=selectedItem();
    if(!p)return;
    const value=Number($('#mp-float-'+k).value);
    if(activeZone!==null){
      if(!Number.isFinite(value)||value<1||value>(p.type==='tv'?1200:500)){
        notice=SRC('invalid_measure');
        render();
        return;
      }
      const z0=plan.zones[activeZone];
      if(z0.type==='tv'&&
        z0.wall===undefined){/* rc93 : profondeur dos gardé, largeur glissée le long du mur si besoin */
        const r=G.fitTv(plan,activeZone,k,value);
        if(r.error){
          notice='Modification annulée : '+r.error;
          render();
          return;
        }
        change(()=>{
          plan.zones[activeZone]=r.zone;
        });
        if(r.moved&&!notice){
          notice='{zone} : position ajustée pour tenir dans la pièce.'.replace('{zone}',()=>r.zone.label);
          render();
        }
        return;
      }
      if(z0.type==='tv'){
        const r=G.fitZone(plan,activeZone,{...z0,[k]:value},k);
        if(r.error){
          notice='Modification annulée : '+r.error;
          render();
          return;
        }
        change(()=>{
          plan.zones[activeZone]=r.zone;
        });
        if(r.moved&&!notice){
          notice='{zone} : position ajustée pour tenir dans la pièce.'.replace('{zone}',()=>r.zone.label);
          render();
        }
        return;
      }
      change(()=>{
        const z=plan.zones[activeZone];
        z[k]=value;
        if(z.shape==='round')z.d=z.w;
      });
      return;
    }
    const result=G.resize(plan,p.id,k,value,!!plan.draft&&p.type==='seat');
    if(result.error){
      notice='Modification annulée : '+result.error;
      render();
      return;
    }
    change(()=>{
      plan.pieces=result.pieces;
    },{draft:!!plan.draft&&p.type==='seat'});
  };
  for(const k of ['x','y'])$('#mp-float-'+k).onchange=()=>{
    const p=selectedItem(),v=Number($('#mp-float-'+k).value);
    if(!p||!Number.isFinite(v)||v<0||v>1200){
      render();
      return;
    }
    change(()=>{
      if(activeZone!==null)plan.zones[activeZone][k]=v;
      else{
        const target=plan.pieces.find(q=>q.id===activeId);
        target[k]=v;
        Object.assign(target,G.snap(target,plan));
      }
    },{draft:!!plan.draft&&activeZone===null});
  };
  window.addEventListener('resize',positionFloating);
  $('#mp-zones-panel').addEventListener('toggle',()=>{
    positionFloating();
    zoneEditorUI();
  });
  function replacePiece(){
    const p=plan?.pieces.find(p=>p.id===activeId),m=catalog.find(m=>m.ref===$('#mp-replacement').value);
    if(!p||!m||!m.ready||m.available===false||!p.replacement_family||m.replacement_family!==p.replacement_family||
      plan.pieces.filter(q=>q.ref===m.ref).length>=m.max)return;
    const candidate={...m,id:p.id,w:m.w,d:m.d,x:p.x,y:p.y,rot:p.rot};
    const next={...plan,pieces:plan.pieces.map(q=>q.id===p.id?candidate:q)};
    if(G.geometryErrors(next).length){
      notice=SRC('replace_fail');
      render();
      return;
    }
// Every previous neighbor must remain connected; do not detach modular furniture silently.
    for(const edge of G.connections(p,plan.pieces))if(!G.connections(candidate,next.pieces).some(c=>c.id===edge.id)){
      notice=SRC('replace_links');
      render();
      return;
    }
    if(candidate.type==='corner'&&next.pieces.filter(q=>q.type==='corner').length>2){
      notice=SRC('corners_max');
      render();
      return;
    }
    change(()=>{
      (plan.removed||=[]).push(clone(p));
      plan.pieces=next.pieces;
      plan.removed=plan.removed.slice(-100);
    });
  }
  function travel(from,to){
    if(!plan||loading||validationBusy||!from.length)return;
    to.push(clone(plan));
    plan=from.pop();
    activeId=plan.pieces.some(p=>p.id===activeId)?activeId:plan.pieces[0]?.id||null;
    activeZone=null;
    notice='';
    editingZone=null;
    pendingZone=null;
    render();
    save();
  }
  $('#mp-undo').onclick=()=>travel(undoStack,redoStack);
  $('#mp-redo').onclick=()=>travel(redoStack,undoStack);
  $('#mp-replace').onclick=replacePiece;
  $('#mp-add').onclick=()=>add($('#mp-module').value);
  for(const [id,k]of [['mp-w','w'],['mp-h','h']])$('#'+id).onchange=()=>{
    const v=Number($('#'+id).value);
    if(Number.isFinite(v)&&v>=150&&v<=1200)change(()=>plan.room[k]=v);
    else render();
  };
  $('#mp-save').onclick=save;
  $('#mp-reset').onclick=function resetPlan(ev){
    if(!(ev&&ev.furnicConfirmed)){
      askInline(I.text(SRC('reset_confirm')),()=>resetPlan({furnicConfirmed:
        true}));
      return;
    }/* 1.9.0-rc5 : confirmation dans la page */
    if(standardPlan)change(()=>{
      plan=clone(standardPlan);
      activeZone=null;
      activeId=plan.pieces[0]?.id||null;
    });
  };
  const coords=e=>{
    const p=svg.createSVGPoint();
    p.x=e.clientX;
    p.y=e.clientY;
    return p.matrixTransform(svg.getScreenCTM().inverse());
  };
  /* Appui sur le dessin : pose la zone en attente au point touché ; sinon sélectionne la pièce ou la zone visée (barre
     flottante pour pièces, tables et meubles TV) et prépare le glissement (« drag » : état d'avant, décalage du pointeur).
     Ignoré pendant une vérification ou sans plan. */
  svg.addEventListener('pointerdown',e=>{
    if(validationBusy||!plan)return;
    const pt=coords(e);
    if(pendingZone){
      placePending(pt);
      return;
    }
    const zi=e.target.getAttribute('data-zone-index');
    const zone=zi!==null?plan.zones[Number(zi)]:null;
    const p=zone||plan.pieces.find(p=>p.id===Number(e.target.getAttribute('data-id')));
    if(!p){
      return;
    }
    floatingDimensions=true;
    if(zone&&['table','tv'].includes(zone.type)){
      activeZone=Number(zi);
      activeId=null;
      showFloating=true;
      $('#mp-zones-panel').open=false;
    }else if(zone){
      activeZone=Number(zi);
      activeId=null;
      showFloating=false;
      $('#mp-zones-panel').open=false;
    }
    if(!zone){
      activeZone=null;
      showFloating=true;
      floatingDimensions=true;
      $('#mp-zones-panel').open=false;
      activeId=p.id;
    }
    drag={
      p,zone:!!zone,band:zone?wallBand(zone):null,before:clone(p),planBefore:clone(plan),dx:pt.x-(zone?.type==='tv'&&
        zone.wall===undefined?p.cx:['tv','door'].includes(zone?.type)?(G.zonePolygon(p,plan.room)[0][0]):p.x),dy:pt.y-(
        zone?.type==='tv'&&zone.wall===undefined?p.cy:['tv','door'].includes(zone?.type)?(G.zonePolygon(p,plan.room)[0][
        1]):p.y)
    };
    svg.setPointerCapture(e.pointerId);
    draw();
    selectionUI();
  });
  svg.addEventListener('pointermove',e=>{
    if(!drag)return;
    const pt=coords(e);
    if(drag.band){
      const depth=['top','bottom'].includes(drag.band)?drag.before.d:drag.before.w;
      Object.assign(drag.p,bandZone(drag.p,nearestWall(pt),depth));
    }else if(drag.zone&&drag.p.type==='tv'&&drag.p.wall===undefined){/* rc93 */
      const free={
        ...drag.p,cx:Math.round((pt.x-drag.dx)*10)/10,cy:Math.round((pt.y-drag.dy)*10)/10
      },idx=plan.zones.indexOf(drag.p),prior=drag.prior||(drag.prior=new Set(G.geometryErrors(drag.planBefore))),s=
        G.snapTv(plan,idx,free,c=>!G.geometryErrors({
        ...plan,zones:plan.zones.map((v,j)=>j===idx?{...v,cx:c.cx,cy:c.cy,rot:c.rot}:v)
      }).some(e=>!prior.has(e)));
      Object.assign(drag.p,s?{cx:s.cx,cy:s.cy,rot:s.rot}:{cx:free.cx,cy:free.cy});
      drag.on=s?s.on:'';
    }else if(drag.zone&&['tv','door'].includes(drag.p.type)){
      const horizontal=['top','bottom'].includes(drag.p.wall);
      drag.p.offset=Math.round((horizontal?pt.x-drag.dx:pt.y-drag.dy)*10)/10;
      if(drag.p.type==='door')drag.p.offset=Math.max(0,Math.min((horizontal?plan.room.w:plan.room.h)-drag.p.w,
        drag.p.offset));
    }else {
      const nx=Math.round((pt.x-drag.dx)*10)/10,ny=Math.round((pt.y-drag.dy)*10)/10;
      if(drag.p.custom_shape){/* 1.10.0-rc1 : forme sur mesure déplacée en bloc */
        const dx=nx-drag.p.x,dy=ny-drag.p.y;
        for(const q of plan.pieces)if(q.custom_shape){
          q.x=Math.round((q.x+dx)*10)/10;
          q.y=Math.round((q.y+dy)*10)/10;
        }
      }else{
        drag.p.x=nx;
        drag.p.y=ny;
      }
    }
    draw();
  });
  function shapeBack(p,before,planBefore){
    Object.assign(p,before);
    if(p.custom_shape)for(const q of plan.pieces)if(q.custom_shape){
      const o=planBefore.pieces.find(v=>v.id===q.id);
      if(o){
        q.x=o.x;
        q.y=o.y;
      }
    }
  }/* 1.10.0-rc1 : la forme revient en bloc */
  function drop(cancel=false){
    if(!drag)return;
    const {p,before,zone,planBefore,on}=drag;
    drag=null;
    if(cancel)shapeBack(p,before,planBefore);
    else {
      if(!zone&&!p.custom_shape)Object.assign(p,G.snap(p,plan));
      const fail=G.geometryErrors(plan),prior=new Set(G.geometryErrors(planBefore));
      if(fail.some(e=>!prior.has(e))&&!(planBefore.draft&&!zone)){
        shapeBack(p,before,planBefore);
        notice=SRC('collision_rollback');
      }else {
        plan.draft=!!fail.length;
        remember(planBefore);
        notice=fail.length?'Placement provisoire : '+fail[0]+'. Corrigez avant de valider.':p.type==='tv'&&
          p.wall===undefined?((s=>!!s&&Math.abs(s.cx-p.cx)<1e-6&&Math.abs(s.cy-p.cy)<1e-6&&Math.abs(s.rot-p.rot)<1e-6)(
          G.snapTv(plan,plan.zones.indexOf(p),p))?SRC('tv_snapped'):
          SRC('tv_free')):'';
      }
    }
    render();
    save();
  }
  svg.addEventListener('pointerup',()=>drop());
  svg.addEventListener('pointercancel',()=>drop(true));
  svg.addEventListener('lostpointercapture',()=>{
    if(drag)drop(true);
  });
  /* Clavier sur le dessin : Entrée ou Espace sélectionne la pièce ou la zone ciblée ; les flèches la déplacent de 1 cm
     (10 cm avec Maj), bande de passage changée de mur, forme sur mesure déplacée en bloc, pièce recalée ; le focus reste
     sur l'élément déplacé. */
  svg.addEventListener('keydown',e=>{
    if((e.key==='Enter'||e.key===' ')&&plan){
      const zoneIndex=e.target.getAttribute('data-zone-index'),pieceId=e.target.getAttribute('data-id');
      if(zoneIndex!==null){
        e.preventDefault();
        selectStudioZone(Number(zoneIndex));
        return;
      }
      if(pieceId!==null){
        e.preventDefault();
        activeId=Number(pieceId);
        activeZone=null;
        showFloating=true;
        floatingDimensions=true;
        draw();
        selectionUI();
        return;
      }
    }
    const moves={
      ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]
    };
    if(!moves[e.key]||!plan)return;
    const zi=e.target.getAttribute('data-zone-index'),zone=zi!==null?plan.zones[Number(zi)]:null;
    const p=zone||plan.pieces.find(p=>p.id===Number(e.target.getAttribute('data-id')));
    if(!p)return;
    e.preventDefault();
    change(()=>{
      const band=zone?wallBand(zone):null;
      if(band){
        Object.assign(p,bandZone(p,{
          ArrowUp:'top',ArrowRight:'right',ArrowDown:'bottom',ArrowLeft:'left'
        }[e.key],['top','bottom'].includes(band)?p.d:p.w));
      }else if(zone?.type==='tv'&&zone.wall===undefined){
        p.cx+=moves[e.key][0]*(e.shiftKey?10:1);
        p.cy+=moves[e.key][1]*(e.shiftKey?10:1);
      }else if(['tv','door'].includes(zone?.type)){
        p.offset+=moves[e.key][['top','bottom'].includes(p.wall)?0:1]*(e.shiftKey?10:1);
      }else {
        for(const q of p.custom_shape?plan.pieces.filter(q=>q.custom_shape):[p]){
          q.x+=moves[e.key][0]*(e.shiftKey?10:1);
          q.y+=moves[e.key][1]*(e.shiftKey?10:1);
        }
      }
      if(!zone&&!p.custom_shape)Object.assign(p,G.snap(p,plan,2));
    },{draft:!!plan.draft&&!zone});
    svg.querySelector(zone?'[data-zone-index="'+zi+'"]':'[data-id="'+p.id+'"]')?.focus();
  });
  function wallBand(z){
    if(z.type!=='passage')return null;
    const r=plan.room,near=(a,b)=>Math.abs(a-b)<.01;
    if(near(z.w,r.w)&&near(z.x,0)){
      if(near(z.y,0))return 'top';
      if(near(z.y+z.d,r.h))return 'bottom';
    }
    if(near(z.d,r.h)&&near(z.y,0)){
      if(near(z.x,0))return 'left';
      if(near(z.x+z.w,r.w))return 'right';
    }
    return null;
  }
  function nearestWall(pt){
    return [['top',Math.abs(pt.y)],['right',Math.abs(plan.room.w-pt.x)],['bottom',Math.abs(plan.room.h-pt.y)],['left',
      Math.abs(pt.x)]].sort((a,b)=>a[1]-b[1])[0][0];
  }
  function bandZone(z,wall,depth){
    return {
      type:'passage',label:z.label,x:wall==='right'?plan.room.w-depth:0,y:wall==='bottom'?plan.room.h-depth:0,w:['top',
        'bottom'].includes(wall)?plan.room.w:depth,d:['top','bottom'].includes(wall)?depth:plan.room.h
    };
  }
  function cancelPlacement(){
    pendingZone=null;
    editingZone=null;
    notice='';
    render();
  }
  function selectStudioZone(i){
    if(['table','tv'].includes(plan?.zones[i]?.type)){
      if(loading||validationBusy)return;
      pendingZone=null;
      editingZone=null;
      activeZone=i;
      activeId=null;
      showFloating=true;
      $('#mp-zones-panel').open=false;
      draw();
      selectionUI();
    }else selectZone(i);
  }
  function selectZone(i){
    if(loading||validationBusy)return;
    pendingZone=null;
    editingZone=null;
    activeZone=i;
    activeId=null;
    showFloating=false;
    $('#mp-edit-advanced').open=false;
    $('#mp-zones-panel').open=false;
    draw();
    selectionUI();
    translate();
  }
  function zoneEditorUI(){
    const z=activeZone!==null?plan?.zones[activeZone]:null,show=z&&['door','obstacle','passage'].includes(z.type)&&
      !pendingZone&&!drag&&!loading&&!$('#mp-zones-panel').open;
    $('#mp-zone-editor').hidden=!show;
    if(!show)return;
    const band=wallBand(z),door=z.type==='door';
    $('#mp-zone-editor-title').textContent='Z'+(activeZone+1)+' — '+z.label;
    $('#mp-edit-label').value=z.label;
    $('#mp-edit-w').value=z.w;
    $('#mp-edit-d').value=door?z.clearance:band?(['top','bottom'].includes(band)?z.d:z.w):z.d;
    $('#mp-edit-width-label').hidden=!!band;
    $('#mp-edit-depth-label').firstChild.textContent=door?SRC('clearance'):band?SRC('passage_width'):
      SRC('depth');
    $('#mp-edit-wall-label').hidden=!(door||band);
    $('#mp-edit-offset-label').hidden=!door;
    $('#mp-edit-x-label').hidden=$('#mp-edit-y-label').hidden=door||!!band;
    $('#mp-edit-wall').value=door?z.wall:band||'top';
    $('#mp-edit-offset').value=z.offset||0;
    $('#mp-edit-x').value=z.x||0;
    $('#mp-edit-y').value=z.y||0;
    for(const el of $('#mp-zone-editor').querySelectorAll('button,input,select'))el.disabled=validationBusy;
  }
  /* Pose la zone en attente (pendingZone) au point pt : mur le plus proche ou forcedWall pour portes, meubles TV muraux et
     bandes ; position arrondie à 10 cm sauf si « exact ». Ajoute la zone ou remplace celle en cours de modification.
     Position invalide ou collision → message et false ; succès → true (portes, obstacles, passages restent sélectionnés). */
  function placePending(pt,forcedWall=null,exact=false){
    if(!pendingZone||!plan||loading||validationBusy)return;
    const pending=pendingZone,index=editingZone;
    let z={...pending};
    delete z.placement;
    const wall=forcedWall||nearestWall(pt);
    if(pending.placement==='band'){
      z=bandZone(z,wall,pending.d);
    }else if(pending.placement==='wall'){
      const horizontal=['top','bottom'].includes(wall),length=horizontal?plan.room.w:plan.room.h;
      z.wall=wall;
      z.offset=exact?Number($('#mp-offset').value):Math.max(0,Math.min(length-z.w,Math.round(((horizontal?pt.x:
        pt.y)-z.w/2)/10)*10));
    }else if(z.type==='partition'){
      z.x=exact?pt.x:Math.round(pt.x/10)*10;
      z.y=exact?pt.y:Math.round(pt.y/10)*10;
    }else{
      z.x=exact?pt.x:z.type==='table'?Math.round(pt.x/10)*10:Math.max(0,Math.min(plan.room.w-z.w,Math.round((
        pt.x-z.w/2)/10)*10));
      z.y=exact?pt.y:z.type==='table'?Math.round(pt.y/10)*10:Math.max(0,Math.min(plan.room.h-z.d,Math.round((
        pt.y-z.d/2)/10)*10));
    }
    const next={
      ...plan,zones:index===null?[...plan.zones,z]:plan.zones.map((v,i)=>i===index?z:v)
    };
    if(![...Object.values(z).filter(v=>typeof v==='number')].every(Number.isFinite)||z.offset<0||z.x<0||z.y<0||
      G.geometryErrors(next).length){
      notice=SRC('zone_place_fail');
      render();
      return false;
    }
    pendingZone=null;
    editingZone=null;
    change(()=>{
      if(index===null)plan.zones.push(z);
      else plan.zones[index]=z;
    });
    if(['door','obstacle','passage'].includes(z.type))selectZone(index===null?plan.zones.length-1:index);
    render();
    return true;
  }
  function startPlacement(z,placement,index=null){
    editingZone=index;
    pendingZone={...z,placement};
    activeZone=null;
    showFloating=false;
    notice=placement==='wall'||placement==='band'?SRC('wall_pick_hint'):
      SRC('zone_pick_hint');
    render();
    svg.scrollIntoView({block:'center',behavior:'smooth'});
  }
  function configureZone(){
    zoneNotice=null;
    const type=$('#mp-zone-type').value,door=type==='door',tv=type==='tv',band=type==='passage'&&$(
      '#mp-passage-mode').value==='wall';
    pendingZone=null;
    editingZone=null;
    $('#mp-zone-cancel').hidden=true;
    $('#mp-passage-mode-label').hidden=type!=='passage';
    $('#mp-table-shape-label').hidden=type!=='table';
    $('#mp-zone-width-label').hidden=band;
    $('#mp-zone-width-label').firstChild.textContent=type==='table'&&$('#mp-table-shape').value==='round'?
      SRC('diameter'):SRC('width');
    $('#mp-zd').disabled=type==='table'&&$('#mp-table-shape').value==='round';
    $('#mp-depth-label').firstChild.textContent=door?SRC('clearance'):band?SRC('passage_width'):SRC('depth');
    $('#mp-wall-position').hidden=!(door||tv||band);
    $('#mp-wall-position').open=tv;
    root.querySelectorAll('[data-door]').forEach(n=>n.hidden=!(door||tv||band));
    $('#mp-offset').parentElement.hidden=band;
    $('#mp-wall-place').hidden=tv;
    $('#mp-zone-position').hidden=door||tv||band;
    $('#mp-zone-add').textContent=tv?SRC('add_wall'):door||band?SRC('wall_pick_action'):SRC('place');
    root.querySelectorAll('[data-zone]').forEach(n=>n.hidden=door||tv||band);
    $('#mp-offset').value=tv?'':'0';
    $('#mp-offset').placeholder=tv?SRC('center'):'';
    $('#mp-zone-guide').textContent=door?
      'Le dégagement doit être d’au moins {min} cm (ou la largeur de la porte si elle est plus étroite). La zone hachurée restera libre.'.replace(
      '{min}',doorMin(Infinity)):band?SRC('wall_band_hint'):
      type==='obstacle'||type==='passage'?
      SRC('placement_help'):'';
    configureCut(type==='cut');
    configurePartition(type==='partition');
    render();
  }
// rc84 : mur libre (cloison) — départ touché sur le plan ou saisi en X / Y ; longueur, angle, épaisseur centrée (10 cm par défaut).
  function configurePartition(on){
    $('#mp-part-angle-label').hidden=$('#mp-part-angles').hidden=!on;
    if(!on)return;
    $('#mp-zone-position').hidden=false;
    $('#mp-zone-position').open=true;
    root.querySelectorAll('[data-zone]').forEach(n=>n.hidden=true);
    $('#mp-zone-width-label').firstChild.textContent=SRC('partition_length');
    $('#mp-depth-label').firstChild.textContent=SRC('partition_thickness');
    if(!$('#mp-zd').value)$('#mp-zd').value=10;
    $('#mp-zone-add').textContent=SRC('partition_add');
    $('#mp-zone-guide').textContent=
      SRC('partition_hint');
    translate();
  }
  for(const b of root.querySelectorAll('[data-angle]'))b.onclick=()=>{
    $('#mp-part-angle').value=b.dataset.angle;
  };
// rc83 : coin coupé (mur en biais) — deux longueurs sur les murs du coin ; l'angle est affiché. Zone fixe : pas de glissement à la souris.
  function cutGuide(){
    if($('#mp-zone-type').value!=='cut')return;
    const a=Number($('#mp-zw').value),b=Number($('#mp-zd').value);
    $('#mp-zone-guide').textContent=a>0&&b>0?'Angle du mur en biais : {angle}° avec le mur haut / bas.'.replace(
      '{angle}',G.cutAngle(a,b)):
      SRC('cut_hint');
    translate();
  }
  function configureCut(cut){
    $('#mp-cut-corner-label').hidden=!cut;
    if(!cut)return;
    $('#mp-zone-position').hidden=true;
    root.querySelectorAll('[data-zone]').forEach(n=>n.hidden=true);
    $('#mp-zone-width-label').firstChild.textContent=SRC('cut_length_h');
    $('#mp-depth-label').firstChild.textContent=SRC('cut_length_v');
    $('#mp-zone-add').textContent=SRC('cut_add');
    cutGuide();
  }
  for(const id of ['#mp-zw','#mp-zd'])$(id).addEventListener('input',cutGuide);
  $('#mp-zone-type').onchange=configureZone;
  $('#mp-passage-mode').onchange=configureZone;
  for(const button of root.querySelectorAll('[data-add-zone]'))button.onclick=()=>{
    $('#mp-zones-panel').open=true;
    $('#mp-zone-type').value=button.dataset.addZone;
    configureZone();
    $('#mp-zw').focus();
    if($('#mp-zone-width-label').hidden)$('#mp-zd').focus();
  };
  /* Bouton du formulaire des zones : contrôle les mesures saisies (30 zones au plus) puis selon le type : pan coupé et
     meuble TV mural appliqués aussitôt (TV : place libre ou distance saisie), cloison, porte, bande de passage, table et
     obstacle passent en placement à pointer sur le dessin. Mesure invalide → message, rien n'est ajouté. */
  $('#mp-zone-add').onclick=()=>{
    if(!plan||loading||validationBusy)return;
    if(plan.zones.length>=30&&editingZone===null){
      notice=SRC('zone_limit');
      render();
      return;
    }
    const type=$('#mp-zone-type').value,band=type==='passage'&&$('#mp-passage-mode').value==='wall',w=band?1:Number($(
      '#mp-zw').value),d=type==='table'&&$('#mp-table-shape').value==='round'?w:Number($('#mp-zd').value),z={
      type,label:$('#mp-zone-label').value.trim()||({
        door:SRC('door'),obstacle:SRC('obstacle'),passage:SRC('passage'),tv:SRC('tv'),table:SRC('table'),cut:SRC('cut'),
          partition:SRC('partition')
      }[type])
    };
    if(!Number.isFinite(w)||!Number.isFinite(d)||w<1||d<1||w>1200||d>1200){
      notice=SRC('zone_dimensions');
      render();
      return;
    }
    if(type==='partition'){
      const angle=Number($('#mp-part-angle').value);
      if(d>50||!Number.isFinite(angle)||angle<-360||angle>360){
        notice=SRC('partition_invalid');
        render();
        return;
      }
      startPlacement({type,label:z.label,length:w,angle,thickness:d},'free',editingZone);
      return;
    }
    if(type==='cut'){
      const c={type,label:z.label,corner:$('#mp-cut-corner').value,a:w,b:d},index=editingZone;
      change(()=>{
        if(index!==null)plan.zones[index]=c;
        else plan.zones.push(c);
      });
      editingZone=null;
      $('#mp-zone-add').textContent=SRC('cut_add');
      return;
    }
    if(type==='door'){
      if(w>500||d<doorMin(w)){
        notice=
          'Dimensions de porte invalides : largeur jusqu’à 500 cm, dégagement d’au moins {min} cm (ou la largeur de la porte si elle est plus étroite).'.replace(
          '{min}',doorMin(w));
        render();
        return;
      }
      startPlacement({...z,w,clearance:d},'wall');
      return;
    }
    if(band){
      startPlacement({...z,w,d},'band');
      return;
    }
    if(type==='tv'){
      const wall=$('#mp-wall').value,raw=$('#mp-offset').value.trim(),offset=raw?Number(raw):undefined;
      if(raw&&(!Number.isFinite(offset)||offset<0)){
        notice=SRC('tv_offset_fail');
        render();
        return;
      }/* rc94 : distance vide → place libre la plus proche du centre ; distance saisie → respectée ou refus avec proposition */
      const index=editingZone,r=G.placeTvOnWall(plan,index,{...z,wall,w,d,...(raw?{offset}:{})});
      if(r.error){
        notice=r.error;
        render();
        return;
      }
      change(()=>{
        if(index!==null)plan.zones[index]=r.zone;
        else plan.zones.push(r.zone);
      });/* déplacement toujours annoncé, puis confirmation */
      const ok=plan.zones.includes(r.zone);
      if(ok&&r.moved){
        notice='Meuble TV placé à {offset} cm (le centre du mur est occupé : {reason}).'.replace('{offset}',String(
          r.offset)).replace('{reason}',()=>r.reason);
        render();
      }else if(ok&&!notice){
        notice=SRC('tv_wall_added');
        render();
      }
      editingZone=null;
      $('#mp-zone-add').textContent=SRC('add_wall');
      return;
    }
    if(type==='table'&&(w>500||d>500)){
      notice=SRC('table_invalid');
      render();
      return;
    }
    startPlacement({
      ...z,w,d,...(type==='table'?{shape:$('#mp-table-shape').value,rot:0}:{})
    },'free');
  };
  $('#mp-wall-place').onclick=()=>{
    $('#mp-zone-add').click();
    if(pendingZone)placePending({x:0,y:0},$('#mp-wall').value,true);
  };
  $('#mp-zone-place-precise').onclick=()=>{
    $('#mp-zone-add').click();
    if(pendingZone)placePending({
      x:Number($('#mp-zone-x').value),y:Number($('#mp-zone-y').value)
    },null,true);
  };
/* rc94 : le résultat d'une action du formulaire des zones s'affiche aussi sous son bouton (visible sur téléphone) */for(
  const id of ['#mp-zone-add','#mp-wall-place','#mp-zone-place-precise']){
    const b=$(id),run=b.onclick;
    b.onclick=e=>{
      if(!plan||loading||validationBusy)return run(e);
      run(e);
      zoneNotice=notice;
      render();
    };
  }
/* rc95 : repères déplaçables (maquette validée) — affichage seulement : ni dans le plan, ni enregistrés, ni envoyés, ni sur le PNG.
    Saisie des repères et des règles dessinée sous les meubles et les zones ; double appui reconnu par le
   simulateur, car le redessin à l'appui empêche le dblclick du navigateur ; un seul pointeur par repère, perte de capture gérée. */
  let guideTap=null;
  function guidePx(){
    const m=svg.getScreenCTM();
    return m&&m.a?1/m.a:1;
  }
  function guideValue(g,pt){
    const L=g.axis==='x'?plan.room.w:plan.room.h;
    let v=Math.max(0,Math.min(L,g.axis==='x'?pt.x:pt.y));
    if($('#mp-guide-snap').checked){/* aimantation à 10 pixels à l'écran, quel que soit le zoom */
      const tol=10/(svg.getScreenCTM()?.a||1);
      let best=null;
      for(const s of G.guideSnaps(plan,g.axis)){
        const d=Math.abs(s-v);
        if(d<=tol&&(!best||d<best.d))best={s,d};
      }
      if(best)return best.s;
    }
    return Math.round(v*10)/10;
  }
  function guideOut(pt){
    const t=12*guidePx();/* quelques pixels au-delà du mur restent dans la pièce */
    return pt.x<-t||pt.y<-t||pt.x>plan.room.w+t||pt.y>plan.room.h+t;
  }
  function guideInside(pt){
    return pt.x>=0&&pt.y>=0&&pt.x<=plan.room.w&&pt.y<=plan.room.h;
  }
  function removeGuide(i){
    if(i<0||i>=guides.length)return;
    guides.splice(i,1);
    activeGuide=null;
    guideDrag=null;
    guideTap=null;
    draw();
    const next=svg.querySelector('[data-guide="'+Math.min(i,guides.length-1)+'"]')||$('#mp-guide-snap');
    next?.focus({preventScroll:true});
  }
  function guideNum(v){
    return String(Math.round(v*10)/10);
  }
  function guideSpan(g){
    const room=plan.room,v=g.axis==='x',pos=Math.max(0,Math.min(v?room.w:room.h,g.pos));
    return {v,pos,a:v?[pos,0,pos,room.h]:[0,pos,room.w,pos]};
  }
  function drawGuideHits(){
    const room=plan.room,fs=Math.max(room.w,room.h)/36,margin=Math.max(45,Math.max(room.w,room.h)/12+10),hit=Math.max(
      fs,16*guidePx());
    for(const [side,x,y,w,h] of [['top',0,-margin,room.w,margin],['bottom',0,room.h,room.w,margin],['left',-margin,0,
      margin,room.h],['right',room.w,0,margin,room.h]])svg.append(make('rect',{
      x,y,width:w,height:h,fill:'transparent','data-guide-ruler':side,style:'touch-action:none;cursor:'+(side==='top'||
        side==='bottom'?'col-resize':'row-resize')
    }));
    guides.forEach((g,i)=>{
      const {v,pos,a}=guideSpan(g);
      svg.append(make('line',{
        x1:a[0],y1:a[1],x2:a[2],y2:a[3],stroke:'transparent','stroke-width':hit,'data-guide':i,tabindex:0,role:'button',
          'aria-label':(v?'Repère X = {v} cm : flèches pour déplacer, Suppr pour retirer.':
          'Repère Y = {v} cm : flèches pour déplacer, Suppr pour retirer.').replace('{v}',guideNum(pos)),style:
          'touch-action:none;cursor:'+(v?'col-resize':'row-resize')
      }));
    });
  }
  function drawGuides(){
    const room=plan.room,fs=Math.max(room.w,room.h)/36,margin=Math.max(45,Math.max(room.w,room.h)/12+10),small=Math.max(
      fs*.75,11*guidePx()),big=Math.max(fs*.8,12*guidePx())/* lisible sur téléphone */;
    guides.forEach((g,i)=>{
      const {v,pos,a}=guideSpan(g),color=activeGuide===i?'#174f80':'#2874b5',grp=make('g',{
        'data-guide-layer':i,'pointer-events':'none',opacity:guideDrag&&guideDrag.i===i&&guideDrag.out?.35:1
      });
      grp.append(make('line',{
        x1:a[0],y1:a[1],x2:a[2],y2:a[3],stroke:color,'stroke-width':1.5,'stroke-dasharray':'6 4','vector-effect':
          'non-scaling-stroke'
      }));
      for(const s of G.guideSegments(plan,g.axis,pos)){
        const mid=(s.from+s.to)/2;
        grp.append(make('text',{
          x:v?pos+4:mid,y:v?mid+small*.35:pos+small*1.1,'text-anchor':v?'start':'middle','font-size':small,fill:
            '#174f80',stroke:'#fffdf8','stroke-width':small*.3,'paint-order':'stroke'
        },(v?'↕ {v} cm':'↔ {v} cm').replace('{v}',guideNum(s.length))));
      }
      grp.append(make('text',{
        x:v?pos+4:4,y:v?big*1.1:pos-4,'font-size':big,'font-weight':700,fill:color,stroke:'#fffdf8','stroke-width':
          big*.3,'paint-order':'stroke'
      },(v?'X = {v} cm':'Y = {v} cm').replace('{v}',guideNum(pos))));
  /* croix dans la marge des règles, hors de la pièce, jamais sur un meuble */const r=
    Math.min(Math.max(fs*.6,9*guidePx()),margin*.3),cx=v?pos:room.w+margin-r,cy=v?-margin+r:pos,xs=Math.max(fs*.95,
    16*guidePx());
      grp.append(make('circle',{
        cx,cy,r,fill:'#fffdf8',stroke:'#c0392b','stroke-width':1.2,'vector-effect':'non-scaling-stroke',
          'pointer-events':'visiblePainted','data-guide-remove':i,tabindex:0,role:'button','aria-label':
          SRC('guide_remove'),style:'cursor:pointer;touch-action:none'
      }));
      grp.append(make('text',{
        x:cx,y:cy+xs*.34,'text-anchor':'middle','font-size':xs,'font-weight':700,fill:'#c0392b'
      },'×'));
      svg.append(grp);
    });
    $('#mp-guide-clear').disabled=!guides.length;
  }
  svg.addEventListener('pointerdown',e=>{
    if(!plan||validationBusy||pendingZone||!e.target.getAttribute)return;
    const t=e.target,rm=t.getAttribute('data-guide-remove'),gi=t.getAttribute('data-guide'),side=t.getAttribute(
      'data-guide-ruler');
    if(rm===null&&gi===null&&side===null)return;
    e.stopImmediatePropagation();
    e.preventDefault();
    if(guideDrag&&e.pointerId!==guideDrag.id)return;
    if(rm!==null){
      removeGuide(Number(rm));
      return;
    }
    let i;
    if(gi!==null){
      i=Number(gi);
      const now=Date.now();
      if(guideTap&&guideTap.i===i&&now-guideTap.t<400){
        removeGuide(i);
        return;
      }
      guideTap={i,t:now};
    }else{
      guideTap=null;
      if(guides.length>=10){
        notice=SRC('guide_max');
        render();
        return;
      }
      guides.push({axis:side==='top'||side==='bottom'?'x':'y',pos:0});
      i=guides.length-1;
      guides[i].pos=guideValue(guides[i],coords(e));
    }
    activeGuide=i;
    guideDrag={
      i,id:e.pointerId,out:gi===null,entered:gi!==null,x:e.clientX,y:e.clientY
    };
    try{
      svg.setPointerCapture(e.pointerId);
    }catch(err){}draw();
  },true);
  svg.addEventListener('pointermove',e=>{
    if(!guideDrag||e.pointerId!==guideDrag.id)return;
    e.stopImmediatePropagation();
    const g=guides[guideDrag.i];
    if(!g)return;
    if(Math.hypot(e.clientX-guideDrag.x,e.clientY-guideDrag.y)>4)guideTap=null;
    const pt=coords(e);
    g.pos=guideValue(g,pt);
    if(guideInside(pt))guideDrag.entered=true;
    guideDrag.out=!guideDrag.entered||guideOut(pt);
    draw();
  },true);
  const guideFinish=e=>{
    if(!guideDrag||e.pointerId!==guideDrag.id)return;
    e.stopImmediatePropagation();
    const {i,out}=guideDrag;
    guideDrag=null;/* lâché hors de la pièce (sur une règle) : repère supprimé */
    if(out)removeGuide(i);
    else draw();
  };
  for(const type of ['pointerup','pointercancel'])svg.addEventListener(type,guideFinish,true);
  svg.addEventListener('lostpointercapture',e=>{
    if(guideDrag&&e.pointerId===guideDrag.id)guideFinish(e);
  },true);
  svg.addEventListener('dblclick',e=>{
    const gi=e.target.getAttribute&&e.target.getAttribute('data-guide');
    if(gi!==null){
      e.preventDefault();
      removeGuide(Number(gi));
    }
  });
  svg.addEventListener('keydown',e=>{
    if(!plan||!e.target.getAttribute)return;
    const rm=e.target.getAttribute('data-guide-remove');
    if(rm!==null&&(e.key==='Enter'||e.key===' ')){
      e.preventDefault();
      e.stopImmediatePropagation();
      removeGuide(Number(rm));
      return;
    }
    const gi=e.target.getAttribute('data-guide');
    if(gi===null)return;
    const i=Number(gi),g=guides[i];
    if(!g)return;
    const step=e.shiftKey?10:1,keys=g.axis==='x'?{ArrowLeft:-step,ArrowRight:step}:{ArrowUp:-step,ArrowDown:step};
    if(e.key==='Delete'||e.key==='Backspace'){
      e.preventDefault();
      e.stopImmediatePropagation();
      removeGuide(i);
      return;
    }
    if(keys[e.key]!==undefined){
      e.preventDefault();
      e.stopImmediatePropagation();
      const L=g.axis==='x'?plan.room.w:plan.room.h;
      g.pos=Math.max(0,Math.min(L,Math.round((Math.min(g.pos,L)+keys[e.key])*10)/10));/* position arrondie au millimètre */
      activeGuide=i;
      draw();
      svg.querySelector('[data-guide="'+i+'"]')?.focus();
    }
  },true);
  $('#mp-guide-clear').onclick=()=>{
    guides=[];
    activeGuide=null;
    guideDrag=null;
    guideTap=null;
    draw();
  };
  $('#mp-zone-editor-close').onclick=()=>{
    activeZone=null;
    zoneEditorUI();
    draw();
  };
  $('#mp-edit-remove').onclick=()=>{
    if(activeZone===null||validationBusy)return;
    const i=activeZone;
    activeZone=null;
    change(()=>plan.zones.splice(i,1));
  };
  $('#mp-edit-place').onclick=()=>{
    const i=activeZone,z=plan?.zones[i];
    if(!z)return;
    const band=wallBand(z);
    startPlacement(z,z.type==='door'?'wall':band?'band':'free',i);
    if(band)pendingZone.d=['top','bottom'].includes(band)?z.d:z.w;
  };
  for(const field of ['label','w','d','wall','offset','x','y'])$('#mp-edit-'+field).onchange=()=>{
    const i=activeZone,z=plan?.zones[i];
    if(!z||validationBusy)return;
    const band=wallBand(z),value=field==='label'?$('#mp-edit-label').value.trim():field==='wall'?$(
      '#mp-edit-wall').value:Number($('#mp-edit-'+field).value);
    if(field!=='label'&&field!=='wall'&&(!Number.isFinite(value)||value<(field==='offset'||field==='x'||field==='y'?0:
      1)||value>1200)){
      notice=SRC('invalid_measure');
      render();
      return;
    }
    const next={...z};
    if(field==='label')next.label=value||z.label;
    else if(band&&['d','wall'].includes(field))Object.assign(next,bandZone(z,field==='wall'?value:band,field==='d'?
      value:['top','bottom'].includes(band)?z.d:z.w));
    else next[z.type==='door'&&field==='d'?'clearance':field]=value;
    if(next.type==='door'&&(next.w>500||next.clearance<doorMin(next.w))){
      notice=
        'Dimensions de porte invalides : largeur jusqu’à 500 cm, dégagement d’au moins {min} cm (ou la largeur de la porte si elle est plus étroite).'.replace(
        '{min}',doorMin(next.w));
      render();
      return;
    }
    const key=field==='w'&&!band?'w':field==='d'&&!band?(z.type==='door'?'clearance':'d'):null;
    if(key){
      const r=G.fitZone(plan,i,next,key);
      if(r.error){
        notice='Modification annulée : '+r.error;
        render();
        return;
      }
      change(()=>plan.zones[i]=r.zone);
      if(r.moved&&!notice){
        notice='{zone} : position ajustée pour tenir dans la pièce.'.replace('{zone}',()=>r.zone.label);
        render();
      }
      return;
    }
    change(()=>plan.zones[i]=next);
  };
  $('#mp-placement-cancel').onclick=cancelPlacement;
  $('#mp-table-shape').onchange=()=>{
    $('#mp-zd').disabled=$('#mp-zone-type').value==='table'&&$('#mp-table-shape').value==='round';
    $('#mp-zone-width-label').firstChild.textContent=$('#mp-table-shape').value==='round'?SRC('diameter'):
      SRC('width');
    translate();
  };
  $('#mp-zone-cancel').onclick=cancelPlacement;
  function brief(){
    return 'Plan 2D joint — '+selected.name+', pièce '+Number(plan.room.w.toFixed(2))+' × '+Number(plan.room.h.toFixed(
      2))+' cm. '+(plan.example?'Dimensions de référence et composition réelle à confirmer. ':'')+
      'Composition, faisabilité et tarif à confirmer avec '+S+'.';
  }
  function text(){
    return (plan.importSummary?plan.importSummary+'\n':'')+(plan.example?
      'Exemple d’aménagement — composition du produit à confirmer. Référence #'+plan.example.source_product+'\n':
      '')+ `Modèle ${selected.name} (#${plan.productId})\nPièce ${plan.room.w} × ${plan.room.h} cm\n`+(shapeLine()?
      shapeLine()+'\n':'')+plan.pieces.map(
      p=>`#${p.id} ${p.label} [${p.ref}] : ${p.w} × ${p.d} cm ; position ${p.x},${p.y} ; rotation ${p.rot}°`).join(
      '\n')+'\n'+plan.zones.map(z=>z.label+' : '+JSON.stringify(z)).join('\n')+(plan.finish?
      '\nColoris (aperçu, à confirmer) : '+plan.finish:'');
  }
// rc81 : la langue du simulateur est envoyée (image du plan dans cette langue) ; télécharger / partager un plan inchangé réutilise
// la dernière vérification du serveur (même produit, même langue, même plan, moins de 10 min après la dernière vraie vérification) au lieu d'un nouvel aller-retour ; langue changée pendant la vérification : image refusée.
  let lastCheck=null;
// rc82 : délai maximal de la vérification du serveur (l'éditeur ne reste plus figé si le site ne répond pas).
  const VALIDATE_TIMEOUT=20000;
// rc82 : dégagement minimal d'une porte (réglage « Simulation 2D », 80 cm par défaut) ; une porte plus étroite garde au moins sa largeur.
  function doorMin(w){
    const rules=(typeof furnicPlanner==='object'&&furnicPlanner?furnicPlanner:{}).plannerLanguage?.rules||{},v=Number(
      rules.door_clearance_min);
    return Math.min(w,Number.isFinite(v)&&v>0?v:80);
  }
  async function validate(event,proceeding=false){
    if(!plan||pendingZone||errors().length||validationBusy)return;
    /* 2.2.0 (G5) : une extension ajoute ses choix à la demande et peut garder le simulateur ouvert ; corps et clé
       inchangés sans choix */
    const request={productId:selected.id,event,proceeding,extensions:{},stay:false};
    document.dispatchEvent(new CustomEvent('furnic:planner-validate-request',{detail:request}));
    const ext=request.extensions&&typeof request.extensions==='object'&&!Array.isArray(request.extensions)&&
      Object.keys(request.extensions).length?request.extensions:null,stay=!proceeding&&request.stay===true;
    const sent=payload(),id=selected.id,lang=I.language,key=JSON.stringify(ext?[id,lang,sent,ext]:[id,lang,sent]),
      reuse=(proceeding||event==='download'||event==='share'||event==='download-svg')&&lastCheck?.key===key&&
      Date.now()-lastCheck.at<600000;
    validationBusy=true;
    if(!reuse){
      notice=SRC('checking');
      render();
    }
    try{
      let data;
      if(reuse)data=lastCheck.data;
      else{
        const ctl=typeof AbortController==='function'?new AbortController():null,timer=ctl&&setTimeout(()=>ctl.abort(),
          VALIDATE_TIMEOUT);
        let r;
        try{
          r=await fetch(furnicPlanner.endpoint.replace(/\/$/,'')+'/planner-validate',{
            method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(
              ext?{product:id,plan:sent,language:lang,extensions:ext}:{product:id,plan:sent,language:lang}),signal:ctl?.signal
          });
          data=await r.json();
        }catch(e){
          throw e?.name==='AbortError'?Error(SRC('server_timeout')):e;
        }finally{
          clearTimeout(timer);
        }
        if(!r.ok)throw Error(data.data?.i18n?I.t(data.data.i18n.key,Object.fromEntries(Object.entries(
          data.data.i18n.values||{}).map(([k,v])=>[k,typeof v==='string'?I.text(v):v]))):I.text(data.message||
          SRC('refused')));
      }
      if(selected.id!==id||I.language!==lang||JSON.stringify(sent)!==JSON.stringify(payload()))throw Error(
        SRC('changed'));
      if(!reuse){
        lastCheck=ext?{key,base:JSON.stringify([id,lang,sent]),data,at:Date.now()}:{key,data,at:Date.now()};
        if(typeof freeCheck!=='undefined')freeCheck=lastCheck;
      }
      /* 2.2.0 (G6) : réponse complète transmise à une extension ; proceed(nom) reprend le chemin existant avec cette
         vérification (même plan, même langue, moins de 10 min), sans nouvel appel */
      document.dispatchEvent(new CustomEvent('furnic:planner-validated-response',{detail:{productId:id,event,data,
        plan:sent,extensions:ext,proceed:name=>typeof name==='string'&&name!==''?validate(name,true):undefined}}));
      if(stay&&!['check','download','share','download-svg'].includes(event)){
        notice='';
        return;
      }
      if(event==='check'){
        notice=[PRICE?SRC('plan_checked_price'):
          SRC('plan_checked'),...(data.warnings||[])].join(' · ');
        return;
      }
      if(event==='download-svg'){
        notice=window.FurnicPlanExport.exportSvg(data.preview_svg,selected.name);
        return;
      }
      if(event==='download'||event==='share'){
        notice=await window.FurnicPlanExport.exportPlan(data.preview_svg,selected.name,event==='share');
        return;
      }
      const detail={
        productId:id,productName:selected.name,text:brief()+((data.warnings||[]).length?'\n'+data.warnings.join('\n'):
          '')+(data.composition_modified?'\nComposition personnalisée — tarif à confirmer.':''),plan:sent,room:
          sent.room,pieces:sent.pieces
      };
      close();
      document.dispatchEvent(new CustomEvent(event,{detail}));
    }catch(e){
      notice=e.message;
    }finally{
      validationBusy=false;
      render();
    }
  }
/* 2.0.0-rc3 (A2) : actions de la 2D seule. Téléchargement et « Demander un prix » seulement pour le plan vérifié (même plan, même langue, moins de 10 min). */
  function freeLabel(k,fallback){
    /* 2.3.0 : texte réglé pour sa langue seulement (langue de l'administration à l'enregistrement) ; ailleurs, texte du catalogue (JSON compris) */
    const v=(ACT.labels&&ACT.labels[k])||{},c=v[I.language];
    return typeof c==='string'&&c.trim()?c.trim():fallback;
  }
  function freeVerified(){
    return !!(FREE&&plan&&selected&&freeCheck&&Date.now()-freeCheck.at<600000&&(freeCheck.base||freeCheck.key)===JSON.stringify([
      selected.id,I.language,payload()]));
  }
  function freeActions(){
    if(!FREE)return;
    const ok=freeVerified(),off=$('#mp-validate').disabled;
    $('#mp-validate').textContent=freeLabel('check',SRC('check_plan'));
    for(const id of ['mp-download','mp-download-svg','mp-price']){
      const b=$('#'+id);
      if(!b)continue;
      b.hidden=!ok;
      b.disabled=off;
    }
    if($('#mp-price'))$('#mp-price').textContent=freeLabel('price',SRC('request_price'));
  }
  function priceCut(v,n){
    const a=Array.from(v);
    if(a.length<=n)return v;
    const s=a.slice(0,n-2).join(''),i=s.lastIndexOf('\n');
    return (i>n/2?s.slice(0,i):s)+'\n…';
  }
  function priceLink(t,summary,subject){
    const s=priceCut(summary,1500);
    if(t.kind==='mailto')return t.url.split('?')[0]+'?subject='+encodeURIComponent(subject)+'&body='+encodeURIComponent(
      s);
    if(t.kind==='message'){
      try{
        const u=new URL(t.url);
        u.searchParams.delete('text');
        const q=u.searchParams.toString();
        u.search=(q?q+'&':'')+'text='+encodeURIComponent(s);
        return u.toString();
      }catch{
        return t.url;
      }
    }
    return t.url;
  }
  function priceSummary(){
    const n=v=>Number(Number(v).toFixed(2)),lines=[I.t('price_summary_title',{product:selected.name}),I.t(
      'price_summary_room',{w:n(plan.room.w),h:n(plan.room.h)})];
    if(plan.example)lines.push(I.t('price_summary_example'));
    for(const p of plan.pieces)lines.push('- '+p.label+' — '+n(p.w)+' × '+n(p.d)+' cm');
    if(plan.finish)lines.push(I.t('price_summary_finish',{finish:plan.finish}));
    try{
      lines.push(I.t('price_summary_page',{url:location.origin+location.pathname}));
    }catch{}return lines.join('\n');
  }
  /* Demande de prix (version gratuite) : exige un plan vérifié, ignore un second clic pendant 1,5 s, puis ouvre le lien
     configuré (PRICE : courriel, message ou page) avec le résumé du plan. Pour une page, le résumé est copié d'abord ;
     fenêtre bloquée → lien ou résumé affiché dans le message. Aucun envoi automatique. */
  async function requestPrice(){
    if(!PRICE||!plan||!selected||validationBusy||requestPrice.busy)return;
    if(!freeVerified()){
      notice=SRC('check_first');
      render();
      return;
    }/* double clic ignoré, erreur affichée */
    requestPrice.busy=true;
    setTimeout(()=>{
      requestPrice.busy=false;
    },1500);
    let summary,link;
    try{
      summary=priceSummary();
      link=priceLink(PRICE,summary,I.t('price_subject',{product:selected.name}));
    }catch(e){
      notice=e.message;
      render();
      return;
    }
    if(PRICE.kind==='mailto'){
      window.location.href=link;
      notice=SRC('price_mail');
      render();
      return;
    }
    let copied=false;
    if(PRICE.kind==='page'){
      try{
        await navigator.clipboard.writeText(summary);
        copied=true;
      }catch{}
    }
    const w=window.open(link,'_blank');
    if(w)try{
      w.opener=null;
    }catch{}
    notice=!w?(PRICE.kind==='page'&&!copied?summary/* résumé gardé */:
      'Ouvrez la page de demande de prix : '+link):PRICE.kind==='message'?
      SRC('price_message'):copied?
      SRC('price_copied'):summary;
    render();
  }
  if(FREE){
    $('#mp-download-svg').onclick=()=>validate('download-svg');
    if($('#mp-price'))$('#mp-price').onclick=requestPrice;
  }
  $('#mp-download').onclick=()=>validate('download');
  $('#mp-share').onclick=()=>validate('share');
  $('#mp-validate').onclick=()=>validate(FREE?'check':'furnic:planner-validated');
  $('#mp-visualisation').onclick=()=>validate('furnic:planner-visualisation');
  $('#mp-copy').onclick=async()=>{
    if(!plan)return;
    try{
      await navigator.clipboard.writeText(text());
      notice=SRC('copied');
    }catch{
      notice=text();
    }
    render();
  };
  render();
/* 1.9.0 (lot 2) : cotes dessinées — distance libre du canapé (groupe raccordé de la pièce choisie, sinon le plus grand groupe)
   jusqu'au mur ou au premier obstacle, dans les 4 directions ; affichage seulement (ni enregistré, ni envoyé, ni dans l'image du serveur). */
  function drawDims(){
    if(!plan||!plan.pieces.length||!$('#mp-dims').checked)return;
    const pieces=plan.pieces;
    let ids=null;
    if(pieces.some(p=>p.id===activeId))ids=G.component(activeId,pieces);
    else{
      const seen=new Set();
      for(const p of pieces){
        if(seen.has(p.id))continue;
        const c=G.component(p.id,pieces);
        for(const id of c)seen.add(id);
        if(!ids||c.size>ids.size)ids=c;
      }
    }/* chaque groupe calculé une seule fois */
    const gaps=G.groupGap(ids,plan);
    if(!gaps)return;
    const fs=Math.max(plan.room.w,plan.room.h)/40,color='#1f6b4f',grp=make('g',{'data-dims':'1','pointer-events':
      'none'});
    for(const g of Object.values(gaps)){
      if(!g||g.d<.5)continue;
      const [x1,y1]=g.from,x2=x1+g.u[0]*g.d,y2=y1+g.u[1]*g.d,v=g.u[0]===0,mx=(x1+x2)/2,my=(y1+y2)/2,tick=fs*.45,label=(
        v?'↕ ':'↔ ')+(Math.floor(g.d*10+1e-6)/10).toFixed(1)+' cm';/* mêmes libellés que les repères : traduits */
      grp.append(make('line',{
        x1,y1,x2,y2,stroke:color,'stroke-width':1.4,'stroke-dasharray':'6 4','vector-effect':'non-scaling-stroke'
      }));
      for(const [x,y] of [[x1,y1],[x2,y2]])grp.append(make('line',{
        x1:v?x-tick:x,y1:v?y:y-tick,x2:v?x+tick:x,y2:v?y:y+tick,stroke:color,'stroke-width':1.4,'vector-effect':
          'non-scaling-stroke'
      }));
      grp.append(make('text',{
        x:v?mx+fs*.35:mx,y:v?my:my-fs*.35,'text-anchor':v?'start':'middle','dominant-baseline':v?'middle':'auto',
          'font-size':fs,'font-weight':700,fill:color,stroke:'#fffdf8','stroke-width':fs*.25,'paint-order':'stroke'
      },label));
    }
    svg.append(grp);
  }
  $('#mp-dims').onchange=()=>draw();
/* 1.9.0 (lot 1) : modèles prêts à poser. Vignettes calculées par G.presets à partir des pièces vendues du produit (seulement les
   modèles réalisables) ; la première reprend la composition de départ de la fiche. Toucher ou glisser une vignette remplace les
   pièces du canapé (pièce, portes, obstacles et passages gardés), dans le coin libre le plus proche ; « Annuler » revient en arrière. */
/* 1.9.0-rc3 : plan de départ dessiné dans l'éditeur de l'administration (data.start), repris seulement s'il reprend exactement les
   pièces de départ (mêmes références et quantités) et passe les contrôles ; sinon pose automatique, comme avant */
  function startDrawn(data,entries){
    const s=Array.isArray(data&&data.start)?data.start:null;
    if(!s||s.length!==entries.length||!entries.length)return null;
    const pool=entries.map(e=>({...e})),pieces=[];
    for(const [i,q] of s.entries()){
      const k=pool.findIndex(e=>e.ref===q.ref);
      if(k<0||![0,90,180,270].includes(q.rot))return null;
      const e=pool.splice(k,1)[0];
      pieces.push({...e,id:i+1,x:Number(q.x)+20,y:Number(q.y)+20,rot:q.rot});
    }
    const w=Math.max(...pieces.map(p=>G.bounds(p).right))+20,h=Math.max(...pieces.map(p=>G.bounds(p).bottom))+20,test=
      {room:{w,h},pieces,zones:[]};
    if(w>1200||h>1200||G.geometryErrors(test).length||G.assemblyErrors(test).length||G.usageErrors(
      test).length)return null;
    return pieces;
  }/* règles d'usage aussi */
/* 1.9.0-rc5 : message bref dans la page au lieu de alert (même raison que la confirmation ci-dessous) ; disparaît après 6 s */
  function hint(message){
    document.querySelectorAll('.furnic-planner-hint').forEach(x=>x.remove());
    const m=document.createElement('p');
    m.className='furnic-planner-hint';
    m.setAttribute('role','status');
    m.style.cssText=
      'position:fixed;inset-inline:16px;bottom:16px;z-index:2147483000;margin:0;padding:12px 16px;border-radius:10px;background:#2c2c2c;color:#fff;font-size:15px;text-align:center';
    document.body.append(m);
    setTimeout(()=>{
      m.textContent=message;
    },50);/* annoncé par les lecteurs d'écran */
    setTimeout(()=>m.remove(),6000);
  }
/* 1.9.0-rc5 : confirmation affichée dans la page (au-dessus du plan) au lieu de window.confirm, que certains navigateurs intégrés
   (applications, aperçus) n'affichent pas et refusent d'office : le geste restait sans effet. Remplacer / Garder ; Échap = Garder. */
  function dropConfirm(){
    document.querySelectorAll('#furnic-planner .mp-confirm').forEach(x=>x.remove());
  }
  function askInline(message,onOk){
    dropConfirm();
    const back=document.activeElement,product=selected?.id,models=
      presetCache.key;/* la réponse ne vaut que pour ce produit et ces modèles */
    const box=document.createElement('div');
    box.className='mp-confirm';
    box.setAttribute('role','alertdialog');
    box.setAttribute('aria-live','assertive');
    const p=document.createElement('p'),ok=document.createElement('button'),no=document.createElement('button');
    p.textContent=message;
    ok.type=no.type='button';
    ok.className='mp-confirm-ok';
    no.className='mp-confirm-keep';
    ok.textContent=I.text(SRC('replace'));
    no.textContent=I.text(SRC('confirm_keep'));
    const close=()=>{
      box.remove();
      try{
        if(back&&back.isConnected)back.focus({preventScroll:true});
      }catch(e){}
    };
    ok.onclick=()=>{
      const same=box.isConnected&&selected?.id===product&&presetCache.key===models;
      close();
      if(same)onOk();
    };
    no.onclick=close;
    box.addEventListener('keydown',e=>{
      if(e.key==='Escape'){
        e.preventDefault();
        e.stopPropagation();/* Échap ne ferme pas le simulateur */
        close();
      }
    });
    box.append(p,ok,no);
    const anchor=document.querySelector('#mp-stage');
    (anchor&&anchor.parentElement?anchor:svg).before(box);
    box.id='mp-confirm';
    p.id='mp-confirm-text';
    box.setAttribute('aria-labelledby','mp-confirm-text');
    try{
      no.focus({preventScroll:true});/* focus sur l'action sans risque */
      box.scrollIntoView({block:'nearest'});
    }catch(e){}
  }
  var PRESET_NAMES={
    sheet:SRC('preset_sheet'),straight:SRC('preset_straight'),straight_chaise:SRC('preset_straight_chaise'),corner:
      SRC('preset_corner'),corner_chaise:SRC('preset_corner_chaise'),u:SRC('preset_u'),u_chaise:SRC('preset_u_chaise'),set_l:
      SRC('preset_set_l'),set_u:SRC('preset_set_u'),set_face:SRC('preset_set_face')
  };
/* 1.9.0-rc2 (lot 1b) : modèles réglés dans la fiche (masqués, ajoutés par le marchand : nom affiché tel quel) */
  var presetOptions={};
  function presetName(m){
    return m.kind==='shape'?SHAPE_NAMES[m.shape]:m.kind==='custom'?m.name:PRESET_NAMES[m.kind];
  }
/* 1.10.0-rc1 (lot 5) : formes sur mesure. Une forme = segments raccordés (références « ~K:rôle », jamais proposés seuls), posés en un bloc
   avec le même calcul que FurniC_Planner_Shapes::layout ; le serveur recalcule les mesures et les contrôle (fixe, ou minimum / maximum / pas). */
  var shapeOptions={},shapeError='';
  var SHAPE_NAMES={
    L:SRC('shape_L'),U:SRC('shape_U'),S:SRC('shape_S')
  },SHAPE_DIMS={L:['a','b','p'],U:['a','b','c','p'],S:['a','p','w','l']};
  var SHAPE_LABELS={
    a:SRC('shape_dim_a'),b:SRC('shape_dim_b'),c:SRC('shape_dim_c'),p:SRC('shape_dim_p'),w:
      SRC('shape_dim_w'),l:SRC('shape_dim_l'),Ub:SRC('shape_dim_b_left'),Sa:SRC('shape_dim_total')
  };
  function shapeLabel(k,d){
    return SHAPE_LABELS[k+d]||SHAPE_LABELS[d];
  }
/* segments [x, y, largeur, profondeur, rotation] posés en (0,0) (largeur et profondeur avant rotation) ; mir : forme retournée (retour ou
   méridienne de l'autre côté ; le U est symétrique). Même calcul que FurniC_Planner_Shapes::layout. Côté A en bout
   (accoudoir côté libre), retours tournés dossier vers l'extérieur, méridienne d'un seul tenant. */
  function shapeLayout(k,v,mir){
    const p=v.p;
    if(k==='L')return mir?{
      corner:[v.a-p,0,p,p,90],am:[0,0,v.a-p,p,0],bm:[v.a-p,p,v.b-p,p,90]
    }:{corner:[0,0,p,p,0],a:[p,0,v.a-p,p,0],b:[0,p,v.b-p,p,270]};
    if(k==='U')return {
      cl:[0,0,p,p,0],a:[p,0,v.a-2*p,p,0],cr:[v.a-p,0,p,p,90],b:[0,p,v.b-p,p,270],c:[v.a-p,p,v.c-p,p,90]
    };
    return mir?{chm:[0,0,v.w,v.l,0],am:[v.w,0,v.a-v.w,p,0]}:{a:[0,0,v.a-v.w,p,0],ch:[v.a-v.w,0,v.w,v.l,0]};
  }
/* forme tournée d'un quart de tour (sens horaire), autour de son encombrement : les segments restent raccordés */
  function shapeTurn(pieces){
    const b=presetBox(pieces),H=b.bottom-b.top;
    return pieces.map(p=>{
      const q=G.bounds(p);
      return {
        ...p,x:b.left+H-(q.top-b.top)-(q.bottom-q.top),y:b.top+(q.left-b.left),rot:(p.rot+90)%360
      };
    });
  }
  function shapePieces(k,v,o){
    const g=shapeLayout(k,v,!!(o&&o.m));
    let out=[];
    for(const m of catalog){
      if(m.custom_shape!==k)continue;
      const role=String(m.ref).split(':')[1];
      if(!(role in g))continue;
      const s=g[role];
      if(!s.every(Number.isFinite)||!(s[2]>=1&&s[3]>=1&&s[2]<=500&&s[3]<=500))return null;
      out.push({...clone(m),x:s[0],y:s[1],w:s[2],d:s[3],rot:s[4]});
    }
    if(out.length!==Object.keys(g).length)return null;
    for(let i=0;i<((o&&o.r)||0)%4;i++)out=shapeTurn(out);
    return out;
  }
/* sens de pose d'une forme posée (quart de tour, retournée) : retrouvé d'après ses segments ; sinon sens d'origine */
  function shapeOrient(pieces){
    const m=shapeMeasures(pieces);
    if(!m)return {r:0,m:false};
    const norm=list=>{
      const b=presetBox(list);
      return JSON.stringify(list.map(p=>[p.ref,Math.round(p.x-b.left),Math.round(p.y-b.top),p.rot]).sort());
    },cur=norm(pieces.filter(p=>p.custom_shape));
    for(const mir of m.k==='U'?[false]:[false,true])for(let r=0;r<4;r++){
      const c=shapePieces(m.k,m.v,{r,m:mir});
      if(c&&norm(c)===cur)return {r,m:mir};
    }
    return {r:0,m:false};
  }
  function shapeAllowed(c,v){
    if(!c||!Number.isFinite(v))return false;
    if(c.mode!=='choice')return Math.abs(v-Number(c.value))<.01;
    if(v<c.min-.01||v>c.max+.01)return false;
    const q=(v-c.min)/c.step;
    return Math.abs(q-Math.round(q))*c.step<.01;
  }
/* mesures d'une forme posée, d'après ses segments (comme FurniC_Planner_Shapes::measures) */
  function shapeMeasures(pieces){
    const s={};
    let k=null;
    for(const p of pieces||[]){
      if(!p.custom_shape)continue;
      k=p.custom_shape;
      s[String(p.ref).split(':')[1]]=p;
    }
    if(!k)return null;
    try{
      const bar=s.a||s.am;
      if(k==='L'){
        const ret=s.b||s.bm;
        return {k,v:{a:s.corner.w+bar.w,b:s.corner.w+ret.w,p:s.corner.w}};
      }
      if(k==='U')return {
        k,v:{a:2*s.cl.w+s.a.w,b:s.cl.w+s.b.w,c:s.cl.w+s.c.w,p:s.cl.w}
      };
      const ch=s.ch||s.chm;
      return {k,v:{a:bar.w+ch.w,p:bar.d,w:ch.w,l:ch.d}};
    }catch(e){
      return null;
    }
  }
  function shapeModels(){
    const out=[];
    for(const k of Object.keys(SHAPE_NAMES)){
      const o=shapeOptions[k];
      if(!o||!o.dims)continue;
      const v={};
      for(const d of SHAPE_DIMS[k])v[d]=Number(o.dims[d]?.value);
      const pieces=shapePieces(k,v);
      if(pieces)out.push({kind:'shape',shape:k,values:v,pieces});
    }
    return out;
  }
  function shapeLine(){
    const m=plan&&shapeMeasures(plan.pieces);
    if(!m)return '';
    return SHAPE_NAMES[m.k]+' : '+SHAPE_DIMS[m.k].map(d=>shapeLabel(m.k,d)+' '+m.v[d]+' cm').join(', ')+
      ' — faisabilité et prix sur mesure à confirmer.';
  }
/* mesures appliquées, forme tournée ou retournée : seuls les segments de la forme sont remplacés (autres pièces gardées), au même endroit */
  function applyShape(action){
    const m=plan&&shapeMeasures(plan.pieces),o=m&&shapeOptions[m.k],box=$('#mp-shape');
    if(!o||!box||loading||validationBusy||pendingZone)return;
    const v={...m.v},or=shapeOrient(plan.pieces);
    shapeError='';
    if(action==='turn')or.r=(or.r+1)%4;
    else if(action==='back')or.r=(or.r+3)%4;
    else if(action==='flip')or.m=!or.m;
    else for(const d of SHAPE_DIMS[m.k]){
      const c=o.dims[d];
      if(c?.mode!=='choice')continue;
      const input=box.querySelector('[data-shape-dim="'+d+'"]'),x=Number(input?.value);
      if(!shapeAllowed(c,x)){
        shapeError='Mesure non proposée : '+shapeLabel(m.k,d)+' ('+c.min+'–'+c.max+' cm, pas de '+c.step+' cm).';
        render();
        return;
      }
      v[d]=x;
    }
    const fresh=shapePieces(m.k,v,or);
    if(!fresh){
      shapeError=SRC('shape_incompatible');
      render();
      return;
    }
    const old=plan.pieces.filter(p=>p.custom_shape),others=plan.pieces.filter(p=>!p.custom_shape),ob=presetBox(old),nb=
      presetBox(fresh);
    let id=Math.max(0,...plan.pieces.map(p=>p.id));
    const pieces=[...others,...fresh.map(p=>({...p,id:++id,x:p.x-nb.left+ob.left,y:p.y-nb.top+ob.top}))];
    if(G.geometryErrors({...plan,pieces}).length){
      shapeError=
        SRC('shape_no_fit');
      render();
      return;
    }
    activeZone=null;
    change(()=>{
      plan.pieces=pieces;
    });
    if(plan.pieces===pieces){
      activeId=pieces[others.length]?.id||null;
      showFloating=false;
    }
    render();
  }
  /* Bloc « forme sur mesure » : si le canapé posé correspond à une forme réglable (shapeOptions), affiche ses mesures,
     saisissables entre min et max ou fixes, et les boutons appliquer, tourner et retourner (pas de retournement pour le U).
     Sinon le bloc est masqué. Reconstruit seulement si mesures, erreur ou langue changent. */
  function renderShape(){
    const box=$('#mp-shape');
    if(!box)return;
    const m=plan?shapeMeasures(plan.pieces):null,o=m&&shapeOptions[m.k];
    if(!o){
      box.hidden=true;
      box.replaceChildren();
      box.dataset.key='';
      return;
    }
    const key=m.k+JSON.stringify(m.v)+'|'+shapeError+'|'+I.language;
    box.hidden=false;
    if(box.dataset.key!==key){
      box.replaceChildren();
      const title=document.createElement('p');
      title.className='mp-shape-title';
      title.textContent=SHAPE_NAMES[m.k]+' — mesures';
      box.append(title);
      const grid=document.createElement('div');
      grid.className='mp-shape-dims';
      for(const d of SHAPE_DIMS[m.k]){
        const c=o.dims[d]||{},label=document.createElement('label');
        label.append(document.createTextNode(shapeLabel(m.k,d)+' (cm)'));
        if(c.mode==='choice'){
          const input=document.createElement('input');
          input.type='number';
          input.min=String(c.min);
          input.max=String(c.max);
          input.step=String(c.step);
          input.value=String(m.v[d]);
          input.dataset.shapeDim=d;
          input.addEventListener('keydown',e=>{
            if(e.key==='Enter'){
              e.preventDefault();
              applyShape('apply');
            }
          });
          label.append(input);
          const hint=document.createElement('small');
          hint.textContent=c.min+'–'+c.max+' cm, pas de '+c.step+' cm';
          label.append(hint);
        }
        else{
          const fixed=document.createElement('strong');
          fixed.textContent=m.v[d]+' cm (fixe)';
          label.append(fixed);
        }
        grid.append(label);
      }
      box.append(grid);
      const btn=document.createElement('button');
      btn.type='button';
      btn.className='mp-shape-apply';
      btn.textContent=SRC('shape_apply');
      btn.onclick=()=>applyShape('apply');
      const row=document.createElement('div');
      row.className='mp-shape-actions';
      row.append(btn);
      for(const [act,label] of [['turn',SRC('shape_turn')],['flip',SRC('shape_flip')]].filter(x=>x[
        0]!=='flip'||m.k!=='U')){
        const b=document.createElement('button');
        b.type='button';
        b.textContent=label;
        b.onclick=()=>applyShape(act);
        row.append(b);
      }
      box.append(row);
      if(shapeError){
        const err=document.createElement('p');
        err.className='mp-shape-error';
        err.setAttribute('role','alert');
        err.textContent=shapeError;
        box.append(err);
      }
      const note=document.createElement('p');
      note.className='mp-shape-note';
      note.textContent=S?'La faisabilité et le prix sur mesure seront confirmés par '+S+'.':
        SRC('shape_price_open');
      box.append(note);
      box.dataset.key=key;
      I.apply(box);
    }
    for(const el of box.querySelectorAll('input,button'))el.disabled=loading||validationBusy||!!pendingZone;
  }
  var presetCache={key:null,list:[]},presetDrag=null,presetsReady=
    false;/* var : render() peut précéder ce bloc pendant l'initialisation */
  function presetModels(){
    const key=fingerprint+'|'+JSON.stringify(presetOptions)+'|'+JSON.stringify(standardPlan?.pieces.map(p=>[p.ref,p.x,
      p.y,p.rot])||[]);
    if(presetCache.key!==key){
      let list=[];
      try{
        const extra=catalog.length?G.presets(catalog,{
          hidden:presetOptions.hidden,custom:presetOptions.custom,sheet:standardPlan?.pieces
        }):[];
        const sheet=standardPlan?.pieces.length&&standardPlan.pieces.every(p=>p.ready!==false&&!p.custom_shape)?[{kind:
          'sheet',pieces:clone(standardPlan.pieces)}]:[];
        if(extra.length&&sheet.length)list=[...sheet,
          ...extra];/* 1.10.0-rc1 : formes sur mesure ajoutées à la bande, même sans autre modèle */
        const shapes=shapeModels();
        if(shapes.length)list=[...(list.length?list:sheet),...shapes];
      }catch(e){
        list=[];
      }
      presetCache={key,list};
    }
    return presetCache.list;
  }
  function presetBox(pieces){
    const bs=pieces.map(G.bounds);
    return {
      left:Math.min(...bs.map(b=>b.left)),top:Math.min(...bs.map(b=>b.top)),right:Math.max(...bs.map(b=>b.right)),
        bottom:Math.max(...bs.map(b=>b.bottom))
    };
  }
  function presetPlace(model,target){
    const b=presetBox(model.pieces),W=b.right-b.left,D=b.bottom-b.top,r=plan.room,rotation=new Map(catalog.map(m=>[
      m.ref,m.rotation||0]));
    const corners=[[0,0],[r.w-W,0],[0,r.h-D],[r.w-W,r.h-D]].filter(([x,y])=>x>=-1e-6&&y>=-1e-6);
    if(target)corners.sort((a,c)=>Math.hypot(a[0]+W/2-target.x,a[1]+D/2-target.y)-Math.hypot(c[0]+W/2-target.x,c[1]+
      D/2-target.y));
    for(const [x,y] of corners){
      const pieces=model.pieces.map((p,i)=>({
        ...clone(p),id:i+1,x:p.x-b.left+Math.max(0,x),y:p.y-b.top+Math.max(0,y),rotation:rotation.get(p.ref)??p.rotation
      }));
      if(!G.geometryErrors({...plan,pieces}).length)return pieces;
    }
    return null;
  }
  function presetCenter(){
    if(!plan?.pieces.length)return null;
    const b=presetBox(plan.pieces);
    return {x:(b.left+b.right)/2,y:(b.top+b.bottom)/2};
  }
  function applyPreset(i,target=null,confirmed=false){
    if(!plan||loading||validationBusy||pendingZone)return;
    const model=i&&typeof i==='object'?i:presetModels()[i];
    if(!model)return;
    const b=presetBox(model.pieces),pieces=presetPlace(model,target||presetCenter());
    if(!pieces){
      notice='Ce modèle ne tient pas dans la pièce ('+Math.ceil(b.right-b.left)+' × '+Math.ceil(b.bottom-b.top)+
        ' cm) : agrandissez la pièce ou déplacez une zone.';
      render();
      return;
    }
    const shape=list=>JSON.stringify(list.map(p=>[p.ref,p.w,p.d,p.rot]).sort(
      ));/* confirmation seulement si le canapé actuel n'est ni la fiche ni un modèle de la bande (pièces ajoutées, retirées, tournées ou redimensionnées) */
    if(plan.pieces.length&&![standardPlan?.pieces||[],...presetModels().map(m=>m.pieces)].some(l=>shape(l)===shape(
      plan.pieces))&&!plan.pieces.every(p=>p.custom_shape)&&!confirmed){
      askInline(I.text(
        SRC('preset_confirm')),(
        )=>applyPreset(i,target,true));
      return;
    }
    activeZone=null;
    shapeError='';
    change(()=>{
      plan.pieces=pieces;
    });
    if(plan.pieces===pieces){
      activeId=pieces[0]?.id||null;
      showFloating=false;
      notice='Modèle posé : '+presetName(model)+'. Ajustez-le si besoin, puis vérifiez le plan.';
      render();
    }
  }
  function presetThumb(model){
    const b=presetBox(model.pieces),W=b.right-b.left,D=b.bottom-b.top,pad=Math.max(W,D)*.06,t=make('svg',{
      viewBox:`${b.left-pad} ${b.top-pad} ${W+2*pad} ${D+2*pad}`,width:96,height:72,'aria-hidden':'true',focusable:
        'false'
    });
    for(const p of model.pieces)t.append(make('polygon',{
      points:G.polygon(p).map(v=>v.join(',')).join(' '),fill:'#ded2c0',stroke:'#6f6254','stroke-width':Math.max(W,D)/90
    }));
    return t;
  }
  /* Bande des modèles : affichée s'il y a au moins deux modèles (un seul suffit avec des formes sur mesure) ; met aussi à
     jour le bloc des formes. Chaque bouton (vignette, nom, mesures) pose le modèle au clic ou par glisser sur le dessin.
     Boutons reconstruits seulement si la liste ou la langue change ; désactivés pendant chargement, vérification, placement. */
  function renderPresets(){
    if(!presetsReady)return;
    const box=$('#mp-presets'),list=$('#mp-presets-list'),models=plan?presetModels():[],key=presetCache.key+'|'+
      I.language;
    box.hidden=models.length<(Object.keys(shapeOptions).length?1:2);
    renderShape();
    if(box.hidden){
      list.replaceChildren();
      list.dataset.key='';
      return;
    }
    if(list.dataset.key!==key){
      list.replaceChildren();
      models.forEach((m,i)=>{
        const b=presetBox(m.pieces),btn=document.createElement('button');
        btn.type='button';
        btn.className='mp-preset';
        btn.draggable=true;
        btn.dataset.preset=String(i);
        const name=document.createElement('strong'),size=document.createElement('span');
        name.textContent=presetName(m);
        size.textContent=Math.ceil(b.right-b.left)+' × '+Math.ceil(b.bottom-b.top)+' cm';
        btn.append(presetThumb(m),name,size);
        btn.setAttribute('aria-label',(m.kind==='shape'?I.text(presetName(m)):m.kind==='custom'?m.name:I.text(
          PRESET_NAMES[m.kind]))+', '+I.text(
          size.textContent));/* nom et mesures lus séparément */
        btn.onclick=()=>applyPreset(i);
        btn.addEventListener('dragstart',e=>{
          presetDrag=i;
          try{
            e.dataTransfer.setData('text/plain','furnic-preset-'+i);
            e.dataTransfer.effectAllowed='copy';
          }catch(x){}
        });
        btn.addEventListener('dragend',()=>{
          presetDrag=null;
          svg.classList.remove('mp-preset-over');
        });
        list.append(btn);
      });
      list.dataset.key=key;
      I.apply(box);
    }
    for(const btn of list.querySelectorAll('button'))btn.disabled=loading||validationBusy||!!pendingZone;
  }
  svg.addEventListener('dragover',e=>{
    if(presetDrag===null)return;
    e.preventDefault();
    try{
      e.dataTransfer.dropEffect='copy';
    }catch(x){}svg.classList.add('mp-preset-over');
  });
  svg.addEventListener('dragleave',()=>svg.classList.remove('mp-preset-over'));
  svg.addEventListener('drop',e=>{
    if(presetDrag===null)return;
    e.preventDefault();
    const i=presetDrag;
    presetDrag=null;
    svg.classList.remove('mp-preset-over');
    applyPreset(i,coords(e));
  });
  presetsReady=true;
  configureZone();
  root.dataset.furnicPlannerReady='1';
})();
