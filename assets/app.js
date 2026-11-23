"use strict";
/* =====================================================================
   Previsto Cantieri - IGSA
   Frontend: calcolo previsto mensile, anagrafiche, utenti.
   ===================================================================== */
const MESI=["gennaio","febbraio","marzo","aprile","maggio","giugno","luglio","agosto","settembre","ottobre","novembre","dicembre"];
const GG=["lun","mar","mer","gio","ven","sab","dom"];
const REGOLE=["Previsto","No previsto","Recupero giorno precedente","Recupero giorno successivo"];
const RUOLI={admin:"Admin",operatore:"Operatore",lettura:"Lettura"};
const DAY=86400000;
const $=id=>document.getElementById(id);
const esc=s=>String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const nf=new Intl.NumberFormat("it-IT",{minimumFractionDigits:2,maximumFractionDigits:2});
const fmt=v=>Math.abs(v)<0.005?"":nf.format(v);
const fmtIn=v=>(!v?"":String(Math.round(v*10000)/10000).replace(".",","));
function parseNum(s){
  s=String(s??"").trim().replace(/\s/g,"").replace(",",".").replace(/^=/,"");
  if(!s)return 0;
  const m=s.match(/^(\d+(?:\.\d+)?)\/(\d+(?:\.\d+)?)$/);
  if(m){const b=+m[2];return b?(+m[1])/b:NaN}
  const v=Number(s);return isFinite(v)?v:NaN;
}
function dn(y,m,d){return Math.round(Date.UTC(y,m-1,d)/DAY)}
function ymd(n){const d=new Date(n*DAY);return [d.getUTCFullYear(),d.getUTCMonth()+1,d.getUTCDate()]}
function wd(n){return (new Date(n*DAY).getUTCDay()+6)%7}
function iso(n){const [y,m,d]=ymd(n);return `${y}-${String(m).padStart(2,"0")}-${String(d).padStart(2,"0")}`}
function fromIso(s){const m=/^(\d{4})-(\d{2})-(\d{2})$/.exec(s||"");return m?dn(+m[1],+m[2],+m[3]):null}
function itDate(s){const n=fromIso(s);if(n==null)return "";const [y,m,d]=ymd(n);return `${String(d).padStart(2,"0")}/${String(m).padStart(2,"0")}/${y}`}
function itDateTime(ts){if(!ts)return "";const d=new Date(String(ts).replace(" ","T")+"Z");return isNaN(d)?ts:d.toLocaleString("it-IT",{dateStyle:"short",timeStyle:"short"})}
function daysIn(y,m){return new Date(Date.UTC(y,m,0)).getUTCDate()}
/* giorno teorico 1-28: settimana del mese (lun-dom, la prima contiene il giorno 1), ciclica su 4 */
function teor(n){const [y,m,d]=ymd(n);const off=wd(dn(y,m,1));return (Math.floor((d-1+off)/7)%4)*7+wd(n)+1}
function easter(y){const a=y%19,b=Math.floor(y/100),c=y%100,d=Math.floor(b/4),e=b%4,f=Math.floor((b+8)/25),g=Math.floor((b-f+1)/3),h=(19*a+b-d-g+15)%30,i=Math.floor(c/4),k=c%4,l=(32+2*e+2*i-h-k)%7,m=Math.floor((a+11*h+22*l)/451);const x=h+l-7*m+114;return dn(y,Math.floor(x/31),(x%31)+1)}
function nazionali(y){
  const p=easter(y);
  const L=[[dn(y,1,1),"Capodanno"],[dn(y,1,6),"Epifania"],[p,"Pasqua"],[p+1,"Lunedì dell'Angelo"],[dn(y,4,25),"Festa della Liberazione"],[dn(y,5,1),"Festa del Lavoro"],[dn(y,6,2),"Festa della Repubblica"],[dn(y,8,15),"Ferragosto"]];
  if(y>=2026)L.push([dn(y,10,4),"San Francesco d'Assisi"]);
  L.push([dn(y,11,1),"Ognissanti"],[dn(y,12,8),"Immacolata Concezione"],[dn(y,12,25),"Natale"],[dn(y,12,26),"Santo Stefano"]);
  return L.sort((a,b)=>a[0]-b[0]);
}
function regolaCode(s){s=String(s||"").toLowerCase();return s.includes("preced")?3:s.includes("succes")?4:s.startsWith("no")?2:1}
function toast(msg){const t=$("toast");t.textContent=msg;t.classList.add("show");clearTimeout(toast._t);toast._t=setTimeout(()=>t.classList.remove("show"),3600)}
function banner(msg,err){const b=$("banner");b.textContent=msg||"";b.className="banner"+(err?" err":"")}
function ask(msg,yes="Conferma"){return new Promise(res=>{const d=$("dlg");$("dlgTxt").textContent=msg;$("dlgYes").textContent=yes;
  const done=v=>{d.close();$("dlgYes").onclick=$("dlgNo").onclick=null;res(v)};$("dlgYes").onclick=()=>done(true);$("dlgNo").onclick=()=>done(false);d.oncancel=()=>done(false);d.showModal()})}

/* ================= stato ================= */
const S={user:null,csrf:"",cantieri:new Map(),assunzioni:new Map(),clienti:new Map(),festivi:new Map(),extra:new Map(),lastView:null,loaded:false,
  year:0,month:0,collapsed:new Set(),sel:null,draft:null,dirty:false,kSel:null,kDraft:null,kDirty:false,fy:0,lastCalc:null,utenti:[],uEdit:null};
{const t=new Date();S.year=t.getFullYear();S.month=t.getMonth()+1;S.fy=S.year}
const canEdit=()=>S.user&&S.user.ruolo!=="lettura";
const isAdmin=()=>S.user&&S.user.ruolo==="admin";

/* ================= API ================= */
async function api(action,body){
  const opt={method:body===undefined?"GET":"POST",credentials:"same-origin",headers:{}};
  if(body!==undefined){opt.headers["Content-Type"]="application/json";opt.headers["X-CSRF-Token"]=S.csrf;opt.body=JSON.stringify(body)}
  let r;
  try{r=await fetch("api.php?a="+encodeURIComponent(action),opt)}catch(e){setSync("off","Server non raggiungibile");throw new Error("Server non raggiungibile: controlla la connessione.")}
  let data={};try{data=await r.json()}catch(e){}
  if(r.status===401&&action!=="login"){mostraLogin();throw new Error(data.errore||"Sessione scaduta.")}
  if(r.status===419){await caricaMe();throw new Error("Sessione rinnovata: ripeti l'operazione.")}
  if(!r.ok)throw new Error(data.errore||("Errore "+r.status));
  return data;
}
async function caricaMe(){const d=await api("me");S.csrf=d.csrf;S.user=d.utente;if(d.nomeApp)$("appName").textContent=d.nomeApp;return d}
function setSync(state,txt){$("syncDot").className="dot "+state;$("syncTxt").textContent=txt}

async function caricaDati(){
  try{
    const d=await api("dati");
    S.clienti=new Map(d.clienti.map(c=>[c.id,c]));
    S.cantieri=new Map(d.cantieri.map(c=>[c.id,c]));
    S.assunzioni=new Map(d.assunzioni.map(a=>[a.id,a]));
    S.festivi=new Map(d.festivi.map(f=>[f.id,f]));
    S.extra=new Map((d.extra||[]).map(e=>[e.id,e]));
    S.loaded=true;
    setSync("on","Aggiornato alle "+new Date().toLocaleTimeString("it-IT",{hour:"2-digit",minute:"2-digit"}));
    rerender();
  }catch(e){setSync("off","Dati non aggiornati");if(S.user)banner(e.message,true)}
}

/* ================= login / utente ================= */
function mostraLogin(){S.user=null;$("loginBox").hidden=false;setTimeout(()=>$("lgUser").focus(),50)}
$("loginForm").addEventListener("submit",async e=>{
  e.preventDefault();$("lgErr").textContent="";$("lgBtn").disabled=true;
  try{
    if(!S.csrf)await caricaMe();
    const d=await api("login",{username:$("lgUser").value.trim(),password:$("lgPass").value});
    S.csrf=d.csrf;S.user=d.utente;$("lgPass").value="";$("loginBox").hidden=true;avviaSessione();
  }catch(err){$("lgErr").textContent=err.message}
  finally{$("lgBtn").disabled=false}
});
$("umBtn").onclick=e=>{e.stopPropagation();const m=$("umMenu");m.classList.toggle("open");$("umBtn").setAttribute("aria-expanded",m.classList.contains("open"))};
document.addEventListener("click",()=>$("umMenu").classList.remove("open"));
$("umOut").onclick=async()=>{if((S.dirty||S.kDirty)&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;
  try{const d=await api("logout",{});S.csrf=d.csrf}catch(e){}S.dirty=S.kDirty=false;S.draft=S.kDraft=null;mostraLogin()};
function apriPwd(forzato){
  $("pwdForm").reset();$("pwCancel").hidden=!!forzato;
  $("pwdNote").textContent=forzato?"Al primo accesso, o dopo un reset, devi scegliere una nuova password personale.":"";
  $("pwdDlg").oncancel=e=>{if(forzato)e.preventDefault()};$("pwdDlg").showModal();
}
$("umPwd").onclick=()=>apriPwd(false);
$("pwCancel").onclick=()=>$("pwdDlg").close();
$("pwdForm").addEventListener("submit",async e=>{
  e.preventDefault();
  if($("pwNew").value!==$("pwNew2").value){toast("Le due password nuove non coincidono");return}
  try{await api("cambia_password",{attuale:$("pwOld").value,nuova:$("pwNew").value});$("pwdDlg").close();S.user.cambioPassword=false;toast("Password aggiornata")}
  catch(err){toast(err.message)}
});
function applicaRuolo(){
  document.body.classList.toggle("ro",!canEdit());
  $("tabUtenti").hidden=!isAdmin();
  $("umBtn").textContent=(S.user.nome||S.user.username)+" ▾";
  $("umWho").innerHTML=`${esc(S.user.username)} · <span class="role">${esc(RUOLI[S.user.ruolo])}</span>`;
  banner(canEdit()?"":"Accesso in sola lettura: puoi consultare il previsto e le anagrafiche.");
}
let pollTimer=null;
function avviaSessione(){
  applicaRuolo();
  if(S.user.cambioPassword)apriPwd(true);
  caricaDati();
  clearInterval(pollTimer);
  pollTimer=setInterval(()=>{if(S.user&&document.visibilityState==="visible"&&!S.dirty&&!S.kDirty&&!staScrivendo())caricaDati()},60000);
  const v=location.hash.slice(1);if(VIEWS.includes(v))showView(v);
}
document.addEventListener("visibilitychange",()=>{if(document.visibilityState==="visible"&&S.user&&!S.dirty&&!S.kDirty&&!staScrivendo())caricaDati()});
function staScrivendo(){const a=document.activeElement;return !!(a&&a.dataset&&a.dataset.xk)||$("exDlg").open}

/* ================= festivi ================= */
const natCache=new Map();
function natSet(y){if(!natCache.has(y))natCache.set(y,new Set(nazionali(y).map(x=>x[0])));return natCache.get(y)}
function festivoFn(cantName){
  const up=String(cantName||"").toUpperCase(),extra=new Set();
  for(const f of S.festivi.values()){const n=fromIso(f.data);if(n==null)continue;const k=String(f.cantiere||"").trim().toUpperCase();if(!k||up.includes(k))extra.add(n)}
  return n=>natSet(ymd(n)[0]).has(n)||extra.has(n);
}
function festivoGenerale(n){if(natSet(ymd(n)[0]).has(n))return true;for(const f of S.festivi.values())if(!String(f.cantiere||"").trim()&&fromIso(f.data)===n)return true;return false}

/* ================= calcolo ================= */
function calcRiga(ore,ini,fin,regola,isFest,first,nd){
  const M=12,res=new Array(nd+2*M).fill(0),i0=fromIso(ini),f0=fromIso(fin);
  const lav=t=>wd(t)!==6&&!isFest(t);
  for(let k=-M;k<nd+M;k++){
    const d=first+k;
    if(i0!=null&&d<i0)continue;if(f0!=null&&d>f0)continue;
    const h=+(ore&&ore[teor(d)-1])||0;if(!h)continue;
    let t=d;
    if(regola!==1&&isFest(d)){
      if(regola===2)continue;
      if(regola===3){t=d-1;while(!lav(t))t--}else{t=d+1;while(!lav(t))t++}
    }
    const idx=t-first+M;if(idx>=0&&idx<res.length)res[idx]+=h;
  }
  return res.slice(M,M+nd);
}
function overlap(ini,fin,a,b){const i=fromIso(ini),f=fromIso(fin);return !(i!=null&&i>b)&&!(f!=null&&f<a)}
function ordinaCantieri(){return [...S.cantieri.values()].sort((a,b)=>String(a.cliente||"").localeCompare(String(b.cliente||""),"it")||(a.idRiga||0)-(b.idRiga||0))}
function assunzioniDi(cid){return [...S.assunzioni.values()].filter(a=>a.cantiereId===cid).sort((a,b)=>a.idRiga-b.idRiga)}
function calcolaMese(){
  const y=S.year,m=S.month,nd=daysIn(y,m),first=dn(y,m,1),last=first+nd-1,festA=$("fFestA").checked;
  const blocks=[];
  for(const c of ordinaCantieri()){
    if(!overlap(c.inizio,c.fine,first,last))continue;
    const isF=festivoFn(c.cantiere),reg=regolaCode(c.gestione);
    const P=calcRiga(c.ore,c.inizio,c.fine,reg,isF,first,nd);
    const rowsA=[];
    for(const a of assunzioniDi(c.id)){
      if(!overlap(a.inizio,a.fine,first,last))continue;
      const v=calcRiga(a.ore,a.inizio,a.fine,festA?reg:1,isF,first,nd);
      const note=[];
      if(a.cantiereTesto&&a.cantiereTesto.trim().toUpperCase()!==String(c.cantiere||"").trim().toUpperCase())note.push("cantiere in Excel: "+a.cantiereTesto);
      if(fromIso(a.inizio)>first)note.push("dal "+itDate(a.inizio).slice(0,5));
      if(fromIso(a.fine)!=null&&fromIso(a.fine)<last)note.push("fino al "+itDate(a.fine).slice(0,5));
      rowsA.push({id:a.id,nome:a.dipendente||"(senza nome)",v,note:note.join(" · ")});
    }
    const totA=P.map((_,k)=>rowsA.reduce((s,r)=>s+r.v[k],0));
    const diff=P.map((p,k)=>Math.round((p-totA[k])*100)/100);
    blocks.push({id:c.id,c,P,rowsA,totA,diff,over:diff.filter(x=>x<0).length,regola:REGOLE[reg-1]});
  }
  return {y,m,nd,first,blocks};
}

/* ================= vista Previsto ================= */
const fmtC=v=>Math.abs(v)<0.005?"":nfC.format(v);   // celle giorno: senza zeri inutili
const nfC=new Intl.NumberFormat("it-IT",{minimumFractionDigits:0,maximumFractionDigits:2});
const norm=s=>String(s||"").trim().toUpperCase();
function extraDelMese(y,m,nd){
  return [...S.extra.values()].filter(e=>e.anno===y&&e.mese===m).map(e=>{
    const v=new Array(nd).fill(0);(e.ore||[]).slice(0,nd).forEach((x,i)=>v[i]=+x||0);
    const cli=e.clienteId?S.clienti.get(e.clienteId):null;
    return {...e,v,cliente:cli?cli.ragione_sociale:""};
  }).sort((a,b)=>(a.cliente||"~").localeCompare(b.cliente||"~","it")||a.cantiere.localeCompare(b.cantiere,"it")||a.dipendente.localeCompare(b.dipendente,"it"));
}
/* opzioni dei filtri, calcolate sui dati del mese */
function aggiornaFiltri(R,X){
  const keep=(sel,opts,ph)=>{const cur=sel.value;sel.innerHTML=`<option value="">${ph}</option>`+opts.map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join("");
    sel.value=opts.some(o=>o[0]===cur)?cur:"";sel.classList.toggle("on",!!sel.value)};
  const cli=new Map();
  for(const b of R.blocks)cli.set(String(b.c.clienteId),b.c.cliente);
  for(const e of X)if(e.clienteId)cli.set(String(e.clienteId),e.cliente);
  keep($("fCli"),[...cli].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i clienti");
  const fc=$("fCli").value;
  const cant=new Map();
  for(const b of R.blocks)if(!fc||String(b.c.clienteId)===fc)cant.set("c"+b.c.id,b.c.cantiere);
  for(const e of X)if(!fc||String(e.clienteId)===fc){const real=R.blocks.find(b=>norm(b.c.cantiere)===norm(e.cantiere));if(!real)cant.set("x"+norm(e.cantiere),e.cantiere+" (extra)")}
  keep($("fCant"),[...cant].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i cantieri");
  const dip=new Map();
  for(const b of R.blocks)for(const r of b.rowsA)dip.set(norm(r.nome),r.nome);
  for(const e of X)dip.set(norm(e.dipendente),e.dipendente);
  keep($("fDip"),[...dip].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i dipendenti");
}
/* applica i filtri: restituisce ciò che va mostrato e i totali */
function vista(){
  const R=calcolaMese(),nd=R.nd,X=extraDelMese(R.y,R.m,nd);
  aggiornaFiltri(R,X);
  const fc=$("fCli").value,fk=$("fCant").value,fd=$("fDip").value,onlyBad=$("fAlert").checked;
  const dipMode=!!fd;
  const cantNome=fk.startsWith("c")?norm((S.cantieri.get(+fk.slice(1))||{}).cantiere):fk.startsWith("x")?fk.slice(1):"";
  const blocks=[];
  for(const b of R.blocks){
    if(fc&&String(b.c.clienteId)!==fc)continue;
    if(fk&&!(fk==="c"+b.c.id))continue;
    if(onlyBad&&b.over===0)continue;
    const rows=dipMode?b.rowsA.filter(r=>norm(r.nome)===fd):b.rowsA;
    if(dipMode&&!rows.length)continue;
    blocks.push({...b,rows});
  }
  const extras=X.filter(e=>(!fc||String(e.clienteId)===fc)&&(!fk||norm(e.cantiere)===cantNome)&&(!fd||norm(e.dipendente)===fd));
  const z=()=>new Array(nd).fill(0);
  const gP=z(),gA=z(),gX=z();
  for(const b of blocks){if(!dipMode)b.P.forEach((v,k)=>gP[k]+=v);b.rows.forEach(r=>r.v.forEach((v,k)=>gA[k]+=v))}
  for(const e of extras)e.v.forEach((v,k)=>gX[k]+=v);
  return {R,blocks,extras,dipMode,dipNome:fd?$("fDip").selectedOptions[0].textContent:"",gP,gA,gX,filtrato:!!(fc||fk||fd||onlyBad)};
}
function renderPrevisto(){
  const act=document.activeElement,focusKey=act&&act.dataset?act.dataset.xk:null;
  const focusVal=focusKey?{v:act.value,s:act.selectionStart,e:act.selectionEnd}:null;
  const V=vista(),R=V.R;S.lastView=V;S.lastCalc=R;
  const nd=R.nd,first=R.first,sum=a=>a.reduce((s,x)=>s+x,0),r2=v=>Math.round(v*100)/100;
  const tP=sum(V.gP),tA=sum(V.gA),tX=sum(V.gX),nBad=V.blocks.filter(b=>b.over>0).length;
  const tiles=[];
  if(V.dipMode){
    tiles.push(`<div class="tile"><small>${esc(V.dipNome)} · ore assunzione</small><b>${nf.format(tA)} h</b></div>`,
      `<div class="tile"><small>Ore extra</small><b>${nf.format(tX)} h</b></div>`,
      `<div class="tile good"><small>Totale ore ${esc(MESI[R.m-1])}</small><b>${nf.format(tA+tX)} h</b></div>`,
      `<div class="tile"><small>Cantieri</small><b>${V.blocks.length+new Set(V.extras.map(e=>norm(e.cantiere))).size}</b></div>`);
  }else{
    tiles.push(`<div class="tile"><small>Budget P · ${esc(MESI[R.m-1])} ${R.y}</small><b>${nf.format(tP)} h</b></div>`,
      `<div class="tile"><small>Ore assunzione A</small><b>${nf.format(tA)} h</b></div>`,
      `<div class="tile ${tP-tA<-0.005?"bad":"good"}"><small>Differenza P − A</small><b>${nf.format(tP-tA)} h</b></div>`,
      `<div class="tile ${nBad?"bad":"good"}"><small>Cantieri con A &gt; P</small><b>${nBad} su ${V.blocks.length}</b></div>`,
      `<div class="tile"><small>Ore extra (senza previsto)</small><b>${nf.format(tX)} h</b></div>`);
  }
  $("tiles").innerHTML=tiles.join("")+(V.filtrato?`<div class="tile" style="align-self:center;border-style:dashed"><small>Totali calcolati</small><b style="font-size:13px">solo sui filtri attivi</b></div>`:"");
  const colCls=[];
  for(let k=0;k<nd;k++){const d=first+k,c=[];if(wd(d)===0&&k>0)c.push("mon");if(festivoGenerale(d))c.push("hol");else if(wd(d)===6)c.push("sun");colCls.push(c.join(" "))}
  const cells=(arr,neg)=>arr.map((v,k)=>`<td class="d ${colCls[k]}${neg&&v<0?" neg":""}">${fmtC(v)}</td>`).join("");
  const hrow=(cls,a,b,c,f)=>`<tr class="${cls}"><th class="c-name">${a}</th><th class="c-tipo">${b}</th><th class="c-tot">${c}</th>${Array.from({length:nd},(_,k)=>`<th class="d ${colCls[k]}">${f(k)}</th>`).join("")}</tr>`;
  let h=`<table class="cal"><colgroup><col class="k-name"><col class="k-tipo"><col class="k-tot">${"<col>".repeat(nd)}</colgroup><thead>`+
    hrow("days","Cliente · cantiere / dipendente","Tipo","Totale",k=>k+1)+
    hrow("wd","","","",k=>GG[wd(first+k)])+
    hrow("teo","giorno teorico","","",k=>teor(first+k));
  const tot=V.filtrato?"Totale filtrato":"Totale generale";
  if(!V.dipMode){
    const gD=V.gP.map((p,k)=>r2(p-V.gA[k]));
    h+=hrow("gt",tot,"P",fmt(tP),k=>fmtC(V.gP[k]))+hrow("gt","","A",fmt(tA),k=>fmtC(V.gA[k]))+
      `<tr class="gt"><th class="c-name"></th><th class="c-tipo">P−A</th><th class="c-tot${tP-tA<-0.005?" neg":""}">${fmt(r2(tP-tA))}</th>${gD.map((v,k)=>`<th class="d ${colCls[k]}${v<0?" neg":""}">${fmtC(v)}</th>`).join("")}</tr>`;
    if(tX)h+=hrow("gt gx","","Extra",fmt(tX),k=>fmtC(V.gX[k]));
  }else{
    h+=hrow("gt",esc(V.dipNome),"A",fmt(tA),k=>fmtC(V.gA[k]))+hrow("gt gx","","Extra",fmt(tX),k=>fmtC(V.gX[k]))+
      hrow("gt","","Tot",fmt(tA+tX),k=>fmtC(V.gA[k]+V.gX[k]));
  }
  h+=`</thead><tbody>`;
  for(const b of V.blocks){
    const col=!V.dipMode&&S.collapsed.has(b.id),tPb=sum(b.P),tAb=sum(b.totA);
    h+=`<tr class="bh${col?" collapsed":""}" data-id="${b.id}"><td class="c-name" title="Mostra/nascondi dipendenti"><span class="clienteLbl">${V.dipMode?"":`<span class="chev">▾</span>`}${esc(b.c.cliente)}</span>${esc(b.c.cantiere)}</td>
      <td class="info" colspan="${nd+2}">${V.dipMode?"":(b.over?`<span class="pill bad">A &gt; P in ${b.over} ${b.over===1?"giorno":"giorni"}</span>`:`<span class="pill ok">A ≤ P</span>`)}<span class="pill rule">Festivi: ${esc(b.regola)}</span>${!V.dipMode&&!b.rowsA.length?`<span class="pill warn">Nessuna assunzione nel mese</span>`:""}</td></tr>`;
    if(!V.dipMode)h+=`<tr class="rp"><td class="c-name">Budget previsto</td><td class="c-tipo">P</td><td class="c-tot">${fmt(tPb)}</td>${cells(b.P)}</tr>`;
    if(!col)for(const r of b.rows)h+=`<tr class="ra"><td class="c-name" title="${esc(r.nome)}">${esc(r.nome)}${r.note?`<small>${esc(r.note)}</small>`:""}</td><td class="c-tipo">A</td><td class="c-tot">${fmt(sum(r.v))}</td>${cells(r.v)}</tr>`;
    if(!V.dipMode){
      h+=`<tr class="rt"><td class="c-name">Totale assunzioni${col&&b.rowsA.length?` <span class="muted">(${b.rowsA.length})</span>`:""}</td><td class="c-tipo">Tot A</td><td class="c-tot">${fmt(tAb)}</td>${cells(b.totA)}</tr>`;
      h+=`<tr class="rd"><td class="c-name">Differenza P − A</td><td class="c-tipo">P−A</td><td class="c-tot${tPb-tAb<-0.005?" neg":""}">${fmt(r2(tPb-tAb))}</td>${cells(b.diff,true)}</tr>`;
    }
  }
  // attività extra
  if(V.extras.length||(!V.filtrato&&canEdit())){
    h+=`<tr class="xh"><td class="c-name"><span class="clienteLbl" style="color:#6a3fa0">Fuori previsto</span>Attività extra</td><td class="info" colspan="${nd+2}"><span class="pill rule">${V.extras.length} ${V.extras.length===1?"riga":"righe"} · ${nf.format(tX)} h</span>${canEdit()?`<button class="btn small" data-addex="1">+ Aggiungi riga extra</button>`:""}</td></tr>`;
    const ed=canEdit();
    for(const e of V.extras){
      const dc=e.v.map((v,k)=>`<td class="d ${colCls[k]}">${ed?`<input class="xin" inputmode="decimal" data-xk="${e.id}:${k}" aria-label="${esc(e.dipendente)} giorno ${k+1}" value="${esc(fmtIn(v))}">`:fmtC(v)}</td>`).join("");
      h+=`<tr class="rx" data-ex="${e.id}"><td class="c-name">${ed?`<button class="lnk" data-exedit="${e.id}" title="Modifica o elimina la riga">${esc(e.dipendente)}</button>`:esc(e.dipendente)}<span class="sub">${e.cliente?esc(e.cliente)+" · ":""}${esc(e.cantiere)}${e.note?" · "+esc(e.note):""}</span></td><td class="c-tipo">EX</td><td class="c-tot" data-extot="${e.id}">${fmt(sum(e.v))}</td>${dc}</tr>`;
    }
  }
  h+=`</tbody></table>`;
  if(!R.blocks.length&&!V.extras.length&&!canEdit())h=S.loaded?`<div class="empty">Nessun cantiere attivo a ${esc(MESI[R.m-1])} ${R.y}.</div>`:`<div class="empty">Caricamento…</div>`;
  else if(!V.blocks.length&&!V.extras.length&&V.filtrato)h=h.replace("<tbody>",`<tbody><tr><td class="c-name muted" colspan="${nd+3}" style="text-align:left;padding:20px">Nessun risultato con i filtri scelti.</td></tr>`);
  const wrap=$("calWrap"),st=wrap.scrollTop,sl=wrap.scrollLeft;
  renderPrevisto.busy=true;wrap.innerHTML=h;wrap.scrollTop=st;wrap.scrollLeft=sl;
  if(focusKey){const el=wrap.querySelector(`input[data-xk="${focusKey}"]`);if(el){el.value=focusVal.v;el.focus();try{el.setSelectionRange(focusVal.s,focusVal.e)}catch(e){}}}
  renderPrevisto.busy=false;
}
$("calWrap").addEventListener("click",e=>{
  const add=e.target.closest("[data-addex]");if(add){apriExtra(0);return}
  const ed=e.target.closest("[data-exedit]");if(ed){apriExtra(+ed.dataset.exedit);return}
  const tr=e.target.closest("tr.bh[data-id]");if(!tr||!e.target.closest(".c-name")||S.lastView?.dipMode)return;
  const id=+tr.dataset.id;S.collapsed.has(id)?S.collapsed.delete(id):S.collapsed.add(id);renderPrevisto();
});
/* modifica ore extra direttamente nel calendario */
$("calWrap").addEventListener("change",async e=>{
  const t=e.target;if(!t.dataset||!t.dataset.xk)return;
  const [id,k]=t.dataset.xk.split(":").map(Number),ex=S.extra.get(id);if(!ex)return;
  const v=parseNum(t.value);
  if(isNaN(v)||v<0||v>24){toast("Valore non valido: un numero tra 0 e 24, es. 2,5");t.value=fmtIn((ex.ore||[])[k]||0);return}
  const nd=daysIn(ex.anno,ex.mese),ore=new Array(nd).fill(0);(ex.ore||[]).slice(0,nd).forEach((x,i)=>ore[i]=+x||0);
  if(Math.abs(ore[k]-v)<1e-9){t.value=fmtIn(v);return}
  ore[k]=v;t.value=fmtIn(v);
  const prev=ex.ore;ex.ore=ore;
  setTimeout(renderPrevisto,0);
  try{await api("extra_salva",{id,anno:ex.anno,mese:ex.mese,clienteId:ex.clienteId||0,cantiere:ex.cantiere,dipendente:ex.dipendente,ore,note:ex.note||""});setSync("on","Salvato alle "+new Date().toLocaleTimeString("it-IT",{hour:"2-digit",minute:"2-digit"}))}
  catch(err){ex.ore=prev;toast(err.message);renderPrevisto()}
});
$("calWrap").addEventListener("focusin",e=>{if(e.target.dataset&&e.target.dataset.xk&&!renderPrevisto.busy)e.target.select()});
$("calWrap").addEventListener("keydown",e=>{
  const t=e.target;if(!t.dataset||!t.dataset.xk||e.key!=="Enter")return;
  e.preventDefault();const [id,k]=t.dataset.xk.split(":");const n=$("calWrap").querySelector(`input[data-xk="${id}:${+k+1}"]`);(n||t).blur();if(n)n.focus();
});
/* finestra riga extra */
let exEdit=0;
function apriExtra(id){
  if(!canEdit())return;
  exEdit=id;const e=id?S.extra.get(id):null;
  $("exTitle").textContent=id?"Modifica riga extra":"Nuova riga extra";
  $("exMese").textContent=`${MESI[S.month-1]} ${S.year}`;
  const L=[...S.clienti.values()].filter(k=>k.attivo||(e&&k.id===e.clienteId)).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  const fc=+$("fCli").value||0;
  $("exCli").innerHTML=`<option value="0">— nessuno —</option>`+L.map(k=>`<option value="${k.id}">${esc(k.ragione_sociale)}</option>`).join("");
  $("exCli").value=String(e?e.clienteId||0:fc);
  $("exCantList").innerHTML=[...new Set([...[...S.cantieri.values()].map(c=>c.cantiere),...[...S.extra.values()].map(x=>x.cantiere)])].sort().map(n=>`<option value="${esc(n)}"></option>`).join("");
  $("exDipList").innerHTML=[...new Set([...[...S.assunzioni.values()].map(a=>a.dipendente),...[...S.extra.values()].map(x=>x.dipendente)])].sort().map(n=>`<option value="${esc(n)}"></option>`).join("");
  $("exCant").value=e?e.cantiere:"";$("exDip").value=e?e.dipendente:"";$("exNote").value=e?e.note||"":"";
  $("exDel").hidden=!id;
  $("exDlg").showModal();(id?$("exDip"):$("exCant")).focus();
}
$("bAddEx").onclick=()=>apriExtra(0);
$("exCancel").onclick=()=>$("exDlg").close();
$("exForm").addEventListener("submit",async ev=>{
  ev.preventDefault();
  const e=exEdit?S.extra.get(exEdit):null,anno=e?e.anno:S.year,mese=e?e.mese:S.month,nd=daysIn(anno,mese);
  const ore=new Array(nd).fill(0);if(e)(e.ore||[]).slice(0,nd).forEach((x,i)=>ore[i]=+x||0);
  try{await api("extra_salva",{id:exEdit||0,anno,mese,clienteId:+$("exCli").value||0,cantiere:$("exCant").value.trim(),dipendente:$("exDip").value.trim(),ore,note:$("exNote").value.trim()});
    $("exDlg").close();toast(exEdit?"Riga aggiornata":"Riga extra aggiunta: inserisci le ore nel calendario");await caricaDati()}catch(err){toast(err.message)}
});
$("exDel").onclick=async()=>{
  const e=S.extra.get(exEdit);$("exDlg").close();
  if(!(await ask(`Eliminare la riga extra di ${e.dipendente} (${e.cantiere})?`,"Elimina")))return;
  try{await api("extra_elimina",{id:exEdit});toast("Riga eliminata");await caricaDati()}catch(err){toast(err.message)}
};
$("bExpand").onclick=()=>{S.collapsed.clear();renderPrevisto()};
$("bCollapse").onclick=()=>{for(const id of S.cantieri.keys())S.collapsed.add(id);renderPrevisto()};
["fCli","fCant","fDip","fAlert","fFestA"].forEach(id=>$(id).addEventListener("change",renderPrevisto));
$("bReset").onclick=()=>{$("fCli").value="";$("fCant").value="";$("fDip").value="";$("fAlert").checked=false;renderPrevisto()};
function setMonth(y,m){if(m<1){m=12;y--}if(m>12){m=1;y++}S.year=y;S.month=m;$("mSel").value=m;$("ySel").value=y;renderPrevisto()}
$("mSel").innerHTML=MESI.map((n,i)=>`<option value="${i+1}">${n}</option>`).join("");
$("mSel").onchange=()=>setMonth(S.year,+$("mSel").value);
$("ySel").onchange=()=>{const y=+$("ySel").value;if(y>=2000&&y<=2100)setMonth(y,S.month)};
$("mPrev").onclick=()=>setMonth(S.year,S.month-1);
$("mNext").onclick=()=>setMonth(S.year,S.month+1);
$("bExport").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const V=S.lastView||vista(),R=V.R,nd=R.nd,first=R.first;
  const r2=v=>Math.abs(v)<0.005?null:Math.round(v*100)/100;
  const filtri=[$("fCli").value&&"Cliente: "+$("fCli").selectedOptions[0].textContent,$("fCant").value&&"Cantiere: "+$("fCant").selectedOptions[0].textContent,$("fDip").value&&"Dipendente: "+V.dipNome,$("fAlert").checked&&"solo A>P"].filter(Boolean).join(" · ");
  const aoa=[[`Previsto ${MESI[R.m-1]} ${R.y}`+(filtri?` — ${filtri}`:"")],[],["Cliente","Cantiere","Tipo","Dipendente / descrizione","Note","Totale",...Array.from({length:nd},(_,k)=>k+1)],
    ["","","","","giorno settimana","",...Array.from({length:nd},(_,k)=>GG[wd(first+k)]+(festivoGenerale(first+k)?" (fest.)":""))],
    ["","","","","giorno teorico","",...Array.from({length:nd},(_,k)=>teor(first+k))]];
  const row=(cli,can,tipo,desc,note,arr)=>aoa.push([cli,can,tipo,desc,note,r2(arr.reduce((s,x)=>s+x,0)),...arr.map(r2)]);
  for(const b of V.blocks){
    if(!V.dipMode)row(b.c.cliente,b.c.cantiere,"P","Budget previsto",b.regola+(b.over?` · A>P in ${b.over} gg`:""),b.P);
    for(const r of b.rows)row(b.c.cliente,b.c.cantiere,"A",r.nome,r.note,r.v);
    if(!V.dipMode){row(b.c.cliente,b.c.cantiere,"Tot A","Totale assunzioni","",b.totA);row(b.c.cliente,b.c.cantiere,"P-A","Differenza P - A","",b.diff)}
    aoa.push([]);
  }
  for(const e of V.extras)row(e.cliente,e.cantiere,"EX",e.dipendente,e.note||"Attività extra",e.v);
  aoa.push([]);
  if(!V.dipMode)row("TOTALE","","P","","",V.gP);
  row("TOTALE","","A","","",V.gA);row("TOTALE","","EX","","",V.gX);
  const ws=XLSX.utils.aoa_to_sheet(aoa);ws["!cols"]=[{wch:20},{wch:40},{wch:6},{wch:28},{wch:26},{wch:9},...Array(nd).fill({wch:6})];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Previsto");
  XLSX.writeFile(wb,`Previsto_${R.y}_${String(R.m).padStart(2,"0")}${V.dipMode?"_"+V.dipNome.replace(/\W+/g,"_"):""}.xlsx`);
};

/* ================= vista Cantieri ================= */
function clone(o){return JSON.parse(JSON.stringify(o))}
function normOre(o){const r=new Array(28).fill(0);if(Array.isArray(o))o.slice(0,28).forEach((v,i)=>r[i]=+v||0);return r}
function renderList(){
  const q=$("lText").value.trim().toLowerCase(),today=Math.floor(Date.now()/DAY);
  let h="",cli=null;
  for(const c of ordinaCantieri()){
    if(q&&!`${c.cliente} ${c.cantiere}`.toLowerCase().includes(q))continue;
    if(c.cliente!==cli){cli=c.cliente;h+=`<li class="grp">${esc(cli||"Senza cliente")}</li>`}
    const nA=assunzioniDi(c.id).filter(a=>overlap(a.inizio,a.fine,today,today)).length,att=overlap(c.inizio,c.fine,today,today);
    h+=`<li><button data-id="${c.id}" aria-current="${S.sel===c.id}"><span class="t">${esc(c.cantiere||"(senza nome)")}</span><span class="s">${nA} ${nA===1?"dipendente attivo":"dipendenti attivi"} · ${att?"cantiere attivo":"non attivo oggi"} · ${esc(c.gestione||"Previsto")}</span></button></li>`;
  }
  $("cList").innerHTML=h||`<li class="empty">${S.cantieri.size?"Nessun risultato.":"Nessun cantiere."}</li>`;
}
$("lText").addEventListener("input",renderList);
$("cList").addEventListener("click",async e=>{const b=e.target.closest("button[data-id]");if(!b)return;if(S.dirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;openCantiere(+b.dataset.id)});
function openCantiere(id){
  const c=S.cantieri.get(id);if(!c)return;
  S.sel=id;S.dirty=false;
  S.draft={id,isNew:false,c:{...clone(c),ore:normOre(c.ore)},A:assunzioniDi(id).map(a=>({...clone(a),ore:normOre(a.ore)})),deleted:[]};
  renderList();renderEditor();
}
async function nuovoCantiere(clienteId){
  if(S.dirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;
  if(!S.clienti.size){toast("Prima crea almeno un cliente nella scheda Clienti.");showView("clienti");return}
  S.sel=null;S.dirty=true;
  S.draft={id:0,isNew:true,c:{idRiga:"nuovo",clienteId:clienteId||0,cantiere:"",inizio:iso(dn(S.year,S.month,1)),fine:"",gestione:"Previsto",ore:new Array(28).fill(0),versione:0},A:[],deleted:[]};
  showView("cantieri");renderList();renderEditor();$("e_cantiere")?.focus();
}
$("bNewC").onclick=()=>nuovoCantiere(0);
function weekGrid(key,ore){
  const dis=canEdit()?"":"disabled";
  let h=`<table class="wk"><thead><tr><th></th>${GG.map(g=>`<th>${g}</th>`).join("")}<th>sett.</th></tr></thead><tbody>`;
  for(let w=0;w<4;w++){
    h+=`<tr><th>Sett. ${w+1}</th>`;
    for(let d=0;d<7;d++){const i=w*7+d;h+=`<td><input inputmode="decimal" ${dis} aria-label="Settimana ${w+1} ${GG[d]}" data-k="${key}" data-i="${i}" value="${esc(fmtIn(ore[i]))}"></td>`}
    h+=`<td class="sum" data-sum="${key}-${w}">${fmt(ore.slice(w*7,w*7+7).reduce((s,x)=>s+x,0))}</td></tr>`;
  }
  return h+`<tr><th></th><td colspan="7" class="note" style="text-align:right;padding-right:6px">Totale 28 giorni</td><td class="sum" data-sum="${key}-t">${fmt(ore.reduce((s,x)=>s+x,0))}</td></tr></tbody></table>`;
}
function cmpGrid(){
  const D=S.draft,diff=D.c.ore.map((p,i)=>Math.round((p-D.A.reduce((s,a)=>s+(a.ore[i]||0),0))*100)/100);
  let h=`<table class="wk"><thead><tr><th></th>${GG.map(g=>`<th>${g}</th>`).join("")}</tr></thead><tbody>`;
  for(let w=0;w<4;w++){h+=`<tr><th>Sett. ${w+1}</th>`;for(let d=0;d<7;d++){const v=diff[w*7+d];h+=`<td class="cmp${v<0?" neg":""}">${fmt(v)||"·"}</td>`}h+=`</tr>`}
  return h+`</tbody></table>`;
}
function opzioniClienti(sel){
  const L=[...S.clienti.values()].filter(k=>k.attivo||k.id===sel).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  return `<option value="">— scegli il cliente —</option>`+L.map(k=>`<option value="${k.id}" ${k.id===sel?"selected":""}>${esc(k.ragione_sociale)}</option>`).join("");
}
function renderEditor(){
  const D=S.draft;if(!D){$("editor").innerHTML=`<div class="empty">Seleziona un cantiere dall'elenco.</div>`;return}
  const c=D.c,ro=canEdit()?"":"disabled";
  let h=`<div class="card"><div class="rowflex"><h2 style="margin:0">${D.isNew?"Nuovo cantiere":esc(c.cantiere||"(senza nome)")} <span class="muted" style="font-weight:400;font-size:13px">· Id riga ${esc(c.idRiga)}${c.aggiornatoDa?` · modificato da ${esc(c.aggiornatoDa)} il ${esc(itDateTime(c.aggiornato))}`:""}</span></h2>
    <div class="actions op-only">${D.isNew?"":`<button class="btn danger" id="bDelC">Elimina cantiere</button>`}</div></div>
    <div class="fields">
      <label for="e_cliente">Cliente<select id="e_cliente" ${ro}>${opzioniClienti(c.clienteId)}</select></label>
      <label for="e_cantiere">Cantiere<input id="e_cantiere" ${ro} value="${esc(c.cantiere)}"></label>
      <label for="e_inizio">Data inizio<input type="date" id="e_inizio" ${ro} value="${esc(c.inizio)}"></label>
      <label for="e_fine">Data fine<input type="date" id="e_fine" ${ro} value="${esc(c.fine)}"></label>
      <label for="e_gestione">Gestione festivi<select id="e_gestione" ${ro}>${REGOLE.map(r=>`<option ${regolaCode(c.gestione)===regolaCode(r)?"selected":""}>${r}</option>`).join("")}</select></label>
    </div>
    <div class="rowflex"><h3>Budget ore P · mese teorico (giorno 1 = lunedì, 28 = domenica)</h3><button class="btn op-only" data-copy="P">Copia settimana 1 su tutte</button></div>
    ${weekGrid("P",c.ore)}
  </div>
  <div class="card"><div class="rowflex"><h2 style="margin:0">Assunzioni (righe A)</h2><button class="btn primary op-only" id="bAddA">+ Aggiungi dipendente</button></div>`;
  if(!D.A.length)h+=`<p class="note">Nessun dipendente assunto su questo cantiere.</p>`;
  D.A.forEach((a,j)=>{
    h+=`<div class="emp"><div class="fields">
      <label for="a_dip_${j}">Dipendente<input id="a_dip_${j}" data-af="dipendente" data-j="${j}" ${ro} value="${esc(a.dipendente)}"></label>
      <label for="a_ini_${j}">Data inizio<input type="date" id="a_ini_${j}" data-af="inizio" data-j="${j}" ${ro} value="${esc(a.inizio)}"></label>
      <label for="a_fin_${j}">Data fine<input type="date" id="a_fin_${j}" data-af="fine" data-j="${j}" ${ro} value="${esc(a.fine)}"></label>
      <label>&nbsp;<span class="actions op-only"><button class="btn" data-copy="A${j}">Copia sett. 1 su tutte</button><button class="btn danger" data-dela="${j}">Rimuovi</button></span></label>
    </div>${weekGrid("A"+j,a.ore)}</div>`;
  });
  h+=`</div><div class="card"><h2>Confronto sul mese teorico: P − totale A</h2><p class="note">In rosso i giorni teorici in cui le ore di assunzione superano il budget.</p><div id="cmp">${cmpGrid()}</div></div>
  <div class="sticky-save op-only"><span id="dirtyLbl" class="${S.dirty?"dirty":"note"}">${S.dirty?"Modifiche non salvate":"Nessuna modifica"}</span>
   <span class="actions"><button class="btn" id="bUndo">Annulla modifiche</button><button class="btn primary" id="bSave">Salva cantiere</button></span></div>`;
  $("editor").innerHTML=h;
}
function markDirty(){S.dirty=true;const l=$("dirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
function refreshSums(key){
  const ore=key==="P"?S.draft.c.ore:S.draft.A[+key.slice(1)].ore;
  for(let w=0;w<4;w++){const e=document.querySelector(`[data-sum="${key}-${w}"]`);if(e)e.textContent=fmt(ore.slice(w*7,w*7+7).reduce((s,x)=>s+x,0))}
  const t=document.querySelector(`[data-sum="${key}-t"]`);if(t)t.textContent=fmt(ore.reduce((s,x)=>s+x,0));
  $("cmp").innerHTML=cmpGrid();
}
$("editor").addEventListener("change",e=>{
  const t=e.target,D=S.draft;if(!D)return;
  if(t.dataset.k){const ore=t.dataset.k==="P"?D.c.ore:D.A[+t.dataset.k.slice(1)].ore,v=parseNum(t.value);
    if(isNaN(v)||v<0||v>24){toast("Valore non valido: usa un numero tra 0 e 24, es. 1,5 oppure 10/6");t.value=fmtIn(ore[+t.dataset.i]);return}
    ore[+t.dataset.i]=v;t.value=fmtIn(v);refreshSums(t.dataset.k);markDirty();return}
  if(t.dataset.af){D.A[+t.dataset.j][t.dataset.af]=t.value;markDirty();return}
  const map={e_cantiere:"cantiere",e_inizio:"inizio",e_fine:"fine",e_gestione:"gestione"};
  if(t.id==="e_cliente"){D.c.clienteId=+t.value||0;markDirty();return}
  if(map[t.id]){D.c[map[t.id]]=t.value;markDirty()}
});
$("editor").addEventListener("click",async e=>{
  const t=e.target.closest("button");if(!t||!S.draft)return;const D=S.draft;
  if(t.dataset.copy){const ore=t.dataset.copy==="P"?D.c.ore:D.A[+t.dataset.copy.slice(1)].ore;for(let i=7;i<28;i++)ore[i]=ore[i%7];S.dirty=true;renderEditor();return}
  if(t.dataset.dela!==undefined){const j=+t.dataset.dela,a=D.A[j];if(!(await ask(`Rimuovere ${a.dipendente||"questo dipendente"} dal cantiere? La rimozione diventa definitiva quando salvi.`,"Rimuovi")))return;
    if(a.id)D.deleted.push(a.id);D.A.splice(j,1);S.dirty=true;renderEditor();return}
  if(t.id==="bAddA"){D.A.push({id:0,idRiga:"nuovo",dipendente:"",inizio:D.c.inizio||"",fine:"",ore:new Array(28).fill(0)});S.dirty=true;renderEditor();
    document.getElementById("a_dip_"+(D.A.length-1))?.focus();return}
  if(t.id==="bUndo"){if(D.isNew){S.draft=null;S.dirty=false;renderEditor();return}openCantiere(D.id);return}
  if(t.id==="bSave"){await salvaCantiere();return}
  if(t.id==="bDelC"){const n=D.A.length;if(!(await ask(`Eliminare il cantiere ${D.c.cantiere}${n?` e le sue ${n} assunzioni`:""}? L'operazione non si può annullare.`,"Elimina")))return;
    try{await api("cantiere_elimina",{id:D.id});S.draft=null;S.sel=null;S.dirty=false;renderEditor();toast("Cantiere eliminato");await caricaDati()}catch(err){toast(err.message)}}
});
async function salvaCantiere(){
  const D=S.draft,c=D.c;
  if(!c.clienteId){toast("Scegli il cliente");return}
  if(!String(c.cantiere).trim()){toast("Indica il nome del cantiere");return}
  if(c.inizio&&c.fine&&c.fine<c.inizio){toast("La data fine del cantiere è precedente alla data inizio");return}
  for(const a of D.A){if(!String(a.dipendente).trim()){toast("Indica il nome di ogni dipendente");return}if(a.inizio&&a.fine&&a.fine<a.inizio){toast(`Date non valide per ${a.dipendente}`);return}}
  const btn=$("bSave");btn.disabled=true;btn.textContent="Salvataggio…";
  try{
    const r=await api("cantiere_salva",{cantiere:{id:D.id||0,clienteId:c.clienteId,cantiere:c.cantiere,inizio:c.inizio||"",fine:c.fine||"",gestione:c.gestione,ore:c.ore,versione:c.versione||0},
      assunzioni:D.A.map(a=>({id:a.id||0,dipendente:a.dipendente,inizio:a.inizio||"",fine:a.fine||"",ore:a.ore})),eliminate:D.deleted});
    S.dirty=false;toast("Cantiere salvato");await caricaDati();openCantiere(r.id);
  }catch(err){toast(err.message);btn.disabled=false;btn.textContent="Salva cantiere"}
}

/* ================= vista Clienti ================= */
const CAMPI_K=[["ragione_sociale","Ragione sociale *"],["partita_iva","Partita IVA"],["codice_fiscale","Codice fiscale"],["indirizzo","Indirizzo"],["cap","CAP"],["citta","Città"],["provincia","Provincia"],
  ["referente","Referente"],["telefono","Telefono"],["email","Email"],["pec","PEC"],["codice_sdi","Codice SDI"]];
function renderKList(){
  const q=$("kText").value.trim().toLowerCase(),soloAtt=$("kAttivi").checked;
  const L=[...S.clienti.values()].filter(k=>(!soloAtt||k.attivo)&&(!q||`${k.ragione_sociale} ${k.partita_iva} ${k.citta} ${k.referente}`.toLowerCase().includes(q)))
    .sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  $("kList").innerHTML=L.map(k=>`<li><button data-id="${k.id}" aria-current="${S.kSel===k.id}"><span class="t">${esc(k.ragione_sociale)}${k.attivo?"":` <span class="badge-off">(non attivo)</span>`}</span><span class="s">${k.n_cantieri} ${k.n_cantieri===1?"cantiere":"cantieri"}${k.citta?" · "+esc(k.citta):""}${k.partita_iva?" · P.IVA "+esc(k.partita_iva):""}</span></button></li>`).join("")
    ||`<li class="empty">${S.clienti.size?"Nessun risultato.":"Nessun cliente."}</li>`;
}
$("kText").addEventListener("input",renderKList);$("kAttivi").addEventListener("change",renderKList);
$("kList").addEventListener("click",async e=>{const b=e.target.closest("button[data-id]");if(!b)return;if(S.kDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;openCliente(+b.dataset.id)});
function openCliente(id){const k=S.clienti.get(id);if(!k)return;S.kSel=id;S.kDirty=false;S.kDraft=clone(k);renderKList();renderKEditor()}
$("bNewK").onclick=async()=>{if(S.kDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;
  S.kSel=null;S.kDirty=false;S.kDraft={id:0,attivo:1,versione:0,note:"",n_cantieri:0};CAMPI_K.forEach(([f])=>S.kDraft[f]="");renderKList();renderKEditor();$("k_ragione_sociale")?.focus()};
function renderKEditor(){
  const k=S.kDraft;if(!k){$("kEditor").innerHTML=`<div class="empty">Seleziona un cliente dall'elenco.</div>`;return}
  const ro=canEdit()?"":"disabled";
  const cant=ordinaCantieri().filter(c=>c.clienteId===k.id);
  $("kEditor").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">${k.id?esc(k.ragione_sociale):"Nuovo cliente"}${k.aggiornato_da?` <span class="muted" style="font-weight:400;font-size:13px">· modificato da ${esc(k.aggiornato_da)} il ${esc(itDateTime(k.aggiornato))}</span>`:""}</h2>
     <div class="actions op-only">${k.id?`<button class="btn danger" id="bDelK">Elimina cliente</button>`:""}</div></div>
    <form id="kForm" class="frm">
      ${CAMPI_K.map(([f,l])=>`<label for="k_${f}">${l}<input id="k_${f}" data-kf="${f}" ${ro} value="${esc(k[f])}" ${f==="ragione_sociale"?"required":""}></label>`).join("")}
      <label class="wide" for="k_note">Note<textarea id="k_note" data-kf="note" ${ro}>${esc(k.note)}</textarea></label>
      <label class="chk wide"><input type="checkbox" id="k_attivo" data-kf="attivo" ${ro} ${k.attivo?"checked":""}> Cliente attivo</label>
      <div class="actions wide op-only"><button class="btn" type="button" id="bUndoK">Annulla modifiche</button><button class="btn primary" type="submit">Salva cliente</button><span id="kDirtyLbl" class="note"></span></div>
    </form></div>
    ${k.id?`<div class="card"><div class="rowflex"><h2 style="margin:0">Cantieri del cliente</h2><button class="btn op-only" id="bNewCK">+ Nuovo cantiere per questo cliente</button></div>
      ${cant.length?`<table class="simple"><tr><th>Cantiere</th><th>Periodo</th><th>Festivi</th><th class="num">Ore P / 28 gg</th><th class="num">Dipendenti</th></tr>
        ${cant.map(c=>`<tr class="click" data-cid="${c.id}"><td>${esc(c.cantiere)}</td><td>${esc(itDate(c.inizio))} – ${esc(itDate(c.fine)||"…")}</td><td>${esc(c.gestione)}</td><td class="num">${fmt((c.ore||[]).reduce((s,x)=>s+x,0))}</td><td class="num">${assunzioniDi(c.id).length}</td></tr>`).join("")}</table>`
      :`<p class="note">Nessun cantiere per questo cliente.</p>`}</div>`:""}`;
}
$("kEditor").addEventListener("input",e=>{const f=e.target.dataset.kf;if(!f||!S.kDraft)return;S.kDraft[f]=f==="attivo"?(e.target.checked?1:0):e.target.value;S.kDirty=true;const l=$("kDirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}});
$("kEditor").addEventListener("submit",async e=>{e.preventDefault();const k=S.kDraft;
  try{const r=await api("cliente_salva",k);S.kDirty=false;toast("Cliente salvato");await caricaDati();openCliente(r.id)}catch(err){toast(err.message)}});
$("kEditor").addEventListener("click",async e=>{
  const row=e.target.closest("tr[data-cid]");if(row){showView("cantieri");openCantiere(+row.dataset.cid);return}
  const t=e.target.closest("button");if(!t)return;
  if(t.id==="bUndoK"){if(S.kDraft.id)openCliente(S.kDraft.id);else{S.kDraft=null;S.kDirty=false;renderKEditor()}}
  if(t.id==="bNewCK"){nuovoCantiere(S.kDraft.id)}
  if(t.id==="bDelK"){if(!(await ask(`Eliminare il cliente ${S.kDraft.ragione_sociale}?`,"Elimina")))return;
    try{await api("cliente_elimina",{id:S.kDraft.id});S.kDraft=null;S.kSel=null;S.kDirty=false;renderKEditor();toast("Cliente eliminato");await caricaDati()}catch(err){toast(err.message)}}
});

/* ================= vista Festivi ================= */
function renderFestivi(){
  $("fyLbl").textContent=S.fy;
  $("natTable").innerHTML=`<tr><th>Data</th><th>Giorno</th><th>Festività</th></tr>`+nazionali(S.fy).map(([n,d])=>`<tr><td>${itDate(iso(n))}</td><td>${GG[wd(n)]}</td><td>${esc(d)}</td></tr>`).join("");
  const L=[...S.festivi.values()].sort((a,b)=>String(a.data).localeCompare(String(b.data)));
  $("extraTable").innerHTML=L.length?`<tr><th>Data</th><th>Descrizione</th><th>Cantiere</th><th></th></tr>`+L.map(f=>`<tr><td>${esc(itDate(f.data))}</td><td>${esc(f.descrizione)}</td><td>${esc(f.cantiere||"tutti")}</td><td style="text-align:right"><button class="btn danger op-only" data-delf="${f.id}">Elimina</button></td></tr>`).join(""):`<tr><td class="note">Nessuna festività aggiuntiva.</td></tr>`;
}
$("fyPrev").onclick=()=>{S.fy--;renderFestivi()};$("fyNext").onclick=()=>{S.fy++;renderFestivi()};
$("fForm").addEventListener("submit",async e=>{e.preventDefault();const d=$("fData").value;if(!d){toast("Indica la data");return}
  try{await api("festivo_aggiungi",{data:d,descrizione:$("fDesc").value.trim(),cantiere:$("fCant").value.trim()});$("fForm").reset();toast("Festività aggiunta");await caricaDati()}catch(err){toast(err.message)}});
$("extraTable").addEventListener("click",async e=>{const b=e.target.closest("[data-delf]");if(!b)return;try{await api("festivo_elimina",{id:+b.dataset.delf});await caricaDati()}catch(err){toast(err.message)}});

/* ================= Import Excel ================= */
let IMP=null;
function cellDate(v){
  if(v==null||v==="")return "";
  if(typeof v==="number"){const p=XLSX.SSF.parse_date_code(v);return p?iso(dn(p.y,p.m,p.d)):""}
  if(v instanceof Date)return iso(dn(v.getFullYear(),v.getMonth()+1,v.getDate()));
  const m=String(v).trim().match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/);if(m)return iso(dn(+m[3],+m[2],+m[1]));
  return fromIso(String(v).trim())!=null?String(v).trim():"";
}
async function leggiFile(file){
  if(typeof XLSX==="undefined")throw new Error("Libreria Excel non ancora caricata: riprova tra un attimo.");
  const wb=XLSX.read(await file.arrayBuffer(),{type:"array"});
  let sh=wb.Sheets["DB"];
  if(!sh)for(const n of wb.SheetNames){const s=wb.Sheets[n];if(String(s["D2"]?.v||"").toLowerCase().includes("tipo riga")){sh=s;break}}
  if(!sh)throw new Error("Nel file non c'è un foglio DB con la colonna 'Tipo riga'.");
  const rows=XLSX.utils.sheet_to_json(sh,{header:1,raw:true,defval:null});
  const P=[],A=[],warn=[];
  for(let i=2;i<rows.length;i++){
    const r=rows[i]||[],tipo=String(r[3]??"").trim().toUpperCase();if(tipo!=="P"&&tipo!=="A")continue;
    const idRiga=Number(r[2]);if(!idRiga){warn.push(`Riga ${i+1}: Id riga mancante, saltata`);continue}
    const ore=[];for(let k=0;k<28;k++){const v=r[9+k];const n=typeof v==="number"?v:parseNum(v);ore.push(isNaN(n)?0:n)}
    const base={idRiga,inizio:cellDate(r[0]),fine:cellDate(r[1]),ore};
    if(tipo==="P")P.push({...base,cliente:String(r[5]??"").trim(),cantiere:String(r[6]??"").trim(),gestione:REGOLE[regolaCode(r[8])-1]});
    else A.push({...base,idPadre:Number(r[4])||0,dipendente:String(r[7]??"").trim(),cantiereTesto:String(r[6]??"").trim()});
  }
  const idsP=new Set(P.map(p=>p.idRiga));
  for(const a of A){if(!idsP.has(a.idPadre)&&![...S.cantieri.values()].some(c=>c.idRiga===a.idPadre))warn.push(`${a.dipendente}: Id padre ${a.idPadre} non corrisponde a nessun cantiere (non verrà importata)`);
    else{const p=P.find(x=>x.idRiga===a.idPadre);if(p&&a.cantiereTesto&&a.cantiereTesto.toUpperCase()!==p.cantiere.toUpperCase())warn.push(`${a.dipendente}: Id padre ${a.idPadre} è "${p.cantiere}" ma il cantiere scritto è "${a.cantiereTesto}"`)}}
  const nomi=new Set([...S.clienti.values()].map(k=>k.ragione_sociale.toLowerCase()));
  const nuovi=[...new Set(P.map(p=>p.cliente).filter(c=>c&&!nomi.has(c.toLowerCase())))];
  const F=[],fs=wb.Sheets["Festivi"];
  if(fs){const fr=XLSX.utils.sheet_to_json(fs,{header:1,raw:true,defval:null});for(let i=4;i<fr.length;i++){const r=fr[i]||[];const d=cellDate(r[0]);if(d)F.push({data:d,descrizione:String(r[1]??"").trim(),cantiere:String(r[2]??"").trim()})}}
  return {P,A,F,warn,nuovi,nome:file.name};
}
function renderImport(){
  const el=$("impPreview");if(!IMP){el.innerHTML="";return}
  el.innerHTML=`<h3 style="margin:18px 0 8px">${esc(IMP.nome)}</h3>
   <p>${IMP.P.length} cantieri (righe P), ${IMP.A.length} assunzioni (righe A)${IMP.F.length?`, ${IMP.F.length} festività aggiuntive`:""}.
   ${IMP.nuovi.length?`<br>Clienti nuovi che verranno creati in anagrafica: <b>${IMP.nuovi.map(esc).join(", ")}</b>.`:""}</p>
   ${IMP.warn.length?`<div class="banner" style="margin:0 0 12px">${IMP.warn.map(esc).join("<br>")}</div>`:""}
   <div class="actions"><button class="btn primary" id="bImpMerge">Aggiorna e aggiungi</button>${isAdmin()?`<button class="btn danger" id="bImpReplace">Sostituisci tutti i cantieri</button>`:""}</div>
   <p class="note">Aggiorna e aggiungi: le righe con lo stesso Id riga vengono sovrascritte, le altre restano. Sostituisci (solo admin): cantieri e assunzioni che non sono nel file vengono cancellati; l'anagrafica clienti resta.</p>`;
}
async function eseguiImport(modo){
  if(modo==="sostituisci"&&!(await ask(`Cancellare i cantieri e le assunzioni che non sono nel file e sostituire tutto con il contenuto del file?`,"Sostituisci")))return;
  document.querySelectorAll("#impPreview button").forEach(b=>b.disabled=true);
  try{
    const r=await api("importa",{modo,P:IMP.P,A:IMP.A,F:IMP.F});
    toast(`Import completato: ${r.cantieri} cantieri, ${r.assunzioni} assunzioni${r.nuoviClienti?`, ${r.nuoviClienti} clienti nuovi`:""}`);
    if(r.avvisi&&r.avvisi.length)banner(r.avvisi.join(" · "));
    IMP=null;renderImport();$("fileIn").value="";await caricaDati();
  }catch(err){toast(err.message);document.querySelectorAll("#impPreview button").forEach(b=>b.disabled=false)}
}
async function onFile(f){if(!f)return;try{IMP=await leggiFile(f);renderImport()}catch(err){IMP=null;renderImport();toast(err.message||"File non leggibile")}}
$("fileIn").addEventListener("change",e=>onFile(e.target.files[0]));
const drop=$("drop");
drop.addEventListener("dragover",e=>{e.preventDefault();drop.classList.add("over")});
drop.addEventListener("dragleave",()=>drop.classList.remove("over"));
drop.addEventListener("drop",e=>{e.preventDefault();drop.classList.remove("over");onFile(e.dataTransfer.files[0])});
$("impPreview").addEventListener("click",e=>{if(e.target.id==="bImpMerge")eseguiImport("aggiorna");if(e.target.id==="bImpReplace")eseguiImport("sostituisci")});

/* ================= vista Utenti (admin) ================= */
async function caricaUtenti(){
  if(!isAdmin())return;
  try{
    const [u,l]=await Promise.all([api("utenti"),api("registro")]);
    S.utenti=u.utenti;
    $("uTable").innerHTML=`<tr><th>Utente</th><th>Nome</th><th>Ruolo</th><th>Stato</th><th>Ultimo accesso</th></tr>`+S.utenti.map(x=>`<tr class="click" data-uid="${x.id}"><td>${esc(x.username)}</td><td>${esc(x.nome)}</td><td><span class="role">${esc(RUOLI[x.ruolo])}</span></td><td>${x.attivo?"attivo":`<span class="badge-off">disattivato</span>`}${x.cambio_password?` <span class="pill warn">deve cambiare password</span>`:""}</td><td>${esc(itDateTime(x.ultimo_accesso))||"mai"}</td></tr>`).join("");
    $("logTable").innerHTML=`<tr><th>Quando</th><th>Utente</th><th>Azione</th><th>Dettaglio</th></tr>`+l.registro.map(r=>`<tr><td>${esc(itDateTime(r.ts))}</td><td>${esc(r.utente)}</td><td>${esc(r.azione.replace(/_/g," "))}</td><td>${esc(r.dettaglio)}</td></tr>`).join("");
  }catch(err){toast(err.message)}
}
function renderUForm(){
  const u=S.uEdit,f=$("uForm");if(!u){f.hidden=true;return}
  f.hidden=false;
  f.innerHTML=`<h2>${u.id?"Modifica utente "+esc(u.username):"Nuovo utente"}</h2>
   <form id="uFrm" class="frm" autocomplete="off">
    <label for="u_user">Nome utente<input id="u_user" required value="${esc(u.username||"")}"></label>
    <label for="u_nome">Nome e cognome<input id="u_nome" value="${esc(u.nome||"")}"></label>
    <label for="u_mail">Email<input id="u_mail" type="email" value="${esc(u.email||"")}"></label>
    <label for="u_ruolo">Ruolo<select id="u_ruolo">${Object.entries(RUOLI).map(([k,v])=>`<option value="${k}" ${u.ruolo===k?"selected":""}>${v}</option>`).join("")}</select></label>
    <label for="u_pass">${u.id?"Nuova password (lascia vuoto per non cambiarla)":"Password iniziale"}<input id="u_pass" type="password" autocomplete="new-password" ${u.id?"":"required"}></label>
    <label class="chk"><input type="checkbox" id="u_att" ${u.attivo!==0?"checked":""}> Utente attivo</label>
    <p class="note wide" style="margin:0">La password iniziale o reimpostata va cambiata dall'utente al primo accesso. Minimo 10 caratteri, con lettere e numeri.</p>
    <div class="actions wide"><button class="btn" type="button" id="uCancel">Chiudi</button>${u.id&&u.id!==S.user.id?`<button class="btn danger" type="button" id="uDel">Elimina utente</button>`:""}<button class="btn primary" type="submit">Salva utente</button></div>
   </form>`;
  f.scrollIntoView({behavior:"smooth",block:"nearest"});
}
$("bNewU").onclick=()=>{S.uEdit={id:0,ruolo:"operatore",attivo:1};renderUForm();$("u_user").focus()};
$("uTable").addEventListener("click",e=>{const r=e.target.closest("tr[data-uid]");if(!r)return;S.uEdit={...S.utenti.find(x=>x.id===+r.dataset.uid)};renderUForm()});
$("uForm").addEventListener("click",async e=>{
  if(e.target.id==="uCancel"){S.uEdit=null;renderUForm()}
  if(e.target.id==="uDel"){if(!(await ask(`Eliminare l'utente ${S.uEdit.username}?`,"Elimina")))return;
    try{await api("utente_elimina",{id:S.uEdit.id});S.uEdit=null;renderUForm();toast("Utente eliminato");caricaUtenti()}catch(err){toast(err.message)}}
});
$("uForm").addEventListener("submit",async e=>{e.preventDefault();
  const body={id:S.uEdit.id||0,username:$("u_user").value.trim(),nome:$("u_nome").value.trim(),email:$("u_mail").value.trim(),ruolo:$("u_ruolo").value,attivo:$("u_att").checked?1:0,password:$("u_pass").value};
  try{await api("utente_salva",body);S.uEdit=null;renderUForm();toast("Utente salvato");caricaUtenti()}catch(err){toast(err.message)}});

/* ================= navigazione ================= */
const VIEWS=["previsto","cantieri","clienti","festivi","importa","utenti"];
function showView(v){
  if(v==="utenti"&&!isAdmin())v="previsto";
  if(v==="importa"&&!canEdit())v="previsto";
  document.querySelectorAll("nav.tabs button").forEach(b=>b.setAttribute("aria-selected",String(b.dataset.view===v)));
  document.querySelectorAll(".view").forEach(s=>s.classList.toggle("active",s.id==="v-"+v));
  if(location.hash.slice(1)!==v)history.replaceState(null,"","#"+v);
  if(v==="cantieri")renderList();if(v==="clienti")renderKList();if(v==="festivi")renderFestivi();if(v==="utenti")caricaUtenti();
}
document.querySelectorAll("nav.tabs button").forEach(b=>b.onclick=()=>showView(b.dataset.view));
window.addEventListener("hashchange",()=>{const v=location.hash.slice(1);if(VIEWS.includes(v))showView(v)});
window.addEventListener("beforeunload",e=>{if(S.dirty||S.kDirty){e.preventDefault();e.returnValue=""}});
function rerender(){
  renderPrevisto();
  if($("v-cantieri").classList.contains("active"))renderList();
  if($("v-clienti").classList.contains("active"))renderKList();
  if($("v-festivi").classList.contains("active"))renderFestivi();
  if(S.draft&&!S.dirty&&!S.draft.isNew){if(S.cantieri.has(S.draft.id))openCantiere(S.draft.id);else{S.draft=null;S.sel=null;renderEditor()}}
  if(S.kDraft&&!S.kDirty&&S.kDraft.id){if(S.clienti.has(S.kDraft.id))openCliente(S.kDraft.id);else{S.kDraft=null;renderKEditor()}}
}

/* ================= avvio ================= */
(async()=>{
  setMonth(S.year,S.month);
  try{await caricaMe()}catch(e){banner(e.message,true);setSync("off","Server non disponibile");return}
  if(!S.user)mostraLogin();else avviaSessione();
})();
