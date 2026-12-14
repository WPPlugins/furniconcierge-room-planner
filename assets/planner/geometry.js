/* FurniConcierge geometry: centimetres, convex polygons, quarter-turns. No product data. */
(function(g){
  'use strict';
  const EPS=.01, near=(a,b)=>Math.abs(a-b)<EPS;
  function point(p,x,y){
    let a;
    switch(p.rot){
      case 90:a=[p.d-y,x];
      break;
      case 180:a=[p.w-x,p.d-y];
      break;
      case 270:a=[y,p.w-x];
      break;
      default:a=[x,y];
    }
    return [a[0]+p.x,a[1]+p.y];
  }
  function polygon(p){
    if(p.shape==='round'||p.shape==='oval'){
      const n=64,k=1/Math.cos(Math.PI/n);
      return Array.from({length:n},(_,i)=>{
        const a=(i+.5)*2*Math.PI/n;
        return point(p,p.w/2+p.w/2*k*Math.cos(a),p.d/2+p.d/2*k*Math.sin(a));
      });
    }
    let v=[[0,0],[p.w,0]];
    if(p.shape==='bevel')v.push([p.w,p.d-p.cut_y],[p.w-p.cut_x,p.d]);
    else v.push([p.w,p.d]);
    v.push([0,p.d]);
    return v.map(a=>point(p,...a));
  }
  function overlap(a,b){
    for(const poly of [a,b])for(let i=0;i<poly.length;i++){
      const q=poly[i],r=poly[(i+1)%poly.length],axis=[q[1]-r[1],r[0]-q[0]],len=Math.hypot(...axis);
      if(!len)continue;
      const A=a.map(v=>(v[0]*axis[0]+v[1]*axis[1])/len),B=b.map(v=>(v[0]*axis[0]+v[1]*axis[1])/len);
      if(Math.max(...A)<=Math.min(...B)+EPS||Math.max(...B)<=Math.min(...A)+EPS)return false;
    }
    return true;
  }
  function touching(a,b){
    for(let i=0;i<a.length;i++)for(let j=0;j<b.length;j++){
      const u=a[i],v=a[(i+1)%a.length],q=b[j],r=b[(j+1)%b.length],dx=v[0]-u[0],dy=v[1]-u[1],len=Math.hypot(dx,dy);
      if(!len)continue;
      const cross=t=>Math.abs(dx*(t[1]-u[1])-dy*(t[0]-u[0]))/len;
      if(cross(q)>EPS||cross(r)>EPS)continue;
      const proj=t=>((t[0]-u[0])*dx+(t[1]-u[1])*dy)/len;
      const x=proj(q),y=proj(r);
      if(Math.min(len,Math.max(x,y))-Math.max(0,Math.min(x,y))>EPS)return true;
    }
    return false;
  }
  function bounds(p){
    const v=polygon(p);
    return {
      left:Math.min(...v.map(q=>q[0])),right:Math.max(...v.map(q=>q[0])),top:Math.min(...v.map(q=>q[1])),bottom:
        Math.max(...v.map(q=>q[1]))
    };
  }
  function ports(p){
    const k=p.join||p.d,defs={
      L:[[0,0],[0,Math.min(k,p.d)],[-1,0]],R:[[p.w,0],[p.w,Math.min(k,p.shape==='bevel'?p.d-p.cut_y:p.d)],[1,0]],B:[[0,
        p.d],[p.shape==='bevel'?p.w-p.cut_x:p.w,p.d],[0,1]],T:[[0,0],[p.w,0],[0,-1]]
    };
    return String(p.ports||'').split('').filter(s=>defs[s]).map(s=>{
      const [u,v,n]=defs[s],a=point(p,...u),b=point(p,...v),t=p.rot*Math.PI/180;
      return {
        key:s,a,b,n:[Math.round(n[0]*Math.cos(t)-n[1]*Math.sin(t)),Math.round(n[0]*Math.sin(t)+n[1]*Math.cos(t))],len:
          Math.hypot(a[0]-b[0],a[1]-b[1]),mid:[(a[0]+b[0])/2,(a[1]+b[1])/2]
      };
    });
  }
  function compatible(a,b){
    return near(a.len,b.len)&&a.n[0]===-b.n[0]&&a.n[1]===-b.n[1];
  }
  function connections(p,pieces){
    const found=[];
    for(const q of pieces){
      if(q.id===p.id)continue;
      for(const a of ports(p))for(const b of ports(q))if(compatible(a,b)&&Math.hypot(a.mid[0]-b.mid[0],a.mid[1]-b.mid[
        1])<EPS)found.push({port:a.key,id:q.id,other:b.key});
    }
    return found;
  }
  function rect(x,y,w,d){
    return [[x,y],[x+w,y],[x+w,y+d],[x,y+d]];
  }
// rc84 : mur libre (cloison) — départ (x, y), longueur, angle en degrés (0° vers la droite, 90° vers le bas), épaisseur centrée.
  function partitionPoints(z){
    const a=z.angle*Math.PI/180,c=Math.cos(a),s=Math.sin(a),h=z.thickness/2,r=v=>Math.round(v*1e6)/1e6,P=(t,n)=>[r(z.x+
      c*t-s*n),r(z.y+s*t+c*n)];
    return [P(0,-h),P(z.length,-h),P(z.length,h),P(0,h)];
  }
// rc93 : meuble TV libre — centre (cx, cy), largeur w, profondeur d, angle rot en degrés (quelconque). Dos = côté arrière (y local
// négatif), écran vers +y local. Ancien format {wall, offset} (meuble collé à un mur droit) : lu et converti à l'identique (tvFromWall).
  const R6=v=>Math.round(v*1e6)/1e6,deg360=v=>R6(((v%360)+360)%360);
  function tvPoints(z){
    const a=z.rot*Math.PI/180,c=Math.cos(a),s=Math.sin(a),hw=z.w/2,hd=z.d/2;
    return [[-hw,-hd],[hw,-hd],[hw,hd],[-hw,hd]].map(([x,y])=>[R6(z.cx+x*c-y*s),R6(z.cy+x*s+y*c)]);
  }
  function tvFromWall(z,room){
    if(!z||z.type!=='tv'||z.wall===undefined)return z;
    const w=z.w,d=z.d,m={
      top:[z.offset+w/2,d/2,0],bottom:[z.offset+w/2,room.h-d/2,180],left:[d/2,z.offset+w/2,270],right:[room.w-d/2,
        z.offset+w/2,90]
    }
    [z.wall];
    if(!m)return z;
    const out={...z};
    delete out.wall;
    delete out.offset;
    return Object.assign(out,{cx:R6(m[0]),cy:R6(m[1]),rot:m[2]});
  }
// Murs où le meuble TV peut se coller : murs de la pièce (sans les parties retirées par un coin coupé), murs en biais des coins coupés,
// deux faces de chaque mur libre. n = normale unitaire vers la pièce (côté où se trouve l'écran).
  function wallSegments(plan,skip=-1){
    const W=plan.room.w,H=plan.room.h,zones=plan.zones||[],seg=[],cuts={};
    for(const z of zones)if(z.type==='cut')cuts[z.corner]=z;
    const top=[cuts.tl?cuts.tl.a:0,W-(cuts.tr?cuts.tr.a:0)],bottom=[cuts.bl?cuts.bl.a:0,W-(cuts.br?cuts.br.a:0)],left=[
      cuts.tl?cuts.tl.b:0,H-(cuts.bl?cuts.bl.b:0)],right=[cuts.tr?cuts.tr.b:0,H-(cuts.br?cuts.br.b:0)];
    if(top[1]>top[0])seg.push({wall:'top',a:[top[0],0],b:[top[1],0],n:[0,1]});
    if(right[1]>right[0])seg.push({wall:'right',a:[W,right[0]],b:[W,right[1]],n:[-1,0]});
    if(bottom[1]>bottom[0])seg.push({wall:'bottom',a:[bottom[0],H],b:[bottom[1],H],n:[0,-1]});
    if(left[1]>left[0])seg.push({wall:'left',a:[0,left[0]],b:[0,left[1]],n:[1,0]});
    zones.forEach((z,i)=>{
      if(i===skip)return;
      if(z.type==='cut'){
        const v=zonePolygon(z,plan.room),a=v[1],b=v[2],L=Math.hypot(b[0]-a[0],b[1]-a[1]);
        if(!L)return;
        let n=[-(b[1]-a[1])/L,(b[0]-a[0])/L];
        const m=[(a[0]+b[0])/2-v[0][0],(a[1]+b[1])/2-v[0][1]];
        if(n[0]*m[0]+n[1]*m[1]<0)n=[-n[0],-n[1]];
        seg.push({wall:'cut',a,b,n});
      }
      if(z.type==='partition'){
        const v=partitionPoints(z),t=z.angle*Math.PI/180,p=[-Math.sin(t),Math.cos(t)];
        seg.push({wall:'partition',a:v[0],b:v[1],n:[-p[0],-p[1]]},{wall:'partition',a:v[3],b:v[2],n:p});
      }
    });
    return seg;
  }
// Aimantation : à moins de 35 cm d'un mur (centre du meuble au plus à une demi-largeur au-delà de ses bouts), le dos se colle et
// le meuble s'oriente ; null si aucun mur proche. Le résultat {cx, cy, rot, on} : on = mur collé (pour le message).
  function snapTv(plan,i,z,
    ok){/* ok(position) facultatif ; la position permise la plus proche est retenue */
    const found=[];
    for(const g of wallSegments(plan,i)){
      const L=Math.hypot(g.b[0]-g.a[0],g.b[1]-g.a[1]);
      if(L<z.w-1e-9)continue;
      const u=[(g.b[0]-g.a[0])/L,(g.b[1]-g.a[1])/L],q=[z.cx-g.a[0],z.cy-g.a[1]],t=q[0]*u[0]+q[1]*u[1],dist=q[0]*g.n[0]+
        q[1]*g.n[1];
      if(t<-z.w/2||t>L+z.w/2||dist<-10||dist>z.d/2+35)continue;
      const tc=Math.max(z.w/2,Math.min(L-z.w/2,t)),score=Math.abs(dist-z.d/2);
      found.push({
        score,cx:R6(g.a[0]+u[0]*tc+g.n[0]*z.d/2),cy:R6(g.a[1]+u[1]*tc+g.n[1]*z.d/2),rot:deg360(Math.atan2(-g.n[0],g.n[
          1])*180/Math.PI),on:g.wall
      });
    }
    found.sort((a,b)=>a.score-b.score);
    const best=found.find(c=>!ok||ok(c));
    if(!best)return null;
    const out={...best};
    delete out.score;
    return out;
  }
// nouvelle largeur ou profondeur d'un meuble TV libre. Profondeur : dos gardé en place. Largeur : centrée, sinon
// glissée le long du dos jusqu'à la première position sans erreur nouvelle ; sinon {error} avec la largeur possible (comme fitZone).
  function fitTv(plan,i,key,value){
    const old=plan.zones[i],tally=new Map();
    for(const e of geometryErrors(plan))tally.set(e,(tally.get(e)||0)+1);
    const fresh=z=>{
      const seen=new Map();
      return geometryErrors({...plan,zones:plan.zones.map((v,j)=>j===i?z:v)}).filter(e=>{
        const n=(seen.get(e)||0)+1;
        seen.set(e,n);
        return n>(tally.get(e)||0);
      });
    };
    const t=old.rot*Math.PI/180,u=[Math.cos(t),Math.sin(t)],f=[-Math.sin(t),Math.cos(t)],at=(w,s)=>({...old,w,cx:R6(
      old.cx+u[0]*s),cy:R6(old.cy+u[1]*s)});
    if(key==='d'){
      const h=(value-old.d)/2,next={...old,d:value,cx:R6(old.cx+f[0]*h),cy:R6(old.cy+f[1]*h)},e=fresh(next);
      return e.length?{error:e[0]}:{zone:next,moved:false};
    }
 /* budget de 150 ms comme fitZone / resize ; au-delà, la recherche s'arrête (largeur prudente) */const until=
   Date.now()+150;
    const fits=w=>{
      if(!fresh(at(w,0)).length)return 0;
      for(let s=.5;s<=w+1e-9;s+=.5){
        if(Date.now()>until)return null;
        for(const k of [-s,s])if(!fresh(at(w,k)).length)return k;
      }
      return null;
    };
    const k=fits(value);
    if(k!==null)return {zone:at(value,k),moved:k!==0};
    const reason=fresh(at(value,0))[0]||'';
    let lo=old.w,hi=value;
    if(fits(lo)===null)return {error:reason};
    for(let n=0;n<14&&hi-lo>.05;n++){
      if(Date.now()>until)break;
      const m=(lo+hi)/2;
      if(fits(m)!==null)lo=m;
      else hi=m;
    }
    let limit=Math.floor(lo*10+1e-6)/10;
    const up=Math.round((limit+.1)*10)/10;/* un peu au-delà de la limite, arrondi au millimètre */
    if(up<=value&&Date.now()<=until&&fits(up)!==null)limit=up;
    return {
      error:'Pas assez de place : largeur possible ici jusqu’à {max} cm ({reason}).'.replace('{max}',String(
        limit)).replace('{reason}',()=>reason)
    };
  }
  function zonePolygon(z,room){
    if(z.type==='partition')return partitionPoints(z);
    if(z.type==='cut'){
      const W=room.w,H=room.h,a=z.a,b=z.b;
      return z.corner==='tr'?[[W,0],[W,b],[W-a,0]]:z.corner==='bl'?[[0,H],[0,H-b],[a,H]]:z.corner==='br'?[[W,H],[W-a,H],
        [W,H-b]]:[[0,0],[a,0],[0,b]];
    }
    if(z.type==='table')return polygon({...z,shape:z.shape||'rect',rot:z.rot||0});
    if(z.type==='tv'&&z.wall===undefined)return tvPoints(z);
    if(z.type==='tv'){
      const d=z.d;
      return z.wall==='left'?rect(0,z.offset,d,z.w):z.wall==='right'?rect(room.w-d,z.offset,d,z.w):rect(z.offset,
        z.wall==='bottom'?room.h-d:0,z.w,d);
    }
    if(z.type!=='door')return rect(z.x,z.y,z.w,z.d);
    let x=z.offset,y=0,w=z.w,d=z.clearance;
    if(z.wall==='bottom'){
      y=room.h-d;
    }
    if(z.wall==='left'){
      x=0;
      y=z.offset;
      w=z.clearance;
      d=z.w;
    }
    if(z.wall==='right'){
      x=room.w-z.clearance;
      y=z.offset;
      w=z.clearance;
      d=z.w;
    }
    return rect(x,y,w,d);
  }
  function geometryErrors(plan){
    const errors=[];
    const {pieces,room,zones=[]}=plan;
    for(const p of pieces){
      const v=polygon(p);
      if(v.some(([x,y])=>x<-EPS||y<-EPS||x>room.w+EPS||y>room.h+EPS))errors.push('Élément '+p.id+' hors de la pièce');
      for(const q of pieces)if(q.id>p.id){
        const other=polygon(q);
        if(overlap(v,other))errors.push('Chevauchement '+p.id+' / '+q.id);
        else if(touching(v,other)&&!connections(p,[q]).length)errors.push('Contact sans raccord compatible '+p.id+' / '+
          q.id);
      }
      for(const z of zones)if(overlap(v,zonePolygon(z,room)))errors.push('Élément '+p.id+' dans '+z.label);
    }
    for(let i=0;i<zones.length;i++)for(let j=i+1;j<zones.length;j++){
      const a=zones[i],b=zones[j],w=a.type==='partition'?a:b.type==='partition'?b:null,o=w===a?b:a;
      if(w&&['door','passage'].includes(o.type)&&overlap(zonePolygon(a,room),zonePolygon(b,room)))errors.push(
        'Mur libre sur une zone à garder libre : '+w.label+' / '+o.label);
    }
    for(let i=0;i<zones.length;i++)for(let j=i+1;j<zones.length;j++){
      const a=zones[i],b=zones[j];
      if(a.type!=='cut'&&b.type!=='cut')continue;
      const c=a.type==='cut'?a:b,o=c===a?b:a;
      if(!['door','cut'].includes(o.type)||!overlap(zonePolygon(a,room),zonePolygon(b,room)))continue;
      errors.push(o.type==='door'?'Mur coupé : '+o.label+' touche la partie de mur supprimée ('+c.label+')':
        'Coins coupés qui se chevauchent : '+a.label+' / '+b.label);
    }
    for(let i=0;i<zones.length;i++)for(let j=i+1;j<zones.length;j++)if((['tv','table'].includes(zones[i].type)||['tv',
      'table'].includes(zones[j].type))&&overlap(zonePolygon(zones[i],room),zonePolygon(zones[j],room)))errors.push(
      'Meuble en collision avec '+zones[j].label+' / '+zones[i].label);
    for(const z of zones)if(zonePolygon(z,room).some(([x,y])=>x<-EPS||y<-EPS||x>room.w+EPS||y>room.h+EPS))errors.push(
      'Zone hors de la pièce : '+z.label);
    return errors;
  }
  /* Recherche d'une place dans un plan SANS erreur : geometryErrors ne juge que des éléments seuls et des paires qui se
     touchent, donc un élément ajouté n'a besoin d'être jugé qu'avec les pièces et les zones proches de lui (à 1 cm). Les
     boîtes du plan sont calculées une seule fois et la pièce ajoutée est jugée paire par paire avec chaque voisine (les
     voisines entre elles sont déjà sans erreur) ; piece(p) / zone(z) : vrai si l'ajout ne crée aucune erreur. */
  function placeChecker(plan){
    const room=plan.room,box=v=>({
      left:Math.min(...v.map(q=>q[0])),right:Math.max(...v.map(q=>q[0])),top:Math.min(...v.map(q=>q[1])),bottom:Math.max(
        ...v.map(q=>q[1]))
    });
    const near=(a,b)=>!(a.right<b.left-1||b.right<a.left-1||a.bottom<b.top-1||b.bottom<a.top-1);
    const pieces=plan.pieces.map(q=>[q,bounds(q)]),zones=(plan.zones||[]).map(z=>[z,box(zonePolygon(z,room))]);
    const around=b=>[pieces.filter(e=>near(e[1],b)).map(e=>e[0]),zones.filter(e=>near(e[1],b)).map(e=>e[0])];
    return {
      piece:p=>{
        const [ps,zs]=around(bounds(p));
        return !geometryErrors({...plan,pieces:[p],zones:zs}).length&&ps.every(q=>!geometryErrors({...plan,pieces:[q,p],
          zones:[]}).length);
      },
      zone:z=>{
        const [ps,zs]=around(box(zonePolygon(z,room)));
        return !geometryErrors({...plan,pieces:[],zones:[...zs,z]}).length&&ps.every(q=>!geometryErrors({...plan,pieces:[q],
          zones:[z]}).length);
      }
    };
  }
  function assemblyErrors(plan){
    const errors=[];
    for(const p of plan.pieces){
      if(!p.ready){
        errors.push('Règles de la fiche produit à confirmer : '+p.label);
        continue;
      }
      const links=connections(p,plan.pieces),ps=ports(p);
      if(!p.standalone&&!links.length){
        errors.push('Module à raccorder : '+p.label);
        continue;
      }
      if(p.standalone&&!links.length)continue;
      if(!ps.length&&!p.standalone){
        errors.push('Raccords manquants : '+p.label);
        continue;
      }
      for(const a of ps)if(links.filter(c=>c.port===a.key).length>1)errors.push('Raccord '+a.key+' à compléter : '+
        p.label);
    }
    return errors;
  }
  function snap(p,plan,distance=12){
    let best=null;
    for(const q of plan.pieces){
      if(q.id===p.id)continue;
      const occupied=connections(q,plan.pieces.filter(v=>v.id!==p.id)).map(v=>v.port);
      for(const a of ports(p))for(const b of ports(q)){
        if(occupied.includes(b.key)||!compatible(a,b))continue;
        const dx=b.mid[0]-a.mid[0],dy=b.mid[1]-a.mid[1],dist=Math.hypot(dx,dy);
        if(dist>distance||best&&dist>=best.dist)continue;
        const candidate={...p,x:p.x+dx,y:p.y+dy};
        const test={...plan,pieces:plan.pieces.map(v=>v.id===p.id?candidate:v)};
        if(!geometryErrors(test).length)best={p:candidate,dist};
      }
    }
    return best?best.p:p;
  }
  function independent(items,room){
    for(const mode of ['face','line','rows','grid']){
      let x=0,y=0,col=0,prior=0;
      const pieces=items.map((m,i)=>{
        const p={...m,id:i+1,rot:0,x:0,y:0};
        if(mode==='face'){
          if(i%2===0){
            if(i)col+=Math.max(items[i-2].w,items[i-1].w)+20;
            p.x=col;
          }else{
            p.x=col;
            p.y=items[i-1].d+150;
            p.rot=180;
          }
        }else if(mode==='line'){
          p.x=x;
          x+=p.w+20;
        }else if(mode==='rows'){
          p.y=y;
          y+=p.d+150;
        }else{
          if(x+p.w>room.w&&x){
            x=0;
            y+=prior+150;
            prior=0;
          }
          p.x=x;
          p.y=y;
          x+=p.w+20;
          prior=Math.max(prior,p.d);
        }
        return p;
      });
      const candidate={room,pieces,zones:[]};
      if(!geometryErrors(candidate).length&&!usageErrors(candidate).length)return pieces;
    }
    return null;
  }
  // Assemble automatiquement les pièces dans l'ordre reçu (ids 1..n) : avec un angle, les pièces d'avant s'accrochent sous
  // lui et celles d'après à sa droite, par raccords compatibles sans chevauchement ; sans angle, alignement de gauche à
  // droite (raccord L/R, 20 cm d'écart pour une pièce indépendante). Pièces non raccordées posées à droite ; tout décalé à 10 cm.
  function assemble(items){
    const pieces=items.map((p,i)=>({...p,id:i+1,x:0,y:0,rot:p.rotation||0}));
    const ci=pieces.findIndex(p=>p.type==='corner');
    let placed=[];
    if(ci>=0){
      const corner=pieces[ci];
      placed=[corner];
      function attach(p,q){
        for(const rot of [p.rotation||0,0,90,180,270]){
          const candidate={...p,rot};
          const busy=connections(q,placed).map(c=>c.port);
          for(const b of ports(q)){
            if(busy.includes(b.key))continue;
            for(const a of ports(candidate)){
              if(!compatible(a,b))continue;
              const n={
                ...candidate,x:candidate.x+b.mid[0]-a.mid[0],y:candidate.y+b.mid[1]-a.mid[1]
              };
              if(!placed.some(o=>overlap(polygon(n),polygon(o)))){
                Object.assign(p,n);
                placed.push(p);
                return true;
              }
            }
          }
        }
        return false;
      }
// The confirmed reference has its preceding run below the corner, then runs right.
      for(let i=ci-1;i>=0;i--){
        if(i===ci-1)pieces[i].rotation=270;
        if(!attach(pieces[i],pieces[i+1]))break;
      }
      for(let i=ci+1;i<pieces.length;i++)if(!attach(pieces[i],pieces[i-1]))break;
    }else {
      for(let i=0;i<pieces.length;i++){
        const p=pieces[i];
        p.x=i?bounds(pieces[i-1]).right+(p.standalone||pieces[i-1].standalone?20:0):0;
        if(i&&ports(p).length&&ports(pieces[i-1]).length){
          const a=ports(p).find(x=>x.key==='L'),b=ports(pieces[i-1]).find(x=>x.key==='R');
          if(a&&b&&compatible(a,b)){
            p.x+=b.mid[0]-a.mid[0];
            p.y+=b.mid[1]-a.mid[1];
          }
        }
        placed.push(p);
      }
    }
    let far=Math.max(0,...placed.map(p=>bounds(p).right))+20;
    for(const p of pieces)if(!placed.includes(p)){
      p.x=far;
      p.y=0;
      far+=bounds(p).right-p.x+20;
    }
    const minX=Math.min(0,...pieces.map(p=>bounds(p).left)),minY=Math.min(0,...pieces.map(p=>bounds(p).top));
    for(const p of pieces){
      p.x+=10-minX;
      p.y+=10-minY;
    }
    return pieces;
  }
// Resize a connected group without changing the room or its assembly graph.
// rc82 : seules les erreurs nouvelles bloquent (une erreur déjà présente ailleurs ne fige plus l'éditeur) ; si la mesure amène un
// raccord compatible libre à moins de DOCK cm d'un autre groupe, ce groupe est recalé et raccordé (comme l'aimantation d'un
// déplacement) ; sinon le refus donne la mesure possible.
  const DOCK=1;
  function component(id,pieces){
    const seen=new Set([id]),queue=[id];
    for(let i=0;i<queue.length;i++){
      const p=pieces.find(v=>v.id===queue[i]);
      for(const c of connections(p,pieces))if(!seen.has(c.id)){
        seen.add(c.id);
        queue.push(c.id);
      }
    }
    return seen;
  }
  function dock(plan,pieces,group,before=new Set(geometryErrors(plan))){
    let best=null;
    for(const p of pieces){
      if(!group.has(p.id))continue;
      const used=connections(p,pieces).map(c=>c.port);
      for(const a of ports(p)){
        if(used.includes(a.key))continue;
        for(const q of pieces){
          if(group.has(q.id))continue;
          const busy=connections(q,pieces).map(c=>c.port);
          for(const b of ports(q)){
            if(busy.includes(b.key)||!compatible(a,b))continue;
            const dx=a.mid[0]-b.mid[0],dy=a.mid[1]-b.mid[1],dist=Math.hypot(dx,dy);
            if(dist>DOCK+EPS||best&&dist>=best.dist)continue;
            const moving=component(q.id,pieces),moved=pieces.map(v=>moving.has(v.id)?{...v,x:v.x+dx,y:v.y+dy}:v);
            if(!geometryErrors({...plan,pieces:moved}).some(e=>!before.has(e))&&connections(moved.find(v=>v.id===p.id),
              moved).some(c=>c.id===q.id))best={moved,dist};
          }
        }
      }
    }
    return best?best.moved:null;
  }
// rc83 : angle du mur en biais avec le mur haut / bas, au dixième de degré.
  function cutAngle(a,b){
    return Math.round(Math.atan2(b,a)*1800/Math.PI)/10;
  }
// rc83 : nouvelle mesure d'une zone. Si elle dépasse la pièce ou touche un élément, la zone glisse le long de son axe (mur pour une
// porte ou un meuble TV, x / y pour un obstacle ou un passage) en gardant la place qu'elle occupait ; sinon refus avec la mesure
// possible ici. Comme change(), seules les erreurs nouvelles comptent. Retour : {zone, moved} ou {error}.
  function fitZone(plan,i,next,key){
    const room=plan.room,old=plan.zones[i],tally=new Map();
    for(const e of geometryErrors(plan))tally.set(e,(tally.get(e)||0)+1);
 // erreurs comptées une à une — deux zones au même nom donnent le même texte d'erreur.
    const fresh=z=>{
      const seen=new Map();
      return geometryErrors({...plan,zones:plan.zones.map((v,j)=>j===i?z:v)}).filter(e=>{
        const n=(seen.get(e)||0)+1;
        seen.set(e,n);
        return n>(tally.get(e)||0);
      });
    };
    const same=!!old&&old.type===next.type&&old.wall===next.wall&&Number.isFinite(old[key]);
    const pos=['door','tv'].includes(next.type)?(key==='w'?'offset':null):['obstacle','passage'].includes(next.type)?(
      key==='w'?'x':key==='d'?'y':null):null;
    const alongX=pos==='x'||pos==='offset'&&['top','bottom'].includes(next.wall),len=alongX?room.w:room.h;
    const others=[...plan.pieces.map(polygon),...plan.zones.filter((_,j)=>j!==i).map(q=>zonePolygon(q,room))].map(v=>
      v.map(p=>alongX?[p[0],p[1]]:[p[1],p[0]]));
 // étendue exacte d'une forme dans la bande occupée par la zone (formes rondes, biseaux, coins coupés).
    const extent=(v,b0,b1)=>{
      let pts=v;
      for(const [lim,sign] of [[b0,1],[b1,-1]]){
        const out=[];
        for(let k=0;k<pts.length;k++){
          const P=pts[k],Q=pts[(k+1)%pts.length],dp=(P[1]-lim)*sign,dq=(Q[1]-lim)*sign;
          if(dp>=0)out.push(P);
          if((dp>=0)!==(dq>=0)){
            const t=dp/(dp-dq);
            out.push([P[0]+t*(Q[0]-P[0]),P[1]+t*(Q[1]-P[1])]);
          }
        }
        pts=out;
        if(!pts.length)return null;
      }
      const c=pts.map(p=>p[0]);
      return [Math.min(...c),Math.max(...c)];
    };
    const attempt=ext=>{
      const z={...next,[key]:ext};
      if(!fresh(z).length)return {zone:z,moved:false};
      if(!pos||!same||ext<=old[key]||ext>len+1e-9)return null;
  // jamais de position négative.
      const start=old[pos],lo=Math.max(0,start+old[key]-ext),hi=Math.min(len-ext,start);
      if(hi<-1e-9||lo>hi+1e-9)return null;
      const band=zonePolygon(z,room).map(p=>alongX?p[1]:p[0]),b0=Math.min(...band),b1=Math.max(...band),list=[lo,hi];
      for(const v of others){
        const e=extent(v,b0,b1);
        if(e)list.push(e[1],e[0]-ext);
      }
      const tries=list.filter(c=>c>=lo-EPS&&c<=hi+EPS).map(c=>Math.max(0,Math.round(Math.min(hi,Math.max(lo,
        c))*100)/100));
      for(const c of [...new Set(tries)].sort((x,y)=>Math.abs(x-start)-Math.abs(y-start))){
        const moved={...z,[pos]:c};
        if(!fresh(moved).length)return {zone:moved,moved:Math.abs(c-next[pos])>EPS};
      }
      return null;
    };
    const first=attempt(next[key]);
    if(first)return first;
    const reason=fresh(next)[0]||'Zone hors de la pièce : '+next.label;
    if(!same||next[key]<=old[key]||!attempt(old[key]))return {error:reason};
    const until=Date.now()+150;
    let lo=old[key],hi=next[key],timeout=false;
    for(let k=0;k<24&&hi-lo>.05;k++){
      if(Date.now()>until){
        timeout=true;
        break;
      }
      const mid=(lo+hi)/2;
      if(attempt(mid))lo=mid;
      else hi=mid;
    }
    if(timeout)return {error:reason};
    let limit=Math.floor(lo*10+1e-6)/10;
    const up=Math.round((limit+.1)*10)/10;
    if(up<=next[key]&&attempt(up))limit=up;
    return {
      error:(key==='w'?'Pas assez de place : largeur possible ici jusqu’à {max} cm ({reason}).':
        'Pas assez de place : mesure possible ici jusqu’à {max} cm ({reason}).').replace('{max}',()=>String(
        limit)).replace('{reason}',()=>reason)
    };
  }
  function resize(plan,id,key,value,allowDraft=false){
    const before=new Set(geometryErrors(plan)),r=resizeCore(plan,id,key,value,allowDraft,before);
    if(!r.fresh)return r;
    const docked=dock(plan,r.pieces,r.group,before);
    if(docked)return {pieces:docked};
    const orig=plan.pieces.find(p=>p.id===id)[key],ok=v=>{
      const t=resizeCore(plan,id,key,v,allowDraft,before);
      return !t.error&&(!t.fresh||!!dock(plan,t.pieces,t.group,before));
    };
 // budget de calcul (~150 ms) pour les gros plans ; au-delà, refus sans mesure possible.
    const until=Date.now()+150;
    let lo=orig,hi=value,timeout=false;
    for(let i=0;i<24&&Math.abs(hi-lo)>.05;i++){
      if(Date.now()>until){
        timeout=true;
        break;
      }
      const mid=(lo+hi)/2;
      if(ok(mid))lo=mid;
      else hi=mid;
    }
    const up=value>orig,step=up?.1:-.1;
    let limit=up?Math.floor(lo*10+1e-6)/10:Math.ceil(lo*10-1e-6)/10;
    if(!timeout&&(up?limit+step<=value:limit+step>=value)&&ok(Math.round((limit+step)*10)/10))limit=Math.round((limit+
      step)*10)/10;
    const known=!timeout&&Math.abs(limit-orig)>EPS&&ok(limit);
 // les repères sont remplis du plus spécifique au plus général, sans motifs « $ » (nom de zone saisi par le client).
    return {
      error:known?(up?
        '{reason} : libérez cet espace avant de modifier la mesure. Mesure possible ici : jusqu’à {max} cm.':
        '{reason} : libérez cet espace avant de modifier la mesure. Mesure possible ici : à partir de {min} cm.').replace(
        up?'{max}':'{min}',()=>String(limit)).replace('{reason}',()=>r.fresh):r.fresh+
        ' : libérez cet espace avant de modifier la mesure.'
    };
  }
  // Change la largeur (key « w ») ou la profondeur (« d ») de la pièce id dans une copie des pièces : limites et dimension
  // modifiable contrôlées, groupe raccordé recalé autour de l'angle (ou de la 1re pièce), tous les raccords gardés, groupe
  // ramené dans la pièce. Renvoie {error}, {pieces} ou {fresh, pieces, group} si une erreur géométrique nouvelle apparaît ;
  // « known » : erreurs déjà présentes ; allowDraft : une assise d'un brouillon est redimensionnée sans recalage.
  function resizeCore(plan,id,key,value,allowDraft=false,known=null){
    if(!['w','d'].includes(key)||!Number.isFinite(value)||value<1||value>500)return {error:'Mesure invalide.'};
    const old=plan.pieces,original=old.find(p=>p.id===id);
    if(!original||!(key==='w'?original.width_edit:original.depth_edit))return {error:
      'Cette dimension est fixe sur la fiche produit.'};
    if(value<(original[key+'_min']??1)||value>(original[key+'_max']??500))return {
      error:'Mesure en dehors des limites autorisées par la fiche produit.'
    };
    const pieces=old.map(p=>({...p})),byId=new Map(pieces.map(p=>[p.id,p])),target=byId.get(id),edges=new Map(old.map(
      p=>[p.id,connections(p,old)]));
    target[key]=value;
    if((target.shape==='bevel'&&(target.w<=target.cut_x||target.d<=target.cut_y))||target.join>target.d)return {
      error:'Dimensions incompatibles avec le biseau ou le raccord.'
    };
    if(allowDraft&&target.type==='seat')return {pieces};
    const component=new Set([id]),queue=[id];
    for(let i=0;i<queue.length;i++)for(const e of edges.get(queue[i]))if(!component.has(e.id)){
      component.add(e.id);
      queue.push(e.id);
    }
    const group=pieces.filter(p=>component.has(p.id)).sort((a,b)=>(a.plan_order||a.id)-(b.plan_order||b.id));
    const root=group.find(p=>p.type==='corner')||group[0],seen=new Set([root.id]),walk=[root.id];
    for(let i=0;i<walk.length;i++){
      const p=byId.get(walk[i]);
      for(const e of edges.get(p.id)){
        if(seen.has(e.id))continue;
        const q=byId.get(e.id),a=ports(p).find(a=>a.key===e.port),b=ports(q).find(b=>b.key===e.other);
        if(!a||!b||!compatible(a,b))return {error:'La mesure ne permet plus de conserver ce raccord.'};
        q.x+=a.mid[0]-b.mid[0];
        q.y+=a.mid[1]-b.mid[1];
        seen.add(q.id);
        walk.push(q.id);
      }
    }
// Every original edge must survive, including cycles; never detach silently.
    for(const p of group)for(const e of edges.get(p.id))if(!connections(p,pieces).some(c=>c.id===e.id&&c.port===e.port&&
      c.other===e.other))return {
      error:'Cette mesure est incompatible avec les assemblages existants.'
    };
    const boxes=group.map(bounds),left=Math.min(...boxes.map(b=>b.left)),right=Math.max(...boxes.map(b=>b.right)),top=
      Math.min(...boxes.map(b=>b.top)),bottom=Math.max(...boxes.map(b=>b.bottom));
    if(right-left>plan.room.w+EPS||bottom-top>plan.room.h+EPS)return {
      error:'La composition agrandie dépasse votre pièce. Augmentez les dimensions de la pièce ou retirez un module.'
    };
    const dx=left<0?-left:right>plan.room.w?plan.room.w-right:0,dy=top<0?-top:bottom>plan.room.h?plan.room.h-bottom:0;
    for(const p of group){
      p.x+=dx;
      p.y+=dy;
    }
    const before=known||new Set(geometryErrors(plan)),fresh=geometryErrors({...plan,pieces}).filter(e=>!before.has(e));
    return fresh.length?{fresh:fresh[0],pieces,group:component}:{pieces};
  }
// rc84 : distances mesurées sur les formes réelles (coins coupés, murs libres, formes rondes), plus sur leur rectangle englobant.
  function sweep(A,B,u){
    if(overlap(A,B))return 0;
    const hits=[],ray=(p,dir,poly)=>{
      for(let i=0;i<poly.length;i++){
        const a=poly[i],c=poly[(i+1)%poly.length],ex=c[0]-a[0],ey=c[1]-a[1],den=dir[0]*ey-dir[1]*ex;
        if(Math.abs(den)<1e-12)continue;
        const wx=a[0]-p[0],wy=a[1]-p[1],t=(wx*ey-wy*ex)/den,k=(wx*dir[1]-wy*dir[0])/den;
        if(k>=-1e-9&&k<=1+1e-9&&t>=-EPS)hits.push(Math.max(0,t));
      }
    };
    for(const p of A)ray(p,u,B);
    for(const q of B)ray(q,[-u[0],-u[1]],A);
 // Un contact qui ne fait que frôler (bords alignés) n'arrête pas le meuble : seul un contact suivi d'un chevauchement compte.
 // chevauchement testé au milieu de l'intervalle jusqu'au contact suivant (bords presque parallèles) ;
 // meuble qui chevauche déjà l'élément : 0.
    const ts=[...new Set(hits.map(t=>Math.round(t*1e6)/1e6))].sort((x,y)=>x-y);
    for(let i=0;i<ts.length;i++){
      const m=(ts[i]+(i+1<ts.length?ts[i+1]:ts[i]+1))/2;
      if(overlap(A.map(([x,y])=>[x+u[0]*m,y+u[1]*m]),B))return ts[i];
    }
    return null;
  }
  function gap(p,plan){
    const b=bounds(p),r=plan.room,A=polygon(p);
    const result={gauche:b.left,droite:r.w-b.right,haut:b.top,bas:r.h-b.bottom};
    const others=[...plan.pieces.filter(q=>q.id!==p.id).map(polygon),...(plan.zones||[]).map(z=>zonePolygon(z,r))];
    for(const [k,u] of [['gauche',[-1,0]],['droite',[1,0]],['haut',[0,-1]],['bas',[0,1]]])for(const B of others){
      const t=sweep(A,B,u);
      if(t!==null)result[k]=Math.min(result[k],t);
    }
    return result;
  }

// Front is the bottom edge in the base view; quarter-turns rotate it with the sofa.
  function front(p){
    const a=point(p,0,p.d),b=point(p,p.w,p.d),t=[(b[0]-a[0])/p.w,(b[1]-a[1])/p.w];
    return {a,b,t,n:[-t[1],t[0]]};
  }
  function seating(p){
    return p.type==='seat'&&(p.seats>=2||p.usage_sofa);
  }
  const dot=(a,b)=>a[0]*b[0]+a[1]*b[1];
  function junction(a,b){
    const f=front(a),g=front(b),v=polygon(b),ts=v.map(v=>dot([v[0]-f.a[0],v[1]-f.a[1]],f.t)),ns=v.map(v=>dot([v[0]-f.a[
      0],v[1]-f.a[1]],f.n)),left=Math.max(...ts),right=Math.min(...ts),toward=dot(g.n,f.t),penetration=-Math.min(...ns);
    const atEnd=(toward>.99&&left<=EPS&&left>=-30-EPS)||(toward<-.99&&right>=a.w-EPS&&right<=a.w+30+EPS);
// A true corner lies within the depth of the main sofa, not across its central front.
    return {
      valid:atEnd&&Math.max(...ns)>EPS&&penetration>=-EPS&&penetration<=a.d+EPS,penetration
    };
  }
  // Règles d'usage bloquantes, renvoyées en messages lisibles (liste vide si tout va bien) : 150 cm libres devant les
  // assises (canapés face à face, dos d'un canapé devant un autre, parties raccordées face à face), avancée d'une jonction
  // en L limitée à 30 cm, pièce raccordée contre un angle et plus profonde que lui interdite devant des assises.
  function usageErrors(plan){
    const errors=[],sofas=plan.pieces.filter(seating);
    for(let i=0;i<sofas.length;i++)for(let j=i+1;j<sofas.length;j++){
      const p=sofas[i],q=sofas[j],f=front(p),g=front(q),relation=dot(f.n,g.n);
      if(relation<-.99){
        const project=v=>dot([v[0]-f.a[0],v[1]-f.a[1]],f.t),range=[project(g.a),project(g.b)],span=Math.min(p.w,
          Math.max(...range))-Math.max(0,Math.min(...range)),gap=dot([g.a[0]-f.a[0],g.a[1]-f.a[1]],f.n);
        if(span>EPS&&gap>=-EPS&&gap<150-EPS)errors.push('Canapés #'+p.id+' et #'+q.id+' face à face : '+Math.max(0,
          gap).toFixed(1)+' cm libres ; minimum 150 cm.');
      }
// Same facing direction: the rear of b may block access to a's seats.
      if(relation>.99)for(const [a,b]of [[p,q],[q,p]]){
        const h=front(a),v=polygon(b),ts=v.map(v=>dot([v[0]-h.a[0],v[1]-h.a[1]],h.t)),ns=v.map(v=>dot([v[0]-h.a[0],v[
          1]-h.a[1]],h.n)),span=Math.min(a.w,Math.max(...ts))-Math.max(0,Math.min(...ts)),gap=Math.min(...ns);
        if(span>EPS&&gap>=-EPS&&Math.max(...ns)>EPS&&gap<150-EPS)errors.push('Accès aux assises de #'+a.id+
          ' : dos du canapé #'+b.id+' à '+Math.max(0,gap).toFixed(1)+' cm ; minimum 150 cm.');
      }
      if(Math.abs(relation)<.01)for(const [a,b]of [[p,q],[q,p]]){
        const corner=junction(a,b);
        if(corner.valid&&corner.penetration>30+EPS)errors.push('Jonction en L : canapé #'+b.id+
          ' dépasse devant l’extrémité de #'+a.id+' de '+corner.penetration.toFixed(1)+' cm ; maximum 30 cm.');
      }
    }
/* 1.9.0-rc4 (règle du propriétaire, 2026-11-18) : deux parties qui se font face — pièces raccordées (branches d'un U, méridienne
   comprise) ou canapé séparé face à une pièce raccordée — laissent au moins 150 cm libres ; angles exclus ; deux canapés séparés :
   règle « face à face » ci-dessus. Même règle que includes/planner-usage.php. */
    const parts=plan.pieces.filter(p=>p.type!=='corner'&&(String(p.ports||'')!==''||seating(p)));
    const said=new Set();/* un message par paire */
    for(const a of parts)for(const b of parts){
      if(a===b||(seating(a)&&seating(b))||said.has(Math.min(a.id,b.id)+':'+Math.max(a.id,b.id)))continue;
      const f=front(a);
      if(dot(f.n,front(b).n)>-.99)continue;
      const v=polygon(b),ts=v.map(x=>dot([x[0]-f.a[0],x[1]-f.a[1]],f.t)),ns=v.map(x=>dot([x[0]-f.a[0],x[1]-f.a[1]],
        f.n)),span=Math.min(a.w,Math.max(...ts))-Math.max(0,Math.min(...ts)),gap=Math.min(...ns);
      if(span>EPS&&gap>=-EPS&&gap<150-EPS){
        said.add(Math.min(a.id,b.id)+':'+Math.max(a.id,b.id));
        errors.push('Parties face à face #'+a.id+' et #'+b.id+' : '+(Math.round(Math.max(0,gap)*10)/10).toFixed(1)+
          ' cm libres ; minimum 150 cm.');
      }
    }
/* 1.10.1-rc1 (décision du propriétaire, 2026-11-20 « Méridienne pas contre l'angle ») : une pièce raccordée directement contre un
   angle et plus profonde que lui (ex. méridienne) avance devant les assises de l'autre branche : refusée si elle se trouve devant les
   assises d'une partie raccordée posée en travers ; pièces séparées de l'angle non concernées ; angles et pause café sans assises à
   protéger. Même règle que includes/planner-usage.php. */
    const joined=p=>p.type!=='corner'&&String(p.ports||'')!==''&&String(p.ports||'')!=='none';
    const box=p=>{
      const v=polygon(p),xs=v.map(x=>x[0]),ys=v.map(x=>x[1]);
      return [Math.min(...xs),Math.min(...ys),Math.max(...xs),Math.max(...ys)];
    };
/* seulement l'angle de la branche protégée ; dépassement d'au moins 1 cm */
    const deeper=(b,f)=>{
      const B=box(b);
      for(const c of plan.pieces){
        if(c.type!=='corner'||!polygon(c).some(v=>dot([v[0]-f.a[0],v[1]-f.a[1]],f.n)<-EPS))continue;
        const C=box(c),side=(Math.abs(B[0]-C[2])<EPS||Math.abs(B[2]-C[0])<EPS)&&Math.min(B[3],C[3])-Math.max(B[1],C[
          1])>EPS,top=(Math.abs(B[1]-C[3])<EPS||Math.abs(B[3]-C[1])<EPS)&&Math.min(B[2],C[2])-Math.max(B[0],C[0])>EPS;
        if((side&&(B[3]>C[3]+1||B[1]<C[1]-1))||(top&&(B[2]>C[2]+1||B[0]<C[0]-1)))return c;
      }
      return null;
    };
    for(const a of parts)for(const b of parts){
      const key=Math.min(a.id,b.id)+':'+Math.max(a.id,b.id);
      if(a===b||!joined(a)||!joined(b)||a.type==='coffee'||said.has(key))continue;
      const f=front(a);
      if(Math.abs(dot(f.n,front(b).n))>.01)continue;
      const v=polygon(b),ts=v.map(x=>dot([x[0]-f.a[0],x[1]-f.a[1]],f.t)),ns=v.map(x=>dot([x[0]-f.a[0],x[1]-f.a[1]],
        f.n)),span=Math.min(a.w,Math.max(...ts))-Math.max(0,Math.min(...ts)),gap=Math.min(...ns);
      if(!(span>EPS&&gap>=-EPS&&Math.max(...ns)>EPS&&gap<150-EPS))continue;
      const c=deeper(b,f);
      if(!c)continue;
      said.add(key);
      errors.push('Partie #'+b.id+' raccordée contre l’angle #'+c.id+' : elle avance à '+(Math.round(Math.max(0,
        gap)*10)/10).toFixed(1)+' cm devant les assises de #'+a.id+' ; séparez-la de l’angle.');
    }
    return errors;
  }
  function usageWarnings(plan){
    const messages=[],sofas=plan.pieces.filter(seating);
    for(let i=0;i<sofas.length;i++)for(let j=i+1;j<sofas.length;j++){
      const p=sofas[i],q=sofas[j];
      if(Math.abs(dot(front(p).n,front(q).n))>.01||junction(p,q).valid||junction(q,p).valid)continue;
      for(const [a,b]of [[p,q],[q,p]]){
        const f=front(a),band=[f.a,f.b,[f.b[0]+150*f.n[0],f.b[1]+150*f.n[1]],[f.a[0]+150*f.n[0],f.a[1]+150*f.n[1]]];
        if(!overlap(band,polygon(b)))continue;
        const gap=Math.max(0,Math.min(...polygon(b).map(v=>dot([v[0]-f.a[0],v[1]-f.a[1]],f.n))));
        messages.push('Vérifiez l’emplacement du canapé #'+b.id+' : il est à '+gap.toFixed(1)+
          ' cm devant les assises de #'+a.id+' et peut gêner leur accès. Avertissement non bloquant.');
      }
    }
    return messages;
  }
  function rotateCentered(p,delta){
    const b=bounds(p),cx=(b.left+b.right)/2,cy=(b.top+b.bottom)/2,rot=(p.rot+delta+360)%360,w=rot%180?p.d:p.w,d=rot%180?
      p.w:p.d;
    return {...p,rot,x:cx-w/2,y:cy-d/2};
  }
// Decorative symbols never change physical polygons or collision rules.
  function furnitureSymbols(p){
    if(p.w<20||p.d<20)return [];
    const w=p.w,d=p.d,out=[],r=(x,y,width,height,fill,rx=4)=>{
      if(width>0&&height>0)out.push({
        tag:'rect',attrs:{x,y,width,height,rx,fill,stroke:'#aa9b86','stroke-width':.7}
      });
    },line=(x1,y1,x2,y2,color='#f8f4eb')=>out.push({
      tag:'line',attrs:{x1,y1,x2,y2,stroke:color,'stroke-width':.8}
    });
    if(p.type==='coffee'){
      r(3,3,w-6,d-6,'url(#furnic-wood)',3);
      line(w*.22,5,w*.22,d-5,'#c2ac88');
      return out;
    }
    if(!['seat','middle','end','corner','dormeuse'].includes(p.type))return out;
    const back=Math.min(16,d*.2),arm=Math.min(12,w*.12),left=p.type==='seat'?arm:p.type==='corner'?back:(['end',
      'dormeuse'].includes(p.type)&&p.ports==='R'?arm:0),right=p.type==='seat'?arm:(['end','dormeuse'].includes(
      p.type)&&p.ports==='L'?arm:0);
    const count=p.type==='seat'?Math.min(8,Math.max(1,p.seats||Math.round(w/65))):p.type==='dormeuse'?1:Math.max(1,
      Math.min(3,Math.round(w/80)));
    r(2,2,w-4,d-4,'url(#furnic-upholstery)',5);
    r(3,3,w-6,back,'url(#furnic-bolster)',4);
    line(8,6,w-8,6);
/* 1.9.0-rc6 (demande du propriétaire) : l'accoudoir d'une dormeuse s'arrête à la profondeur de la pièce voisine (raccord, ex. 95 cm) ;
   au-delà, la méridienne est ouverte. Autres pièces : accoudoir sur toute la profondeur, comme avant. */
    const armEnd=p.type==='dormeuse'&&p.join>0?Math.min(d,p.join):d;
/* 1.9.0-rc7 : trait d'accoudoir seulement s'il a une longueur ; méridienne ouverte (raccord connu, au moins
   20 cm avant le bout) : coussin du haut entre les accoudoirs jusqu'au raccord, coussin du bas sur toute la largeur (pas d'accoudoir),
   séparation au raccord. Même règle dans includes/planner-symbols.php. */
    const open=p.type==='dormeuse'&&armEnd<d-20;
    if(left){
      r(3,back+3,left,armEnd-back-6,'url(#furnic-bolster)',4);
      if(armEnd-7>back+7)line(6,back+7,6,armEnd-7);
    }
    if(right){
      r(w-right-3,back+3,right,armEnd-back-6,'url(#furnic-bolster)',4);
      if(armEnd-7>back+7)line(w-6,back+7,w-6,armEnd-7);
    }
    const usable=w-left-right-14,seat=(usable-(count-1)*3)/count,depth=open?armEnd-back-9:d-back-13;
    for(let i=0;i<count;i++){
      const x=left+7+i*(seat+3),y=back+7;
      r(x+1,y+1,seat,depth,'#c7baa5',5);
      r(x,y,seat,depth-1,'url(#furnic-cushion)',5);
      if(seat>14&&depth>12)line(x+4,y+4,x+seat-4,y+4);
    }
    if(open){
      const y=armEnd-1,h=d-armEnd-5;
      r(8,y+1,w-14,h,'#c7baa5',5);
      r(7,y,w-14,h-1,'url(#furnic-cushion)',5);
    }
    if(p.type==='corner')line(left+8,back+8,w-8,d-8,'#c3b6a3');
    if(p.type==='dormeuse'&&d>120&&!open)line(left+9,back+Math.min(65,depth*.48),w-right-9,back+Math.min(65,depth*.48),
      '#c7baa8');
    if(p.type==='seat'&&w>=150&&d>=65){
      const size=Math.min(27,depth*.45),y=back+10;
      for(const [x,angle] of [[left+10,-12],[w-right-size-10,12]]){
        out.push({
          tag:'rect',attrs:{
            x,y,width:size,height:size,rx:3,fill:'url(#furnic-pillow)',stroke:'#b8aa96','stroke-width':.7,
              transform:`rotate(${angle} ${x+size/2} ${y+size/2})`
          }
        });
      }
    }
    out.push({
      tag:'path',attrs:{
        d:`M${w/2-4} ${d-8} L${w/2} ${d-4} L${w/2+4} ${d-8}`,fill:'none',stroke:'#31574b','stroke-width':1.3,
          'data-front':'true'
      }
    });
    return out;
  }
  function zoneSymbols(z,room){
    const out=[],tv=z.type==='tv',horizontal=tv&&(z.wall===undefined||['top','bottom'].includes(
      z.wall))/* rc93 : meuble TV libre dessiné dans son repère (tourné ensuite) */,w=tv?(horizontal?z.w:z.d):z.w,d=tv?(
      horizontal?z.d:z.w):z.d;
    const rect=(x,y,width,height,fill,rx=2)=>{
      if(width>0&&height>0)out.push({
        tag:'rect',attrs:{x,y,width,height,rx,fill,stroke:'#9b886b','stroke-width':.65}
      });
    },line=(x1,y1,x2,y2,color='#bca782')=>out.push({
      tag:'line',attrs:{x1,y1,x2,y2,stroke:color,'stroke-width':.55}
    });
    if(tv){
      rect(1,1,w-2,d-2,'url(#furnic-wood)',2);
      for(let i=1;i<4;i++)if(horizontal)line(w*i/4,3,w*i/4,d-3);
      else line(3,d*i/4,w-3,d*i/4);
      const thickness=Math.min(10,(horizontal?d:w)*.22);
      if(horizontal){
        rect(w*.1,d/2-thickness/2,w*.8,thickness,'#303832',1);
        line(w*.15,d/2-thickness/2+1,w*.85,d/2-thickness/2+1,'#647169');
      }else{
        rect(w/2-thickness/2,d*.1,thickness,d*.8,'#303832',1);
        line(w/2-thickness/2+1,d*.15,w/2-thickness/2+1,d*.85,'#647169');
      }
      return out;
    }
    if(z.type!=='table')return out;
    if(z.shape==='rect')rect(2,2,w-4,d-4,'url(#furnic-wood)',4);
    else out.push({
      tag:'ellipse',attrs:{
        cx:w/2,cy:d/2,rx:Math.max(1,w/2-2),ry:Math.max(1,d/2-2),fill:'url(#furnic-wood)',stroke:'#ad9879',
          'stroke-width':.8
      }
    });
    for(let i=1;i<8;i++)line(4,d*i/8,w-4,d*i/8,i%2?'#c5b18f':'#e9dcc4');
    if(w>=65&&d>=45){
      rect(w*.57,d*.31,w*.14,d*.34,'#d8cfbc',1);
      line(w*.59,d*.34,w*.68,d*.34,'#f9f4e8');
      out.push({
        tag:'ellipse',attrs:{
          cx:w*.38,cy:d*.5,rx:8,ry:6,fill:'#e8e0ce',stroke:'#ac9a7f','stroke-width':.6
        }
      });
      for(const [dx,dy]of [[-4,0],[3,-2],[0,3],[1,-5]])out.push({
        tag:'ellipse',attrs:{
          cx:w*.38+dx,cy:d*.48+dy,rx:3.8,ry:2,fill:'#8b9875',stroke:'#73845d','stroke-width':.4
        }
      });
    }
    return out;
  }

// rc94 : pose d'un meuble TV sur un mur depuis le formulaire (z = {type:'tv', label, wall, w, d, offset facultatif}).
// Distance vide : centre du mur, sinon place libre la plus proche du centre le long du mur.
// Distance saisie : respectée ; si elle est occupée, refus avec la place libre la plus proche (jamais déplacé sans le dire).
// i : index du meuble modifié (null = ajout). Seules les erreurs nouvelles comptent (règle de change()). Recherche bornée à 150 ms.
// candidats exacts en plus de la grille de 0,5 cm (bouts du mur, bord à bord des zones et des meubles) ;
// distance au-delà du mur signalée comme telle ; le meuble modifié ne garde pas ses propres erreurs anciennes.
  function placeTvOnWall(plan,i,z){
    const room=plan.room,horizontal=['top','bottom'].includes(z.wall),L=horizontal?room.w:room.h,exact=Number.isFinite(
      z.offset),edit=i!==null&&i!==undefined,max=R6(L-z.w),tally=new Map();
    const others=edit?plan.zones.filter((v,j)=>j!==i):plan.zones;
    for(const e of geometryErrors({...plan,zones:others}))tally.set(e,(tally.get(e)||0)+1);
    const at=o=>tvFromWall({...z,offset:R6(o)},room),fresh=v=>{
      const seen=new Map(),zones=plan.zones.slice();
      if(edit)zones[i]=v;
      else zones.push(v);
      return geometryErrors({...plan,zones}).filter(e=>{
        const n=(seen.get(e)||0)+1;
        seen.set(e,n);
        return n>(tally.get(e)||0);
      });
    };
    const none=r=>'Pas de place libre de {w} cm sur ce mur ({reason}).'.replace('{w}',String(z.w)).replace('{reason}',(
      )=>r);
    if(z.w>L+1e-9)return {error:none(fresh(at(0))[0]||'')};
    if(exact&&z.offset>max+1e-9)return {
      error:'Distance trop grande : au plus {max} cm sur ce mur.'.replace('{max}',String(max))
    };
    const start=exact?z.offset:max/2,first=fresh(at(start)),reason=first[0]||'';
    if(!first.length)return {zone:at(start),offset:R6(start),moved:false};
    const set=new Set([0,max]);
    for(let s=.5;s<=L+1e-9;s+=.5){
      set.add(R6(start-s));
      set.add(R6(start+s));
    }
    const axis=q=>horizontal?q[0]:q[1],shapes=[];
    for(const v of others)try{
      shapes.push(zonePolygon(v,room));
    }catch(e){}for(const p of plan.pieces||[])try{
      shapes.push(polygon(p));
    }catch(e){}
    for(const poly of shapes){
      const vals=(poly||[]).map(axis).filter(Number.isFinite);
      if(!vals.length)continue;
      set.add(R6(Math.max(...vals)));
      set.add(R6(Math.min(...vals)-z.w));
    }
    const list=[...set].filter(o=>o>=-1e-9&&o<=max+1e-9&&Math.abs(o-start)>1e-9).sort((p,q)=>Math.abs(p-start)-Math.abs(
      q-start)||p-q);
    const until=Date.now()+150;
    let found=null,slow=false;
    for(const o of list){
      if(Date.now()>until){
        slow=true;
        break;
      }
      if(!fresh(at(o)).length){
        found=o;
        break;
      }
    }
    if(found!==null)return exact?{
      error:'Position occupée ({reason}). Place libre la plus proche : {offset} cm.'.replace('{offset}',String(
        found)).replace('{reason}',()=>reason),suggest:found
    }:{zone:at(found),offset:found,moved:true,reason};
    if(slow)return {
      error:(exact?'Position occupée ({reason}). Aucune place libre trouvée à temps.':
        'Aucune place libre trouvée à temps ({reason}). Indiquez une distance.').replace('{reason}',()=>reason)
    };
    return {
      error:exact?'Position occupée ({reason}). Aucune place libre de {w} cm sur ce mur.'.replace('{w}',String(
        z.w)).replace('{reason}',()=>reason):none(reason)
    };
  }
// rc95 : repères (affichage seulement, jamais dans le plan). Repère vertical : axis 'x', ligne x = pos ; horizontal : axis 'y'.
// Obstacles physiques : meubles, meuble TV, tables, obstacles, murs libres, coins coupés. Portes et passages (zones à garder libres)
// ne coupent pas le repère. Un repère posé sur un bord (aimanté) compte l'élément touché (union des deux côtés du bord).
  function guideShapes(plan,withReserved){
    const out=[];
    for(const z of plan.zones||[]){
      if(!withReserved&&(z.type==='door'||z.type==='passage'))continue;
      try{
        out.push(zonePolygon(z,plan.room));
      }catch(e){}
    }
    for(const p of plan.pieces||[])try{
      out.push(polygon(p));
    }catch(e){}return out.filter(v=>Array.isArray(v)&&v.length>=3);
  }
  function guideCuts(poly,axis,c){
    const a=axis==='x'?0:1,b=1-a,hits=[];
    for(let k=0;k<poly.length;k++){
      const p=poly[k],q=poly[(k+1)%poly.length];
      if((p[a]<=c&&c<q[a])||(q[a]<=c&&c<p[a]))hits.push(p[b]+(c-p[a])*(q[b]-p[b])/(q[a]-p[a]));
    }
    hits.sort((u,v)=>u-v);
    const spans=[];
    for(let k=0;k+1<hits.length;k+=2)spans.push([hits[k],hits[k+1]]);
    return spans;
  }
  function guideSegments(plan,axis,pos){
    const room=plan.room,L=axis==='x'?room.h:room.w,eps=1e-4;
    let spans=[];
    for(const poly of guideShapes(plan,false))for(const c of [pos-eps,pos+eps])spans.push(...guideCuts(poly,axis,c));
    spans=spans.map(([u,v])=>[Math.max(0,u),Math.min(L,v)]).filter(([u,v])=>v>u).sort((p,q)=>p[0]-q[0]);
    const merged=[];
    for(const s of spans){
      const last=merged[merged.length-1];
      if(last&&s[0]<=last[1]+.05)last[1]=Math.max(last[1],s[1]);
      else merged.push([...s]);
    }
    const free=[];
    let at=0;
    for(const [u,v] of merged){
      if(u-at>=1)free.push([at,u]);
      at=Math.max(at,v);
    }
    if(L-at>=1)free.push([at,L]);
    return free.map(([u,v])=>({from:R6(u),to:R6(v),length:Math.round((v-u)*10)/10}));
  }
// Accroches d'un repère : murs de la pièce et sommets de tous les éléments (portes et passages compris), triés sans doublon.
// forme courbe (table ronde ou ovale, plus de 8 sommets) : bords et centre seulement.
  function guideSnaps(plan,axis){
    const a=axis==='x'?0:1,set=new Set([0,axis==='x'?plan.room.w:plan.room.h]);
    for(const poly of guideShapes(plan,true)){
      const vals=poly.map(q=>q[a]).filter(Number.isFinite);
      if(!vals.length)continue;
      if(poly.length>8){
        const lo=Math.min(...vals),hi=Math.max(...vals);
        for(const v of [lo,hi,(lo+hi)/2])set.add(R6(v));
      }else for(const v of vals)set.add(R6(v));
    }
    return [...set].sort((u,v)=>u-v);
  }
/* 1.9.0 : modèles prêts à poser (Droit, méridienne, angle, U). Construits uniquement avec les pièces raccordables du produit
   (extrémité à un raccord R, éléments LR, angle, extrémité ou méridienne à un raccord L), quantités ≤ maximum, puis assemblés et
   vérifiés comme un plan : tout raccordé, aucun chevauchement, aucune erreur d'assemblage ni d'usage. Un modèle qui reprend exactement
   les pièces de la composition de la fiche n'est pas proposé (la vignette « Composition de la fiche » la montre déjà).
   Le sens de l'angle n'est pas choisi : il découle des raccords des pièces vendues (un angle ne tourne que dans un sens). */
  function joinedPresets(catalog,keepSheet,noUsage){
    const usable=(catalog||[]).filter(m=>m&&m.ready!==false&&m.available!==false&&Number(m.max)>=1&&String(m.ports||
      '')!==''&&m.w>0&&m.d>0),order=(a,b)=>(a.plan_order||99)-(b.plan_order||99);
    usable.sort(order);
    const corner=usable.find(m=>m.type==='corner'),starts=usable.filter(m=>m.ports==='R'&&m.type!=='corner'),ends=
      usable.filter(m=>m.ports==='L'&&m.type!=='corner'),middles=usable.filter(m=>m.ports==='LR'&&m.type!=='corner');
    const arm=list=>list.find(m=>m.type!=='dormeuse'),lounge=list=>list.find(m=>m.type==='dormeuse');
 /* une seule méridienne par modèle, à l'un des deux bouts (début à raccord R ou fin à raccord L, selon les pièces vendues) */
    const pairs=[[arm(starts),arm(ends),false],[arm(starts),lounge(ends),true],[lounge(starts),arm(ends),true]].filter(
      p=>p[0]&&p[1]);
    if(!pairs.length)return [];
    const sorted=[...(catalog||[])].sort(order),ci=sorted.findIndex(m=>m.type==='corner'),take=list=>list.flatMap(m=>
      middles.includes(m)?Array(Math.max(0,Math.min(20,Number(m.qty)||0))).fill(m):[]);
    let before=take(ci>=0?sorted.slice(0,ci):sorted),after=take(ci>=0?sorted.slice(ci+1):[]);
    if(!before.length&&!after.length&&middles.length)before=[middles[0]];
    const defaults={};
    for(const m of catalog||[])defaults[m.ref]=(defaults[m.ref]||0)+Math.max(0,Number(m.qty)||0);
    const sig=c=>JSON.stringify(Object.entries(c).filter(e=>e[1]>0).sort());
    const shapes=[];
    for(const [form,mid] of [['straight',()=>[...before,...after]],['corner',()=>corner&&[...before,corner,...after]],[
      'u',()=>corner&&[...before,corner,...(after.length?after:middles.slice(0,
      1))/* 1.9.0-rc3 : U sans élément entre les angles → un élément */,corner,...before]]])for(const [a,b,
      chaise] of pairs){
      const m=mid();
      shapes.push([form+(chaise?'_chaise':''),m&&[a,...m,b]]);
    }
 /* 1.9.0-rc3 : variantes de longueur des formes droites (une rallonge de moins, une de plus), 2 au plus par forme, même contrôle */
 /* seule une vraie rallonge (type « middle ») est retirée ou ajoutée ; pause café et autres éléments gardés à leur place */
    const mids=[...before,...after],ext=middles.find(m=>m.type==='middle');
    for(const [a,b,chaise] of pairs)for(const delta of [-1,1]){
      let m=null;
      if(delta<0){
        const k=mids.map(x=>x.type).lastIndexOf('middle');
        if(k<0)continue;
        m=mids.filter((x,i)=>i!==k);
      }else{
        if(!ext)continue;
        const k=mids.map(x=>x.type).lastIndexOf('middle');
        m=[...mids];
        m.splice(k<0?m.length:k+1,0,mids[k]||ext);
      }
      if(m.every(Boolean))shapes.push(['straight'+(chaise?'_chaise':''),[a,...m,b],true]);
    }
 /* 1.9.0-rc4 : U élargi — des rallonges sont ajoutées entre les deux angles (1 à 10, maximum respecté) ; le premier U qui laisse 150 cm
    libres entre les branches (règle d'usage) est retenu ; sinon pas de U (raison « trop étroit ») */
 /* chaque élément « middle » est essayé (ceux de la fiche d'abord), pas seulement le premier */
    const exts=[...new Set([...mids.filter(m=>m.type==='middle'),...middles.filter(m=>m.type==='middle')])];
    if(corner)for(const e of exts)for(const [a,b,chaise] of pairs)for(let k=1;k<=10;k++){
      const between=[...(after.length?after:middles.slice(0,1)),...Array(k).fill(e)];
      shapes.push(['u'+(chaise?'_chaise':''),[a,...before,corner,...between,corner,...before,b]]);
    }
    const out=[],seen=new Set(keepSheet?[]:[sig(defaults)]);/* keepSheet : raisons (presetReasons) */
    for(const [kind,list,variant] of shapes){
      if(!list||list.some(m=>!m)||list.length>100||(!variant&&out.some(o=>o.kind===kind&&!o.variant))||(variant&&
        out.filter(o=>o.kind===kind&&o.variant).length>=2))continue;
      const counts={};
      for(const m of list)counts[m.ref]=(counts[m.ref]||0)+1;
      if(Object.entries(counts).some(([ref,n])=>n>Number(usable.find(m=>m.ref===ref).max)))continue;
      const s=sig(counts);
      if(seen.has(s))continue;
      const first=list.findIndex(m=>m.type==='corner'),items=list.map((m,i)=>({...m,rotation:first>=0&&i<first?270:0}));
      let pieces;
      try{
        pieces=assemble(items);
      }catch(e){
        continue;
      }
      const left=Math.min(...pieces.map(p=>bounds(p).left)),top=Math.min(...pieces.map(p=>bounds(p).top));
      for(const p of pieces){
        p.x-=left;
        p.y-=top;
      }
      const w=Math.max(...pieces.map(p=>bounds(p).right)),h=Math.max(...pieces.map(p=>bounds(p).bottom)),plan={room:{w,
        h},pieces,zones:[]};
      if(w>1200||h>1200)continue;
  /* forme réelle conforme au nom — entre deux pièces non-angle qui se suivent, l'orientation ne change
     pas sans angle et tourne de 90° par angle, toujours dans le même sens (un U n'est jamais un Z, une méridienne jamais retournée) */
      let turn=null,bent=false;
      for(let i=0,prev=null,corners=0;i<pieces.length;i++){
        const p=pieces[i];
        if(p.type==='corner'){
          corners++;
          continue;
        }
        if(prev){
          const d=((p.rot-prev.rot)%360+360)%360;
          if(!corners){
            if(d!==0)bent=true;
          }else{
            const t=d===(90*corners)%360?1:d===(270*corners)%360?-1:0;
            if(!t||(turn!==null&&t!==turn))bent=true;
            turn=t;
          }
        }
        prev=p;
        corners=0;
      }
      if(bent)continue;
      if(pieces.some(p=>!connections(p,pieces).length)||component(pieces[0].id,pieces).size!==pieces.length||
        geometryErrors(plan).length||assemblyErrors(plan).length||(!noUsage&&usageErrors(plan).length))continue;
      seen.add(s);
      out.push({
        kind,pieces,w:Math.ceil(w),d:Math.ceil(h),...(variant?{variant:true}:{})
      });
    }
    return out;
  }
/* 1.9.0-rc2 (lot 1b) : modèles réglables. presets(catalogue, {hidden, custom}) : d'abord les modèles ajoutés par le marchand (dans son
   ordre), puis les modèles automatiques non masqués : canapés raccordés (ci-dessus), puis ensembles de canapés séparés (en L, en U,
   face à face). Un modèle identique à la fiche ou à un modèle déjà retenu n'est pas répété. Chaque modèle est vérifié comme un plan
   (pièces raccordées toutes reliées, aucun chevauchement, aucune erreur d'assemblage ni d'usage) ; sinon il n'est pas proposé.
   Pièces séparées : écart de 10 cm (jamais en contact : deux pièces séparées qui se touchent sont refusées par le serveur), passage
   face à face d'au moins 150 cm (règle d'usage des canapés). */
  const PRESET_GAP=10,PRESET_PASSAGE=150,PRESET_LAYOUTS=['L','U','face'],PRESET_KINDS=['straight','straight_chaise',
    'corner','corner_chaise','u','u_chaise','set_l','set_u','set_face'];
  function presetCounts(list){
    const c={};
    for(const m of list)c[m.ref]=(c[m.ref]||0)+1;
    return c;
  }
  function presetSig(c){
    return JSON.stringify(Object.entries(c).filter(e=>e[1]>0).sort());
  }
/* chaîne raccordée d'un modèle ajouté : début (raccord R), éléments répartis de part et d'autre des angles, fin (raccord L) */
  function presetChain(joined){
    const order=(a,b)=>(a.plan_order||99)-(b.plan_order||99),s=[...joined].sort(order),starts=s.filter(m=>
      m.ports==='R'&&m.type!=='corner'),ends=s.filter(m=>m.ports==='L'&&m.type!=='corner'),corners=s.filter(m=>
      m.type==='corner'),middles=s.filter(m=>m.ports==='LR'&&m.type!=='corner');
    if(starts.length+ends.length+corners.length+middles.length!==s.length||starts.length>1||ends.length>1||
      corners.length>2)return null;
    const parts=corners.length+1,seg=[];
    let k=0;
    for(let i=0;i<parts;i++){
      const n=Math.ceil((middles.length-k)/(parts-i));
      seg.push(middles.slice(k,k+n));
      k+=n;
    }
    const list=[...starts];
    seg.forEach((g,i)=>{
      list.push(...g);
      if(i<corners.length)list.push(corners[i]);
    });
    list.push(...ends);
    return list;
  }
  function presetBent(pieces){
    let turn=null,bent=false;
    for(let i=0,prev=null,corners=0;i<pieces.length;i++){
      const p=pieces[i];
      if(p.type==='corner'){
        corners++;
        continue;
      }
      if(prev){
        const d=((p.rot-prev.rot)%360+360)%360;
        if(!corners){
          if(d!==0)bent=true;
        }else{
          const t=d===(90*corners)%360?1:d===(270*corners)%360?-1:0;
          if(!t||(turn!==null&&t!==turn))bent=true;
          turn=t;
        }
      }
      prev=p;
      corners=0;
    }
    return bent;
  }
/* pose d'un ensemble : partie raccordée (pièces à raccords ; « autonome » ne suffit pas : une extrémité peut l'être) ou plus grande
   pièce séparée (sans raccord), puis pièces séparées selon la disposition
   L : à droite, perpendiculaire ; U : à droite puis à gauche ; ensuite (et pour « face ») en vis-à-vis, centrées, à « passage » cm */
  function presetCompose(list,layout,passage,kind,extra){
    if(!list.length||list.length>40)return null;
    const joined=list.filter(m=>String(m.ports||'')!==''),loose=list.filter(m=>String(m.ports||'')==='').sort((a,b)=>
      b.w-a.w||(a.plan_order||99)-(b.plan_order||99));
    let pieces=[];
    if(joined.length){
      const chain=presetChain(joined);
      if(!chain)return null;
      const first=chain.findIndex(m=>m.type==='corner');
      try{
        pieces=assemble(chain.map((m,i)=>({...m,rotation:first>=0&&i<first?270:0})));
      }catch(e){
        return null;
      }
      if(presetBent(pieces))return null;
    }
    else pieces=[{...loose.shift(),id:1,x:0,y:0,rot:0}];
    const box=()=>{
      const bs=pieces.map(bounds);
      return {
        left:Math.min(...bs.map(b=>b.left)),top:Math.min(...bs.map(b=>b.top)),right:Math.max(...bs.map(b=>b.right)),
          bottom:Math.max(...bs.map(b=>b.bottom))
      };
    };
 /* avec un angle, les côtés de la partie raccordée sont des dossiers : les pièces séparées vont en face */
    const main=box(),seat=Math.min(...pieces.map(p=>p.d)),slots=pieces.some(p=>p.type==='corner')?[]:layout==='U'?[
      'right','left']:layout==='L'?['right']:[],row=[];
    let id=pieces.length;
    for(const m of loose){
      const slot=slots.shift();
      if(slot==='right')pieces.push({...m,id:++id,rot:90,x:main.right+PRESET_GAP,y:main.top+seat});
      else if(slot==='left')pieces.push({
        ...m,id:++id,rot:270,x:main.left-PRESET_GAP-m.d,y:main.top+seat
      });
      else row.push(m);
    }
    if(row.length){
      const total=row.reduce((t,m)=>t+m.w,0)+PRESET_GAP*(row.length-1);
      let x=(main.left+main.right)/2-total/2;
      for(const m of row){
        pieces.push({...m,id:++id,rot:180,x,y:main.bottom+passage});
        x+=m.w+PRESET_GAP;
      }
    }
    const b=box();
    for(const p of pieces){
      p.x-=b.left;
      p.y-=b.top;
    }
    const w=b.right-b.left,h=b.bottom-b.top,plan={room:{w,h},pieces,zones:[]};
    if(w>1200||h>1200)return null;
    const fixed=pieces.filter(p=>String(p.ports||'')!=='');
    if(fixed.length&&(fixed.some(p=>!connections(p,pieces).length)||component(fixed[0].id,
      pieces).size!==fixed.length))return null;
    if(geometryErrors(plan).length||assemblyErrors(plan).length||usageErrors(plan).length)return null;
    return {kind,pieces,w:Math.ceil(w),d:Math.ceil(h),...(extra||{})};
  }
/* modèle ajouté par le marchand : {name, layout, passage, items:[{ref, qty}]} ; pièces prêtes, disponibles, quantités ≤ maximum */
  function customPreset(def,catalog){
    if(!def||typeof def!=='object'||!Array.isArray(def.items))return null;
    const byRef=new Map((catalog||[]).map(m=>[m.ref,m])),list=[],count={};
    for(const it of def.items){
      const m=it&&byRef.get(it.ref),n=Number(it&&it.qty);
      if(!m||!Number.isInteger(n)||n<1||n>20||m.ready===false||m.available===false||!(m.w>0&&m.d>0))return null;
      count[m.ref]=(count[m.ref]||0)+n;
      if(count[m.ref]>Number(m.max))return null;
      for(let i=0;i<n;i++)list.push(m);
    }
    const layout=PRESET_LAYOUTS.includes(def.layout)?def.layout:'face',passage=Math.min(400,Math.max(PRESET_PASSAGE,
      Number(def.passage)||PRESET_PASSAGE)),name=String(def.name||'').trim().slice(0,60);
    if(!name)return null;
 /* 1.9.0-rc3 : positions dessinées dans l'éditeur de l'administration, reprises telles quelles si elles correspondent aux pièces */
    if(Array.isArray(def.pos)&&def.pos.length===list.length){
      const got={};
      for(const q of def.pos)got[q&&q.ref]=(got[q&&q.ref]||0)+1;
      if(Object.entries(count).every(([ref,k])=>got[ref]===k)){
        const drawn=presetDrawn(def.pos.map((q,i)=>({
          ...byRef.get(q.ref),id:i+1,x:Number(q.x),y:Number(q.y),rot:Number(q.rot)
        })),'custom',{name,id:String(def.id||''),drawn:true});
        if(drawn)return drawn;
      }
    }
    return presetCompose(list,layout,passage,'custom',{name,id:String(def.id||'')});
  }
/* pièces déjà posées (éditeur) : ramenées à l'origine, puis même contrôle que tout modèle */
  function presetDrawn(pieces,kind,extra){
    if(!pieces.length||pieces.some(p=>![0,90,180,270].includes(p.rot)||!Number.isFinite(p.x)||!Number.isFinite(
      p.y)))return null;
    const bs=pieces.map(bounds),l=Math.min(...bs.map(b=>b.left)),t=Math.min(...bs.map(b=>b.top));
    for(const p of pieces){
      p.x-=l;
      p.y-=t;
    }
    const w=Math.max(...pieces.map(p=>bounds(p).right)),h=Math.max(...pieces.map(p=>bounds(p).bottom)),plan={room:{w,h},
      pieces,zones:[]};
    if(w>1200||h>1200)return null;
    const fixed=pieces.filter(p=>String(p.ports||'')!=='');
    if(fixed.length&&fixed.some(p=>!connections(p,pieces).length))return null;
    if(geometryErrors(plan).length||assemblyErrors(plan).length||usageErrors(plan).length)return null;
    return {kind,pieces,w:Math.ceil(w),d:Math.ceil(h),...(extra||{})};
  }
/* ensembles de canapés séparés (produits sans pièce raccordée) : canapé principal = le plus large de la composition de la fiche
   (sinon le plus large), second canapé = le plus large plus étroit que lui (sinon le même, si le maximum le permet),
   fauteuil = la plus petite assise si elle mesure au plus 60 % du canapé principal */
  function setPresets(catalog){
    const usable=(catalog||[]).filter(m=>m&&m.ready!==false&&m.available!==false&&Number(m.max)>=1&&m.w>0&&m.d>0);
    if(!usable.length||usable.some(m=>String(m.ports||'')!==''))return [];
    const seats=usable.filter(m=>m.type==='seat');
    if(seats.length!==usable.length||!seats.length)return [];
    const wide=(a,b)=>b.w-a.w||(a.plan_order||99)-(b.plan_order||99);
    const small=[...seats].sort((a,b)=>a.w-b.w)[0],inSheet=seats.filter(m=>Number(m.qty)>0).sort(wide),main=(
      inSheet.find(m=>m!==small||seats.length===1)||[...seats].sort(wide)[0]);
    const chair=small!==main&&small.w<=main.w*.6?small:null,sofas=seats.filter(m=>m!==chair),second=sofas.filter(m=>
      m.w<main.w).sort(wide)[0]||(Number(main.max)>=2?main:null);
    if(!second)return [];
    const out=[],fits=list=>Object.entries(presetCounts(list)).every(([ref,n])=>n<=Number(seats.find(m=>
      m.ref===ref).max));
    for(const [kind,layout,list] of [['set_l','L',[main,second]],['set_u','U',chair?[main,second,chair]:[main,second,
      second]],['set_face','face',[main,second]]]){
      if(!fits(list))continue;
      const m=presetCompose(list,layout,PRESET_PASSAGE,kind);
      if(m)out.push(m);
    }
    return out;
  }
/* 1.9.0-rc3 : raison de chaque modèle automatique (écran d'administration) : shown, hidden, sheet (identique à la composition de la
   fiche ou à un modèle déjà proposé), no_corner, corner_max, no_start, no_end, no_lounge, separate_product, joined_product, seats, too_narrow (U : moins de 150 cm entre les branches, 1.9.0-rc4), qty_limit (maximum insuffisant), invalid */
  function presetReasons(catalog,opts){
    opts=opts&&typeof opts==='object'?opts:{};
    const own=(catalog||[]).filter(m=>m&&!m.source_product),shown=new Set(presets(catalog,opts).map(m=>m.kind)),hidden=
      new Set(Array.isArray(opts.hidden)?opts.hidden:[]);
    const defaults={};
    for(const m of own)defaults[m.ref]=(defaults[m.ref]||0)+Math.max(0,Number(m.qty)||0);
    const sheetSig=presetSig(defaults),same=new Set(joinedPresets(own,true).filter(m=>!m.variant&&presetSig(
      presetCounts(m.pieces))===sheetSig).map(m=>m.kind));
 /* « trop étroit » = le U se construit avec les maximums actuels mais laisse moins de 150 cm ; « qty_limit » = il
    faudrait plus d'éléments que le maximum n'en permet */
    const narrow=new Set(joinedPresets(own,true,true).map(m=>m.kind)),wide=new Set(joinedPresets(own.map(m=>
      m.type==='middle'?{...m,max:99}:m),true).map(m=>m.kind));
    const free=new Set([...joinedPresets(own.map(m=>({...m,qty:0}))),...setPresets(own)].map(m=>m.kind)),usable=
      own.filter(m=>m.ready!==false&&m.available!==false&&Number(m.max)>=1&&m.w>0&&m.d>0),joined=usable.filter(m=>
      String(m.ports||'')!=='');
    const corner=joined.find(m=>m.type==='corner'),starts=joined.filter(m=>m.ports==='R'&&m.type!=='corner'),ends=
      joined.filter(m=>m.ports==='L'&&m.type!=='corner'),arm=l=>l.some(m=>m.type!=='dormeuse'),lounge=l=>l.some(m=>
      m.type==='dormeuse'),out={};
    for(const k of PRESET_KINDS){
      if(shown.has(k)){
        out[k]='shown';
        continue;
      }
      if(hidden.has(k)){
        out[k]='hidden';
        continue;
      }
      if(same.has(k)||(k.startsWith('set_')&&free.has(k))){
        out[k]='sheet';
        continue;
      }
      if(k.startsWith('set_')){
        out[k]=joined.length?'joined_product':'seats';
        continue;
      }
      if(!joined.length){
        out[k]='separate_product';
        continue;
      }
      const chaise=k.endsWith('_chaise'),form=k.replace('_chaise','');
      if(form!=='straight'&&!corner){
        out[k]='no_corner';
        continue;
      }
      if(form==='u'&&Number(corner.max)<2){
        out[k]='corner_max';
        continue;
      }
      if(form==='u'&&narrow.has(k)){
        out[k]='too_narrow';
        continue;
      }
      if(form==='u'&&wide.has(k)){
        out[k]='qty_limit';
        continue;
      }/* 1.9.0-rc4 : constructible, mais moins de 150 cm entre les branches */
      if(chaise){
        if(!lounge(starts)&&!lounge(ends)){
          out[k]='no_lounge';
          continue;
        }
        if(!(arm(starts)&&lounge(ends))&&!(lounge(starts)&&arm(ends))){
          out[k]=arm(starts)?'no_end':'no_start';
          continue;
        }
      }
      else{
        if(!arm(starts)){
          out[k]='no_start';
          continue;
        }
        if(!arm(ends)){
          out[k]='no_end';
          continue;
        }
      }
      out[k]='invalid';
    }
    return out;
  }
  function presets(catalog,opts){
    opts=opts&&typeof opts==='object'?opts:{};
    const hidden=new Set(Array.isArray(opts.hidden)?opts.hidden:[]),defaults={};
    for(const m of catalog||[])defaults[m.ref]=(defaults[m.ref]||0)+Math.max(0,Number(m.qty)||0);
 /* doublons : canapés raccordés comparés par pièces (comme en 1.9.0-rc1) ; ensembles et modèles ajoutés par pièces ET disposition
    (un même lot de canapés peut être posé en L ou face à face) ; opts.sheet = pièces du plan de départ de la fiche */
    const arrange=list=>{
      const bs=list.map(bounds),l=Math.min(...bs.map(b=>b.left)),t=Math.min(...bs.map(b=>b.top));
      return 'a'+JSON.stringify(list.map(p=>[p.ref,p.rot,Math.round(p.x-l),Math.round(p.y-t)]).sort());
    };
    const seen=new Set([presetSig(defaults)]),out=[],keep=m=>{
      const s=m.kind==='custom'||m.kind.startsWith('set_')?arrange(m.pieces):presetSig(presetCounts(m.pieces));
      if(seen.has(s))return;
      seen.add(s);
      out.push(m);
    };
    if(Array.isArray(opts.sheet)&&opts.sheet.length)seen.add(arrange(opts.sheet));
    for(const def of (Array.isArray(opts.custom)?opts.custom:[]).slice(0,12)){
      const m=customPreset(def,catalog);
      if(m)keep(m);
    }
 /* modèles automatiques calculés avec les seules pièces du produit (jamais avec celles d'un produit relié) */
    const own=(catalog||[]).filter(m=>m&&!m.source_product);
    for(const m of [...joinedPresets(own),...setPresets(own)])if(!hidden.has(m.kind))keep(m);
    return out;
  }
/* 1.9.0 : cotes d'un groupe de pièces (canapé assemblé) : pour chaque direction, distance libre jusqu'au mur ou au premier obstacle
   (autre meuble, zone), mesurée depuis la pièce du groupe la plus proche ; « from » = point de départ du trait sur cette pièce. */
  function groupGap(ids,plan){
    const group=plan.pieces.filter(p=>ids.has(p.id));
    if(!group.length)return null;
    const others=[...plan.pieces.filter(q=>!ids.has(q.id)).map(polygon),...(plan.zones||[]).map(z=>zonePolygon(z,
      plan.room))],r=plan.room,out={};
    for(const [k,u] of [['gauche',[-1,0]],['droite',[1,0]],['haut',[0,-1]],['bas',[0,1]]]){
      let best=null;
      for(const p of group){
        const b=bounds(p),A=polygon(p);
        let d=k==='gauche'?b.left:k==='droite'?r.w-b.right:k==='haut'?b.top:r.h-b.bottom;
        for(const B of others){
          const t=sweep(A,B,u);
          if(t!==null)d=Math.min(d,t);
        }
        const from=k==='gauche'?[b.left,(b.top+b.bottom)/2]:k==='droite'?[b.right,(b.top+b.bottom)/2]:k==='haut'?[(
          b.left+b.right)/2,b.top]:[(b.left+b.right)/2,b.bottom];
        if(!best||d<best.d-EPS)best={d:Math.max(0,d),from,u};
      }
      out[k]=best;
    }
    return out;
  }
// 2.1.0-rc1 : surface libre (m², 2 décimales) = rectangle de la pièce moins ce qui occupe le sol (meubles, table, meuble TV, obstacle,
// coin coupé, mur libre) ; portes et passages restent libres. Jamais négative ; plan absent → ''.
  const OCCUPYING=['tv','table','obstacle','cut','partition'];
  function polygonArea(v){
    let s=0;
    for(let i=0;i<v.length;i++){
      const a=v[i],b=v[(i+1)%v.length];
      s+=a[0]*b[1]-b[0]*a[1];
    }
    return Math.abs(s)/2;
  }
// Polygones convexes : les recouvrements deux à deux (obstacle dans un coin coupé, mur libre à travers un obstacle) sont retirés une
// fois (inclusion-exclusion d'ordre 2, exacte sans triple recouvrement). Polygone incomplet (mesure manquante) : ignoré.
  function clipConvex(subject,clip){
    let out=subject;
    const n=clip.length;
    const sgn=polygonSigned(clip)>=0?1:-1;
    for(let i=0;i<n&&out.length;i++){
      const a=clip[i],b=clip[(i+1)%n],inside=p=>sgn*((b[0]-a[0])*(p[1]-a[1])-(b[1]-a[1])*(p[0]-a[0]))>=-1e-9;
      const input=out;
      out=[];
      for(let j=0;j<input.length;j++){
        const p=input[j],q=input[(j+1)%input.length],pi=inside(p),qi=inside(q);
        if(pi)out.push(p);
        if(pi!==qi){
          const dx=q[0]-p[0],dy=q[1]-p[1],den=(b[0]-a[0])*dy-(b[1]-a[1])*dx;
          if(Math.abs(den)>1e-12){
            const t=((b[0]-a[0])*(a[1]-p[1])-(b[1]-a[1])*(a[0]-p[0]))/den;
            out.push([p[0]+t*dx,p[1]+t*dy]);
          }
        }
      }
    }
    return out;
  }
  function polygonSigned(v){
    let s=0;
    for(let i=0;i<v.length;i++){
      const a=v[i],b=v[(i+1)%v.length];
      s+=a[0]*b[1]-b[0]*a[1];
    }
    return s/2;
  }
  function freeAreaM2(plan){
    const room=plan&&plan.room;
    if(!room||!(room.w>0)||!(room.h>0))return '';
    const polys=[];
    const box=[[0,0],[room.w,0],[room.w,room.h],[0,room.h]];
    const keep=v=>{
      const c=clipConvex(v,box);/* 2.3.2 : surface bornée à la pièce */
      if(c.length>2)polys.push(c);
    };
    const add=v=>{
      if(Array.isArray(v)&&v.length>2&&v.every(p=>Number.isFinite(p[0])&&Number.isFinite(p[1])))keep(v);
    };
    for(const p of plan.pieces||[])add(polygon(p));
    for(const z of plan.zones||[])if(OCCUPYING.includes(z.type))add(zonePolygon(z,room));
    return (Math.max(0,room.w*room.h-unionArea(polys))/10000).toFixed(2);
  }
  /* 2.3.2 : aire exacte de l'union de polygones convexes (avant : somme moins les intersections deux à deux,
     fausse dès que trois surfaces se recouvrent). Balayage par bandes verticales : bornes = abscisses des sommets et des
     croisements d'arêtes des polygones qui se touchent ; dans une bande, la longueur couverte varie linéairement (trapèzes). */
  function unionArea(polys){
    if(!polys.length)return 0;
    const boxes=polys.map(v=>{
      let a=Infinity,b=-Infinity,c=Infinity,d=-Infinity;
      for(const [x,y] of v){
        a=Math.min(a,x);b=Math.max(b,x);c=Math.min(c,y);d=Math.max(d,y);
      }
      return [a,b,c,d];
    });
    const xs=[];
    for(const v of polys)for(const p of v)xs.push(p[0]);
    for(let i=0;i<polys.length;i++)for(let j=i+1;j<polys.length;j++){
      const A=boxes[i],B=boxes[j];
      if(A[1]<B[0]||B[1]<A[0]||A[3]<B[2]||B[3]<A[2])continue;
      const P=polys[i],Q=polys[j];
      for(let a=0;a<P.length;a++)for(let b=0;b<Q.length;b++){
        const p=P[a],p2=P[(a+1)%P.length],q=Q[b],q2=Q[(b+1)%Q.length];
        const r=[p2[0]-p[0],p2[1]-p[1]],s=[q2[0]-q[0],q2[1]-q[1]],den=r[0]*s[1]-r[1]*s[0];
        if(Math.abs(den)<1e-12)continue;
        const t=((q[0]-p[0])*s[1]-(q[1]-p[1])*s[0])/den,u=((q[0]-p[0])*r[1]-(q[1]-p[1])*r[0])/den;
        if(t>=-1e-9&&t<=1+1e-9&&u>=-1e-9&&u<=1+1e-9)xs.push(p[0]+t*r[0]);
      }
    }
    xs.sort((a,b)=>a-b);
    const span=x=>{
      const iv=[];
      polys.forEach((v,k)=>{
        if(x<boxes[k][0]||x>boxes[k][1])return;
        let lo=Infinity,hi=-Infinity;
        for(let i=0;i<v.length;i++){
          const a=v[i],b=v[(i+1)%v.length];
          if(a[0]===b[0]||x<Math.min(a[0],b[0])||x>Math.max(a[0],b[0]))continue;
          const y=a[1]+(b[1]-a[1])*(x-a[0])/(b[0]-a[0]);
          lo=Math.min(lo,y);hi=Math.max(hi,y);
        }
        if(hi>lo)iv.push([lo,hi]);
      });
      iv.sort((a,b)=>a[0]-b[0]);
      let total=0,cur=null;
      for(const [lo,hi] of iv){
        if(!cur||lo>cur[1]){
          if(cur)total+=cur[1]-cur[0];
          cur=[lo,hi];
        }else cur[1]=Math.max(cur[1],hi);
      }
      return cur?total+cur[1]-cur[0]:total;
    };
    let area=0;
    for(let k=0;k+1<xs.length;k++){
      const a=xs[k],b=xs[k+1],w=b-a;
      if(w<1e-9)continue;
      const e=w*1e-7;
      area+=(span(a+e)+span(b-e))/2*w;
    }
    return area;
  }
  const api={
    freeAreaM2,presets,presetReasons,customPreset,PRESET_KINDS,PRESET_LAYOUTS,groupGap,component,guideSegments,
      guideSnaps,tvPoints,tvFromWall,wallSegments,snapTv,fitTv,placeTvOnWall,partitionPoints,cutAngle,fitZone,point,
      front,usageErrors,usageWarnings,rotateCentered,furnitureSymbols,zoneSymbols,polygon,overlap,touching,bounds,ports,
      connections,compatible,zonePolygon,geometryErrors,placeChecker,assemblyErrors,snap,assemble,independent,resize,gap
  };
  if(typeof module==='object')module.exports=api;
  else g.FurnicGeometry=api;
})(typeof window==='object'?window:globalThis);
