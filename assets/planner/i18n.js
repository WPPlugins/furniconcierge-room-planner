/* Local language catalogs, no automatic translation service. */
(()=>{
  'use strict';
  const cfg=window.furnicPlanner?.plannerLanguage||{},catalogs=cfg.catalogs||{},enabled=cfg.enabled||['fr'],fr=
    cfg.base||catalogs.fr?.messages||{};
  let language=cfg.default||'fr';
  try{
    const saved=localStorage.getItem('furnic-planner-language');
    if(enabled.includes(saved))language=saved;
  }catch{}
  const escape=s=>s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
  const patterns=Object.entries(fr).map(([key,value])=>{
    const names=[],bits=value.split(/(\{\w+\})/);
    const source=bits.map(v=>{
      const m=v.match(/^\{(\w+)\}$/);
      if(m){
        names.push(m[1]);/* rc90 : {n} = numéro (marques « TB 1 ») */
        return m[1]==='n'?'(\\d+)':'(.*?)';
      }
      return escape(v);
    }).join('');
    return {key,names,re:new RegExp('^'+source+'$','u')};
  }).sort((a,b)=>a.names.length-b.names.length);
  /* 2.1.4 : traduction par clé. Les textes du simulateur sont lus dans le catalogue par leur clé (SRC dans planner.js) ; un texte
     sans valeur retrouve sa clé directement (première clé du catalogue, comme la reconnaissance), sans parcourir les phrases. La
     reconnaissance reste pour les textes avec valeurs et ceux venus d'ailleurs (serveur, extensions). */
  const keys=new Map();
  for(const p of patterns)if(!p.names.length&&!keys.has(fr[p.key]))keys.set(fr[p.key],p.key);
  function t(key,values={}){
    const template=catalogs[language]?.messages[key]??fr[key]??key;
    return template.replace(/\{(\w+)\}/g,(match,name)=>Object.hasOwn(values,name)?String(values[name]):(name==='store'?
      String(window.furnicPlanner?.plannerLanguage?.brand?.names?.fr||''):
      match)/* 2.0.0-rc2 : boutique de la 2D */);
  }
  function known(value,depth){
    if(keys.has(value))return t(keys.get(value));
    for(const p of patterns){
      const match=value.match(p.re);
      if(!match)continue;
      const values={};
      p.names.forEach((name,i)=>values[name]=text(match[i+1],depth+1));
      return t(p.key,values);
    }
    return null;
  }
// rc90 : messages réunis par « · » et noms de zones qui contiennent eux-mêmes « · » (« Porte · cuisine »).
// Chaque message est le plus court groupe de morceaux reconnu, prolongé par les morceaux suivants qui ne commencent aucun message
// (suite d'un nom). Dans une valeur (nom de zone…), un morceau non reconnu veut dire que c'est un nom : il est gardé tel quel.
  function text(value,depth=0){
    if(depth>4)return value;
    if(!value.includes(' · '))return known(value,depth)??value;
    const parts=value.split(' · ');
 // au-delà de 8 morceaux (longues listes), chaque morceau seul, comme avant la rc90.
    if(parts.length>8)return parts.map(v=>known(v,depth)??v).join(' · ');
    const memo=new Map(),seen=new Map(),k=x=>{
      if(!memo.has(x))memo.set(x,known(x,depth));
      return memo.get(x);
    },join=(a,b)=>parts.slice(a,b+1).join(' · '),starts=a=>{
      if(!seen.has(a)){
        let r=false;
        for(let b=a;b<parts.length&&!r;b++)r=k(join(a,b))!==null;
        seen.set(a,r);
      }
      return seen.get(a);
    },out=[];
    let unknown=false;
    for(let i=0;i<parts.length;
    ){
      let end=-1;
      for(let j=i;j<parts.length;j++)if(k(join(i,j))!==null){
        end=j;
        break;
      }
      if(end<0){
        out.push(parts[i]);
        unknown=true;
        i++;
        continue;
      }while(end+1<parts.length&&!starts(end+1)&&k(join(i,end+1))!==null)end++;
      out.push(k(join(i,end)));
      i=end+1;
    }
    return depth>0&&unknown?value:out.join(' · ');
  }
  const seen=new WeakMap();
  function apply(root){
    const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT);
    let n;
    while(n=walker.nextNode()){
      if(n.parentElement?.closest('script,style,option[data-product-label],.furnic-plan-extension'))continue;
      const old=seen.get(n),value=n.nodeValue;
      if(!value.trim())continue;
      const source=old&&old.result===value?old.source:value,result=text(source);
      seen.set(n,{source,result});
      n.nodeValue=result;
    }
    for(const el of root.querySelectorAll('[aria-label],[placeholder]'))for(const attr of ['aria-label','placeholder']){
      if(!el.hasAttribute(attr)||el.closest('.furnic-plan-extension'))continue;
      const k='data-fr-'+attr,current=el.getAttribute(attr);
      if(!el.hasAttribute(k)||el.getAttribute('data-last-'+attr)!==current)el.setAttribute(k,current);
      const translated=text(el.getAttribute(k));
      el.setAttribute(attr,translated);
      el.setAttribute('data-last-'+attr,translated);
    }
    root.lang=language;
    root.dir=catalogs[language]?.direction||'ltr';
    root.querySelector('#mp-stage')?.setAttribute('dir','ltr');
    root.querySelector('#mp-floating')?.setAttribute('dir',root.dir);
    for(const input of root.querySelectorAll('input[type="number"]'))input.dir='ltr';
  }
// Chat-driven opening must not overwrite the independent planner preference.
  function set(code,options={}){
    if(!enabled.includes(code))return;
    language=code;
    if(options.persist===false)return;
    try{
      localStorage.setItem('furnic-planner-language',code);
    }catch{}
  }
/* 2.0.0-rc6 (J3) : langue de l'extension hôte (le chat) par l'interface déclarée par la 2D, window.furnicPlannerHost */function followChat(
  ){
    const current=window.furnicPlannerHost?.language?.();
    if(typeof current!=='string'||!current)return language;
    const requested=current.toLowerCase().split(/[-_]/)[0];
    const fallback=enabled.includes('fr')?'fr':(enabled.includes(cfg.default)?cfg.default:enabled[0]);
    set(enabled.includes(requested)?requested:fallback,{persist:false});
    return language;
  }
  window.FurnicPlannerLanguage={
    t,text,apply,enabled,catalogs,followChat,get language(){
      return language;
    },set
  };
})();
