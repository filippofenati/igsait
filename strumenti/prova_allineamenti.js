const {chromium}=require('playwright');const {login}=require('/home/claude/lg90.js');const fs=require('fs');
(async()=>{const b=await chromium.launch();const out=[];
 for(const [az,div] of [['IGSA','Strade'],['IGSA','Facility']]){
  const p=await login(b,'filippo.fenati','Admin12345x',az,div);await p.setViewportSize({width:1810,height:1000});
  const views=await p.evaluate(()=>VIEWS.filter(v=>{const f=VIEW_FUNZ[v];return true}));
  for(const v of [...new Set(views)]){
   try{await p.evaluate(v=>showView(v),v);}catch(e){continue}
   await p.waitForTimeout(1200);
   const r=await p.evaluate((v)=>{const vis=e=>{const s=getComputedStyle(e),r=e.getBoundingClientRect();return r.width>0&&r.height>0&&s.visibility!=='hidden'&&s.display!=='none'};
     const sec=document.querySelector('#v-'+v);const root=v==='HEADER'?document.querySelector('header.top'):sec; if(!root||!vis(root))return null;
     const probs=[];
     for(const c of root.querySelectorAll('*')){const s=getComputedStyle(c);if(!s.display.includes('flex')||s.flexDirection.startsWith('column'))continue;
       const kids=[...c.children].filter(vis).map(k=>{const ctl=k.matches('button,select,input:not([type=checkbox]):not([type=radio]),.btn')?k:k.querySelector(':scope > select,:scope > input:not([type=checkbox]):not([type=radio]),:scope > button');return ctl&&vis(ctl)?ctl:null}).filter(Boolean);
       if(kids.length<2)continue;
       const R=kids.map(k=>({k,r:k.getBoundingClientRect()}));
       // group by overlapping rows
       const rows=[];for(const x of R){let g=rows.find(g=>g.some(y=>x.r.top<y.r.bottom-2&&x.r.bottom>y.r.top+2));if(!g){g=[];rows.push(g)}g.push(x)}
       for(const g of rows){if(g.length<2)continue;const tops=g.map(x=>x.r.top),bots=g.map(x=>x.r.bottom),mid=g.map(x=>(x.r.top+x.r.bottom)/2);
         const dm=Math.max(...mid)-Math.min(...mid),dh=Math.max(...g.map(x=>x.r.height))-Math.min(...g.map(x=>x.r.height));
         if(dm>3||dh>6)probs.push({dm:Math.round(dm),dh:Math.round(dh),el:g.map(x=>(x.k.tagName+'.'+(x.k.className||'')+':'+(x.k.textContent||x.k.value||'').trim().slice(0,18)+'@'+Math.round(x.r.top)+'/'+Math.round(x.r.height))).join(' | '),cont:(c.id||c.className||c.tagName)})}}
     return probs},v);
   if(r&&r.length){out.push({div,v,n:r.length,r:r.slice(0,6)});}
  }
  await p.close?.();
 }
 fs.writeFileSync('/tmp/audit.json',JSON.stringify(out,null,1));console.log(out.length,'views with issues');for(const o of out)console.log(o.div,o.v,o.n,JSON.stringify(o.r[0]).slice(0,300));
 await b.close()})();
