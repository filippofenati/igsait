"use strict";
/* =====================================================================
   Previsto Cantieri - IGSA  ·  v3
   Previsto mensile con stati (Da inserire / Inserito / Controllato),
   giustificativi di assenza, ruoli e aree.
   ===================================================================== */
const MESI=["gennaio","febbraio","marzo","aprile","maggio","giugno","luglio","agosto","settembre","ottobre","novembre","dicembre"];
const GG=["lun","mar","mer","gio","ven","sab","dom"];
const REGOLE=["Previsto","No previsto","Recupero giorno precedente","Recupero giorno successivo"];
const RUOLI={admin:"Admin",direttore:"Direttore",gestore:"Gestore",amministrazione:"Amministrazione",lettura:"Lettura"};
const STATI={da_inserire:"Da inserire",inserito:"Inserito",controllato:"Controllato"};
const TIPOLOGIE={ordinario:"Pulizie ordinarie",extra:"Extra",periodico:"Periodici",generale:"Generale (costi comuni)"};
const CATEGORIE={materiale:"Materiale",attrezzatura:"Attrezzatura",servizio:"Servizio / prestazione",altro:"Altro"};
const MESI3=["Gen","Feb","Mar","Apr","Mag","Giu","Lug","Ago","Set","Ott","Nov","Dic"];
const DAY=86400000;
const $=id=>document.getElementById(id);
const esc=s=>String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const nf=new Intl.NumberFormat("it-IT",{minimumFractionDigits:2,maximumFractionDigits:2});
const nfC=new Intl.NumberFormat("it-IT",{minimumFractionDigits:0,maximumFractionDigits:2});
const fmt=v=>Math.abs(v)<0.005?"":nf.format(v);
const fmtC=v=>Math.abs(v)<0.005?"":nfC.format(v);
const fmtIn=v=>(!v?"":String(Math.round(v*10000)/10000).replace(".",","));
const norm=s=>String(s||"").trim().replace(/\s+/g," ").toUpperCase();
const r2=v=>Math.round(v*100)/100;
const sum=a=>a.reduce((s,x)=>s+x,0);
/* importi in euro: accetta 1.250,50 · 1250,5 · 1.000 · 1250.50 */
function parseImp(s){s=String(s??"").trim().replace(/\s|€/g,"");if(!s)return 0;
  if(s.includes(","))s=s.replace(/\./g,"").replace(",",".");else if(/^\d{1,3}(\.\d{3})+$/.test(s))s=s.replace(/\./g,"");
  return /^\d+(\.\d+)?$/.test(s)?+s:NaN}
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
function toast(msg,ms=3800){const t=$("toast");t.textContent=msg;t.classList.add("show");clearTimeout(toast._t);toast._t=setTimeout(()=>t.classList.remove("show"),ms)}
function banner(msg,err){const b=$("banner");b.textContent=msg||"";b.className="banner"+(err?" err":"")}
function ask(msg,yes="Conferma",soloOk=false){return new Promise(res=>{const d=$("dlg");$("dlgTxt").textContent=msg;$("dlgYes").textContent=yes;$("dlgNo").hidden=soloOk;
  const done=v=>{d.close();$("dlgYes").onclick=$("dlgNo").onclick=null;res(v)};$("dlgYes").onclick=()=>done(true);$("dlgNo").onclick=()=>done(false);d.oncancel=()=>done(false);d.showModal()})}

/* ================= stato ================= */
const S={ctSel:new Set(),canoni:new Map(),budgetOre:new Map(),budSel:new Set(),bdSel:new Set(),totAperti:(()=>{try{return localStorage.getItem("previsto_totali")==="1"}catch(_){return false}})(),treeOpen:new Set(),treeClosed:new Set(),frequenze:[],conti:[],destinazioni:new Map(),dipendenti:new Map(),articoli:[],dSel:null,dDraft:null,pSel:null,pDraft:null,budget:[],user:null,csrf:"",cantieri:new Map(),assunzioni:new Map(),clienti:new Map(),festivi:new Map(),aree:[],servizi:[],giust:[],
  mese:{key:"",stati:new Map(),righe:[],celle:new Map(),assenze:new Map(),coll:new Map()},selMode:null,richieste:[],rapportini:[],qDet:null,rDet:null,loaded:false,lastView:null,
  year:0,month:0,collapsed:new Set(),espB:new Set(),sel:null,draft:null,dirty:false,kSel:null,kDraft:null,kDirty:false,fy:0,utenti:[],uEdit:null};
{const t=new Date();S.year=t.getFullYear();S.month=t.getMonth()+1;S.fy=S.year}
const isAdmin=()=>S.user&&S.user.ruolo==="admin";
/* permessi per funzione: N nessuno, L sola lettura, M modifica (dal server) */
const livProg=p=>!S.user?"N":((S.user.programmi||{})[p]||"N");   // il "programma" è la divisione corrente (Facility Management, Strade e autostrade)
const perm=f=>{if(!S.user)return "N";if(S.user.ruolo==="admin")return "M";const p=(S.user.permessi||{})[f]||"N",lp=livProg(S.user.divisione||"facility");
  return lp==="N"?"N":lp==="L"&&p==="M"?(["rilevazione_controllo","rap_fatturabile","rap_fatturato","str_importi"].includes(f)?"N":"L"):p};
const puoV=f=>perm(f)!=="N",puoM=f=>perm(f)==="M";
const VIEW_FUNZ={conti:"analitica",paghe:"paghe",previsto:"rilevazione",documenti:"documenti",doccategorie:"documenti",segnalazioni:"segnalazioni",contratti:"contratti",contrmodello:"contratti",oredip:"rilevazione",ctrlcant:"rilevazione",richieste:"richieste",oreextra:"richieste",rapportini:"rapportini",cantieri:"anagrafiche",clienti:"anagrafiche",destinazioni:"anagrafiche",
  dipendenti:"anagrafiche",articoli:"#acq",budget:"anagrafiche",listini:"listini",rate:"rate",analitica:"analitica",festivi:"impostazioni",importa:"impostazioni",tabelle:"impostazioni",
  fornitori:"#acq",rda:"rda",utenti:"#amm",permessi:"#amm",aree:"#amm",flussi:"#amm",aziende:"#admin",integrita:"#admin",storico:"#admin",postaemail:"#admin",strade:"#strade",strcommittenti:"str_anagrafiche",strcontratti:"str_contratti",strcantieri:"str_cantieri",strprezzi:"str_contratti",strrisorse:"str_anagrafiche",strpersonale:"str_personale",strcalendario:"str_eventi",strcorsi:"#corsi",strselezione:"#hr",strmagazzini:"#mag",strmaganag:"#mag",strgiornata:"#strade",strprog:"str_programma",strdoc:"#doc",strdocconf:"#doc",stranomalie:"str_anomalie",strsicurezza:"#sic",strcontrol:"str_controlroom",strpresenze:"#pres",strrichieste:"str_selezione",strhrmodelli:"str_hr",strpersconf:"str_personale",strcosti:"str_costi",strtariffe:"str_tariffe",strprestazioni:"str_prestazioni",azzera:"#admin",home:"#home",prjimport:"prj_analitica",prjdati:"prj_analitica",prjcdc:"prj_analitica",prjvds:"prj_analitica",costipers:"paghe",confronto:"prj_analitica",preventivi:"preventivi",prevmodello:"preventivi"};
/* programmi: Facility Management (tutto quanto esisteva), Dati Project, Amministrazione (utenti e accessi) */
const PROGRAMMI={facility:{nome:"Facility Management",desc:"Rilevazione ore, extra e rapportini, commerciale, anagrafiche, contabilità, documenti.",icona:"🏢"},
  strade:{nome:"Strade e autostrade",desc:"Committenti, fornitori, accordi quadro, attuativi e ODL, cantieri; flusso degli acquisti.",icona:"🛣️"},
  admin:{nome:"Amministrazione",desc:"Utenti e accessi, ruoli e permessi, aree, flussi autorizzativi, aziende e divisioni.",icona:"🔐"}};
const ICONA_DIV={facility:"🏢",strade:"🛣️"};
const VISTE_COMUNI=["fornitori","articoli","rda","documenti","doccategorie","azzera"];   // stesse viste in tutte le divisioni
const progDi=v=>v==="home"?null:["utenti","permessi","aree","flussi","aziende","integrita","storico","postaemail"].includes(v)?"admin":VISTE_COMUNI.includes(v)?((S.user&&S.user.divisione)||"facility"):v.startsWith("str")?"strade":"facility";
const puoAmm=()=>!!(S.user&&S.user.puoAmministrare);
const progAccessibile=p=>p==="admin"?puoAmm():livProg(p)!=="N";
const vedeVista=v=>{const f=VIEW_FUNZ[v];if(f==="#home")return true;if(f==="#admin")return isAdmin();if(f==="#amm")return puoAmm();if(f==="#strade")return livProg("strade")!=="N";if(f==="#mag")return livProg("strade")!=="N"&&(puoV("str_magazzino"));if(f==="#pres")return livProg("strade")!=="N"&&(puoV("str_presenze")||puoV("str_controlroom"));if(f==="#doc")return livProg("strade")!=="N"&&(puoV("str_documenti")||puoV("str_magazzino"));if(f==="#sic")return livProg("strade")!=="N"&&(puoV("str_sicurezza")||puoV("str_controlroom"));if(f==="#hr")return livProg("strade")!=="N"&&(puoV("str_hr")||puoM("str_hr_autorizza"));if(f==="#corsi")return livProg("strade")!=="N"&&(puoV("str_eventi")||puoV("str_pagamenti"));if(f==="#acq")return livProg(progDi(v))!=="N"&&puoV(acqF());return livProg(progDi(v))!=="N"&&puoV(f)};
const puoPrevisto=()=>puoM("rilevazione");
const vedeImporti=()=>puoV("canoni_importi");
const vedeEconReport=()=>vedeImporti()&&!!S.user&&S.user.ruolo!=="gestore";   // report: il gestore non vede mai i dati economici   // dati economici dei canoni (parametrizzabile per ruolo)
const puoControllo=()=>puoM("rilevazione")&&puoM("rilevazione_controllo");
const puoExtra=()=>puoM("richieste");
const isAmm=()=>S.user&&S.user.ruolo==="amministrazione";
const puoFatturare=()=>puoM("rap_fatturato");
const puoFatturabile=()=>puoM("rap_fatturabile");

/* ================= API ================= */
async function api(action,body,query=""){
  const opt={method:body===undefined?"GET":"POST",credentials:"same-origin",headers:{}};
  if(body!==undefined){opt.headers["Content-Type"]="application/json";opt.headers["X-CSRF-Token"]=S.csrf;opt.body=JSON.stringify(body)}
  let r;
  try{r=await fetch("api.php?a="+encodeURIComponent(action)+query,opt)}catch(e){setSync("off","Server non raggiungibile");throw new Error("Server non raggiungibile: controlla la connessione.")}
  let data={};try{data=await r.json()}catch(e){}
  if(r.status===401&&action!=="login"){mostraLogin();throw new Error(data.errore||"Sessione scaduta.")}
  if(r.status===419){await caricaMe();throw new Error("Sessione rinnovata: ripeti l'operazione.")}
  if(r.status===428&&S.user){S.user.aziendaId=0;scegliAzienda(true);throw new Error(data.errore||"Scegli l'azienda.")}
  if(!r.ok)throw new Error(data.errore||("Errore "+r.status));
  return data;
}
async function caricaMe(){const d=await api("me");S.csrf=d.csrf;S.user=d.utente;S.versione=d.versione||"";if(d.nomeApp)$("appName").textContent=d.nomeApp;return d}
function setSync(state,txt){$("syncDot").className="dot "+state;$("syncDot").title=txt;$("syncTxt").textContent=txt}
const oraBreve=()=>new Date().toLocaleTimeString("it-IT",{hour:"2-digit",minute:"2-digit"});

async function caricaDati(){
  if(!S.user||livProg("facility")==="N")return;
  try{
    const d=await api("dati");
    S.clienti=new Map(d.clienti.map(c=>[c.id,c]));
    S.cantieri=new Map(d.cantieri.map(c=>[c.id,c]));
    S.assunzioni=new Map(d.assunzioni.map(a=>[a.id,a]));
    S.canoni=new Map((d.canoni||[]).map(x=>[x.id,x]));S.budgetOre=new Map((d.budgetOre||[]).map(x=>[x.id,x]));
    S.festivi=new Map(d.festivi.map(f=>[f.id,f]));
    S.aree=d.aree;S.contrattiBrevi=d.contrattiBrevi||[];S.servizi=d.servizi;S.giust=d.giustificativi;
    S.tipiAll=d.tipiAllegato||[];S.parametri=d.parametri||{};S.maggParziale=d.maggParziale??15;S.frequenze=d.frequenze||[];S.ruoli=d.ruoli||RUOLI;S.aziende=d.aziende||[];S.conti=d.pianoConti||[];
    S.destinazioni=new Map(d.destinazioni.map(x=>[x.id,x]));S.dipendenti=new Map(d.dipendenti.map(x=>[x.id,x]));S.articoli=d.articoli||[];
    $("dipList").innerHTML=[...S.dipendenti.values()].filter(x=>x.attivo).map(x=>`<option value="${esc(x.nominativo)}"></option>`).join("");
    if(puoV("rilevazione"))await caricaMese(true);
    S.loaded=true;
    setSync("on","Aggiornato alle "+oraBreve());
    rerender();
  }catch(e){setSync("off","Dati non aggiornati");if(S.user)banner(e.message,true)}
}
async function caricaMese(silenzioso){
  const d=await api("mese",undefined,`&anno=${S.year}&mese=${S.month}`);
  if(d.anno!==S.year||d.mese!==S.month)return;   // risposta di un mese non più selezionato
  S.mese={key:`${d.anno}-${d.mese}`,stati:new Map(d.stati.map(s=>[s.cantiereId,s])),righe:d.righe,
    celle:new Map(d.celle.map(([c,r,g,v])=>[`${c}|${r}|${g}`,v])),assenze:new Map(d.assenze.map(a=>[`${a.dipendente}|${a.data}`,a.codice])),
    coll:new Map((d.collegamenti||[]).map(x=>[`${x.cantiereId}|${x.riga}|${x.giorno}`,x]))};
  if(!silenzioso){renderPrevisto();if($("v-oredip").classList.contains("active"))renderOreDip();if($("v-ctrlcant").classList.contains("active"))renderCtrlCant()}
}

/* ================= login / utente ================= */
function mostraLogin(){S.user=null;$("loginBox").hidden=false;$("otpForm").hidden=true;$("loginForm").hidden=false;setTimeout(()=>$("lgUser").focus(),50)}
$("loginForm").addEventListener("submit",async e=>{
  e.preventDefault();$("lgErr").textContent="";$("lgBtn").disabled=true;
  try{
    if(!S.csrf)await caricaMe();
    const d=await api("login",{username:$("lgUser").value.trim(),password:$("lgPass").value});
    $("lgPass").value="";
    if(d.otp){mostraOtp(d);return}
    entrato(d);
  }catch(err){$("lgErr").textContent=err.message}
  finally{$("lgBtn").disabled=false}
});
function entrato(d){S.csrf=d.csrf;S.user=d.utente;$("loginBox").hidden=true;$("otpForm").hidden=true;$("loginForm").hidden=false;avviaSessione();if(d.avviso)banner(d.avviso,true)}
function mostraOtp(d){
  $("loginForm").hidden=true;$("otpForm").hidden=false;$("otpErr").textContent="";$("otpCod").value="";
  $("otpInfo").innerHTML=`Abbiamo inviato un codice a <b>${esc(d.email)}</b>. Inseriscilo qui sotto: vale 10 minuti.`+(d.codiceTest?`<br><span class="pill warn">Modalità prova · codice: ${esc(d.codiceTest)}</span>`:"");
  setTimeout(()=>$("otpCod").focus(),50);
}
$("otpForm").addEventListener("submit",async e=>{
  e.preventDefault();$("otpErr").textContent="";$("otpBtn").disabled=true;
  try{entrato(await api("verifica_otp",{codice:$("otpCod").value,ricorda:$("otpRic").checked}))}
  catch(err){$("otpErr").textContent=err.message;if(/rifai l'accesso/i.test(err.message))setTimeout(()=>{$("otpForm").hidden=true;$("loginForm").hidden=false},2500)}
  finally{$("otpBtn").disabled=false}
});
$("otpRe").onclick=async()=>{try{const d=await api("reinvia_otp",{});$("otpErr").textContent="";toast("Nuovo codice inviato");if(d.codiceTest)$("otpInfo").insertAdjacentHTML("beforeend",`<br><span class="pill warn">Nuovo codice di prova: ${esc(d.codiceTest)}</span>`)}catch(err){$("otpErr").textContent=err.message}};
$("otpBack").onclick=()=>{$("otpForm").hidden=true;$("loginForm").hidden=false;$("lgPass").focus()};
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
  document.body.classList.toggle("non-admin",!isAdmin());
  document.body.classList.toggle("no-prev",!puoPrevisto());
  document.body.classList.toggle("no-extra",!puoExtra());
  // menu: solo le sezioni che il ruolo può vedere
  aggiornaMenu();
  if(puoFatturare()&&!puoFatturabile()&&!$("rStato").dataset.init){$("rStato").value="fatturabile";$("rStato").dataset.init="1"}
  $("umBtn").textContent=(S.user.nome||S.user.username)+" ▾";
  $("umWho").innerHTML=`${esc(S.user.username)} · <span class="role">${esc(S.user.ruoloNome||S.user.ruolo)}</span>${S.user.area?`<br>Area: ${esc(S.user.area)}`:""}${S.versione?`<br><span class="note">Versione ${esc(S.versione)}</span>`:""}`;
  banner("");
}
let pollTimer=null;
/* ================= azienda di lavoro ================= */
function scegliAzienda(forzato){
  const L=S.user.aziende||[];
  if(!L.length){$("azList").innerHTML=`<div class="empty">Non sei abilitato a nessuna azienda: chiedi all'amministratore.</div>`}
  else $("azList").innerHTML=L.map(a=>`<button type="button" data-az="${a.id}" class="${a.id===S.user.aziendaId?"cur":""}">${esc(a.nome)}${a.id===S.user.aziendaId?" <small>(attuale)</small>":""}</button>`).join("");
  $("azChiudi").hidden=!!forzato;
  $("azDlg").oncancel=e=>{if(forzato)e.preventDefault()};
  if(!$("azDlg").open)$("azDlg").showModal();
}
$("azList").onclick=async e=>{const b=e.target.closest("button[data-az]");if(!b)return;
  if(+b.dataset.az===S.user.aziendaId){$("azDlg").close();return}
  if((S.dirty||S.kDirty)&&!(await ask("Ci sono modifiche non salvate: cambiando azienda andranno perse. Continuare?","Cambia azienda")))return;
  try{await api("azienda_scegli",{aziendaId:+b.dataset.az});S.dirty=S.kDirty=false;history.replaceState(null,"","#");location.reload()}catch(err){toast(err.message)}};
$("azChiudi").onclick=()=>$("azDlg").close();
$("azBtn").onclick=()=>scegliAzienda(false);
$("umAz").onclick=()=>scegliAzienda(false);
/* duplica un'anagrafica in un'altra azienda: tipo = cliente|destinazione|dipendente|cantiere|articolo|conto|listino */
const DUP_NOMI={cliente:"il cliente",destinazione:"la destinazione",dipendente:"il dipendente",cantiere:"il cantiere",articolo:"l'articolo",conto:"il conto",listino:"il listino"};
const DUP_NOTE={cantiere:"Vengono copiati anche le assunzioni (orari dei dipendenti). Cliente, cliente di fatturazione, destinazione, dipendenti e conto di ricavo vengono cercati per nome/codice nell'altra azienda e, se mancano, copiati. Non vengono copiati mesi, rate e movimenti.",
  listino:"Vengono copiate le righe; il cliente e gli articoli vengono cercati nell'altra azienda (per nome e codice) e, se mancano, copiati.",
  articolo:"La voce di spesa viene cercata per codice nell'altra azienda e, se manca, copiata.",
  cliente:"I documenti del cliente (contratti, capitolati) restano solo in questa azienda."};
const altreAziende=()=>(S.user.aziende||[]).filter(a=>a.id!==S.user.aziendaId);
function btnDuplica(tipo,id,small){return id&&altreAziende().length?`<button type="button" class="btn${small?" small":""}" title="Copia in un'altra azienda" data-dup="${tipo}" data-dupid="${id}">Duplica in altra azienda</button>`:""}
document.addEventListener("click",e=>{const b=e.target.closest("[data-dup]");if(!b)return;e.preventDefault();e.stopPropagation();apriDuplica(b.dataset.dup,+b.dataset.dupid,b.dataset.dupnome||"")},true);
function apriDuplica(tipo,id,nome){
  const L=altreAziende();if(!L.length){toast("Non ci sono altre aziende su cui sei abilitato");return}
  $("azDupTit").textContent=`Duplica ${DUP_NOMI[tipo]||""} in un'altra azienda`;
  $("azDupNote").textContent=(nome?nome+". ":"")+"Se nell'azienda scelta esiste già (stesso nome o codice) non viene copiato di nuovo. "+(DUP_NOTE[tipo]||"");
  $("azDupAz").innerHTML=L.map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("");
  $("azDupOk").onclick=async()=>{try{const d=await api("duplica_azienda",{tipo,id,aziendaId:+$("azDupAz").value});$("azDupDlg").close();toast(d.messaggio,5000)}catch(err){toast(err.message,6000)}};
  $("azDupDlg").showModal();
}
$("azDupNo").onclick=()=>$("azDupDlg").close();

/* menu: solo le voci del programma corrente che il ruolo può vedere */
function aggiornaMenu(){
  document.querySelectorAll("nav.tabs button[data-view]").forEach(b=>b.hidden=b.dataset.prog!==S.prog||!vedeVista(b.dataset.view));
  document.querySelectorAll("nav.tabs .grp").forEach(g=>g.hidden=g.dataset.prog!==S.prog||![...g.querySelectorAll("button[data-view]")].some(b=>!b.hidden));
  // titoletti dentro i menu: visibili solo se sotto c'è almeno una voce visibile
  document.querySelectorAll("nav.tabs .gsep").forEach(sep=>{let n=sep.nextElementSibling,vis=false;while(n&&!n.classList.contains("gsep")){if(n.matches("button[data-view]")&&!n.hidden){vis=true;break}n=n.nextElementSibling}sep.hidden=!vis});
  const p=PROGRAMMI[S.prog];$("progBtn").hidden=!S.user;$("progNome").textContent=S.prog==="admin"?"Amministrazione":S.user&&S.user.divisioneNome?S.user.divisioneNome+" ▾":S.user&&S.user.aziendaId?"Scegli la divisione":p?p.nome:"Pagina iniziale";
}
function primaVista(p){return p==="admin"?"utenti":p==="strade"?(["strcosti","strcantieri","strcontratti","rda","strcommittenti","fornitori"].find(vedeVista)||"strade"):(["previsto","richieste","rapportini","cantieri","rate","analitica","paghe"].find(vedeVista)||VIEWS.find(v=>progDi(v)==="facility"&&vedeVista(v))||"home")}
function apriHome(){
  $("homeSaluto").textContent=`Ciao ${S.user.nome||S.user.username}`;
  const az=(S.user.aziende||[]).find(a=>a.id===S.user.aziendaId);
  if(!az){$("homeNota").textContent="Scegli l'azienda su cui lavorare.";
    $("homeTiles").innerHTML=((S.user.aziende||[]).map(a=>`<button class="tile" type="button" data-az-apri="${a.id}"><span class="ic">🏛️</span><b>${esc(a.nome)}</b></button>`).join("")
      +(puoAmm()?`<button class="tile" type="button" data-prog-apri="admin"><span class="ic">🔐</span><b>Amministrazione</b><span class="note">${esc(PROGRAMMI.admin.desc)}</span></button>`:""))||`<div class="empty">Non sei abilitato a nessuna azienda: chiedi all'amministratore.</div>`;return}
  $("homeNota").textContent=`${az.nome}: scegli la divisione in cui lavorare. Puoi cambiare azienda dai pulsanti in alto e tornare qui con il pulsante ⌂.`;
  const D=S.user.divisioni||[];
  $("homeTiles").innerHTML=D.map(d=>`<button class="tile${d.id===S.user.divisioneId?" cur":""}" type="button" data-div-apri="${d.id}"><span class="ic">${ICONA_DIV[d.codice]||"📁"}</span><b>${esc(d.nome)}</b><span class="note">${esc((PROGRAMMI[d.codice]||{}).desc||"")}</span><span class="pill">${esc(d.ruoloNome||d.ruolo)}${d.solaLettura?" · consultazione":""}</span></button>`).join("")
    +(puoAmm()?`<button class="tile" type="button" data-prog-apri="admin"><span class="ic">🔐</span><b>Amministrazione</b><span class="note">${esc(PROGRAMMI.admin.desc)}</span></button>`:"")
    ||`<div class="empty">In ${esc(az.nome)} non sei abilitato a nessuna divisione: chiedi all'amministratore.</div>`;
}
$("homeTiles").addEventListener("click",async e=>{
  const b=e.target.closest("[data-prog-apri]");if(b){showView(primaVista(b.dataset.progApri));return}
  const d=e.target.closest("[data-div-apri]");if(d){if(+d.dataset.divApri===S.user.divisioneId){showView(primaVista(S.user.divisione));return}
    try{await api("divisione_scegli",{divisioneId:+d.dataset.divApri});history.replaceState(null,"","#");location.reload()}catch(err){toast(err.message)}return}
  const a=e.target.closest("[data-az-apri]");if(a)cambiaAzienda(+a.dataset.azApri);
});
async function cambiaAzienda(id){
  if(id===S.user.aziendaId){showView("home");return}
  if((S.dirty||S.kDirty)&&!(await ask("Ci sono modifiche non salvate: cambiando azienda andranno perse. Continuare?","Cambia azienda")))return;
  try{await api("azienda_scegli",{aziendaId:id});S.dirty=S.kDirty=false;history.replaceState(null,"","#");location.reload()}catch(err){toast(err.message)}
}
$("azSeg").addEventListener("click",e=>{const b=e.target.closest("[data-azs]");if(b)cambiaAzienda(+b.dataset.azs)});
$("progBtn").onclick=async()=>{if((S.dirty||S.kDirty)&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;S.dirty=S.kDirty=false;showView("home")};

function avviaSessione(){
  applicaRuolo();
  const az=(S.user.aziende||[]).find(a=>a.id===S.user.aziendaId);
  // aziende in alto (al posto del vecchio pulsante del programma), poi la divisione
  $("azBtn").hidden=true;
  $("azSeg").hidden=!(S.user.aziende||[]).length;
  $("azSeg").innerHTML=(S.user.aziende||[]).map(a=>`<button type="button" data-azs="${a.id}" class="${a.id===S.user.aziendaId?"on":""}" aria-pressed="${a.id===S.user.aziendaId}">${esc(a.nome)}</button>`).join("");
  $("umAz").hidden=(S.user.aziende||[]).length<2;
  document.title=(az?az.nome+" · ":"")+(S.user.divisioneNome?S.user.divisioneNome+" · ":"")+($("appName").textContent||"IgsaFacility");
  if(S.user.cambioPassword)apriPwd(true);
  // pagina iniziale: senza azienda o divisione si sceglie lì; altrimenti la vista dell'indirizzo o la prima della divisione
  let v=location.hash.slice(1);const mh=v.match(/^cantieri\/(\d+)$/);if(mh){v="cantieri";S.apriCantId=+mh[1]}const mr=v.match(/^rda\/(\d+)$/);if(mr){v="rda";S.rdaApri=+mr[1]}
  const md=v.match(/^strdip\/(\d+)(?:\/(\d+))?$/);if(md){v="strpersonale";S.dipApri=+md[1];S.dipVaiT=md[2]?+md[2]:null}
  avviaNotifiche();
  if(!az||!S.user.divisioneId){showView(VIEWS.includes(v)&&progDi(v)==="admin"&&vedeVista(v)?v:"home")}
  else showView(VIEWS.includes(v)&&v!=="home"&&vedeVista(v)?v:primaVista(S.user.divisione));
  caricaDati();
  clearInterval(pollTimer);
  pollTimer=setInterval(()=>{if(S.user&&document.visibilityState==="visible"&&!S.dirty&&!S.kDirty&&!staScrivendo())caricaDati()},60000);
}
document.addEventListener("visibilitychange",()=>{if(document.visibilityState==="visible"&&S.user&&!S.dirty&&!S.kDirty&&!staScrivendo())caricaDati()});
/* campi data: Chrome manda "change" appena le cifre digitate formano una data valida; ridisegnare in quel momento sostituisce il campo
   e il cursore salta. dopoData() esegue subito per gli altri campi, per una data in digitazione aspetta l'uscita dal campo
   (se si esce cliccando un pulsante non ridisegna: il pulsante ridisegna comunque e il dato è già nel modello). */
function dopoData(t,fn){if(t&&t.tagName==="INPUT"&&t.type==="date"&&document.activeElement===t){t._dopo=fn;return}fn()}
document.addEventListener("focusout",e=>{const t=e.target;if(!t||!t._dopo)return;const fn=t._dopo;t._dopo=null;const r=e.relatedTarget;if(r&&r.closest&&r.closest("button,[data-dlg]"))return;
  // dopo il ridisegno rimette il cursore nel campo in cui si stava andando (es. Tab da "inizio" a "fine")
  const chiave=r&&r.tagName&&(r.id?"#"+CSS.escape(r.id):[...r.attributes].filter(a=>a.name.startsWith("data-")).map(a=>`[${a.name}="${CSS.escape(a.value)}"]`).join(""));
  setTimeout(()=>{fn();if(chiave){const n=document.querySelector(r.tagName.toLowerCase()+chiave);if(n&&n!==document.activeElement)n.focus()}},0)},true);
/* aggiornamento automatico sospeso mentre si scrive: un campo con il cursore (le date non segnano "modificato" finché non sono complete) o una finestra aperta */
function staScrivendo(){const a=document.activeElement;
  if(a&&(a.dataset&&a.dataset.ck||a.isContentEditable||(["INPUT","TEXTAREA","SELECT"].includes(a.tagName)&&!["checkbox","radio","button","submit","file"].includes(a.type))))return true;
  return !!document.querySelector("dialog[open]")}

/* ================= festivi ================= */
const natCache=new Map();
function natSet(y){if(!natCache.has(y))natCache.set(y,new Set(nazionali(y).map(x=>x[0])));return natCache.get(y)}
function festivoFn(cantName){
  const up=String(cantName||"").toUpperCase(),extra=new Set();
  for(const f of S.festivi.values()){const n=fromIso(f.data);if(n==null)continue;const k=String(f.cantiere||"").trim().toUpperCase();if(!k||up.includes(k))extra.add(n)}
  return n=>natSet(ymd(n)[0]).has(n)||extra.has(n);
}
function festivoGenerale(n){if(natSet(ymd(n)[0]).has(n))return true;for(const f of S.festivi.values())if(!String(f.cantiere||"").trim()&&fromIso(f.data)===n)return true;return false}

/* ================= giustificativi ================= */
function giustDi(cod){return S.giust.find(g=>g.codice===cod)}
/* analizza un valore di cella: numero, codice di giornata (ML) o a ore (RO1.5) */
function leggiToken(t){
  if(t===null||t===undefined||t==="")return {num:0};
  if(typeof t==="number")return {num:t};
  const s=String(t).toUpperCase().replace(",",".").replace(/\s/g,"");
  const g=S.giust.find(x=>x.tipo==="giornata"&&x.codice===s);
  if(g)return {cod:s,tipo:"giornata"};
  if(/^\d+(\.\d+)?$/.test(s))return {num:+s};
  const o=S.giust.filter(x=>x.tipo==="ore"||x.tipo==="lavoro").sort((a,b)=>b.codice.length-a.codice.length).find(x=>s.startsWith(x.codice)&&/^\d+(\.\d+)?$/.test(s.slice(x.codice.length)));
  if(o)return {cod:o.codice,tipo:o.tipo,ore:+s.slice(o.codice.length)};
  return {cod:s,tipo:"sconosciuto"};
}
function tokTesto(t){const i=leggiToken(t);if(i.num!==undefined)return fmtC(i.num);if(i.tipo==="ore"||i.tipo==="lavoro")return i.cod+String(i.ore).replace(".",",");return i.cod}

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
function statoDi(cid){return (S.mese.stati.get(cid)||{}).stato||"da_inserire"}

/* righe calcolate dal previsto (cantiere in stato "Da inserire") */
function bloccoLive(c,y,m,nd,first,last){
  const isF=festivoFn(c.cantiere),reg=regolaCode(c.gestione),extra=c.tipologia==="extra",tipo=extra?"EX":"A";
  // P = somma dei budget ore attivi nel mese (ognuno nel periodo del suo canone)
  const P=new Array(nd).fill(0),perB=new Map();let nB=0;
  if(!extra)for(const cn of canoniDi(c.id))for(const b of budgetDi(cn.id)){const pe=periodoBudget(c,cn,b),q=budgetDi(cn.id).length;
    perB.set(b.id,{pe,desc:b.descrizione||cn.descrizione||(q>1?"Budget "+(budgetDi(cn.id).indexOf(b)+1):"Budget ore"),P:null});
    if(!overlap(pe.ini,pe.fin,first,last))continue;nB++;const v=calcRiga(b.ore,pe.ini,pe.fin,reg,isF,first,nd);perB.get(b.id).P=v;v.forEach((x,i)=>P[i]+=x)}
  // gruppi di budget sommati: budget collegati dagli stessi previsti (anche a catena)
  const ASS=assunzioniDi(c.id),princ=a=>perB.has(a.budgetId)?a.budgetId:((a.sommati||[]).find(x=>perB.has(x))||0);
  const par=new Map([...perB.keys()].map(k=>[k,k])),radice=x=>{while(par.get(x)!==x)x=par.get(x);return x},unisci=(x,y)=>{const r1=radice(x),r2_=radice(y);if(r1!==r2_)par.set(r1,r2_)};
  for(const a of ASS){const pb=princ(a);if(pb)for(const sb of a.sommati||[])if(perB.has(sb))unisci(sb,pb)}
  // budget impostati "insieme" (anagrafica del budget): una sola riga in rilevazione
  for(const id of perB.keys()){const t=(S.budgetOre.get(id)||{}).insiemeA;if(t&&perB.has(t))unisci(id,t)}
  const righe=[];
  for(const a of ASS){
    const pb=extra?0:princ(a);
    if(!extra&&(a.budgetId||(a.sommati||[]).length)&&!pb)continue;
    const bud=pb?[pb,...(a.sommati||[]).filter(x=>x!==pb&&perB.has(x))]:[];
    // periodi: quando è attivo almeno uno dei budget, dentro le date del previsto
    const per=bud.length?unisciPeriodi(bud.map(x=>perB.get(x).pe)).map(q=>({ini:maxD(q.ini,a.inizio),fin:minD(q.fin,a.fine)})).filter(q=>!q.ini||!q.fin||q.ini<=q.fin):[{ini:a.inizio,fin:a.fine}];
    const vis=per.filter(q=>overlap(q.ini,q.fin,first,last));if(!vis.length)continue;
    const ini=vis[0].ini,fin=vis[vis.length-1].fin;
    const base=new Array(nd).fill(0);vis.forEach(q=>calcRiga(a.ore,q.ini,q.fin,reg,isF,first,nd).forEach((v,i)=>base[i]+=v));
    const note=[];
    if(bud.length&&nB>1)note.push(bud.map(x=>perB.get(x).desc).filter(Boolean).join(" + "));
    if(a.cantiereTesto&&norm(a.cantiereTesto)!==norm(c.cantiere))note.push("cantiere in Excel: "+a.cantiereTesto);
    if(fromIso(ini)>first)note.push("dal "+itDate(ini).slice(0,5));
    if(fromIso(fin)!=null&&fromIso(fin)<last)note.push("fino al "+itDate(fin).slice(0,5));
    righe.push({key:"a"+a.id,nome:a.dipendente,tipo,base,note:note.join(" · "),gruppo:pb?radice(pb):0,_nb:bud.length,_bn:bud.length?bud.map(x=>perB.get(x).desc).join(" + "):""});
  }
  // dipendenti aggiunti nel mese: contano sulla riga di budget scelta (budget separati), altrimenti in "Altre righe"
  for(const r of S.mese.righe)if(r.cantiereId===c.id)righe.push({key:"x"+r.id,rid:r.id,nome:r.dipendente,tipo,base:new Array(nd).fill(0),note:r.note,aggiunta:true,gruppo:!extra&&r.budgetId&&perB.has(r.budgetId)?radice(r.budgetId):0});
  for(const r of righe){
    r.tok=[];r.v=[];r.man=[];
    const dip=norm(r.nome);
    for(let k=0;k<nd;k++){
      const man=S.mese.celle.get(`${c.id}|${r.key}|${k+1}`),ass=S.mese.assenze.get(`${dip}|${iso(first+k)}`),b=r.base[k];
      if(ass&&(b>0||man!==undefined)){r.tok.push(ass);r.v.push(0);r.man.push(true);continue}
      if(man!==undefined){
        const i=leggiToken(man);
        if(i.num!==undefined){r.tok.push(i.num);r.v.push(i.num)}
        else if(i.tipo==="ore"){r.tok.push(man);r.v.push(Math.max(0,b-i.ore))}
        else if(i.tipo==="lavoro"){r.tok.push(man);r.v.push(i.ore)}   // ore lavorate con codice (es. N2 notturne): contano come ore lavorate
        else if(i.tipo==="giornata"){r.tok.push(b);r.v.push(b);r.man.push(false);continue}   // assenza tolta altrove
        else{r.tok.push(man);r.v.push(0)}
        r.man.push(true);continue;
      }
      r.tok.push(b);r.v.push(b);r.man.push(false);
    }
  }
  // sottogruppi nella rilevazione solo se il cantiere ha più gruppi con budget nel mese
  const G=new Map();
  for(const [id,x] of perB){if(!x.P)continue;const r=radice(id);if(!G.has(r))G.set(r,{id:r,nomi:[],det:[],P:new Array(nd).fill(0)});const g=G.get(r);g.nomi.push(x.desc);g.det.push({nome:x.desc,P:x.P});x.P.forEach((v,i)=>g.P[i]+=v)}
  for(const r of righe)if(r.gruppo&&!G.has(r.gruppo)){const g={id:r.gruppo,nomi:[],det:[],P:new Array(nd).fill(0)};for(const [id,x] of perB)if(radice(id)===r.gruppo)g.nomi.push(x.desc);G.set(r.gruppo,g)}
  const gruppi=G.size>1?[...G.values()].map(g=>({id:g.id,nome:[...new Set(g.nomi)].join(" + "),P:g.P,det:g.det.length>1?g.det:null})):null;
  // un solo gruppo con più budget (es. tutti "insieme"): il dettaglio si apre dalla riga del budget previsto
  const detTot=G.size===1?(([g])=>g.det.length>1?g.det:null)([...G.values()]):null;
  if(gruppi)righe.forEach(r=>{if(r.note&&!r.aggiunta&&r._nb===1)r.note=r.note.split(" · ").filter(x=>x!==r._bn).join(" · ")});   // nei sottogruppi resta solo l'indicazione dei budget sommati
  return {P,righe,gruppi,detTot};
}
/* unione di periodi (date ISO, vuoto = aperto) in intervalli disgiunti */
function unisciPeriodi(L){
  const v=L.map(p=>[p.ini?fromIso(p.ini):-1e9,p.fin?fromIso(p.fin):1e9]).sort((a,b)=>a[0]-b[0]),out=[];
  for(const [a,b] of v){const l=out[out.length-1];if(l&&a<=l[1]+1)l[1]=Math.max(l[1],b);else out.push([a,b])}
  return out.map(([a,b])=>({ini:a<=-1e9?"":iso(a),fin:b>=1e9?"":iso(b)}));
}
function calcolaMese(){
  const y=S.year,m=S.month,nd=daysIn(y,m),first=dn(y,m,1),last=first+nd-1;
  const blocks=[];
  for(const c of ordinaCantieri()){
    if(c.tipologia==="generale")continue;   // i cantieri generali raccolgono solo costi comuni: non compaiono nella rilevazione
    const st=S.mese.stati.get(c.id),stato=statoDi(c.id),locked=stato!=="da_inserire"&&st&&st.snapshot;
    const haRighe=S.mese.righe.some(r=>r.cantiereId===c.id);
    if(!locked&&!haRighe&&!overlap(c.inizio,c.fine,first,last))continue;
    let P,righe,gruppi=null,detTot=null;
    if(locked){
      const tg=d=>Array.isArray(d)?d.map(x=>({nome:x.nome,P:x.P.slice(0,nd)})):null;
      P=st.snapshot.P.slice(0,nd);gruppi=Array.isArray(st.snapshot.gruppi)?st.snapshot.gruppi.map(g=>({...g,P:g.P.slice(0,nd),det:tg(g.det)})):null;detTot=tg(st.snapshot.detTot);
      let live=null;
      righe=st.snapshot.righe.map(r=>{
        let base=r.base;
        if(!Array.isArray(base)){live=live||bloccoLive(c,y,m,nd,first,last);const lr=live.righe.find(x=>x.key===r.key);base=lr?lr.base:new Array(nd).fill(0)}
        return {...r,man:new Array(nd).fill(false),base};
      });
    }else({P,righe,gruppi,detTot}=bloccoLive(c,y,m,nd,first,last));
    const rA=righe.filter(r=>r.tipo==="A"),rX=righe.filter(r=>r.tipo==="EX");
    const totA=P.map((_,k)=>sum(rA.map(r=>r.v[k]))),totX=P.map((_,k)=>sum(rX.map(r=>r.v[k])));
    const diff=P.map((p,k)=>r2(totA[k]-p));   // A − P: positivo = sforamento (rosso), negativo = risparmio (verde)
    const extra=c.tipologia==="extra";
    // i cantieri extra non vengono proposti: compaiono solo se l'utente vi ha aggiunto righe o scritto ore nel mese
    const pre=c.id+"|";let haCelle=false;if(extra&&!locked&&!haRighe)for(const k of S.mese.celle.keys())if(k.startsWith(pre)){haCelle=true;break}
    const nascosto=extra&&!locked&&!haRighe&&!haCelle;
    if(gruppi&&!extra)gruppi.forEach(g=>{g.A=P.map((_,k)=>sum(rA.filter(r=>r.gruppo===g.id).map(r=>r.v[k])))});
    blocks.push({nascosto,id:c.id,c,stato,locked:!!locked,aggDa:st?st.aggiornatoDa:"",aggIl:st?st.aggiornato:"",P,righe,totA,totX,diff,extra,gruppi:extra?null:gruppi,detTot:extra?null:detTot,
      over:extra?0:diff.filter(x=>x>0).length,regola:REGOLE[regolaCode(c.gestione)-1]});
  }
  return {y,m,nd,first,blocks};
}

/* ================= vista Previsto ================= */
function dipNote(nome){const n=norm(nome);for(const d of S.dipendenti.values())if(norm(d.nominativo)===n)return d.note||"";return ""}
function aggiornaFiltri(R){
  const keep=(sel,opts,ph)=>{const cur=sel.value;sel.innerHTML=`<option value="">${ph}</option>`+opts.map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join("");
    sel.value=opts.some(o=>o[0]===cur)?cur:"";sel.classList.toggle("on",!!sel.value)};
  R={...R,blocks:R.blocks.filter(b=>!b.nascosto)};
  const cli=new Map();for(const b of R.blocks)cli.set(String(b.c.clienteId),b.c.cliente);
  keep($("fCli"),[...cli].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i clienti");
  const fc=$("fCli").value,dest=new Map();
  for(const b of R.blocks)if((!fc||String(b.c.clienteId)===fc)&&b.c.destinazioneId)dest.set(String(b.c.destinazioneId),b.c.destinazione);
  keep($("fDest"),[...dest].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutte le destinazioni");
  const fdst=$("fDest").value,cant=[];
  for(const b of R.blocks)if((!fc||String(b.c.clienteId)===fc)&&(!fdst||String(b.c.destinazioneId)===fdst))cant.push([String(b.c.id),b.c.cantiere+(b.extra?" (extra)":"")]);
  keep($("fCant"),cant.sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i cantieri");
  const dip=new Map();for(const b of R.blocks)for(const r of b.righe)dip.set(norm(r.nome),r.nome);
  keep($("fDip"),[...dip].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i dipendenti");
  $("fStato").classList.toggle("on",!!$("fStato").value);
}
/* Ordina per destinazione: dentro ogni cliente i cantieri con la stessa destinazione stanno uno sotto l'altro
   (prima gli ordinari, poi gli extra); i gruppi restano nell'ordine in cui compare il loro primo cantiere. */
function ordinaPerDestinazione(blocks){
  const pos=new Map(blocks.map((b,i)=>[b,i])),primo=new Map();
  const chiave=b=>b.c.clienteId+"|"+(b.c.destinazioneId?"d"+b.c.destinazioneId:"c"+b.c.id);
  blocks.forEach((b,i)=>{const k=chiave(b);if(!primo.has(k))primo.set(k,i)});
  const primoCli=new Map();blocks.forEach((b,i)=>{if(!primoCli.has(b.c.clienteId))primoCli.set(b.c.clienteId,i)});
  blocks.sort((a,b)=>primoCli.get(a.c.clienteId)-primoCli.get(b.c.clienteId)||primo.get(chiave(a))-primo.get(chiave(b))
    ||(a.c.tipologia==="extra"?1:0)-(b.c.tipologia==="extra"?1:0)||pos.get(a)-pos.get(b));
}
try{$("fOrdDest").checked=localStorage.getItem("ordDest")==="1"}catch(_){}
$("fOrdDest").addEventListener("change",()=>{try{localStorage.setItem("ordDest",$("fOrdDest").checked?"1":"0")}catch(_){}renderPrevisto()});
function vista(){
  const R=calcolaMese(),nd=R.nd;
  aggiornaFiltri(R);
  const fc=$("fCli").value,fdst=$("fDest").value,fk=$("fCant").value,fd=$("fDip").value,fs=$("fStato").value,onlyBad=$("fAlert").checked,dipMode=!!fd;
  const blocks=[];
  for(const b of R.blocks){
    if(b.nascosto)continue;
    if(fc&&String(b.c.clienteId)!==fc)continue;
    if(fdst&&String(b.c.destinazioneId)!==fdst)continue;
    if(fk&&String(b.c.id)!==fk)continue;
    if(fs&&b.stato!==fs)continue;
    if(onlyBad&&b.over===0)continue;
    // filtro dipendente: si vedono per intero i cantieri dove ha lavorato (budget P e colleghi); i totali in alto restano suoi
    const rowsDip=dipMode?b.righe.filter(r=>norm(r.nome)===fd):b.righe;
    if(dipMode&&!rowsDip.length)continue;
    blocks.push({...b,rows:b.righe,rowsDip});
  }
  if($("fOrdDest").checked)ordinaPerDestinazione(blocks);
  const z=()=>new Array(nd).fill(0),gP=z(),gA=z(),gX=z();
  for(const b of blocks){if(!dipMode)b.P.forEach((v,k)=>gP[k]+=v);for(const r of b.rowsDip)r.v.forEach((v,k)=>(r.tipo==="EX"?gX:gA)[k]+=v)}
  return {R,blocks,dipMode,dipKey:fd,dipNome:fd?$("fDip").selectedOptions[0].textContent:"",gP,gA,gX,filtrato:!!(fc||fdst||fk||fd||fs||onlyBad)};
}
function riepilogoAssenze(V){
  const giorni=new Map(),ore=new Map();
  for(const b of V.blocks)for(const r of b.rowsDip)r.tok.forEach((t,k)=>{const i=leggiToken(t);
    if(i.tipo==="giornata")giorni.set(i.cod,(giorni.get(i.cod)||new Set()).add(norm(r.nome)+k));
    if(i.tipo==="ore"||i.tipo==="lavoro")ore.set(i.cod,(ore.get(i.cod)||0)+i.ore)});
  return [...[...giorni].map(([c,s])=>`${c}: ${s.size} ${s.size===1?"giorno":"giorni"}`),...[...ore].map(([c,h])=>`${c}: ${nfC.format(h)} h`)];
}
function pulsantiStato(b){
  if(!puoPrevisto())return "";
  const btn=(st,txt,cls="")=>`<button class="btn small ${cls}" data-stato="${st}" data-cid="${b.id}">${txt}</button>`;
  if(b.stato==="da_inserire")return btn("inserito","Segna Inserito","primary");
  if(b.stato==="inserito")return btn("da_inserire","Riporta a Da inserire")+(puoControllo()?btn("controllato","Segna Controllato","primary"):"");
  return puoControllo()?btn("inserito","Riporta a Inserito"):"";
}
function cellaCls(t,man){const i=leggiToken(t);if(i.tipo==="giornata")return " g-day g-"+i.cod;if(i.tipo==="ore")return " g-ore";if(i.tipo==="lavoro")return " g-lav";if(i.tipo==="sconosciuto")return " g-unk";return man?" man":""}
function renderPrevisto(){
  if(!S.user)return;
  const act=document.activeElement,focusKey=act&&act.dataset?act.dataset.ck:null;
  const focusVal=focusKey?{v:act.value,s:act.selectionStart,e:act.selectionEnd}:null;
  const V=vista(),R=V.R;S.lastView=V;
  const nd=R.nd,first=R.first;
  const tP=sum(V.gP),tA=sum(V.gA),tX=sum(V.gX),nBad=V.blocks.filter(b=>b.over>0).length;
  const nStati={da_inserire:0,inserito:0,controllato:0};V.blocks.forEach(b=>nStati[b.stato]++);
  const tiles=[];
  if(V.dipMode){
    tiles.push(`<div class="tile"><small>${esc(V.dipNome)} · ore lavorate A</small><b>${nf.format(tA)} h</b></div>`,
      `<div class="tile"><small>Ore extra</small><b>${nf.format(tX)} h</b></div>`,
      `<div class="tile good"><small>Totale ore ${esc(MESI[R.m-1])}</small><b>${nf.format(tA+tX)} h</b></div>`);
    const ass=riepilogoAssenze(V);
    tiles.push(`<div class="tile"><small>Giustificativi</small><b style="font-size:13px">${ass.length?esc(ass.join(" · ")):"nessuno"}</b></div>`);
  }else{
    tiles.push(`<div class="tile"><small>Budget P · ${esc(MESI[R.m-1])} ${R.y}</small><b>${nf.format(tP)} h</b></div>`,
      `<div class="tile"><small>Ore lavorate A</small><b>${nf.format(tA)} h</b></div>`,
      `<div class="tile ${tA-tP>0.005?"bad":"good"}" title="Positivo = ore sforate rispetto al previsto; negativo = ore risparmiate"><small>Scostamento A − P</small><b>${tA-tP>0.005?"+":""}${nf.format(r2(tA-tP))} h</b></div>`,
      `<div class="tile ${nBad?"bad":"good"}"><small>Cantieri con A &gt; P</small><b>${nBad} su ${V.blocks.filter(b=>!b.extra).length}</b></div>`,
      `<div class="tile"><small>Ore extra</small><b>${nf.format(tX)} h</b></div>`);
  }
  tiles.push(`<div class="tile"><small>Stato cantieri</small><b style="font-size:13px"><span class="st st-da_inserire">${nStati.da_inserire}</span> <span class="st st-inserito">${nStati.inserito}</span> <span class="st st-controllato">${nStati.controllato}</span></b></div>`);
  $("tiles").innerHTML=tiles.join("")+(V.filtrato?`<div class="tile" style="align-self:center;border-style:dashed"><small>Totali calcolati</small><b style="font-size:13px">solo sui filtri attivi</b></div>`:"");
  $("legend").innerHTML=`Giustificativi: `+S.giust.filter(g=>g.attivo).map(g=>`<span class="lg${g.tipo==="giornata"?" g-day g-"+esc(g.codice):g.tipo==="lavoro"?" g-lav":" g-ore"}">${esc(g.codice)}${g.tipo!=="giornata"?"<i>n</i>":""}</span> ${esc(g.descrizione)}`).join(" · ")+
    ` &nbsp;·&nbsp; <span class="lg man">3</span> ore modificate a mano &nbsp;·&nbsp; <span class="lg lk">4</span> ore collegate a una richiesta extra`+(V.R.blocks.some(b=>b.nascosto)?` &nbsp;·&nbsp; i cantieri <b>extra</b> non sono proposti: aggiungili con <b>+ Riga extra</b>`:"");
  const colCls=[];
  for(let k=0;k<nd;k++){const d=first+k,c=[];if(wd(d)===0&&k>0)c.push("mon");if(festivoGenerale(d))c.push("hol");else if(wd(d)===6)c.push("sun");colCls.push(c.join(" "))}
  const cells=(arr,sc)=>arr.map((v,k)=>`<td class="d ${colCls[k]}${sc&&v>0?" neg":sc&&v<0?" risp":""}">${fmtC(v)}</td>`).join("");
  const hrow=(cls,a,b,c,f)=>`<tr class="${cls}"><th class="c-name">${a}</th><th class="c-tipo">${b}</th><th class="c-tot">${c}</th>${Array.from({length:nd},(_,k)=>`<th class="d ${colCls[k]}">${f(k)}</th>`).join("")}</tr>`;
  let h=`<table class="cal"><colgroup><col class="k-name"><col class="k-tipo"><col class="k-tot">${"<col>".repeat(nd)}</colgroup><thead>`+
    hrow("days","Cliente · cantiere / dipendente","Tipo","Totale",k=>k+1)+hrow("wd","","","",k=>GG[wd(first+k)]);
  const tot=V.filtrato?"Totale filtrato":"Totale generale";
  const tg=`<button class="tottog" data-tottog type="button" aria-expanded="${S.totAperti}" title="${S.totAperti?"Comprimi":"Espandi"} le righe dei totali">${S.totAperti?"▾":"▸"}</button> `;
  if(!S.totAperti){
    const v=(l,n,neg)=>`<span class="tc">${l} <b${neg?' class="neg"':""}>${n}</b></span>`;
    const sint=V.dipMode?[v("A",fmt(tA)),tX?v("Extra",fmt(tX)):"",v("Tot",fmt(tA+tX))]:[v("P",fmt(tP)),v("A",fmt(tA)),v("A−P",(tA-tP>0.005?"+":"")+fmt(r2(tA-tP)),tA-tP>0.005),tX?v("Extra",fmt(tX)):""];
    h+=`<tr class="gt gtc"><th class="c-name">${tg}${V.dipMode?esc(V.dipNome):tot}</th><th class="c-tipo"></th><th class="c-tot"></th><th class="d tsint" colspan="${nd}">${sint.filter(Boolean).join("")}<span class="note">· clic su ▸ per vedere i totali per giorno</span></th></tr>`;
  }else if(!V.dipMode){
    const gD=V.gP.map((p,k)=>r2(V.gA[k]-p));
    h+=hrow("gt",tg+tot,"P",fmt(tP),k=>fmtC(V.gP[k]))+hrow("gt","","A",fmt(tA),k=>fmtC(V.gA[k]))+
      `<tr class="gt"><th class="c-name"></th><th class="c-tipo">A−P</th><th class="c-tot${tA-tP>0.005?" neg":tA-tP<-0.005?" risp":""}">${fmt(r2(tA-tP))}</th>${gD.map((v,k)=>`<th class="d ${colCls[k]}${v>0?" neg":v<0?" risp":""}">${fmtC(v)}</th>`).join("")}</tr>`;
    if(tX)h+=hrow("gt gx","","Extra",fmt(tX),k=>fmtC(V.gX[k]));
  }else{
    h+=hrow("gt",tg+esc(V.dipNome),"A",fmt(tA),k=>fmtC(V.gA[k]))+hrow("gt gx","","Extra",fmt(tX),k=>fmtC(V.gX[k]))+hrow("gt","","Tot",fmt(tA+tX),k=>fmtC(V.gA[k]+V.gX[k]));
  }
  h+=`</thead><tbody>`;
  let cliCorr=null;
  for(const b of V.blocks){
    if(b.c.clienteId!==cliCorr){
      cliCorr=b.c.clienteId;
      const nb=V.blocks.filter(x=>x.c.clienteId===cliCorr).length,col=S.collapsed.has(cliCorr);
      h+=`<tr class="ch${col?" collapsed":""}" data-cli="${cliCorr}"><td class="c-name" colspan="${nd+3}"><button class="chbtn" aria-expanded="${!col}" title="Mostra/nascondi i dipendenti di tutti i cantieri del cliente"><span class="chev">▾</span>${esc(b.c.cliente)}</button><span class="chn">${nb} ${nb===1?"cantiere":"cantieri"}</span></td></tr>`;
    }
    const col=!V.dipMode&&S.collapsed.has(b.c.clienteId),tPb=sum(b.P),tAb=sum(b.totA),tXb=sum(b.totX);
    const editabile=puoPrevisto()&&b.stato==="da_inserire";
    h+=`<tr class="bh st-row-${b.stato}" data-id="${b.id}"><td class="c-name">${vedeVista("cantieri")?`<a class="cant-link" href="#cantieri/${b.c.id}" target="_blank" rel="noopener" title="Apri l'anagrafica del cantiere in una nuova finestra">${esc(b.c.cantiere)}</a>`:esc(b.c.cantiere)}${b.c.destinazione&&norm(b.c.destinazione)!==norm(b.c.cantiere)?`<span class="dest">${esc(b.c.destinazione)}</span>`:""}</td>
      <td class="info" colspan="${nd+2}"><span class="pill st st-${b.stato}" title="${b.aggDa?`da ${esc(b.aggDa)} il ${esc(itDateTime(b.aggIl))}`:""}">${STATI[b.stato]}</span>${b.extra?`<span class="pill tip">Extra</span>`:b.c.tipologia==="periodico"?`<span class="pill tip">Periodici</span>`:""}${!b.extra?(b.over?`<span class="pill bad">A &gt; P in ${b.over} ${b.over===1?"giorno":"giorni"}</span>`:`<span class="pill ok">A ≤ P</span>`):""}${b.extra?"":`<span class="pill rule">Festivi: ${esc(b.regola)}</span>`}${b.c.note?`<span class="pill nota" title="${esc(b.c.note)}" tabindex="0">Note</span>`:""}${!V.dipMode&&!b.righe.length?`<span class="pill warn">Nessun dipendente nel mese</span>`:""}<span class="bh-act">${editabile&&b.extra&&b.righe.length?`<button class="btn small ${S.selMode&&S.selMode.cid===b.id?"primary":""}" data-selmode="${b.id}">${S.selMode&&S.selMode.cid===b.id?"Selezione attiva":"Collega ore"}</button>`:""}${editabile?`<button class="btn small" data-addrow="${b.id}">+ Dipendente</button>`:""}${pulsantiStato(b)}</span></td></tr>`;
    // budget "insieme": una riga col totale, il dettaglio dei singoli budget si apre con ▸
    const espandi=(chiave,det)=>{const ap=S.espB.has(chiave);return {btn:`<button class="espb" type="button" data-espb="${esc(chiave)}" aria-expanded="${ap}" title="${ap?"Nascondi":"Mostra"} il dettaglio dei budget">${ap?"▾":"▸"}</button>`,
      det:ap?det.map(x=>`<tr class="rpd"><td class="c-name">· ${esc(x.nome)}</td><td class="c-tipo">P</td><td class="c-tot">${fmt(sum(x.P))}</td>${cells(x.P)}</tr>`).join(""):""}};
    if(!b.extra){const e=b.detTot&&!b.gruppi?espandi(b.id+"|tot",b.detTot):null;
      h+=`<tr class="rp"><td class="c-name">${e?e.btn:""}Budget previsto${e?` <small>(${b.detTot.length} budget insieme)</small>`:""}</td><td class="c-tipo">P</td><td class="c-tot">${fmt(tPb)}</td>${cells(b.P)}</tr>${e?e.det:""}`}
    // con più gruppi di budget sommati: per ogni gruppo il suo P, i suoi dipendenti e lo scostamento; poi le altre righe
    let seq=b.rows;
    if(b.gruppi&&!col){const ids=new Set(b.gruppi.map(g=>g.id)),altre=b.rows.filter(r=>!ids.has(r.gruppo));
      seq=[];b.gruppi.forEach(g=>{seq.push({sub:g});seq.push(...b.rows.filter(r=>r.gruppo===g.id));seq.push({subEnd:g})});if(altre.length){seq.push({altre:true});seq.push(...altre)}}
    if(!col)for(const r of seq){
      if(r.sub){const g=r.sub,e=g.det?espandi(b.id+"|"+g.id,g.det):null;h+=`<tr class="rg"><td class="c-name" title="Budget insieme: le ore lavorate dei dipendenti qui sotto si confrontano con il totale di questi budget">${e?e.btn:"↳ "}${esc(g.nome)}</td><td class="c-tipo">P</td><td class="c-tot">${fmt(sum(g.P))}</td>${cells(g.P)}</tr>${e?e.det:""}`;continue}
      if(r.subEnd){const g=r.subEnd,dg=g.P.map((p,k)=>r2((g.A?g.A[k]:0)-p)),tg=sum(dg);h+=`<tr class="rgd"><td class="c-name">A − P ${esc(g.nome)}</td><td class="c-tipo">A−P</td><td class="c-tot${tg>0.005?" neg":tg<-0.005?" risp":""}">${fmt(r2(tg))}</td>${cells(dg,true)}</tr>`;continue}
      if(r.altre){h+=`<tr class="rg"><td class="c-name">↳ Altre righe</td><td class="c-tipo"></td><td class="c-tot"></td>${cells(new Array(b.P.length).fill(0))}</tr>`;continue}
      const inSel=S.selMode&&S.selMode.cid===b.id;
      const dc=r.tok.map((t,k)=>{
        const lk=S.mese.coll.get(`${b.id}|${r.key}|${k+1}`);
        const cls=cellaCls(t,r.man[k])+(lk?` lk lk-${lk.stato}${lk.segnalazione?" lk-sg":""}`:"");
        const tit=lk?` title="${lk.segnalazione?"Segnalazione":"Richiesta"} ${esc(lk.numero)} · ${esc(lk.oggetto)} · rapportino ${lk.rapportinoId} (${esc(STATI_RAP[lk.stato])})"`:"";
        if(inSel){const sk=`${r.key}|${k+1}`;return `<td class="d ${colCls[k]}${cls} selcell${S.selMode.set.has(sk)?" sel":""}" data-sk="${sk}"${tit}>${esc(tokTesto(t))}</td>`}
        if(lk&&!editabile)return `<td class="d ${colCls[k]}${cls}"${tit}>${esc(tokTesto(t))}</td>`;
        if(editabile)return `<td class="d ${colCls[k]}${cls}"${tit}><input class="xin" data-ck="${b.id}|${r.key}|${k+1}" aria-label="${esc(r.nome)} giorno ${k+1}" value="${esc(tokTesto(t))}"></td>`;
        return `<td class="d ${colCls[k]}${cls}">${esc(tokTesto(t))}</td>`;
      }).join("");
      const nome=r.aggiunta&&editabile?`<button class="lnk" data-rowedit="${b.id}|${r.rid}" title="Modifica o elimina la riga">${esc(r.nome)}</button>`:esc(r.nome);
      const nd_=dipNote(r.nome);
      h+=`<tr class="${r.tipo==="EX"?"rx":"ra"}${V.dipMode&&norm(r.nome)===V.dipKey?" dipsel":""}"><td class="c-name" title="${esc(r.nome+(nd_?"\nNote: "+nd_:""))}">${nd_?`<span class="nota-dot" aria-label="Il dipendente ha delle note"></span>`:""}${nome}${r.aggiunta?`<small class="agg">aggiunto nel mese${r.note?" · "+esc(r.note):""}</small>`:r.note?`<small>${esc(r.note)}</small>`:""}</td><td class="c-tipo">${r.tipo}</td><td class="c-tot">${fmt(sum(r.v))}</td>${dc}</tr>`;
    }
    if(b.extra)h+=`<tr class="rt"><td class="c-name">Totale extra${col&&b.righe.length?` <span class="muted">(${b.righe.length})</span>`:""}</td><td class="c-tipo">Tot EX</td><td class="c-tot">${fmt(tXb)}</td>${cells(b.totX)}</tr>`;
    if(!b.extra){
      h+=`<tr class="rt"><td class="c-name">Totale assunzioni${col&&b.righe.length?` <span class="muted">(${b.righe.length})</span>`:""}</td><td class="c-tipo">Tot A</td><td class="c-tot">${fmt(tAb)}</td>${cells(b.totA)}</tr>`;
      h+=`<tr class="rd"><td class="c-name" title="Positivo = ore sforate (rosso); negativo = ore risparmiate (verde)">Scostamento A − P</td><td class="c-tipo">A−P</td><td class="c-tot${tAb-tPb>0.005?" neg":tAb-tPb<-0.005?" risp":""}">${fmt(r2(tAb-tPb))}</td>${cells(b.diff,true)}</tr>`;
    }
  }
  h+=`</tbody></table>`;
  if(!R.blocks.length)h=S.loaded?`<div class="empty">Nessun cantiere attivo a ${esc(MESI[R.m-1])} ${R.y}${S.user.area?` per l'area ${esc(S.user.area)}`:""}.</div>`:`<div class="empty">Caricamento…</div>`;
  else if(!V.blocks.length)h=h.replace("<tbody>",`<tbody><tr><td class="c-name muted" colspan="${nd+3}" style="text-align:left;padding:20px">Nessun risultato con i filtri scelti.</td></tr>`);
  const wrap=$("calWrap"),st=wrap.scrollTop,sl=wrap.scrollLeft;
  renderPrevisto.busy=true;wrap.innerHTML=h;wrap.scrollTop=st;wrap.scrollLeft=sl;
  if(focusKey){const el=wrap.querySelector(`input[data-ck="${focusKey}"]`);if(el){el.value=focusVal.v;el.focus();try{el.setSelectionRange(focusVal.s,focusVal.e)}catch(e){}}}
  renderPrevisto.busy=false;
  $("hM").value=S.month;$("hY").value=S.year;$("ccM").value=S.month;$("ccY").value=S.year;
}
function trovaRiga(cid,key){const b=S.lastView&&S.lastView.R.blocks.find(x=>x.id===cid);return b?{b,r:b.righe.find(r=>r.key===key)}:{}}
$("calWrap").addEventListener("click",async e=>{
  {const eb=e.target.closest("[data-espb]");if(eb){const k=eb.dataset.espb;S.espB.has(k)?S.espB.delete(k):S.espB.add(k);renderPrevisto();return}}
  if(e.target.closest("[data-tottog]")){S.totAperti=!S.totAperti;try{localStorage.setItem("previsto_totali",S.totAperti?"1":"0")}catch(_){}renderPrevisto();return}
  const chb=e.target.closest("tr.ch .chbtn");
  if(chb){const id=+chb.closest("tr.ch").dataset.cli;S.collapsed.has(id)?S.collapsed.delete(id):S.collapsed.add(id);renderPrevisto();return}
  const add=e.target.closest("[data-addrow]");if(add){apriRiga(+add.dataset.addrow,0);return}
  const ed=e.target.closest("[data-rowedit]");if(ed){const [c,r]=ed.dataset.rowedit.split("|").map(Number);apriRiga(c,r);return}
  const sb=e.target.closest("[data-stato]");if(sb){await cambiaStato(+sb.dataset.cid,sb.dataset.stato);return}
  const sm=e.target.closest("[data-selmode]");if(sm){const cid=+sm.dataset.selmode;S.selMode=S.selMode&&S.selMode.cid===cid?null:{cid,set:new Set(),last:null};aggiornaSelBar();renderPrevisto();if(S.selMode)portaInVista(cid);return}
  const sc=e.target.closest("td.selcell");if(sc){selezionaCella(sc.dataset.sk,e.shiftKey);return}
});
/* modifica di una cella: ore, giustificativo o vuoto */
let salvataggi=Promise.resolve();
$("calWrap").addEventListener("change",e=>{
  const t=e.target;if(!t.dataset||!t.dataset.ck)return;
  const [cid,key,g]=t.dataset.ck.split("|"),k=+g-1;
  const {b,r}=trovaRiga(+cid,key);if(!r)return;
  const raw=t.value.trim(),base=r.base[k],ass=S.mese.assenze.get(`${norm(r.nome)}|${iso(S.lastView.R.first+k)}`);
  let valore;
  if(raw===""){valore=base>0?"0":null}
  else{
    const i=leggiToken(raw);
    if(i.num!==undefined){
      const n=parseNum(raw);
      if(isNaN(n)||n<0||n>24){toast("Ore non valide: un numero tra 0 e 24, es. 2,5");t.value=tokTesto(r.tok[k]);return}
      valore=(Math.abs(n-base)<1e-9&&!ass)?null:String(n);
    }else if(i.tipo==="sconosciuto"){toast(`"${raw}" non è un giustificativo valido. Codici: ${S.giust.filter(g=>g.attivo).map(g=>g.codice+(g.tipo!=="giornata"?"n":"")).join(", ")}`);t.value=tokTesto(r.tok[k]);return}
    else valore=raw;
  }
  const corpo={cantiereId:+cid,anno:S.year,mese:S.month,riga:key,giorno:+g,valore};
  // aggiornamento immediato sullo schermo, poi salvataggio in ordine
  const ck=`${cid}|${key}|${g}`;
  if(valore===null)S.mese.celle.delete(ck);else S.mese.celle.set(ck,valore);
  const info=valore===null?{}:leggiToken(valore),dk=`${norm(r.nome)}|${iso(S.lastView.R.first+k)}`;
  if(info.tipo==="giornata")S.mese.assenze.set(dk,info.cod);else if(ass)S.mese.assenze.delete(dk);
  setTimeout(renderPrevisto,0);
  salvataggi=salvataggi.then(async()=>{
    try{const res=await api("cella_salva",corpo);setSync("on","Salvato alle "+oraBreve());if(res.avviso)toast(res.avviso,6000)}
    catch(err){toast(err.message,6000)}
    if(info.tipo==="giornata"||ass)await caricaMese();
  });
});
$("calWrap").addEventListener("focusin",e=>{if(e.target.dataset&&e.target.dataset.ck&&!renderPrevisto.busy)e.target.select()});
$("calWrap").addEventListener("keydown",e=>{
  const t=e.target;if(!t.dataset||!t.dataset.ck||e.key!=="Enter")return;
  e.preventDefault();const [c,r,g]=t.dataset.ck.split("|");const n=$("calWrap").querySelector(`input[data-ck="${c}|${r}|${+g+1}"]`);t.blur();if(n)n.focus();
});
/* stato del cantiere nel mese */
async function cambiaStato(cid,nuovo){
  const c=S.cantieri.get(cid),att=statoDi(cid);
  const msg={inserito:att==="da_inserire"?`Confermi che la registrazione di "${c.cantiere}" per ${MESI[S.month-1]} ${S.year} è completa? Da questo momento previsto e ore non saranno più modificabili, se non riportando indietro lo stato.`:`Riportare "${c.cantiere}" allo stato Inserito?`,
    controllato:`Segnare "${c.cantiere}" come Controllato? Il gestore non potrà più modificarlo.`,
    da_inserire:`Riportare "${c.cantiere}" a Da inserire? Il cantiere torna modificabile e i valori non toccati a mano vengono ricalcolati dall'anagrafica.`}[nuovo];
  if(!(await ask(msg,STATI[nuovo])))return;
  await salvataggi;
  try{
    let snapshot;
    if(att==="da_inserire"){
      await caricaDati();               // dati freschi prima di congelare il mese
      const b=calcolaMese().blocks.find(x=>x.id===cid);
      if(!b){toast("Cantiere non trovato: ricarica la pagina.");return}
      snapshot={P:b.P,detTot:b.detTot||null,gruppi:b.gruppi?b.gruppi.map(g=>({id:g.id,nome:g.nome,P:g.P,det:g.det||null})):null,righe:b.righe.map(r=>({key:r.key,nome:r.nome,tipo:r.tipo,tok:r.tok,v:r.v,base:r.base,note:r.note||"",aggiunta:!!r.aggiunta,gruppo:r.gruppo||0}))};
    }
    await api("stato_salva",{cantiereId:cid,anno:S.year,mese:S.month,stato:nuovo,atteso:att,snapshot});
    toast(`${c.cantiere}: ${STATI[nuovo]}`);await caricaMese();
  }catch(err){toast(err.message,6000);await caricaMese()}
}
/* finestra aggiunta/modifica dipendente del mese */
let rgEdit={cid:0,rid:0};
function apriRiga(cid,rid){
  if(!puoPrevisto())return;
  rgEdit={cid,rid};
  const r=rid?S.mese.righe.find(x=>x.id===rid):null;
  const L=(S.lastView?S.lastView.R.blocks:[]).filter(b=>b.stato==="da_inserire"&&(cid?b.id===cid:b.extra));
  if(!L.length){toast(cid?"Il cantiere non è modificabile.":"Nessun cantiere di tipo Extra disponibile in questo mese. L'amministratore può crearne uno in Cantieri e assunzioni (tipologia Extra).",6000);return}
  $("exTitle").textContent=rid?"Modifica dipendente aggiunto":cid?"Aggiungi dipendente al cantiere":"Nuova riga extra";
  $("exNoteTop").textContent=`Riga valida solo per ${MESI[S.month-1]} ${S.year}. Le ore si scrivono direttamente nel calendario.`;
  $("exCant").innerHTML=L.map(b=>`<option value="${b.id}">${esc(b.c.cliente)} · ${esc(b.c.cantiere)}</option>`).join("");
  $("exCant").disabled=!!cid;
  $("exDipList").innerHTML=[...S.dipendenti.values()].filter(x=>x.attivo).map(x=>`<option value="${esc(x.nominativo)}"></option>`).join("");
  $("exDip").value=r?r.dipendente:"";$("exNote").value=r?r.note||"":"";
  // budget separati: si sceglie su quale riga di budget conta il dipendente
  const bl=cid?L.find(b=>b.id===cid):null,G=bl&&bl.gruppi&&!bl.locked?bl.gruppi:null;$("exBudL").hidden=!G;
  if(G){const cur=r&&r.budgetId?((bl.righe.find(x=>x.rid===r.id)||{}).gruppo||0):G[0].id;
    $("exBud").innerHTML=G.map(g=>`<option value="${g.id}" ${g.id===cur?"selected":""}>${esc(g.nome)}</option>`).join("")+`<option value="0" ${r&&!cur?"selected":""}>Altre righe (non conta su un budget)</option>`}
  $("exDel").hidden=!rid;
  $("exDlg").showModal();$("exDip").focus();
}
$("bAddEx").onclick=()=>apriRiga(0,0);
$("exCancel").onclick=()=>$("exDlg").close();
$("exForm").addEventListener("submit",async ev=>{
  ev.preventDefault();
  const cid=rgEdit.cid||+$("exCant").value;
  try{await api("riga_mese_salva",{id:rgEdit.rid||0,cantiereId:cid,anno:S.year,mese:S.month,dipendente:$("exDip").value.trim(),note:$("exNote").value.trim(),budgetId:$("exBudL").hidden?((S.mese.righe.find(x=>x.id===rgEdit.rid)||{}).budgetId||0):(+$("exBud").value||0)});
    $("exDlg").close();toast(rgEdit.rid?"Riga aggiornata":"Dipendente aggiunto: inserisci le ore nel calendario");await caricaMese()}catch(err){toast(err.message)}
});
$("exDel").onclick=async()=>{
  const r=S.mese.righe.find(x=>x.id===rgEdit.rid);$("exDlg").close();
  if(!(await ask(`Eliminare la riga di ${r.dipendente} e le ore inserite?`,"Elimina")))return;
  try{await api("riga_mese_elimina",{id:rgEdit.rid,cantiereId:rgEdit.cid,anno:S.year,mese:S.month});toast("Riga eliminata");await caricaMese()}catch(err){toast(err.message)}
};
$("bExpand").onclick=()=>{S.collapsed.clear();renderPrevisto()};
$("bCollapse").onclick=()=>{for(const c of S.cantieri.values())S.collapsed.add(c.clienteId);renderPrevisto()};
["fCli","fDest","fCant","fDip","fStato","fAlert"].forEach(id=>$(id).addEventListener("change",renderPrevisto));
$("bReset").onclick=()=>{["fCli","fDest","fCant","fDip","fStato"].forEach(id=>$(id).value="");$("fAlert").checked=false;renderPrevisto()};
async function setMonth(y,m){
  if(m<1){m=12;y--}if(m>12){m=1;y++}
  S.selMode=null;aggiornaSelBar();
  await salvataggi;
  S.year=y;S.month=m;$("mSel").value=m;$("ySel").value=y;
  S.mese={key:"",stati:new Map(),righe:[],celle:new Map(),assenze:new Map(),coll:new Map()};
  renderPrevisto();
  if(S.user)try{await caricaMese()}catch(e){toast(e.message)}
}
$("mSel").innerHTML=MESI.map((n,i)=>`<option value="${i+1}">${n}</option>`).join("");
$("mSel").onchange=()=>setMonth(S.year,+$("mSel").value);
$("ySel").onchange=()=>{const y=+$("ySel").value;if(y>=2000&&y<=2100)setMonth(y,S.month)};
$("mPrev").onclick=()=>setMonth(S.year,S.month-1);
$("mNext").onclick=()=>setMonth(S.year,S.month+1);
$("bExport").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const V=S.lastView||vista(),R=V.R,nd=R.nd,first=R.first;
  const x=v=>Math.abs(v)<0.005?null:r2(v);
  const xt=t=>{const i=leggiToken(t);return i.num!==undefined?x(i.num):tokTesto(t)};
  const filtri=[["fCli","Cliente"],["fDest","Destinazione"],["fCant","Cantiere"],["fDip","Dipendente"],["fStato","Stato"]].filter(([id])=>$(id).value).map(([id,l])=>l+": "+$(id).selectedOptions[0].textContent).concat($("fAlert").checked?["solo A>P"]:[]).join(" · ");
  const aoa=[[`Rilevazione ore ${MESI[R.m-1]} ${R.y}`+(filtri?` — ${filtri}`:"")],[],["Cliente","Destinazione","Codice project","Cantiere","Stato","Tipo","Dipendente / descrizione","Note","Totale",...Array.from({length:nd},(_,k)=>k+1)],
    ["","","","","","","","giorno settimana","",...Array.from({length:nd},(_,k)=>GG[wd(first+k)]+(festivoGenerale(first+k)?" (fest.)":""))]];
  const row=(b,tipo,desc,note,arr,toks)=>aoa.push([b.c.cliente,b.c.destinazione||"",b.c.codiceProject||"",b.c.cantiere,STATI[b.stato],tipo,desc,note,x(sum(arr)),...(toks?toks.map(xt):arr.map(x))]);
  for(const b of V.blocks){
    if(!b.extra)row(b,"P","Budget previsto",b.regola+(b.over?` · A>P in ${b.over} gg`:""),b.P);
    for(const r of b.rows)row(b,r.tipo,r.nome,(r.aggiunta?"aggiunto nel mese ":"")+(r.note||""),r.v,r.tok);
    if(!b.extra){row(b,"Tot A","Totale assunzioni","",b.totA);row(b,"A-P","Scostamento A - P (+ sforo, - risparmio)","",b.diff)}
    if(b.extra)row(b,"Tot EX","Totale extra","",b.totX);
    aoa.push([]);
  }
  const tr=(t,a)=>aoa.push(["TOTALE","","","","",t,"","",x(sum(a)),...a.map(x)]);
  if(!V.dipMode)tr("P",V.gP);tr("A",V.gA);tr("EX",V.gX);
  const ws=XLSX.utils.aoa_to_sheet(aoa);ws["!cols"]=[{wch:20},{wch:24},{wch:12},{wch:36},{wch:12},{wch:6},{wch:28},{wch:24},{wch:9},...Array(nd).fill({wch:6})];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Previsto");
  XLSX.writeFile(wb,`Rilevazione_ore_${R.y}_${String(R.m).padStart(2,"0")}${V.dipMode?"_"+V.dipNome.replace(/\W+/g,"_"):""}.xlsx`);
};

/* ================= vista Cantieri (admin) ================= */
function clone(o){return JSON.parse(JSON.stringify(o))}
function normOre(o){const r=new Array(28).fill(0);if(Array.isArray(o))o.slice(0,28).forEach((v,i)=>r[i]=+v||0);return r}
function renderList(){
  const q=$("lText").value.trim().toLowerCase(),today=Math.floor(Date.now()/DAY),modo=$("lGrp").value,fc=$("lCli").value,ft=$("lTip").value,fa=$("lAtt").value,fz=$("lAz").value;
  {const cur=fz;$("lAz").innerHTML=`<option value="">Tutte le aziende</option><option value="0">— senza azienda —</option>`+(S.aziende||[]).map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("");$("lAz").value=cur}
  const curCli=fc;$("lCli").innerHTML=`<option value="">Tutti i clienti</option>`+[...new Map(ordinaCantieri().map(c=>[String(c.clienteId),c.cliente]))].map(([v,l])=>`<option value="${v}" ${v===curCli?"selected":""}>${esc(l)}</option>`).join("");
  const L=ordinaCantieri().filter(c=>(!q||`${c.cliente} ${c.clienteFatt} ${c.cantiere} ${c.area} ${c.destinazione} ${c.codiceProject}`.toLowerCase().includes(q))&&(!fc||String(c.clienteId)===fc)&&(!ft||c.tipologia===ft)&&(fz===""||String(c.aziendaId||0)===fz)&&(!fa||overlap(c.inizio,c.fine,today,today)));
  const aperto=k=>!S.treeClosed.has(k)&&(q||S.treeOpen.has(k)||(fc&&modo==="cli"&&k==="c"+fc)||(S.sel&&L.some(c=>c.id===S.sel&&treeKeys(c,modo).includes(k))));
  const item=(c,ind)=>{const nA=assunzioniDi(c.id).filter(a=>overlap(a.inizio,a.fine,today,today)).length,att=overlap(c.inizio,c.fine,today,today);
    return `<li class="lv${ind}"><button data-id="${c.id}" aria-current="${S.sel===c.id}"><span class="t">${esc(c.cantiere||"(senza nome)")}</span><span class="s">${modo==="dest"?esc(c.cliente)+" · ":""}${c.codiceProject?esc(c.codiceProject)+" · ":""}${esc(TIPOLOGIE[c.tipologia]||"")}${c.servizio?" · "+esc(c.servizio):""}${c.area?" · area "+esc(c.area):""} · ${nA} dip. · ${att?"attivo":"non attivo oggi"}</span></button></li>`};
  const nodo=(k,tit,n,ind)=>`<li class="tnode lv${ind}"><button data-tk="${esc(k)}" aria-expanded="${!!aperto(k)}"><span class="tw">${aperto(k)?"▾":"▸"}</span><span class="t">${esc(tit)}</span><span class="cnt">${n}</span></button></li>`;
  const perDest=(arr,pre,ind)=>{let h="";const M=new Map();const senza=[];
    for(const c of arr){if(c.destinazioneId){if(!M.has(c.destinazioneId))M.set(c.destinazioneId,{nome:c.destinazione,L:[]});M.get(c.destinazioneId).L.push(c)}else senza.push(c)}
    for(const [id,d] of [...M].sort((a,b)=>a[1].nome.localeCompare(b[1].nome,"it"))){const k=pre+"d"+id;h+=nodo(k,d.nome,d.L.length,ind);if(aperto(k))h+=d.L.map(c=>item(c,ind+1)).join("")}
    if(senza.length){if(modo==="dest"){const k=pre+"d0";h+=nodo(k,"Senza destinazione",senza.length,ind);if(aperto(k))h+=senza.map(c=>item(c,ind+1)).join("")}else h+=senza.map(c=>item(c,ind)).join("")}
    return h};
  let h="";
  if(modo==="dest")h=perDest(L,"",0);
  else{const M=new Map();for(const c of L){if(!M.has(c.clienteId))M.set(c.clienteId,{nome:c.cliente,L:[]});M.get(c.clienteId).L.push(c)}
    for(const [id,g] of [...M].sort((a,b)=>String(a[1].nome).localeCompare(String(b[1].nome),"it"))){const k="c"+id;h+=nodo(k,g.nome||"Senza cliente",g.L.length,0).replace('class="tnode','class="tnode tcli');if(aperto(k))h+=perDest(g.L,k+"|",1)}}
  S.treeKeysAll=[...h.matchAll(/data-tk="([^"]+)"/g)].map(x=>x[1]);
  $("cList").innerHTML=h||`<li class="empty">${S.cantieri.size?"Nessun risultato.":"Nessun cantiere."}</li>`;
}
function treeKeys(c,modo){return modo==="dest"?["d"+(c.destinazioneId||0)]:["c"+c.clienteId,"c"+c.clienteId+"|d"+(c.destinazioneId||0)]}
["lGrp","lCli","lTip","lAtt","lAz"].forEach(id=>$(id).addEventListener("change",renderList));
$("lApri").onclick=()=>{S.treeClosed.clear();const modo=$("lGrp").value;for(const c of S.cantieri.values())treeKeys(c,modo).forEach(k=>S.treeOpen.add(k));renderList()};
$("lChiudi").onclick=()=>{S.treeOpen.clear();for(const k of S.treeKeysAll||[])S.treeClosed.add(k);renderList()};
$("lText").addEventListener("input",renderList);
$("cList").addEventListener("click",async e=>{const tk=e.target.closest("button[data-tk]");if(tk){const k=tk.dataset.tk;
    if(tk.getAttribute("aria-expanded")==="true"){S.treeOpen.delete(k);S.treeClosed.add(k)}else{S.treeClosed.delete(k);S.treeOpen.add(k)}renderList();return}
  const b=e.target.closest("button[data-id]");if(!b)return;if(S.dirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;openCantiere(+b.dataset.id)});
/* ===== Cantiere: anagrafica + Canoni → Budget ore → Previsti dei dipendenti =====
   Ogni canone ha importo, fatturazione e periodo; a un canone si collegano uno o più budget ore (mese teorico P);
   a ogni budget si collegano i previsti dei dipendenti (righe A). Date vuote = ereditate dal livello sopra. */
const oggiIso=()=>iso(Math.floor(Date.now()/DAY));
const maxD=(a,b)=>!a?(b||""):!b?a:(a>b?a:b),minD=(a,b)=>!a?(b||""):!b?a:(a<b?a:b);
const giornoPrima=d=>iso(fromIso(d)-1);
function canoniDi(cid){return [...S.canoni.values()].filter(x=>x.cantiereId===cid).sort((a,b)=>String(a.inizio||"").localeCompare(String(b.inizio||""))||a.id-b.id)}
function budgetDi(cnid){return [...S.budgetOre.values()].filter(b=>b.canoneId===cnid).sort((a,b)=>a.id-b.id)}
/* periodo effettivo di un budget: dentro cantiere e canone */
function periodoBudget(c,cn,b){return {ini:maxD(maxD(c.inizio,cn&&cn.inizio),b.inizio),fin:minD(minD(c.fine,cn&&cn.fine),b.fine)}}
function periodoTxt(ini,fin){return ini||fin?`${ini?"dal "+itDate(ini):"dall'inizio"}${fin?" al "+itDate(fin):" · senza scadenza"}`:"sempre valido"}
function statoPer(ini,fin){const t=oggiIso();return fin&&fin<t?"scaduto":ini&&ini>t?"futuro":"attivo"}
/* ore del mese teorico attive oggi (per elenchi ed export) */
function oreCorrenti(c){const t=oggiIso(),o=new Array(28).fill(0);
  for(const cn of canoniDi(c.id))for(const b of budgetDi(cn.id)){const p=periodoBudget(c,cn,b);if((!p.ini||p.ini<=t)&&(!p.fin||p.fin>=t))normOre(b.ore).forEach((v,i)=>o[i]+=v)}return o}

function openCantiere(id){
  const c=S.cantieri.get(id);if(!c)return;
  S.sel=id;S.dirty=false;
  const ass=assunzioniDi(id).map(a=>({...clone(a),ore:normOre(a.ore)})),usate=new Set();
  const bIds=new Set(canoniDi(id).flatMap(cn=>budgetDi(cn.id).map(b=>b.id))),idK=new Map();
  ass.forEach(a=>{a._pb=bIds.has(a.budgetId)?a.budgetId:((a.sommati||[]).find(x=>bIds.has(x))||0)});   // budget principale (se il suo è stato tolto, il primo sommato)
  const K=canoniDi(id).map(cn=>({...clone(cn),B:budgetDi(cn.id).map(b=>{const k=nuovaChiaveB();idK.set(b.id,k);return {...clone(b),_k:k,ore:normOre(b.ore),A:ass.filter(a=>a._pb===b.id&&usate.add(a.id))}})}));
  ass.forEach(a=>{a.insieme=(a.sommati||[]).filter(x=>x!==a._pb&&idK.has(x)).map(x=>idK.get(x))});
  K.forEach(cn=>cn.B.forEach(b=>{b.insiemeK=idK.get(b.insiemeA)||""}));
  const prec=S.draft&&S.draft.id===id?S.draft:null;
  S.draft={id,isNew:false,c:clone(c),K,AL:ass.filter(a=>!usate.has(a.id)),tutti:prec?prec.tutti:false,modo:prec?prec.modo:"anagrafica",contrattoId:prec?prec.contrattoId:0};
  renderList();renderEditor();
}
let BK=0;const nuovaChiaveB=()=>"bk"+(++BK);
const nuovoBudget=()=>({id:0,_k:nuovaChiaveB(),descrizione:"",inizio:"",fine:"",ore:new Array(28).fill(0),A:[]});
/* budget sommati: elenco dei budget del draft, nome leggibile, gruppo (budget collegati dai previsti) */
function budgetsDraft(D){const L=[];D.K.forEach((cn,i)=>cn.B.forEach((b,j)=>L.push({cn,b,i,j})));return L}
function nomeBudgetDraft(D,x){return (x.b.descrizione||(x.cn.B.length>1?"budget "+(x.j+1):"budget ore"))+(D.K.length>1?" · "+(x.cn.descrizione||"canone "+periodoTxt(x.cn.inizio,x.cn.fine)):"")}
function gruppoB(D,b){const L=budgetsDraft(D),adj=new Map(L.map(x=>[x.b._k,new Set()]));
  for(const x of L)for(const a of x.b.A)for(const k of a.insieme||[])if(adj.has(k)){adj.get(x.b._k).add(k);adj.get(k).add(x.b._k)}
  for(const x of L){const k=x.b.insiemeK;if(k&&adj.has(k)&&k!==x.b._k){adj.get(x.b._k).add(k);adj.get(k).add(x.b._k)}}   // budget impostati "insieme"
  const vis=new Set([b._k]),q=[b._k];while(q.length){for(const n of adj.get(q.shift())||[])if(!vis.has(n)){vis.add(n);q.push(n)}}
  return L.filter(x=>vis.has(x.b._k))}
const nuovoCanone=ini=>({id:0,descrizione:"",importo:null,frequenzaId:0,fatturazione:"posticipata",contoRicavoId:0,inizio:ini||"",fine:"",note:"",B:[nuovoBudget()]});
async function nuovoCantiere(clienteId){
  if(S.dirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;
  if(!S.clienti.size){toast("Prima crea almeno un cliente nella scheda Clienti.");showView("clienti");return}
  S.sel=null;S.dirty=true;const ini=iso(dn(S.year,S.month,1));
  S.draft={id:0,isNew:true,c:{idRiga:"nuovo",clienteId:clienteId||0,cantiere:"",inizio:ini,fine:"",gestione:"Previsto",versione:0,tipologia:"ordinario",areaId:0,servizioId:0,destinazioneId:0,codiceProject:""},K:[],AL:[],tutti:false,modo:"anagrafica",contrattoId:0};
  showView("cantieri");renderList();renderEditor();$("e_cantiere")?.focus();
}
$("bNewC").onclick=()=>nuovoCantiere(0);
function weekGrid(key,ore){
  let h=`<table class="wk"><thead><tr><th></th>${GG.map(g=>`<th>${g}</th>`).join("")}<th>sett.</th></tr></thead><tbody>`;
  for(let w=0;w<4;w++){
    h+=`<tr><th>Sett. ${w+1}</th>`;
    for(let d=0;d<7;d++){const i=w*7+d;h+=`<td><input inputmode="decimal" aria-label="Settimana ${w+1} ${GG[d]}" data-k="${key}" data-i="${i}" value="${esc(fmtIn(ore[i]))}"></td>`}
    h+=`<td class="sum" data-sum="${key}-${w}">${fmt(ore.slice(w*7,w*7+7).reduce((s,x)=>s+x,0))}</td></tr>`;
  }
  return h+`<tr><th></th><td colspan="7" class="note" style="text-align:right;padding-right:6px">Totale 28 giorni</td><td class="sum" data-sum="${key}-t">${fmt(ore.reduce((s,x)=>s+x,0))}</td></tr></tbody></table>`;
}
/* percorso nel draft: "k0" canone, "k0.b1" budget, "k0.b1.a2" dipendente del budget, "l3" dipendente senza budget */
function nodo(p){const D=S.draft;let n=null;for(const s of String(p).split(".")){const i=+s.slice(1);n=s[0]==="k"?D.K[i]:s[0]==="b"?n.B[i]:s[0]==="a"?n.A[i]:s[0]==="l"?D.AL[i]:null;if(!n)return null}return n}
function copertura(b){const G=S.draft?gruppoB(S.draft,b):[{b}],ore=b.ore.map((_,i)=>G.reduce((s,x)=>s+(x.b.ore[i]||0),0));
  const A=G.flatMap(x=>x.b.A).filter(a=>!a.fine||a.fine>=oggiIso()),p=sum(ore),a=sum(A.map(x=>sum(x.ore)));
  const diff=ore.map((v,i)=>r2(v-A.reduce((s,x)=>s+(x.ore[i]||0),0))),neg=diff.some(v=>v<0);
  return {p,a,diff,neg,txt:`${G.length>1?`<b>Budget sommati (${G.map(x=>esc(nomeBudgetDraft(S.draft,x))).join(" + ")})</b> · `:""}P ${fmt(p)||0} h · A ${fmt(a)||0} h (dipendenti non terminati) · differenza <b class="${p-a<0?"over":""}">${fmt(r2(p-a))||0} h</b> su 28 giorni${neg?` · <span class="over">in alcuni giorni le ore dei dipendenti superano il budget</span>`:""}`}}
function cmpGrid(diff){
  let h=`<table class="wk"><thead><tr><th></th>${GG.map(g=>`<th>${g}</th>`).join("")}</tr></thead><tbody>`;
  for(let w=0;w<4;w++){h+=`<tr><th>Sett. ${w+1}</th>`;for(let d=0;d<7;d++){const v=diff[w*7+d];h+=`<td class="cmp${v<0?" neg":""}">${fmt(v)||"·"}</td>`}h+=`</tr>`}
  return h+`</tbody></table>`;
}
function opzioniClienti(sel){
  const L=[...S.clienti.values()].filter(k=>k.attivo||k.id===sel).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  return `<option value="">— scegli il cliente —</option>`+L.map(k=>`<option value="${k.id}" ${k.id===sel?"selected":""}>${esc(k.ragione_sociale)}</option>`).join("");
}
const opz=(L,sel,vuoto)=>`<option value="0">${vuoto}</option>`+L.map(x=>`<option value="${x.id}" ${x.id===sel?"selected":""}>${esc(x.nome)}</option>`).join("");
const pillStato=s=>`<span class="pill per-${s}">${s==="attivo"?"in corso":s}</span>`;
function htmlDip(a,path,tit,pe,somm){
  const ini=pe?maxD(pe.ini,a.inizio):a.inizio,fin=pe?minD(pe.fin,a.fine):a.fine,st=statoPer(ini,fin);
  return `<details class="emp dip" data-dp="${path}" ${a._open||!a.dipendente?"open":""}><summary><b>${esc(a.dipendente||"Nuovo dipendente")}</b> ${pillStato(st)} <span class="note">${periodoTxt(ini,fin)} · ${fmt(sum(a.ore))||0} h su 28 giorni · ${esc(GG.filter((g,i)=>a.ore.some((v,j)=>j%7===i&&v>0)).join(" "))}</span><span class="note apri">modifica</span></summary><div class="fields">
      <label>Dipendente<input data-p="${path}" data-f="dipendente" list="dipList" autocomplete="off" value="${esc(a.dipendente)}" ${tit?`placeholder="${tit}"`:""}></label>
      <label>Dal <small>(vuoto = dall'inizio del budget)</small><input type="date" data-p="${path}" data-f="inizio" value="${esc(a.inizio||"")}"></label>
      <label>Al <small>(vuoto = fino a fine budget)</small><input type="date" data-p="${path}" data-f="fine" value="${esc(a.fine||"")}"></label>
      <label>&nbsp;<span class="actions"><button class="btn small" type="button" data-copy="${path}">Copia sett. 1 su tutte</button><button class="btn small danger" type="button" data-del="${path}">Rimuovi</button></span></label>
    </div>${somm||""}${weekGrid(path,a.ore)}</details>`;
}
function renderEditor(){
  const D=S.draft;if(!D){$("editor").innerHTML=`<div class="empty">Seleziona un cantiere dall'elenco.</div>`;return}
  const c=D.c,extra=c.tipologia==="extra",t=oggiIso(),MC=D.modo==="contratto",ctrB=MC?(S.contrattiBrevi||[]).find(x=>x.id===D.contrattoId):null;
  let h=MC?`<div class="card ctedhead"><div class="rowflex"><h2 style="margin:0">${esc(c.cantiere)} <span class="muted" style="font-weight:400;font-size:13px">· ${esc(c.cliente||(S.clienti.get(c.clienteId)||{}).ragione_sociale||"")}</span></h2>
      <span class="actions">${D.contrattoId?bottoniReport(D.contrattoId):""}<button class="btn" type="button" id="bChiudiCtr">← Torna al contratto</button></span></div>
      <p class="note" style="margin:4px 0 0">Canoni, budget ore e dipendenti del <b>contratto ${esc(ctrB?ctrB.protocollo:"")}</b>${ctrB&&ctrB.oggetto?" · "+esc(ctrB.oggetto):""}. I dati anagrafici del cantiere si modificano in Anagrafiche → Cantieri.${D.K.some(k=>k.contrattoId!==D.contrattoId)?` Il cantiere ha anche ${D.K.filter(k=>k.contrattoId!==D.contrattoId).length} canoni di altri contratti (non mostrati).`:""}</p></div>`
   :`<div class="card"><div class="rowflex"><h2 style="margin:0">${D.isNew?"Nuovo cantiere":esc(c.cantiere||"(senza nome)")} <span class="muted" style="font-weight:400;font-size:13px">· Id riga ${esc(c.idRiga)}${c.aggiornatoDa?` · modificato da ${esc(c.aggiornatoDa)} il ${esc(itDateTime(c.aggiornato))}`:""}</span></h2>
    <div class="actions">${D.isNew?"":`<button class="btn" id="bDupC">Duplica</button>${btnStorico("cantieri",D.c.id)}${btnDuplica("cantiere",D.c.id)}<button class="btn danger" id="bDelC">Elimina cantiere</button>`}</div></div>
    <div class="fields">
      <label for="e_cliente">Cliente<select id="e_cliente">${opzioniClienti(c.clienteId)}</select></label>
      <label for="e_clifatt">Cliente di fatturazione<select id="e_clifatt">${opzioniClienti(c.clienteFattId||0).replace('<option value="">— scegli il cliente —</option>','<option value="0">— uguale al cliente —</option>')}</select></label>
      <label for="e_cantiere">Cantiere<input id="e_cantiere" value="${esc(c.cantiere)}"></label>
      <label for="e_project">Codice project<input id="e_project" value="${esc(c.codiceProject||"")}" maxlength="50"></label>
      <label for="e_cdc">Centri di costo Project (IV livello)<input id="e_cdc" value="${esc((c.cdcProject||"").split(",").filter(Boolean).join(", "))}" maxlength="250" placeholder="es. 221001001001, 221001001002"></label>
      <label for="e_dest">Destinazione (luogo fisico)<span class="inl"><select id="e_dest">${opz([...S.destinazioni.values()].filter(d=>d.attivo||d.id===c.destinazioneId).map(d=>({id:d.id,nome:d.nome+(d.citta?" · "+d.citta:"")})).sort((a,b)=>a.nome.localeCompare(b.nome,"it")),c.destinazioneId||0,"— non indicata —")}</select>${D.isNew?"":`<button class="btn small" id="bDestDaC" type="button" title="Crea la destinazione con il nome del cantiere fino al carattere _ e la collega">Crea da nome</button>`}</span></label>
      <label for="e_tipologia">Tipologia<select id="e_tipologia">${Object.entries(TIPOLOGIE).map(([k,v])=>`<option value="${k}" ${c.tipologia===k?"selected":""}>${v}</option>`).join("")}</select></label>
      <label for="e_servizio">Tipo servizio<select id="e_servizio">${opz(S.servizi,c.servizioId,"— non indicato —")}</select></label>
      <label for="e_area">Area<select id="e_area">${opz(S.aree,c.areaId,"— nessuna (visibile a chi non ha area) —")}</select></label>
      <label for="e_inizio">Data inizio cantiere<input type="date" id="e_inizio" value="${esc(c.inizio)}"></label>
      <label for="e_fine">Data fine cantiere<input type="date" id="e_fine" value="${esc(c.fine)}"></label>
      <label for="e_gestione">Gestione festivi<select id="e_gestione">${REGOLE.map(r=>`<option ${regolaCode(c.gestione)===regolaCode(r)?"selected":""}>${r}</option>`).join("")}</select></label>
      <label for="e_note" style="grid-column:1/-1">Note<textarea id="e_note" rows="3" style="padding:7px 9px;border:1px solid var(--line);border-radius:6px;font:inherit;color:var(--ink);background:var(--surface)">${esc(c.note||"")}</textarea></label>
    </div></div>`;
  if(c.tipologia==="generale"&&!MC){
    h+=`<div class="card"><h2>Cantiere generale</h2><p class="note">Raccoglie i costi e i ricavi comuni di un centro di costo di livello superiore di Project (es. commissioni, spese generali del ramo). Non ha canoni, budget ore né dipendenti e non compare nella Rilevazione ore; nel confronto preventivo / consuntivo mostra i soli valori di Project. Per renderlo un cantiere normale cambia la tipologia.</p></div>
    <div class="sticky-save"><span id="dirtyLbl" class="${S.dirty?"dirty":"note"}">${S.dirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions"><button class="btn" id="bUndo">Annulla modifiche</button><button class="btn primary" id="bSave">Salva cantiere</button></span></div>`;
    $("editor").innerHTML=h;return}
  // canoni (in Anagrafiche solo il riepilogo: si modificano dal contratto)
  const hBase=h;
  let nasc=0;
  h+=`<div class="card"><div class="rowflex"><h2 style="margin:0">Canoni${extra?"":", budget ore e dipendenti"}</h2>
    <span class="actions"><label class="chk" style="flex-direction:row"><input type="checkbox" id="e_tutti" data-libero="1" ${D.tutti?"checked":""}> Mostra anche quelli scaduti</label><button class="btn primary" type="button" id="bAddK">+ Nuovo canone</button></span></div>
    <p class="note">${extra?"Cantiere <b>extra</b>: i canoni servono solo per la fatturazione; non c'è budget P.":"Ogni <b>canone</b> ha il suo importo e periodo; sotto ogni canone ci sono i suoi <b>budget ore</b> (mese teorico P, giorno 1 = lunedì) e sotto ogni budget i <b>dipendenti</b> previsti. Le date lasciate vuote valgono come quelle del livello sopra. Per un aumento o un cambio di orario usa <b>Rinnova</b>: chiude il canone attuale e ne crea uno nuovo già compilato."}</p>`;
  if(!D.K.filter(cn=>!MC||cn.contrattoId===D.contrattoId).length)h+=`<p class="note">${extra?"Nessun canone.":"Nessun canone: aggiungine uno per inserire il budget ore."}</p>`;
  D.K.forEach((cn,i)=>{
    if(MC&&cn.contrattoId!==D.contrattoId)return;
    const st=statoPer(cn.inizio,cn.fine),kp="k"+i;
    if(st==="scaduto"&&!D.tutti&&cn.id){nasc++;return}
    h+=`<section class="can can-${st}"><div class="rowflex can-h"><h3 style="margin:0">${esc(cn.descrizione||"Canone")} ${pillStato(st)} <span class="note" style="font-weight:400">${periodoTxt(cn.inizio,cn.fine)}${cn.importo?` · ${nf.format(cn.importo)} €/mese`:""}</span></h3>
      <span class="actions">${vedeImporti()?`<button class="btn small" type="button" data-rinnova="${i}" title="Chiude questo canone e ne crea uno nuovo con gli stessi budget e dipendenti">Rinnova…</button>`:""}${extra?"":`<button class="btn small" type="button" data-addb="${i}">+ Budget ore</button>`}<button class="btn small danger" type="button" data-del="${kp}">Elimina canone</button></span></div>
      <div class="fields">
        <label>Descrizione <small>(facoltativa)</small><input data-p="${kp}" data-f="descrizione" value="${esc(cn.descrizione||"")}" placeholder="es. Pulizie ordinarie" maxlength="150"></label>
        ${vedeImporti()?`<label>Canone mensile €<input data-p="${kp}" data-f="importo" inputmode="decimal" value="${cn.importo!=null?esc(fmtIn(cn.importo)):""}" placeholder="vuoto = non fatturato a canone"></label>
        <label>Frequenza fatturazione<select data-p="${kp}" data-f="frequenzaId">${opz(S.frequenze.map(f=>({id:f.id,nome:`${f.nome} (${f.mesi} ${f.mesi===1?"mese":"mesi"})`})),cn.frequenzaId||0,"— da indicare —")}</select></label>
        <label>Fatturazione<select data-p="${kp}" data-f="fatturazione"><option value="posticipata" ${cn.fatturazione!=="anticipata"?"selected":""}>Posticipata (a fine periodo)</option><option value="anticipata" ${cn.fatturazione==="anticipata"?"selected":""}>Anticipata (a inizio periodo)</option></select></label>
        <label>Conto di ricavo (analitica) *<select data-p="${kp}" data-f="contoRicavoId" class="${cn.contoRicavoId?"":"manca"}">${opz(S.conti.filter(x=>x.tipo==="ricavo"&&(x.attivo||x.id===cn.contoRicavoId)).map(x=>({id:x.id,nome:x.codice+" · "+x.descrizione})),cn.contoRicavoId||0,"— scegli (obbligatorio) —")}</select></label>`:""}
        ${MC&&cn.id?`<label>Contratto <small>(per spostare il canone)</small><select data-p="${kp}" data-f="contrattoId">${(S.contrattiBrevi||[]).filter(x=>x.clienteId===D.c.clienteId).map(x=>`<option value="${x.id}" ${x.id===cn.contrattoId?"selected":""}>${esc(x.protocollo)}${x.clienteFatt?" · fatt. "+esc(x.clienteFatt):""} · ${esc(String(x.oggetto||"").slice(0,50))}</option>`).join("")}</select></label>`:""}
        <label>Dal<input type="date" data-p="${kp}" data-f="inizio" value="${esc(cn.inizio||"")}"></label>
        <label>Al <small>(vuoto = senza scadenza)</small><input type="date" data-p="${kp}" data-f="fine" value="${esc(cn.fine||"")}"></label>
      </div>
      ${vedeImporti()?`<p class="note" data-rateprev="${i}">${anteprimaRate(cn)}</p>`:""}`;
    if(!extra){
      if(!cn.B.length)h+=`<p class="note over">Nessun budget ore collegato a questo canone: premi "+ Budget ore".</p>`;
      cn.B.forEach((b,j)=>{
        const bp=`${kp}.b${j}`,pe=periodoBudget(c,cn,b),sb=statoPer(pe.ini,pe.fin);
        if(sb==="scaduto"&&!D.tutti&&b.id&&st!=="scaduto"){nasc++;return}
        const cp=copertura(b);
        h+=`<div class="bud"><div class="rowflex"><h4 style="margin:0">Budget ore${b.descrizione?" · "+esc(b.descrizione):cn.B.length>1?" "+(j+1):""} ${pillStato(sb)} <span class="note" style="font-weight:400">${periodoTxt(pe.ini,pe.fin)}</span></h4>
          <span class="actions"><button class="btn small" type="button" data-copy="${bp}">Copia sett. 1 su tutte</button><button class="btn small danger" type="button" data-del="${bp}">Elimina budget</button></span></div>
          <div class="fields">
            <label>Descrizione <small>(es. Pulizie, Vetri)</small><input data-p="${bp}" data-f="descrizione" value="${esc(b.descrizione||"")}" maxlength="150"></label>
            <label>Dal <small>(vuoto = come il canone)</small><input type="date" data-p="${bp}" data-f="inizio" value="${esc(b.inizio||"")}"></label>
            <label>Al <small>(vuoto = come il canone)</small><input type="date" data-p="${bp}" data-f="fine" value="${esc(b.fine||"")}"></label>
            ${(()=>{const alt=budgetsDraft(D).filter(x=>x.b!==b&&(!MC||x.cn.contrattoId===D.contrattoId));if(!alt.length)return "";const g=gruppoB(D,b).filter(x=>x.b!==b);
              return `<label>In rilevazione <small>${b.insiemeK||g.length?"una riga sola col totale, dettaglio espandibile":"riga propria, con i suoi dipendenti"}</small><select data-insb="${bp}"><option value="">Separato (riga propria)</option>${alt.map(x=>`<option value="${x.b._k}" ${b.insiemeK===x.b._k?"selected":""}>Insieme a: ${esc(nomeBudgetDraft(D,x))}</option>`).join("")}</select></label>`})()}
          </div>${weekGrid(bp,b.ore)}
          <details class="cop"><summary data-cop="${bp}">Copertura: ${cp.txt}</summary><div data-cmp="${bp}">${cmpGrid(cp.diff)}</div></details>
          <div class="rowflex" style="margin-top:10px"><h4 style="margin:0">Dipendenti previsti su questo budget (${b.A.length})</h4><button class="btn small primary" type="button" data-adda="${bp}">+ Dipendente</button></div>`;
        const altriB=budgetsDraft(D).filter(x=>x.b!==b);
        b.A.forEach((a,x)=>{const ap=`${bp}.a${x}`;
          // periodo: quando è attivo almeno uno dei budget (il suo e quelli sommati)
          const lk=altriB.filter(y=>(a.insieme||[]).includes(y.b._k)),pu=lk.reduce((u,y)=>{const q=periodoBudget(c,y.cn,y.b);return {ini:!u.ini||!q.ini?"":(q.ini<u.ini?q.ini:u.ini),fin:!u.fin||!q.fin?"":(q.fin>u.fin?q.fin:u.fin)}},pe);
          const ae={ini:maxD(pu.ini,a.inizio),fin:minD(pu.fin,a.fine)};
          if(statoPer(ae.ini,ae.fin)==="scaduto"&&!D.tutti&&a.id&&sb!=="scaduto"){nasc++;return}
          const somm=altriB.length?`<div class="somm"><b>Sommato anche a:</b> ${altriB.map(y=>`<label class="chk"><input type="checkbox" data-ins="${ap}" value="${y.b._k}" ${(a.insieme||[]).includes(y.b._k)?"checked":""}> ${esc(nomeBudgetDraft(D,y))}</label>`).join("")}
            <span class="note">le ore lavorate di questo dipendente si confrontano con la somma dei budget spuntati</span></div>`:"";
          h+=htmlDip(a,ap,"",pu,somm)});
        if(!b.A.length)h+=`<p class="note">Nessun dipendente su questo budget.</p>`;
        const daAltri=altriB.flatMap(y=>y.b.A.filter(a=>(a.insieme||[]).includes(b._k)).map(a=>`${esc(a.dipendente||"(senza nome)")} <span class="note">(da ${esc(nomeBudgetDraft(D,y))})</span>`));
        if(daAltri.length)h+=`<p class="somminfo">Sommati anche su questo budget: ${daAltri.join(", ")}</p>`;
        h+=`</div>`;
      });
    }
    h+=`</section>`;
  });
  if(nasc)h+=`<p class="note">${nasc} ${nasc===1?"elemento scaduto nascosto":"elementi scaduti nascosti"} (canoni, budget o dipendenti terminati). <button class="btn small" type="button" id="bTutti">Mostra lo storico</button></p>`;
  h+=`</div>`;
  if(!MC)h=hBase+riepilogoContrattiCantiere(D);
  // dipendenti senza budget: cantieri extra (o previsti rimasti scollegati)
  if(!MC&&(extra||D.AL.length)){
    const budL=[];D.K.forEach((cn,i)=>cn.B.forEach((b,j)=>budL.push([`k${i}.b${j}`,`${cn.descrizione||"Canone"} ${periodoTxt(cn.inizio,cn.fine)} › ${b.descrizione||"budget "+(j+1)}`])));
    h+=`<div class="card"><div class="rowflex"><h2 style="margin:0">${extra?"Dipendenti del cantiere":"Dipendenti non collegati a un budget"}</h2>${extra?`<button class="btn primary" type="button" data-adda="L">+ Dipendente</button>`:""}</div>
      ${extra?`<p class="note">Cantiere extra: le ore si registrano nella Rilevazione ore; qui puoi indicare i dipendenti che ci lavorano abitualmente.</p>`:`<p class="note over">Questi previsti non sono collegati a nessun budget ore: scegli il budget a cui collegarli.</p>`}`;
    D.AL.forEach((a,x)=>{h+=htmlDip(a,"l"+x);if(!extra&&budL.length)h+=`<label class="note" style="display:block;margin:-6px 0 12px">Collega al budget <select data-mv="${x}" data-nosearch="1"><option value="">— scegli —</option>${budL.map(([p,n])=>`<option value="${p}">${esc(n)}</option>`).join("")}</select></label>`});
    if(!D.AL.length)h+=`<p class="note">Nessun dipendente.</p>`;
    h+=`</div>`;
  }
  h+=`<div class="sticky-save"><span id="dirtyLbl" class="${S.dirty?"dirty":"note"}">${S.dirty?"Modifiche non salvate":"Nessuna modifica"}</span>
   <span class="actions"><button class="btn" id="bUndo">Annulla modifiche</button><button class="btn primary" id="bSave">${MC?"Salva canoni e budget":"Salva cantiere"}</button></span></div>`;
  $("editor").innerHTML=h;
}
/* Anagrafiche → Cantieri: riepilogo dei contratti (canoni, budget, dipendenti) del cantiere */
function riepilogoContrattiCantiere(D){
  const per=new Map();D.K.forEach(cn=>{const k=cn.contrattoId||0;if(!per.has(k))per.set(k,[]);per.get(k).push(cn)});
  const ctr=id=>(S.contrattiBrevi||[]).find(x=>x.id===id);
  let h=`<div class="card"><div class="rowflex"><h2 style="margin:0">Contratti, canoni e budget ore</h2></div>
    <p class="note">Canoni, budget ore e dipendenti si gestiscono dal contratto: <b>Operativo → Contratti</b>.${D.isNew?" Salva prima il cantiere, poi aggiungilo a un contratto.":""}</p>`;
  if(!per.size)h+=`<p class="note">Nessun contratto collegato a questo cantiere.</p>`;
  for(const [id,L] of per){const x=ctr(id);
    h+=`<div class="ctriep"><div class="rowflex"><b>${x?`Contratto ${esc(x.protocollo)}`:"Senza contratto"}${x&&x.oggetto?` <span class="note">· ${esc(x.oggetto)}</span>`:""}</b>${x?`<button class="btn small" type="button" data-apricontr="${id}">Apri il contratto</button>`:""}</div>
      <table class="simple"><tr><th>Canone</th><th>Periodo</th><th>Budget ore</th><th class="num">Ore / 28 gg</th><th class="num">Dipendenti</th></tr>
      ${L.map(cn=>cn.B.map((b,j)=>`<tr><td>${j?"":esc(cn.descrizione||"Canone")}</td><td class="note">${j?"":periodoTxt(cn.inizio,cn.fine)}</td><td>${esc(b.descrizione||(cn.B.length>1?"Budget "+(j+1):"Budget ore"))}</td><td class="num">${fmt(sum(b.ore))||0}</td><td class="num">${b.A.length}</td></tr>`).join("")||`<tr><td>${esc(cn.descrizione||"Canone")}</td><td class="note">${periodoTxt(cn.inizio,cn.fine)}</td><td colspan="3" class="note">nessun budget</td></tr>`).join("")}</table></div>`}
  return h+`</div>`;
}
/* rate di canone: stessa regola del server (periodi dal mese di inizio del canone) */
/* quota parte di un mese parziale: canone ÷ ore di budget del mese intero × ore di budget nei giorni del canone (come il server) */
const oreTxt=v=>String(r2(v)).replace(".",",");
function quotaMese(cn,y,m){
  const D=S.draft,first=dn(y,m,1),nd=daysIn(y,m),last=first+nd-1,can=+cn.importo||0;
  const a=Math.max(first,cn.inizio?fromIso(cn.inizio):first),b=Math.min(last,cn.fine?fromIso(cn.fine):last);
  if(a===first&&b===last)return null;
  const per=`${itDate(iso(a)).slice(0,5)}–${itDate(iso(b)).slice(0,5)}`,mm=`${MESI3[m-1]} ${y}`;
  if(a>b)return {imp:0,txt:`${mm}: nessun giorno di canone`};
  const fest=festivoFn(D?D.c.cantiere:""),reg=regolaCode(D?D.c.gestione:""),gg=new Array(nd).fill(0);
  (cn.B||[]).forEach(bu=>{if(!overlap(bu.inizio,bu.fine,first,last))return;calcRiga(normOre(bu.ore),null,null,reg,fest,first,nd).forEach((h,i)=>gg[i]+=h)});
  const tot=r2(sum(gg)),par=r2(sum(gg.slice(a-first,b-first+1)));
  const ctr=(S.contrattiBrevi||[]).find(x=>x.id===cn.contrattoId),pc=ctr&&ctr.maggParziale!=null?ctr.maggParziale:(S.maggParziale??15);
  const mag=q=>{const t=Math.min(can,r2(q*(1+pc/100)));return [t,pc>0?` + ${oreTxt(pc)}% costi non frazionabili = <b>${nf.format(t)} €</b>${t>=can?" (non oltre il canone mensile)":""}`:""]};
  if(tot>0){const q=r2(can/tot*par),[imp,mg]=mag(q);return {imp,txt:`${mm}, canone dal ${per}: ${nf.format(can)} € ÷ ${oreTxt(tot)} h (budget del mese) × ${oreTxt(par)} h (budget ${per}) = ${pc>0?nf.format(q)+" €":`<b>${nf.format(q)} €</b>`}${mg}`}}
  const g=b-a+1,q=r2(can/nd*g),[imp,mg]=mag(q);return {imp,txt:`${mm}, canone dal ${per}: ${nf.format(can)} € ÷ ${nd} giorni × ${g} giorni = ${pc>0?nf.format(q)+" €":`<b>${nf.format(q)} €</b>`}${mg} (nessun budget ore: calcolo sui giorni)`};
}
/* rate di canone: stessa regola del server (periodi dal mese di inizio del canone; primo e ultimo mese in quota parte) */
function rateCanone(cn,da,a){
  const f=S.frequenze.find(x=>x.id===cn.frequenzaId),can=+cn.importo||0;if(!f||can<=0||!cn.inizio)return [];
  const ym=d=>+d.slice(0,4)*12+ +d.slice(5,7)-1,ini=ym(cn.inizio),fin=cn.fine?ym(cn.fine):1e9,out=[];
  for(let p=ini;p<=fin&&p<=a+12;p+=f.mesi){const ult=Math.min(p+f.mesi-1,fin),mf=cn.fatturazione==="anticipata"?p:ult;if(mf<da)continue;if(mf>a)break;
    let imp=can*(ult-p+1);const calc=[];
    for(const q of new Set([p,ult]))if(q===ini||q===fin){const x=quotaMese(cn,Math.floor(q/12),q%12+1);if(x){imp=imp-can+x.imp;calc.push(x.txt)}}
    out.push({dal:p,al:ult,mf,mesi:ult-p+1,importo:r2(imp),calc})}
  return out;
}
const ymTxt=n=>MESI3[n%12]+" "+Math.floor(n/12);
function anteprimaRate(cn){
  if(!(+cn.importo>0))return "Senza importo: nessuna rata da fatturare.";
  if(!cn.frequenzaId)return `<span class="over">Scegli la frequenza di fatturazione.</span>`;
  if(!cn.inizio)return `<span class="over">Indica la data di inizio del canone: i periodi di fatturazione partono dal suo mese.</span>`;
  const o=new Date(),now=o.getFullYear()*12+o.getMonth(),L=rateCanone(cn,now,now+12).slice(0,4);
  const ym=d=>+d.slice(0,4)*12+ +d.slice(5,7)-1,parz=[...new Set([ym(cn.inizio),cn.fine?ym(cn.fine):null])].filter(q=>q!=null).map(q=>quotaMese(cn,Math.floor(q/12),q%12+1)).filter(Boolean);
  return (L.length?"Prossime rate: "+L.map(r=>`<b>${ymTxt(r.mf)}</b> ${nf.format(r.importo)} € (periodo ${ymTxt(r.dal)}${r.al!==r.dal?" – "+ymTxt(r.al):""}${r.calc.length?", con quota parte":""})`).join(" · "):"Nessuna rata nei prossimi 12 mesi.")
    +(parz.length?`<br>Mesi parziali (il canone è mensile): ${parz.map(x=>x.txt).join(" · ")}`:"");
}
function nomeDestDaCantiere(n){n=String(n||"");const p=n.indexOf("_");return (p<0?n:n.slice(0,p)).replace(/\s+/g," ").trim()}
function markDirty(){S.dirty=true;const l=$("dirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
function refreshSums(key){
  const n=nodo(key);if(!n)return;const ore=n.ore;
  for(let w=0;w<4;w++){const e=document.querySelector(`[data-sum="${key}-${w}"]`);if(e)e.textContent=fmt(ore.slice(w*7,w*7+7).reduce((s,x)=>s+x,0))}
  const t=document.querySelector(`[data-sum="${key}-t"]`);if(t)t.textContent=fmt(ore.reduce((s,x)=>s+x,0));
  const bp=key.split(".").slice(0,2).join("."),b=nodo(bp);
  if(b&&b.A){const cp=copertura(b),s=document.querySelector(`[data-cop="${bp}"]`),g=document.querySelector(`[data-cmp="${bp}"]`);if(s)s.innerHTML="Copertura: "+cp.txt;if(g)g.innerHTML=cmpGrid(cp.diff)}
}
$("editor").addEventListener("toggle",e=>{const d=e.target;if(d.dataset&&d.dataset.dp){const n=nodo(d.dataset.dp);if(n)n._open=d.open}},true);
$("editor").addEventListener("change",e=>{
  const t=e.target,D=S.draft;if(!D)return;
  if(t.dataset.insb!==undefined){const b=nodo(t.dataset.insb);b.insiemeK=t.value;b._open=true;S.dirty=true;markDirty();const sy=scrollY;renderEditor();scrollTo(0,sy);return}
  if(t.dataset.ins){const a=nodo(t.dataset.ins);a.insieme=(a.insieme||[]).filter(k=>k!==t.value);if(t.checked)a.insieme.push(t.value);a._open=true;S.dirty=true;const sy=scrollY;renderEditor();scrollTo(0,sy);return}
  if(t.dataset.k){const ore=nodo(t.dataset.k).ore,v=parseNum(t.value);
    const maxH=/(^l|\.a)\d+$/.test(t.dataset.k)?24:9999;   // 24 ore solo per il singolo dipendente; il budget del cantiere non ha limite giornaliero
    if(isNaN(v)||v<0||v>maxH){toast(maxH===24?"Valore non valido: usa un numero tra 0 e 24, es. 1,5 oppure 10/6":"Valore non valido");t.value=fmtIn(ore[+t.dataset.i]);return}
    ore[+t.dataset.i]=v;t.value=fmtIn(v);refreshSums(t.dataset.k);markDirty();return}
  if(t.dataset.f){const n=nodo(t.dataset.p),f=t.dataset.f;
    if(f==="importo"){const v=t.value.trim()===""?null:parseImp(t.value);if(v!==null&&(isNaN(v)||v<0)){toast("Importo non valido");t.value=n.importo!=null?fmtIn(n.importo):"";return}n.importo=v;t.value=v==null?"":fmtIn(v)}
    else n[f]=/Id$/.test(f)?(+t.value||0):t.value;
    if(f==="contrattoId")toast("Il canone, con budget e dipendenti, passa all'altro contratto quando salvi",6000);
    markDirty();
    if(["inizio","fine","importo"].includes(f)||t.tagName==="SELECT"&&f!=="contoRicavoId"){S.dirty=true;dopoData(t,renderEditor)}   // aggiorna periodi, stati e anteprima rate
    return}
  if(t.dataset.mv!==undefined){if(!t.value)return;const a=D.AL.splice(+t.dataset.mv,1)[0];nodo(t.value).A.push(a);S.dirty=true;renderEditor();toast(`${a.dipendente||"Dipendente"} collegato al budget`);return}
  if(t.id==="e_tutti"){D.tutti=t.checked;renderEditor();return}
  if(t.id==="e_clifatt"){D.c.clienteFattId=+t.value||0;markDirty();return}
  if(t.id==="e_inizio"||t.id==="e_fine"){D.c[t.id==="e_inizio"?"inizio":"fine"]=t.value;S.dirty=true;dopoData(t,renderEditor);return}
  const map={e_cantiere:"cantiere",e_gestione:"gestione",e_project:"codiceProject",e_note:"note",e_cdc:"cdcProject"};
  if(t.id==="e_dest"){D.c.destinazioneId=+t.value||0;markDirty();return}
  if(t.id==="e_cliente"){D.c.clienteId=+t.value||0;markDirty();return}
  if(t.id==="e_area"){D.c.areaId=+t.value||0;markDirty();return}
  if(t.id==="e_servizio"){D.c.servizioId=+t.value||0;markDirty();return}
  if(t.id==="e_tipologia"){D.c.tipologia=t.value;S.dirty=true;renderEditor();return}
  if(map[t.id]){D.c[map[t.id]]=t.value;markDirty()}
});
function rimuoviNodo(p){const D=S.draft,parts=p.split("."),last=parts.pop(),i=+last.slice(1);
  if(last[0]==="k")D.K.splice(i,1);else if(last[0]==="l")D.AL.splice(i,1);else{const par=nodo(parts.join("."));(last[0]==="b"?par.B:par.A).splice(i,1)}}
$("editor").addEventListener("click",async e=>{
  const t=e.target.closest("button");if(!t||!S.draft)return;const D=S.draft;
  if(t.id==="bChiudiCtr"){chiudiCantiereContratto();return}
  if(t.dataset.apricontr){if(S.dirty&&!(await ask("Ci sono modifiche non salvate al cantiere. Uscire comunque?","Esci")))return;S.dirty=false;const id=+t.dataset.apricontr;S.ct=null;showView("contratti");apriContratto(id);return}
  if(t.dataset.copy){const ore=nodo(t.dataset.copy).ore;for(let i=7;i<28;i++)ore[i]=ore[i%7];S.dirty=true;renderEditor();return}
  if(t.dataset.del){const p=t.dataset.del,n=nodo(p),tipo=p.split(".").pop()[0];
    const msg=tipo==="k"?`Eliminare il canone${n.descrizione?" "+n.descrizione:""} con i suoi ${n.B.length} budget ore e ${sum(n.B.map(b=>b.A.length))} dipendenti previsti? Se è solo terminato, metti invece la data "Al".`
      :tipo==="b"?`Eliminare questo budget ore${n.A.length?` e i suoi ${n.A.length} dipendenti previsti`:""}?`:`Rimuovere ${n.dipendente||"questo dipendente"}? Se ha solo smesso di lavorarci, metti invece la data "Al".`;
    if(!(await ask(msg+" L'eliminazione diventa definitiva quando salvi.","Elimina")))return;rimuoviNodo(p);S.dirty=true;renderEditor();return}
  if(t.dataset.adda){const nuovo={id:0,dipendente:"",inizio:"",fine:"",ore:new Array(28).fill(0)};let path;
    nuovo._open=true;
    if(t.dataset.adda==="L"){D.AL.push(nuovo);path="l"+(D.AL.length-1)}else{const b=nodo(t.dataset.adda);b.A.push(nuovo);path=`${t.dataset.adda}.a${b.A.length-1}`}
    S.dirty=true;renderEditor();document.querySelector(`[data-p="${path}"][data-f="dipendente"]`)?.focus();return}
  if(t.dataset.addb!==undefined){D.K[+t.dataset.addb].B.push(nuovoBudget());S.dirty=true;renderEditor();return}
  if(t.id==="bAddK"){const ult=D.K.filter(k=>k.fine).map(k=>k.fine).sort().pop();D.K.push({...nuovoCanone(ult?iso(fromIso(ult)+1):D.c.inizio||oggiIso().slice(0,8)+"01"),contrattoId:D.modo==="contratto"?D.contrattoId:0});S.dirty=true;renderEditor();
    document.querySelector(`[data-p="k${D.K.length-1}"][data-f="descrizione"]`)?.focus();return}
  if(t.dataset.rinnova!==undefined){apriRinnovo(+t.dataset.rinnova);return}
  if(t.id==="bTutti"){D.tutti=true;renderEditor();return}
  if(t.id==="bUndo"){if(D.isNew){S.draft=null;S.dirty=false;renderEditor();return}openCantiere(D.id);return}
  if(t.id==="bSave"){await salvaCantiere();return}
  if(t.id==="bDestDaC"){if(S.dirty){toast("Salva o annulla prima le modifiche, poi crea la destinazione.");return}
    const nome=nomeDestDaCantiere(D.c.cantiere);if(!nome){toast('Il nome del cantiere prima del carattere "_" è vuoto.');return}
    const esiste=[...S.destinazioni.values()].find(x=>x.nome===nome);
    if(!(await ask(esiste?`La destinazione "${nome}" esiste già: collegarla a questo cantiere?`:`Creare la destinazione "${nome}" e collegarla a questo cantiere?`,esiste?"Collega":"Crea")))return;
    try{const r=await api("destinazione_da_cantiere",{cantiereId:D.id});toast(r.create?`Destinazione "${r.destinazione.nome}" creata e collegata`:`Cantiere collegato alla destinazione "${r.destinazione.nome}"`);await caricaDati();openCantiere(D.id)}catch(err){toast(err.message,6000)}return}
  if(t.id==="bDupC"){if(S.dirty){toast("Salva o annulla prima le modifiche, poi duplica.");return}$("dupNome").value="Copia di "+D.c.cantiere;$("dupDip").checked=false;$("dupDlg").showModal();$("dupNome").select();return}
  if(t.id==="bDelC"){const n=sum(D.K.map(k=>sum(k.B.map(b=>b.A.length))))+D.AL.length;if(!(await ask(`Eliminare il cantiere ${D.c.cantiere} con i suoi canoni, budget ore${n?` e ${n} previsti dei dipendenti`:""}? L'operazione non si può annullare.`,"Elimina")))return;
    try{await api("cantiere_elimina",{id:D.id});S.draft=null;S.sel=null;S.dirty=false;renderEditor();toast("Cantiere eliminato");await caricaDati()}catch(err){toast(err.message,6000)}}
});
/* Rinnova: chiude il canone il giorno prima della nuova data e ne crea uno nuovo con budget e dipendenti copiati */
function apriRinnovo(i){
  const cn=S.draft.K[i],t=oggiIso();
  let dal=cn.fine&&cn.fine>=t?iso(fromIso(cn.fine)+1):iso(dn(+t.slice(0,4),+t.slice(5,7),1)+daysIn(+t.slice(0,4),+t.slice(5,7)));
  if(cn.fatturatoFino&&dal<=cn.fatturatoFino)dal=iso(fromIso(cn.fatturatoFino)+1);
  $("rnDal").value=dal;$("rnImp").value=cn.importo!=null?fmtIn(cn.importo):"";$("rnBud").checked=true;$("rnDip").checked=true;$("rnDip").disabled=false;
  $("rnInfo").innerHTML=`Canone <b>${esc(cn.descrizione||"")}</b> ${periodoTxt(cn.inizio,cn.fine)}${cn.importo?` · ${nf.format(cn.importo)} €/mese`:""}.${cn.fatturatoFino?` Già fatturato fino al <b>${itDate(cn.fatturatoFino)}</b>.`:""}`;
  $("rnDlg").dataset.i=i;$("rnDlg").showModal();$("rnDal").focus();
}
$("rnBud").onchange=()=>{$("rnDip").disabled=!$("rnBud").checked;if(!$("rnBud").checked)$("rnDip").checked=false};
$("rnNo").onclick=()=>$("rnDlg").close();
$("rnForm").addEventListener("submit",e=>{e.preventDefault();
  const D=S.draft,i=+$("rnDlg").dataset.i,cn=D.K[i],dal=$("rnDal").value;if(!dal)return;
  if(cn.inizio&&dal<=cn.inizio){toast("La nuova data deve essere successiva all'inizio del canone attuale");return}
  if(cn.fatturatoFino&&dal<=cn.fatturatoFino){toast(`Il canone attuale è già fatturato fino al ${itDate(cn.fatturatoFino)}: il nuovo canone può partire dal ${itDate(iso(fromIso(cn.fatturatoFino)+1))}`,6000);return}
  const imp=$("rnImp").value.trim()===""?null:parseImp($("rnImp").value);if(imp!==null&&(isNaN(imp)||imp<0)){toast("Importo non valido");return}
  const fine=giornoPrima(dal),attivoAl=(ini,fin)=>(!ini||ini<=fine)&&(!fin||fin>=fine);
  const nuovo={...clone(cn),id:0,importo:imp,inizio:dal,fine:cn.fine&&cn.fine>=dal?cn.fine:"",B:[]};
  if($("rnBud").checked)for(const b of cn.B){const pe=periodoBudget(D.c,cn,b);if(!attivoAl(pe.ini,pe.fin))continue;
    nuovo.B.push({...clone(b),id:0,inizio:"",fine:"",A:$("rnDip").checked?b.A.filter(a=>attivoAl(maxD(pe.ini,a.inizio),minD(pe.fin,a.fine))).map(a=>({...clone(a),id:0,inizio:"",fine:""})):[]})}
  const mk=new Map();nuovo.B.forEach(b=>{const k=nuovaChiaveB();mk.set(b._k,k);b._k=k});
  nuovo.B.forEach(b=>b.A.forEach(a=>{a.insieme=(a.insieme||[]).filter(k=>mk.has(k)).map(k=>mk.get(k))}));
  nuovo.B.forEach(b=>{b.insiemeK=mk.get(b.insiemeK)||""});
  if(!nuovo.B.length&&D.c.tipologia!=="extra")nuovo.B.push(nuovoBudget());
  // chiusura del vecchio canone (e di budget/dipendenti che andavano oltre)
  cn.fine=fine;for(const b of cn.B){if(b.fine&&b.fine>fine)b.fine=fine;for(const a of b.A)if(a.fine&&a.fine>fine)a.fine=fine}
  D.K.splice(i+1,0,nuovo);$("rnDlg").close();S.dirty=true;renderEditor();
  toast(`Canone chiuso al ${itDate(fine)} e nuovo canone dal ${itDate(dal)} pronto: modifica ore e dipendenti se serve, poi premi Salva cantiere`,7000);
  document.querySelector(`[data-p="k${i+1}"][data-f="importo"]`)?.scrollIntoView({block:"center"});
});
async function salvaCantiere(){
  const D=S.draft,c=D.c;
  if(!c.clienteId){toast("Scegli il cliente");return}
  if(!String(c.cantiere).trim()){toast("Indica il nome del cantiere");return}
  if(c.inizio&&c.fine&&c.fine<c.inizio){toast("La data fine del cantiere è precedente alla data inizio");return}
  for(const [i,cn] of D.K.entries()){const n=`Canone ${i+1}${cn.descrizione?" ("+cn.descrizione+")":""}`;
    if(cn.inizio&&cn.fine&&cn.fine<cn.inizio){toast(`${n}: la data fine è precedente alla data inizio`);return}
    if(cn.importo>0&&!cn.frequenzaId){toast(`${n}: scegli la frequenza di fatturazione`);return}
    if(cn.importo>0&&!cn.inizio){toast(`${n}: indica la data di inizio`);return}
    if(vedeImporti()&&D.modo==="contratto"&&cn.contrattoId===D.contrattoId&&!cn.contoRicavoId){toast(`${n}: scegli il conto di ricavo (analitica): è obbligatorio`,6000);return}
    for(const b of cn.B){if(b.inizio&&b.fine&&b.fine<b.inizio){toast(`${n}: date del budget ore non valide`);return}
      for(const a of b.A){if(!String(a.dipendente).trim()){toast(`${n}: indica il nome di ogni dipendente`);return}if(a.inizio&&a.fine&&a.fine<a.inizio){toast(`Date non valide per ${a.dipendente}`);return}}}}
  for(const a of D.AL)if(!String(a.dipendente).trim()){toast("Indica il nome di ogni dipendente");return}
  const btn=$("bSave");btn.disabled=true;btn.textContent="Salvataggio…";
  const pos=new Map();D.K.forEach((cn,i)=>cn.B.forEach((b,j)=>pos.set(b._k,[i,j])));
  const pA=a=>({id:a.id||0,dipendente:a.dipendente,inizio:a.inizio||"",fine:a.fine||"",ore:a.ore,sommati:(a.insieme||[]).filter(k=>pos.has(k)).map(k=>pos.get(k))});
  try{
    const r=await api("cantiere_salva",{cantiere:{id:D.id||0,clienteId:c.clienteId,cantiere:c.cantiere,inizio:c.inizio||"",fine:c.fine||"",gestione:c.gestione,versione:c.versione||0,
      tipologia:c.tipologia||"ordinario",areaId:c.areaId||0,servizioId:c.servizioId||0,destinazioneId:c.destinazioneId||0,codiceProject:c.codiceProject||"",cdcProject:c.cdcProject||"",note:c.note||"",clienteFattId:c.clienteFattId||0},
      modo:D.modo==="contratto"?"contratto":"",contrattoId:D.contrattoId||0,
      canoni:D.K.map(cn=>({id:cn.id||0,contrattoId:cn.contrattoId||0,descrizione:cn.descrizione||"",importo:cn.importo??null,frequenzaId:cn.frequenzaId||0,fatturazione:cn.fatturazione||"posticipata",contoRicavoId:cn.contoRicavoId||0,
        inizio:cn.inizio||"",fine:cn.fine||"",note:cn.note||"",budget:cn.B.map(b=>({id:b.id||0,descrizione:b.descrizione||"",inizio:b.inizio||"",fine:b.fine||"",ore:b.ore,insieme:b.insiemeK&&pos.has(b.insiemeK)?pos.get(b.insiemeK):null,assunzioni:b.A.map(pA)}))})),
      assunzioni:D.AL.map(pA)});
    S.dirty=false;toast("Cantiere salvato");await caricaDati();openCantiere(r.id);
  }catch(err){toast(err.message,7000);btn.disabled=false;btn.textContent="Salva cantiere"}
}

$("dupNo").onclick=()=>$("dupDlg").close();
$("dupForm").addEventListener("submit",e=>{
  e.preventDefault();const D=S.draft,nome=$("dupNome").value.trim();if(!nome)return;
  const c={...clone(D.c),id:0,idRiga:"nuovo",cantiere:nome,codiceProject:"",versione:0,aggiornato:"",aggiornatoDa:""},dip=$("dupDip").checked;
  const K=D.K.map(cn=>({...clone(cn),id:0,B:cn.B.map(b=>({...clone(b),id:0,A:dip?b.A.map(a=>({...clone(a),id:0})):[]}))}));
  $("dupDlg").close();
  S.sel=null;S.draft={id:0,isNew:true,c,K,AL:dip?D.AL.map(a=>({...clone(a),id:0})):[],tutti:D.tutti};S.dirty=true;renderList();renderEditor();
  toast("Copia pronta: controlla i dati e premi Salva cantiere",5000);$("e_project")?.focus();
});

/* ================= vista Clienti (admin) ================= */
const CAMPI_K=[["ragione_sociale","Ragione sociale *"],["partita_iva","Partita IVA"],["codice_fiscale","Codice fiscale"],["indirizzo","Indirizzo"],["cap","CAP"],["citta","Città"],["provincia","Provincia"],
  ["referente","Referente"],["telefono","Telefono"],["email","Email"],["pec","PEC"],["codice_sdi","Codice SDI"]];
function renderKList(){
  const q=$("kText").value.trim().toLowerCase(),soloAtt=$("kAttivi").checked;
  const L=[...S.clienti.values()].filter(k=>(!soloAtt||k.attivo)&&(!q||`${k.ragione_sociale} ${k.partita_iva} ${k.citta} ${k.referente}`.toLowerCase().includes(q)))
    .sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  $("kList").innerHTML=L.map(k=>`<li><button data-id="${k.id}" aria-current="${S.kSel===k.id}"><span class="t">${esc(k.ragione_sociale)}${k.attivo?"":` <span class="badge-off">(non attivo)</span>`}</span><span class="s">${k.n_cantieri} ${k.n_cantieri===1?"cantiere":"cantieri"}${k.citta?" · "+esc(k.citta):""}${k.partita_iva?" · P.IVA "+esc(k.partita_iva):""}${k.n_documenti?` · ${k.n_documenti} doc.`:""}</span>${pillRinnovo(k.prossimo_rinnovo)}</button></li>`).join("")
    ||`<li class="empty">${S.clienti.size?"Nessun risultato.":"Nessun cliente."}</li>`;
}
$("kText").addEventListener("input",renderKList);$("kAttivi").addEventListener("change",renderKList);
$("kList").addEventListener("click",async e=>{const b=e.target.closest("button[data-id]");if(!b)return;if(S.kDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;openCliente(+b.dataset.id)});
function giorniA(d){if(!d)return null;const [y,m,g]=d.split("-").map(Number),o=new Date();return Math.round((Date.UTC(y,m-1,g)-Date.UTC(o.getFullYear(),o.getMonth(),o.getDate()))/864e5)}
function pillRinnovo(d){const n=giorniA(d);if(n===null)return "";
  const cls=n<0?"rin-scad":n<=60?"rin-vic":"rin-ok",txt=n<0?`rinnovo scaduto il ${itDate(d)}`:n===0?"rinnovo oggi":`rinnovo ${itDate(d)}${n<=60?` (tra ${n} gg)`:""}`;
  return `<span class="pill ${cls}">${esc(txt)}</span>`}
function openCliente(id,mantieni){const k=S.clienti.get(id);if(!k)return;const stesso=mantieni&&S.kDraft&&S.kDraft.id===id;S.kSel=id;S.kDirty=false;S.kDraft=clone(k);if(!stesso){S.docs=null;S.docEdit=null}renderKList();renderKEditor();if(id&&!stesso)caricaDocumenti(id)}
async function caricaDocumenti(cid){try{const r=await api("documenti_cliente",undefined,"&cliente="+cid);if(S.kDraft&&S.kDraft.id===cid){S.docs=r.documenti;renderDocumenti()}}catch(err){toast(err.message)}}
const tipiCliente=sel=>(S.tipiAll||[]).filter(t=>t.ambito==="cliente"&&(t.attivo||t.id===sel));
function renderDocumenti(){
  const box=$("kDocs");if(!box)return;
  if(!S.docs){box.innerHTML=`<p class="note">Caricamento…</p>`;return}
  const E=S.docEdit;let h="";
  if(!S.docs.length&&!E)h+=`<p class="note">Nessun documento. Aggiungi il contratto, il capitolato o altri documenti del cliente.</p>`;
  if(S.docs.length)h+=`<table class="simple"><tr><th>Tipo</th><th>Descrizione</th><th>Inizio</th><th>Fine</th><th>Rinnovo</th><th>ISTAT</th><th class="num">File</th><th></th></tr>${S.docs.map(d=>`<tr class="click" data-doc="${d.id}"><td><span class="pill tip">${esc(d.tipo||"—")}</span></td><td>${esc(d.descrizione)}${d.note?` <span class="note" title="${esc(d.note)}">· note</span>`:""}</td>
    <td>${d.campiContratto?esc(itDate(d.dataInizio)):""}</td><td>${d.campiContratto?esc(itDate(d.dataFine)):""}</td><td>${d.campiContratto?pillRinnovo(d.dataRinnovo)||"":""}</td><td>${d.campiContratto?(d.istat?"Sì":"No"):""}</td><td class="num">${d.allegati.length}</td>
    <td style="text-align:right"><button class="btn small" data-docopen="${d.id}" type="button">Apri</button></td></tr>`).join("")}</table>`;
  if(E){const tt=(S.tipiAll||[]).find(t=>t.id===+E.tipoAllegatoId),con=tt&&tt.campiContratto;
    h+=`<div class="emp" id="docEd"><h3 style="margin-top:0">${E.id?"Documento: "+esc(E.tipo||""):"Nuovo documento"}</h3><div class="fields">
      <label for="dc_tipo">Tipo<select id="dc_tipo"><option value="">— scegli —</option>${tipiCliente(+E.tipoAllegatoId).map(t=>`<option value="${t.id}" ${t.id===+E.tipoAllegatoId?"selected":""}>${esc(t.nome)}</option>`).join("")}</select></label>
      <label for="dc_desc" style="grid-column:span 2">Descrizione<input id="dc_desc" maxlength="200" value="${esc(E.descrizione||"")}" placeholder="es. Contratto pulizie 2026–2028"></label>
      ${con?`<label for="dc_ini">Data inizio<input type="date" id="dc_ini" value="${esc(E.dataInizio||"")}"></label>
      <label for="dc_fin">Data fine<input type="date" id="dc_fin" value="${esc(E.dataFine||"")}"></label>
      <label for="dc_rin">Data rinnovo<input type="date" id="dc_rin" value="${esc(E.dataRinnovo||"")}"></label>
      <label class="chk" style="align-self:end"><input type="checkbox" id="dc_istat" ${E.istat?"checked":""}> Adeguamento ISTAT</label>`:""}
      <label for="dc_note" style="grid-column:1/-1">Note<textarea id="dc_note" rows="2" style="padding:7px 9px;border:1px solid var(--line);border-radius:6px;font:inherit;color:var(--ink);background:var(--surface)">${esc(E.note||"")}</textarea></label></div>
      ${E.id?`<h3>File</h3>${listaAllegati(E.allegati||[],true,false)}<div class="actions"><input type="file" id="dcFile" multiple accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,application/pdf,image/jpeg,image/png" aria-label="File del documento"><button class="btn" id="dcUp" type="button">Carica file</button></div><p class="note">PDF, Word, JPG o PNG, massimo 20 MB per file.</p>`
        :`<p class="note">Salva il documento, poi potrai caricare i file (PDF, Word, immagini).</p>`}
      <div class="actions" style="margin-top:10px"><button class="btn primary" id="dcSave" type="button">Salva documento</button><button class="btn" id="dcClose" type="button">Chiudi</button>${E.id?`<button class="btn danger" id="dcDel" type="button">Elimina documento</button>`:""}</div></div>`}
  box.innerHTML=h;
}
$("bNewK").onclick=async()=>{if(S.kDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;
  S.kSel=null;S.kDirty=false;S.kDraft={id:0,attivo:1,versione:0,note:"",n_cantieri:0};CAMPI_K.forEach(([f])=>S.kDraft[f]="");renderKList();renderKEditor();$("k_ragione_sociale")?.focus()};
function renderKEditor(){
  const k=S.kDraft;if(!k){$("kEditor").innerHTML=`<div class="empty">Seleziona un cliente dall'elenco.</div>`;return}
  const cant=ordinaCantieri().filter(c=>c.clienteId===k.id);
  $("kEditor").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">${k.id?esc(k.ragione_sociale):"Nuovo cliente"}${k.aggiornato_da?` <span class="muted" style="font-weight:400;font-size:13px">· modificato da ${esc(k.aggiornato_da)} il ${esc(itDateTime(k.aggiornato))}</span>`:""}</h2>
     <div class="actions">${k.id?`${btnStorico("clienti",k.id)}${btnDuplica("cliente",k.id)}<button class="btn danger" id="bDelK">Elimina cliente</button>`:""}</div></div>
    <form id="kForm" class="frm">
      ${CAMPI_K.map(([f,l])=>`<label for="k_${f}">${l}<input id="k_${f}" data-kf="${f}" value="${esc(k[f])}" ${f==="ragione_sociale"?"required":""}></label>`).join("")}
      <label class="wide" for="k_note">Note<textarea id="k_note" data-kf="note">${esc(k.note)}</textarea></label>
      <label class="chk wide"><input type="checkbox" id="k_attivo" data-kf="attivo" ${k.attivo?"checked":""}> Cliente attivo</label>
      <div class="actions wide"><button class="btn" type="button" id="bUndoK">Annulla modifiche</button><button class="btn primary" type="submit">Salva cliente</button><span id="kDirtyLbl" class="note"></span></div>
    </form></div>
    ${k.id?`<div class="card"><div class="rowflex"><h2 style="margin:0">Cantieri del cliente</h2><button class="btn" id="bNewCK">+ Nuovo cantiere per questo cliente</button></div>
      ${cant.length?`<table class="simple"><tr><th>Cantiere</th><th>Azienda</th><th>Project</th><th>Destinazione</th><th>Tipologia</th><th>Servizio</th><th>Area</th><th>Periodo</th><th class="num">Ore P / 28 gg</th><th class="num">Dipendenti</th></tr>
        ${cant.map(c=>`<tr class="click" data-cid="${c.id}"><td>${esc(c.cantiere)}</td><td>${esc(c.azienda)}</td><td>${esc(c.codiceProject)}</td><td>${esc(c.destinazione)}</td><td>${esc(TIPOLOGIE[c.tipologia]||"")}</td><td>${esc(c.servizio)}</td><td>${esc(c.area)}</td><td>${esc(itDate(c.inizio))} – ${esc(itDate(c.fine)||"…")}</td><td class="num">${fmt(sum(oreCorrenti(c)))}</td><td class="num">${assunzioniDi(c.id).length}</td></tr>`).join("")}</table>`
      :`<p class="note">Nessun cantiere per questo cliente.</p>`}</div>
      <div class="card"><div class="rowflex"><h2 style="margin:0">Documenti del cliente</h2><button class="btn" id="bNewDoc" type="button">+ Aggiungi documento</button></div><div id="kDocs"></div></div>
      ${puoV("preventivi")?`<div class="card"><div class="rowflex"><h2 style="margin:0">Preventivi del cliente</h2>${puoM("preventivi")?`<button class="btn" id="bNewPrevK" type="button">+ Nuovo preventivo</button>`:""}</div><div id="kPrev"><p class="note">Caricamento…</p></div></div>`:""}`:""}`;
  if(k.id)renderDocumenti();
  if(k.id&&puoV("preventivi"))api("preventivi").then(d=>{const box=$("kPrev");if(!box||!S.kDraft||S.kDraft.id!==k.id)return;const L=d.preventivi.filter(p=>p.clienteId===k.id);
    box.innerHTML=L.length?`<table class="simple"><tr><th>Prot.</th><th>Data</th><th>Oggetto</th><th class="num">Importo €</th><th>Stato</th></tr>${L.map(p=>`<tr class="click" data-kprev="${p.id}"><td><b>${esc(p.protocollo)}</b></td><td>${esc(itDate(p.data))}</td><td>${esc(String(p.oggetto).slice(0,90))}</td><td class="num">${p.importo!=null?nf.format(p.importo):""}</td><td><span class="pvst pvst-${p.stato}">${STATI_PREV[p.stato]}</span></td></tr>`).join("")}</table>`:`<p class="note">Nessun preventivo per questo cliente.</p>`}).catch(()=>{});
}
$("kEditor").addEventListener("change",e=>{const E=S.docEdit;if(!E)return;const t=e.target;
  const m={dc_desc:"descrizione",dc_ini:"dataInizio",dc_fin:"dataFine",dc_rin:"dataRinnovo",dc_note:"note"};
  if(m[t.id]){E[m[t.id]]=t.value;return}
  if(t.id==="dc_istat"){E.istat=t.checked?1:0;return}
  if(t.id==="dc_tipo"){E.tipoAllegatoId=+t.value||0;const tt=S.tipiAll.find(x=>x.id===E.tipoAllegatoId);E.tipo=tt?tt.nome:"";renderDocumenti()}});
$("kEditor").addEventListener("input",e=>{const f=e.target.dataset.kf;if(!f||!S.kDraft)return;S.kDraft[f]=f==="attivo"?(e.target.checked?1:0):e.target.value;S.kDirty=true;const l=$("kDirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}});
$("kEditor").addEventListener("submit",async e=>{e.preventDefault();const k=S.kDraft;
  try{const r=await api("cliente_salva",k);S.kDirty=false;toast("Cliente salvato");await caricaDati();openCliente(r.id)}catch(err){toast(err.message)}});
$("kEditor").addEventListener("click",async e=>{
  const row=e.target.closest("tr[data-cid]");if(row){showView("cantieri");openCantiere(+row.dataset.cid);return}
  const dr=e.target.closest("tr[data-doc]");if(dr&&!e.target.closest("a")){S.docEdit=clone(S.docs.find(d=>d.id===+dr.dataset.doc));renderDocumenti();$("docEd")?.scrollIntoView({block:"nearest",behavior:"smooth"});return}
  const t=e.target.closest("button");if(!t)return;
  const cid=S.kDraft&&S.kDraft.id;
  if(t.id==="bNewDoc"){const pre=tipiCliente(0).find(x=>x.campiContratto)||tipiCliente(0)[0];S.docEdit={id:0,tipoAllegatoId:pre?pre.id:0,tipo:pre?pre.nome:"",descrizione:"",dataInizio:"",dataFine:"",dataRinnovo:"",istat:0,note:"",allegati:[]};renderDocumenti();$("dc_desc")?.focus();return}
  if(t.id==="dcClose"){S.docEdit=null;renderDocumenti();return}
  if(t.id==="dcSave"){const E=S.docEdit;
    if(!E.tipoAllegatoId){toast("Scegli il tipo di documento");return}
    if(E.dataInizio&&E.dataFine&&E.dataFine<E.dataInizio){toast("La data fine è precedente alla data inizio");return}
    t.disabled=true;try{const r=await api("documento_salva",{...E,clienteId:cid});toast("Documento salvato");await ricaricaDocumenti(cid,r.id)}catch(err){toast(err.message,6000);t.disabled=false}return}
  if(t.id==="dcDel"){const E=S.docEdit;if(!(await ask(`Eliminare il documento ${E.tipo}${E.descrizione?" – "+E.descrizione:""}${E.allegati.length?` e i suoi ${E.allegati.length} file`:""}?`,"Elimina")))return;
    try{await api("documento_elimina",{id:E.id});toast("Documento eliminato");await ricaricaDocumenti(cid,0)}catch(err){toast(err.message,6000)}return}
  if(t.id==="dcUp"){const f=$("dcFile").files;if(!f.length){toast("Scegli prima uno o più file");return}t.disabled=true;
    try{await caricaFile("cliente",S.docEdit.id,f);toast("File caricato");await ricaricaDocumenti(cid,S.docEdit.id)}catch(err){toast(err.message,6000);t.disabled=false}return}
  if(t.dataset.adel&&S.docEdit){if(!(await ask("Eliminare il file?","Elimina")))return;try{await api("allegato_elimina",{id:+t.dataset.adel});toast("File eliminato");await ricaricaDocumenti(cid,S.docEdit.id)}catch(err){toast(err.message,6000)}return}
  if(t.id==="bUndoK"){if(S.kDraft.id)openCliente(S.kDraft.id);else{S.kDraft=null;S.kDirty=false;renderKEditor()}}
  if(t.id==="bNewCK"){nuovoCantiere(S.kDraft.id)}
  if(t.id==="bDelK"){if(!(await ask(`Eliminare il cliente ${S.kDraft.ragione_sociale}?`,"Elimina")))return;
    try{await api("cliente_elimina",{id:S.kDraft.id});S.kDraft=null;S.kSel=null;S.kDirty=false;renderKEditor();toast("Cliente eliminato");await caricaDati()}catch(err){toast(err.message)}}
});

async function ricaricaDocumenti(cid,apri){
  const r=await api("documenti_cliente",undefined,"&cliente="+cid);S.docs=r.documenti;S.docEdit=apri?clone(S.docs.find(d=>d.id===apri)||null):null;
  await caricaDati();renderKList();renderDocumenti()
}

/* ================= vista Festivi (admin) ================= */
function renderFestivi(){
  $("fyLbl").textContent=S.fy;
  $("natTable").innerHTML=`<tr><th>Data</th><th>Giorno</th><th>Festività</th></tr>`+nazionali(S.fy).map(([n,d])=>`<tr><td>${itDate(iso(n))}</td><td>${GG[wd(n)]}</td><td>${esc(d)}</td></tr>`).join("");
  const L=[...S.festivi.values()].sort((a,b)=>String(a.data).localeCompare(String(b.data)));
  $("extraTable").innerHTML=L.length?`<tr><th>Data</th><th>Descrizione</th><th>Cantiere</th><th></th></tr>`+L.map(f=>`<tr><td>${esc(itDate(f.data))}</td><td>${esc(f.descrizione)}</td><td>${esc(f.cantiere||"tutti")}</td><td style="text-align:right"><button class="btn danger" data-delf="${f.id}">Elimina</button></td></tr>`).join(""):`<tr><td class="note">Nessuna festività aggiuntiva.</td></tr>`;
}
$("fyPrev").onclick=()=>{S.fy--;renderFestivi()};$("fyNext").onclick=()=>{S.fy++;renderFestivi()};
$("fForm").addEventListener("submit",async e=>{e.preventDefault();const d=$("fData").value;if(!d){toast("Indica la data");return}
  try{await api("festivo_aggiungi",{data:d,descrizione:$("fDesc").value.trim(),cantiere:$("fCantF").value.trim()});$("fForm").reset();toast("Festività aggiunta");await caricaDati()}catch(err){toast(err.message)}});
$("extraTable").addEventListener("click",async e=>{const b=e.target.closest("[data-delf]");if(!b)return;try{await api("festivo_elimina",{id:+b.dataset.delf});await caricaDati()}catch(err){toast(err.message)}});

/* ================= Tabelle (admin) ================= */
function renderTabelle(){
  const semplice=(t,L,ph)=>`<table class="simple">${L.map(x=>`<tr><td><input class="tbin" data-t="${t}" data-id="${x.id}" value="${esc(x.nome)}" aria-label="Nome"></td><td style="text-align:right;white-space:nowrap"><button class="btn small" data-tsave="${t}|${x.id}">Salva</button> <button class="btn small danger" data-tdel="${t}|${x.id}">Elimina</button></td></tr>`).join("")}
    <tr><td><input class="tbin" data-t="${t}" data-id="0" placeholder="${ph}" aria-label="Nuovo"></td><td style="text-align:right"><button class="btn small primary" data-tsave="${t}|0">Aggiungi</button></td></tr></table>`;

  $("tbServizi").innerHTML=semplice("servizi",S.servizi,"Nuovo tipo, es. Sanificazione");
  const rAz=a=>`<tr><td><input class="tbin azn" value="${esc(a.nome)}" aria-label="Nome azienda" placeholder="Nuova azienda"></td><td><input class="tbin azc" value="${esc(a.codicePaghe||"")}" maxlength="20" style="width:90px" aria-label="Codice filiale paghe" placeholder="es. 25"></td>
    <td style="text-align:right;white-space:nowrap"><button class="btn small ${a.id?"":"primary"}" data-azs="${a.id}">${a.id?"Salva":"Aggiungi"}</button>${a.id?` <button class="btn small danger" data-tdel="aziende|${a.id}">Elimina</button>`:""}</td></tr>`;
  $("tbAziende").innerHTML=`<table class="simple"><tr><th>Azienda</th><th>Codice filiale paghe</th><th></th></tr>${(S.aziende||[]).map(rAz).join("")}${rAz({id:0,nome:"",codicePaghe:""})}</table>`;
  const riga=g=>`<tr data-gid="${g.id}"><td><input class="tbin gc" value="${esc(g.codice)}" maxlength="8" style="width:70px" aria-label="Codice"></td><td><input class="tbin gd" value="${esc(g.descrizione)}" aria-label="Descrizione"></td>
    <td><select class="gt" aria-label="Tipo"><option value="giornata" ${g.tipo==="giornata"?"selected":""}>Giornata (tutti i cantieri)</option><option value="ore" ${g.tipo==="ore"?"selected":""}>A ore (solo il cantiere)</option><option value="lavoro" ${g.tipo==="lavoro"?"selected":""}>Ore lavorate (es. notturne)</option></select></td>
    <td><input class="tbin gp" value="${esc(g.codicePaghe||"")}" maxlength="4" style="width:60px" aria-label="Codice paghe" placeholder="es. M"></td>
    <td><label class="chk"><input type="checkbox" class="ga" ${g.attivo?"checked":""}> attivo</label></td>
    <td style="text-align:right;white-space:nowrap"><button class="btn small ${g.id?"":"primary"}" data-gsave="${g.id}">${g.id?"Salva":"Aggiungi"}</button>${g.id?` <button class="btn small danger" data-gdel="${g.id}">Elimina</button>`:""}</td></tr>`;
  $("tbGiust").innerHTML=`<table class="simple"><tr><th>Codice</th><th>Descrizione</th><th>Tipo</th><th title="Codice da usare nel file per le paghe (conversione)">Codice paghe</th><th>Stato</th><th></th></tr>${S.giust.map(riga).join("")}${riga({id:0,codice:"",descrizione:"",tipo:"giornata",attivo:1})}</table>`;
}
$("v-tabelle").addEventListener("click",async e=>{
  const azs=e.target.closest("[data-azs]");if(azs){const tr=azs.closest("tr");try{await api("tabella_salva",{tabella:"aziende",id:+azs.dataset.azs,nome:tr.querySelector(".azn").value.trim(),codicePaghe:tr.querySelector(".azc").value.trim()});toast("Azienda salvata");await caricaDati();renderTabelle()}catch(err){toast(err.message,6000)}return}
  const s=e.target.closest("[data-tsave]"),d=e.target.closest("[data-tdel]"),gs=e.target.closest("[data-gsave]"),gd=e.target.closest("[data-gdel]");
  try{
    if(s){const [t,id]=s.dataset.tsave.split("|");const nome=document.querySelector(`.tbin[data-t="${t}"][data-id="${id}"]`).value.trim();
      await api("tabella_salva",{tabella:t,id:+id,nome});toast("Salvato");await caricaDati();renderTabelle()}
    if(d){const [t,id]=d.dataset.tdel.split("|");if(!(await ask("Eliminare la voce? Cantieri e utenti collegati resteranno senza questo valore.","Elimina")))return;
      await api("tabella_elimina",{tabella:t,id:+id});toast("Eliminato");await caricaDati();renderTabelle()}
    if(gs){const tr=gs.closest("tr");await api("tabella_salva",{tabella:"giustificativi",id:+gs.dataset.gsave,codice:tr.querySelector(".gc").value.trim(),descrizione:tr.querySelector(".gd").value.trim(),tipo:tr.querySelector(".gt").value,codicePaghe:tr.querySelector(".gp").value.trim(),attivo:tr.querySelector(".ga").checked?1:0});
      toast("Giustificativo salvato");await caricaDati();renderTabelle()}
    if(gd){if(!(await ask("Eliminare il giustificativo?","Elimina")))return;await api("tabella_elimina",{tabella:"giustificativi",id:+gd.dataset.gdel});toast("Eliminato");await caricaDati();renderTabelle()}
  }catch(err){toast(err.message,6000)}
});

/* ================= Import Excel (admin) ================= */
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
   <div class="actions"><button class="btn primary" id="bImpMerge">Aggiorna e aggiungi</button><button class="btn danger" id="bImpReplace">Sostituisci tutti i cantieri</button></div>
   <p class="note">Aggiorna e aggiungi: le righe con lo stesso Id riga vengono sovrascritte, le altre restano. Sostituisci: cantieri e assunzioni che non sono nel file vengono cancellati (tranne i cantieri con mesi già inseriti o controllati); l'anagrafica clienti resta. Tipologia, area e servizio dei cantieri esistenti non vengono toccati.</p>`;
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

/* ================= Destinazioni (admin) ================= */
const CAMPI_D=[["nome","Nome destinazione *"],["indirizzo","Indirizzo"],["cap","CAP"],["citta","Città"],["provincia","Provincia"]];
let dDirty=false;
function renderDList(){
  const q=$("dText").value.trim().toLowerCase();
  const L=[...S.destinazioni.values()].filter(d=>!q||`${d.nome} ${d.citta} ${d.indirizzo}`.toLowerCase().includes(q)).sort((a,b)=>a.nome.localeCompare(b.nome,"it"));
  $("dList").innerHTML=L.map(d=>`<li><button data-id="${d.id}" aria-current="${S.dSel===d.id}"><span class="t">${esc(d.nome)}${d.attivo?"":` <span class="badge-off">(non attiva)</span>`}</span><span class="s">${[d.indirizzo,d.citta].filter(Boolean).map(esc).join(", ")||"—"} · ${d.n_cantieri} ${d.n_cantieri===1?"cantiere":"cantieri"}</span></button></li>`).join("")
    ||`<li class="empty">${S.destinazioni.size?"Nessun risultato.":"Nessuna destinazione."}</li>`;
}
$("dText").addEventListener("input",renderDList);
$("dList").addEventListener("click",async e=>{const b=e.target.closest("button[data-id]");if(!b)return;if(dDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;apriDest(+b.dataset.id)});
function apriDest(id){const d=S.destinazioni.get(id);if(!d)return;S.dSel=id;S.dDraft=clone(d);dDirty=false;renderDList();renderDEditor()}
$("bDestTutti").onclick=async()=>{
  const L=[...S.cantieri.values()].filter(c=>!c.destinazioneId);
  if(!L.length){toast("Tutti i cantieri hanno già una destinazione.");return}
  const nomi=[...new Set(L.map(c=>nomeDestDaCantiere(c.cantiere)).filter(Boolean))];
  if(!(await ask(`${L.length} ${L.length===1?"cantiere":"cantieri"} senza destinazione. Verranno collegati a ${nomi.length} ${nomi.length===1?"destinazione":"destinazioni"} (create se non esistono), con il nome che precede il carattere "_". Procedere?`,"Procedi")))return;
  try{const r=await api("destinazione_da_cantiere",{tutti:true});toast(`${r.create} destinazioni create, ${r.collegati} cantieri collegati`,5000);await caricaDati();renderDList()}catch(err){toast(err.message,6000)}};
$("bNewD").onclick=async()=>{if(dDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;S.dSel=null;S.dDraft={id:0,nome:"",indirizzo:"",cap:"",citta:"",provincia:"",note:"",attivo:1,n_cantieri:0};dDirty=false;renderDList();renderDEditor();$("d_nome")?.focus()};
function renderDEditor(){
  const d=S.dDraft;if(!d){$("dEditor").innerHTML=`<div class="empty">Seleziona una destinazione.</div>`;return}
  const cant=ordinaCantieri().filter(c=>c.destinazioneId===d.id&&d.id);
  $("dEditor").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">${d.id?esc(d.nome):"Nuova destinazione"}</h2><div class="actions">${d.id?`${btnStorico("destinazioni",d.id)}${btnDuplica("destinazione",d.id)}<button class="btn danger" id="bDelD">Elimina</button>`:""}</div></div>
    <form id="dForm" class="frm">${CAMPI_D.map(([f,l])=>`<label for="d_${f}">${l}<input id="d_${f}" data-df="${f}" value="${esc(d[f])}" ${f==="nome"?"required":""}></label>`).join("")}
      <label class="wide" for="d_note">Note<textarea id="d_note" data-df="note">${esc(d.note)}</textarea></label>
      <label class="chk wide"><input type="checkbox" data-df="attivo" ${d.attivo?"checked":""}> Destinazione attiva</label>
      <div class="actions wide"><button class="btn primary" type="submit">Salva destinazione</button></div></form></div>
    ${d.id?`<div class="card"><h2>Cantieri in questa destinazione</h2>${cant.length?`<table class="simple"><tr><th>Cliente</th><th>Cantiere</th><th>Project</th><th>Servizio</th><th>Tipologia</th></tr>${cant.map(c=>`<tr class="click" data-cid="${c.id}"><td>${esc(c.cliente)}</td><td>${esc(c.cantiere)}</td><td>${esc(c.codiceProject)}</td><td>${esc(c.servizio)}</td><td>${esc(TIPOLOGIE[c.tipologia])}</td></tr>`).join("")}</table>`:`<p class="note">Nessun cantiere collegato. Il collegamento si fa dalla scheda del cantiere.</p>`}</div>`:""}`;
}
$("dEditor").addEventListener("input",e=>{const f=e.target.dataset.df;if(!f)return;S.dDraft[f]=f==="attivo"?(e.target.checked?1:0):e.target.value;dDirty=true});
$("dEditor").addEventListener("submit",async e=>{e.preventDefault();try{const r=await api("destinazione_salva",S.dDraft);dDirty=false;toast("Destinazione salvata");await caricaDati();apriDest(r.id)}catch(err){toast(err.message)}});
$("dEditor").addEventListener("click",async e=>{
  const row=e.target.closest("tr[data-cid]");if(row){showView("cantieri");openCantiere(+row.dataset.cid);return}
  if(e.target.id==="bDelD"){if(!(await ask(`Eliminare la destinazione ${S.dDraft.nome}?`,"Elimina")))return;
    try{await api("destinazione_elimina",{id:S.dDraft.id});S.dDraft=null;S.dSel=null;renderDEditor();toast("Destinazione eliminata");await caricaDati()}catch(err){toast(err.message,6000)}}
});

/* ================= Dipendenti (admin) ================= */
let pDirty=false;
function renderPList(){
  const q=$("pText").value.trim().toLowerCase(),soloAtt=$("pAttivi").checked,today=Math.floor(Date.now()/DAY);
  const L=[...S.dipendenti.values()].filter(p=>(!soloAtt||p.attivo)&&(!q||`${p.nominativo} ${p.codice_fiscale} ${p.codice_project||""}`.toLowerCase().includes(q)));
  $("pList").innerHTML=L.map(p=>{const n=[...S.assunzioni.values()].filter(a=>a.dipendenteId===p.id&&overlap(a.inizio,a.fine,today,today)).length;
    return `<li><button data-id="${p.id}" aria-current="${S.pSel===p.id}"><span class="t">${esc(p.nominativo)}${p.attivo?"":` <span class="badge-off">(non attivo)</span>`}</span><span class="s">${p.note?`<span class="pill nota" style="font-size:10px">Note</span> `:""}${p.codice_project?"Project "+esc(p.codice_project)+" · ":""}${p.codice_fiscale?esc(p.codice_fiscale):`<span class="pill warn" style="font-size:10px">CF mancante</span>`} · ${n} ${n===1?"cantiere attivo":"cantieri attivi"}</span></button></li>`}).join("")
    ||`<li class="empty">Nessun dipendente.</li>`;
}
$("pText").addEventListener("input",renderPList);$("pAttivi").addEventListener("change",renderPList);
$("pList").addEventListener("click",async e=>{const b=e.target.closest("button[data-id]");if(!b)return;if(pDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;apriDip(+b.dataset.id)});
function apriDip(id){const p=S.dipendenti.get(id);if(!p)return;S.pSel=id;S.pDraft=clone(p);pDirty=false;renderPList();renderPEditor()}
$("bNewP").onclick=async()=>{if(pDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;S.pSel=null;S.pDraft={id:0,nominativo:"",codice_fiscale:"",codice_project:"",note:"",attivo:1};pDirty=false;renderPList();renderPEditor();$("p_nominativo")?.focus()};
function renderPEditor(){
  const p=S.pDraft;if(!p){$("pEditor").innerHTML=`<div class="empty">Seleziona un dipendente.</div>`;return}
  const ass=[...S.assunzioni.values()].filter(a=>a.dipendenteId===p.id&&p.id).map(a=>({a,c:S.cantieri.get(a.cantiereId)})).filter(x=>x.c);
  $("pEditor").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">${p.id?esc(p.nominativo):"Nuovo dipendente"}</h2><div class="actions">${p.id?`${btnStorico("dipendenti",p.id)}${btnDuplica("dipendente",p.id)}<button class="btn danger" id="bDelP">Elimina</button>`:""}</div></div>
    <form id="pForm" class="frm">
      <label for="p_nominativo">Cognome e nome *<input id="p_nominativo" data-pf="nominativo" required value="${esc(p.nominativo)}"></label>
      <label for="p_cf">Codice fiscale<input id="p_cf" data-pf="codice_fiscale" maxlength="16" style="text-transform:uppercase" value="${esc(p.codice_fiscale)}"></label>
      <label for="p_proj">Codice project (codice di costo per le paghe)<input id="p_proj" data-pf="codice_project" maxlength="20" style="text-transform:uppercase" value="${esc(p.codice_project||"")}" placeholder="es. 01091"></label>
      <label class="wide" for="p_note">Note<textarea id="p_note" data-pf="note">${esc(p.note)}</textarea></label>
      <label class="chk wide"><input type="checkbox" data-pf="attivo" ${p.attivo?"checked":""}> Dipendente attivo</label>
      <p class="note wide" style="margin:0">Il nome è quello usato in tutti i cantieri e nei giustificativi: se lo correggi qui, si aggiorna ovunque.</p>
      <div class="actions wide"><button class="btn primary" type="submit">Salva dipendente</button></div></form></div>
    ${p.id?`<div class="card"><h2>Assunzioni</h2>${ass.length?`<table class="simple"><tr><th>Cliente</th><th>Cantiere</th><th>Periodo</th><th class="num">Ore / 28 gg</th></tr>${ass.map(({a,c})=>`<tr class="click" data-cid="${c.id}"><td>${esc(c.cliente)}</td><td>${esc(c.cantiere)}</td><td>${esc(itDate(a.inizio))} – ${esc(itDate(a.fine)||"…")}</td><td class="num">${fmt(sum(a.ore||[]))}</td></tr>`).join("")}</table>`:`<p class="note">Nessuna assunzione.</p>`}</div>`:""}`;
}
$("pEditor").addEventListener("input",e=>{const f=e.target.dataset.pf;if(!f)return;S.pDraft[f]=f==="attivo"?(e.target.checked?1:0):e.target.value;pDirty=true});
$("pEditor").addEventListener("submit",async e=>{e.preventDefault();try{const r=await api("dipendente_salva",S.pDraft);pDirty=false;toast("Dipendente salvato");await caricaDati();apriDip(r.id)}catch(err){toast(err.message,6000)}});
$("pEditor").addEventListener("click",async e=>{
  const row=e.target.closest("tr[data-cid]");if(row){showView("cantieri");openCantiere(+row.dataset.cid);return}
  if(e.target.id==="bDelP"){if(!(await ask(`Eliminare ${S.pDraft.nominativo}?`,"Elimina")))return;
    try{await api("dipendente_elimina",{id:S.pDraft.id});S.pDraft=null;S.pSel=null;renderPEditor();toast("Dipendente eliminato");await caricaDati()}catch(err){toast(err.message,6000)}}
});

/* ================= Budget materiali e attrezzature (admin) ================= */
function budScrivendo(){const a=document.activeElement;return !!(a&&$("budWrap").contains(a)&&a.tagName==="INPUT")}
function opzioniCantieriBudget(){
  const sel=$("bCant"),cur=sel.value;let h=`<option value="">— scegli il cantiere —</option>`,cli=null;
  for(const c of ordinaCantieri()){if(c.cliente!==cli){if(cli!==null)h+=`</optgroup>`;cli=c.cliente;h+=`<optgroup label="${esc(cli)}">`}
    h+=`<option value="${c.id}">${esc(c.cantiere)}${c.codiceProject?" ("+esc(c.codiceProject)+")":""}</option>`}
  sel.innerHTML=h+(cli!==null?`</optgroup>`:"");sel.value=cur;
}
async function apriBudget(){
  if(!$("bAnno").value)$("bAnno").value=S.year;
  opzioniCantieriBudget();
  const cid=+$("bCant").value,y=+$("bAnno").value;
  if(!cid){$("budWrap").innerHTML=`<div class="empty">Scegli un cantiere per vedere e inserire il budget di materiali e attrezzature.</div>`;return}
  try{S.budget=(await api("budget",undefined,`&cantiere=${cid}&anno=${y}`)).budget;const ids=new Set(S.budget.map(b=>b.id));S.budSel=new Set([...(S.budSel||[])].filter(x=>ids.has(x)));renderBudget()}catch(err){toast(err.message)}
}
$("bCant").addEventListener("change",apriBudget);$("bAnno").addEventListener("change",apriBudget);
function renderBudget(){
  const cid=+$("bCant").value,y=+$("bAnno").value,c=S.cantieri.get(cid);
  const usati=new Set(S.budget.map(b=>b.articoloId));
  const disp=S.articoli.filter(a=>a.attivo&&!usati.has(a.id));
  const tot=new Array(12).fill(0);S.budget.forEach(b=>b.mesi.forEach((v,i)=>tot[i]+=v));
  const eur=v=>v?nf.format(v):"";
  let h=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">${esc(c.cliente)} · ${esc(c.cantiere)} · ${y}</h2><span class="note">Importi in euro. Scrivi i 12 mesi oppure solo il totale annuo: verrà diviso in parti uguali sui mesi.</span></div>
   <div style="overflow:auto"><table class="simple bud"><tr><th><input type="checkbox" id="bSelAll" aria-label="Seleziona tutte" data-libero="1" ${S.budget.length&&S.budget.every(b=>S.budSel.has(b.id))?"checked":""}></th><th>Articolo</th>${MESI3.map(m=>`<th class="num">${m}</th>`).join("")}<th class="num">Totale anno</th><th></th></tr>`;
  for(const b of S.budget){
    h+=`<tr data-bid="${b.id}"><td><input type="checkbox" data-bsel="${b.id}" data-libero="1" ${S.budSel.has(b.id)?"checked":""} aria-label="Seleziona ${esc(b.codice)}"></td><td><b>${esc(b.codice)}</b> ${esc(b.descrizione)}<br><span class="note">${esc(CATEGORIE[b.categoria]||"")}${b.um?" · "+esc(b.um):""}</span></td>
      ${b.mesi.map((v,i)=>`<td><input class="bin" data-m="${i}" inputmode="decimal" aria-label="${esc(b.codice)} ${MESI3[i]}" value="${esc(fmtIn(v))}"></td>`).join("")}
      <td><input class="bin tot" data-m="tot" inputmode="decimal" aria-label="${esc(b.codice)} totale" value="${esc(fmtIn(r2(sum(b.mesi))))}"></td>
      <td><button class="btn small danger" data-bdel="${b.id}">Elimina</button></td></tr>`;
  }
  h+=`<tr class="btot"><td></td><td><b>Totale cantiere</b></td>${tot.map(v=>`<td class="num"><b>${eur(r2(v))}</b></td>`).join("")}<td class="num"><b>${eur(r2(sum(tot)))}</b></td><td></td></tr></table></div>
   <div class="actions" style="margin-top:12px">${disp.length?`<select id="bArt" aria-label="Articolo da aggiungere">${disp.map(a=>`<option value="${a.id}">${esc(a.codice)} · ${esc(a.descrizione)}</option>`).join("")}</select><button class="btn primary" id="bAddArt">+ Aggiungi articolo</button>`:`<span class="note">${S.articoli.length?"Tutti gli articoli attivi sono già nel budget.":"Nessun articolo: crealo in Anagrafiche → Articoli."}</span>`}</div></div>`;
  $("budWrap").innerHTML=h;
  $("bDup").disabled=!S.budSel.size;$("bDup").textContent=S.budSel.size?`Duplica ${S.budSel.size} ${S.budSel.size===1?"riga":"righe"} su altri cantieri…`:"Duplica le righe selezionate…";
}
$("budWrap").addEventListener("change",async e=>{
  const t=e.target;
  if(t.id==="bSelAll"){S.budget.forEach(b=>t.checked?S.budSel.add(b.id):S.budSel.delete(b.id));renderBudget();return}
  if(t.dataset.bsel){t.checked?S.budSel.add(+t.dataset.bsel):S.budSel.delete(+t.dataset.bsel);renderBudget();return}
  if(!t.classList.contains("bin"))return;
  const tr=t.closest("tr[data-bid]"),b=S.budget.find(x=>x.id===+tr.dataset.bid);
  const v=parseNum(t.value);if(isNaN(v)||v<0){toast("Importo non valido");renderBudget();return}
  if(t.dataset.m==="tot"){const base=Math.floor(v/12*100)/100;b.mesi=new Array(12).fill(base);b.mesi[11]=r2(v-base*11)}
  else b.mesi[+t.dataset.m]=r2(v);
  try{await api("budget_salva",{id:b.id,cantiereId:b.cantiereId,articoloId:b.articoloId,anno:b.anno,mesi:b.mesi,note:b.note||""});setSync("on","Salvato alle "+oraBreve())}catch(err){toast(err.message)}
  setTimeout(()=>{const a=document.activeElement,key=a&&a.closest&&a.closest("tr[data-bid]")?[a.closest("tr[data-bid]").dataset.bid,a.dataset.m]:null;renderBudget();
    if(key){const el=$("budWrap").querySelector(`tr[data-bid="${key[0]}"] input[data-m="${key[1]}"]`);if(el){el.focus();el.select()}}},0);
});
$("budWrap").addEventListener("click",async e=>{
  if(e.target.id==="bAddArt"){try{await api("budget_salva",{id:0,cantiereId:+$("bCant").value,articoloId:+$("bArt").value,anno:+$("bAnno").value,mesi:new Array(12).fill(0)});await apriBudget()}catch(err){toast(err.message)}}
  const d=e.target.closest("[data-bdel]");if(d){if(!(await ask("Eliminare questa riga di budget?","Elimina")))return;try{await api("budget_elimina",{id:+d.dataset.bdel});await apriBudget()}catch(err){toast(err.message)}}
});
$("budWrap").addEventListener("focusin",e=>{if(e.target.classList.contains("bin"))e.target.select()});
$("bBudXls").onclick=async()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const y=+$("bAnno").value;
  try{
    const L=(await api("budget",undefined,`&cantiere=0&anno=${y}`)).budget;
    const aoa=[[`Budget materiali e attrezzature ${y}`],[],["Cliente","Destinazione","Codice project","Cantiere","Codice articolo","Articolo","Categoria","UM",...MESI3,"Totale"]];
    for(const b of L){const c=S.cantieri.get(b.cantiereId);if(!c)continue;aoa.push([c.cliente,c.destinazione,c.codiceProject,c.cantiere,b.codice,b.descrizione,CATEGORIE[b.categoria]||"",b.um,...b.mesi,r2(sum(b.mesi))])}
    const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Budget "+y);XLSX.writeFile(wb,`Budget_MatAtt_${y}.xlsx`);
  }catch(err){toast(err.message)}
};

/* ================= Tabelle: parametri e tipi di allegato ================= */
/* casella email delle richieste extra: unica, fuori dalle aziende (amministratore generale) */
async function apriPosta(msg){
  let c;try{c=await api("posta_config")}catch(err){$("postaBox").innerHTML=`<p class="over">${esc(err.message)}</p>`;return}
  const pronta=c.attiva&&c.indirizzo&&c.passwordImpostata;
  $("postaBox").innerHTML=`<p class="note">Le mail inoltrate (da Outlook o altro) a questa casella arrivano nella <b>Posta in arrivo</b> della pagina Richieste extra, comune a tutte le aziende. Per ogni mail il programma riconosce cliente e cantiere in ciascuna azienda (${esc((c.aziende||[]).join(", "))}) e <b>suggerisce</b> dove mandarla; scegli l'azienda e si crea la richiesta <b>da controllare</b> nella divisione Facility, con la mail allegata. La casella si crea in hPanel → Email; qui servono indirizzo e password (salvata cifrata). Il controllo avviene quando si apre la pagina delle richieste, al massimo ogni 5 minuti.</p>
    <div class="rcalc" style="margin:8px 0;${pronta?"":"background:#fdecea"}"><b>Stato:</b> ${pronta?"casella attiva":!c.indirizzo?"manca l'indirizzo della casella":!c.passwordImpostata?"manca la password":"casella non attiva"}${c.ultimo?` · ultimo controllo ${esc(itDateTime(c.ultimo))}: ${esc(c.esito)} · mail importate finora: ${c.importate}`:" · nessun controllo ancora eseguito"}</div>
    <form id="postaForm" class="frm" autocomplete="off">
      <label>Indirizzo della casella<input id="poInd" type="email" value="${esc(c.indirizzo)}" placeholder="es. ticket@…" required></label>
      <label>Password ${c.passwordImpostata?`<small class="note">(impostata: lascia vuoto per non cambiarla)</small>`:""}<input id="poPwd" type="password" autocomplete="new-password"></label>
      <label>Server POP3<input id="poSrv" value="${esc(c.server)}"></label><label>Porta<input id="poPorta" inputmode="numeric" value="${c.porta}" style="max-width:100px"></label>
      <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="poAtt" ${c.attiva?"checked":""}> Attiva</label>
      <div class="wide" style="border-top:1px solid var(--line);padding-top:8px"><b>Intelligenza artificiale (facoltativa)</b><p class="note" style="margin:2px 0">Senza chiave il riconoscimento usa le regole (mittente, dominio, nomi dei cantieri). Con una chiave API Anthropic, quando crei la richiesta, l'AI sceglie cliente e cantiere tra quelli dell'azienda scelta e riassume la richiesta; costa pochi centesimi per mail.</p></div>
      <label>Chiave API ${c.aiChiaveImpostata?`<small class="note">(impostata)</small>`:""}<input id="poAiKey" type="password" autocomplete="off" placeholder="${c.aiChiaveImpostata?"lascia vuoto per non cambiarla":"sk-ant-..."}"></label>
      <label>Modello<input id="poAiMod" value="${esc(c.aiModello)}"></label>
      <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="poAiAtt" ${c.aiAttiva?"checked":""}> Usa l'AI</label>
      ${c.aiChiaveImpostata?`<label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="poAiTogli"> Togli la chiave</label>`:""}
      <div class="actions wide" style="justify-content:flex-start"><button class="btn primary" type="submit">Salva</button><button class="btn" type="button" id="poProva">Salva e prova il collegamento</button><button class="btn" type="button" id="poOra">Controlla la posta adesso</button></div>
    </form>
    ${msg?`<p class="rcalc">${esc(msg)}</p>`:""}`;
  const salva=async prova=>{try{const r=await api("posta_config_salva",{indirizzo:$("poInd").value.trim(),password:$("poPwd").value,server:$("poSrv").value.trim(),porta:+$("poPorta").value||995,attiva:$("poAtt").checked,
      aiChiave:$("poAiKey").value.trim(),aiModello:$("poAiMod").value.trim(),aiAttiva:$("poAiAtt").checked,aiTogli:$("poAiTogli")?$("poAiTogli").checked:false,prova});toast("Impostazioni salvate");apriPosta(r.prova)}catch(err){toast(err.message,7000)}};
  $("postaForm").onsubmit=e=>{e.preventDefault();salva(false)};$("poProva").onclick=()=>salva(true);
  $("poOra").onclick=async()=>{try{const r=await api("posta_controlla",{forza:1});apriPosta(r.errore?`Controllo: ${r.errore}`:`Controllo eseguito: ${r.importate} nuove mail in arrivo (da smistare: ${r.daSmistare}).`)}catch(err){toast(err.message,7000)}};
}
function renderTipiAll(){
  $("parEmail").value=(S.parametri&&S.parametri.emailFatturazione)||"";
  $("parMagg").value=fmtIn(S.maggParziale??15);
  const riga=t=>`<tr data-tid="${t.id}"><td><input class="tbin tn" value="${esc(t.nome)}" maxlength="60" aria-label="Nome"></td>
    <td><select class="tam" aria-label="Ambito"><option value="richiesta" ${t.ambito!=="cliente"?"selected":""}>Richiesta extra</option><option value="cliente" ${t.ambito==="cliente"?"selected":""}>Cliente</option></select></td>
    <td><label class="chk tfw" ${t.ambito==="cliente"?"hidden":""}><input type="checkbox" class="tf" ${t.inFatturazione?"checked":""}> in fatturazione</label><label class="chk tcw" ${t.ambito==="cliente"?"":"hidden"}><input type="checkbox" class="tc" ${t.campiContratto?"checked":""}> dati contratto</label></td>
    <td><label class="chk"><input type="checkbox" class="ta" ${t.attivo?"checked":""}> attivo</label></td>
    <td style="text-align:right;white-space:nowrap"><button class="btn small ${t.id?"":"primary"}" data-tsv="${t.id}">${t.id?"Salva":"Aggiungi"}</button>${t.id?` <button class="btn small danger" data-tdl="${t.id}">Elimina</button>`:""}</td></tr>`;
  $("tbTipiAll").innerHTML=`<table class="simple">${(S.tipiAll||[]).map(riga).join("")}${riga({id:0,nome:"",ambito:"richiesta",inFatturazione:1,campiContratto:0,attivo:1})}</table>`;
}
$("tbTipiAll").addEventListener("change",e=>{if(!e.target.classList.contains("tam"))return;const tr=e.target.closest("tr"),c=e.target.value==="cliente";tr.querySelector(".tfw").hidden=c;tr.querySelector(".tcw").hidden=!c});
$("maggForm").addEventListener("submit",async e=>{e.preventDefault();const v=parseImp($("parMagg").value);if(isNaN(v)||v<0||v>100){toast("Indica una percentuale tra 0 e 100");return}
  try{await api("magg_parziale_salva",{valore:v});toast("Maggiorazione salvata: vale per i nuovi contratti");await caricaDati()}catch(err){toast(err.message)}});
$("parForm").addEventListener("submit",async e=>{e.preventDefault();try{await api("parametri_salva",{emailFatturazione:$("parEmail").value.trim()});toast("Parametri salvati");await caricaDati()}catch(err){toast(err.message)}});
$("tbTipiAll").addEventListener("click",async e=>{
  const sv=e.target.closest("[data-tsv]"),dl=e.target.closest("[data-tdl]");
  try{
    if(sv){const tr=sv.closest("tr");await api("tabella_salva",{tabella:"tipi_allegato",id:+sv.dataset.tsv,nome:tr.querySelector(".tn").value.trim(),ambito:tr.querySelector(".tam").value,in_fatturazione:tr.querySelector(".tf").checked?1:0,campi_contratto:tr.querySelector(".tc").checked?1:0,attivo:tr.querySelector(".ta").checked?1:0});toast("Salvato");await caricaDati();renderTipiAll()}
    if(dl){if(!(await ask("Eliminare il tipo di allegato?","Elimina")))return;await api("tabella_elimina",{tabella:"tipi_allegato",id:+dl.dataset.tdl});toast("Eliminato");await caricaDati();renderTipiAll()}
  }catch(err){toast(err.message,6000)}
});

/* ================= Azzera dati di prova (solo admin) ================= */
async function apriAzzera(){
  $("azForm").reset();$("azGruppi").textContent="Conteggio in corso…";
  try{const c=await api("azzera_conteggio");S.azG=c.gruppi;$("azDove").textContent=`· ${c.azienda} · ${c.divisione}`;
    $("azGruppi").innerHTML=c.gruppi.map(g=>{const tot=sum(g.conteggi.map(x=>x[1]));return `<label class="chk" style="flex-direction:row;align-items:flex-start;color:var(--ink);margin:6px 0"><input type="checkbox" data-azg="${g.chiave}" ${tot?"checked":"disabled"}> <span><b>${esc(g.titolo)}</b>: ${esc(g.descrizione)}<br><span class="note">${tot?g.conteggi.filter(x=>x[1]).map(x=>`${x[1]} ${esc(x[0])}`).join(", "):"nessun dato"}</span></span></label>`}).join("")}
  catch(err){$("azGruppi").textContent=err.message}
}
$("azForm").addEventListener("submit",async e=>{
  e.preventDefault();
  if($("azTxt").value.trim()!=="AZZERA"){toast("Per confermare scrivi AZZERA in maiuscolo");return}
  const scelti=[...document.querySelectorAll("[data-azg]:checked")].map(x=>x.dataset.azg);
  if(!scelti.length){toast("Scegli cosa azzerare");return}
  const cosa=scelti.map(k=>(S.azG.find(g=>g.chiave===k)||{}).titolo).join(", ");
  if(!(await ask(`Ultima conferma: cancellare i dati inseriti di ${cosa} in ${$("azDove").textContent.replace(/^· /,"")}? Prima viene fatta una copia completa del database; tabelle di configurazione, parametri e tipi non vengono toccati.`,"Azzera")))return;
  $("azzBtn").disabled=true;
  try{const r=await api("azzera_dati",{conferma:"AZZERA",password:$("azPwd").value,gruppi:scelti});
    const tot=Object.values(r.eliminati).reduce((a,b)=>a+b,0);await ask(`Fatto: ${tot} righe eliminate.\n\nCopia completa del database fatta prima della cancellazione: ${r.backupDb}\nCopia dei dati cancellati: ${r.copia}`,"OK",true);S.selMode=null;await caricaDati();await apriAzzera()}
  catch(err){toast(err.message,6000)}finally{$("azzBtn").disabled=false}
});

/* ================= Tabelle: articoli ================= */
/* ================= Import destinazioni e cantieri (admin) ================= */
const H_DEST=["Nome","Indirizzo","CAP","Città","Provincia","Note"];
const H_CANT=["Codice project","Azienda","Cantiere","Cliente","Destinazione","Tipologia","Tipo servizio","Area","Data inizio","Data fine","Gestione festivi",...Array.from({length:28},(_,i)=>`S${Math.floor(i/7)+1} ${GG[i%7]}`)];
$("bModello").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const D=[H_DEST,...[...S.destinazioni.values()].sort((a,b)=>a.nome.localeCompare(b.nome,"it")).map(d=>[d.nome,d.indirizzo,d.cap,d.citta,d.provincia,d.note])];
  const K=[H_CANT,...ordinaCantieri().map(c=>[c.codiceProject,c.azienda,c.cantiere,c.cliente,c.destinazione,TIPOLOGIE[c.tipologia],c.servizio,c.area,itDate(c.inizio),itDate(c.fine),c.gestione,...oreCorrenti(c)])];
  const wb=XLSX.utils.book_new(),w1=XLSX.utils.aoa_to_sheet(D),w2=XLSX.utils.aoa_to_sheet(K);
  w1["!cols"]=[{wch:36},{wch:30},{wch:7},{wch:20},{wch:6},{wch:30}];w2["!cols"]=[{wch:14},{wch:36},{wch:24},{wch:30},{wch:16},{wch:14},{wch:12},{wch:11},{wch:11},{wch:24},...Array(28).fill({wch:6})];
  XLSX.utils.book_append_sheet(wb,w1,"Destinazioni");XLSX.utils.book_append_sheet(wb,w2,"Cantieri");
  XLSX.writeFile(wb,"Modello_destinazioni_cantieri.xlsx");
};
let IMP2=null;
const hnorm=s=>String(s??"").toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g,"").replace(/[^a-z0-9]/g,"");
function righeFoglio(sh){
  const rows=XLSX.utils.sheet_to_json(sh,{header:1,raw:true,defval:null});if(!rows.length)return {head:{},rows:[]};
  const head={};rows[0].forEach((h,i)=>{if(h!=null)head[hnorm(h)]=i});return {head,rows:rows.slice(1).filter(r=>r&&r.some(v=>v!==null&&v!==""))};
}
async function leggiAnagrafiche(file){
  if(typeof XLSX==="undefined")throw new Error("Libreria Excel non ancora caricata: riprova tra un attimo.");
  const wb=XLSX.read(await file.arrayBuffer(),{type:"array"});
  const sD=wb.Sheets["Destinazioni"],sK=wb.Sheets["Cantieri"];
  if(!sD&&!sK)throw new Error("Il file deve avere un foglio \"Destinazioni\" e/o un foglio \"Cantieri\" (usa il modello).");
  const val=(r,h,k)=>{const i=h[hnorm(k)];return i===undefined||r[i]==null?"":String(r[i]).trim()};
  const out={destinazioni:[],cantieri:[],nome:file.name,warn:[]};
  if(sD){const {head,rows}=righeFoglio(sD);if(head.nome===undefined)out.warn.push("Foglio Destinazioni: manca la colonna Nome.");
    else rows.forEach(r=>out.destinazioni.push({nome:val(r,head,"Nome"),indirizzo:val(r,head,"Indirizzo"),cap:val(r,head,"CAP"),citta:val(r,head,"Città"),provincia:val(r,head,"Provincia"),note:val(r,head,"Note")}))}
  if(sK){const {head,rows}=righeFoglio(sK);
    if(head.cantiere===undefined||head.cliente===undefined)out.warn.push("Foglio Cantieri: servono almeno le colonne Cantiere e Cliente.");
    else{const oreCols=H_CANT.slice(10).map(h=>head[hnorm(h)]),haOre=oreCols.every(i=>i!==undefined);
      if(!haOre&&oreCols.some(i=>i!==undefined))out.warn.push("Foglio Cantieri: le colonne delle ore sono incomplete, le ore non verranno importate.");
      rows.forEach((r,i)=>{
        const k={codiceProject:val(r,head,"Codice project"),cantiere:val(r,head,"Cantiere"),cliente:val(r,head,"Cliente"),destinazione:val(r,head,"Destinazione"),tipologia:val(r,head,"Tipologia"),
          servizio:val(r,head,"Tipo servizio"),area:val(r,head,"Area"),azienda:val(r,head,"Azienda"),inizio:cellDate(r[head[hnorm("Data inizio")]]),fine:cellDate(r[head[hnorm("Data fine")]]),gestione:val(r,head,"Gestione festivi")};
        if(haOre){const ore=oreCols.map(c=>{const v=r[c];const n=typeof v==="number"?v:parseNum(v);return isNaN(n)?0:n});if(ore.some(v=>v<0||v>24))out.warn.push(`Cantieri riga ${i+2}: ore fuori dal range 0-24.`);else k.ore=ore}
        out.cantieri.push(k)})}}
  return out;
}
function renderImport2(){
  const el=$("impPreview2");if(!IMP2){el.innerHTML="";return}
  const nuoviC=IMP2.cantieri.filter(k=>!(k.codiceProject&&[...S.cantieri.values()].some(c=>c.codiceProject===k.codiceProject))&&![...S.cantieri.values()].some(c=>norm(c.cantiere)===norm(k.cantiere)&&norm(c.cliente)===norm(k.cliente))).length;
  el.innerHTML=`<h3 style="margin:18px 0 8px">${esc(IMP2.nome)}</h3><p>${IMP2.destinazioni.length} destinazioni · ${IMP2.cantieri.length} cantieri (di cui circa ${nuoviC} nuovi e ${IMP2.cantieri.length-nuoviC} da aggiornare).</p>
    ${IMP2.warn.length?`<div class="banner" style="margin:0 0 12px">${IMP2.warn.map(esc).join("<br>")}</div>`:""}
    <div class="actions"><button class="btn primary" id="bImp2">Importa</button></div>`;
}
async function onFile2(f){if(!f)return;try{IMP2=await leggiAnagrafiche(f);renderImport2()}catch(err){IMP2=null;renderImport2();toast(err.message||"File non leggibile",6000)}}
$("fileIn2").addEventListener("change",e=>onFile2(e.target.files[0]));
const drop2=$("drop2");
drop2.addEventListener("dragover",e=>{e.preventDefault();drop2.classList.add("over")});
drop2.addEventListener("dragleave",()=>drop2.classList.remove("over"));
drop2.addEventListener("drop",e=>{e.preventDefault();drop2.classList.remove("over");onFile2(e.dataTransfer.files[0])});
$("impPreview2").addEventListener("click",async e=>{
  if(e.target.id!=="bImp2")return;e.target.disabled=true;
  try{const r=await api("importa_anagrafiche",{destinazioni:IMP2.destinazioni,cantieri:IMP2.cantieri}),c=r.conteggi;
    toast(`Import completato: destinazioni ${c.destNuove} nuove e ${c.destAgg} aggiornate · cantieri ${c.cantNuovi} nuovi e ${c.cantAgg} aggiornati${c.clientiNuovi?` · ${c.clientiNuovi} clienti nuovi`:""}`,7000);
    if(r.avvisi.length)banner(r.avvisi.join(" · "));IMP2=null;renderImport2();$("fileIn2").value="";await caricaDati()}
  catch(err){toast(err.message,6000);e.target.disabled=false}
});

/* ================= Extra: costanti e utilità ================= */
const STATI_RAP={in_corso:"In corso",eseguito:"Lavoro eseguito",fatturabile:"Fatturabile",fatturato:"Fatturato"};
const RAP_BLOCCATI=["fatturabile","fatturato"];
const CAT_RIC={preventivo:"A preventivo",consuntivo:"A consuntivo"};
const eur=v=>v===null||v===undefined||v===""?"":nf.format(v)+" €";
const ore=v=>v===null||v===undefined||v===""?"":nfC.format(v)+" h";
const dimF=b=>b>1048576?(b/1048576).toFixed(1).replace(".",",")+" MB":Math.max(1,Math.round(b/1024))+" KB";
const urlAll=id=>`api.php?a=allegato&id=${id}`;
async function caricaFile(tipo,ref,files,tipoAllegato,extra){
  if(!files||!files.length)return 0;
  const fd=new FormData();fd.append("tipo",tipo);fd.append("ref",ref);if(tipoAllegato)fd.append("tipoAllegato",tipoAllegato);for(const [k,v] of Object.entries(extra||{}))fd.append(k,v);for(const f of files)fd.append("file[]",f);
  const r=await fetch("api.php?a=allegato_carica",{method:"POST",credentials:"same-origin",headers:{"X-CSRF-Token":S.csrf},body:fd});
  let d={};try{d=await r.json()}catch(e){}
  if(r.status===401){mostraLogin();throw new Error("Sessione scaduta.")}
  if(!r.ok)throw new Error(d.errore||("Errore "+r.status));
  return d.caricati;
}
function listaAllegati(L,puoEliminare,classifica){
  if(!L.length)return `<p class="note">Nessun allegato.</p>`;
  const tipo=a=>classifica?`<select data-aclass="${a.id}" aria-label="Tipo di allegato"><option value="0">— da classificare —</option>${(S.tipiAll||[]).filter(t=>t.ambito!=="cliente"&&(t.attivo||t.id===a.tipoAllegatoId)).map(t=>`<option value="${t.id}" ${t.id===a.tipoAllegatoId?"selected":""}>${esc(t.nome)}</option>`).join("")}</select>`
    :(a.tipoAllegato?`<span class="pill tip">${esc(a.tipoAllegato)}</span>`:"");
  return `<div class="att">${L.map(a=>`<div class="row"><span>${classifica?"":tipo(a)}<a href="${urlAll(a.id)}" target="_blank" rel="noopener">${esc(a.nome)}</a> <span class="note">· ${dimF(a.dimensione)} · ${esc(a.caricatoDa)} ${esc(itDateTime(a.caricato))}</span></span><span class="actions">${classifica?tipo(a):""}${puoEliminare?`<button class="btn small danger" data-adel="${a.id}" type="button">Elimina</button>`:""}</span></div>`).join("")}</div>`;
}
function anniSelect(sel,anni){const cur=sel.value||String(S.year);const L=[...new Set([...anni,S.year,S.year-1,S.year+1])].sort((a,b)=>b-a);sel.innerHTML=`<option value="">Tutti</option>`+L.map(y=>`<option value="${y}">${y}</option>`).join("");sel.value=L.includes(+cur)||cur===""?cur:String(S.year)}
function clientiSelect(sel,L){const cur=sel.value;const M=new Map(L.map(x=>[String(x.clienteId),x.cliente]));sel.innerHTML=`<option value="">Tutti i clienti</option>`+[...M].sort((a,b)=>a[1].localeCompare(b[1],"it")).map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join("");sel.value=M.has(cur)?cur:""}

/* ================= Previsto: selezione celle dei cantieri extra ================= */
function selezionaCella(sk,shift){
  const sel=S.selMode;if(!sel)return;
  if(shift&&sel.last&&sel.last.split("|")[0]===sk.split("|")[0]){
    const [r,a]=sel.last.split("|"),b=+sk.split("|")[1];for(let g=Math.min(+a,b);g<=Math.max(+a,b);g++)sel.set.add(`${r}|${g}`);
  }else sel.set.has(sk)?sel.set.delete(sk):sel.set.add(sk);
  sel.last=sk;renderPrevisto();aggiornaSelBar();
}
function oreSelezionate(){
  const sel=S.selMode;if(!sel)return 0;const b=S.lastView&&S.lastView.R.blocks.find(x=>x.id===sel.cid);if(!b)return 0;
  let h=0;for(const sk of sel.set){const [r,g]=sk.split("|");const row=b.righe.find(x=>x.key===r);if(row)h+=row.v[+g-1]||0}return h;
}
/* porta il cantiere in selezione subito sotto l'intestazione del calendario */
function portaInVista(cid){
  const w=$("calWrap"),tr=w.querySelector(`tr.bh[data-id="${cid}"]`),th=w.querySelector("thead");if(!tr)return;
  w.scrollTop=Math.max(0,tr.offsetTop-(th?th.offsetHeight:0)-2);
}
function aggiornaSelBar(){
  const bar=$("selBar");if(!S.selMode){bar.hidden=true;return}
  const c=S.cantieri.get(S.selMode.cid),n=S.selMode.set.size;
  bar.hidden=false;
  $("selInfo").innerHTML=`<b>${esc(c?c.cantiere:"")}</b> · ${n} ${n===1?"giorno selezionato":"giorni selezionati"} · ${nf.format(oreSelezionate())} h <span style="opacity:.7">(clic sulle celle, Maiusc+clic per un intervallo)</span>`;
  $("selLink").disabled=!n;$("selUnlink").disabled=!n;
}
$("selEnd").onclick=()=>{S.selMode=null;aggiornaSelBar();renderPrevisto()};
$("selAll").onclick=()=>{const b=S.lastView.R.blocks.find(x=>x.id===S.selMode.cid);if(!b)return;
  for(const r of b.righe)r.v.forEach((v,k)=>{if(v>0&&!S.mese.coll.get(`${b.id}|${r.key}|${k+1}`))S.selMode.set.add(`${r.key}|${k+1}`)});renderPrevisto();aggiornaSelBar()};
$("selUnlink").onclick=async()=>{
  const sel=S.selMode,celle=[...sel.set].map(x=>{const [riga,g]=x.split("|");return {riga,giorno:+g}}).filter(c=>S.mese.coll.get(`${sel.cid}|${c.riga}|${c.giorno}`));
  if(!celle.length){toast("Nessuno dei giorni selezionati è collegato a una richiesta.");return}
  if(!(await ask(`Scollegare ${celle.length} ${celle.length===1?"giorno":"giorni"} dalla richiesta? Le ore restano nel calendario.`,"Scollega")))return;
  try{await api("celle_scollega",{cantiereId:sel.cid,anno:S.year,mese:S.month,celle});sel.set.clear();toast("Ore scollegate");await caricaMese();aggiornaSelBar()}catch(err){toast(err.message,6000)}
};
/* una richiesta vale per il cantiere se lo indica, oppure (senza cantiere) se è dello stesso cliente, cliente di fatturazione o destinazione */
function richiestaPerCantiere(q,c){return q.cantiereId?q.cantiereId===c.id:(q.clienteId===c.clienteId||(c.clienteFattId&&q.clienteId===c.clienteFattId)||(!!q.clienteFattId&&q.clienteFattId===(c.clienteFattId||c.clienteId))||(!!q.destinazioneId&&q.destinazioneId===c.destinazioneId))}
$("selLink").onclick=async()=>{
  const sel=S.selMode,c=S.cantieri.get(sel.cid);
  try{const [q,r,sg]=await Promise.all([api("richieste"),api("rapportini"),puoV("segnalazioni")?api("segnalazioni"):Promise.resolve({segnalazioni:[]})]);S.richieste=q.richieste;S.rapportini=r.rapportini;S.lkSegn=sg.segnalazioni}catch(err){toast(err.message);return}
  const L=S.richieste.filter(q=>q.stato==="aperta"&&richiestaPerCantiere(q,c));
  L.sort((a,b)=>(a.cantiereId===c.id?0:1)-(b.cantiereId===c.id?0:1)||b.anno-a.anno||b.id-a.id);
  // segnalazioni da risolvere dello stesso cantiere (o, senza cantiere, dello stesso cliente o destinazione), non a carico del cliente
  const G=(S.lkSegn||[]).filter(g=>!["chiusa","annullata"].includes(g.stato)&&!g.richiestaId&&(g.cantiereId===c.id||g.clienteId===c.clienteId||(!!c.clienteFattId&&g.clienteId===c.clienteFattId)||(!!g.destinazioneId&&g.destinazioneId===c.destinazioneId)));
  G.sort((a,b)=>(a.cantiereId===c.id?0:1)-(b.cantiereId===c.id?0:1)||b.id-a.id);
  if(!L.length&&!G.length){toast(`Nessuna richiesta extra aperta né segnalazione da risolvere per ${c.cliente}${c?" · "+c.cantiere:""}. ${puoExtra()?"Creala nella pagina Extra.":"Chiedi all'amministratore o al direttore di crearla."}`,7000);return}
  S.lkL=L;S.lkG=G;
  document.querySelector(`input[name=lkCosa][value=${L.length?"richiesta":"segnalazione"}]`).checked=true;
  document.querySelector("input[name=lkCosa][value=segnalazione]").disabled=!G.length;document.querySelector("input[name=lkCosa][value=richiesta]").disabled=!L.length;
  $("lkInfo").textContent=`${c.cliente} · ${c.cantiere} · ${sel.set.size} ${sel.set.size===1?"giorno":"giorni"} · ${nf.format(oreSelezionate())} h. Se un giorno era già collegato altrove, viene spostato.`;
  $("lkFile").value="";$("lkNote").value="";$("lkDone").checked=false;$("lkChius").value="";
  lkRiempi();$("lkDlg").showModal();
};
const lkSegn=()=>document.querySelector("input[name=lkCosa]:checked")?.value==="segnalazione";
function lkRiempi(){
  const sg=lkSegn();
  $("lkTit").textContent=sg?"Collega ore a una segnalazione":"Collega ore a una richiesta extra";$("lkReqLbl").textContent=sg?"Segnalazione":"Richiesta extra";
  $("lkReq").innerHTML=(sg?S.lkG:S.lkL).map(q=>`<option value="${q.id}">${esc(q.numero)} · ${esc(q.oggetto)}</option>`).join("");
  aggiornaRapportiniDlg();
}
document.querySelectorAll("input[name=lkCosa]").forEach(r=>r.addEventListener("change",lkRiempi));
function aggiornaRapportiniDlg(){
  const qid=+$("lkReq").value,cid=S.selMode.cid;
  if(lkSegn()){
    const g=(S.lkG||[]).find(x=>x.id===qid);
    $("lkReqInfo").innerHTML=g?`${esc(g.tipo||"Segnalazione")} · priorità ${esc(g.priorita)} · ${esc(STATI_SEGN[g.stato]||g.stato)} · ore già collegate ${esc(ore(g.ore)||"0 h")}. Le ore di una segnalazione sono un costo interno e non vanno in fatturazione.`:"";
    $("lkChius").value="";$("lkRap").innerHTML=`<option value="0">Nuovo rapportino</option>`;
    if(g)api("segnalazione",undefined,"&id="+g.id).then(d=>{if(+$("lkReq").value!==g.id||!lkSegn())return;S.lkRapS=d.segnalazione.rapportini.filter(r=>!r.fatturabile&&r.cantiereId===cid);
      $("lkRap").innerHTML=`<option value="0">Nuovo rapportino</option>`+S.lkRapS.map(r=>`<option value="${r.id}">Rapportino ${r.id} · ${esc(STATI_RAP[r.stato])} · ${esc(ore(r.ore)||"0 h")} · ${r.allegati.length} PDF</option>`).join("")}).catch(()=>{});
    return;
  }
  const q=S.richieste.find(x=>x.id===qid);
  $("lkReqInfo").innerHTML=q?`${esc(CAT_RIC[q.categoria])}${q.importo!=null?" · importo "+esc(eur(q.importo)):""}${q.budgetOre!=null?" · budget "+esc(ore(q.budgetOre)):""} · ore già collegate ${esc(ore(q.oreCollegate)||"0 h")}`:"";
  const R=S.rapportini.filter(r=>r.richiestaId===qid&&r.cantiereId===cid&&r.stato!=="fatturato");
  $("lkChius").value="";
  $("lkRap").innerHTML=`<option value="0">Nuovo rapportino</option>`+R.map(r=>`<option value="${r.id}">Rapportino ${r.id} · ${esc(STATI_RAP[r.stato])} · ${esc(ore(r.ore)||"0 h")} · ${r.allegati.length} PDF</option>`).join("");
}
$("lkReq").addEventListener("change",aggiornaRapportiniDlg);
$("lkRap").addEventListener("change",()=>{const r=(lkSegn()?S.lkRapS||[]:S.rapportini).find(x=>x.id===+$("lkRap").value);$("lkChius").value=r&&r.dataChiusura||""});
$("lkNo").onclick=()=>$("lkDlg").close();
$("lkForm").addEventListener("submit",async e=>{
  e.preventDefault();
  const sel=S.selMode,files=$("lkFile").files,rid0=+$("lkRap").value,esistente=(lkSegn()?S.lkRapS||[]:S.rapportini).find(r=>r.id===rid0);
  if($("lkDone").checked&&!files.length&&!(esistente&&esistente.allegati.length)){toast("Per segnare il lavoro eseguito carica almeno un PDF del rapportino.");return}
  $("lkOk").disabled=true;
  try{
    const celle=[...sel.set].map(x=>{const [riga,g]=x.split("|");return {riga,giorno:+g}});
    const r=await api("rapportino_salva",{cantiereId:sel.cid,anno:S.year,mese:S.month,richiestaId:lkSegn()?0:+$("lkReq").value,segnalazioneId:lkSegn()?+$("lkReq").value:0,rapportinoId:rid0,celle,note:$("lkNote").value.trim(),dataChiusura:$("lkChius").value});
    if(files.length)await caricaFile("rapportino",r.id,files);
    if($("lkDone").checked&&(!esistente||esistente.stato==="in_corso"))await api("rapportino_stato",{id:r.id,stato:"eseguito"});
    $("lkDlg").close();sel.set.clear();toast(`Ore collegate al rapportino ${r.id}`+(files.length?` · ${files.length} PDF caricati`:""));await caricaMese();aggiornaSelBar();
  }catch(err){toast(err.message,6000)}
  finally{$("lkOk").disabled=false}
});

/* ================= Richieste extra ================= */
const STATO_RIC=s=>s==="da_controllare"?"Da controllare":s==="aperta"?"Aperta":"Chiusa";
async function apriRichieste(daPosta){
  try{const [q,r]=await Promise.all([api("richieste"),api("rapportini")]);S.richieste=q.richieste;S.rapportini=r.rapportini}catch(err){toast(err.message);return}
  // richieste arrivate per email: controllo della casella in background (al massimo ogni 5 minuti)
  if(!daPosta)api("posta_controlla",{}).then(r=>{if(r&&r.importate)toast(`${r.importate} ${r.importate===1?"nuova mail arrivata":"nuove mail arrivate"} nella posta in arrivo: scegli l'azienda`,7000);caricaPostaArrivo()}).catch(()=>caricaPostaArrivo());
  anniSelect($("qAnno"),S.richieste.map(q=>q.anno));clientiSelect($("qCli"),S.richieste);
  if(S.qDet&&S.qDet.id){const n=S.richieste.find(x=>x.id===S.qDet.id);if(n&&!(S.rend&&S.rend.dirty))S.qDet=clone(n)}
  if(S.qDet)renderRichiesta();else renderRichieste();
}
/* posta in arrivo: mail della casella unica da smistare nell'azienda scelta */
async function caricaPostaArrivo(apri){
  try{S.posta=await api("posta_arrivo",undefined,S.postaTutte?"&tutte=1":"")}catch(err){S.posta=null}
  const n=S.posta?S.posta.mail.filter(m=>m.stato==="da_smistare").length:0;
  $("qPostaBtn").textContent=n?`Posta in arrivo (${n})`:"Posta in arrivo";$("qPostaBtn").classList.toggle("primary",!!n);
  if(apri)S.postaAperta=true;
  renderPostaArrivo();
}
function renderPostaArrivo(){
  const box=$("qPosta"),P=S.posta;
  const nDa=P?P.mail.filter(m=>m.stato==="da_smistare").length:0;
  if(!P||S.qDet||(!S.postaAperta&&!nDa)){box.hidden=true;return}
  box.hidden=false;
  if(!S.postaAperta){   // ridotta: una riga con il numero di mail e il pulsante per aprirla
    box.innerHTML=`<div style="display:flex;align-items:center;gap:10px;padding:6px 12px;border:1px solid var(--line);border-radius:10px;background:#fff8e6"><b>✉ Posta in arrivo</b><span>${nDa} ${nDa===1?"mail da smistare":"mail da smistare"}</span><button class="btn small primary" id="pmApri" style="margin-left:auto">Espandi</button></div>`;
    return}
  const az=P.aziende,nomeAz=id=>(az.find(a=>a.id===id)||{}).nome||"";
  const riga=m=>{
    const sug=m.perAzienda.map((x,i)=>({...x,id:m.perAziendaId[i]}));
    const def=m.suggerita&&az.some(a=>a.id===m.suggerita)?m.suggerita:(az.some(a=>a.id===P.aziendaCorrente)?P.aziendaCorrente:(az[0]||{}).id);
    const ric=sug.map(x=>`<div style="font-size:12.5px;${x.id===m.suggerita?"font-weight:600":""}">${x.id===m.suggerita?"★ ":""}${esc(x.azienda)}: ${x.cliente?esc(x.cliente):`<span class="note">cliente non riconosciuto</span>`}${x.cantiere?" · "+esc(x.cantiere):""}</div>`).join("");
    const all=m.allegati.map((f,i)=>`<a href="api.php?a=posta_eml&id=${m.id}&n=${i}" class="note" style="margin-right:8px">${f.email?"✉ mail originale":"📎 "+esc(f.nome)}</a>`).join("");
    return `<div class="card" style="margin:0 0 8px;padding:10px 12px" data-pm="${m.id}">
      <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-start">
        <div style="flex:2;min-width:260px"><b>${esc(m.oggetto||"(senza oggetto)")}</b><div class="note">${esc(m.nomeMittente?m.nomeMittente+" <"+m.mittente+">":m.mittente)}${m.inoltrataDa?` · inoltrata da ${esc(m.inoltrataDa)}`:""} · ${esc(itDate(m.data||m.ricevuta.slice(0,10)))}</div>
          <details style="margin-top:4px"><summary class="note" style="cursor:pointer">Testo della mail</summary><pre style="white-space:pre-wrap;font:inherit;font-size:12.5px;max-height:260px;overflow:auto;background:var(--bg2,#f6f7f9);padding:6px;border-radius:6px">${esc(m.testo)}</pre></details>
          <div style="margin-top:4px">${all}</div></div>
        <div style="flex:1.4;min-width:220px"><div class="note" style="margin-bottom:2px">Riconoscimento${m.suggerita?" (★ suggerita)":": nessuna azienda riconosciuta"}</div>${ric}</div>
        <div style="flex:1;min-width:200px">${m.stato==="da_smistare"?(P.puoSmistare?`<label style="font-size:12.5px">Crea<select data-pmcome><option value="richiesta">Richiesta extra (da controllare)</option>${puoM("segnalazioni")?`<option value="segnalazione">Segnalazione</option>`:""}</select></label><label style="font-size:12.5px">nell'azienda<select data-pmaz>${az.map(a=>`<option value="${a.id}" ${a.id===def?"selected":""}>${esc(a.nome)}${a.id===m.suggerita?" ★":""}</option>`).join("")}</select></label>
          <div class="actions" style="justify-content:flex-start;margin-top:6px"><button class="btn primary small" data-pmok>Crea</button><button class="btn small danger" data-pmno>Scarta</button></div>`:`<span class="note">Da smistare</span>`)
          :m.stato==="smistata"?`<span class="note">${m.creataCome==="segnalazione"?`Segnalazione ${esc(m.segnalazione)}`:`Richiesta ${esc(m.richiesta)}`} creata in <b>${esc(m.azienda||"")}</b> da ${esc(m.smistataDa)}</span>`:`<span class="note">Scartata da ${esc(m.smistataDa)}</span>${P.puoSmistare?` <button class="btn small" data-pmrip>Ripristina</button>`:""}`}</div>
      </div></div>`};
  const L=P.mail;
  box.innerHTML=`<div class="cardwide" style="padding:10px 12px;margin-bottom:10px;border:1px solid var(--line);border-radius:10px">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px"><b>Posta in arrivo</b><span class="note">mail inoltrate alla casella, comuni a tutte le aziende: scegli se crearne una richiesta extra o una segnalazione, e in quale azienda (divisione Facility)</span>
      <span class="actions" style="margin-left:auto"><label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" id="pmTutte" ${S.postaTutte?"checked":""}> anche smistate e scartate (60 giorni)</label>${P.puoSmistare?`<button class="btn small" id="pmCtrl">Controlla adesso</button>`:""}<button class="btn small" id="pmChiudi">Riduci</button></span></div>
    ${L.length?L.map(riga).join(""):`<div class="empty" style="padding:10px">Nessuna mail da smistare.</div>`}</div>`;
}
$("qPostaBtn").addEventListener("click",()=>{S.postaAperta=!S.postaAperta;if(S.qDet){S.qDet=null;renderRichieste()}caricaPostaArrivo(S.postaAperta)});
$("qPosta").addEventListener("change",e=>{if(e.target.id==="pmTutte"){S.postaTutte=e.target.checked;caricaPostaArrivo(true)}});
$("qPosta").addEventListener("click",async e=>{
  if(e.target.id==="pmChiudi"){S.postaAperta=false;renderPostaArrivo();return}
  if(e.target.id==="pmApri"){S.postaAperta=true;renderPostaArrivo();return}
  if(e.target.id==="pmCtrl"){try{const r=await api("posta_controlla",{forza:1});toast(r.errore?`Controllo: ${r.errore}`:`${r.importate} nuove mail`,6000)}catch(err){toast(err.message,7000)}caricaPostaArrivo(true);return}
  const c=e.target.closest("[data-pm]");if(!c)return;const id=+c.dataset.pm;
  if(e.target.closest("[data-pmok]")){
    const azId=+c.querySelector("[data-pmaz]").value,nome=c.querySelector("[data-pmaz]").selectedOptions[0].textContent.replace(" ★",""),come=c.querySelector("[data-pmcome]").value;
    e.target.disabled=true;
    try{const r=await api("posta_smista",{id,aziendaId:azId,come});
      if(come==="segnalazione"){toast(`Creata la segnalazione ${r.numero}${azId===S.user.aziendaId?"":" in "+nome}: la trovi in Segnalazioni`,8000);caricaPostaArrivo(true)}
      else if(azId===S.user.aziendaId){toast(`Creata la richiesta ${r.numero}: controllala e conferma`,6000);await apriRichieste(true);const q=S.richieste.find(x=>x.id===r.richiestaId);if(q){S.qDet=clone(q);renderRichiesta()}caricaPostaArrivo()}
      else{toast(`Creata la richiesta ${r.numero} in ${nome}: la trovi tra le richieste "da controllare" di quell'azienda`,8000);caricaPostaArrivo(true)}
    }catch(err){toast(err.message,7000);e.target.disabled=false}return}
  if(e.target.closest("[data-pmno]")){if(!(await ask("Scartare questa mail? Non diventerà una richiesta (potrai ripristinarla dalla vista 'anche smistate e scartate').","Scarta")))return;
    try{await api("posta_scarta",{id});caricaPostaArrivo(true)}catch(err){toast(err.message,7000)}return}
  if(e.target.closest("[data-pmrip]")){try{await api("posta_ripristina",{id});caricaPostaArrivo(true)}catch(err){toast(err.message,7000)}}
});
function richiesteFiltrate(){
  const y=$("qAnno").value,c=$("qCli").value,st=$("qStato").value,t=$("qTxt").value.trim().toLowerCase();
  return S.richieste.filter(q=>(!y||String(q.anno)===y)&&(!c||String(q.clienteId)===c)&&(!st||q.stato===st)&&(!t||`${q.numero} ${q.oggetto} ${q.cantiere} ${q.destinazione} ${q.cliente}`.toLowerCase().includes(t)));
}
function renderRichieste(){
  $("qBar").hidden=false;renderPostaArrivo();
  const L=richiesteFiltrate();
  const tI=sum(L.map(q=>q.importo||0)),tB=sum(L.map(q=>q.budgetOre||0)),tO=sum(L.map(q=>q.oreCollegate));
  $("qWrap").innerHTML=L.length?`<div class="cardwide"><table class="list"><thead><tr><th>N°</th><th>Data</th><th>Cliente</th><th>Destinazione</th><th>Cantiere</th><th>Oggetto</th><th>Servizio</th><th>Categoria</th><th class="num">Importo</th><th class="num">Budget ore</th><th class="num">Ore collegate</th><th>Stato</th><th class="num">Allegati</th></tr></thead><tbody>
    ${L.map(q=>`<tr class="click" data-qid="${q.id}"><td><b>${esc(q.numero)}</b></td><td>${esc(itDate(q.data))}</td><td>${esc(q.cliente)}${q.clienteFatt&&q.clienteFatt!==q.cliente?`<br><span class="note">fatt. ${esc(q.clienteFatt)}</span>`:""}</td><td>${esc(q.destinazione)}</td><td>${esc(q.cantiere)}</td><td>${esc(q.oggetto)}</td><td>${esc(q.servizio)}</td><td>${esc(CAT_RIC[q.categoria])}</td>
      <td class="num">${esc(eur(q.importo))}</td><td class="num">${esc(ore(q.budgetOre))}</td><td class="num${q.budgetOre!=null&&q.oreCollegate>q.budgetOre+0.005?" over":""}">${esc(ore(q.oreCollegate))}</td><td><span class="rs rs-${q.stato}">${STATO_RIC(q.stato)}</span>${q.origine==="email"?` <span class="pill" title="Arrivata per email">✉</span>`:""}</td><td class="num">${q.nAllegati||""}</td></tr>`).join("")}
    </tbody><tfoot><tr><td colspan="8">${L.length} ${L.length===1?"richiesta":"richieste"}</td><td class="num">${esc(eur(tI))}</td><td class="num">${esc(ore(tB))}</td><td class="num">${esc(ore(tO))}</td><td colspan="2"></td></tr></tfoot></table></div>`
    :`<div class="empty">${S.richieste.length?"Nessuna richiesta con i filtri scelti.":"Nessuna richiesta extra. Crea la prima con “+ Nuova richiesta”."}</div>`;
}
["qAnno","qCli","qStato"].forEach(id=>$(id).addEventListener("change",renderRichieste));$("qTxt").addEventListener("input",renderRichieste);
$("qWrap").addEventListener("click",async e=>{const g=e.target.closest("[data-gor]");if(g&&S.qDet&&!e.target.closest("[data-nogo]")){
    if(S.rend&&S.rend.dirty&&!(await ask("La rendicontazione ha modifiche non salvate. Vuoi scartarle?","Scarta")))return;
    S.rend=null;S.rDaQ=S.qDet.id;S.rDet=+g.dataset.gor;showView("rapportini");return}
  const tr=e.target.closest("tr[data-qid]");if(tr&&!S.qDet){S.qDet=clone(S.richieste.find(q=>q.id===+tr.dataset.qid));renderRichiesta()}});
$("qNew").onclick=()=>{S.qDet={id:0,data:iso(Math.floor(Date.now()/DAY)),clienteId:0,destinazioneId:0,cantiereId:0,servizioId:0,oggetto:"",descrizione:"",categoria:"preventivo",importo:null,budgetOre:null,stato:"aperta",allegati:[]};renderRichiesta();$("q_oggetto")?.focus()};
function renderRichiesta(){$("qPosta").hidden=true;
  const q=S.qDet;$("qBar").hidden=true;
  const cli=[...S.clienti.values()].filter(k=>k.attivo||k.id===q.clienteId).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  // cantieri proposti: della destinazione scelta (qualsiasi cliente) oppure del cliente (anche come cliente di fatturazione); senza scelte, tutti
  const cant=ordinaCantieri().filter(c=>c.id===q.cantiereId||(q.destinazioneId?c.destinazioneId===q.destinazioneId:(!q.clienteId||c.clienteId===q.clienteId||c.clienteFattId===q.clienteId))).sort((a,b)=>(a.tipologia==="extra"?0:1)-(b.tipologia==="extra"?0:1)||a.cantiere.localeCompare(b.cantiere,"it"));
  const dest=[...S.destinazioni.values()].sort((a,b)=>a.nome.localeCompare(b.nome,"it"));
  const destCli=new Set(cant.map(c=>c.destinazioneId));
  const rap=(S.rapportini||[]).filter(r=>r.richiestaId===q.id);
  $("qWrap").innerHTML=`<button class="back" id="qBack">← Torna all'elenco richieste</button>
  <div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">${q.id?`Richiesta ${esc(q.numero)}`:"Nuova richiesta extra"} ${q.id?`<span class="rs rs-${q.stato}">${STATO_RIC(q.stato)}</span>`:""}</h2>
    <div class="actions">${q.id?`<button class="btn danger" id="qDel" type="button">Elimina</button>`:""}</div></div>
   ${q.aggiornatoDa?`<p class="note" style="margin-top:0">Ultima modifica di ${esc(q.aggiornatoDa)} il ${esc(itDateTime(q.aggiornato))}</p>`:""}
   ${q.preventivoId?`<p style="margin:0 0 8px">Nasce dal preventivo <a href="#" data-qgopv="${q.preventivoId}"><b>${esc(q.preventivo)}</b> ↗</a></p>`:""}
   ${q.stato==="da_controllare"?`<div class="rcalc" style="margin-bottom:10px;font-size:13px"><b>Arrivata per email${q.emailMittente?" da "+esc(q.emailMittente):""}: da controllare.</b> Verifica cliente, cantiere, oggetto e descrizione ricavati dalla mail (allegata qui sotto), poi premi <b>Conferma</b>.${q.riconoscimento?`<br><span class="note">Riconoscimento: ${esc(q.riconoscimento)}</span>`:""}<div class="actions" style="justify-content:flex-start;margin-top:6px"><button class="btn primary" type="button" id="qConferma">Conferma: richiesta aperta</button></div></div>`:""}
   <form id="qForm" class="frm">
    <label for="q_data">Data richiesta<input type="date" id="q_data" value="${esc(q.data)}" required></label>
    <label for="q_cli">Cliente<select id="q_cli" required><option value="">— scegli —</option>${cli.map(k=>`<option value="${k.id}" ${k.id===q.clienteId?"selected":""}>${esc(k.ragione_sociale)}</option>`).join("")}</select></label>
    ${(()=>{const kc=S.cantieri.get(q.cantiereId);if(kc){const f=kc.clienteFattId||kc.clienteId;q.clienteFattId=f;return `<label>Cliente di fatturazione (listino)<input value="${esc((S.clienti.get(f)||{}).ragione_sociale||"")}" disabled title="È quello del cantiere: si cambia nell'anagrafica del cantiere"><input type="hidden" id="q_clifatt" value="${f}"><small class="note">dal cantiere</small></label>`}
      return `<label for="q_clifatt">Cliente di fatturazione (listino)<select id="q_clifatt"><option value="0">— come il cliente —</option>${[...S.clienti.values()].filter(k=>k.attivo||k.id===q.clienteFattId).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it")).map(k=>`<option value="${k.id}" ${k.id===q.clienteFattId?"selected":""}>${esc(k.ragione_sociale)}</option>`).join("")}</select><small class="note">scegliendo il cantiere si usa il suo</small></label>`})()}
    <label for="q_dest">Destinazione<select id="q_dest"><option value="0">— non indicata —</option>${dest.map(d=>`<option value="${d.id}" ${d.id===q.destinazioneId?"selected":""}>${destCli.has(d.id)?"● ":""}${esc(d.nome)}</option>`).join("")}</select></label>
    <label for="q_cant">Cantiere dove registrare le ore<select id="q_cant"><option value="0">${q.clienteId?"— nessuno: qualsiasi cantiere del cliente —":"— nessuno —"}</option>${cant.map(c=>`<option value="${c.id}" ${c.id===q.cantiereId?"selected":""}>${esc(c.cantiere)}${c.tipologia==="extra"?" (extra)":""}${c.clienteId!==q.clienteId?" · "+esc(c.cliente):""}</option>`).join("")}</select></label>
    <label for="q_serv">Tipo di servizio<select id="q_serv">${opz(S.servizi,q.servizioId,"— non indicato —")}</select></label>
    <label for="q_cat">Categoria<select id="q_cat"><option value="preventivo" ${q.categoria==="preventivo"?"selected":""}>A preventivo</option><option value="consuntivo" ${q.categoria==="consuntivo"?"selected":""}>A consuntivo</option></select></label>
    <label for="q_imp">Importo (€)<input id="q_imp" inputmode="decimal" value="${q.importo!=null?esc(fmtIn(q.importo)):""}"></label>
    <label for="q_ore">Budget ore (facoltativo)<input id="q_ore" inputmode="decimal" value="${q.budgetOre!=null?esc(fmtIn(q.budgetOre)):""}"></label>
    <label for="q_stato">Stato<select id="q_stato">${q.stato==="da_controllare"?`<option value="da_controllare" selected>Da controllare (arrivata per email)</option>`:""}<option value="aperta" ${q.stato==="aperta"?"selected":""}>Aperta</option><option value="chiusa" ${q.stato==="chiusa"?"selected":""}>Chiusa (non si collegano altre ore)</option></select></label>
    <label class="wide" for="q_oggetto">Oggetto<input id="q_oggetto" maxlength="200" required value="${esc(q.oggetto)}"></label>
    <label class="wide" for="q_desc">Descrizione dell'attività<textarea id="q_desc" style="min-height:110px">${esc(q.descrizione)}</textarea></label>
    <div class="actions wide"><button class="btn primary" type="submit">Salva richiesta</button></div>
   </form></div>
  <div class="card" style="max-width:1100px"><h2>Allegati della richiesta</h2>
   ${q.id?`${listaAllegati(q.allegati,true,true)}<div class="actions"><select id="qTipoAll" aria-label="Tipo di allegato"><option value="">Tipo di allegato…</option>${(S.tipiAll||[]).filter(t=>t.attivo&&t.ambito!=="cliente").map(t=>`<option value="${t.id}">${esc(t.nome)}</option>`).join("")}</select><input type="file" id="qFile" accept="application/pdf,image/jpeg,image/png,.pdf,.jpg,.jpeg,.png" multiple aria-label="Allegati richiesta"><button class="btn" id="qUp" type="button">Carica</button></div><p class="note">PDF, JPG o PNG, massimo 20 MB per file. Gli allegati di tipo ${(S.tipiAll||[]).filter(t=>t.inFatturazione&&t.attivo&&t.ambito!=="cliente").map(t=>esc(t.nome)).join(" e ")||"—"} sono mostrati all'amministrazione nel rapportino da fatturare.</p>`
     :`<p class="note">Salva la richiesta, poi potrai caricare la scansione della richiesta del cliente.</p>`}</div>
  ${q.id?`<div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">Rapportini collegati${rap.length?` (${rap.length})`:""} e ore</h2>${q.stato==="aperta"?`<button class="btn" id="qRapMan" type="button" title="Per lavori rendicontati ad articoli o senza ore da collegare">+ Rapportino senza ore</button>`:""}</div>
   <div class="kv"><div><small>Ore collegate</small><b class="${q.budgetOre!=null&&q.oreCollegate>q.budgetOre+0.005?"over":""}">${esc(ore(q.oreCollegate)||"0 h")}</b></div><div><small>Budget ore</small><b>${esc(ore(q.budgetOre)||"—")}</b></div>
   <div><small>Ore residue</small><b>${q.budgetOre!=null?esc(nfC.format(r2(q.budgetOre-q.oreCollegate))+" h"):"—"}</b></div><div><small>Importo</small><b>${esc(eur(q.importo)||"—")}</b></div></div>
   ${rap.length?`<p class="note" style="margin:6px 0">Clicca un rapportino per aprirlo: lì trovi tutti i dettagli, le ore e i documenti.</p><table class="list rapq"><thead><tr><th>Rapportino</th><th>Cantiere</th><th>Periodo</th><th class="num">Ore</th><th>Documenti (PDF)</th><th>Chiusura</th><th>Stato</th><th></th></tr></thead><tbody>${rap.map(r=>`<tr class="click" data-gor="${r.id}"><td><b>${r.id}</b></td><td>${esc(r.cantiere)}</td><td>${r.nCelle?`${esc(itDate(r.dal))}${r.al&&r.al!==r.dal?" – "+esc(itDate(r.al)):""}`:"—"}</td><td class="num">${r.nCelle?esc(ore(r.ore)):`<span class="pill senzaore">senza ore</span>`}</td>
     <td>${r.allegati.length?r.allegati.map(x=>`<a href="${urlAll(x.id)}" target="_blank" rel="noopener" data-nogo="1">📄 ${esc(x.nome)}</a>`).join("<br>"):`<span class="note">nessuno</span>`}</td><td>${esc(itDate(r.dataChiusura)||"—")}</td><td><span class="rs rs-${r.stato}">${STATI_RAP[r.stato]}</span></td><td><button class="btn small" type="button" data-gor="${r.id}">Apri</button></td></tr>`).join("")}</tbody></table>`
     :`<p class="note">Nessuna ora collegata. Le ore si collegano dalla Rilevazione ore, nei cantieri extra, con “Collega ore a richiesta”; per lavori senza ore usa “+ Rapportino senza ore”.</p>`}</div>`:""}
  ${q.id?`<div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">Rendicontazione</h2>${q.totRendiconto!=null?`<span class="note">Totale salvato: <b>${nf.format(q.totRendiconto)} €</b></span>`:""}</div><div id="qRend"></div></div>`:""}`;
  if(q.id){if(S.rend&&S.rend.qid===q.id)renderRendiconto();else{S.rend=null;renderRendiconto();caricaRendiconto(q.id)}}
}
$("qWrap").addEventListener("change",async e=>{
  if(!S.qDet)return;const t=e.target,q=S.qDet;
  if(t.dataset.aclass){try{await api("allegato_classifica",{id:+t.dataset.aclass,tipoAllegatoId:+t.value});toast("Allegato classificato")}catch(err){toast(err.message)}return}
  if(t.id==="q_cli"){leggiFormRichiesta();q.clienteId=+t.value||0;const c=S.cantieri.get(q.cantiereId);if(c&&c.clienteId!==q.clienteId)q.cantiereId=0;renderRichiesta()}
  if(t.id==="q_dest"){leggiFormRichiesta();renderRichiesta()}
  if(t.id==="q_cant"){leggiFormRichiesta();const c=S.cantieri.get(q.cantiereId);
    if(c){if(c.clienteId!==q.clienteId){if(q.clienteId)toast(`Cliente impostato su ${c.cliente}, il cliente del cantiere`,5000);q.clienteId=c.clienteId}
      if(c.destinazioneId&&!q.destinazioneId)q.destinazioneId=c.destinazioneId;q.clienteFattId=c.clienteFattId||c.clienteId;if(c.servizioId&&!q.servizioId)q.servizioId=c.servizioId}
    renderRichiesta()}
});
function leggiFormRichiesta(){const q=S.qDet;if(!$("q_data"))return;
  Object.assign(q,{data:$("q_data").value,destinazioneId:+$("q_dest").value||0,servizioId:+$("q_serv").value||0,categoria:$("q_cat").value,stato:$("q_stato").value,oggetto:$("q_oggetto").value,descrizione:$("q_desc").value,
    importo:$("q_imp").value.trim()===""?null:parseImp($("q_imp").value),budgetOre:$("q_ore").value.trim()===""?null:parseNum($("q_ore").value),cantiereId:+$("q_cant").value||0,clienteFattId:+$("q_clifatt").value||0})}
$("qWrap").addEventListener("submit",async e=>{
  e.preventDefault();leggiFormRichiesta();const q=S.qDet;
  if(!q.clienteId){toast("Scegli il cliente");return}
  if(Number.isNaN(q.importo)||Number.isNaN(q.budgetOre)){toast("Importo o budget ore non validi");return}
  try{const r=await api("richiesta_salva",q);q.id=r.id;await apriRichieste();await caricaRapportiniCache();const n=S.richieste.find(x=>x.id===r.id);
    if(!n){S.qDet=null;renderRichieste();toast("Richiesta salvata, ma non è visibile con i tuoi permessi di area.",7000);return}
    toast("Richiesta salvata");S.qDet=clone(n);if(S.rend&&!S.rend.dirty)S.rend=null;renderRichiesta()}catch(err){toast(err.message,6000)}
});
async function caricaRapportiniCache(){try{S.rapportini=(await api("rapportini")).rapportini}catch(e){}}
$("qWrap").addEventListener("click",async e=>{
  const t=e.target;
  if(t.id==="qConferma"){const sel=$("q_stato");if(sel){if(![...sel.options].some(o=>o.value==="aperta"))return;sel.value="aperta"}$("qForm").requestSubmit();return}
  if(t.id==="qBack"){if(S.rend&&S.rend.dirty&&!(await ask("La rendicontazione ha modifiche non salvate. Vuoi scartarle?","Scarta")))return;S.rend=null;S.qDet=null;renderRichieste();return}
  if(t.id==="qDel"){if(!(await ask(`Eliminare la richiesta ${S.qDet.numero}?`,"Elimina")))return;try{await api("richiesta_elimina",{id:S.qDet.id});S.qDet=null;toast("Richiesta eliminata");await apriRichieste()}catch(err){toast(err.message,6000)}return}
  if(t.id==="qUp"){const f=$("qFile").files;if(!f.length){toast("Scegli prima uno o più file");return}if(!$("qTipoAll").value){toast("Scegli il tipo di allegato (es. Preventivo)");return}t.disabled=true;
    try{await caricaFile("richiesta",S.qDet.id,f,$("qTipoAll").value);toast("Allegato caricato");await apriRichieste();{const n=S.richieste.find(x=>x.id===S.qDet.id);if(n){S.qDet=clone(n);renderRichiesta()}else{S.qDet=null;renderRichieste()}}}catch(err){toast(err.message,6000);t.disabled=false}return}
  const d=t.closest("[data-adel]");if(d){if(!(await ask("Eliminare l'allegato?","Elimina")))return;try{await api("allegato_elimina",{id:+d.dataset.adel});await apriRichieste();{const n=S.richieste.find(x=>x.id===S.qDet.id);if(n){S.qDet=clone(n);renderRichiesta()}else{S.qDet=null;renderRichieste()}}}catch(err){toast(err.message,6000)}}
});
$("qXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const L=richiesteFiltrate();
  const aoa=[["N°","Data","Cliente","Destinazione","Cantiere","Oggetto","Descrizione","Servizio","Categoria","Importo €","Budget ore","Ore collegate","Stato"],
    ...L.map(q=>[q.numero,itDate(q.data),q.cliente,q.destinazione,q.cantiere,q.oggetto,q.descrizione,q.servizio,CAT_RIC[q.categoria],q.importo,q.budgetOre,q.oreCollegate,q.stato])];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Richieste extra");XLSX.writeFile(wb,"Richieste_extra.xlsx");
};

/* ================= Rapportini ================= */
async function apriRapportini(){
  try{const [r,q]=await Promise.all([api("rapportini"),!puoV("richieste")?{richieste:[]}:api("richieste")]);S.rapportini=r.rapportini;S.richieste=q.richieste}catch(err){toast(err.message);return}
  anniSelect($("rAnno"),S.rapportini.map(r=>+String(r.dal||r.creato).slice(0,4)));
  {const cur=$("rChA").value,A=[...new Set(S.rapportini.filter(r=>r.dataChiusura).map(r=>+r.dataChiusura.slice(0,4)))].sort((a,b)=>b-a);
   $("rChA").innerHTML=`<option value="">Tutti</option>`+A.map(y=>`<option value="${y}">${y}</option>`).join("");$("rChA").value=A.includes(+cur)?cur:"";
   if($("rChM").options.length<3)$("rChM").innerHTML+=MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("")}clientiSelect($("rCli"),S.rapportini);
  if(S.rDet){const r=S.rapportini.find(x=>x.id===S.rDet);if(r){renderRapportino(r);return}S.rDet=null}
  renderRapportini();
}
function rapportiniFiltrati(){
  const y=$("rAnno").value,c=$("rCli").value,st=$("rStato").value,t=$("rTxt").value.trim().toLowerCase(),fo=$("rOre").value,ca=$("rChA").value,cm=$("rChM").value;
  return S.rapportini.filter(r=>(!ca||String(r.dataChiusura||"").startsWith(ca))&&(cm===""||(cm==="0"?!r.dataChiusura:!!r.dataChiusura&&+r.dataChiusura.slice(5,7)===+cm))&&(!fo||(fo==="con")===(r.nCelle>0))&&(!y||String(r.dal||r.creato).startsWith(y))&&(!c||String(r.clienteId)===c)&&(!st||r.stato===st)&&(!t||`${r.id} ${r.numero} ${r.oggetto} ${r.cantiere} ${r.numeroFattura} ${r.cliente}`.toLowerCase().includes(t)));
}
function renderRapportini(){
  $("rWrap").previousElementSibling.hidden=false;
  const L=rapportiniFiltrati(),fat=puoFatturabile();
  const nF=S.rapportini.filter(r=>r.stato==="fatturabile").length;
  const tO=sum(L.map(r=>r.ore));
  $("rWrap").innerHTML=L.length?`<div class="cardwide"><table class="list"><thead><tr><th>Rapp.</th><th>Richiesta</th><th>Cliente · cantiere</th><th>Periodo</th><th class="num">Ore rapportino</th><th class="num">Ore richiesta / budget</th><th class="num">Importo preventivo</th><th>PDF</th><th>Chiusura</th><th>Stato</th><th>Fattura</th><th></th></tr></thead><tbody>
    ${L.map(r=>`<tr class="click" data-rid="${r.id}"><td><b>${r.id}</b></td><td><b>${esc(r.numero)}</b> ${esc(r.oggetto)}<br><span class="note">${esc(CAT_RIC[r.categoria])}</span></td><td>${esc(r.cliente)}${r.azienda?` <b class="az">${esc(r.azienda)}</b>`:""}<br><span class="note">${esc(r.cantiere)}${r.destinazione?" · "+esc(r.destinazione):""}</span></td>
      <td>${r.nCelle?`${esc(itDate(r.dal))}${r.al&&r.al!==r.dal?" – "+esc(itDate(r.al)):""}`:`<span class="pill senzaore">senza ore</span><br><span class="note">creato ${esc(itDate(String(r.creato).slice(0,10)))}</span>`}</td><td class="num"><b>${esc(ore(r.ore)||"0 h")}</b></td>
      <td class="num${r.budgetOre!=null&&r.oreRichiesta>r.budgetOre+0.005?" over":""}">${esc(ore(r.oreRichiesta))}${r.budgetOre!=null?" / "+esc(ore(r.budgetOre)):""}</td><td class="num">${esc(eur(r.importo))}</td>
      <td>${r.allegati.map(a=>`<a href="${urlAll(a.id)}" target="_blank" rel="noopener" title="${esc(a.nome)}" data-noopen="1">PDF</a>`).join(" ")||`<span class="note">—</span>`}</td>
      <td>${r.dataChiusura?esc(itDate(r.dataChiusura)):`<span class="note">—</span>`}</td><td><span class="rs rs-${r.stato}">${STATI_RAP[r.stato]}</span></td><td>${esc(r.numeroFattura)}${r.dataFattura?`<br><span class="note">${esc(itDate(r.dataFattura))}</span>`:""}</td>
      <td data-noopen="1" style="white-space:nowrap">${fat&&r.stato==="eseguito"?`<button class="btn small primary" data-rapst="fatturabile" data-rid2="${r.id}">Segna fatturabile</button>`:""}${puoFatturare()&&r.stato==="fatturabile"?`<button class="btn small primary" data-fatt="${r.id}">Segna fatturato</button>`:""}</td></tr>`).join("")}
    </tbody><tfoot><tr><td colspan="4">${L.length} ${L.length===1?"rapportino":"rapportini"}${fat||puoFatturare()?"":" · consultazione: non hai i permessi per fatturabile/fatturato"}</td><td class="num">${esc(ore(tO))}</td><td colspan="6"></td></tr></tfoot></table></div>`
    :`<div class="empty">${S.rapportini.length?"Nessun rapportino con i filtri scelti.":"Nessun rapportino. Si creano dalla Rilevazione ore, collegando le ore dei cantieri extra a una richiesta."}</div>`;
}
$("rWrap").addEventListener("change",async e=>{if(e.target.id!=="rChius"||!S.rDet)return;
  try{await api("rapportino_chiusura",{id:S.rDet,data:e.target.value});toast(e.target.value?`Data chiusura: ${itDate(e.target.value)}`:"Data chiusura tolta");await apriRapportini()}catch(err){toast(err.message,6000)}});
["rAnno","rCli","rStato","rOre","rChA","rChM"].forEach(id=>$(id).addEventListener("change",renderRapportini));$("rTxt").addEventListener("input",renderRapportini);
$("rWrap").addEventListener("click",async e=>{
  const rs=e.target.closest("[data-rapst]");if(rs){await cambiaStatoRap(+rs.dataset.rid2,rs.dataset.rapst);return}
  const ff=e.target.closest("[data-fatt]");if(ff){apriFattura(+ff.dataset.fatt);return}
  if(e.target.closest("[data-noopen]"))return;
  const tr=e.target.closest("tr[data-rid]");if(tr&&!S.rDet){S.rDet=+tr.dataset.rid;renderRapportino(S.rapportini.find(r=>r.id===S.rDet));return}
  const t=e.target;
  if(t.id==="rBack"){S.rDet=null;S.rDaQ=null;renderRapportini();return}
  const st=t.closest("[data-rstato]");
  if(st){const nuovo=st.dataset.rstato,r=S.rapportini.find(x=>x.id===S.rDet);
    if(nuovo==="fatturato"){apriFattura(r.id);return}
    await cambiaStatoRap(r.id,nuovo);return}
  if(t.id==="rUp"){const f=$("rFile").files;if(!f.length){toast("Scegli prima uno o più PDF");return}t.disabled=true;try{await caricaFile("rapportino",S.rDet,f);toast("PDF caricato");await apriRapportini()}catch(err){toast(err.message,6000);t.disabled=false}return}
  if(t.id==="rDel"){if(!(await ask(`Eliminare il rapportino ${S.rDet}? Le ore restano nel calendario ma non saranno più collegate alla richiesta.`,"Elimina")))return;
    try{await api("rapportino_elimina",{id:S.rDet});S.rDet=null;toast("Rapportino eliminato");await apriRapportini()}catch(err){toast(err.message,6000)}return}
  const d=t.closest("[data-adel]");if(d){if(!(await ask("Eliminare il PDF?","Elimina")))return;try{await api("allegato_elimina",{id:+d.dataset.adel});await apriRapportini()}catch(err){toast(err.message,6000)}}
});
$("rWrap").addEventListener("click",e=>{
  const q=e.target.closest("[data-goq]"),bq=e.target.closest("#rBackQ");if(!q&&!bq)return;e.preventDefault();e.stopPropagation();
  const id=q?+q.dataset.goq:S.rDaQ,n=(S.richieste||[]).find(x=>x.id===id);if(!n){toast("Richiesta non trovata");return}
  S.qDet=clone(n);S.rend=null;S.rDet=null;S.rDaQ=null;showView("richieste");
},true);
function renderRapportino(r){
  $("rWrap").previousElementSibling.hidden=true;
  const fat=puoFatturabile(),ff=puoFatturare(),rm=puoM("rapportini"),bloccato=RAP_BLOCCATI.includes(r.stato)||!rm;
  const azioni=[];
  if(r.stato==="in_corso"&&rm)azioni.push(`<button class="btn primary" data-rstato="eseguito" ${r.allegati.length?"":"disabled title=\"Carica prima almeno un PDF\""}>Segna Lavoro eseguito</button>`);
  if(r.stato==="eseguito"){if(rm)azioni.push(`<button class="btn" data-rstato="in_corso">Riporta a In corso</button>`);if(fat)azioni.push(`<button class="btn primary" data-rstato="fatturabile">Segna fatturabile</button>`)}
  if(r.stato==="fatturabile"){if(fat)azioni.push(`<button class="btn" data-rstato="eseguito">Riporta a Lavoro eseguito</button>`);if(ff)azioni.push(`<button class="btn primary" data-rstato="fatturato">Segna fatturato…</button>`)}
  if(r.stato==="fatturato"&&ff)azioni.push(`<button class="btn" data-fatt="${r.id}">Modifica numero fattura</button><button class="btn" data-rstato="fatturabile">Annulla fatturazione</button>`);
  const daInviare=[...r.allegati,...r.allegatiRichiesta];
  const qOk=puoV("richieste")&&(S.richieste||[]).some(q=>q.id===r.richiestaId);
  $("rWrap").innerHTML=`${S.rDaQ===r.richiestaId&&qOk?`<button class="back" id="rBackQ">← Torna alla richiesta ${esc(r.numero)}</button> `:""}<button class="back" id="rBack">← Torna all'elenco rapportini</button>
  <div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">Rapportino ${r.id} <span class="rs rs-${r.stato}">${STATI_RAP[r.stato]}</span></h2><div class="actions">${!bloccato?`<button class="btn danger" id="rDel">Elimina</button>`:""}</div></div>
   <div class="kv"><div><small>Richiesta</small><b>${qOk?`<a href="#" data-goq="${r.richiestaId}" title="Apri la richiesta extra">${esc(r.numero)} · ${esc(r.oggetto)} ↗</a>`:`${esc(r.numero)} · ${esc(r.oggetto)}`}</b></div><div><small>Categoria</small><b>${esc(CAT_RIC[r.categoria])}</b></div><div><small>Cliente</small><b>${esc(r.cliente)}</b></div><div><small>Fatturare a</small><b>${esc(r.clienteFatt||r.cliente)}</b></div><div><small>Azienda che fattura</small><b>${r.azienda?esc(r.azienda):`<span class="over">non indicata sul cantiere</span>`}</b></div>
    <div><small>Cantiere</small><b>${esc(r.cantiere)}</b></div><div><small>Destinazione</small><b>${esc(r.destinazione||"—")}</b></div><div><small>Periodo</small><b>${esc(itDate(r.dal))}${r.al&&r.al!==r.dal?" – "+esc(itDate(r.al)):""}</b></div>
    <div><small>Ore del rapportino</small><b>${esc(ore(r.ore)||"0 h")}</b></div><div><small>Ore totali richiesta / budget</small><b class="${r.budgetOre!=null&&r.oreRichiesta>r.budgetOre+0.005?"over":""}">${esc(ore(r.oreRichiesta))}${r.budgetOre!=null?" / "+esc(ore(r.budgetOre)):""}</b></div>
    <div><small>Data chiusura</small><b>${puoM("rapportini")&&r.stato!=="fatturato"?`<span class="inl"><input type="date" id="rChius" value="${esc(r.dataChiusura||"")}" data-libero="1" style="font:inherit;padding:3px 6px;border:1px solid var(--line);border-radius:6px"></span>`:esc(itDate(r.dataChiusura)||"—")}</b></div>
    <div><small>Importo a preventivo</small><b>${esc(eur(r.importo)||"—")}</b></div><div><small>Creato</small><b>${esc(r.creatoDa)} · ${esc(itDateTime(r.creato))}</b></div>
    ${r.eseguitoIl?`<div><small>Lavoro eseguito</small><b>${esc(r.eseguitoDa)} · ${esc(itDateTime(r.eseguitoIl))}</b></div>`:""}
    ${r.fattRichiestaIl&&r.stato!=="eseguito"?`<div><small>Reso fatturabile</small><b>${esc(r.fattRichiestaDa)} · ${esc(itDateTime(r.fattRichiestaIl))}</b></div>`:""}
    ${r.stato==="fatturato"?`<div><small>Fattura</small><b>n. ${esc(r.numeroFattura)}${r.dataFattura?" del "+esc(itDate(r.dataFattura)):""}</b></div><div><small>Segnato fatturato</small><b>${esc(r.fatturatoDa)} · ${esc(itDateTime(r.fatturatoIl))}</b></div>`:""}
    ${r.note?`<div><small>Note</small><b>${esc(r.note)}</b></div>`:""}</div>
   <div class="actions" style="margin-top:10px">${azioni.join("")}</div>
   ${r.rendiconto.length?`<h3 style="margin:14px 0 4px">Rendicontazione della richiesta</h3><table class="simple rend"><tr><th>Data</th><th>Codice</th><th>Descrizione</th><th>UM</th><th class="num">Quantità</th><th class="num">Prezzo €</th><th class="num">Importo €</th></tr>
     ${r.rendiconto.map(x=>`<tr><td>${esc(itDate(x.data))}</td><td>${esc(x.codice)}</td><td>${esc(x.descrizione)}${x.note?`<br><span class="note">${esc(x.note)}</span>`:""}</td><td>${esc(x.um)}</td><td class="num">${nfC.format(x.quantita)}</td><td class="num">${n4.format(x.prezzo)}</td><td class="num">${nf.format(x.importo)}</td></tr>`).join("")}
     <tr class="tot"><td colspan="6" style="text-align:right">Totale rendicontazione</td><td class="num"><b>${nf.format(sum(r.rendiconto.map(x=>x.importo)))} €</b></td></tr></table>`:""}
  </div>
  <div class="card" style="max-width:1100px"><h2>PDF del rapportino di lavoro</h2>${listaAllegati(r.allegati,!bloccato)}
   ${!bloccato?`<div class="actions"><input type="file" id="rFile" accept="application/pdf,.pdf" multiple aria-label="PDF rapportino"><button class="btn" id="rUp">Carica PDF</button></div>`:""}
   ${r.allegatiRichiesta.length?`<h3 style="margin:14px 0 4px">Allegati della richiesta per la fatturazione (preventivo…)</h3>${listaAllegati(r.allegatiRichiesta,false)}`:""}</div>
  <div class="card" style="max-width:1100px"><h2>Giorni e ore collegati</h2>${r.celle.length?`<table class="list"><thead><tr><th>Data</th><th>Dipendente</th><th class="num">Ore</th></tr></thead><tbody>${r.celle.map(c=>`<tr><td>${esc(itDate(c.data))}</td><td>${esc(c.dipendente)}</td><td class="num">${esc(tokTesto(c.valore))}</td></tr>`).join("")}</tbody></table>`:`<p class="note">Nessun giorno collegato.</p>`}
   <p class="note">Per aggiungere o togliere giorni usa “Collega ore a richiesta” nella Rilevazione ore.</p></div>`;
}
async function cambiaStatoRap(id,nuovo){
  const r=S.rapportini.find(x=>x.id===id);if(!r)return;
  const msg={in_corso:`Riportare il rapportino ${r.id} a "In corso"?`,
    eseguito:r.stato==="fatturabile"?`Togliere il rapportino ${r.id} dai fatturabili e riportarlo a "Lavoro eseguito"?`:`Segnare il lavoro come eseguito?`,
    fatturabile:r.stato==="fatturato"?`Annullare la fatturazione (n. ${r.numeroFattura}) e riportare il rapportino ${r.id} a "Fatturabile"?`:`Segnare il rapportino ${r.id} (${r.cliente} · richiesta ${r.numero}) come fatturabile? Da quel momento l'amministrazione lo vede tra quelli da fatturare e le ore collegate non sono più modificabili.`}[nuovo];
  if(!(await ask(msg,STATI_RAP[nuovo])))return;
  try{await api("rapportino_stato",{id:r.id,stato:nuovo});toast(`Rapportino ${r.id}: ${STATI_RAP[nuovo]}`);await apriRapportini()}catch(err){toast(err.message,6000)}
}
let ftId=0;
function apriFattura(id){
  const r=S.rapportini.find(x=>x.id===id);if(!r)return;ftId=id;
  $("ftInfo").textContent=`Rapportino ${r.id} · ${r.cliente} · richiesta ${r.numero} · ${nf.format(r.ore)} h${r.importo!=null?" · "+eur(r.importo):""}`;
  $("ftNum").value=r.numeroFattura||"";$("ftData").value=r.dataFattura||iso(Math.floor(Date.now()/DAY));$("ftDlg").showModal();$("ftNum").focus();
}
$("ftNo").onclick=()=>$("ftDlg").close();
$("ftForm").addEventListener("submit",async e=>{e.preventDefault();
  try{await api("rapportino_stato",{id:ftId,stato:"fatturato",numeroFattura:$("ftNum").value.trim(),dataFattura:$("ftData").value});$("ftDlg").close();toast(`Rapportino ${ftId}: Fatturato`);await apriRapportini()}catch(err){toast(err.message,6000)}});
$("rXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const L=rapportiniFiltrati();
  const aoa=[["Rapportino","Richiesta","Oggetto","Categoria","Cliente","Destinazione","Cantiere","Dal","Al","Ore rapportino","Ore richiesta","Budget ore","Importo preventivo €","N. PDF","Data chiusura","Stato","Reso fatturabile il","Numero fattura","Data fattura"],
    ...L.map(r=>[r.id,r.numero,r.oggetto,CAT_RIC[r.categoria],r.cliente,r.destinazione,r.cantiere,itDate(r.dal),itDate(r.al),r.ore,r.oreRichiesta,r.budgetOre,r.importo,r.allegati.length,itDate(r.dataChiusura),STATI_RAP[r.stato],itDateTime(r.fattRichiestaIl),r.numeroFattura,itDate(r.dataFattura)])];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Rapportini");XLSX.writeFile(wb,"Rapportini.xlsx");
};

/* ================= Ore extra per cantiere ================= */
let OX=[];
$("oMese").innerHTML=`<option value="">Tutto l'anno</option>`+MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("");
async function apriOreExtra(){
  if(!$("oAnno").value)$("oAnno").value=S.year;
  try{OX=(await api("riepilogo_extra",undefined,`&anno=${+$("oAnno").value}`)).righe}catch(err){toast(err.message);return}
  const ex=ordinaCantieri().filter(c=>c.tipologia==="extra");clientiSelect($("oCli"),ex.map(c=>({clienteId:c.clienteId,cliente:c.cliente})));
  renderOreExtra();
}
function datiOreExtra(){
  const m=+$("oMese").value||0,cf=$("oCli").value;
  return ordinaCantieri().filter(c=>c.tipologia==="extra"&&(!cf||String(c.clienteId)===cf)).map(c=>{
    const R=OX.filter(x=>x.cantiereId===c.id&&(!m||x.mese===m));const o=r2(sum(R.map(x=>x.ore))),l=r2(sum(R.map(x=>x.collegate)));
    return {c,ore:o,coll:l,non:r2(o-l)}});
}
function renderOreExtra(){
  const D=datiOreExtra(),T=D.reduce((a,x)=>({ore:a.ore+x.ore,coll:a.coll+x.coll,non:a.non+x.non}),{ore:0,coll:0,non:0});
  const pct=(a,b)=>b>0?Math.round(a/b*100)+"%":"—";
  $("oWrap").innerHTML=D.length?`<div class="cardwide"><table class="list"><thead><tr><th>Cliente</th><th>Destinazione</th><th>Cantiere extra</th><th class="num">Ore extra caricate</th><th class="num">Ore collegate a richieste</th><th class="num">Ore non collegate</th><th class="num">% collegate</th></tr></thead><tbody>
    ${D.map(x=>`<tr><td>${esc(x.c.cliente)}</td><td>${esc(x.c.destinazione)}</td><td>${esc(x.c.cantiere)}</td><td class="num">${esc(fmt(x.ore))}</td><td class="num">${esc(fmt(x.coll))}</td><td class="num${x.non>0.005?" over":""}">${esc(fmt(x.non))}</td><td class="num">${pct(x.coll,x.ore)}</td></tr>`).join("")}
    </tbody><tfoot><tr><td colspan="3">Totale ${$("oMese").value?MESI[+$("oMese").value-1]+" ":""}${$("oAnno").value}</td><td class="num">${esc(fmt(T.ore))}</td><td class="num">${esc(fmt(T.coll))}</td><td class="num">${esc(fmt(T.non))}</td><td class="num">${pct(T.coll,T.ore)}</td></tr></tfoot></table></div>
    <p class="note">Le ore extra sono quelle scritte nei cantieri di tipo Extra della Rilevazione ore. In rosso le ore non ancora collegate a una richiesta extra.</p>`
    :`<div class="empty">Nessun cantiere di tipo Extra${$("oCli").value?" per questo cliente":""}.</div>`;
}
$("oAnno").addEventListener("change",apriOreExtra);["oMese","oCli"].forEach(id=>$(id).addEventListener("change",renderOreExtra));
$("oXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const D=datiOreExtra(),per=($("oMese").value?MESI[+$("oMese").value-1]+" ":"")+$("oAnno").value;
  const aoa=[[`Ore extra per cantiere · ${per}`],[],["Cliente","Destinazione","Codice project","Cantiere","Ore caricate","Ore collegate","Ore non collegate"],...D.map(x=>[x.c.cliente,x.c.destinazione,x.c.codiceProject,x.c.cantiere,x.ore,x.coll,x.non])];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Ore extra");XLSX.writeFile(wb,`Ore_extra_${per.replace(/\s/g,"_")}.xlsx`);
};


/* ================= Ore dipendenti: previste da anagrafica vs effettive ================= */
$("hM").innerHTML=MESI.map((n,i)=>`<option value="${i+1}">${n}</option>`).join("");
$("hM").onchange=()=>setMonth(S.year,+$("hM").value);
$("hY").onchange=()=>{const y=+$("hY").value;if(y>=2000&&y<=2100)setMonth(y,S.month)};
$("hPrev").onclick=()=>setMonth(S.year,S.month-1);
$("hNext").onclick=()=>setMonth(S.year,S.month+1);
["hCli","hDest","hCant","hDip","hStato","hProvv"].forEach(id=>$(id).addEventListener("change",renderOreDip));
$("hReset").onclick=()=>{["hCli","hDest","hCant","hDip","hStato"].forEach(id=>$(id).value="");renderOreDip()};
function filtriOreDip(R){
  const keep=(sel,opts,ph)=>{const cur=sel.value;sel.innerHTML=`<option value="">${ph}</option>`+opts.map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join("");
    sel.value=opts.some(o=>o[0]===cur)?cur:"";sel.classList.toggle("on",!!sel.value)};
  const cli=new Map();R.blocks.forEach(b=>cli.set(String(b.c.clienteId),b.c.cliente));
  keep($("hCli"),[...cli].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i clienti");
  const fc=$("hCli").value,dest=new Map();
  R.blocks.forEach(b=>{if((!fc||String(b.c.clienteId)===fc)&&b.c.destinazioneId)dest.set(String(b.c.destinazioneId),b.c.destinazione)});
  keep($("hDest"),[...dest].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutte le destinazioni");
  const fd=$("hDest").value,cant=[];
  R.blocks.forEach(b=>{if((!fc||String(b.c.clienteId)===fc)&&(!fd||String(b.c.destinazioneId)===fd))cant.push([String(b.c.id),b.c.cantiere+(b.extra?" (extra)":"")])});
  keep($("hCant"),cant.sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i cantieri");
  const dip=new Map();R.blocks.forEach(b=>b.righe.forEach(r=>dip.set(norm(r.nome),r.nome)));
  keep($("hDip"),[...dip].sort((a,b)=>a[1].localeCompare(b[1],"it")),"Tutti i dipendenti");
  $("hStato").classList.toggle("on",!!$("hStato").value);
}
function datiOreDip(){
  const R0=calcolaMese(),R={...R0,blocks:R0.blocks.filter(b=>!b.nascosto)};filtriOreDip(R);
  const fc=$("hCli").value,fdst=$("hDest").value,fk=$("hCant").value,fd=$("hDip").value,fs=$("hStato").value,provv=$("hProvv").checked;
  const M=new Map();
  for(const b of R.blocks){
    if(fc&&String(b.c.clienteId)!==fc)continue;if(fdst&&String(b.c.destinazioneId)!==fdst)continue;if(fk&&String(b.c.id)!==fk)continue;if(fs&&b.stato!==fs)continue;
    const conta=b.stato!=="da_inserire"||provv;
    for(const r of b.righe){
      const k=norm(r.nome);if(fd&&k!==fd)continue;
      if(!M.has(k))M.set(k,{nome:r.nome,prev:0,eff:0,giu:0,extra:0,nott:0,attesa:0,nAtt:new Set(),cant:[],giorni:new Map(),oreG:new Map()});
      const d=M.get(k),prev=r.tipo==="A"?sum(r.base):0,eff=r.tipo==="A"?sum(r.v):0,ex=r.tipo==="EX"?sum(r.v):0;
      const nott=sum(r.tok.map(t=>{const g=leggiToken(t);return g.tipo==="lavoro"?g.ore:0}));
      // ore giustificate: giornate di assenza = ore previste quel giorno; permessi a ore = ore tolte al previsto
      const giu=r.tipo==="A"?sum(r.tok.map((t,i)=>{const g=leggiToken(t);return g.tipo==="giornata"?(+r.base[i]||0):g.tipo==="ore"?Math.max(0,(+r.base[i]||0)-(+r.v[i]||0)):0})):0;
      d.cant.push({b,prev,eff,ex,conta,nott,giu});
      if(conta){d.prev+=prev;d.eff+=eff;d.extra+=ex;d.nott+=nott;d.giu+=giu;
        r.tok.forEach((t,i)=>{const g=leggiToken(t);if(g.tipo==="giornata")d.giorni.set(g.cod,(d.giorni.get(g.cod)||new Set()).add(i));if(g.tipo==="ore")d.oreG.set(g.cod,(d.oreG.get(g.cod)||0)+g.ore)})}
      else{d.attesa+=prev;d.nAtt.add(b.id)}
    }
  }
  const L=[...M.values()].sort((a,b)=>a.nome.localeCompare(b.nome,"it"));
  L.forEach(d=>{d.giust=[...[...d.giorni].map(([c,s])=>`${c} ${s.size}g`),...[...d.oreG].map(([c,h])=>`${c} ${nfC.format(h)}h`)].join(" · ")});
  return {R,L,provv};
}
let hAperti=new Set();
function renderOreDip(){
  if(!S.user)return;
  const {R,L,provv}=datiOreDip();
  const T=L.reduce((a,d)=>({prev:a.prev+d.prev,eff:a.eff+d.eff,giu:a.giu+d.giu,extra:a.extra+d.extra,nott:a.nott+d.nott,attesa:a.attesa+d.attesa}),{prev:0,eff:0,giu:0,extra:0,nott:0,attesa:0});
  const manca=x=>r2(x.eff+x.giu-x.prev);   // lavorate + giustificate − previste: positivo = ore fatte (verde), negativo = ore mancanti (rosso)
  const lavNome=S.giust.filter(g=>g.tipo==="lavoro").map(g=>g.descrizione||g.codice).join(", ")||"ore notturne";
  const nAtt=new Set(L.flatMap(d=>[...d.nAtt])).size;
  $("hTiles").innerHTML=`<div class="tile"><small>Ore previste da anagrafica</small><b>${nf.format(T.prev)} h</b></div>
    <div class="tile"><small>Ore lavorate</small><b>${nf.format(T.eff)} h</b></div>
    <div class="tile"><small>Ore giustificate</small><b>${nf.format(T.giu)} h</b></div>
    <div class="tile ${manca(T)<-0.005?"bad":"good"}" title="Ore lavorate + ore giustificate − ore previste: negativo = ore che mancano rispetto all'assunzione"><small>Differenza (lav. + giust. − prev.)</small><b>${manca(T)>0.005?"+":""}${nf.format(manca(T))} h</b></div>
    <div class="tile"><small>Ore extra</small><b>${nf.format(T.extra)} h</b></div>
    <div class="tile"><small>di cui ${esc(lavNome.toLowerCase())}</small><b>${nf.format(T.nott)} h</b></div>
    <div class="tile ${nAtt&&!provv?"bad":""}"><small>${provv?"Valori provvisori inclusi":"Cantieri non ancora inseriti"}</small><b>${provv?"sì":nAtt+(nAtt?` · ${nf.format(T.attesa)} h previste`:"")}</b></div>`;
  if(!L.length){$("hWrap").innerHTML=`<div class="empty">${S.loaded?"Nessun dipendente con i filtri scelti.":"Caricamento…"}</div>`;return}
  const df=v=>{const x=r2(v);return `<span class="${x<0?"over":x>0?"pos":""}">${x>0?"+":""}${nf.format(x)}</span>`};   // negativo = ore mancanti (rosso)
  let h=`<div class="cardwide"><table class="list"><thead><tr><th>Dipendente</th><th class="num">Cantieri</th><th class="num">Ore previste<br><span style="font-weight:400">da anagrafica</span></th><th class="num">Ore lavorate</th><th class="num">Ore giustificate</th><th class="num" title="Ore lavorate + ore giustificate − ore previste: negativo (rosso) = ore che mancano rispetto all'assunzione">Differenza<br><span style="font-weight:400">lav. + giust. − prev.</span></th><th class="num">Ore extra</th><th class="num">Totale lavorato</th><th class="num">di cui<br><span style="font-weight:400">${esc(lavNome.toLowerCase())}</span></th><th>Giustificativi</th><th>Da inserire</th></tr></thead><tbody>`;
  for(const d of L){
    const k=norm(d.nome),open=hAperti.has(k);
    h+=`<tr class="click" data-dk="${esc(k)}"><td><b>${open?"▾":"▸"} ${esc(d.nome)}</b></td><td class="num">${d.cant.length}</td><td class="num">${nf.format(d.prev)}</td><td class="num">${nf.format(d.eff)}</td><td class="num">${fmt(d.giu)}</td><td class="num">${df(manca(d))}</td><td class="num">${fmt(d.extra)}</td><td class="num"><b>${nf.format(d.eff+d.extra)}</b></td><td class="num">${fmt(d.nott)}</td><td>${esc(d.giust)}</td>
      <td>${d.nAtt.size?`<span class="pill warn">${d.nAtt.size} ${d.nAtt.size===1?"cantiere":"cantieri"} · ${nf.format(d.attesa)} h</span>`:""}</td></tr>`;
    if(open)for(const x of d.cant)h+=`<tr class="sub"><td style="padding-left:28px">${esc(x.b.c.cliente)} · ${esc(x.b.c.cantiere)}</td><td class="num"><span class="pill st st-${x.b.stato}">${STATI[x.b.stato]}</span></td>
      <td class="num">${x.prev?nf.format(x.prev):""}</td><td class="num">${x.prev||x.eff?nf.format(x.eff):""}</td><td class="num">${fmt(x.giu)}</td><td class="num">${x.prev||x.eff||x.giu?df(manca(x)):""}</td><td class="num">${fmt(x.ex)}</td><td class="num">${nf.format(x.eff+x.ex)}</td><td class="num">${fmt(x.nott)}</td><td colspan="2" class="note">${x.conta?(x.b.stato==="da_inserire"?"valori provvisori":""):"non conteggiato: cantiere non ancora inserito"}</td></tr>`;
  }
  h+=`</tbody><tfoot><tr><td>Totale · ${L.length} ${L.length===1?"dipendente":"dipendenti"}</td><td></td><td class="num">${nf.format(T.prev)}</td><td class="num">${nf.format(T.eff)}</td><td class="num">${fmt(T.giu)}</td><td class="num">${df(manca(T))}</td><td class="num">${fmt(T.extra)}</td><td class="num">${nf.format(T.eff+T.extra)}</td><td class="num">${fmt(T.nott)}</td><td colspan="2"></td></tr></tfoot></table></div>
   <p class="note">Ore previste: ore della riga A del dipendente secondo l'anagrafica (mese teorico e regole festivi). Ore lavorate: ore registrate nella Rilevazione ore, al netto di giustificativi e modifiche. Ore giustificate: giornate di assenza (ore previste di quel giorno) e permessi a ore. Differenza = lavorate + giustificate − previste: positivo (verde) il dipendente ha fatto tutte le ore dell'assunzione; negativo (rosso) sono ore che mancano. ${provv?"Sono inclusi anche i cantieri ancora da inserire, con valori provvisori.":"Sono conteggiati solo i cantieri in stato Inserito o Controllato."} Clic su un dipendente per il dettaglio per cantiere.</p>`;
  $("hWrap").innerHTML=h;
}
$("hWrap").addEventListener("click",e=>{const tr=e.target.closest("tr[data-dk]");if(!tr)return;const k=tr.dataset.dk;hAperti.has(k)?hAperti.delete(k):hAperti.add(k);renderOreDip()});
$("hXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const {R,L,provv}=datiOreDip();
  const aoa=[[`Ore dipendenti ${MESI[R.m-1]} ${R.y}`+(provv?" (inclusi cantieri da inserire, valori provvisori)":" (solo cantieri Inseriti/Controllati)")],[],
    ["Dipendente","Cliente","Cantiere","Stato","Conteggiato","Ore previste","Ore lavorate","Ore giustificate","Differenza (lav.+giust.-prev.)","Ore extra","Totale lavorato","di cui notturne/codice","Giustificativi"]];
  for(const d of L){
    aoa.push([d.nome,"TOTALE","","","",r2(d.prev),r2(d.eff),r2(d.giu),r2(d.eff+d.giu-d.prev),r2(d.extra),r2(d.eff+d.extra),r2(d.nott),d.giust]);
    for(const x of d.cant)aoa.push([d.nome,x.b.c.cliente,x.b.c.cantiere,STATI[x.b.stato],x.conta?"sì":"no",r2(x.prev),r2(x.eff),r2(x.giu),r2(x.eff+x.giu-x.prev),r2(x.ex),r2(x.eff+x.ex),r2(x.nott),""]);
  }
  const ws=XLSX.utils.aoa_to_sheet(aoa);ws["!cols"]=[{wch:28},{wch:22},{wch:36},{wch:12},{wch:11},{wch:11},{wch:11},{wch:13},{wch:16},{wch:10},{wch:13},{wch:24}];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Ore dipendenti");XLSX.writeFile(wb,`Ore_dipendenti_${R.y}_${String(R.m).padStart(2,"0")}.xlsx`);
};

/* ================= navigazione ================= */
const VIEWS=["strdoc","strdocconf","strmaganag","strprog","stranomalie","strsicurezza","strmagazzini","strgiornata","strcontrol","strpresenze","strselezione","strrichieste","strhrmodelli","strcalendario","strcorsi","strpersonale","strpersconf","strcosti","strtariffe","strrisorse","strprestazioni","strprezzi","postaemail","storico","doccategorie","integrita","aree","rda","fornitori","strcommittenti","strcontratti","strcantieri","flussi","aziende","strade","documenti","contratti","contrmodello","segnalazioni","ctrlcant","preventivi","prevmodello","home","prjimport","prjdati","prjcdc","prjvds","costipers","confronto","previsto","oredip","rapportini","paghe","conti","permessi","azzera","articoli","listini","rate","analitica","richieste","rapportini","oreextra","cantieri","clienti","destinazioni","dipendenti","budget","festivi","importa","tabelle","utenti"];
const VIEWS_EXTRA=["richieste","rapportini","oreextra"];
const VIEWS_AMM=["rapportini","listini","rate","analitica","conti"];
function showView(v){
  if(!vedeVista(v))v="home";
  if($("editor").parentNode!==EDITOR_CASA.p){S.draft=null;S.dirty=false;S.sel=null;rimettiEditor();renderEditor()}
  S.prog=progDi(v);aggiornaMenu();
  if(v==="home")apriHome();if(v==="prjimport")apriPrj();if(v==="prjdati")apriPrjMov();if(v==="prjcdc")apriPrjCdc();if(v==="prjvds")apriPrjVds();if(v==="costipers")apriCostiPers();if(v==="confronto")apriConfronto();if(v==="preventivi")apriPreventivi();if(v==="ctrlcant")renderCtrlCant();if(v==="segnalazioni")apriSegnalazioni();if(v==="documenti")apriDocumenti();if(v==="contratti")apriContratti();if(v==="contrmodello")apriModelloCtr();if(v==="prevmodello")apriModelloPrev();
  if(v!=="previsto"&&S.selMode){S.selMode=null;aggiornaSelBar()}
  document.querySelectorAll("nav.tabs button[data-view]").forEach(b=>b.setAttribute("aria-selected",String(b.dataset.view===v&&(!b.dataset.pcsub||b.dataset.pcsub.split(":")[0]===(S.pcTab||"tipi")))));
  document.querySelectorAll("nav.tabs .grp").forEach(g=>{g.classList.toggle("on",!!g.querySelector(`button[data-view="${v}"]`));g.classList.remove("open")});
  document.querySelectorAll(".view").forEach(s=>s.classList.toggle("active",s.id==="v-"+v));
  impostaSolaLettura(v);
  if(location.hash.slice(1)!==v)history.replaceState(null,"","#"+v);
  if(v==="cantieri")renderList();if(v==="clienti")renderKList();if(v==="festivi")renderFestivi();if(v==="utenti")apriAccUtenti();if(v==="permessi")apriAccPermessi();if(v==="aree")apriAccAree();if(v==="integrita")apriIntegrita();if(v==="storico")apriStoricoGen();if(v==="postaemail")apriPosta();if(v==="doccategorie")apriDocCategorie();if(v==="flussi")apriAccFlussi();if(v==="aziende")apriAccAziende();if(v==="strade")apriStrade();if(v==="strprezzi")sprApri();if(v==="strrisorse")srsApri();if(v==="strpersonale")pdApri();if(v==="strcalendario")calApri();if(v==="strselezione")hrApri("personale");if(v==="strmagazzini")mgApri(false);if(v==="strmaganag")mgApri(true);if(v==="strgiornata")giApri();if(v==="strprog")pgApri();if(v==="strdoc")mdApri();if(v==="strdocconf")mcApri();if(v==="stranomalie")anApri();if(v==="strsicurezza")scApri();if(v==="strcontrol")crApri();if(v==="strpresenze")prApri();if(v==="strrichieste")hrApri("operativo");if(v==="strhrmodelli")hmApri();if(v==="strcorsi")coPApri();if(v==="strpersconf")pcApri();if(v==="strcosti")coApri();if(v==="strtariffe")tfApri();if(v==="strprestazioni")psApri();if(["strcommittenti","strcontratti","strcantieri"].includes(v))strApri(v);if(v==="fornitori")fornApri();if(v==="rda")rdaApri();if(v==="paghe")apriPaghe();if(v==="tabelle"){renderTabelle();renderTipiAll()}if(v==="articoli")renderArticoli();if(v==="azzera")apriAzzera();if(v==="destinazioni")renderDList();if(v==="dipendenti")renderPList();if(v==="budget")apriBudget();if(v==="oredip")renderOreDip();if(v==="richieste")apriRichieste();if(v==="rapportini")apriRapportini();if(v==="oreextra")apriOreExtra();if(v==="listini")apriListini();if(v==="rate")apriRate();if(v==="analitica")apriAnalitica();if(v==="tabelle")renderFreqConti();if(v==="conti")renderFreqConti();
}
document.querySelectorAll("nav.tabs button[data-view]").forEach(b=>b.onclick=e=>{e.stopPropagation();if(b.dataset.pcsub){const [t,tt]=b.dataset.pcsub.split(":");S.pcTab=t;if(tt)S.pcTabT=tt;S.pcEd=null}showView(b.dataset.view)});
document.querySelectorAll("nav.tabs .gbtn").forEach(b=>b.onclick=e=>{e.stopPropagation();const g=b.parentElement,o=!g.classList.contains("open");
  document.querySelectorAll("nav.tabs .grp").forEach(x=>x.classList.remove("open"));g.classList.toggle("open",o);b.setAttribute("aria-expanded",o)});
document.addEventListener("click",()=>document.querySelectorAll("nav.tabs .grp.open").forEach(x=>x.classList.remove("open")));
document.addEventListener("keydown",e=>{if(e.key==="Escape")document.querySelectorAll("nav.tabs .grp.open").forEach(x=>x.classList.remove("open"))});
window.addEventListener("hashchange",()=>{const v=location.hash.slice(1),md=v.match(/^strdip\/(\d+)(?:\/(\d+))?$/);if(md&&vedeVista("strpersonale")){S.dipApri=+md[1];S.dipVaiT=md[2]?+md[2]:null;showView("strpersonale");return}const mh=v.match(/^cantieri\/(\d+)$/),mr=v.match(/^rda\/(\d+)$/);if(mr&&vedeVista("rda")){S.rdaApri=+mr[1];showView("rda");return}if(mh&&vedeVista("cantieri")){showView("cantieri");if(S.cantieri.has(+mh[1]))openCantiere(+mh[1]);return}if(VIEWS.includes(v))showView(v)});
window.addEventListener("beforeunload",e=>{if(S.dirty||S.kDirty){e.preventDefault();e.returnValue=""}});
function rerender(){
  renderPrevisto();
  if($("v-cantieri").classList.contains("active"))renderList();
  if($("v-clienti").classList.contains("active"))renderKList();
  if($("v-festivi").classList.contains("active"))renderFestivi();
  if($("v-destinazioni").classList.contains("active"))renderDList();
  if($("v-oredip").classList.contains("active"))renderOreDip();
  if($("v-ctrlcant").classList.contains("active"))renderCtrlCant();
  if($("v-dipendenti").classList.contains("active"))renderPList();
  if($("v-budget").classList.contains("active")&&!budScrivendo())apriBudget();
  if($("v-richieste").classList.contains("active")&&!S.qDet)apriRichieste();
  if($("v-rapportini").classList.contains("active")&&!S.rDet)apriRapportini();
  if(S.apriCantId&&!S.cantieri.has(S.apriCantId)){S.apriCantId=null;toast("Il cantiere richiesto non è visibile per l'azienda o l'area su cui stai lavorando.",6000)}
  if(S.apriCantId&&S.cantieri.has(S.apriCantId)){const id=S.apriCantId;S.apriCantId=null;if(!$("v-cantieri").classList.contains("active"))showView("cantieri");openCantiere(id);setTimeout(()=>document.querySelector(`#cList button[data-id="${id}"]`)?.scrollIntoView({block:"center"}),100)}
  if(S.draft&&!S.dirty&&!S.draft.isNew){if(S.cantieri.has(S.draft.id))openCantiere(S.draft.id);else{S.draft=null;S.sel=null;renderEditor()}}
  if(S.kDraft&&!S.kDirty&&S.kDraft.id){if(S.clienti.has(S.kDraft.id))openCliente(S.kDraft.id,true);else{S.kDraft=null;renderKEditor()}}
}

/* ================= avvio ================= */
(async()=>{
  $("mSel").value=S.month;$("ySel").value=S.year;
  try{await caricaMe()}catch(e){banner(e.message,true);setSync("off","Server non disponibile");return}
  if(!S.user)mostraLogin();else avviaSessione();
})();

/* ================= Tabelle: frequenze di fatturazione e piano dei conti ================= */
function renderFreqConti(){
  const rf=f=>`<tr><td><input class="tbin fn" value="${esc(f.nome)}" maxlength="60" aria-label="Nome" placeholder="es. Quadrimestrale"></td><td><input class="tbin fm" type="number" min="1" max="24" value="${f.mesi||""}" style="width:70px" aria-label="Mesi"> mesi</td>
    <td style="text-align:right;white-space:nowrap"><button class="btn small ${f.id?"":"primary"}" data-fsv="${f.id}">${f.id?"Salva":"Aggiungi"}</button>${f.id?` <button class="btn small danger" data-fdl="${f.id}">Elimina</button>`:""}</td></tr>`;
  $("tbFreq").innerHTML=`<table class="simple">${S.frequenze.map(rf).join("")}${rf({id:0,nome:"",mesi:""})}</table>`;
  const rc=c=>`<tr><td><input class="tbin cc" value="${esc(c.codice)}" maxlength="20" style="width:70px" aria-label="Codice"></td><td><input class="tbin cd" value="${esc(c.descrizione)}" aria-label="Descrizione"></td>
    <td><select class="ct" aria-label="Tipo"><option value="ricavo" ${c.tipo==="ricavo"?"selected":""}>Ricavo</option><option value="costo" ${c.tipo==="costo"?"selected":""}>Costo</option></select></td>
    <td><select class="cu" aria-label="Uso" data-nosearch="1"><option value="">—</option><option value="canoni" ${c.uso==="canoni"?"selected":""}>Ricavi da canone</option>${c.uso==="personale"?`<option value="personale" selected>Costo personale</option>`:""}</select></td>
    <td><label class="chk"><input type="checkbox" class="ca" ${c.attivo?"checked":""}> attivo</label></td>
    <td style="text-align:right;white-space:nowrap"><button class="btn small ${c.id?"":"primary"}" data-csv="${c.id}">${c.id?"Salva":"Aggiungi"}</button>${c.id?` ${btnDuplica("conto",c.id,1)} <button class="btn small danger" data-cdl="${c.id}">Elimina</button>`:""}</td></tr>`;
  const ctq=($("ctTxt")?.value||"").trim().toLowerCase(),ctt=$("ctTipo")?.value||"",CL=S.conti.filter(c=>(!ctq||`${c.codice} ${c.descrizione}`.toLowerCase().includes(ctq))&&(!ctt||c.tipo===ctt));
  $("tbConti").innerHTML=`<table class="simple"><tr><th>Codice</th><th>Descrizione</th><th>Tipo</th><th>Uso automatico</th><th></th><th></th></tr>${CL.map(rc).join("")}${rc({id:0,codice:"",descrizione:"",tipo:"costo",attivo:1})}</table>`;
}
$("tbFreq").addEventListener("click",async e=>{const sv=e.target.closest("[data-fsv]"),dl=e.target.closest("[data-fdl]");
  try{if(sv){const tr=sv.closest("tr");await api("tabella_salva",{tabella:"frequenze",id:+sv.dataset.fsv,nome:tr.querySelector(".fn").value.trim(),mesi:+tr.querySelector(".fm").value});toast("Salvato");await caricaDati();renderFreqConti()}
    if(dl){if(!(await ask("Eliminare la frequenza? I cantieri che la usano resteranno senza frequenza.","Elimina")))return;await api("tabella_elimina",{tabella:"frequenze",id:+dl.dataset.fdl});toast("Eliminata");await caricaDati();renderFreqConti()}}catch(err){toast(err.message,6000)}});
$("ctTxt").addEventListener("input",renderFreqConti);$("ctTipo").addEventListener("change",renderFreqConti);
$("ctXls").onclick=()=>{if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const aoa=[["Codice","Descrizione","Tipo","Uso automatico","Attivo"],...S.conti.map(c=>[c.codice,c.descrizione,c.tipo==="ricavo"?"Ricavo":"Costo",c.uso==="canoni"?"Ricavi da canone":c.uso==="personale"?"Costo personale":"",c.attivo?"sì":"no"])];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Piano dei conti");XLSX.writeFile(wb,"Piano_dei_conti.xlsx")};
$("tbConti").addEventListener("click",async e=>{const sv=e.target.closest("[data-csv]"),dl=e.target.closest("[data-cdl]");
  try{if(sv){const tr=sv.closest("tr");await api("tabella_salva",{tabella:"piano_conti",id:+sv.dataset.csv,codice:tr.querySelector(".cc").value.trim(),descrizione:tr.querySelector(".cd").value.trim(),tipo:tr.querySelector(".ct").value,uso:tr.querySelector(".cu").value,attivo:tr.querySelector(".ca").checked?1:0});toast("Conto salvato");await caricaDati();renderFreqConti()}
    if(dl){if(!(await ask("Eliminare il conto?","Elimina")))return;await api("tabella_elimina",{tabella:"piano_conti",id:+dl.dataset.cdl});toast("Eliminato");await caricaDati();renderFreqConti()}}catch(err){toast(err.message,6000)}});

/* ================= Listini (admin) ================= */
const n4=new Intl.NumberFormat("it-IT",{minimumFractionDigits:2,maximumFractionDigits:4});
async function apriListini(){try{S.listini=(await api("listini")).listini}catch(err){toast(err.message);return}
  if(S.liDraft&&S.liDraft.id&&!S.liDirty){const l=S.listini.find(x=>x.id===S.liDraft.id);S.liDraft=l?clone(l):null}renderLiList();renderLiEditor()}
function renderLiList(){
  const q=$("liText").value.trim().toLowerCase(),L=(S.listini||[]).filter(l=>!q||`${l.nome} ${l.cliente} ${l.cantiere}`.toLowerCase().includes(q));
  let h="",cli=null;
  for(const l of L){if(l.cliente!==cli){cli=l.cliente;h+=`<li class="grp">${esc(cli||"—")}</li>`}
    h+=`<li><button data-li="${l.id}" aria-current="${S.liDraft&&S.liDraft.id===l.id}"><span class="t">${esc(l.nome)}${l.attivo?"":` <span class="badge-off">(non attivo)</span>`}</span><span class="s">${l.cantiereId?"Cantiere: "+esc(l.cantiere):"Cliente di fatturazione"} · ${l.nRighe} articoli${l.validoDal||l.validoAl?` · ${esc(itDate(l.validoDal)||"…")} – ${esc(itDate(l.validoAl)||"…")}`:""}</span></button></li>`}
  $("liList").innerHTML=h||`<li class="empty">${(S.listini||[]).length?"Nessun risultato.":"Nessun listino."}</li>`;
}
$("liText").addEventListener("input",renderLiList);
$("liList").addEventListener("click",async e=>{const b=e.target.closest("button[data-li]");if(!b)return;if(S.liDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;
  S.liDraft=clone(S.listini.find(x=>x.id===+b.dataset.li));S.liDirty=false;renderLiList();renderLiEditor()});
$("bNewLi").onclick=async()=>{if(S.liDirty&&!(await ask("Ci sono modifiche non salvate. Vuoi scartarle?","Scarta")))return;
  S.liDraft={id:0,nome:"",clienteId:0,cantiereId:0,validoDal:"",validoAl:"",note:"",attivo:1,righe:[]};S.liDirty=true;renderLiList();renderLiEditor();$("li_nome")?.focus()};
function renderLiEditor(){
  const l=S.liDraft;if(!l){$("liEditor").innerHTML=`<div class="empty">Seleziona un listino. Un listino collegato al <b>cliente di fatturazione</b> vale per tutti i suoi cantieri; uno collegato a un <b>cantiere</b> vale solo per quel cantiere e ha la precedenza.</div>`;return}
  const amb=l._amb||(l.cantiereId?"cantiere":"cliente"),usati=new Set(l.righe.map(r=>r.articoloId)),disp=S.articoli.filter(a=>a.attivo&&!usati.has(a.id));
  const cant=ordinaCantieri();
  $("liEditor").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">${l.id?esc(l.nome):"Nuovo listino"}${l.aggiornatoDa?` <span class="muted" style="font-weight:400;font-size:13px">· modificato da ${esc(l.aggiornatoDa)} il ${esc(itDateTime(l.aggiornato))}</span>`:""}</h2>
    <div class="actions">${l.id?`<button class="btn" id="liDup" type="button">Duplica</button>${btnDuplica("listino",l.id)}<button class="btn danger" id="liDel" type="button">Elimina</button>`:""}</div></div>
   <div class="fields">
    <label for="li_nome">Nome del listino<input id="li_nome" value="${esc(l.nome)}" maxlength="150" placeholder="es. Listino 2027 Sogegros"></label>
    <label for="li_amb">Vale per<select id="li_amb"><option value="cliente" ${amb==="cliente"?"selected":""}>Cliente di fatturazione (tutti i suoi cantieri)</option><option value="cantiere" ${amb==="cantiere"?"selected":""}>Solo un cantiere</option></select></label>
    ${amb==="cliente"?`<label for="li_cli">Cliente di fatturazione<select id="li_cli">${opzioniClienti(l.clienteId)}</select></label>`
      :`<label for="li_cant">Cantiere<select id="li_cant"><option value="0">— scegli —</option>${cant.map(c=>`<option value="${c.id}" ${c.id===l.cantiereId?"selected":""}>${esc(c.cliente)} · ${esc(c.cantiere)}</option>`).join("")}</select></label>`}
    <label for="li_dal">Valido dal<input type="date" id="li_dal" value="${esc(l.validoDal)}"></label>
    <label for="li_al">Valido al<input type="date" id="li_al" value="${esc(l.validoAl)}"></label>
    <label class="chk" style="align-self:end"><input type="checkbox" id="li_att" ${l.attivo?"checked":""}> Listino attivo</label>
    <label for="li_note" style="grid-column:1/-1">Note<textarea id="li_note" rows="2" style="padding:7px 9px;border:1px solid var(--line);border-radius:6px;font:inherit;color:var(--ink);background:var(--surface)">${esc(l.note)}</textarea></label>
   </div></div>
   <div class="card"><h2>Articoli e prezzi</h2>
    ${l.righe.length?`<table class="simple"><tr><th>Codice</th><th>Articolo</th><th>UM</th><th class="num">Prezzo unitario €</th><th></th></tr>${l.righe.map((r,i)=>`<tr><td>${esc(r.codice)}</td><td>${esc(r.descrizione)}</td>
      <td><input class="tbin" data-lum="${i}" value="${esc(r.um)}" maxlength="10" style="width:64px" aria-label="Unità di misura"></td>
      <td class="num"><input class="tbin num" data-lpr="${i}" inputmode="decimal" value="${esc(fmtIn(r.prezzo))}" style="width:110px;text-align:right" aria-label="Prezzo"></td>
      <td style="text-align:right"><button class="btn small danger" data-ldl="${i}" type="button">Togli</button></td></tr>`).join("")}</table>`:`<p class="note">Nessun articolo nel listino.</p>`}
    <div class="actions" style="margin-top:10px">${disp.length?`<select id="liArt" aria-label="Articolo">${disp.map(a=>`<option value="${a.id}">${esc(a.codice)} · ${esc(a.descrizione)}</option>`).join("")}</select><button class="btn" id="liAdd" type="button">+ Aggiungi articolo</button><button class="btn" id="liAddAll" type="button">Aggiungi tutti (${disp.length})</button>`:`<span class="note">${S.articoli.length?"Tutti gli articoli attivi sono nel listino.":"Nessun articolo: crealo in Anagrafiche → Articoli."}</span>`}</div></div>
   <div class="sticky-save"><span class="${S.liDirty?"dirty":"note"}" id="liLbl">${S.liDirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions"><button class="btn" id="liUndo" type="button">Annulla modifiche</button><button class="btn primary" id="liSave" type="button">Salva listino</button></span></div>`;
}
function liDirty(){S.liDirty=true;const l=$("liLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
$("liEditor").addEventListener("change",e=>{const l=S.liDraft,t=e.target;if(!l)return;
  if(t.id==="li_nome")l.nome=t.value;if(t.id==="li_dal")l.validoDal=t.value;if(t.id==="li_al")l.validoAl=t.value;if(t.id==="li_note")l.note=t.value;if(t.id==="li_att")l.attivo=t.checked?1:0;
  if(t.id==="li_cli")l.clienteId=+t.value||0;if(t.id==="li_cant")l.cantiereId=+t.value||0;
  if(t.id==="li_amb"){if(t.value==="cliente"){l.cantiereId=0}else{l.clienteId=0}liDirty();l._amb=t.value;renderLiEditor();if(t.value==="cantiere")$("li_cant").focus();return}
  if(t.dataset.lum!==undefined)l.righe[+t.dataset.lum].um=t.value;
  if(t.dataset.lpr!==undefined){const v=parseImp(t.value);if(isNaN(v)||v<0){toast("Prezzo non valido");t.value=fmtIn(l.righe[+t.dataset.lpr].prezzo);return}l.righe[+t.dataset.lpr].prezzo=v;t.value=fmtIn(v)}
  liDirty()});
$("liEditor").addEventListener("click",async e=>{const t=e.target.closest("button");if(!t||!S.liDraft)return;const l=S.liDraft;
  const nuova=a=>({id:0,articoloId:a.id,codice:a.codice,descrizione:a.descrizione,um:a.um,prezzo:0});
  if(t.id==="liAdd"){const a=S.articoli.find(x=>x.id===+$("liArt").value);l.righe.push(nuova(a));liDirty();renderLiEditor();document.querySelector(`[data-lpr="${l.righe.length-1}"]`)?.focus();return}
  if(t.id==="liAddAll"){const usati=new Set(l.righe.map(r=>r.articoloId));S.articoli.filter(a=>a.attivo&&!usati.has(a.id)).forEach(a=>l.righe.push(nuova(a)));liDirty();renderLiEditor();return}
  if(t.dataset.ldl!==undefined){l.righe.splice(+t.dataset.ldl,1);liDirty();renderLiEditor();return}
  if(t.id==="liUndo"){S.liDirty=false;S.liDraft=l.id?clone(S.listini.find(x=>x.id===l.id)):null;renderLiList();renderLiEditor();return}
  if(t.id==="liDup"){if(S.liDirty){toast("Salva o annulla prima le modifiche");return}S.liDraft={...clone(l),id:0,nome:"Copia di "+l.nome,aggiornatoDa:""};S.liDirty=true;renderLiList();renderLiEditor();toast("Copia pronta: cambia cliente o cantiere e le date, poi salva",5000);return}
  if(t.id==="liDel"){if(!(await ask(`Eliminare il listino ${l.nome}? Le righe già rendicontate nelle richieste restano con i loro prezzi.`,"Elimina")))return;
    try{await api("listino_elimina",{id:l.id});S.liDraft=null;S.liDirty=false;toast("Listino eliminato");await apriListini()}catch(err){toast(err.message,6000)}return}
  if(t.id==="liSave"){if(!l.nome.trim()){toast("Indica il nome del listino");return}
    t.disabled=true;try{const r=await api("listino_salva",{id:l.id,nome:l.nome,clienteId:l.clienteId,cantiereId:l.cantiereId,validoDal:l.validoDal,validoAl:l.validoAl,note:l.note,attivo:l.attivo,righe:l.righe.map(x=>({articoloId:x.articoloId,um:x.um,prezzo:x.prezzo}))});
      S.liDirty=false;toast("Listino salvato");S.liDraft={id:r.id};await apriListini()}catch(err){toast(err.message,6000);t.disabled=false}}
});

/* ================= Richieste extra: rendicontazione e rapportini senza ore ================= */
const ORIG={cantiere:"Listino cantiere",cliente:"Listino cliente",manuale:"Prezzo a mano",libera:"Riga libera"};
async function caricaRendiconto(qid){
  try{const r=await api("rendiconto",undefined,"&richiesta="+qid);if(!S.qDet||S.qDet.id!==qid)return;S.rend={qid,righe:r.righe,prezzi:r.prezzi,bloccato:r.bloccato,dirty:false};renderRendiconto()}catch(err){toast(err.message)}
}
function renderRendiconto(){
  const box=$("qRend"),R=S.rend;if(!box)return;
  if(!R||R.qid!==S.qDet.id){box.innerHTML=`<p class="note">Caricamento…</p>`;return}
  const ro=R.bloccato,tot=r2(sum(R.righe.map(x=>r2((+x.quantita||0)*(+x.prezzo||0))))),q=S.qDet;
  const gr=o=>R.prezzi.filter(p=>p.origine===o);
  const optg=(o,lab)=>{const L=gr(o);return L.length?`<optgroup label="${lab}">${L.map(p=>`<option value="${o}|${p.articoloId}">${esc(p.codice)} · ${esc(p.descrizione)}${p.prezzo!=null?` — ${esc(n4.format(p.prezzo))} €/${esc(p.um||"")}`:""}</option>`).join("")}</optgroup>`:""};
  let h=`${ro?`<p class="note"><b>Bloccata:</b> la richiesta ha rapportini in fatturazione.</p>`:""}`;
  h+=R.righe.length?`<table class="simple rend"><tr><th>Data esecuzione</th><th>Codice</th><th>Descrizione e note</th><th>Origine</th><th>UM</th><th class="num">Quantità</th><th class="num">Prezzo €</th><th class="num">Importo €</th><th></th></tr>
    ${R.righe.map((x,i)=>`<tr><td>${ro?esc(itDate(x.data)):`<input type="date" class="tbin" data-rdt="${i}" value="${esc(x.data||"")}" style="width:135px" aria-label="Data esecuzione">`}</td><td>${esc(x.codice)}</td>
      <td>${ro?`${esc(x.descrizione)}${x.note?`<br><span class="note">${esc(x.note)}</span>`:""}`:`<input class="tbin" data-rd="${i}" value="${esc(x.descrizione)}" maxlength="255" aria-label="Descrizione"><input class="tbin rnote" data-rn="${i}" value="${esc(x.note||"")}" maxlength="500" placeholder="Note" aria-label="Note">`}</td><td><span class="pill or-${x.origine}" data-ror="${i}">${ORIG[x.origine]}</span></td>
      <td>${ro?esc(x.um):`<input class="tbin" data-ru="${i}" value="${esc(x.um)}" maxlength="10" style="width:56px" aria-label="UM">`}</td>
      <td class="num">${ro?esc(nfC.format(x.quantita)):`<input class="tbin" data-rq="${i}" inputmode="decimal" value="${esc(fmtIn(x.quantita))}" style="width:80px;text-align:right" aria-label="Quantità">`}</td>
      <td class="num">${ro?esc(n4.format(x.prezzo)):`<input class="tbin" data-rp="${i}" inputmode="decimal" value="${esc(fmtIn(x.prezzo))}" style="width:96px;text-align:right" aria-label="Prezzo">`}</td>
      <td class="num"><b data-rimpo="${i}">${nf.format(r2((+x.quantita||0)*(+x.prezzo||0)))}</b></td><td style="text-align:right">${ro?"":`<button class="btn small danger" data-rx="${i}" type="button" aria-label="Togli riga">✕</button>`}</td></tr>`).join("")}
    <tr class="tot"><td colspan="7" style="text-align:right">Totale rendicontazione</td><td class="num"><b id="rdTot">${nf.format(tot)} €</b></td><td></td></tr>
    ${q.importo!=null?`<tr><td colspan="7" style="text-align:right" class="note">Importo della richiesta ${q.categoria==="preventivo"?"(preventivo)":""}</td><td class="num note">${nf.format(q.importo)} €</td><td></td></tr>
    <tr><td colspan="7" style="text-align:right" class="note">Differenza</td><td class="num ${tot>q.importo+0.005?"over":""}" id="rdDiff">${nf.format(r2(tot-q.importo))} €</td><td></td></tr>`:""}</table>`
    :`<p class="note">Nessuna riga. Aggiungi gli articoli del listino (del cantiere o del cliente di fatturazione), articoli con prezzo a mano o righe libere.</p>`;
  if(!ro)h+=`<div class="actions" style="margin-top:10px"><select id="rdArt" aria-label="Articolo da aggiungere" style="max-width:520px">${optg("cantiere","Listino del cantiere")}${optg("cliente","Listino del cliente di fatturazione")}${optg("manuale","Altri articoli (prezzo a mano)")}</select>
    <button class="btn" id="rdAdd" type="button">+ Aggiungi articolo</button><button class="btn" id="rdLib" type="button">+ Riga libera</button>
    <span style="margin-left:auto" id="rdLbl" class="${R.dirty?"dirty":"note"}">${R.dirty?"Modifiche non salvate":""}</span><button class="btn primary" id="rdSave" type="button" ${R.dirty?"":"disabled"}>Salva rendicontazione</button></div>`;
  box.innerHTML=h;
}
function dataRigaNuova(){const L=S.rend.righe;return (L.length&&L[L.length-1].data)||new Date().toISOString().slice(0,10)}
function rendSporco(){S.rend.dirty=true;renderRendiconto()}
function trovaPrezzo(art,orig){return S.rend.prezzi.find(p=>p.articoloId===art&&p.origine===orig)}
$("qWrap").addEventListener("change",e=>{const t=e.target,R=S.rend;if(!R||!t.closest("#qRend"))return;
  const i=+(t.dataset.rd??t.dataset.ru??t.dataset.rq??t.dataset.rp??t.dataset.rdt??t.dataset.rn??-1);if(i<0)return;const x=R.righe[i];
  if(t.dataset.rd!==undefined)x.descrizione=t.value;
  if(t.dataset.rdt!==undefined)x.data=t.value;
  if(t.dataset.rn!==undefined)x.note=t.value;
  if(t.dataset.ru!==undefined)x.um=t.value;
  if(t.dataset.rq!==undefined||t.dataset.rp!==undefined){const v=t.dataset.rp!==undefined?parseImp(t.value):parseNum(t.value);if(isNaN(v)||v<0){toast("Valore non valido");renderRendiconto();return}
    if(t.dataset.rq!==undefined)x.quantita=v;else{x.prezzo=v;if(x.origine==="cantiere"||x.origine==="cliente"){const p=trovaPrezzo(x.articoloId,x.origine);if(p&&Math.abs(p.prezzo-v)>0.00005)x.origine="manuale"}}}
  // aggiorna importi e totali senza ridisegnare (non perde il cursore)
  const R2=S.rend,tot=r2(sum(R2.righe.map(y=>r2((+y.quantita||0)*(+y.prezzo||0)))));R2.dirty=true;
  const im=document.querySelector(`[data-rimpo="${i}"]`);if(im)im.textContent=nf.format(r2((+x.quantita||0)*(+x.prezzo||0)));
  const po=document.querySelector(`[data-ror="${i}"]`);if(po){po.textContent=ORIG[x.origine];po.className="pill or-"+x.origine}
  if($("rdTot"))$("rdTot").textContent=nf.format(tot)+" €";
  if($("rdDiff")){const d=r2(tot-S.qDet.importo);$("rdDiff").textContent=nf.format(d)+" €";$("rdDiff").classList.toggle("over",d>0.005)}
  if($("rdLbl")){$("rdLbl").textContent="Modifiche non salvate";$("rdLbl").className="dirty"}if($("rdSave"))$("rdSave").disabled=false;});
$("qWrap").addEventListener("click",async e=>{const t=e.target.closest("button");if(!t||!S.rend||!S.qDet)return;const R=S.rend;
  if(t.id==="rdAdd"){const [o,id]=$("rdArt").value.split("|"),p=trovaPrezzo(+id,o);if(!p)return;
    R.righe.push({id:0,articoloId:p.articoloId,origine:o,codice:p.codice,descrizione:p.descrizione,um:p.um||"",quantita:1,prezzo:p.prezzo??0,data:dataRigaNuova(),note:""});rendSporco();
    document.querySelector(`[data-rq="${R.righe.length-1}"]`)?.select();if(p.prezzo==null)toast("Articolo senza listino: scrivi il prezzo a mano");return}
  if(t.id==="rdLib"){R.righe.push({id:0,articoloId:0,origine:"libera",codice:"",descrizione:"",um:"",quantita:1,prezzo:0,data:dataRigaNuova(),note:""});rendSporco();document.querySelector(`[data-rd="${R.righe.length-1}"]`)?.focus();return}
  if(t.dataset.rx!==undefined){R.righe.splice(+t.dataset.rx,1);rendSporco();return}
  if(t.id==="rdSave"){if(R.righe.some(x=>!String(x.descrizione).trim())){toast("Ogni riga deve avere una descrizione");return}
    t.disabled=true;try{await api("rendiconto_salva",{richiestaId:R.qid,righe:R.righe});toast("Rendicontazione salvata");await caricaRendiconto(R.qid)}catch(err){toast(err.message,6000);t.disabled=false}return}
  if(t.id==="qRapMan"){const q=S.qDet,cant=ordinaCantieri().filter(c=>richiestaPerCantiere(q,c));
    if(!cant.length){toast("Il cliente non ha cantieri");return}
    let cid=cant[0].id;
    if(cant.length>1){cid=await sceltaCantiere(cant);if(!cid)return}
    else if(!(await ask(`Creare un rapportino senza ore per la richiesta ${q.numero} sul cantiere ${cant[0].cantiere}? Potrai caricare il PDF dalla pagina Rapportini.`,"Crea")))return;
    try{const r=await api("rapportino_manuale",{richiestaId:q.id,cantiereId:cid});toast(`Rapportino ${r.id} creato`);S.rDet=r.id;showView("rapportini")}catch(err){toast(err.message,6000)}}
});
function sceltaCantiere(cant){return new Promise(res=>{const d=$("dlg");$("dlgTxt").innerHTML=`Cantiere del nuovo rapportino (senza ore):<br><select id="dlgSel" style="margin-top:8px;max-width:100%">${cant.map(c=>`<option value="${c.id}">${esc(c.cantiere)}</option>`).join("")}</select>`;
  $("dlgYes").textContent="Crea";const fine=v=>{d.close();$("dlgYes").onclick=$("dlgNo").onclick=null;res(v)};$("dlgYes").onclick=e=>{e.preventDefault();fine(+$("dlgSel").value)};$("dlgNo").onclick=e=>{e.preventDefault();fine(0)};d.showModal()})}

/* ================= Rate da fatturare (admin) ================= */
function apriRate(){
  if(!$("raAnno").value){const o=new Date();$("raAnno").value=o.getFullYear();$("raMese").innerHTML=MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("");$("raMese").value=o.getMonth()+1}
  caricaRate();
}
async function caricaRate(){
  try{S.rate=(await api("rate",undefined,`&anno=${+$("raAnno").value}&mese=${+$("raMese").value}&arretrate=${$("raArr").checked?1:0}`)).rate}catch(err){toast(err.message);return}
  {const cz=$("raAz").value;$("raAz").innerHTML=`<option value="">Tutte</option>`+(S.aziende||[]).map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("")+`<option value="0">— senza azienda —</option>`;$("raAz").value=cz}
  S.rateSel=new Set();const cur=$("raCli").value,M=new Map(S.rate.map(r=>[String(r.clienteFattId),r.clienteFatt]));
  $("raCli").innerHTML=`<option value="">Tutti</option>`+[...M].sort((a,b)=>a[1].localeCompare(b[1],"it")).map(([v,l])=>`<option value="${v}">${esc(l)}</option>`).join("");$("raCli").value=M.has(cur)?cur:"";
  renderRate();
}
const rataKey=r=>r.canoneId+"|"+r.dal;
function rateFiltrate(){const c=$("raCli").value,z=$("raAz").value;return (S.rate||[]).filter(r=>(!c||String(r.clienteFattId)===c)&&(z===""||String(r.aziendaId||0)===z))}
function renderRate(){
  const L=rateFiltrate(),mese=`${MESI[+$("raMese").value-1]} ${$("raAnno").value}`;
  if(!L.length){$("raWrap").innerHTML=`<div class="empty">Nessuna rata da fatturare a ${esc(mese)}. Le rate si calcolano dai cantieri con canone mensile e frequenza di fatturazione (Anagrafiche → Cantieri).</div>`;$("raFatt").disabled=true;return}
  const per=new Map();for(const r of L){const k=(r.aziendaId||0)+"|"+r.clienteFattId;if(!per.has(k))per.set(k,[]);per.get(k).push(r)}
  const daF=L.filter(r=>!r.rataId),tot=sum(daF.map(r=>r.importo)),totF=sum(L.filter(r=>r.rataId).map(r=>r.importoFatturato));
  let h=`<div class="kv" style="max-width:900px"><div><small>Rate da fatturare</small><b>${daF.length}</b></div><div><small>Importo da fatturare</small><b>${nf.format(tot)} €</b></div><div><small>Già fatturate</small><b>${L.length-daF.length} · ${nf.format(totF)} €</b></div></div>
   <div class="cardwide"><table class="list rate"><thead><tr><th><input type="checkbox" id="raAll" aria-label="Seleziona tutte" ${daF.length&&daF.every(r=>S.rateSel.has(rataKey(r)))?"checked":""}></th><th>Cantiere</th><th>Periodo</th><th>Frequenza</th><th class="num">Canone mensile</th><th class="num">Mesi</th><th class="num">Importo €</th><th>Stato</th><th></th></tr></thead><tbody>`;
  for(const [,G] of per){
    h+=`<tr class="grprow"><td colspan="9"><b>${esc(G[0].clienteFatt)}</b> <span class="note">· ${G.length} ${G.length===1?"rata":"rate"} · da fatturare ${nf.format(sum(G.filter(r=>!r.rataId).map(r=>r.importo)))} €</span></td></tr>`;
    for(const r of G){const k=rataKey(r),per=`${ymTxt(Math.floor(+r.dal.slice(0,4)*12+ +r.dal.slice(5,7)-1))}${r.mesi>1?" – "+ymTxt(Math.floor(+r.al.slice(0,4)*12+ +r.al.slice(5,7)-1)):""}`;
      h+=`<tr class="${r.rataId?"fatta":""}"><td>${r.rataId?"":`<input type="checkbox" data-rk="${esc(k)}" ${S.rateSel.has(k)?"checked":""} aria-label="Seleziona">`}</td>
        <td>${esc(r.cantiere)}${r.canoneDesc?` <span class="pill">${esc(r.canoneDesc)}</span>`:""}<br><span class="note">${r.contratto?"Contratto "+esc(r.contratto)+" · ":""}${r.codiceProject?esc(r.codiceProject)+" · ":""}${esc(r.destinazione)}${r.cliente!==r.clienteFatt?" · cliente "+esc(r.cliente):""}</span></td>
        <td>${per}${r.arretrata?` <span class="pill rin-scad">arretrata (${MESI3[r.mese-1]} ${r.anno})</span>`:""}${(r.calcolo||[]).length?`<div class="rcalc"><b>Quota parte</b> (canone mensile ÷ ore budget del mese × ore budget del periodo):${r.calcolo.map(x=>`<br>${esc(x.testo||"")}`).join("")}</div>`:""}</td><td>${esc(r.frequenza)}${r.fatturazione?`<br><span class="note">${esc(r.fatturazione)}</span>`:""}</td>
        <td class="num">${nf.format(r.canone)}</td><td class="num">${r.mesi}</td>
        <td class="num">${r.rataId?`<b>${nf.format(r.importoFatturato)}</b>`:`<input class="tbin" data-rimp="${esc(k)}" inputmode="decimal" value="${esc(fmtIn(r.importoMod??r.importo))}" style="width:100px;text-align:right" aria-label="Importo">`}</td>
        <td>${r.rataId?`<span class="rs rs-fatturato">Fatturata</span><br><span class="note">n. ${esc(r.numeroFattura)}${r.dataFattura?" del "+esc(itDate(r.dataFattura)):""}</span>`:`<span class="rs rs-in_corso">Da fatturare</span>`}</td>
        <td style="text-align:right">${r.rataId?`<button class="btn small" data-rann="${r.rataId}">Annulla</button>`:""}</td></tr>`}
  }
  $("raWrap").innerHTML=h+`</tbody></table></div><p class="note">Le rate partono dal mese di inizio del cantiere; anticipata = fattura nel primo mese del periodo, posticipata = nell'ultimo. Il canone è sempre mensile: se inizia o finisce a metà mese, quel mese è in <b>quota parte</b> = canone ÷ ore di budget previste nel mese intero × ore di budget previste nei giorni del canone (festivi secondo la regola del cantiere; senza budget ore si usano i giorni di calendario). Le rate sono raggruppate per cliente di fatturazione (del contratto, altrimenti del cantiere). L'importo si può correggere prima di segnare la rata come fatturata.</p>`;
  $("raFatt").disabled=!S.rateSel.size;$("raFatt").textContent=S.rateSel.size?`Segna fatturate (${S.rateSel.size})`:"Segna fatturate le selezionate";
}
["raAnno","raMese","raArr"].forEach(id=>$(id).addEventListener("change",caricaRate));$("raCli").addEventListener("change",()=>{S.rateSel.clear();renderRate()});$("raAz").addEventListener("change",()=>{S.rateSel.clear();renderRate()});
$("raWrap").addEventListener("change",e=>{const t=e.target;
  if(t.id==="raAll"){rateFiltrate().filter(r=>!r.rataId).forEach(r=>t.checked?S.rateSel.add(rataKey(r)):S.rateSel.delete(rataKey(r)));renderRate();return}
  if(t.dataset.rk){t.checked?S.rateSel.add(t.dataset.rk):S.rateSel.delete(t.dataset.rk);$("raFatt").disabled=!S.rateSel.size;$("raFatt").textContent=S.rateSel.size?`Segna fatturate (${S.rateSel.size})`:"Segna fatturate le selezionate";return}
  if(t.dataset.rimp){const r=S.rate.find(x=>rataKey(x)===t.dataset.rimp),v=parseImp(t.value);if(isNaN(v)||v<0){toast("Importo non valido");t.value=fmtIn(r.importoMod??r.importo);return}r.importoMod=v;t.value=fmtIn(v)}});
$("raWrap").addEventListener("click",async e=>{const b=e.target.closest("[data-rann]");if(!b)return;
  if(!(await ask("Annullare la fatturazione di questa rata? Tornerà tra le rate da fatturare.","Annulla fatturazione")))return;
  try{await api("rata_annulla",{id:+b.dataset.rann});toast("Fatturazione annullata");caricaRate()}catch(err){toast(err.message)}});
$("raFatt").onclick=()=>{const L=S.rate.filter(r=>S.rateSel.has(rataKey(r)));if(!L.length)return;
  const cli=new Set(L.map(r=>r.clienteFattId)),az=new Set(L.map(r=>r.aziendaId||0));
  if(az.has(0)){toast("Alcune rate selezionate sono di cantieri senza azienda: indicala nell'anagrafica del cantiere.",7000);return}
  if(az.size>1){toast("Le rate selezionate sono di aziende diverse (IGSA e IGSA FM): una fattura è emessa da una sola azienda.",7000);return}
  if(cli.size>1){toast(`Le rate selezionate sono di ${cli.size} clienti di fatturazione diversi: ogni fattura va a un solo cliente.`,7000);return}
  $("raInfo").innerHTML=`${L.length} ${L.length===1?"rata":"rate"} per ${nf.format(sum(L.map(r=>r.importoMod??r.importo)))} € · ${esc(L[0].clienteFatt)}`;
  $("raNum").value="";$("raData").value=new Date().toISOString().slice(0,10);$("raDlg").showModal();$("raNum").focus()};
$("raNo").onclick=()=>$("raDlg").close();
$("raForm").addEventListener("submit",async e=>{e.preventDefault();const L=S.rate.filter(r=>S.rateSel.has(rataKey(r)));
  try{await api("rate_fattura",{numero:$("raNum").value.trim(),data:$("raData").value,rate:L.map(r=>({canoneId:r.canoneId,cantiereId:r.cantiereId,dal:r.dal,importo:r.importoMod??r.importo}))});$("raDlg").close();toast(`${L.length} ${L.length===1?"rata segnata come fatturata":"rate segnate come fatturate"}`);caricaRate()}catch(err){toast(err.message,6000)}});
$("raXls").onclick=()=>{if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const y=$("raAnno").value,m=$("raMese").value,aoa=[[`Rate da fatturare ${MESI[m-1]} ${y}`],[],["Azienda","Cliente di fatturazione","Cliente","Contratto","Destinazione","Codice project","Cantiere","Periodo dal","Periodo al","Frequenza","Modalità","Canone mensile","Mesi","Importo","Stato","Numero fattura","Data fattura","Calcolo quota parte"]];
  for(const r of rateFiltrate())aoa.push([r.azienda,r.clienteFatt,r.cliente,r.contratto||"",r.destinazione,r.codiceProject,r.cantiere,r.dalEff||r.dal,r.alEff||r.al,r.frequenza,r.fatturazione,r.canone,r.mesi,r.rataId?r.importoFatturato:(r.importoMod??r.importo),r.rataId?"Fatturata":(r.arretrata?"Arretrata":"Da fatturare"),r.numeroFattura,r.dataFattura,(r.calcolo||[]).map(x=>x.testo).join(" | ")]);
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Rate");XLSX.writeFile(wb,`Rate_da_fatturare_${y}_${String(m).padStart(2,"0")}.xlsx`)};

/* ================= Contabilità analitica (admin) ================= */
function apriAnalitica(){
  if(!$("anAnno").value){const o=new Date();$("anAnno").value=o.getFullYear();$("anMese").innerHTML=`<option value="0">Tutto l'anno</option>`+MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("");$("anMese").value=o.getMonth()+1}
  caricaAnalitica();
}
async function caricaAnalitica(){
  try{const r=await api("analitica",undefined,`&anno=${+$("anAnno").value}&mese=${+$("anMese").value}`);S.an=r}catch(err){toast(err.message);return}
  const sel=(id,M,tutti)=>{const cur=$(id).value;$(id).innerHTML=`<option value="">${tutti}</option>`+[...M].filter(([v])=>v&&v!=="0").sort((a,b)=>a[1].localeCompare(b[1],"it")).map(([v,l])=>`<option value="${v}">${esc(l)}</option>`).join("");$(id).value=M.has(cur)?cur:""};
  const mv=S.an.movimenti;
  sel("anAz",new Map(mv.map(x=>[String(x.aziendaId),x.azienda])),"Tutte");
  sel("anCli",new Map(mv.map(x=>[String(x.clienteId),x.cliente])),"Tutti");sel("anDest",new Map(mv.map(x=>[String(x.destinazioneId),x.destinazione])),"Tutte");
  sel("anCant",new Map(mv.map(x=>[String(x.cantiereId),x.cantiere])),"Tutti");sel("anArea",new Map(mv.map(x=>[String(x.areaId),x.area])),"Tutte");
  renderAnalitica();
}
function movFiltrati(){const z=$("anAz").value,c=$("anCli").value,d=$("anDest").value,k=$("anCant").value,a=$("anArea").value;
  return S.an.movimenti.filter(x=>(!z||String(x.aziendaId)===z)&&(!c||String(x.clienteId)===c)&&(!d||String(x.destinazioneId)===d)&&(!k||String(x.cantiereId)===k)&&(!a||String(x.areaId)===a))}
function renderAnalitica(){
  const m=+$("anMese").value,y=+$("anAnno").value,info=m?S.an.mesi[m]:null,chiuso=info&&info.chiuso,L=movFiltrati(),vista=$("anVista").value;
  $("anGen").disabled=!m||chiuso;$("anMov").disabled=false;$("anChiudi").disabled=!m;$("anChiudi").textContent=chiuso?"Riapri mese":"Chiudi mese";
  const ric=sum(L.filter(x=>x.tipo==="ricavo").map(x=>x.importo)),cos=sum(L.filter(x=>x.tipo==="costo").map(x=>x.importo));
  let h=`<div class="kv" style="max-width:1000px"><div><small>Ricavi</small><b>${nf.format(ric)} €</b></div><div><small>Costi</small><b>${nf.format(cos)} €</b></div><div><small>Margine</small><b class="${ric-cos<0?"over":""}">${nf.format(r2(ric-cos))} €</b></div>
    <div><small>${m?MESI[m-1]+" "+y:"Anno "+y}</small><b style="font-size:13px">${m?(chiuso?`🔒 chiuso${info.chiusoDa?" da "+esc(info.chiusoDa):""}`:info&&info.generato?`ricavi generati il ${esc(itDateTime(info.generato))}`:"ricavi non ancora generati"):Object.values(S.an.mesi).filter(x=>x.chiuso).length+" mesi chiusi"}</b></div></div>`;
  if(S.anAvvisi&&S.anAvvisi.ym===y*100+m)h+=S.anAvvisi.html;
  if(!L.length){$("anWrap").innerHTML=h+`<div class="empty">Nessun movimento. ${m?`Premi <b>Genera ricavi del mese</b> per scrivere la quota mensile del canone di ogni cantiere attivo (dall'anagrafica cantieri), oppure aggiungi un movimento.`:"Scegli un mese per generare i ricavi."}</div>`;return}
  if(vista==="mov"){
    h+=`<div class="cardwide"><table class="list"><thead><tr><th>Mese</th><th>Conto</th><th>Cliente · cantiere</th><th>Attributi</th><th>Descrizione</th><th>Origine</th><th class="num">Ricavi €</th><th class="num">Costi €</th></tr></thead><tbody>
      ${L.map(x=>`<tr class="${x.origine==="manuale"?"click":""}" data-mv="${x.id}"><td>${MESI3[x.mese-1]} ${x.anno}</td><td>${esc(x.contoCodice)} ${esc(x.conto)}</td><td>${x.azienda?`<b class="az">${esc(x.azienda)}</b> `:""}${esc(x.cliente||"—")}<br><span class="note">${esc(x.cantiere)}${x.codiceProject?" · "+esc(x.codiceProject):""}</span></td>
        <td class="note">${[x.clienteFatt&&x.clienteFatt!==x.cliente?"fatt. "+x.clienteFatt:"",x.destinazione,x.servizio,x.area?"area "+x.area:"",TIPOLOGIE[x.tipologia]||""].filter(Boolean).map(esc).join(" · ")}</td>
        <td>${esc(x.descrizione)}</td><td><span class="pill">${x.origine}</span></td>
        <td class="num">${x.tipo==="ricavo"?nf.format(x.importo):""}</td><td class="num">${x.tipo==="costo"?nf.format(x.importo):""}</td></tr>`).join("")}</tbody>
      <tfoot><tr><td colspan="6">${L.length} movimenti · clic sui movimenti manuali per modificarli</td><td class="num">${nf.format(ric)}</td><td class="num">${nf.format(cos)}</td></tr></tfoot></table></div>`;
  }else if(vista==="conti"){
    const M=new Map();for(const x of L){const k=x.contoId;if(!M.has(k))M.set(k,{cod:x.contoCodice,nome:x.conto,tipo:x.tipo,imp:0,n:0});const g=M.get(k);g.imp+=x.importo;g.n++}
    h+=`<div class="cardwide" style="max-width:900px"><table class="list"><thead><tr><th>Conto</th><th>Tipo</th><th class="num">Movimenti</th><th class="num">Importo €</th></tr></thead><tbody>
      ${[...M.values()].sort((a,b)=>(a.tipo===b.tipo?0:a.tipo==="ricavo"?-1:1)||a.cod.localeCompare(b.cod)).map(g=>`<tr><td>${esc(g.cod)} · ${esc(g.nome)}</td><td>${g.tipo==="ricavo"?"Ricavo":"Costo"}</td><td class="num">${g.n}</td><td class="num">${nf.format(g.imp)}</td></tr>`).join("")}</tbody></table></div>`;
  }else{
    const M=new Map();for(const x of L){const k=x.cantiereId+"|"+x.aziendaId;if(!M.has(k))M.set(k,{az:x.azienda,cli:x.cliente,dest:x.destinazione,cant:x.cantiere||"(senza cantiere)",proj:x.codiceProject,r:0,c:0});const g=M.get(k);x.tipo==="ricavo"?g.r+=x.importo:g.c+=x.importo}
    h+=`<div class="cardwide"><table class="list"><thead><tr><th>Azienda</th><th>Cliente</th><th>Destinazione</th><th>Cantiere</th><th class="num">Ricavi €</th><th class="num">Costi €</th><th class="num">Margine €</th><th class="num">Margine %</th></tr></thead><tbody>
      ${[...M.values()].sort((a,b)=>String(a.cli).localeCompare(String(b.cli),"it")||a.cant.localeCompare(b.cant,"it")).map(g=>`<tr><td>${esc(g.az)}</td><td>${esc(g.cli)}</td><td>${esc(g.dest)}</td><td>${esc(g.cant)}${g.proj?`<br><span class="note">${esc(g.proj)}</span>`:""}</td>
        <td class="num">${nf.format(g.r)}</td><td class="num">${nf.format(g.c)}</td><td class="num ${g.r-g.c<0?"over":""}">${nf.format(r2(g.r-g.c))}</td><td class="num">${g.r?nfC.format(r2((g.r-g.c)/g.r*100))+" %":"—"}</td></tr>`).join("")}</tbody>
      <tfoot><tr><td colspan="4">${M.size} cantieri</td><td class="num">${nf.format(ric)}</td><td class="num">${nf.format(cos)}</td><td class="num">${nf.format(r2(ric-cos))}</td><td class="num">${ric?nfC.format(r2((ric-cos)/ric*100))+" %":"—"}</td></tr></tfoot></table></div>`;
  }
  $("anWrap").innerHTML=h+`<p class="note">I ricavi da canone sono scritti per competenza: ogni mese riceve la quota mensile del canone, anche se la fattura è trimestrale o semestrale. Ogni movimento porta con sé cliente, cliente di fatturazione, destinazione, servizio, area e tipologia del cantiere al momento della generazione.</p>`;
}
["anAnno","anMese"].forEach(id=>$(id).addEventListener("change",caricaAnalitica));["anAz","anCli","anDest","anCant","anArea","anVista"].forEach(id=>$(id).addEventListener("change",renderAnalitica));
$("anGen").onclick=async()=>{const m=+$("anMese").value,y=+$("anAnno").value;
  if(!(await ask(`Generare i ricavi da canone di ${MESI[m-1]} ${y}? I movimenti da canone già presenti nel mese vengono riscritti con i dati attuali dei cantieri; i movimenti manuali restano.`,"Genera")))return;
  try{const r=await api("analitica_genera",{anno:y,mese:m});toast(`${r.n} cantieri · ${nf.format(r.totale)} € di ricavi scritti`,5000);caricaAnalitica()}catch(err){toast(err.message,6000)}};
$("anChiudi").onclick=async()=>{const m=+$("anMese").value,y=+$("anAnno").value,ch=S.an.mesi[m]&&S.an.mesi[m].chiuso;
  if(!(await ask(ch?`Riaprire ${MESI[m-1]} ${y}? Si potranno di nuovo modificare i movimenti.`:`Chiudere ${MESI[m-1]} ${y}? I movimenti non saranno più modificabili finché non riapri il mese.`,ch?"Riapri":"Chiudi")))return;
  try{await api("analitica_chiudi",{anno:y,mese:m,chiuso:ch?0:1});toast(ch?"Mese riaperto":"Mese chiuso");caricaAnalitica()}catch(err){toast(err.message)}};
function apriMovimento(x){
  const y=+$("anAnno").value,m=+$("anMese").value||new Date().getMonth()+1;
  $("mvTit").textContent=x?"Modifica movimento":"Nuovo movimento di analitica";
  $("mvMese").value=x?`${x.anno}-${String(x.mese).padStart(2,"0")}`:`${y}-${String(m).padStart(2,"0")}`;
  $("mvConto").innerHTML=S.conti.filter(c=>c.attivo||(x&&c.id===x.contoId)).map(c=>`<option value="${c.id}">${esc(c.codice)} · ${esc(c.descrizione)} (${c.tipo})</option>`).join("");
  if(x)$("mvConto").value=x.contoId;else{const c=S.conti.find(c=>c.tipo==="costo"&&c.attivo);if(c)$("mvConto").value=c.id}
  $("mvCant").innerHTML=`<option value="0">— nessun cantiere —</option>`+ordinaCantieri().map(c=>`<option value="${c.id}">${esc(c.cliente)} · ${esc(c.cantiere)}</option>`).join("");$("mvCant").value=x?x.cantiereId:($("anCant").value||0);
  
  $("mvImp").value=x?fmtIn(Math.abs(x.importo)):"";$("mvNeg").checked=!!(x&&x.importo<0);$("mvDesc").value=x?x.descrizione:"";$("mvDel").hidden=!x;S.mvEdit=x;$("mvDlg").showModal();$("mvImp").focus();
}
$("anMov").onclick=()=>apriMovimento(null);
$("anWrap").addEventListener("click",e=>{const tr=e.target.closest("tr.click[data-mv]");if(!tr)return;apriMovimento(S.an.movimenti.find(x=>x.id===+tr.dataset.mv))});
$("mvNo").onclick=()=>$("mvDlg").close();
$("mvDel").onclick=async()=>{if(!(await ask("Eliminare il movimento?","Elimina")))return;try{await api("movimento_elimina",{id:S.mvEdit.id});$("mvDlg").close();toast("Movimento eliminato");caricaAnalitica()}catch(err){toast(err.message,6000)}};
$("mvForm").addEventListener("submit",async e=>{e.preventDefault();const [y,m]=$("mvMese").value.split("-").map(Number),v=parseImp($("mvImp").value);
  if(isNaN(v)||v<=0){toast("Importo non valido");return}
  try{await api("movimento_salva",{id:S.mvEdit?S.mvEdit.id:0,anno:y,mese:m,contoId:+$("mvConto").value,cantiereId:+$("mvCant").value,aziendaId:+$("mvAz").value,importo:v,negativo:$("mvNeg").checked?1:0,descrizione:$("mvDesc").value.trim()});
    $("mvDlg").close();toast("Movimento salvato");caricaAnalitica()}catch(err){toast(err.message,6000)}});
$("anXls").onclick=()=>{if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const y=$("anAnno").value,m=+$("anMese").value,aoa=[[`Contabilità analitica ${m?MESI[m-1]+" ":""}${y}`],[],["Anno","Mese","Azienda","Codice conto","Conto","Tipo","Cliente","Cliente di fatturazione","Destinazione","Codice project","Cantiere","Servizio","Area","Tipologia","Descrizione","Origine","Importo"]];
  for(const x of movFiltrati())aoa.push([x.anno,x.mese,x.azienda,x.contoCodice,x.conto,x.tipo,x.cliente,x.clienteFatt,x.destinazione,x.codiceProject,x.cantiere,x.servizio,x.area,TIPOLOGIE[x.tipologia]||"",x.descrizione,x.origine,x.importo]);
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Analitica");XLSX.writeFile(wb,`Analitica_${y}${m?"_"+String(m).padStart(2,"0"):""}.xlsx`)};


/* ================= Elenchi a discesa con ricerca =================
   Ogni <select> con molte voci viene affiancato da un campo con ricerca per lettere della descrizione.
   Il <select> originale resta nel documento (nascosto): valore, eventi "change" e codice esistente funzionano come prima. */
const SS_MIN=9;
const ssNorm=t=>String(t||"").normalize("NFD").replace(/[̀-ͯ]/g,"").toLowerCase();
const ssProto=Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,"value"),ssIdx=Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,"selectedIndex");
let ssAperto=null;
function ssEtichetta(sel){const o=sel.options[sel.selectedIndex];return o?o.textContent:""}
function ssAggiorna(sel){const b=sel._ssBtn;if(!b)return;b.textContent=ssEtichetta(sel)||" ";b.disabled=sel.disabled;b.title=b.textContent;
  b.classList.toggle("on",sel.classList.contains("on"));b.parentElement.hidden=sel.hidden}
function ssPotenzia(sel){
  if(sel._ssBtn||sel.multiple||sel.dataset.nosearch||sel.options.length<SS_MIN)return;
  const w=document.createElement("span");w.className="ss";const b=document.createElement("button");b.type="button";b.className="ss-btn";
  b.setAttribute("aria-haspopup","listbox");const lab=sel.labels&&sel.labels[0];b.setAttribute("aria-label",sel.getAttribute("aria-label")||(lab?lab.textContent.trim():"Scegli"));
  if(sel.style.cssText)w.style.cssText=sel.style.cssText;
  w.appendChild(b);sel.after(w);sel.classList.add("ss-native");sel._ssBtn=b;
  if(sel.required){sel.required=false;sel.dataset.req="1"}   // un campo nascosto obbligatorio bloccherebbe l'invio del modulo
  Object.defineProperty(sel,"value",{configurable:true,get(){return ssProto.get.call(this)},set(v){ssProto.set.call(this,v);ssAggiorna(this)}});
  Object.defineProperty(sel,"selectedIndex",{configurable:true,get(){return ssIdx.get.call(this)},set(v){ssIdx.set.call(this,v);ssAggiorna(this)}});
  new MutationObserver(()=>ssAggiorna(sel)).observe(sel,{childList:true,subtree:true,attributes:true,attributeFilter:["disabled","hidden","class"]});
  sel.addEventListener("change",()=>ssAggiorna(sel));
  b.addEventListener("click",e=>{e.stopPropagation();ssAperto&&ssAperto.sel===sel?ssChiudi():ssApri(sel)});
  b.addEventListener("keydown",e=>{if(e.key==="ArrowDown"||e.key==="Enter"||(e.key.length===1&&!e.ctrlKey&&!e.metaKey)){e.preventDefault();ssApri(sel,e.key.length===1?e.key:"")}});
  if(lab)lab.addEventListener("click",e=>{if(e.target===lab){e.preventDefault();b.focus()}});
  ssAggiorna(sel);
}
function ssApri(sel,iniziale=""){
  ssChiudi();const b=sel._ssBtn,host=sel.closest("dialog")||document.body,p=document.createElement("div");p.className="ss-pop";
  p.innerHTML=`<input type="search" class="ss-q" placeholder="Cerca…" aria-label="Cerca" autocomplete="off"><ul role="listbox"></ul>`;host.appendChild(p);
  const r=b.getBoundingClientRect(),hDisp=window.innerHeight-r.bottom-8,su=hDisp<220&&r.top>hDisp;
  p.style.left=Math.max(4,Math.min(r.left,window.innerWidth-Math.max(r.width,280)-4))+"px";p.style.minWidth=Math.max(r.width,280)+"px";
  if(su)p.style.bottom=(window.innerHeight-r.top+2)+"px";else p.style.top=(r.bottom+2)+"px";
  p.style.maxHeight=Math.min(380,(su?r.top:hDisp)-6)+"px";
  const q=p.querySelector(".ss-q"),ul=p.querySelector("ul");let att=-1,voci=[];
  const disegna=()=>{const parole=ssNorm(q.value).split(/\s+/).filter(Boolean);let h="",gr=null;voci=[];
    for(const o of sel.options){const t=o.textContent,g=o.parentElement.tagName==="OPTGROUP"?o.parentElement.label:null;
      if(parole.length&&!parole.every(w=>ssNorm(t+" "+(g||"")).includes(w)))continue;
      if(g!==gr){gr=g;if(g)h+=`<li class="ss-g">${esc(g)}</li>`}
      voci.push(o);h+=`<li role="option" data-i="${voci.length-1}" class="${o.selected?"sel":""}${o.disabled?" dis":""}" aria-selected="${o.selected}">${esc(t)||"&nbsp;"}</li>`}
    ul.innerHTML=h||`<li class="ss-vuoto">Nessuna voce trovata</li>`;att=Math.max(0,voci.findIndex(o=>o.selected));if(parole.length)att=0;evid()};
  const evid=()=>{ul.querySelectorAll("li.act").forEach(x=>x.classList.remove("act"));const li=ul.querySelector(`li[data-i="${att}"]`);if(!li)return;li.classList.add("act");
    // scorrimento solo dentro l'elenco (scrollIntoView farebbe scorrere anche la pagina)
    if(li.offsetTop<ul.scrollTop)ul.scrollTop=li.offsetTop;else if(li.offsetTop+li.offsetHeight>ul.scrollTop+ul.clientHeight)ul.scrollTop=li.offsetTop+li.offsetHeight-ul.clientHeight};
  const scegli=i=>{const o=voci[i];if(!o||o.disabled)return;ssChiudi();b.focus();if(o.value!==sel.value||!o.selected){sel.value=o.value;sel.dispatchEvent(new Event("input",{bubbles:true}));sel.dispatchEvent(new Event("change",{bubbles:true}))}};
  q.addEventListener("input",disegna);
  q.addEventListener("keydown",e=>{if(e.key==="ArrowDown"){e.preventDefault();att=Math.min(voci.length-1,att+1);evid()}else if(e.key==="ArrowUp"){e.preventDefault();att=Math.max(0,att-1);evid()}
    else if(e.key==="Enter"){e.preventDefault();scegli(att)}else if(e.key==="Escape"){e.preventDefault();e.stopPropagation();ssChiudi();b.focus()}else if(e.key==="Tab"){ssChiudi()}});
  ul.addEventListener("mousedown",e=>e.preventDefault());
  ul.addEventListener("mousemove",e=>{const li=e.target.closest("li[data-i]");if(li&&+li.dataset.i!==att){att=+li.dataset.i;ul.querySelectorAll("li.act").forEach(x=>x.classList.remove("act"));li.classList.add("act")}});
  ul.addEventListener("click",e=>{const li=e.target.closest("li[data-i]");if(li)scegli(+li.dataset.i)});
  p.addEventListener("click",e=>e.stopPropagation());
  const posiziona=()=>{const r=b.getBoundingClientRect();if(r.bottom<0||r.top>window.innerHeight){ssChiudi();return}
    const hDisp=window.innerHeight-r.bottom-8,su=hDisp<220&&r.top>hDisp;p.style.left=Math.max(4,Math.min(r.left,window.innerWidth-Math.max(r.width,280)-4))+"px";
    p.style.top=su?"":(r.bottom+2)+"px";p.style.bottom=su?(window.innerHeight-r.top+2)+"px":"";p.style.maxHeight=Math.min(380,(su?r.top:hDisp)-6)+"px"};
  ssAperto={sel,p,posiziona};q.value=iniziale;disegna();q.focus({preventScroll:true});
}
function ssChiudi(){if(ssAperto){ssAperto.p.remove();ssAperto=null}}
document.addEventListener("click",()=>ssChiudi());
window.addEventListener("resize",()=>ssChiudi());
document.addEventListener("scroll",e=>{if(ssAperto&&!ssAperto.p.contains(e.target))ssAperto.posiziona()},true);
let ssPend=false;
function ssScansiona(){ssPend=false;document.querySelectorAll("select:not(.ss-native)").forEach(ssPotenzia)}
new MutationObserver(()=>{if(!ssPend){ssPend=true;requestAnimationFrame(ssScansiona)}}).observe(document.body,{childList:true,subtree:true});
ssScansiona();


/* ================= Sola lettura generica =================
   Nelle sezioni in sola lettura i campi sono disabilitati e i pulsanti che modificano sono nascosti;
   restano filtri, ricerca, navigazione, apertura dei dettagli e Scarica Excel. Il server comunque rifiuta le modifiche. */
const RO_OK='.back,[data-tk],[data-id],[data-li],[data-doc],[data-docopen],[data-dk],[data-tottog],.ss-btn,.gbtn,#lApri,#lChiudi,#bExpand,#bCollapse,#bReset,#fyPrev,#fyNext,#mPrev,#mNext,[data-rapst],[data-fatt],[data-rstato],#rBack,#qBack,#bTutti,#rBackQ,[data-gor],[data-goq]';
let roVista=null,roObs=null;
function bloccaSezione(sec){
  sec.querySelectorAll("input,select,textarea").forEach(el=>{if(el.closest(".toolbar .filters,.lhead")||el.type==="search"||el.dataset.libero)return;if(!el.disabled){el.disabled=true;el.dataset.ro="1"}});
  sec.querySelectorAll("button,label.btn").forEach(b=>{if(b.matches(RO_OK)||b.closest(".toolbar .filters")||/Scarica|Excel/i.test(b.textContent))return;if(b.closest(".lhead")&&!b.classList.contains("primary"))return;if(!b.hidden){b.hidden=true;b.dataset.ro="1"}});
}
function impostaSolaLettura(v){
  if(roObs){roObs.disconnect();roObs=null}
  const f=VIEW_FUNZ[v],sec=$("v-"+v);
  document.querySelectorAll("[data-ro]").forEach(el=>{if(el.tagName==="BUTTON"||el.tagName==="LABEL")el.hidden=false;else el.disabled=false;delete el.dataset.ro});
  const ro=!!f&&f[0]!=="#"&&perm(f)==="L"&&v!=="previsto"&&v!=="oredip"&&v!=="ctrlcant"&&v!=="confronto";   // report puri: in sola lettura restano usabili
  document.body.classList.toggle("sola-lettura",ro);
  banner(ro?"Sola lettura: puoi consultare questa sezione ma non modificarla.":"");
  if(!ro||!sec)return;
  bloccaSezione(sec);
  let pend=false;roObs=new MutationObserver(()=>{if(pend)return;pend=true;requestAnimationFrame(()=>{pend=false;bloccaSezione(sec)})});
  roObs.observe(sec,{childList:true,subtree:true});
}

/* ================= Impostazioni → Permessi (solo admin) ================= */
/* ================= Personale → Ore paghe =================
   Dati: dai soli cantieri Controllati dell'azienda. Ore ordinarie per cantiere e giorno; giustificativi (ore) e ore con codice (es. notturno N) restano nel loro giorno.
   "Prepara per paghe": ridistribuisce le ore ordinarie del mese di ogni dipendente in modo omogeneo (a quarti d'ora), prima sui feriali
   (sabato compreso per chi lo ha in orario), poi sabati, poi domeniche e festivi; massimo 12 ore al giorno; totali per cantiere invariati. */
const PG_MAX=12,GG2=["Do","Lu","Ma","Me","Gi","Ve","Sa"];
function apriPaghe(){
  if(!$("pgAnno").value){const o=new Date();$("pgAnno").value=o.getFullYear();$("pgMese").innerHTML=MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("");$("pgMese").value=o.getMonth()+1}
  $("pgAz").innerHTML=(S.aziende||[]).filter(a=>a.id===S.user.aziendaId).map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("");
  caricaPaghe();
}
async function caricaPaghe(){
  if(S.pgDirty&&!(await ask("Ci sono modifiche non salvate alle ore paghe. Vuoi scartarle?","Scarta")))return;
  if(!$("pgAz").value){$("pgWrap").innerHTML=`<div class="empty">Nessuna azienda: creala in Impostazioni → Tabelle e parametri → Aziende.</div>`;return}
  try{S.pg=await api("paghe",undefined,`&anno=${+$("pgAnno").value}&mese=${+$("pgMese").value}&azienda=${+$("pgAz").value}`)}catch(err){toast(err.message);return}
  S.pg.y=+$("pgAnno").value;S.pg.m=+$("pgMese").value;S.pgDirty=false;
  // versione di lavoro: ore ordinarie preparate (se salvate) altrimenti originali
  const sv=S.pg.salvato&&S.pg.salvato.dati||{};
  for(const d of S.pg.dipendenti)for(const c of d.cantieri){const k=pgKey(d,c);c.pg=(sv[k]&&sv[k].length===S.pg.giorni)?sv[k].slice():c.ord.slice()}
  renderPaghe();
}
const pgKey=(d,c)=>`${d.id||d.nome}|${c.cantiereId}`;
function pgFest(i){const n=dn(S.pg.y,S.pg.m,i+1);return festivoGenerale(n)}
function pgWd(i){return (wd(dn(S.pg.y,S.pg.m,i+1))+1)%7}   // 0 = domenica … 6 = sabato
function pgTier(d,i){const w=pgWd(i);if(pgFest(i)||w===0)return 3;if(w===6&&!d.sabato)return 2;return 1}
function pgGiorno(d){   // per ogni giorno: ore fisse (notturno, permessi), giornata di assenza, ore di contratto
  const nd=S.pg.giorni,fix=new Array(nd).fill(0),ass=new Array(nd).fill(false),base=new Array(nd).fill(0),orig=new Array(nd).fill(0);
  for(const i of Object.keys(d.assenze||{}))ass[+i]=true;
  for(const c of d.cantieri){c.base.forEach((h,i)=>base[i]+=h);c.ord.forEach((h,i)=>orig[i]+=h);
    for(const [g,arr] of Object.entries(c.giust)){const gi=giustDi(g);arr.forEach((h,i)=>{if(!h)return;if(gi&&gi.tipo==="giornata")ass[i]=true;else fix[i]+=h})}}
  return {fix,ass,base,orig};
}
/* Ridistribuzione (in quarti d'ora):
   1) le ore vanno sui giorni feriali di contratto (sabato compreso se è in orario) fino alle ore di contratto del giorno;
   2) le ore in più si spalmano in modo uniforme sui feriali, prima quelli di contratto (max 12 h), poi sabati, poi domeniche/festivi;
   chi non ha giorni feriali di contratto: le ore restano sui giorni lavorati e quelle di sabato/domenica/festivi passano al feriale più vicino.
   Restano fermi notturni, permessi e giorni di assenza; il totale del mese di ogni cantiere non cambia. */
function preparaDip(d){
  const nd=S.pg.giorni,{fix,ass,base,orig}=pgGiorno(d),I=[...Array(nd).keys()];
  const Q=c=>Math.round(sum(c.ord)*4);
  let tot=sum(d.cantieri.map(Q));const g=new Array(nd).fill(0);
  if(!tot){d.cantieri.forEach(c=>c.pg=new Array(nd).fill(0));return {avviso:""}}
  const ok=i=>d.attivo[i]&&!ass[i],cap=i=>Math.max(0,PG_MAX*4-Math.round(fix[i]*4)),b4=i=>Math.round(base[i]*4);
  const giorniContratto=I.filter(i=>ok(i)&&b4(i)>0);
  // un quarto d'ora alla volta al giorno con il valore chiave più basso; un giorno ancora vuoto si apre con un blocco (blocco(i) quarti), non con uno spezzone
  const lavorati=I.filter(i=>orig[i]>0),vic=i=>lavorati.length?Math.min(...lavorati.map(k=>Math.abs(k-i))):0;
  const riempi=(G,limite,chiave,blocco)=>{
    while(tot>0){
      const nuovo=i=>g[i]===0&&blocco&&blocco(i)>1;
      let C=G.filter(i=>g[i]<limite(i));if(!C.length)break;
      if(C.some(i=>!nuovo(i)))C=C.filter(i=>!nuovo(i)||tot>=blocco(i));   // un resto piccolo va sui giorni già aperti, non apre un giorno nuovo
      let b=C[0];for(const i of C){const a=chiave(i),c=chiave(b);if(a<c||(a===c&&(vic(i)<vic(b))))b=i}   // a parità: vicino ai giorni lavorati
      const x=nuovo(b)?Math.max(1,Math.min(blocco(b),tot,limite(b))):1;g[b]+=x;tot-=x}};
  let avviso="";
  const C1=giorniContratto.filter(i=>pgTier(d,i)===1);
  if(C1.length){
    riempi(C1,i=>Math.min(b4(i),cap(i)),i=>g[i]/b4(i));          // 1) giorni feriali di contratto, fino alle ore di contratto (in proporzione)
    // 2) eccedenza spalmata in modo uniforme sui feriali: prima i giorni di contratto; un feriale nuovo si apre solo quando
    //    i giorni di contratto superano di una "giornata tipo" (media del contratto, almeno 2 ore) quelli vuoti: niente picchi e niente spezzoni
    const P=Math.max(8,Math.round(sum(C1.map(b4))/C1.length)),T1=I.filter(i=>ok(i)&&pgTier(d,i)===1);
    riempi(T1,cap,i=>g[i]+fix[i]*4+(C1.includes(i)?0:P),i=>C1.includes(i)?1:P);
    for(const t of [2,3])riempi(I.filter(i=>ok(i)&&pgTier(d,i)===t),cap,i=>g[i]+fix[i]*4,()=>P);   // 3) sabati, poi domeniche/festivi: solo se non ci stanno
  }else{
    // nessun giorno feriale di contratto: si parte dai giorni lavorati e le ore di sabato/domenica/festivi vanno al feriale più vicino
    for(const i of I)if(ok(i)){const q=Math.min(Math.round(orig[i]*4),tot);g[i]+=q;tot-=q}
    for(const i of I){if(!g[i]||pgTier(d,i)===1)continue;
      const vic=I.filter(k=>ok(k)&&pgTier(d,k)===1).sort((a,b)=>Math.abs(a-i)-Math.abs(b-i)||g[a]-g[b]||a-b);
      for(const k of vic){if(!g[i])break;const x=Math.min(g[i],cap(k)-g[k]);if(x>0){g[k]+=x;g[i]-=x}}}
    for(const t of [1,2,3])riempi(I.filter(i=>ok(i)&&pgTier(d,i)===t),cap,i=>g[i]+fix[i]*4,()=>8);
  }
  if(tot>0){const L=I.filter(ok);const G=L.length?L:I;let j=0;while(tot>0){g[G[j%G.length]]++;tot--;j++}avviso="ore oltre il massimo di 12 al giorno"}
  // ripartizione per cantiere: ogni giorno si attinge prima dal cantiere che aveva ore quel giorno, poi dagli altri; totali mensili invariati
  const rest=d.cantieri.map(Q);d.cantieri.forEach(c=>c.pg=new Array(nd).fill(0));
  for(const pass of [0,1])for(let i=0;i<nd;i++){
    d.cantieri.forEach((c,ci)=>{let q=g[i]-Math.round(sum(d.cantieri.map(x=>x.pg[i]))*4);if(q<=0||!rest[ci])return;
      if(pass===0&&!(c.ord[i]>0||c.base[i]>0))return;const x=Math.min(q,rest[ci],pass===0?Math.max(Math.round(Math.max(c.ord[i],c.base[i])*4),1):q);c.pg[i]+=x/4;rest[ci]-=x})}
  if(rest.some(x=>x)){/* resti dovuti ai limiti per giorno: si mettono sul giorno con meno ore */for(let ci=0;ci<rest.length;ci++)while(rest[ci]>0){let b=-1;for(const i of I)if(ok(i)&&(b<0||g[i]<g[b]))b=i;if(b<0)b=0;d.cantieri[ci].pg[b]+=0.25;rest[ci]--}}
  return {avviso};
}
function pgTotali(d,campo){const nd=S.pg.giorni,t=new Array(nd).fill(0);for(const c of d.cantieri){c[campo].forEach((h,i)=>t[i]+=h);for(const arr of Object.values(c.giust))arr.forEach((h,i)=>t[i]+=h)}return t}
function renderPaghe(){
  const P=S.pg,nd=P.giorni,q=$("pgTxt").value.trim().toLowerCase(),det=$("pgDett").checked,ed=puoM("paghe");
  const L=P.dipendenti.filter(d=>!q||`${d.nome} ${d.cf}`.toLowerCase().includes(q));
  const prep=P.salvato||S.pgPreparato;
  const colCls=i=>{const c=[];if(pgFest(i))c.push("hol");else if(pgWd(i)===0)c.push("sun");return c.join(" ")};
  const cella=(v,cls="")=>`<td class="d ${cls}">${v?fmtC(v):""}</td>`;
  let h=`${P.nonControllati.length?`<div class="card avvisi"><b>${P.nonControllati.length} ${P.nonControllati.length===1?"cantiere":"cantieri"} dell'azienda non ancora Controllati</b> (ore escluse): ${P.nonControllati.map(k=>esc(k.nome)+" <span class='note'>("+esc(STATI[k.stato]||k.stato)+")</span>").join(", ")}</div>`:""}
   <p class="note" style="margin:6px 0">${P.salvato?`Versione per paghe salvata il ${esc(itDateTime(P.salvato.preparato))} da ${esc(P.salvato.preparatoDa)}. Le celle in blu sono state spostate rispetto alla Rilevazione ore.`:S.pgDirty?"Versione preparata, non ancora salvata.":"Ore come registrate nella Rilevazione ore (non ancora preparate per le paghe)."}</p>
   <div class="gridwrap" style="max-height:calc(100vh - 230px)"><table class="cal pg"><colgroup><col class="k-name"><col class="k-tipo"><col class="k-tot">${"<col>".repeat(nd)}<col class="k-dx"><col class="k-dx"></colgroup><thead><tr class="days"><th class="c-name">Dipendente / cantiere</th><th class="c-tipo">Cod.</th><th class="c-tot">Totale</th>${Array.from({length:nd},(_,i)=>`<th class="d ${colCls(i)}">${i+1}</th>`).join("")}<th class="c-dx">Contratto</th><th class="c-dx">Suppl.</th></tr>
   <tr class="wd"><th class="c-name"></th><th class="c-tipo"></th><th class="c-tot"></th>${Array.from({length:nd},(_,i)=>`<th class="d ${colCls(i)}">${GG2[pgWd(i)]}</th>`).join("")}<th class="c-dx"></th><th class="c-dx"></th></tr></thead><tbody>`;
  for(const d of L){
    const T=pgTotali(d,"pg"),TO=pgTotali(d,"ord"),contr=sum(d.cantieri.map(c=>sum(c.base))),lav=sum(d.cantieri.map(c=>sum(c.pg)))+sum(d.cantieri.flatMap(c=>Object.entries(c.giust).filter(([g])=>(giustDi(g)||{}).tipo==="lavoro").map(([,a])=>sum(a))));
    h+=`<tr class="bh pgd"><td class="c-name"><b>${esc(d.nome)}</b><span class="dest">${d.codice?"Project "+esc(d.codice)+" · ":`<span class="over">codice project mancante</span> · `}${esc(d.cf||"codice fiscale mancante")}${d.sabato?" · sabato in orario":""}${d.avviso?` · <span class="over">${esc(d.avviso)}</span>`:""}</span></td><td class="c-tipo">${esc(d.codice||"?")}</td><td class="c-tot">${fmt(sum(T))}</td>
      ${T.map((v,i)=>`<td class="d ${colCls(i)}${v>PG_MAX+0.001?" neg":""}" title="${TO[i]!==v?"in Rilevazione: "+fmtC(TO[i]):""}"><b>${v?fmtC(v):""}</b></td>`).join("")}<td class="c-dx">${fmt(contr)}</td><td class="c-dx ${lav-contr>0.005?"neg":""}">${lav-contr>0.005?fmt(r2(lav-contr)):""}</td></tr>`;
    if(det)for(const c of d.cantieri){
      const diff=c.pg.map((v,i)=>Math.abs(v-c.ord[i])>0.001);
      h+=`<tr><td class="c-name" style="padding-left:18px">${esc(c.cantiere)}</td><td class="c-tipo"></td><td class="c-tot">${fmt(sum(c.pg))}</td>
        ${c.pg.map((v,i)=>ed&&prep?`<td class="d ${colCls(i)}${diff[i]?" pgmov":""}"><input data-pgk="${esc(pgKey(d,c))}" data-i="${i}" value="${esc(fmtIn(v)||"")}" title="${diff[i]?"in Rilevazione: "+fmtC(c.ord[i]):""}" aria-label="${esc(d.nome)} ${i+1}"></td>`:cella(v,colCls(i)+(diff[i]?" pgmov":""))).join("")}<td class="c-dx">${fmt(sum(c.base))}</td><td class="c-dx"></td></tr>`;
      for(const [g,arr] of Object.entries(c.giust)){const gi=giustDi(g);
        h+=`<tr class="pgg"><td class="c-name" style="padding-left:28px">${esc(gi?gi.descrizione||g:g)}</td><td class="c-tipo" title="${esc(g)} → codice paghe">${gi&&gi.codicePaghe?esc(gi.codicePaghe+(d.codice||"?").slice(1)):`${esc(g)} <span class="over" title="Manca il codice paghe in Tabelle → Giustificativi">?</span>`}</td><td class="c-tot">${fmt(sum(arr))}</td>${arr.map((v,i)=>cella(v,colCls(i))).join("")}<td class="c-dx"></td><td class="c-dx"></td></tr>`}
    }
  }
  h+=`</tbody></table></div>${L.length?"":`<div class="empty">Nessun dipendente: nessun cantiere dell'azienda è in stato Controllato in questo mese.</div>`}
  <p class="note">Prepara per paghe: le ore ordinarie di ogni dipendente vengono ridistribuite nel mese in modo uniforme (a quarti d'ora), prima nei giorni feriali (sabato compreso per chi lo ha in orario), poi nei sabati, infine domeniche e festivi; massimo ${PG_MAX} ore al giorno; restano fermi i giorni di assenza, le ore notturne e i permessi; il totale del mese di ogni cantiere non cambia.</p>`;
  $("pgWrap").innerHTML=h;
  $("pgSave").disabled=!S.pgDirty;$("pgOrig").disabled=!P.salvato&&!S.pgDirty;
}
["pgAnno","pgMese","pgAz"].forEach(id=>$(id).addEventListener("change",()=>{S.pgPreparato=false;caricaPaghe()}));
$("pgTxt").addEventListener("input",renderPaghe);$("pgDett").addEventListener("change",renderPaghe);
$("pgPrep").onclick=async()=>{if(!S.pg)return;
  if(!(await ask(`Preparare per le paghe le ore di ${MESI[S.pg.m-1]} ${S.pg.y} (${$("pgAz").selectedOptions[0].textContent})? Le ore ordinarie vengono ridistribuite nei giorni del mese; la Rilevazione ore non viene modificata. Poi controlla e premi Salva modifiche.`,"Prepara")))return;
  let n=0;for(const d of S.pg.dipendenti){const r=preparaDip(d);d.avviso=r.avviso;n++}
  S.pgPreparato=true;S.pgDirty=true;renderPaghe();toast(`${n} dipendenti preparati: controlla e salva`,5000)};
$("pgOrig").onclick=async()=>{if(!(await ask("Tornare alle ore della Rilevazione ore? La versione preparata per le paghe viene eliminata.","Ripristina")))return;
  try{await api("paghe_elimina",{anno:S.pg.y,mese:S.pg.m,aziendaId:+$("pgAz").value});S.pgDirty=false;S.pgPreparato=false;toast("Ripristinate le ore originali");caricaPaghe()}catch(err){toast(err.message)}};
$("pgSave").onclick=async()=>{
  // controllo: totale mensile per cantiere invariato
  const bad=[];for(const d of S.pg.dipendenti)for(const c of d.cantieri)if(Math.abs(sum(c.pg)-sum(c.ord))>0.001)bad.push(`${d.nome} · ${c.cantiere}: ${fmt(sum(c.pg))} invece di ${fmt(sum(c.ord))}`);
  if(bad.length&&!(await ask(`Attenzione: per ${bad.length} righe il totale del mese è diverso dalla Rilevazione ore (${bad.slice(0,3).join("; ")}${bad.length>3?"…":""}). Salvare comunque?`,"Salva comunque")))return;
  const dati={};for(const d of S.pg.dipendenti)for(const c of d.cantieri)dati[pgKey(d,c)]=c.pg;
  try{await api("paghe_salva",{anno:S.pg.y,mese:S.pg.m,aziendaId:+$("pgAz").value,dati});S.pgDirty=false;toast("Ore paghe salvate");caricaPaghe()}catch(err){toast(err.message,6000)}};
$("pgWrap").addEventListener("change",e=>{const t=e.target;if(!t.dataset.pgk)return;const v=t.value.trim()===""?0:parseNum(t.value);
  if(isNaN(v)||v<0||v>24){toast("Valore non valido");renderPaghe();return}
  for(const d of S.pg.dipendenti)for(const c of d.cantieri)if(pgKey(d,c)===t.dataset.pgk)c.pg[+t.dataset.i]=r2(v);
  S.pgDirty=true;renderPaghe()});
/* esportazione nel formato dello studio paghe: un file per azienda */
$("pgXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const P=S.pg;if(!P||!P.dipendenti.length){toast("Nessun dato da esportare");return}
  const nd=P.giorni,az=(S.aziende||[]).find(a=>a.id===+$("pgAz").value)||{},avvisi=new Set();
  const head=["Cod Dipendente","","",...Array.from({length:nd},(_,i)=>`${i+1}\n${GG2[pgWd(i)]}`),"Ore","categoria","codice fiscale dipendenti","livello"];
  const aoa=[head],righeNome=[],merges=[{s:{r:1,c:0},e:{r:1,c:2}}];
  const tot=new Array(nd).fill(0);
  const fila=(a,b,c,vals,cf)=>{const r=aoa.length+1;aoa.push([a,b,c,...vals.map(v=>r2(v)),{f:`SUM(D${r}:${XLSX.utils.encode_col(2+nd)}${r})`},"",cf," "])};
  aoa.push(null);   // riga dei totali, riempita dopo
  for(const d of P.dipendenti){
    if(!d.cf)avvisi.add(`${d.nome}: codice fiscale mancante`);
    const T=pgTotali(d,"pg");T.forEach((v,i)=>tot[i]+=v);
    merges.push({s:{r:aoa.length,c:1},e:{r:aoa.length,c:2}});fila("",d.nome+" ","",T,d.cf||"");
    const pj=d.codice||"";if(!pj)avvisi.add(`${d.nome}: codice project mancante`);
    const ord=new Array(nd).fill(0),G={};
    for(const c of d.cantieri){c.pg.forEach((v,i)=>ord[i]+=v);for(const [g,arr] of Object.entries(c.giust)){G[g]=G[g]||new Array(nd).fill(0);arr.forEach((v,i)=>G[g][i]+=v)}}
    fila("","",`  Cod Costo: ${pj||"?"} `,ord,d.cf||"");
    for(const [g,arr] of Object.entries(G)){const gi=giustDi(g),cp=gi&&gi.codicePaghe;if(!cp)avvisi.add(`giustificativo ${g}: manca il codice paghe`);
      fila("","",`  Cod Costo: ${(cp||"?")+pj.slice(1)} `,arr,d.cf||"")}
  }
  aoa[1]=[az.codicePaghe||"","","",...tot.map(v=>r2(v)),{f:`SUM(D2:${XLSX.utils.encode_col(2+nd)}2)`},"","",""];
  const ws=XLSX.utils.aoa_to_sheet(aoa);ws["!merges"]=[{s:{r:0,c:0},e:{r:0,c:2}},...merges];
  ws["!cols"]=[{wch:6},{wch:26},{wch:20},...Array.from({length:nd},()=>({wch:5})),{wch:7},{wch:9},{wch:20},{wch:7}];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Foglio1");
  XLSX.writeFile(wb,`Ore_paghe_${(az.nome||"azienda").replace(/\W+/g,"_")}_${P.y}_${String(P.m).padStart(2,"0")}.xlsx`);
  if(avvisi.size)toast("File creato, ma controlla: "+[...avvisi].slice(0,4).join("; ")+(avvisi.size>4?"…":""),10000);
  if(!P.salvato)toast("Attenzione: hai esportato le ore NON preparate (Rilevazione ore). Usa Prepara per paghe e Salva prima di esportare.",9000);
};


/* ================= Budget Mat/Att: duplica righe su altri cantieri ================= */
function renderBdList(){
  const q=$("bdTxt").value.trim().toLowerCase(),src=+$("bCant").value;
  const L=ordinaCantieri().filter(c=>c.id!==src&&(!q||`${c.cliente} ${c.cantiere} ${c.destinazione} ${c.codiceProject}`.toLowerCase().includes(q)));
  let h="",cli=null;
  for(const c of L){if(c.cliente!==cli){cli=c.cliente;h+=`<div class="note" style="margin:8px 0 2px;font-weight:600">${esc(cli)}</div>`}
    h+=`<label class="chk" style="flex-direction:row;display:flex;gap:8px;padding:3px 0;color:var(--ink)"><input type="checkbox" data-bdc="${c.id}" ${S.bdSel.has(c.id)?"checked":""}> ${esc(c.cantiere)} <span class="note">${c.codiceProject?esc(c.codiceProject)+" · ":""}${esc(TIPOLOGIE[c.tipologia]||"")}${c.destinazione?" · "+esc(c.destinazione):""}</span></label>`}
  $("bdList").innerHTML=h||`<p class="note">Nessun cantiere.</p>`;$("bdList").dataset.vis=L.map(c=>c.id).join(",");
  $("bdConta").textContent=`${S.bdSel.size} ${S.bdSel.size===1?"cantiere selezionato":"cantieri selezionati"}`;
}
$("bDup").onclick=()=>{
  const R=S.budget.filter(b=>S.budSel.has(b.id));if(!R.length)return;const c=S.cantieri.get(+$("bCant").value);
  $("bdInfo").innerHTML=`Da <b>${esc(c.cantiere)}</b> (${$("bAnno").value}): ${R.map(b=>esc(b.codice)+" "+esc(b.descrizione)+" · "+nf.format(sum(b.mesi))+" €").join("; ")}.`;
  $("bdAnno").value=$("bAnno").value;$("bdSovr").checked=false;$("bdTxt").value="";S.bdSel=new Set();renderBdList();$("bdDlg").showModal();$("bdTxt").focus()};
$("bdTxt").addEventListener("input",renderBdList);
$("bdList").addEventListener("change",e=>{const t=e.target;if(!t.dataset.bdc)return;t.checked?S.bdSel.add(+t.dataset.bdc):S.bdSel.delete(+t.dataset.bdc);$("bdConta").textContent=`${S.bdSel.size} ${S.bdSel.size===1?"cantiere selezionato":"cantieri selezionati"}`});
$("bdTutti").onclick=()=>{($("bdList").dataset.vis||"").split(",").filter(Boolean).forEach(id=>S.bdSel.add(+id));renderBdList()};
$("bdNessuno").onclick=()=>{S.bdSel.clear();renderBdList()};
$("bdNo").onclick=()=>$("bdDlg").close();
$("bdForm").addEventListener("submit",async e=>{e.preventDefault();
  if(!S.bdSel.size){toast("Seleziona almeno un cantiere");return}
  try{const r=await api("budget_duplica",{ids:[...S.budSel],cantieri:[...S.bdSel],anno:+$("bdAnno").value,sovrascrivi:$("bdSovr").checked?1:0});
    $("bdDlg").close();toast(`Budget duplicato: ${r.nuove} righe nuove${r.aggiornate?`, ${r.aggiornate} aggiornate`:""}${r.saltate?`, ${r.saltate} saltate (articolo già presente)`:""}`,7000)}catch(err){toast(err.message,6000)}});

/* ================= Dati Project: analitica importata da Excel ================= */
const nI=new Intl.NumberFormat("it-IT",{maximumFractionDigits:0});
const meseTxt=ym=>{const [y,m]=String(ym).split("-");return `${MESI[+m-1]||m} ${y}`};
const isoD=v=>{if(v instanceof Date&&!isNaN(v))return `${v.getFullYear()}-${String(v.getMonth()+1).padStart(2,"0")}-${String(v.getDate()).padStart(2,"0")}`;
  if(typeof v==="number"&&v>20000&&v<80000){const d=new Date(Math.round((v-25569)*86400000));return `${d.getUTCFullYear()}-${String(d.getUTCMonth()+1).padStart(2,"0")}-${String(d.getUTCDate()).padStart(2,"0")}`}
  const s=String(v||"").trim();let m=s.match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})/);if(m)return `${m[3]}-${m[2].padStart(2,"0")}-${m[1].padStart(2,"0")}`;m=s.match(/^(\d{4})-(\d{2})-(\d{2})/);return m?m[0]:""};
const numX=v=>typeof v==="number"?v:(()=>{const s=String(v??"").trim();if(!s)return null;const n=parseImp(s);return isNaN(n)?null:n})();
/* colonne dell'export di Project (intestazioni) -> campi */
const PRJ_COL={"data reg.":"data_reg","dt.comp.iniziale":"comp_ini","dt.comp.finale":"comp_fin","cod.cantiere":"cdc","cantiere":"cdc_desc","cantiere - livello 1":"cdc_l1","cantiere - livello 2":"cdc_l2","cantiere - livello 3":"cdc_l3",
  "vds - livello 1":"vds_l1","vds - livello 2":"vds_l2","vds":"vds","tipo":"tipo","nr doc fornitore":"nr_doc","protocollo":"protocollo","cliente-fornitore":"cli_for","risorsa":"risorsa","um":"um","quantita":"quantita","quantità":"quantita","prezzo un":"prezzo","ricavi":"ricavi","costi":"costi","mese":"mese","anno":"anno"};
function leggiExcelProject(buf,nomeFile){
  const wb=XLSX.read(buf,{type:"array",cellDates:true}),ws=wb.Sheets[wb.SheetNames[0]],A=XLSX.utils.sheet_to_json(ws,{header:1,raw:true,defval:""});
  const hi=A.slice(0,15).findIndex(r=>r.some(v=>String(v).trim().toLowerCase()==="cod.cantiere"));
  if(hi<0)throw new Error(`Nel primo foglio di "${nomeFile}" non trovo la riga di intestazione con la colonna "Cod.Cantiere".`);
  const H=A[hi].map(v=>String(v).trim()),map=H.map(h=>PRJ_COL[h.toLowerCase()]||null);
  for(const k of ["comp_ini","cdc","vds","ricavi","costi"])if(!map.includes(k))throw new Error(`Manca la colonna ${Object.keys(PRJ_COL).find(x=>PRJ_COL[x]===k)} nel file.`);
  const righe=[];let senzaMese=0;
  for(const r of A.slice(hi+1)){
    const o={altro:{}};
    H.forEach((h,i)=>{const k=map[i],v=r[i];if(!k){if(h&&v!==""&&v!=null)o.altro[h]=v instanceof Date?isoD(v):v;return}
      o[k]=["data_reg","comp_ini","comp_fin"].includes(k)?isoD(v):["quantita","prezzo","ricavi","costi","mese","anno"].includes(k)?numX(v):String(v??"").trim()});
    if(!o.cdc&&!o.ricavi&&!o.costi)continue;
    if(!o.comp_ini)o.comp_ini=o.data_reg||"";
    // l'importo è del mese/anno indicati nelle colonne Mese e Anno (le date sono la competenza complessiva del movimento)
    if(!(o.anno>=2000&&o.mese>=1&&o.mese<=12)&&o.comp_ini){o.anno=+o.comp_ini.slice(0,4);o.mese=+o.comp_ini.slice(5,7);senzaMese++}
    if(!(o.anno>=2000&&o.mese>=1&&o.mese<=12))continue;
    righe.push(o);
  }
  const mesi=[...new Set(righe.map(r=>`${r.anno}-${String(r.mese).padStart(2,"0")}`))].sort();
  return {righe,mesi,senzaMese,dal:mesi[0]?mesi[0]+"-01":"",al:mesi.length?iso(dn(+mesi[mesi.length-1].slice(0,4),+mesi[mesi.length-1].slice(5),daysIn(+mesi[mesi.length-1].slice(0,4),+mesi[mesi.length-1].slice(5)))):"",rami:[...new Set(righe.map(r=>String(r.cdc).slice(0,3)).filter(Boolean))].sort(),
    ricavi:r2(sum(righe.map(r=>r.ricavi||0))),costi:r2(sum(righe.map(r=>r.costi||0))),cdc:new Set(righe.map(r=>r.cdc)).size,vds:new Set(righe.map(r=>r.vds)).size};
}
async function apriPrj(){
  const az=(S.user.aziende||[]).find(a=>a.id===S.user.aziendaId);$("prjAz").textContent=az?"· "+az.nome:"";
  const m=puoM("prj_analitica");$("prjFile").disabled=!m;$("prjVai").hidden=!m;
  try{S.prj=await api("prj_stato")}catch(err){toast(err.message);return}
  const P=S.prj,noCdc=P.cdc.filter(c=>!P.cantieri.some(k=>k.cdc.includes(c.cdc))),noVds=P.vds.filter(v=>!v.contoId);
  $("prjTodo").innerHTML=!P.import.some(i=>i.stato==="completato")?`<p class="note">Nessuna analitica importata per questa azienda: carica il primo file Excel.</p>`
    :`<ul class="todo"><li class="${noCdc.length?"warn":"ok"}">${noCdc.length?`<b>${noCdc.length}</b> centri di costo non collegati a un cantiere`:"Tutti i centri di costo sono collegati a un cantiere"} · <a href="#" data-go="prjcdc">Centri di costo</a></li>
      <li class="${noVds.length?"warn":"ok"}">${noVds.length?`<b>${noVds.length}</b> VdS da convertire nel piano dei conti`:"Tutte le VdS sono convertite"} · <a href="#" data-go="prjvds">Conversione VdS</a></li></ul>`;
  $("prjMesi").innerHTML=P.mesi.length?`<table class="simple"><tr><th>Mese di competenza</th><th class="num">Righe</th><th class="num">Ricavi</th><th class="num">Costi</th><th>Rami</th><th>File</th><th>Caricato</th><th></th></tr>${P.mesi.map(x=>`<tr><td><b>${MESI[x.mese-1]} ${x.anno}</b></td>
    <td class="num">${nI.format(x.righe)}</td><td class="num">${nf.format(x.ricavi)}</td><td class="num">${nf.format(x.costi)}</td><td>${esc(String(x.rami||"").replace(/,/g,", "))}</td><td>${esc(x.file)}</td><td>${esc(itDateTime(x.importato))} · ${esc(x.importatoDa)}</td>
    <td>${m?`<button class="btn small danger" type="button" data-pmdel="${x.anno}-${x.mese}">Elimina mese</button>`:""}</td></tr>`).join("")}</table>`:`<p class="note">Nessun mese importato.</p>`;
  const ST={in_corso:"in corso",completato:"completato",annullato:"annullato"};
  $("prjLog").innerHTML=P.import.length?`<table class="simple"><tr><th>Quando</th><th>File</th><th>Mesi di competenza</th><th>Rami</th><th class="num">Righe</th><th class="num">Sostituite</th><th class="num">Ricavi</th><th class="num">Costi</th><th>Utente</th><th></th></tr>${P.import.map(i=>`<tr><td>${esc(itDateTime(i.creato))}</td><td>${esc(i.file)}</td><td>${i.mesi?esc(i.mesi.split(",").map(meseTxt).join(", ")):esc(itDate(i.dal))+" – "+esc(itDate(i.al))}</td><td>${esc(i.rami.replace(/,/g,", "))}</td>
    <td class="num">${nI.format(i.righe)}</td><td class="num">${i.sostituite?nI.format(i.sostituite):""}</td><td class="num">${nf.format(i.ricavi)}</td><td class="num">${nf.format(i.costi)}</td><td>${esc(i.creatoDa)}${i.stato!=="completato"?` <span class="pill warn">${ST[i.stato]}</span>`:""}</td>
    <td>${m&&i.stato==="completato"?`<button class="btn small danger" type="button" data-pidel="${i.id}">Elimina</button>`:""}</td></tr>`).join("")}</table>`:`<p class="note">Nessun import.</p>`;
}
document.addEventListener("click",e=>{const a=e.target.closest("[data-go]");if(a&&a.closest("#v-prjimport")){e.preventDefault();showView(a.dataset.go)}});
$("prjFile").addEventListener("change",async()=>{
  const f=$("prjFile").files[0];S.prjX=null;$("prjVai").disabled=true;$("prjProg").innerHTML="";if(!f)return;
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  $("prjProg").innerHTML=`<p class="note">Lettura del file…</p>`;
  try{const X=leggiExcelProject(new Uint8Array(await f.arrayBuffer()),f.name);X.file=f.name;S.prjX=X;
    $("prjProg").innerHTML=X.righe.length?`<div class="kv"><div><small>Righe</small><b>${nI.format(X.righe.length)}</b></div><div><small>Mesi di competenza</small><b>${esc(X.mesi.map(meseTxt).join(", "))}</b></div><div><small>Rami (centri di costo)</small><b>${esc(X.rami.join(", "))}</b></div>
      <div><small>Centri di costo · VdS</small><b>${X.cdc} · ${X.vds}</b></div><div><small>Ricavi</small><b>${eur(X.ricavi)}</b></div><div><small>Costi</small><b>${eur(X.costi)}</b></div></div>
      ${X.senzaMese?`<p class="note over">${X.senzaMese} righe senza Mese/Anno: uso il mese della data di competenza iniziale.</p>`:""}
      <p class="note">Premi <b>Importa</b>: verranno sostituite le righe già importate di ${esc(X.mesi.map(meseTxt).join(", "))} per i rami ${esc(X.rami.join(", "))}.</p>`:`<p class="note over">Il file non contiene righe.</p>`;
    $("prjVai").disabled=!X.righe.length}
  catch(err){$("prjProg").innerHTML=`<p class="note over">${esc(err.message)}</p>`}
});
$("prjVai").onclick=async()=>{
  const X=S.prjX;if(!X)return;$("prjVai").disabled=true;$("prjFile").disabled=true;let id=0;
  const bar=p=>$("prjProg").querySelector(".bar i")?$("prjProg").querySelector(".bar i").style.width=Math.round(p*100)+"%":null;
  $("prjProg").insertAdjacentHTML("beforeend",`<div class="prjrow"><span class="st">Invio…</span><div class="bar"><i style="width:0"></i></div></div>`);
  try{
    id=(await api("prj_excel_inizia",{file:X.file,mesi:X.mesi,rami:X.rami})).id;
    for(let i=0;i<X.righe.length;i+=2000){await api("prj_excel_righe",{id,righe:X.righe.slice(i,i+2000)});bar(Math.min(1,(i+2000)/X.righe.length)*0.95)}
    const r=await api("prj_excel_fine",{id});bar(1);
    toast(`Import completato: ${nI.format(r.righe)} righe${r.sostituite?`, ${nI.format(r.sostituite)} righe precedenti sostituite`:""}`,6000);
    $("prjProg").innerHTML="";$("prjFile").value="";S.prjX=null;
  }catch(err){toast(err.message,7000);if(id)try{await api("prj_excel_annulla",{id})}catch(_){};$("prjProg").querySelector(".st")&&($("prjProg").querySelector(".st").textContent="Errore: "+err.message)}
  $("prjFile").disabled=false;apriPrj();
};
$("prjMesi").addEventListener("click",async e=>{const b=e.target.closest("[data-pmdel]");if(!b)return;const [y,m]=b.dataset.pmdel.split("-").map(Number);
  if(!(await ask(`Eliminare tutte le righe importate di ${MESI[m-1]} ${y}? Potrai reimportare il mese.`,"Elimina")))return;
  try{const r=await api("prj_mese_elimina",{anno:y,mese:m});toast(`${MESI[m-1]} ${y} eliminato (${nI.format(r.eliminate)} righe)`);apriPrj()}catch(err){toast(err.message,6000)}});
$("prjLog").addEventListener("click",async e=>{const b=e.target.closest("[data-pidel]");if(!b)return;
  if(!(await ask("Eliminare tutte le righe caricate con questo import? Potrai reimportare il file.","Elimina")))return;
  try{await api("prj_excel_annulla",{id:+b.dataset.pidel});toast("Import eliminato");apriPrj()}catch(err){toast(err.message,6000)}});

/* ---------- centri di costo <-> cantieri ---------- */
async function apriPrjCdc(){
  try{S.prj=await api("prj_stato")}catch(err){toast(err.message);return}renderPrjCdc();
}
function renderPrjCdc(){
  const P=S.prj,m=puoM("prj_analitica"),solo=$("pcSoloNo").checked;
  const L=P.cdc.filter(c=>!solo||!P.cantieri.some(k=>k.cdc.includes(c.cdc)));
  const opt=cdc=>`<option value="">+ collega un cantiere…</option>`+P.cantieri.filter(k=>!k.cdc.includes(cdc)).map(k=>`<option value="${k.id}">${esc(k.cliente)} · ${esc(k.nome)}${k.cdc.length?` (già: ${esc(k.cdc.join(", "))})`:""}</option>`).join("");
  // cantieri con centri di costo che non compaiono negli import
  const orfani=P.cantieri.flatMap(k=>k.cdc.filter(x=>!P.cdc.some(c=>c.cdc===x)).map(x=>({k,x})));
  $("pcWrap").innerHTML=(L.length?`<table class="simple"><tr><th>Centro di costo</th><th>Descrizione in Project</th><th class="num">Ricavi</th><th class="num">Costi</th><th>Cantieri collegati</th></tr>${L.map(c=>{const K=P.cantieri.filter(k=>k.cdc.includes(c.cdc));
    return `<tr><td><b>${esc(c.cdc)}</b>${c.cdc.endsWith("000")?`<br><span class="note">livello superiore</span>`:""}</td><td>${esc(c.descrizione)}<br><span class="note">${esc([c.l2,c.l3].filter(Boolean).join(" › "))}</span></td>
      <td class="num">${nf.format(c.ricavi)}</td><td class="num">${nf.format(c.costi)}</td>
      <td>${K.map(k=>`<span class="pill">${esc(k.nome)}${m?` <a href="#" data-pcdel="${k.id}" data-pccdc="${esc(c.cdc)}" title="Scollega">✕</a>`:""}</span>`).join(" ")}${m?`<br><select data-pcadd="${esc(c.cdc)}" style="max-width:420px">${opt(c.cdc)}</select>${!K.length?` <button class="btn small" type="button" data-pcgen="${esc(c.cdc)}" title="Crea un cantiere generale per i costi comuni di questo centro di costo">Crea cantiere generale</button>`:""}`:(K.length?"":`<span class="note over">nessuno</span>`)}</td></tr>`}).join("")}</table>`
    :`<p class="note">${P.cdc.length?"Tutti i centri di costo sono collegati.":"Nessun centro di costo: importa prima l'analitica."}</p>`)
    +(orfani.length?`<p class="note">Centri di costo indicati sui cantieri ma non presenti negli import: ${orfani.map(o=>`${esc(o.k.nome)} (${esc(o.x)})`).join(", ")}.</p>`:"");
}
$("pcSoloNo").addEventListener("change",renderPrjCdc);
$("pcWrap").addEventListener("change",async e=>{const s=e.target.closest("[data-pcadd]");if(!s||!s.value)return;
  const k=S.prj.cantieri.find(x=>x.id===+s.value);
  try{await api("prj_cdc_collega",{cantiereId:k.id,cdc:s.dataset.pcadd});k.cdc.push(s.dataset.pcadd);toast(k.cdc.length>1?`Cantiere collegato (ora ha ${k.cdc.length} centri di costo)`:"Cantiere collegato");renderPrjCdc();caricaDati()}catch(err){toast(err.message,6000)}});
$("pcWrap").addEventListener("click",e=>{const b=e.target.closest("[data-pcgen]");if(!b)return;
  const cdc=b.dataset.pcgen,c=S.prj.cdc.find(x=>x.cdc===cdc),P=S.prj;
  // cliente proposto: quello dei cantieri collegati ai centri di costo dello stesso ramo
  const pre=cdc.replace(/0+$/,""),vicini=P.cantieri.filter(k=>k.cdc.some(x=>x.startsWith(pre.slice(0,Math.max(3,pre.length))))),cli=(vicini[0]||P.cantieri.find(k=>k.cdc.some(x=>x.startsWith(cdc.slice(0,3))))||{}).clienteId||0;
  $("gnCdc").textContent=cdc;$("gnNome").value=`Generale – ${c?c.descrizione:cdc}`;
  $("gnCli").innerHTML=`<option value="">— scegli —</option>`+P.clienti.map(k=>`<option value="${k.id}" ${k.id===cli?"selected":""}>${esc(k.nome)}</option>`).join("");
  $("gnDlg").dataset.cdc=cdc;$("gnDlg").showModal();$("gnNome").select()});
$("gnNo").onclick=()=>$("gnDlg").close();
$("gnForm").addEventListener("submit",async e=>{e.preventDefault();if(!$("gnCli").value){toast("Scegli il cliente");return}
  try{await api("prj_cdc_generale",{cdc:$("gnDlg").dataset.cdc,nome:$("gnNome").value.trim(),clienteId:+$("gnCli").value});$("gnDlg").close();toast("Cantiere generale creato e collegato");
    if(livProg("facility")!=="N")caricaDati();apriPrjCdc()}catch(err){toast(err.message,6000)}});
$("pcWrap").addEventListener("click",async e=>{const a=e.target.closest("[data-pcdel]");if(!a)return;e.preventDefault();
  const k=S.prj.cantieri.find(x=>x.id===+a.dataset.pcdel),cdc=a.dataset.pccdc;
  try{await api("prj_cdc_collega",{cantiereId:k.id,cdc,azione:"togli"});k.cdc=k.cdc.filter(x=>x!==cdc);toast("Cantiere scollegato");renderPrjCdc();caricaDati()}catch(err){toast(err.message,6000)}});

/* ---------- conversione VdS -> piano dei conti ---------- */
async function apriPrjVds(){
  try{S.prj=await api("prj_stato")}catch(err){toast(err.message);return}renderPrjVds();
}
function renderPrjVds(){
  const P=S.prj,m=puoM("prj_analitica"),solo=$("pvSoloNo").checked,L=P.vds.filter(v=>!solo||!v.contoId);
  const opt=sel=>`<option value="0">— da convertire —</option>`+P.conti.filter(c=>c.attivo||c.id===sel).map(c=>`<option value="${c.id}" ${c.id===sel?"selected":""}>${c.tipo==="ricavo"?"Ricavo":"Costo"} · ${esc(c.codice)} ${esc(c.descrizione)}${c.uso==="personale"?" (manodopera)":c.uso==="canoni"?" (canoni)":""}</option>`).join("");
  let g="";
  $("pvWrap").innerHTML=L.length?`<table class="simple"><tr><th>VdS di Project</th><th class="num">Ricavi</th><th class="num">Costi</th><th class="num">Righe</th><th>Voce del programma</th></tr>${L.map(v=>{const gg=v.l1+" › "+v.l2,h=gg!==g?`<tr class="grprow"><td colspan="5"><b>${esc(v.l1)}</b> › ${esc(v.l2)}</td></tr>`:"";g=gg;
    return h+`<tr><td style="padding-left:20px">${esc(v.vds)}</td><td class="num">${v.ricavi?nf.format(v.ricavi):""}</td><td class="num">${v.costi?nf.format(v.costi):""}</td><td class="num">${nI.format(v.n)}</td>
      <td>${m?`<select data-pvds="${esc(v.vds)}" class="${v.contoId?"":"da-fare"}">${opt(v.contoId)}</select>`:esc((P.conti.find(c=>c.id===v.contoId)||{descrizione:"— da convertire —"}).descrizione)}</td></tr>`}).join("")}</table>`
    :`<p class="note">${P.vds.length?"Tutte le VdS sono convertite.":"Nessuna VdS: importa prima l'analitica."}</p>`;
}
$("pvSoloNo").addEventListener("change",renderPrjVds);
$("pvWrap").addEventListener("change",async e=>{const s=e.target.closest("[data-pvds]");if(!s)return;
  try{await api("prj_vds_salva",{vds:s.dataset.pvds,contoId:+s.value});S.prj.vds.filter(v=>v.vds===s.dataset.pvds).forEach(v=>v.contoId=+s.value);s.classList.toggle("da-fare",!+s.value);toast("Conversione salvata")}catch(err){toast(err.message,6000)}});

/* ---------- movimenti importati ---------- */
let pmT=null;
async function apriPrjMov(){
  if(!S.prj)try{S.prj=await api("prj_stato")}catch(err){toast(err.message);return}
  const cur=$("pmVds").value;$("pmVds").innerHTML=`<option value="">Tutte</option>`+S.prj.vds.map(v=>`<option value="${esc(v.vds)}">${esc(v.vds)}</option>`).join("");$("pmVds").value=cur;
  S.pm={pag:0};caricaPm();
}
async function caricaPm(){
  const q=`&pagina=${S.pm.pag}&dal=${encodeURIComponent($("pmDal").value)}&al=${encodeURIComponent($("pmAl").value)}&cdc=${encodeURIComponent($("pmCdc").value.trim())}&vds=${encodeURIComponent($("pmVds").value)}&q=${encodeURIComponent($("pmQ").value.trim())}`;
  try{const d=await api("prj_movimenti",undefined,q);
    $("pmInfo").innerHTML=d.totale?`Righe ${nI.format(S.pm.pag*100+1)}–${nI.format(S.pm.pag*100+d.righe.length)} di ${nI.format(d.totale)} · Ricavi <b>${eur(d.ricavi)}</b> · Costi <b>${eur(d.costi)}</b>`:"Nessuna riga.";
    $("pmGrid").innerHTML=`<thead><tr><th>Competenza</th><th>Centro di costo</th><th>VdS</th><th>Tipo</th><th>Documento</th><th>Cliente / fornitore</th><th>Risorsa / descrizione</th><th>UM</th><th class="num">Q.tà</th><th class="num">Prezzo</th><th class="num">Ricavi</th><th class="num">Costi</th></tr></thead><tbody>${d.righe.map(r=>`<tr>
      <td><b>${MESI3[r.mese-1]} ${r.anno}</b><br><span class="note">${esc(itDate(r.dal))}${r.al&&r.al!==r.dal?" – "+esc(itDate(r.al)):""}</span></td><td title="${esc(r.cdcDesc)}">${esc(r.cdc)}<br><span class="note">${esc(r.cdcDesc.slice(0,45))}</span></td><td>${esc(r.vds)}</td><td>${esc(r.tipo)}</td><td>${esc(r.doc)}</td><td>${esc(r.cliFor)}</td><td>${esc(r.risorsa)}</td><td>${esc(r.um)}</td>
      <td class="num">${r.quantita!=null?nfC.format(r.quantita):""}</td><td class="num">${r.prezzo!=null?nf.format(r.prezzo):""}</td><td class="num">${r.ricavi?nf.format(r.ricavi):""}</td><td class="num">${r.costi?nf.format(r.costi):""}</td></tr>`).join("")}</tbody>`;
    $("pmPrev").disabled=S.pm.pag===0;$("pmNext").disabled=(S.pm.pag+1)*100>=d.totale;
  }catch(err){toast(err.message)}
}
["pmDal","pmAl","pmVds"].forEach(id=>$(id).addEventListener("change",()=>{S.pm.pag=0;caricaPm()}));
["pmCdc","pmQ"].forEach(id=>$(id).addEventListener("input",()=>{clearTimeout(pmT);pmT=setTimeout(()=>{S.pm.pag=0;caricaPm()},350)}));
$("pmPrev").onclick=()=>{if(S.pm.pag>0){S.pm.pag--;caricaPm()}};
$("pmNext").onclick=()=>{S.pm.pag++;caricaPm()};

/* ================= Rilevazione di un mese qualsiasi (senza toccare il mese aperto a video) ================= */
async function meseCalc(y,m){
  const d=await api("mese",undefined,`&anno=${y}&mese=${m}`);
  const mese={key:`${y}-${m}`,stati:new Map(d.stati.map(s=>[s.cantiereId,s])),righe:d.righe,celle:new Map(d.celle.map(([c,r,g,v])=>[`${c}|${r}|${g}`,v])),
    assenze:new Map(d.assenze.map(a=>[`${a.dipendente}|${a.data}`,a.codice])),coll:new Map((d.collegamenti||[]).map(x=>[`${x.cantiereId}|${x.riga}|${x.giorno}`,x]))};
  const sv=[S.year,S.month,S.mese];S.year=y;S.month=m;S.mese=mese;
  try{return calcolaMese()}finally{[S.year,S.month,S.mese]=sv}
}
/* ore lavorate nel mese per dipendente (nome normalizzato), da tutti i cantieri */
function oreLavorate(R){const M=new Map();for(const b of R.blocks)for(const r of b.righe){const k=norm(r.nome);M.set(k,(M.get(k)||0)+sum(r.v))}return M}

/* ================= Personale -> Costo del personale ================= */
async function apriCostiPers(){
  if(!$("cpMese").options.length){$("cpMese").innerHTML=MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("");const t=new Date(),p=new Date(t.getFullYear(),t.getMonth()-1,1);$("cpMese").value=p.getMonth()+1;$("cpAnno").value=p.getFullYear()}
  const y=+$("cpAnno").value,m=+$("cpMese").value,mm=puoM("paghe");$("cpFile").previousElementSibling.hidden=!mm;
  $("cpWrap").innerHTML=`<div class="empty">Caricamento…</div>`;
  try{const [d,R]=await Promise.all([api("costi_mensili",undefined,`&anno=${y}&mese=${m}`),meseCalc(y,m).catch(()=>null)]);S.cp={y,m,L:d.dipendenti,ore:R?oreLavorate(R):null}}catch(err){toast(err.message);return}
  renderCostiPers();
}
function renderCostiPers(){
  const C=S.cp,q=$("cpTxt").value.trim().toLowerCase(),mm=puoM("paghe");
  const L=C.L.map(d=>({...d,ore:C.ore?r2(C.ore.get(norm(d.nominativo))||0):null})).filter(d=>(d.attivo||d.costo!=null||d.ore)&&(!q||`${d.nominativo} ${d.cf} ${d.codiceProject}`.toLowerCase().includes(q)));
  const tc=sum(L.map(d=>d.costo||0)),to=sum(L.filter(d=>d.costo).map(d=>d.ore||0));
  $("cpWrap").innerHTML=`${C.ore?"":`<p class="note over">Non riesco a leggere la Rilevazione ore del mese (permessi): le ore lavorate non sono disponibili.</p>`}
    <table class="simple"><tr><th>Dipendente</th><th>Codice fiscale</th><th>Codice project</th><th class="num">Ore lavorate</th><th class="num">Costo mensile €</th><th class="num">Costo orario €/h</th><th></th></tr>
    ${L.map(d=>`<tr><td>${esc(d.nominativo)}${d.attivo?"":` <span class="badge-off">(non attivo)</span>`}</td><td>${esc(d.cf)||`<span class="note over">manca</span>`}</td><td>${esc(d.codiceProject)}</td>
      <td class="num">${d.ore!=null?nf.format(d.ore):"—"}</td><td class="num">${mm?`<input class="tbin" data-cpc="${d.id}" inputmode="decimal" value="${d.costo!=null?esc(fmtIn(d.costo)):""}" style="width:110px;text-align:right">`:(d.costo!=null?nf.format(d.costo):"")}</td>
      <td class="num">${d.costo!=null&&d.ore?`<b>${nf.format(r2(d.costo/d.ore))}</b>`:d.costo!=null?`<span class="note over">0 ore</span>`:""}</td><td class="note">${d.aggiornatoDa?esc(d.aggiornatoDa):""}</td></tr>`).join("")}
    <tr class="tot"><td colspan="3"><b>Totale ${L.length} dipendenti</b></td><td class="num">${C.ore?nf.format(sum(L.map(d=>d.ore||0))):""}</td><td class="num"><b>${nf.format(tc)}</b></td><td class="num">${to?`media <b>${nf.format(r2(tc/to))}</b>`:""}</td><td></td></tr></table>`;
}
$("cpMese").addEventListener("change",apriCostiPers);$("cpAnno").addEventListener("change",apriCostiPers);$("cpTxt").addEventListener("input",()=>S.cp&&renderCostiPers());
$("cpWrap").addEventListener("change",async e=>{const i=e.target.closest("[data-cpc]");if(!i)return;
  const v=i.value.trim()===""?null:parseImp(i.value);if(v!==null&&(isNaN(v)||v<0)){toast("Importo non valido");return}
  try{await api("costi_mensili_salva",{anno:S.cp.y,mese:S.cp.m,righe:[{dipendenteId:+i.dataset.cpc,costo:v}]});const d=S.cp.L.find(x=>x.id===+i.dataset.cpc);d.costo=v;d.aggiornatoDa=S.user.username;renderCostiPers();toast("Costo salvato")}catch(err){toast(err.message,6000)}});
$("cpFile").addEventListener("change",async()=>{
  const f=$("cpFile").files[0];if(!f)return;$("cpFile").value="";
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  try{
    const wb=XLSX.read(new Uint8Array(await f.arrayBuffer()),{type:"array"}),A=XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]],{header:1,raw:true,defval:""});
    const cfRe=/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[A-EHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/i;
    const hi=A.slice(0,10).findIndex(r=>r.some(v=>/fiscale/i.test(String(v))));
    let iCf=0,iCo=1,start=0;
    if(hi>=0){iCf=A[hi].findIndex(v=>/fiscale/i.test(String(v)));const k=A[hi].findIndex(v=>/costo|importo|totale/i.test(String(v)));iCo=k>=0?k:iCf+1;start=hi+1}
    const righe=A.slice(start).map(r=>({cf:String(r[iCf]||"").trim().toUpperCase().replace(/\s/g,""),costo:numX(r[iCo])})).filter(r=>cfRe.test(r.cf)&&r.costo!=null);
    if(!righe.length){toast("Nel file non trovo righe con codice fiscale e costo (colonne: Codice fiscale, Costo).",7000);return}
    if(!(await ask(`Importare ${righe.length} costi mensili in ${MESI[S.cp.m-1]} ${S.cp.y}? I costi già presenti per quei dipendenti vengono sostituiti.`,"Importa")))return;
    const r=await api("costi_mensili_salva",{anno:S.cp.y,mese:S.cp.m,righe});
    toast(`${r.salvati} costi importati`+(r.nonTrovati.length?` · ${r.nonTrovati.length} codici fiscali non trovati in anagrafica: ${r.nonTrovati.slice(0,6).join(", ")}${r.nonTrovati.length>6?"…":""}`:""),9000);
    apriCostiPers();
  }catch(err){toast(err.message,7000)}
});
$("cpXls").onclick=()=>{if(typeof XLSX==="undefined"||!S.cp)return;
  const aoa=[["Dipendente","Codice fiscale","Codice project","Ore lavorate","Costo mensile","Costo orario"],...S.cp.L.map(d=>{const o=S.cp.ore?r2(S.cp.ore.get(norm(d.nominativo))||0):null;return [d.nominativo,d.cf,d.codiceProject,o,d.costo,d.costo!=null&&o?r2(d.costo/o):null]})];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Costo personale");XLSX.writeFile(wb,`Costo_personale_${S.cp.y}_${String(S.cp.m).padStart(2,"0")}.xlsx`)};

/* ================= Contabilità -> Preventivo / consuntivo =================
   Preventivo (programma): ricavi = canoni per competenza + richieste extra chiuse nel periodo; manodopera = ore del budget (P)
   valorizzate al costo orario del mese (dei dipendenti previsti, e medio dell'azienda per le ore non coperte); materiali e altri costi = budget Mat/Att.
   Consuntivo (Project): righe dell'analitica importata, per centro di costo collegato al cantiere e voce convertita. */
function apriConfronto(){
  if(!$("cfDa").options.length){const o=MESI.map((m,i)=>`<option value="${i+1}">${m}</option>`).join("");$("cfDa").innerHTML=o;$("cfA").innerHTML=o;const t=new Date();$("cfAnno").value=t.getFullYear();$("cfDa").value=1;$("cfA").value=t.getMonth()+1}
  const cl=new Map();for(const c of S.cantieri.values())cl.set(c.clienteId,c.cliente);const cur=$("cfCli").value;
  $("cfCli").innerHTML=`<option value="">Tutti</option>`+[...cl].sort((a,b)=>String(a[1]).localeCompare(String(b[1]),"it")).map(([id,n])=>`<option value="${id}">${esc(n)}</option>`).join("");$("cfCli").value=cur;
  if(S.cf)renderConfronto();
}
$("cfCalc").onclick=calcolaConfronto;
async function calcolaConfronto(){
  const y=+$("cfAnno").value,m1=+$("cfDa").value,m2=+$("cfA").value;if(m2<m1){toast("Il mese finale è prima di quello iniziale");return}
  $("cfCalc").disabled=true;$("cfWrap").innerHTML=`<div class="empty">Calcolo in corso…</div>`;
  try{
    await caricaDati();   // anagrafiche aggiornate (collegamenti ai centri di costo, canoni)
    const D=await api("confronto",undefined,`&anno=${y}&mda=${m1}&ma=${m2}`);
    const mesi=[];let senzaRil=false;
    for(let m=m1;m<=m2;m++){$("cfWrap").innerHTML=`<div class="empty">Lettura della Rilevazione ore di ${MESI[m-1]} ${y}…</div>`;let R=null;try{R=await meseCalc(y,m)}catch(_){senzaRil=true}mesi.push({m,R})}
    S.cf={y,m1,m2,D,mesi,senzaRil,U:elaboraConfronto(y,m1,m2,D,mesi),UM:mesi.map(x=>({m:x.m,U:new Map(elaboraConfronto(y,x.m,x.m,D,[x]).map(u=>[u.k,u]))}))};renderConfronto();
  }catch(err){toast(err.message,7000);$("cfWrap").innerHTML=`<div class="empty">${esc(err.message)}</div>`}
  $("cfCalc").disabled=false;
}
function elaboraConfronto(y,m1,m2,D,mesi){
  const conto=id=>S.conti.find(c=>c.id===id),U=new Map(),dipByNorm=new Map();for(const d of S.dipendenti.values())dipByNorm.set(norm(d.nominativo),d.id);
  const unita=(c,cdc,desc)=>{const k=cdc?"cdc:"+cdc:"k:"+c.id;if(!U.has(k))U.set(k,{k,cdc:cdc||"",cant:[],nome:desc||"",clienteId:0,cliente:"",
    ricPrev:0,ricEff:0,manPrev:0,manEff:0,orePrev:0,oreEff:0,matPrev:0,matEff:0,manNoCosto:0,det:new Map(),extra:[]});const u=U.get(k);
    if(c&&!u.cant.includes(c)){u.cant.push(c);u.clienteId=u.clienteId||c.clienteId;u.cliente=u.cliente||c.cliente}return u};
  const det=(u,k,nome,cat,prev,eff)=>{if(!u.det.has(k))u.det.set(k,{nome,cat,prev:0,eff:0});const x=u.det.get(k);x.prev+=prev;x.eff+=eff};
  // gruppi: cantieri e centri di costo collegati tra loro (un cantiere può avere più centri di costo, un centro di costo più cantieri)
  const par=new Map(),trova=x=>{while(par.get(x)!==x){par.set(x,par.get(par.get(x)));x=par.get(x)}return x},unisci=(a,b)=>{for(const x of [a,b])if(!par.has(x))par.set(x,x);par.set(trova(a),trova(b))};
  const cdcDi=c=>String(c.cdcProject||"").split(",").filter(Boolean);
  for(const c of S.cantieri.values()){unisci("k"+c.id,"k"+c.id);for(const x of cdcDi(c))unisci("k"+c.id,"c"+x)}
  const gruppo=new Map();for(const c of S.cantieri.values()){const r=trova("k"+c.id);if(!gruppo.has(r))gruppo.set(r,{cdc:new Set(),cant:[]});const g=gruppo.get(r);g.cant.push(c);cdcDi(c).forEach(x=>g.cdc.add(x))}
  const cantU=c=>{const g=gruppo.get(trova("k"+c.id)),cdc=[...g.cdc].sort().join(", ");return unita(c,cdc,null)};
  // costo orario per dipendente e mese, e medio del mese
  const co=new Map(),medio=new Map();
  for(const {m,R} of mesi){if(!R)continue;const ore=oreLavorate(R);let tc=0,to=0;
    for(const [id,mm,costo] of D.costi){if(mm!==m)continue;const d=S.dipendenti.get(id),h=d?ore.get(norm(d.nominativo))||0:0;if(h>0){co.set(id+"|"+m,costo/h);tc+=costo;to+=h}}
    if(to>0)medio.set(m,tc/to)}
  // preventivo: canoni, manodopera, budget
  for(const {m,R} of mesi){
    const ini=iso(dn(y,m,1)),fin=iso(dn(y,m,daysIn(y,m)));
    for(const c of S.cantieri.values()){
      for(const cn of canoniDi(c.id))if(+cn.importo>0&&overlap(cn.inizio,cn.fine,fromIso(ini),fromIso(fin))){const u=cantU(c);u.ricPrev+=+cn.importo;
        const ct=conto(cn.contoRicavoId)||S.conti.find(x=>x.uso==="canoni"&&x.tipo==="ricavo");det(u,ct?"c:"+ct.id:"ric:canoni",ct?`${ct.codice} ${ct.descrizione}`:"Canoni","ric",+cn.importo||0,0)}
    }
    if(R)for(const b of R.blocks){if(b.extra)continue;const c=b.c,u=cantU(c),P=sum(b.P);if(!P&&!b.righe.length)continue;
      let costo=0,oreA=0,noC=0;
      for(const r of b.righe){if(r.tipo!=="A")continue;const h=sum(r.base);oreA+=h;const id=dipByNorm.get(norm(r.nome)),x=id?co.get(id+"|"+m):null,cc=x??medio.get(m);if(cc==null)noC+=h;else costo+=h*cc}
      const resto=Math.max(0,P-oreA);if(medio.has(m))costo+=resto*medio.get(m);else noC+=resto;
      u.orePrev+=P;u.manPrev+=costo;u.manNoCosto+=noC;det(u,"man","Manodopera","man",costo,0)}
  }
  for(const [cid,contoId,mesiB,art] of D.budget){const c=S.cantieri.get(cid);if(!c)continue;const u=cantU(c);let v=0;for(let m=m1;m<=m2;m++)v+=+(mesiB[m-1]||0);if(!v)continue;
    const ct=conto(contoId);u.matPrev+=v;det(u,"c:"+contoId,ct?`${ct.codice} ${ct.descrizione}`:"Budget senza voce di spesa","mat",v,0)}
  const inPer=ym=>{const m=+String(ym).slice(5,7);return +String(ym).slice(0,4)===y&&m>=m1&&m<=m2};
  for(const q of D.richieste){if(!inPer(q.ym))continue;const c=S.cantieri.get(q.cantiereId);if(!c)continue;const u=cantU(c);u.ricPrev+=q.valore;u.extra.push(q);det(u,"ric:extra","Richieste extra","ric",q.valore,0)}
  // consuntivo da Project
  for(const [cdc,ym,contoId,vds,r,cc,q,n,desc] of D.progetto){if(!inPer(ym))continue;
    const g=par.has("c"+cdc)?gruppo.get(trova("c"+cdc)):null,u=g?cantU(g.cant[0]):unita(null,cdc,desc);if(g)g.cant.forEach(c=>cantU(c));
    const ct=conto(contoId);
    if(r){u.ricEff+=r;det(u,ct&&ct.tipo==="ricavo"?"c:"+contoId:"ricv:"+(ct?contoId:vds),ct?`${ct.codice} ${ct.descrizione}`:`${vds} (VdS da convertire)`,"ric",0,r)}
    if(cc){if(ct&&ct.uso==="personale"){u.manEff+=cc;u.oreEff+=q;det(u,"man","Manodopera","man",0,cc)}
      else{u.matEff+=cc;det(u,ct?"c:"+contoId:"v:"+vds,ct?`${ct.codice} ${ct.descrizione}`:`${vds} (VdS da convertire)`,"mat",0,cc)}}
  }
  return [...U.values()].map(u=>({...u,nome:u.cant.length?u.cant.map(c=>c.cantiere).join(" + "):u.nome,collegato:!!u.cant.length,margPrev:u.ricPrev-u.manPrev-u.matPrev,margEff:u.ricEff-u.manEff-u.matEff}))
    .filter(u=>u.ricPrev||u.ricEff||u.manPrev||u.manEff||u.matPrev||u.matEff);
}
let cfAperti=new Set();
function renderConfronto(){
  const C=S.cf;if(!C)return;const fc=$("cfCli").value,q=$("cfTxt").value.trim().toLowerCase();
  const L=C.U.filter(u=>(!fc||String(u.clienteId)===fc)&&(!q||`${u.nome} ${u.cdc} ${u.cliente}`.toLowerCase().includes(q))).sort((a,b)=>Number(!!b.cdc)-Number(!!a.cdc)||Number(b.collegato)-Number(a.collegato)||String(a.cliente).localeCompare(String(b.cliente),"it")||a.nome.localeCompare(b.nome,"it"));
  const T=L.reduce((t,u)=>{for(const k of ["ricPrev","ricEff","manPrev","manEff","matPrev","matEff","margPrev","margEff","orePrev","oreEff","manNoCosto"])t[k]+=u[k];return t},{ricPrev:0,ricEff:0,manPrev:0,manEff:0,matPrev:0,matEff:0,margPrev:0,margEff:0,orePrev:0,oreEff:0,manNoCosto:0});
  const e0=v=>nI.format(Math.round(v)),dl=(p,e,costo)=>{const d=e-p;if(Math.abs(d)<0.5)return `<span class="note">0</span>`;const bad=costo?d>0:d<0;return `<span class="${bad?"over":"pos"}">${d>0?"+":""}${e0(d)}</span>`};
  const tile=(t,p,e,costo)=>`<div class="tile"><small>${t}</small><b>${e0(e)} €</b><span class="note">preventivo ${e0(p)} € · ${dl(p,e,costo)}</span></div>`;
  $("cfTiles").innerHTML=tile("Ricavi",T.ricPrev,T.ricEff,false)+tile("Manodopera",T.manPrev,T.manEff,true)+tile("Materiali, attrezzature e altri costi",T.matPrev,T.matEff,true)+tile("Margine",T.margPrev,T.margEff,false);
  const nonColl=L.filter(u=>!u.collegato).length,avvisi=[];
  if(!C.D.importato)avvisi.push("Nessuna analitica di Project importata per questa azienda: il consuntivo è vuoto (Analitica Project → Import mensile).");
  if(nonColl)avvisi.push(`${nonColl} centri di costo di Project non sono collegati a un cantiere (Analitica Project → Centri di costo).`);
  if(L.some(u=>[...u.det.values()].some(x=>x.nome.includes("VdS da convertire"))))avvisi.push("Alcune VdS non sono convertite nel piano dei conti (Analitica Project → Conversione VdS).");
  if(T.manNoCosto>0)avvisi.push(`${nf.format(r2(T.manNoCosto))} ore di budget non valorizzate: manca il costo del personale del mese (Personale → Costo del personale).`);
  if(C.senzaRil)avvisi.push("Non è stato possibile leggere la Rilevazione ore: la manodopera a preventivo non è calcolata.");
  const per=`${MESI[C.m1-1]}${C.m2!==C.m1?" – "+MESI[C.m2-1]:""} ${C.y}`;
  let h=`${avvisi.map(a=>`<p class="note over" style="margin:4px 0">⚠ ${esc(a)}</p>`).join("")}
   <div class="gridwrap" style="max-height:68vh;overflow:auto"><table class="list cfr"><thead><tr><th rowspan="2">Cantiere / centro di costo · ${esc(per)}</th><th colspan="3" class="grp">Ricavi</th><th colspan="3" class="grp">Manodopera</th><th colspan="3" class="grp">Materiali, attrezzature e altri costi</th><th colspan="3" class="grp">Margine</th></tr>
   <tr>${"<th class='num'>Prev.</th><th class='num'>Project</th><th class='num'>Δ</th>".repeat(4)}</tr></thead><tbody>`;
  const celle=u=>`<td class="num">${e0(u.ricPrev)}</td><td class="num">${e0(u.ricEff)}</td><td class="num">${dl(u.ricPrev,u.ricEff,false)}</td>
      <td class="num" title="${nf.format(r2(u.orePrev))} h di budget">${e0(u.manPrev)}${u.manNoCosto?` <span class="over" title="${nf.format(r2(u.manNoCosto))} h senza costo">*</span>`:""}</td><td class="num" title="${nf.format(r2(u.oreEff))} h in Project">${e0(u.manEff)}</td><td class="num">${dl(u.manPrev,u.manEff,true)}</td>
      <td class="num">${e0(u.matPrev)}</td><td class="num">${e0(u.matEff)}</td><td class="num">${dl(u.matPrev,u.matEff,true)}</td>
      <td class="num"><b>${e0(u.margPrev)}</b></td><td class="num"><b>${e0(u.margEff)}</b></td><td class="num">${dl(u.margPrev,u.margEff,false)}</td>`;
  const vuoto={ricPrev:0,ricEff:0,manPrev:0,manEff:0,matPrev:0,matEff:0,margPrev:0,margEff:0,orePrev:0,oreEff:0,manNoCosto:0};
  if($("cfVista").value==="mese"){
    for(const u of L){
      h+=`<tr class="cfhead${u.collegato?"":" noncoll"}"><td colspan="13"><b>${esc(u.nome)}</b> <span class="note">${esc(u.cliente)}${u.cdc?" · cdc "+esc(u.cdc):` · <span class="over">nessun centro di costo</span>`}${u.collegato?"":` · <span class="over">non collegato a un cantiere</span>`}</span></td></tr>`;
      for(const x of C.UM)h+=`<tr class="sub"><td style="padding-left:24px">${MESI[x.m-1]} ${C.y}</td>${celle(x.U.get(u.k)||vuoto)}</tr>`;
      h+=`<tr class="cfprog"><td style="padding-left:24px"><b>Progressivo ${MESI3[C.m1-1]}–${MESI3[C.m2-1]}</b></td>${celle(u)}</tr>`;
    }
  }else
  for(const u of L){const o=cfAperti.has(u.k);
    h+=`<tr class="click ${u.collegato?"":"noncoll"}" data-cfk="${esc(u.k)}"><td><b>${o?"▾":"▸"} ${esc(u.nome)}</b><br><span class="note">${esc(u.cliente)}${u.cdc?" · cdc "+esc(u.cdc):` · <span class="over">nessun centro di costo</span>`}${u.collegato?"":` · <span class="over">non collegato a un cantiere</span>`}</span></td>
${celle(u)}</tr>`;
    if(o){const cats={ric:"Ricavi",man:"Manodopera",mat:"Costi"};
      for(const cat of ["ric","man","mat"])for(const x of [...u.det.values()].filter(x=>x.cat===cat).sort((a,b)=>a.nome.localeCompare(b.nome,"it")))
        h+=`<tr class="sub"><td style="padding-left:28px">${cats[cat]} · ${esc(x.nome)}${cat==="man"?` <span class="note">(ore: budget ${nf.format(r2(u.orePrev))} · Project ${nf.format(r2(u.oreEff))})</span>`:""}</td>
          ${cat==="ric"?`<td class="num">${e0(x.prev)}</td><td class="num">${e0(x.eff)}</td><td class="num">${dl(x.prev,x.eff,false)}</td><td colspan="9"></td>`:cat==="man"?`<td colspan="3"></td><td class="num">${e0(x.prev)}</td><td class="num">${e0(x.eff)}</td><td class="num">${dl(x.prev,x.eff,true)}</td><td colspan="6"></td>`:`<td colspan="6"></td><td class="num">${e0(x.prev)}</td><td class="num">${e0(x.eff)}</td><td class="num">${dl(x.prev,x.eff,true)}</td><td colspan="3"></td>`}</tr>`;
      for(const q of u.extra)h+=`<tr class="sub"><td style="padding-left:44px" colspan="13"><span class="note">Richiesta ${esc(q.numero)} · ${esc(q.oggetto)} · ${nf.format(q.valore)} €${q.daRendiconto?"":" (importo: manca la rendicontazione)"}</span></td></tr>`;
    }
  }
  h+=`</tbody><tfoot><tr><td>Totale · ${L.length} righe</td><td class="num">${e0(T.ricPrev)}</td><td class="num">${e0(T.ricEff)}</td><td class="num">${dl(T.ricPrev,T.ricEff,false)}</td><td class="num">${e0(T.manPrev)}</td><td class="num">${e0(T.manEff)}</td><td class="num">${dl(T.manPrev,T.manEff,true)}</td>
    <td class="num">${e0(T.matPrev)}</td><td class="num">${e0(T.matEff)}</td><td class="num">${dl(T.matPrev,T.matEff,true)}</td><td class="num">${e0(T.margPrev)}</td><td class="num">${e0(T.margEff)}</td><td class="num">${dl(T.margPrev,T.margEff,false)}</td></tr></tfoot></table></div>
   <p class="note">Δ = Project − preventivo: in verde gli scostamenti favorevoli (più ricavi, meno costi), in rosso quelli sfavorevoli. ${$("cfVista").value==="mese"?"Per ogni cantiere i singoli mesi e il progressivo del periodo; il dettaglio per voce è nella vista Progressivo.":"Clicca una riga per il dettaglio per voce."} * ore di budget senza costo del personale del mese.</p>`;
  $("cfWrap").innerHTML=h;
}
$("cfWrap").addEventListener("click",e=>{const tr=e.target.closest("tr[data-cfk]");if(!tr)return;const k=tr.dataset.cfk;cfAperti.has(k)?cfAperti.delete(k):cfAperti.add(k);renderConfronto()});
$("cfCli").addEventListener("change",renderConfronto);$("cfVista").addEventListener("change",renderConfronto);$("cfTxt").addEventListener("input",renderConfronto);
$("cfXls").onclick=()=>{if(typeof XLSX==="undefined"||!S.cf){toast("Calcola prima il confronto");return}
  const aoa=[["Cantiere / centro di costo","Cliente","Centro di costo","Ricavi prev.","Ricavi Project","Manodopera prev.","Manodopera Project","Ore budget","Ore Project","Mat./altri costi prev.","Mat./altri costi Project","Margine prev.","Margine Project"]];
  for(const u of S.cf.U)aoa.push([u.nome,u.cliente,u.cdc,r2(u.ricPrev),r2(u.ricEff),r2(u.manPrev),r2(u.manEff),r2(u.orePrev),r2(u.oreEff),r2(u.matPrev),r2(u.matEff),r2(u.margPrev),r2(u.margEff)]);
  const aoa2=[["Cantiere / centro di costo","Categoria","Voce","Preventivo","Project"]];
  for(const u of S.cf.U)for(const x of u.det.values())aoa2.push([u.nome,{ric:"Ricavi",man:"Manodopera",mat:"Costi"}[x.cat],x.nome,r2(x.prev),r2(x.eff)]);
  const aoa3=[["Cantiere / centro di costo","Mese","Ricavi prev.","Ricavi Project","Manodopera prev.","Manodopera Project","Ore budget","Ore Project","Mat./altri costi prev.","Mat./altri costi Project","Margine prev.","Margine Project"]];
  for(const u of S.cf.U)for(const x of S.cf.UM){const v=x.U.get(u.k);if(v)aoa3.push([u.nome,`${MESI[x.m-1]} ${S.cf.y}`,r2(v.ricPrev),r2(v.ricEff),r2(v.manPrev),r2(v.manEff),r2(v.orePrev),r2(v.oreEff),r2(v.matPrev),r2(v.matEff),r2(v.margPrev),r2(v.margEff)])}
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Progressivo");XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa3),"Mese per mese");XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa2),"Dettaglio");
  XLSX.writeFile(wb,`Preventivo_consuntivo_${S.cf.y}_${S.cf.m1}-${S.cf.m2}.xlsx`)};

/* ================= Commerciale -> Preventivi =================
   Offerta tecnico-economica: numero/revisione, cliente, testi (sezioni) dal modello dell'azienda, stati con storico,
   Word dal modello aziendale, PDF unico (offerta + allegati da stampare), documenti a corredo non stampati. */
const STATI_PREV={richiesto:"Richiesto",fatto:"Fatto",inviato:"Inviato",accettato:"Accettato",non_accettato:"Non accettato",standby:"Standby"};
const TIPI_SEZ={testo:"Testo",offerta:"Offerta economica (tabella importi)",tariffe:"Tariffe (tabella voci)"};
async function apriPreventivi(){
  try{S.pvL=(await api("preventivi")).preventivi}catch(err){toast(err.message);return}
  const anni=[...new Set(S.pvL.map(p=>p.anno))].sort((a,b)=>b-a),ca=$("pvAnno").value;
  $("pvAnno").innerHTML=`<option value="">Tutti</option>`+anni.map(a=>`<option>${a}</option>`).join("");$("pvAnno").value=anni.includes(+ca)?ca:"";
  if($("pvStato").options.length<2)$("pvStato").innerHTML+=Object.entries(STATI_PREV).map(([k,v])=>`<option value="${k}">${v}</option>`).join("");
  const cl=new Map(S.pvL.map(p=>[p.clienteId,p.cliente])),cc=$("pvCli").value;
  $("pvCli").innerHTML=`<option value="">Tutti</option>`+[...cl].sort((a,b)=>String(a[1]).localeCompare(String(b[1]),"it")).map(([id,n])=>`<option value="${id}">${esc(n)}</option>`).join("");$("pvCli").value=cc;
  $("pvNuovo").hidden=!puoM("preventivi");
  if(S.pv)renderPreventivo();else renderPreventivi();
}
function renderPreventivi(){
  $("pvBar").hidden=false;
  const fa=$("pvAnno").value,fs=$("pvStato").value,fc=$("pvCli").value,q=$("pvTxt").value.trim().toLowerCase(),ult=$("pvUltime").checked;
  const L=(S.pvL||[]).filter(p=>(!fa||String(p.anno)===fa)&&(!fs||p.stato===fs)&&(!fc||String(p.clienteId)===fc)&&(!ult||p.ultima)&&(!q||`${p.protocollo} ${p.cliente} ${p.oggetto}`.toLowerCase().includes(q)));
  const tot=s=>sum(L.filter(p=>p.stato===s).map(p=>p.importo||0));
  $("pvOff").innerHTML=`<div class="tiles4">${["inviato","accettato","non_accettato","standby"].map(s=>`<div class="tile"><small>${STATI_PREV[s]}</small><b>${L.filter(p=>p.stato===s).length}</b><span class="note">${nf.format(tot(s))} €</span></div>`).join("")}</div>
   <div class="cardwide"><table class="list"><thead><tr><th>Prot.</th><th>Data</th><th>Cliente</th><th>Oggetto</th><th class="num">Importo €</th><th>Stato</th><th>Allegati</th><th>Ultima modifica</th></tr></thead><tbody>
   ${L.length?L.map(p=>`<tr class="click" data-pvid="${p.id}"><td><b>${esc(p.protocollo)}</b>${p.ultima?"":` <span class="note">(non ultima)</span>`}</td><td>${esc(itDate(p.data))}</td><td>${esc(p.cliente)}</td><td>${esc(String(p.oggetto).slice(0,110))}</td>
     <td class="num">${p.importo!=null?nf.format(p.importo):""}</td><td><span class="pvst pvst-${p.stato}">${STATI_PREV[p.stato]}</span>${p.contratto?`<span class="note" style="display:block">contratto ${esc(p.contratto)}</span>`:p.richiesta?`<span class="note" style="display:block">richiesta ${esc(p.richiesta)}</span>`:""}</td><td>${p.nAllegati||""}</td><td class="note">${esc(itDateTime(p.aggiornato))} · ${esc(p.aggiornatoDa)}</td></tr>`).join("")
     :`<tr><td colspan="8" class="empty">Nessun preventivo.</td></tr>`}</tbody></table></div>`;
}
["pvAnno","pvStato","pvCli","pvUltime"].forEach(id=>$(id).addEventListener("change",()=>{if(!S.pv)renderPreventivi()}));$("pvTxt").addEventListener("input",()=>{if(!S.pv)renderPreventivi()});
$("pvOff").addEventListener("click",e=>{const tr=e.target.closest("tr[data-pvid]");if(tr&&!S.pv)apriPreventivo(+tr.dataset.pvid)});
async function apriPreventivo(id){try{const d=await api("preventivo",undefined,"&id="+id);S.pv=d.preventivo;S.pvDirty=false;renderPreventivo();$("pvOff").scrollIntoView({block:"start"})}catch(err){toast(err.message)}}
function destinatarioDa(k){if(!k)return "";return [k.ragione_sociale,k.indirizzo,[k.cap,k.citta,k.provincia].filter(Boolean).join(" ")].filter(x=>String(x||"").trim()).join("\n")}
$("pvNuovo").onclick=async()=>{
  let m,ver;try{const d=await api("modello_preventivo",undefined,"&data="+oggiIso());m=d.modello;ver=d.versione}catch(err){toast(err.message);return}
  S.pv={modelloId:ver?ver.id:0,modelloDal:ver?ver.dal:"",id:0,protocollo:"(nuovo)",data:oggiIso(),clienteId:0,destinatario:"",attenzione:"",luogo:m.luogo||"",referente:m.referente||S.user.nome||"",oggetto:m.oggetto||"",sezioni:clone(m.sezioni||[]),note:"",stato:"richiesto",stati:[],revisioni:[],stampa:[],corredo:[],pdfOfferta:[],titolo:m.titolo,versione:0};
  S.pvDirty=true;renderPreventivo();setTimeout(()=>$("pv_cli")?.focus(),50);
};
/* evasione del preventivo accettato: con un contratto oppure con una richiesta extra (attività extra) */
function htmlEvasione(p,m){
  if(p.contrattoId)return `<b>Evaso con il contratto</b> <a href="#" data-goctr="${p.contrattoId}"><b>${esc(p.contratto)}</b> ↗</a>`;
  if(p.richiestaId)return `<b>Evaso con la richiesta extra</b> <a href="#" data-goric="${p.richiestaId}"><b>${esc(p.richiesta)}</b> ↗</a>${m?` <button class="btn small" type="button" data-ric-togli="1">Scollega</button>`:""}`;
  if(p.stato!=="accettato")return `<span class="note">Quando il preventivo è Accettato potrai evaderlo con un contratto oppure con una richiesta extra.</span>`;
  if(!m)return `<span class="note">Preventivo accettato, non ancora evaso.</span>`;
  const R=p.richiesteDisponibili||[];
  return `<b>Preventivo accettato: come viene evaso?</b><div class="actions" style="margin-top:6px;flex-wrap:wrap">
    ${puoM("contratti")?`<button class="btn small primary" type="button" id="pvCreaCtr">Crea contratto</button>`:""}
    ${puoM("richieste")?`<button class="btn small primary" type="button" id="pvCreaRic">Crea richiesta extra</button>
      ${R.length?`<span class="note">oppure</span><select id="pvRicSel" style="max-width:420px"><option value="0">— richiesta extra aperta da collegare —</option>${R.map(q=>`<option value="${q.id}">${esc(q.numero)} · ${esc(q.cliente)} · ${esc(String(q.oggetto).slice(0,60))}</option>`).join("")}</select><button class="btn small" type="button" id="pvColRic">Collega</button>`:""}`:""}</div>
    <span class="note">Per collegarlo a un contratto già esistente usa la scheda del contratto.</span>`;
}
/* ---------- editor delle sezioni (usato dal preventivo e dal modello) ---------- */
function htmlSezioni(sez,m,opts={}){
  return `<div class="pvsez">${sez.map((s,i)=>`<div class="pvs" data-si="${i}">
    <div class="rowflex"><b class="pvnum">${i+1}.</b><input class="tbin pvtit" data-sf="titolo" value="${esc(s.titolo)}" placeholder="Titolo della sezione" ${m?"":"disabled"}>
      <span class="note">${esc(TIPI_SEZ[s.tipo])}</span>${opts.nonum?`<label class="chk" style="flex-direction:row;font-size:12px" title="Sezione senza numero (es. Premesse)"><input type="checkbox" data-sf="nonum" ${s.nonum?"checked":""} ${m?"":"disabled"} data-libero="1"> senza numero</label>`:""}${m?`<span class="actions"><button class="btn small" type="button" data-sm="-1" title="Sposta su">↑</button><button class="btn small" type="button" data-sm="1" title="Sposta giù">↓</button><button class="btn small danger" type="button" data-sdel="1" title="Togli la sezione">✕</button></span>`:""}</div>
    <textarea class="pvtxt" data-sf="testo" rows="${Math.min(14,Math.max(3,Math.ceil(String(s.testo).length/110)+String(s.testo).split("\n").length))}" ${m?"":"disabled"} placeholder="${s.tipo==="testo"?"Testo":"Testo prima della tabella (facoltativo)"}">${esc(s.testo)}</textarea>
    ${s.tipo==="offerta"?`<table class="simple pvrighe"><tr><th>Soluzione</th><th>Importo €</th><th>Nota</th><th></th></tr>${(s.righe||[]).map((r,j)=>`<tr data-ri="${j}"><td><input class="tbin" data-rf="soluzione" value="${esc(r.soluzione)}" ${m?"":"disabled"}></td><td><input class="tbin" data-rf="importo" inputmode="decimal" style="width:130px;text-align:right" value="${r.importo!=null?esc(fmtIn(r.importo)):""}" ${m?"":"disabled"}></td><td><input class="tbin" data-rf="nota" value="${esc(r.nota)}" style="width:150px" ${m?"":"disabled"}></td><td>${m?`<button class="btn small danger" type="button" data-rdel="${j}">✕</button>`:""}</td></tr>`).join("")}</table>${m?`<button class="btn small" type="button" data-radd="1">+ Riga</button>`:""}`:""}
    ${s.tipo==="tariffe"?`<table class="simple pvrighe"><tr><th>${opts.intest?`<input class="tbin" data-int="0" value="${esc((s.intest||["Voce","Importo"])[0])}" ${m?"":"disabled"} aria-label="Titolo colonna">`:"Voce"}</th><th>${opts.intest?`<input class="tbin" data-int="1" value="${esc((s.intest||["Voce","Importo"])[1])}" ${m?"":"disabled"} aria-label="Titolo colonna">`:"Importo"}</th><th></th></tr>${(s.righe||[]).map((r,j)=>`<tr data-ri="${j}"><td><input class="tbin" data-rf="voce" value="${esc(r.voce)}" ${m?"":"disabled"}></td><td><input class="tbin" data-rf="importo" value="${esc(r.importo)}" style="width:220px" ${m?"":"disabled"}></td><td>${m?`<button class="btn small danger" type="button" data-rdel="${j}">✕</button>`:""}</td></tr>`).join("")}</table>${m?`<button class="btn small" type="button" data-radd="1">+ Riga</button>`:""}`:""}
    ${s.tipo!=="testo"?`<textarea class="pvtxt" data-sf="dopo" rows="2" ${m?"":"disabled"} placeholder="Testo dopo la tabella (facoltativo)">${esc(s.dopo||"")}</textarea>`:""}
  </div>`).join("")}</div>
  ${m?`<div class="actions" style="margin-top:8px"><select class="pvNuovaSez" data-nosearch="1">${Object.entries(TIPI_SEZ).map(([k,v])=>`<option value="${k}">${v}</option>`).join("")}</select><button class="btn" type="button" data-sadd="1">+ Aggiungi sezione</button></div>
   <p class="note">Nei testi: una riga che inizia con <b>-</b> diventa un punto elenco${opts.nonum?`, con <b>+</b> un elenco A. B. C., con <b>::</b> una riga centrata`:""}; <b>**testo**</b> va in grassetto. Le sezioni vengono numerate da sole.${opts.nonum?` Segnaposto: <code>{{decorrenza}}</code> <code>{{scadenza}}</code> <code>{{preavviso}}</code> <code>{{cliente}}</code> <code>{{sede_cliente}}</code> <code>{{azienda}}</code> <code>{{valore_annuo}}</code> <code>{{valore_totale}}</code> <code>{{luogo}}</code> <code>{{data}}</code> <code>{{numero}}</code> <code>{{oggetto}}</code>.`:""}</p>`:""}`;
}
/* gestione eventi delle sezioni: lavora sull'array sez e chiama ridisegna() dopo le modifiche strutturali */
function eventiSezioni(box,getSez,dirty,ridisegna){
  box.addEventListener("input",e=>{const t=e.target,d=t.closest("[data-si]");if(!d)return;const s=getSez(t)[+d.dataset.si];
    if(t.dataset.int!==undefined){s.intest=s.intest||["Voce","Importo"];s.intest[+t.dataset.int]=t.value;dirty();return}
    if(t.dataset.sf==="nonum"){s.nonum=t.checked?1:0;dirty();return}
    if(t.dataset.sf){s[t.dataset.sf]=t.value;dirty()}
    if(t.dataset.rf){const r=s.righe[+t.closest("[data-ri]").dataset.ri];r[t.dataset.rf]=t.dataset.rf==="importo"&&s.tipo==="offerta"?(t.value.trim()===""?null:parseImp(t.value)):t.value;dirty()}});
  box.addEventListener("click",e=>{const b=e.target.closest("button");if(!b||!(b.dataset.sm||b.dataset.sdel||b.dataset.radd||b.dataset.rdel!==undefined||b.dataset.sadd))return;const S2=getSez(b);if(!S2)return;const d=b.closest("[data-si]"),i=d?+d.dataset.si:-1;
    if(b.dataset.sm){const j=i+(+b.dataset.sm);if(j<0||j>=S2.length)return;[S2[i],S2[j]]=[S2[j],S2[i]];dirty();ridisegna(b)}
    else if(b.dataset.sdel){if(!confirm(`Togliere la sezione "${S2[i].titolo}"?`))return;S2.splice(i,1);dirty();ridisegna(b)}
    else if(b.dataset.radd){S2[i].righe=S2[i].righe||[];S2[i].righe.push(S2[i].tipo==="offerta"?{soluzione:"",importo:null,nota:"(iva esclusa)"}:{voce:"",importo:""});dirty();ridisegna(b)}
    else if(b.dataset.rdel!==undefined){S2[i].righe.splice(+b.dataset.rdel,1);dirty();ridisegna(b)}
    else if(b.dataset.sadd){const tp=b.parentElement.querySelector("select.pvNuovaSez").value;S2.push(tp==="testo"?{tipo:"testo",titolo:"",testo:""}:{tipo:tp,titolo:tp==="offerta"?"Offerta economica":"Tariffe",testo:"",righe:[],dopo:""});dirty();ridisegna(b)}});
}
function renderPreventivo(){
  const p=S.pv,m=puoM("preventivi");$("pvBar").hidden=true;
  const cli=[...S.clienti.values()].filter(k=>k.attivo||k.id===p.clienteId).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  const tot=sum(p.sezioni.filter(s=>s.tipo==="offerta").flatMap(s=>(s.righe||[]).map(r=>+r.importo||0)));
  const lista=(L,tipo,ordina)=>L.length?`<table class="simple">${L.map((a,i)=>`<tr><td>${ordina?`<b>${i+1}.</b> `:""}<a href="${urlAll(a.id)}" target="_blank" rel="noopener">${esc(a.nome)}</a> <span class="note">· ${dimF(a.dimensione)} · ${esc(a.caricatoDa)}</span></td>
     <td style="text-align:right;white-space:nowrap">${m&&ordina?`<button class="btn small" type="button" data-aord="${a.id}" data-dir="-1">↑</button><button class="btn small" type="button" data-aord="${a.id}" data-dir="1">↓</button>`:""}${m?` <button class="btn small danger" type="button" data-pvadel="${a.id}">Elimina</button>`:""}</td></tr>`).join("")}</table>`:`<p class="note">Nessun file.</p>`;
  const up=(tipo,acc,lbl)=>m&&p.id?`<div class="actions" style="margin-top:6px"><input type="file" id="pvF_${tipo}" ${tipo==="prev_pdf"?"":"multiple"} accept="${acc}"><button class="btn" type="button" data-pvup="${tipo}">${lbl}</button></div>`:"";
  $("pvOff").innerHTML=`<button class="back" id="pvBack">← Torna all'elenco preventivi</button>
  <div class="card"><div class="rowflex"><h2 style="margin:0">${p.id?`Preventivo ${esc(p.protocollo)} del ${esc(itDate(p.data))}`:"Nuovo preventivo"} ${p.id?`<span class="pvst pvst-${p.stato}">${STATI_PREV[p.stato]}</span>`:""}</h2>
    <span class="actions">${p.id?`<button class="btn" type="button" id="pvWord">Scarica Word</button><button class="btn primary" type="button" id="pvPdf">PDF unico (offerta + allegati)</button>`:""}${m&&p.id?`<button class="btn" type="button" id="pvRev">Nuova revisione</button>${(S.user.aziende||[]).length>1?`<button class="btn" type="button" id="pvSposta" title="Sposta il preventivo (con tutte le revisioni) in un'altra azienda: il numero resta uguale">Sposta in…</button>`:""}<button class="btn danger" type="button" id="pvDel">Elimina</button>`:""}</span></div>
    ${p.revisioni.length>1?`<p class="note">Revisioni: ${p.revisioni.map(r=>r.id===p.id?`<b>${p.numero}/${r.revisione}</b>`:`<a href="#" data-pvrev="${r.id}">${p.numero}/${r.revisione}</a> (${STATI_PREV[r.stato]})`).join(" · ")}</p>`:""}
    ${p.id?`<div class="pvstati"><span class="note">Stato:</span> ${Object.entries(STATI_PREV).map(([k,v])=>`<button type="button" class="btn small pvst-b ${k===p.stato?"pvst pvst-"+k:""}" data-pvst="${k}" ${m?"":"disabled"}>${v}</button>`).join("")}
      <span class="note" style="margin-left:10px">${p.stati.slice().reverse().slice(0,4).map(s=>`${STATI_PREV[s.stato]||s.stato} ${esc(itDateTime(s.quando))} (${esc(s.utente)})${s.nota?" – "+esc(s.nota):""}`).join(" · ")}${p.stati.length>4?` · <a href="#" id="pvStor">storico completo</a>`:""}</span></div>`:""}
    <form id="pvForm" class="frm" autocomplete="off">
      <label for="pv_cli">Cliente<select id="pv_cli" ${m?"":"disabled"}><option value="0">— scegli —</option>${cli.map(k=>`<option value="${k.id}" ${k.id===p.clienteId?"selected":""}>${esc(k.ragione_sociale)}</option>`).join("")}</select></label>
      ${p.id?"":`<label for="pv_num">Numero<input id="pv_num" inputmode="numeric" placeholder="automatico" title="Lascia vuoto per il numero progressivo automatico; scrivilo solo per continuare una numerazione già esistente"></label>`}<label for="pv_data">Data${!p.id&&p.modelloDal?` <span class="note" title="Testi presi dalla versione del modello in vigore alla data del preventivo">· modello ${p.modelloDal<="2000-01-01"?"di partenza":"dal "+esc(itDate(p.modelloDal))}</span>`:""}<input type="date" id="pv_data" value="${esc(p.data)}" ${m?"":"disabled"}></label>
      <label for="pv_luogo">Luogo<input id="pv_luogo" value="${esc(p.luogo)}" ${m?"":"disabled"}></label>
      <label for="pv_ref">Referente<input id="pv_ref" value="${esc(p.referente)}" ${m?"":"disabled"}></label>
      <label class="wide" for="pv_dest">Destinatario (Spett.le…) ${m?`<button class="btn small" type="button" id="pvDaCli">Prendi dall'anagrafica del cliente</button>`:""}<textarea id="pv_dest" rows="4" ${m?"":"disabled"}>${esc(p.destinatario)}</textarea></label>
      <label class="wide" for="pv_att">Alla cortese attenzione<input id="pv_att" value="${esc(p.attenzione)}" placeholder="es. Alla cortese attenzione del Sig. Mario Rossi" ${m?"":"disabled"}></label>
      <label class="wide" for="pv_ogg">Oggetto<textarea id="pv_ogg" rows="2" ${m?"":"disabled"}>${esc(p.oggetto)}</textarea></label>
      <label for="pv_va">Valore annuo €<input id="pv_va" inputmode="decimal" value="${p.valoreAnnuo!=null?esc(fmtIn(p.valoreAnnuo)):""}" placeholder="es. 62.000" ${m?"":"disabled"}></label>
      <label for="pv_vt">Valore complessivo €<input id="pv_vt" inputmode="decimal" value="${p.valoreTotale!=null?esc(fmtIn(p.valoreTotale)):""}" placeholder="intera durata" ${m?"":"disabled"}></label>
      <label for="pv_vcalc" style="align-self:end">${m?`<button class="btn small" type="button" id="pvVtot" title="Valore complessivo = totale dell'offerta economica">= totale offerta</button>`:""}</label>
      ${p.id?`<div class="wide pvcontr">${htmlEvasione(p,m)}</div>`:""}
      <label class="wide" for="pv_note">Note interne (non stampate)<textarea id="pv_note" rows="2" ${m?"":"disabled"}>${esc(p.note)}</textarea></label>
    </form></div>
  <div class="card"><div class="rowflex"><h2 style="margin:0">Testo dell'offerta</h2><span class="note">Totale offerta economica: <b>${nf.format(tot)} €</b></span></div><div id="pvSezBox">${htmlSezioni(p.sezioni,m)}</div></div>
  ${p.id?`<div class="card"><h2>Allegati da stampare in coda all'offerta</h2><p class="note">PDF o immagini, uniti nell'ordine indicato al PDF dell'offerta (es. planimetrie, capitolato, schede tecniche).</p>${lista(p.stampa,"prev_stampa",true)}${up("prev_stampa",".pdf,.jpg,.jpeg,.png","Carica")}</div>
  <div class="card"><h2>Documenti a corredo (non stampati)</h2><p class="note">Restano nel preventivo ma non vanno nel PDF: es. l'Excel con l'analisi dei costi e il calcolo del preventivo.</p>${lista(p.corredo,"prev_corredo",false)}${up("prev_corredo",".pdf,.xlsx,.xls,.xlsm,.docx,.doc,.csv,.txt,.zip,.jpg,.jpeg,.png,.pptx,.eml,.msg","Carica")}</div>
  <div class="card"><h2>PDF dell'offerta (facoltativo)</h2><p class="note">Se hai ritoccato il Word, salvalo in PDF e caricalo qui: nel PDF unico verrà usato al posto dell'offerta generata dal programma.</p>${lista(p.pdfOfferta,"prev_pdf",false)}${up("prev_pdf",".pdf",p.pdfOfferta.length?"Sostituisci":"Carica")}</div>`
   :`<div class="card"><p class="note">Salva il preventivo: poi potrai caricare gli allegati, scaricare il Word e il PDF.</p></div>`}
  ${m?`<div class="sticky-save"><span id="pvDirtyLbl" class="${S.pvDirty?"dirty":"note"}">${S.pvDirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions"><button class="btn" type="button" id="pvAnnulla">Annulla modifiche</button><button class="btn primary" type="button" id="pvSalva">Salva preventivo</button></span></div>`:""}`;
}
function pvSporco(){S.pvDirty=true;const l=$("pvDirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
eventiSezioni($("pvOff"),()=>S.pv.sezioni,pvSporco,()=>{$("pvSezBox").innerHTML=htmlSezioni(S.pv.sezioni,puoM("preventivi"))});
$("pvOff").addEventListener("input",e=>{const t=e.target,p=S.pv;if(!p)return;
  if(t.id==="pv_va"||t.id==="pv_vt"){const v=t.value.trim()===""?null:parseImp(t.value);p[t.id==="pv_va"?"valoreAnnuo":"valoreTotale"]=v;pvSporco();return}const map={pv_data:"data",pv_luogo:"luogo",pv_ref:"referente",pv_dest:"destinatario",pv_att:"attenzione",pv_ogg:"oggetto",pv_note:"note"};
  if(map[t.id]){p[map[t.id]]=t.value;pvSporco()}});
$("pvOff").addEventListener("change",e=>{const t=e.target,p=S.pv;if(!p)return;
  if(t.id==="pv_data"&&!p.id&&t.value)dopoData(t,()=>{if(t.value&&!p.id)cambioDataModello(p,t.value)});
  if(t.id==="pv_cli"){p.clienteId=+t.value||0;const k=S.clienti.get(p.clienteId);if(!p.destinatario.trim())p.destinatario=destinatarioDa(k);if(!p.attenzione.trim()&&k&&k.referente)p.attenzione="Alla cortese attenzione di "+k.referente;pvSporco();renderPreventivo()}});
$("pvOff").addEventListener("click",async e=>{
  const b=e.target.closest("button,a");if(!b||!S.pv)return;const p=S.pv;
  if(b.id==="pvBack"){if(S.pvDirty&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;S.pv=null;S.pvDirty=false;apriPreventivi();return}
  if(b.dataset.pvrev){e.preventDefault();if(S.pvDirty&&!(await ask("Ci sono modifiche non salvate. Continuare?","Continua")))return;apriPreventivo(+b.dataset.pvrev);return}
  if(b.id==="pvStor"){e.preventDefault();toast(p.stati.map(s=>`${STATI_PREV[s.stato]||s.stato} ${itDateTime(s.quando)} ${s.utente}${s.nota?" – "+s.nota:""}`).join(" | "),12000);return}
  if(b.id==="pvDaCli"){const k=S.clienti.get(p.clienteId);if(!k){toast("Scegli prima il cliente");return}p.destinatario=destinatarioDa(k);$("pv_dest").value=p.destinatario;pvSporco();return}
  if(b.id==="pvAnnulla"){if(!p.id){S.pv=null;apriPreventivi();return}apriPreventivo(p.id);return}
  if(b.id==="pvSalva"){if(!p.clienteId){toast("Scegli il cliente");return}
    for(const s of p.sezioni)for(const r of (s.tipo==="offerta"?s.righe||[]:[]))if(r.importo!=null&&isNaN(r.importo)){toast(`Importo non valido nella sezione "${s.titolo}"`);return}
    try{const r=await api("preventivo_salva",{id:p.id,modelloId:p.modelloId||0,valoreAnnuo:p.valoreAnnuo??null,valoreTotale:p.valoreTotale??null,numero:p.id?0:(+($("pv_num")?.value||0)||0),versione:p.versione,data:p.data,clienteId:p.clienteId,destinatario:p.destinatario,attenzione:p.attenzione,luogo:p.luogo,referente:p.referente,oggetto:p.oggetto,note:p.note,sezioni:p.sezioni});
      toast("Preventivo salvato");S.pvDirty=false;await apriPreventivo(r.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.pvst){if(S.pvDirty){toast("Salva prima le modifiche");return}const st=b.dataset.pvst;if(st===p.stato)return;
    const nota=prompt(`Stato "${STATI_PREV[st]}": nota facoltativa (es. inviato via PEC, motivo del rifiuto…)`,"");if(nota===null)return;
    try{await api("preventivo_stato",{id:p.id,stato:st,nota});toast(`Stato: ${STATI_PREV[st]}`);apriPreventivo(p.id)}catch(err){toast(err.message,6000)}return}
  if(b.id==="pvRev"){if(S.pvDirty){toast("Salva prima le modifiche");return}if(!(await ask(`Creare una nuova revisione del preventivo ${p.protocollo}? Verranno copiati testi e allegati; la revisione attuale resta consultabile.`,"Crea revisione")))return;
    try{const r=await api("preventivo_revisione",{id:p.id});toast(`Creata la revisione ${r.protocollo}`);apriPreventivo(r.id)}catch(err){toast(err.message,6000)}return}
  if(b.id==="pvVtot"){const tot=sum(p.sezioni.filter(s=>s.tipo==="offerta").flatMap(s=>(s.righe||[]).map(r=>+r.importo||0)));p.valoreTotale=tot||null;$("pv_vt").value=tot?fmtIn(tot):"";pvSporco();return}
  if(b.id==="pvCreaRic"||b.id==="pvColRic"||b.dataset.ricTogli){if(S.pvDirty){toast("Salva prima le modifiche");return}
    const az=b.id==="pvCreaRic"?"crea":b.id==="pvColRic"?"collega":"togli",rid=az==="collega"?+$("pvRicSel").value:0;
    if(az==="collega"&&!rid){toast("Scegli la richiesta extra");return}
    if(!(await ask(az==="crea"?`Creare la richiesta extra (a preventivo) dal preventivo ${p.protocollo}? Cliente, oggetto e importo vengono dal preventivo.`:az==="collega"?"Evadere il preventivo con la richiesta extra scelta?":"Scollegare la richiesta extra dal preventivo? La richiesta resta.",az==="togli"?"Scollega":"Conferma")))return;
    try{const r=await api("preventivo_richiesta",{id:p.id,azione:az,richiestaId:rid});toast(az==="togli"?"Richiesta scollegata":`Preventivo evaso con la richiesta ${r.numero}`);apriPreventivo(p.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.goric){e.preventDefault();if(S.pvDirty&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;
    try{const d=await api("richieste");S.richieste=d.richieste;const n=S.richieste.find(x=>x.id===+b.dataset.goric);if(!n){toast("Richiesta non visibile con i tuoi permessi");return}S.pv=null;S.pvDirty=false;S.qDet=clone(n);S.rend=null;showView("richieste")}catch(err){toast(err.message)}return}
  if(b.id==="pvCreaCtr"){if(S.pvDirty){toast("Salva prima le modifiche");return}if(!(await ask(`Creare il contratto dal preventivo ${p.protocollo}? Cliente, oggetto e valori vengono dal preventivo, i testi dal modello del contratto in vigore.`,"Crea contratto")))return;
    try{const r=await api("contratto_da_preventivo",{preventivoId:p.id});toast("Contratto creato");S.pv=null;S.ct=null;showView("contratti");apriContratto(r.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.goctr){e.preventDefault();if(S.pvDirty&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;S.pv=null;S.pvDirty=false;showView("contratti");apriContratto(+b.dataset.goctr);return}
  if(b.id==="pvSposta"){if(S.pvDirty){toast("Salva prima le modifiche");return}apriSposta(p);return}
  if(b.id==="pvDel"){if(!(await ask(`Eliminare il preventivo ${p.protocollo} con tutti i suoi allegati?`,"Elimina")))return;try{await api("preventivo_elimina",{id:p.id});S.pv=null;toast("Preventivo eliminato");apriPreventivi()}catch(err){toast(err.message,6000)}return}
  if(b.id==="pvWord"){if(S.pvDirty){toast("Salva prima le modifiche");return}location.href="api.php?a=preventivo_word&id="+p.id;return}
  if(b.id==="pvPdf"){if(S.pvDirty){toast("Salva prima le modifiche");return}pdfPreventivo(p);return}
  if(b.dataset.pvup){const f=$("pvF_"+b.dataset.pvup).files;if(!f.length){toast("Scegli prima il file");return}b.disabled=true;
    try{await caricaFile(b.dataset.pvup,p.id,f);toast("File caricato");apriPreventivo(p.id)}catch(err){toast(err.message,6000);b.disabled=false}return}
  if(b.dataset.pvadel){if(!(await ask("Eliminare il file?","Elimina")))return;try{await api("allegato_elimina",{id:+b.dataset.pvadel});apriPreventivo(p.id)}catch(err){toast(err.message,6000)}return}
  if(b.dataset.aord){const L=p.stampa.map(a=>a.id),i=L.indexOf(+b.dataset.aord),j=i+(+b.dataset.dir);if(j<0||j>=L.length)return;[L[i],L[j]]=[L[j],L[i]];
    try{await api("preventivo_ordina",{id:p.id,allegati:L});apriPreventivo(p.id)}catch(err){toast(err.message)}return}
});

/* nuovo preventivo: se cambia la data e vale un'altra versione del modello, propone di ricaricarne i testi */
async function cambioDataModello(p,data){
  let d;try{d=await api("modello_preventivo",undefined,"&data="+data)}catch(_){return}
  if(!d.versione||d.versione.id===p.modelloId||S.pv!==p)return;
  if(!(await ask(`Alla data ${itDate(data)} vale la versione del modello ${vTxt(d.versione.dal)}${p.modelloDal?` (ora i testi sono del modello ${vTxt(p.modelloDal)})`:""}. Caricare i testi della versione in vigore? Le modifiche fatte ai testi andranno perse.`,"Carica testi")))return;
  const m=d.modello;Object.assign(p,{modelloId:d.versione.id,modelloDal:d.versione.dal,luogo:m.luogo||p.luogo,oggetto:m.oggetto||"",sezioni:clone(m.sezioni||[]),titolo:m.titolo});
  pvSporco();renderPreventivo();
}
/* ---------- modello del preventivo: versioni per azienda con data di decorrenza ---------- */
async function apriModelloPrev(id){
  try{const d=await api("modello_preventivo",undefined,id?"&id="+id:"&data="+oggiIso());
    S.pmVers=d.versioni;S.pmod={...d.modello,id:d.versione?d.versione.id:0,dal:d.versione?d.versione.dal:oggiIso(),nota:(d.versioni.find(v=>d.versione&&v.id===d.versione.id)||{}).nota||""};S.pmodDirty=false}
  catch(err){toast(err.message);return}renderModelloPrev();
}
function vigoreVers(){const t=oggiIso();const L=(S.pmVers||[]).filter(v=>v.dal<=t).sort((a,b)=>b.dal.localeCompare(a.dal));return L[0]?L[0].id:((S.pmVers||[]).slice(-1)[0]||{}).id}
const dalTxt=d=>d<="2000-01-01"?"sempre":itDate(d),vTxt=d=>d<="2000-01-01"?"di partenza":"dal "+itDate(d);
function renderModelloPrev(){
  const M=S.pmod,m=puoM("preventivi"),az=(S.user.aziende||[]).find(a=>a.id===S.user.aziendaId),vig=vigoreVers(),t=oggiIso();
  const stato=v=>v.id===vig?`<span class="pvst pvst-accettato">In vigore</span>`:v.dal>t?`<span class="pvst pvst-inviato">Futura</span>`:`<span class="pvst pvst-standby">Superata</span>`;
  $("pmWrap2").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Modello del preventivo · ${esc(az?az.nome:"")}</h2>${m?`<span class="actions"><button class="btn primary" type="button" id="pmoNuova">+ Nuova versione</button></span>`:""}</div>
    <p class="note">Ogni versione vale dalla sua <b>data di decorrenza</b> fino alla versione successiva. Un nuovo preventivo prende i testi della versione in vigore alla sua data; i preventivi già fatti non cambiano. L'impaginazione del Word (logo, intestazione, piè di pagina) è quella del modello aziendale.</p>
    ${(S.pmVers||[]).length?`<table class="simple pmvers"><tr><th>Valida dal</th><th>Stato</th><th>Nota</th><th class="num">Preventivi</th><th>Ultima modifica</th><th></th></tr>${S.pmVers.map(v=>`<tr class="click${v.id===M.id?" sel":""}" data-pmv="${v.id}"><td><b>${esc(dalTxt(v.dal))}</b></td><td>${stato(v)}</td><td>${esc(v.nota)}</td><td class="num">${v.nPreventivi||""}</td><td class="note">${esc(itDateTime(v.aggiornato))} · ${esc(v.aggiornatoDa)}</td><td>${v.id===M.id?`<span class="note">◀ in modifica</span>`:""}</td></tr>`).join("")}</table>`
      :`<p class="note">Nessuna versione salvata: sotto c'è il modello di partenza. Indica la data da cui vale e salvalo per creare la prima versione.</p>`}</div>
  <div class="card"><h2>${M.id?`Versione valida dal ${esc(dalTxt(M.dal))}`:"Nuova versione (non ancora salvata)"}</h2>
    <div class="frm"><label for="pmo_dal">Valida dal<input type="date" id="pmo_dal" value="${esc(M.dal||"")}" ${m?"":"disabled"}></label><label for="pmo_nota">Nota della versione<input id="pmo_nota" value="${esc(M.nota||"")}" placeholder="es. nuove tariffe 2027" maxlength="200" ${m?"":"disabled"}></label>
    <label for="pmo_tit">Titolo<input id="pmo_tit" value="${esc(M.titolo||"")}" ${m?"":"disabled"}></label><label for="pmo_luogo">Luogo<input id="pmo_luogo" value="${esc(M.luogo||"")}" ${m?"":"disabled"}></label>
    <label for="pmo_ref">Referente predefinito<input id="pmo_ref" value="${esc(M.referente||"")}" ${m?"":"disabled"}></label><label class="wide" for="pmo_ogg">Oggetto proposto<input id="pmo_ogg" value="${esc(M.oggetto||"")}" ${m?"":"disabled"}></label></div></div>
    <div class="card"><h2>Sezioni</h2><div id="pmSezBox">${htmlSezioni(M.sezioni||[],m)}</div></div>
    ${m?`<div class="sticky-save"><span id="pmoLbl" class="${S.pmodDirty?"dirty":"note"}">${S.pmodDirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions">${M.id?`<button class="btn danger" type="button" id="pmoDel">Elimina versione</button>`:""}<button class="btn" type="button" id="pmoAnn">Annulla modifiche</button><button class="btn primary" type="button" id="pmoSalva">Salva versione</button></span></div>`:""}`;
}
function pmSporco(){S.pmodDirty=true;const l=$("pmoLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
eventiSezioni($("pmWrap2"),()=>S.pmod.sezioni,pmSporco,()=>{$("pmSezBox").innerHTML=htmlSezioni(S.pmod.sezioni,puoM("preventivi"))});
$("pmWrap2").addEventListener("input",e=>{const map={pmo_tit:"titolo",pmo_luogo:"luogo",pmo_ref:"referente",pmo_ogg:"oggetto",pmo_dal:"dal",pmo_nota:"nota"};if(map[e.target.id]){S.pmod[map[e.target.id]]=e.target.value;pmSporco()}});
$("pmWrap2").addEventListener("click",async e=>{
  const tr=e.target.closest("tr[data-pmv]");
  if(tr){const id=+tr.dataset.pmv;if(id===S.pmod.id)return;if(S.pmodDirty&&!(await ask("Ci sono modifiche non salvate. Passare a un'altra versione?","Continua")))return;apriModelloPrev(id);return}
  const b=e.target.closest("button");if(!b)return;
  if(b.id==="pmoNuova"){if(S.pmodDirty&&!(await ask("Ci sono modifiche non salvate. Creare comunque una nuova versione partendo dai testi attuali?","Continua")))return;
    const d=new Date();d.setDate(d.getDate()+1);S.pmod={...clone(S.pmod),id:0,dal:d.toISOString().slice(0,10),nota:""};S.pmodDirty=true;renderModelloPrev();$("pmo_dal").focus();toast("Nuova versione: è una copia dei testi selezionati. Scegli la data di decorrenza, modifica e salva.",6000);return}
  if(b.id==="pmoAnn"){apriModelloPrev(S.pmod.id||0);return}
  if(b.id==="pmoDel"){const v=(S.pmVers||[]).find(x=>x.id===S.pmod.id);if(!(await ask(`Eliminare la versione del modello valida dal ${dalTxt(S.pmod.dal)}?${v&&v.nPreventivi?` I ${v.nPreventivi} preventivi fatti con questa versione mantengono i loro testi.`:""}`,"Elimina")))return;
    try{await api("modello_preventivo_elimina",{id:S.pmod.id});toast("Versione eliminata");apriModelloPrev()}catch(err){toast(err.message,6000)}return}
  if(b.id==="pmoSalva"){if(!S.pmod.dal){toast("Indica la data da cui vale la versione");return}
    try{const r=await api("modello_preventivo_salva",S.pmod);S.pmodDirty=false;toast("Versione del modello salvata");apriModelloPrev(r.id)}catch(err){toast(err.message,6000)}}
});

/* ---------- PDF unico: offerta impaginata come il Word + allegati da stampare ---------- */
let pdfLibP=null;
function caricaPdfLib(){if(window.PDFLib)return Promise.resolve();if(!pdfLibP)pdfLibP=new Promise((ok,ko)=>{const s=document.createElement("script");s.src="https://cdnjs.cloudflare.com/ajax/libs/pdf-lib/1.17.1/pdf-lib.min.js";s.onload=ok;s.onerror=()=>{pdfLibP=null;ko(new Error("Non riesco a caricare la libreria PDF: controlla la connessione."))};document.head.appendChild(s)});return pdfLibP}
const pdfTxt=s=>String(s??"").replace(/[‘’]/g,"'").replace(/[“”]/g,'"').replace(/–|—/g,"-").replace(/…/g,"...").replace(/[^\x00-\xFF€]/g,"");
async function offertaPdf(p){
  const {PDFDocument,StandardFonts,rgb}=PDFLib,doc=await PDFDocument.create();
  const F=await doc.embedFont(StandardFonts.Helvetica),FB=await doc.embedFont(StandardFonts.HelveticaBold);
  let logo=null;try{const lb=await (await fetch("assets/logo_documenti.jpg")).arrayBuffer();logo=await doc.embedJpg(lb)}catch(_){}
  const W=612,H=792,ML=90,MR=90,MT=72,MB=80,larg=W-ML-MR;let pg=null,y=0;
  const piede=["IGSA S.r.l. - PIVA 02760110391   ·   IGSA Facility Management S.r.l. - PIVA 02732790395","Sedi e unità operative: Ravenna, Bologna, Milano, Novara, Trento, Verona, Vicenza, Rovigo, Fano, Perugia, Viterbo"];
  const nuovaPagina=()=>{pg=doc.addPage([W,H]);if(logo){const lw=98,lh=lw*logo.height/logo.width;pg.drawImage(logo,{x:(W-lw)/2,y:H-36-lh,width:lw,height:lh})}
    piede.forEach((t,i)=>{const s=7,tw=F.widthOfTextAtSize(pdfTxt(t),s);pg.drawText(pdfTxt(t),{x:(W-tw)/2,y:40-i*10,size:s,font:F,color:rgb(.3,.3,.3)})});y=H-MT-24};
  const spazio=h=>{if(y-h<MB)nuovaPagina()};
  // testo con **grassetto**, a capo automatico; opzioni: size, bold, indent, center, after
  const par=(t,o={})=>{const sz=o.size||10,lh=sz*1.32,x0=ML+(o.indent||0),wmax=larg-(o.indent||0);
    const pezzi=[];String(t).split(/(\*\*.+?\*\*)/).forEach(z=>{if(!z)return;const b=/^\*\*.+\*\*$/.test(z);(b?z.slice(2,-2):z).split(/(\s+)/).forEach(w=>{if(w)pezzi.push({w:pdfTxt(w),b:b||!!o.bold})})});
    const righe=[[]];let lw=0;for(const p of pezzi){const f=p.b?FB:F,ww=f.widthOfTextAtSize(p.w,sz);if(lw+ww>wmax&&lw>0&&p.w.trim()){righe.push([]);lw=0}if(!righe[righe.length-1].length&&!p.w.trim())continue;righe[righe.length-1].push({...p,ww});lw+=ww}
    for(const r of righe){spazio(lh);let x=x0;if(o.center){const tw=sum(r.map(p=>p.ww));x=(W-tw)/2}
      for(const p of r){pg.drawText(p.w,{x,y:y-sz,size:sz,font:p.b?FB:F,color:o.color||rgb(0,0,0)});x+=p.ww}y-=lh}
    y-=o.after??6};
  const testo=t=>String(t||"").split(/\r?\n/).forEach(r=>{if(!r.trim())return;const m=r.match(/^\s*[-•*]\s+(.*)$/);if(m&&!/^\s*\*\*/.test(r)){spazio(14);pg.drawText("•",{x:ML+8,y:y-10.5,size:10.5,font:F});par(m[1],{indent:22})}else par(r)});
  const tabella=(intest,righe,cw)=>{const tw=sum(cw),x0=(W-tw)/2,sz=10,pad=5;
    const riga=(celle,b)=>{const linee=celle.map((c,i)=>{const f=b?FB:F,out=[];let cur="";for(const w of pdfTxt(c).split(/\s+/)){const t=cur?cur+" "+w:w;if(f.widthOfTextAtSize(t,sz)>cw[i]-2*pad&&cur){out.push(cur);cur=w}else cur=t}out.push(cur);return out});
      const h=Math.max(...linee.map(l=>l.length))*sz*1.3+2*pad;spazio(h);let x=x0;
      linee.forEach((l,i)=>{pg.drawRectangle({x,y:y-h,width:cw[i],height:h,borderColor:rgb(0,0,0),borderWidth:.6});l.forEach((t,k)=>pg.drawText(t,{x:x+pad,y:y-pad-sz-k*sz*1.3+1,size:sz,font:b?FB:F}));x+=cw[i]});y-=h};
    riga(intest,true);righe.forEach(r=>riga(r,false));y-=10};
  const it=d=>d?itDate(d):"";
  nuovaPagina();
  par(p.titolo||"OFFERTA TECNICO - ECONOMICA",{size:22,bold:true,center:true,after:16});
  par(`**Prot.**: ${p.protocollo} del ${it(p.data)}`,{after:10});
  par("Spett.le",{indent:214,after:3});String(p.destinatario||"").split(/\r?\n/).filter(r=>r.trim()).forEach(r=>par(r.trim(),{indent:214,after:3}));
  if(p.attenzione)par(p.attenzione,{indent:214,after:3});y-=12;
  par(`**${p.luogo?p.luogo+", ":""}${it(p.data)}**`);if(p.referente)par(`**Referente**: ${p.referente}`);par(`**Oggetto:** ${p.oggetto||""}`,{after:12});
  p.sezioni.forEach((s,i)=>{spazio(40);par(`${i+1}. ${s.titolo}`,{size:12,bold:true,after:5,color:rgb(.27,.45,.71)});testo(s.testo);
    if(s.tipo==="offerta")tabella(["Soluzione","Valore economico"],(s.righe||[]).map(r=>[r.soluzione,`€ ${r.importo!=null?nf.format(r.importo).replace(/,00$/,""):""} ${r.nota||""}`.trim()]),[205,165]);
    if(s.tipo==="tariffe")tabella(["Voce","Importo"],(s.righe||[]).map(r=>[r.voce,r.importo]),[260,170]);
    if(s.dopo)testo(s.dopo);y-=4});
  return doc;
}
async function pdfPreventivo(p){
  const btn=$("pvPdf");btn.disabled=true;btn.textContent="Preparazione PDF…";
  try{
    await caricaPdfLib();const {PDFDocument}=PDFLib;
    let out;
    if(p.pdfOfferta.length){out=await PDFDocument.load(await (await fetch(urlAll(p.pdfOfferta[0].id),{credentials:"same-origin"})).arrayBuffer(),{ignoreEncryption:true})}
    else out=await offertaPdf(p);
    const saltati=[];
    for(const a of p.stampa){
      try{const buf=await (await fetch(urlAll(a.id),{credentials:"same-origin"})).arrayBuffer();
        if(/pdf/.test(a.mime)){const src=await PDFDocument.load(buf,{ignoreEncryption:true});(await out.copyPages(src,src.getPageIndices())).forEach(pg=>out.addPage(pg))}
        else{const img=/png/.test(a.mime)?await out.embedPng(buf):await out.embedJpg(buf),W=595,H=842,sc=Math.min((W-60)/img.width,(H-60)/img.height,1),pg=out.addPage([W,H]);
          pg.drawImage(img,{x:(W-img.width*sc)/2,y:(H-img.height*sc)/2,width:img.width*sc,height:img.height*sc})}
      }catch(err){saltati.push(a.nome)}
    }
    out.setTitle(`Offerta ${p.protocollo} - ${p.cliente}`);out.setProducer("IgsaFacility");
    const blob=new Blob([await out.save()],{type:"application/pdf"}),url=URL.createObjectURL(blob),a=document.createElement("a");
    a.href=url;a.download=`Offerta_${p.protocollo.replace("/","-")}_${String(p.cliente).replace(/[^A-Za-z0-9]+/g,"_").slice(0,40)}.pdf`;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
    toast(saltati.length?`PDF creato, ma questi allegati non sono leggibili e sono stati saltati: ${saltati.join(", ")}`:"PDF creato",saltati.length?9000:3000);
  }catch(err){toast(err.message,7000)}
  btn.disabled=false;btn.textContent="PDF unico (offerta + allegati)";
}

document.addEventListener("click",async e=>{
  const tr=e.target.closest("[data-kprev]");if(tr){S.pv=null;showView("preventivi");await apriPreventivo(+tr.dataset.kprev);return}
  if(e.target.id==="bNewPrevK"&&S.kDraft){const cid=S.kDraft.id;S.pv=null;showView("preventivi");await $("pvNuovo").onclick();if(S.pv){S.pv.clienteId=cid;const k=S.clienti.get(cid);S.pv.destinatario=destinatarioDa(k);if(k&&k.referente)S.pv.attenzione="Alla cortese attenzione di "+k.referente;renderPreventivo()}}
});

/* ================= Controllo ore -> Controllo cantieri =================
   Per destinazione: budget (P) e ore fatte (A) dei cantieri di pulizie ordinarie e dei periodici, con le differenze A − P.
   Positivo = ore sforate (rosso), negativo = ore risparmiate (verde). */
$("ccM").innerHTML=MESI.map((n,i)=>`<option value="${i+1}">${n}</option>`).join("");
$("ccM").onchange=()=>setMonth(S.year,+$("ccM").value);
$("ccY").onchange=()=>{const y=+$("ccY").value;if(y>=2000&&y<=2100)setMonth(y,S.month)};
$("ccPrev").onclick=()=>setMonth(S.year,S.month-1);$("ccNext").onclick=()=>setMonth(S.year,S.month+1);
["ccCli","ccStato","ccProvv","ccCompatta"].forEach(id=>$(id).addEventListener("change",()=>renderCtrlCant()));$("ccTxt").addEventListener("input",()=>renderCtrlCant());
let ccAperti=new Set();
function datiCtrlCant(){
  const R=calcolaMese(),provv=$("ccProvv").checked,fc=$("ccCli").value,fs=$("ccStato").value,q=$("ccTxt").value.trim().toLowerCase();
  const B=R.blocks.filter(b=>!b.nascosto&&(b.c.tipologia==="ordinario"||b.c.tipologia==="periodico"));
  const cli=new Map();B.forEach(b=>cli.set(String(b.c.clienteId),b.c.cliente));
  const cur=$("ccCli").value;$("ccCli").innerHTML=`<option value="">Tutti i clienti</option>`+[...cli].sort((a,b)=>a[1].localeCompare(b[1],"it")).map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join("");$("ccCli").value=cli.has(cur)?cur:"";
  const M=new Map();let nEsclusi=0;
  for(const b of B){
    if(fc&&String(b.c.clienteId)!==fc)continue;if(fs&&b.stato!==fs)continue;
    if(q&&!`${b.c.destinazione||""} ${b.c.cantiere} ${b.c.cliente}`.toLowerCase().includes(q))continue;
    if(b.stato==="da_inserire"&&!provv){nEsclusi++;continue}
    const k=b.c.destinazioneId?"d"+b.c.destinazioneId:"c"+b.c.id;
    if(!M.has(k))M.set(k,{k,nome:b.c.destinazione||b.c.cantiere,senzaDest:!b.c.destinazioneId,cliente:b.c.cliente,oP:0,oA:0,pP:0,pA:0,cant:[]});
    const g=M.get(k),P=sum(b.P),A=sum(b.totA),per=b.c.tipologia==="periodico";
    if(per){g.pP+=P;g.pA+=A}else{g.oP+=P;g.oA+=A}
    g.cant.push({b,P,A,per});
  }
  const L=[...M.values()].sort((a,b)=>a.nome.localeCompare(b.nome,"it"));
  return {R,L,nEsclusi,provv};
}
function renderCtrlCant(){
  if(!S.user)return;
  const {R,L,nEsclusi,provv}=datiCtrlCant(),comp=$("ccCompatta").checked;
  const T=L.reduce((a,g)=>({oP:a.oP+g.oP,oA:a.oA+g.oA,pP:a.pP+g.pP,pA:a.pA+g.pA}),{oP:0,oA:0,pP:0,pA:0});
  const dTot=x=>r2(x.oA+x.pA-x.oP-x.pP);
  const sc=v=>{const x=r2(v);return x>0.005?"ccsf":x<-0.005?"ccrs":""};
  const dv=v=>{const x=r2(v);return Math.abs(x)<0.005?"0":(x>0?"+":"")+nf.format(x)};
  const nSf=L.filter(g=>dTot(g)>0.005).length;
  $("ccTiles").innerHTML=`<div class="tile"><small>Ordinarie · budget / fatte</small><b>${nf.format(T.oP)} / ${nf.format(T.oA)} h</b></div>
    <div class="tile ${T.oA-T.oP>0.005?"bad":"good"}"><small>Ordinarie · A − P</small><b>${dv(T.oA-T.oP)} h</b></div>
    <div class="tile"><small>Periodici · budget / fatte</small><b>${nf.format(T.pP)} / ${nf.format(T.pA)} h</b></div>
    <div class="tile ${T.pA-T.pP>0.005?"bad":"good"}"><small>Periodici · A − P</small><b>${dv(T.pA-T.pP)} h</b></div>
    <div class="tile ${dTot(T)>0.005?"bad":"good"}"><small>Totale · A − P</small><b>${dv(dTot(T))} h</b></div>
    <div class="tile ${nSf?"bad":"good"}"><small>Destinazioni in sforo</small><b>${nSf} su ${L.length}</b></div>
    ${nEsclusi&&!provv?`<div class="tile" style="border-style:dashed"><small>Cantieri da inserire esclusi</small><b>${nEsclusi}</b></div>`:""}`;
  if(!L.length){$("ccWrap").innerHTML=`<div class="empty">${S.loaded?"Nessun cantiere di pulizie ordinarie o periodiche con i filtri scelti.":"Caricamento…"}</div>`;return}
  const n=v=>Math.abs(v)<0.005?"":nf.format(v);
  const celle=(x,lvl)=>{const dO=x.oA-x.oP,dP=x.pA-x.pP,dT=x.oA+x.pA-x.oP-x.pP;
    return (comp?"":`<td class="num g1">${n(x.oP)}</td><td class="num g1">${n(x.oA)}</td>`)+`<td class="num g1 ccd ${x.oP||x.oA?sc(dO):""}">${x.oP||x.oA?dv(dO):""}</td>`
      +(comp?"":`<td class="num g2">${n(x.pP)}</td><td class="num g2">${n(x.pA)}</td>`)+`<td class="num g2 ccd ${x.pP||x.pA?sc(dP):""}">${x.pP||x.pA?dv(dP):""}</td>`
      +`<td class="num g3 ccd cctot ${sc(dT)}">${dv(dT)}</td>`};
  const sub=comp?`<th class="num g1">A − P</th><th class="num g2">A − P</th>`:`<th class="num g1">Budget</th><th class="num g1">Fatte</th><th class="num g1">A − P</th><th class="num g2">Budget</th><th class="num g2">Fatte</th><th class="num g2">A − P</th>`;
  let h=`<div class="cardwide"><table class="list cctab${comp?" comp":""}"><thead>
    <tr class="grp"><th rowspan="2" class="dn">Destinazione</th><th colspan="${comp?1:3}" class="g1">Ordinarie</th><th colspan="${comp?1:3}" class="g2">Periodici</th><th rowspan="2" class="num g3" title="Ore fatte ordinario + ore fatte periodico − budget ordinario − budget periodico">Totale<br>A − P</th></tr>
    <tr class="sub">${sub}</tr></thead><tbody>`;
  for(const g of L){
    const op=ccAperti.has(g.k);
    h+=`<tr class="click" data-cck="${esc(g.k)}"><td class="dn"><b>${op?"▾":"▸"} ${esc(g.nome)}</b>${g.senzaDest?` <span class="note">(cantiere senza destinazione)</span>`:""}<span class="note cccli">${esc(g.cliente)} · ${g.cant.length} ${g.cant.length===1?"cantiere":"cantieri"}</span></td>${celle(g)}</tr>`;
    if(op)for(const c of g.cant){const x={oP:c.per?0:c.P,oA:c.per?0:c.A,pP:c.per?c.P:0,pA:c.per?c.A:0};
      h+=`<tr class="sub"><td class="dn" style="padding-left:26px">${vedeVista("cantieri")?`<a href="#cantieri/${c.b.c.id}" target="_blank" rel="noopener">${esc(c.b.c.cantiere)}</a>`:esc(c.b.c.cantiere)} <span class="pill tip">${esc(TIPOLOGIE[c.b.c.tipologia])}</span> <span class="pill st st-${c.b.stato}">${STATI[c.b.stato]}</span></td>${celle(x)}</tr>`}
  }
  h+=`</tbody><tfoot><tr><td class="dn">Totale · ${L.length} ${L.length===1?"destinazione":"destinazioni"}</td>${celle(T)}</tr></tfoot></table></div>
    <p class="note">Budget = ore previste (P) dei cantieri nel mese; Fatte = ore lavorate dai dipendenti assunti (A), senza le ore extra. A − P positivo (rosso) = ore sforate, negativo (verde) = ore risparmiate. Clic su una destinazione per vedere i cantieri.${provv?" Sono inclusi i cantieri ancora da inserire, con valori provvisori.":""}</p>`;
  $("ccWrap").innerHTML=h;
}
$("ccWrap").addEventListener("click",e=>{if(e.target.closest("a"))return;const tr=e.target.closest("tr[data-cck]");if(!tr)return;const k=tr.dataset.cck;ccAperti.has(k)?ccAperti.delete(k):ccAperti.add(k);renderCtrlCant()});
$("ccXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const {R,L,provv}=datiCtrlCant(),x=v=>r2(v);
  const aoa=[[`Controllo cantieri ${MESI[R.m-1]} ${R.y}`+(provv?" (inclusi cantieri da inserire, valori provvisori)":"")],[],
    ["Destinazione","Cliente","Cantiere","Tipologia","Stato","Ordinarie budget","Ordinarie fatte","Ordinarie A-P","Periodici budget","Periodici fatte","Periodici A-P","Totale A-P"]];
  const riga=(a,o)=>aoa.push([...a,x(o.oP),x(o.oA),x(o.oA-o.oP),x(o.pP),x(o.pA),x(o.pA-o.pP),x(o.oA+o.pA-o.oP-o.pP)]);
  for(const g of L){riga([g.nome,g.cliente,"TOTALE","",""],g);for(const c of g.cant)riga([g.nome,c.b.c.cliente,c.b.c.cantiere,TIPOLOGIE[c.b.c.tipologia],STATI[c.b.stato]],{oP:c.per?0:c.P,oA:c.per?0:c.A,pP:c.per?c.P:0,pA:c.per?c.A:0})}
  const ws=XLSX.utils.aoa_to_sheet(aoa);ws["!cols"]=[{wch:34},{wch:22},{wch:36},{wch:16},{wch:12},...Array(7).fill({wch:12})];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Controllo cantieri");XLSX.writeFile(wb,`Controllo_cantieri_${R.y}_${String(R.m).padStart(2,"0")}.xlsx`);
};

/* ---------- sposta il preventivo in un'altra azienda (stesso numero, tutte le revisioni) ---------- */
async function apriSposta(p){
  let d;try{d=await api("preventivo_sposta_info",{id:p.id})}catch(err){toast(err.message,6000);return}
  if(!d.aziende.length){toast("Non sei abilitato su altre aziende.");return}
  $("spTit").textContent=`Sposta il preventivo ${p.protocollo}`;
  $("spInfo").innerHTML=`Il numero resta <b>${esc(String(p.numero))}</b>${d.revisioni>1?` e vengono spostate tutte le <b>${d.revisioni} revisioni</b>`:""}, con testi, stati e allegati. Cliente attuale: <b>${esc(d.clienteOrigine)}</b>.`;
  $("spAz").innerHTML=d.aziende.map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("");
  $("spDlg").dataset.id=p.id;$("spDlg").showModal();await spCaricaClienti();
}
async function spCaricaClienti(){
  const id=+$("spDlg").dataset.id;let d;try{d=await api("preventivo_sposta_info",{id,aziendaId:+$("spAz").value})}catch(err){toast(err.message,6000);return}
  $("spCli").innerHTML=`<option value="0">— scegli —</option>`+d.clienti.filter(c=>c.attivo||c.id===d.suggerito).map(c=>`<option value="${c.id}">${esc(c.nome)}</option>`).join("");
  $("spCli").value=d.suggerito||0;$("spCopia").checked=!d.suggerito;$("spCli").disabled=$("spCopia").checked;
  $("spSugg").textContent=d.suggerito?"Cliente trovato nell'azienda di destinazione (stessa partita IVA o stesso nome): controlla che sia quello giusto.":"Il cliente non risulta nell'azienda di destinazione: puoi copiarne l'anagrafica oppure sceglierne uno dall'elenco.";
}
$("spAz").addEventListener("change",spCaricaClienti);
$("spCopia").addEventListener("change",()=>{$("spCli").disabled=$("spCopia").checked});
$("spNo").onclick=()=>$("spDlg").close();
$("spForm").addEventListener("submit",async e=>{e.preventDefault();
  const id=+$("spDlg").dataset.id,copia=$("spCopia").checked,cli=+$("spCli").value;
  if(!copia&&!cli){toast("Scegli il cliente oppure spunta la copia dell'anagrafica");return}
  try{const r=await api("preventivo_sposta",{id,aziendaId:+$("spAz").value,clienteId:cli,copiaCliente:copia?1:0});$("spDlg").close();
    S.pv=null;S.pvDirty=false;toast(`Preventivo spostato in ${r.azienda}. Per vederlo passa a quell'azienda dal pulsante in alto.`,8000);apriPreventivi();if(copia)caricaDati()}
  catch(err){toast(err.message,7000)}});

/* ================= Segnalazioni =================
   Reclami, non conformità, guasti...: cliente/cantiere, tipo, priorità, scadenza, responsabile, stati con storico,
   causa e azione correttiva, allegati, ore collegate dalla Rilevazione ore tramite rapportino (costo interno);
   se a carico del cliente si crea la richiesta extra collegata e le ore seguono la fatturazione. */
const STATI_SEGN={aperta:"Aperta",presa_in_carico:"Presa in carico",in_lavorazione:"In lavorazione",risolta:"Risolta",chiusa:"Chiusa",annullata:"Annullata"};
const PRIO_SEGN={urgente:"Urgente",alta:"Alta",media:"Media",bassa:"Bassa"};
const GG_PRIO={urgente:1,alta:3,media:7,bassa:15};   // scadenza proposta in base alla priorità
const sgAperta=g=>!["risolta","chiusa","annullata"].includes(g.stato);
const sgScaduta=g=>sgAperta(g)&&g.scadenza&&g.scadenza<oggiIso();
const piuGiorni=(d,n)=>{const x=new Date(d+"T12:00:00");x.setDate(x.getDate()+n);return x.toISOString().slice(0,10)};
async function apriSegnalazioni(){
  try{const d=await api("segnalazioni");S.sgL=d.segnalazioni;S.sgT={tipi:d.tipi,utenti:d.utenti,canali:d.canali}}catch(err){toast(err.message);return}
  const anni=[...new Set(S.sgL.map(g=>g.anno))].sort((a,b)=>b-a),ca=$("sgAnno").value;
  $("sgAnno").innerHTML=`<option value="">Tutti</option>`+anni.map(a=>`<option>${a}</option>`).join("");$("sgAnno").value=anni.includes(+ca)?ca:"";
  if($("sgStato").options.length<3)$("sgStato").innerHTML+=Object.entries(STATI_SEGN).map(([k,v])=>`<option value="${k}">${v}</option>`).join("");
  const ct=$("sgTipo").value;$("sgTipo").innerHTML=`<option value="">Tutti</option>`+S.sgT.tipi.map(t=>`<option value="${t.id}">${esc(t.nome)}</option>`).join("");$("sgTipo").value=ct;
  const cl=new Map(S.sgL.map(g=>[g.clienteId,g.cliente])),cc=$("sgCli").value;
  $("sgCli").innerHTML=`<option value="">Tutti</option>`+[...cl].sort((a,b)=>String(a[1]).localeCompare(String(b[1]),"it")).map(([id,n])=>`<option value="${id}">${esc(n)}</option>`).join("");$("sgCli").value=cc;
  const cr=$("sgResp").value;$("sgResp").innerHTML=`<option value="">Tutti</option><option value="-1">Senza responsabile</option>`+S.sgT.utenti.map(x=>`<option value="${x.id}">${esc(x.nome)}</option>`).join("");$("sgResp").value=cr;
  const m=puoM("segnalazioni");$("sgNuova").hidden=!m;$("sgTipiBtn").hidden=!m;
  if(S.sg)renderSegnalazione();else renderSegnalazioni();
}
function sgFiltrate(){
  const fa=$("sgAnno").value,fs=$("sgStato").value,ft=$("sgTipo").value,fp=$("sgPrio").value,fc=$("sgCli").value,fr=$("sgResp").value,q=$("sgTxt").value.trim().toLowerCase(),sc=$("sgScadute").checked;
  return (S.sgL||[]).filter(g=>(!fa||String(g.anno)===fa)&&(!fs||(fs==="aperte"?sgAperta(g):g.stato===fs))&&(!ft||String(g.tipoId)===ft)&&(!fp||g.priorita===fp)&&(!fc||String(g.clienteId)===fc)
    &&(!fr||(fr==="-1"?!g.responsabileId:String(g.responsabileId)===fr))&&(!sc||sgScaduta(g))&&(!q||`${g.numero} ${g.oggetto} ${g.cliente} ${g.cantiere} ${g.destinazione} ${g.segnalatoDa} ${g.tipo}`.toLowerCase().includes(q)));
}
function renderSegnalazioni(){
  $("sgBar").hidden=false;
  const L=sgFiltrate(),T=S.sgL||[];
  const ris=T.filter(g=>g.risoltaIl&&g.data),medio=ris.length?sum(ris.map(g=>(new Date(g.risoltaIl.replace(" ","T")+"Z")-new Date(g.data.replace(" ","T")))/86400000))/ris.length:null;
  $("sgOff").innerHTML=`<div class="tiles4">
    <div class="tile"><small>Da risolvere</small><b>${T.filter(sgAperta).length}</b></div>
    <div class="tile ${T.some(sgScaduta)?"bad":"good"}"><small>Scadute</small><b>${T.filter(sgScaduta).length}</b></div>
    <div class="tile ${T.some(g=>sgAperta(g)&&g.priorita==="urgente")?"bad":""}"><small>Urgenti da risolvere</small><b>${T.filter(g=>sgAperta(g)&&g.priorita==="urgente").length}</b></div>
    <div class="tile"><small>Risolte da chiudere</small><b>${T.filter(g=>g.stato==="risolta").length}</b></div>
    <div class="tile"><small>Tempo medio di risoluzione</small><b>${medio==null?"—":nf.format(Math.max(0,medio))+" gg"}</b></div></div>
   <div class="cardwide"><table class="list sgtab"><thead><tr><th>N.</th><th>Data</th><th>Cliente · cantiere</th><th>Oggetto</th><th>Priorità</th><th>Scadenza</th><th>Responsabile</th><th>Stato</th><th class="num">Ore</th><th class="num">All.</th></tr></thead><tbody>
   ${L.length?L.map(g=>`<tr class="click${sgScaduta(g)?" sgscad":""}" data-sgid="${g.id}"><td><b>${esc(g.numero)}</b></td><td>${esc(itDate(g.data.slice(0,10)))}</td>
     <td>${esc(g.cliente)}${g.cantiere?`<span class="note" style="display:block">${esc(g.cantiere)}</span>`:g.destinazione?`<span class="note" style="display:block">${esc(g.destinazione)}</span>`:""}</td>
     <td>${esc(g.oggetto)}<span class="note" style="display:block">${esc(g.tipo)}${g.aCaricoCliente?" · a carico del cliente":""}</span></td>
     <td><span class="sgprio sgprio-${g.priorita}">${PRIO_SEGN[g.priorita]}</span></td>
     <td class="${sgScaduta(g)?"over":""}">${g.scadenza?esc(itDate(g.scadenza)):""}${sgScaduta(g)?" · scaduta":""}</td><td>${esc(g.responsabile)}</td>
     <td><span class="sgst sgst-${g.stato}">${STATI_SEGN[g.stato]}</span></td><td class="num">${g.ore?nf.format(g.ore):""}</td><td class="num">${g.nAllegati||""}</td></tr>`).join("")
     :`<tr><td colspan="10" class="empty">Nessuna segnalazione con i filtri scelti.</td></tr>`}</tbody></table></div>`;
}
["sgAnno","sgStato","sgTipo","sgPrio","sgCli","sgResp","sgScadute"].forEach(id=>$(id).addEventListener("change",()=>{if(!S.sg)renderSegnalazioni()}));$("sgTxt").addEventListener("input",()=>{if(!S.sg)renderSegnalazioni()});
$("sgOff").addEventListener("click",e=>{const tr=e.target.closest("tr[data-sgid]");if(tr&&!S.sg)apriSegnalazione(+tr.dataset.sgid)});
async function apriSegnalazione(id){try{const d=await api("segnalazione",undefined,"&id="+id);S.sg=d.segnalazione;S.sgDirty=false;renderSegnalazione();$("sgOff").scrollIntoView({block:"start"})}catch(err){toast(err.message)}}
const oraLocale=()=>{const d=new Date();d.setMinutes(d.getMinutes()-d.getTimezoneOffset());return d.toISOString().slice(0,16)};
$("sgNuova").onclick=()=>{
  S.sg={id:0,numero:"",data:oraLocale(),segnalatoDa:"",canale:"telefono",clienteId:+$("sgCli").value||0,cantiereId:0,destinazioneId:0,tipoId:0,priorita:"media",oggetto:"",descrizione:"",
    scadenza:piuGiorni(oggiIso(),GG_PRIO.media),scadAuto:true,responsabileId:(S.sgT.utenti.find(x=>x.nome===S.user.nome)||{}).id||0,stato:"aperta",aCaricoCliente:0,richiestaId:0,causa:"",azione:"",note:"",
    stati:[],allegati:[],rapportini:[],versione:0};
  S.sgDirty=true;renderSegnalazione();
};
function renderSegnalazione(){
  const g=S.sg,m=puoM("segnalazioni"),dis=m?"":"disabled";$("sgBar").hidden=true;
  const cli=[...S.clienti.values()].filter(k=>k.attivo||k.id===g.clienteId).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  const cant=[...S.cantieri.values()].filter(c=>c.clienteId===g.clienteId||c.id===g.cantiereId).sort((a,b)=>a.cantiere.localeCompare(b.cantiere,"it"));
  const dest=[...S.destinazioni.values()].sort((a,b)=>a.nome.localeCompare(b.nome,"it"));
  const opt=(L,sel,vuoto)=>`<option value="0">${vuoto}</option>`+L.map(([v,l])=>`<option value="${v}" ${+v===+sel?"selected":""}>${esc(l)}</option>`).join("");
  const oreTot=sum(g.rapportini.map(r=>r.ore));
  const dataIn=String(g.data||"").replace(" ","T").slice(0,16);
  $("sgOff").innerHTML=`<button class="back" id="sgBack">← Torna all'elenco segnalazioni</button>
  <div class="card"><div class="rowflex"><h2 style="margin:0">${g.id?`Segnalazione ${esc(g.numero)}`:"Nuova segnalazione"} ${g.id?`<span class="sgst sgst-${g.stato}">${STATI_SEGN[g.stato]}</span> <span class="sgprio sgprio-${g.priorita}">${PRIO_SEGN[g.priorita]}</span>`:""}${g.id&&sgScaduta(g)?` <span class="pill bad">Scaduta</span>`:""}</h2>
    <span class="actions">${m&&g.id?`<button class="btn danger" type="button" id="sgDel">Elimina</button>`:""}</span></div>
    ${g.id?`<div class="pvstati"><span class="note">Stato:</span> ${Object.entries(STATI_SEGN).map(([k,v])=>`<button type="button" class="btn small ${k===g.stato?"sgst sgst-"+k:""}" data-sgst="${k}" ${m?"":"disabled"}>${v}</button>`).join("")}</div>
      <details class="sgstor"><summary class="note">Storico (${g.stati.length}) · ultimo: ${g.stati.length?`${esc(STATI_SEGN[g.stati[g.stati.length-1].stato]||"")} ${esc(itDateTime(g.stati[g.stati.length-1].quando))} (${esc(g.stati[g.stati.length-1].utente)})`:""}</summary>
      <table class="simple">${g.stati.slice().reverse().map(x=>`<tr><td>${esc(itDateTime(x.quando))}</td><td><span class="sgst sgst-${x.stato}">${esc(STATI_SEGN[x.stato]||x.stato)}</span></td><td>${esc(x.utente)}</td><td>${esc(x.nota)}</td></tr>`).join("")}</table></details>`:""}
    <form id="sgForm" class="frm" autocomplete="off">
      <label for="sg_data">Data e ora della segnalazione<input type="datetime-local" id="sg_data" value="${esc(dataIn)}" ${dis}></label>
      <label for="sg_da">Segnalato da<input id="sg_da" value="${esc(g.segnalatoDa)}" placeholder="es. Sig.ra Rossi, ufficio tecnico" maxlength="150" ${dis}></label>
      <label for="sg_can">Canale<select id="sg_can" data-nosearch="1" ${dis}><option value="">—</option>${Object.entries(S.sgT.canali).map(([k,v])=>`<option value="${k}" ${k===g.canale?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
      <label for="sg_cli">Cliente<select id="sg_cli" ${dis}>${opt(cli.map(k=>[k.id,k.ragione_sociale]),g.clienteId,"— scegli —")}</select></label>
      <label for="sg_cant">Cantiere<select id="sg_cant" ${dis}>${opt(cant.map(c=>[c.id,c.cantiere]),g.cantiereId,g.clienteId?"— nessuno / tutto il cliente —":"— scegli prima il cliente —")}</select></label>
      <label for="sg_dest">Destinazione<select id="sg_dest" ${dis}>${opt(dest.map(d=>[d.id,d.nome]),g.destinazioneId,"—")}</select></label>
      <label for="sg_tipo">Tipo<select id="sg_tipo" data-nosearch="1" ${dis}>${opt(S.sgT.tipi.filter(t=>t.attivo||t.id===g.tipoId).map(t=>[t.id,t.nome]),g.tipoId,"—")}</select></label>
      <label for="sg_prio">Priorità<select id="sg_prio" data-nosearch="1" ${dis}>${Object.entries(PRIO_SEGN).map(([k,v])=>`<option value="${k}" ${k===g.priorita?"selected":""}>${v}</option>`).join("")}</select></label>
      <label for="sg_scad">Da risolvere entro<input type="date" id="sg_scad" value="${esc(g.scadenza||"")}" ${dis}></label>
      <label for="sg_resp">Responsabile<select id="sg_resp" ${dis}>${opt(S.sgT.utenti.map(x=>[x.id,x.nome]),g.responsabileId,"— nessuno —")}</select></label>
      <label class="wide" for="sg_ogg">Oggetto<input id="sg_ogg" value="${esc(g.oggetto)}" maxlength="200" placeholder="in breve: cosa è successo" ${dis}></label>
      <label class="wide" for="sg_desc">Descrizione<textarea id="sg_desc" rows="4" ${dis}>${esc(g.descrizione)}</textarea></label>
      <label class="chk wide" style="flex-direction:row;align-items:center;color:var(--ink)"><input type="checkbox" id="sg_carico" ${g.aCaricoCliente?"checked":""} ${dis||(g.richiestaId?"disabled":"")}> Intervento a carico del cliente (le ore si fatturano tramite una richiesta extra collegata)</label>
    </form></div>
  <div class="card"><h2>Risoluzione</h2>
    <div class="frm"><label class="wide" for="sg_causa">Causa<textarea id="sg_causa" rows="3" ${dis} placeholder="perché è successo">${esc(g.causa)}</textarea></label>
    <label class="wide" for="sg_az">Azione correttiva <span class="note">(obbligatoria per segnare Risolta)</span><textarea id="sg_az" rows="3" ${dis} placeholder="cosa è stato fatto per risolvere e per evitare che si ripeta">${esc(g.azione)}</textarea></label>
    <label class="wide" for="sg_note">Note interne<textarea id="sg_note" rows="2" ${dis}>${esc(g.note)}</textarea></label></div></div>
  ${g.id?`<div class="card"><div class="rowflex"><h2 style="margin:0">Ore e rapportini</h2><span class="note">Totale ore collegate: <b>${nf.format(oreTot)} h</b></span></div>
    ${g.aCaricoCliente?(g.richiestaId?`<p>Richiesta extra collegata: <a href="#" data-sgq="${g.richiestaId}"><b>${esc(g.richiesta)}</b> ↗</a> — le ore da fatturare si collegano a questa richiesta.</p>`
      :`<p class="note">Intervento a carico del cliente: crea la richiesta extra collegata per collegarvi le ore e fatturarle.</p>${m&&puoM("richieste")?`<button class="btn primary" type="button" id="sgCreaQ">Crea richiesta extra collegata</button>`:`<p class="note">Serve il permesso di modifica delle Richieste extra.</p>`}`)
      :`<p class="note">Per collegare le ore: in <b>Rilevazione ore</b> seleziona i giorni del cantiere → <b>Collega</b> → scegli <b>Segnalazione</b>. Sono un costo interno e non vanno in fatturazione.</p>`}
    ${g.rapportini.length?`<table class="simple"><tr><th>Rapportino</th><th>Cantiere</th><th>Periodo</th><th class="num">Ore</th><th>Stato</th><th>PDF</th></tr>${g.rapportini.map(r=>`<tr><td>${r.id}${r.fatturabile?` <span class="pill tip">da fatturare</span>`:""}</td><td>${esc(r.cantiere)}</td><td>${r.dal?esc(itDate(r.dal))+(r.al&&r.al!==r.dal?" – "+esc(itDate(r.al)):""):""}</td><td class="num">${nf.format(r.ore)}</td><td>${esc(STATI_RAP[r.stato]||r.stato)}</td><td>${r.allegati.map(a=>`<a href="${urlAll(a.id)}" target="_blank" rel="noopener">${esc(a.nome)}</a>`).join("<br>")}</td></tr>`).join("")}</table>`:`<p class="note">Nessuna ora collegata.</p>`}</div>
  <div class="card"><h2>Allegati</h2><p class="note">Foto, email del cliente, verbali, documenti…</p>
    ${g.allegati.length?`<table class="simple">${g.allegati.map(a=>`<tr><td><a href="${urlAll(a.id)}" target="_blank" rel="noopener">${esc(a.nome)}</a> <span class="note">· ${dimF(a.dimensione)} · ${esc(a.caricatoDa)} · ${esc(itDateTime(a.caricato))}</span></td><td style="text-align:right">${m?`<button class="btn small danger" type="button" data-sgadel="${a.id}">Elimina</button>`:""}</td></tr>`).join("")}</table>`:`<p class="note">Nessun allegato.</p>`}
    ${m?`<div class="actions" style="margin-top:6px"><input type="file" id="sgFile" multiple accept=".pdf,.jpg,.jpeg,.png,.heic,.doc,.docx,.xls,.xlsx,.eml,.msg,.txt,.zip,.mp4,.mov"><button class="btn" type="button" id="sgUp">Carica</button></div>`:""}</div>`
  :`<div class="card"><p class="note">Salva la segnalazione: poi potrai caricare gli allegati e collegare le ore.</p></div>`}
  ${m?`<div class="sticky-save"><span id="sgDirtyLbl" class="${S.sgDirty?"dirty":"note"}">${S.sgDirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions"><button class="btn" type="button" id="sgAnnulla">Annulla modifiche</button><button class="btn primary" type="button" id="sgSalva">Salva segnalazione</button></span></div>`:""}`;
}
function sgSporco(){S.sgDirty=true;const l=$("sgDirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
$("sgOff").addEventListener("input",e=>{const g=S.sg;if(!g)return;const t=e.target,map={sg_data:"data",sg_da:"segnalatoDa",sg_ogg:"oggetto",sg_desc:"descrizione",sg_causa:"causa",sg_az:"azione",sg_note:"note",sg_scad:"scadenza"};
  if(map[t.id]){g[map[t.id]]=t.value;if(t.id==="sg_scad")g.scadAuto=false;sgSporco()}});
$("sgOff").addEventListener("change",e=>{const g=S.sg;if(!g)return;const t=e.target;
  if(t.id==="sg_cli"){g.clienteId=+t.value;g.cantiereId=0;sgSporco();renderSegnalazione()}
  else if(t.id==="sg_cant"){g.cantiereId=+t.value;const c=S.cantieri.get(g.cantiereId);if(c&&c.destinazioneId)g.destinazioneId=c.destinazioneId;sgSporco();renderSegnalazione()}
  else if(t.id==="sg_dest"){g.destinazioneId=+t.value;sgSporco()}
  else if(t.id==="sg_tipo"){g.tipoId=+t.value;sgSporco()}
  else if(t.id==="sg_can"){g.canale=t.value;sgSporco()}
  else if(t.id==="sg_resp"){g.responsabileId=+t.value;sgSporco()}
  else if(t.id==="sg_carico"){g.aCaricoCliente=t.checked?1:0;sgSporco()}
  else if(t.id==="sg_prio"){g.priorita=t.value;if(!g.id&&g.scadAuto){g.scadenza=piuGiorni(String(g.data).slice(0,10)||oggiIso(),GG_PRIO[g.priorita]);$("sg_scad").value=g.scadenza}sgSporco()}});
$("sgOff").addEventListener("click",async e=>{
  const b=e.target.closest("button,a");if(!b||!S.sg)return;const g=S.sg;
  if(b.id==="sgBack"){if(S.sgDirty&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;S.sg=null;S.sgDirty=false;apriSegnalazioni();return}
  if(b.id==="sgAnnulla"){if(!g.id){S.sg=null;apriSegnalazioni();return}apriSegnalazione(g.id);return}
  if(b.id==="sgSalva"){if(!g.clienteId){toast("Scegli il cliente");return}if(!g.oggetto.trim()){toast("Scrivi l'oggetto");return}
    try{const r=await api("segnalazione_salva",{...g,data:String(g.data).replace("T"," ")});toast("Segnalazione salvata");S.sgDirty=false;await apriSegnalazione(r.id);api("segnalazioni").then(d=>S.sgL=d.segnalazioni).catch(()=>{})}catch(err){toast(err.message,7000)}return}
  if(b.dataset.sgst){if(S.sgDirty){toast("Salva prima le modifiche");return}const st=b.dataset.sgst;if(st===g.stato)return;
    const nota=prompt(`Stato "${STATI_SEGN[st]}": nota ${st==="annullata"?"(obbligatoria: motivo)":"facoltativa"}`,"");if(nota===null)return;
    try{await api("segnalazione_stato",{id:g.id,stato:st,nota});toast(`Stato: ${STATI_SEGN[st]}`);apriSegnalazione(g.id)}catch(err){toast(err.message,7000)}return}
  if(b.id==="sgDel"){if(!(await ask(`Eliminare la segnalazione ${g.numero} con i suoi allegati?`,"Elimina")))return;try{await api("segnalazione_elimina",{id:g.id});S.sg=null;toast("Segnalazione eliminata");apriSegnalazioni()}catch(err){toast(err.message,7000)}return}
  if(b.id==="sgCreaQ"){if(S.sgDirty){toast("Salva prima le modifiche");return}if(!(await ask("Creare la richiesta extra (a consuntivo) collegata a questa segnalazione? Le ore da fatturare andranno collegate a quella richiesta.","Crea")))return;
    try{const r=await api("segnalazione_richiesta",{id:g.id});toast(`Creata la richiesta extra ${r.numero}`);apriSegnalazione(g.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.sgq){e.preventDefault();try{const d=await api("richieste");S.richieste=d.richieste;const n=S.richieste.find(x=>x.id===+b.dataset.sgq);if(!n){toast("Richiesta non visibile");return}S.qDet=clone(n);S.rend=null;showView("richieste")}catch(err){toast(err.message)}return}
  if(b.id==="sgUp"){const f=$("sgFile").files;if(!f.length){toast("Scegli prima il file");return}b.disabled=true;try{await caricaFile("segnalazione",g.id,f);toast("File caricato");apriSegnalazione(g.id)}catch(err){toast(err.message,6000);b.disabled=false}return}
  if(b.dataset.sgadel){if(!(await ask("Eliminare il file?","Elimina")))return;try{await api("allegato_elimina",{id:+b.dataset.sgadel});apriSegnalazione(g.id)}catch(err){toast(err.message,6000)}return}
});
/* tipi di segnalazione */
$("sgTipiBtn").onclick=()=>{S.sgTipiEd=clone(S.sgT.tipi);sgTipiRender();$("sgTipiDlg").showModal()};
function sgTipiRender(){$("sgTipiList").innerHTML=`<table class="simple">${S.sgTipiEd.map((t,i)=>`<tr><td><input class="tbin" data-sti="${i}" value="${esc(t.nome)}" maxlength="80" aria-label="Tipo"></td><td><label class="chk" style="flex-direction:row"><input type="checkbox" data-sta="${i}" ${t.attivo?"checked":""} data-libero="1"> attivo</label></td></tr>`).join("")}</table>`}
$("sgTipiList").addEventListener("input",e=>{const i=e.target.dataset.sti;if(i!==undefined)S.sgTipiEd[+i].nome=e.target.value});
$("sgTipiList").addEventListener("change",e=>{const i=e.target.dataset.sta;if(i!==undefined)S.sgTipiEd[+i].attivo=e.target.checked?1:0});
$("sgTipiAdd").onclick=()=>{S.sgTipiEd.push({id:0,nome:"",attivo:1});sgTipiRender();$("sgTipiList").querySelector(`[data-sti="${S.sgTipiEd.length-1}"]`).focus()};
$("sgTipiNo").onclick=()=>$("sgTipiDlg").close();
$("sgTipiForm").addEventListener("submit",async e=>{e.preventDefault();try{const d=await api("tipi_segnalazione_salva",{tipi:S.sgTipiEd});S.sgT.tipi=d.tipi;$("sgTipiDlg").close();toast("Tipi salvati");apriSegnalazioni()}catch(err){toast(err.message,6000)}});
$("sgXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const L=sgFiltrate(),aoa=[["Numero","Data","Segnalato da","Canale","Cliente","Destinazione","Cantiere","Tipo","Priorità","Oggetto","Descrizione","Scadenza","Responsabile","Stato","A carico del cliente","Richiesta extra","Causa","Azione correttiva","Risolta il","Chiusa il","Ore"]];
  for(const g of L)aoa.push([g.numero,itDateTime(g.data),g.segnalatoDa,S.sgT.canali[g.canale]||"",g.cliente,g.destinazione,g.cantiere,g.tipo,PRIO_SEGN[g.priorita],g.oggetto,g.descrizione,itDate(g.scadenza),g.responsabile,STATI_SEGN[g.stato],g.aCaricoCliente?"sì":"",g.richiesta,g.causa,g.azione,itDateTime(g.risoltaIl),itDateTime(g.chiusaIl),g.ore||null]);
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Segnalazioni");XLSX.writeFile(wb,`Segnalazioni_${oggiIso()}.xlsx`);
};

/* ================= Commerciale -> Contratti =================
   Contratto da modello a versioni: intestazione con le parti, articoli, clausole 1341-1342, allegati scritti (A, B, C...)
   e file da stampare (anche dopo un allegato, es. planimetria), stati, valore annuo e complessivo, preventivi accettati collegati. */
const STATI_CTR={bozza:"Bozza",inviato:"Inviato",firmato:"Firmato (in vigore)",scaduto:"Scaduto",disdetto:"Disdetto",annullato:"Annullato"};
const ctAlert=c=>{if(c.stato!=="firmato"||!c.scadenza)return "";const t=oggiIso();if(c.scadenza<t)return "scaduto";return c.scadenza<=piuGiorni(t,c.preavviso||60)?"scadenza":""};
const anniTra=(a,b)=>{if(!a||!b||b<a)return 0;const e=piuGiorni(b,1),[y1,m1,d1]=a.split("-").map(Number),[y2,m2,d2]=e.split("-").map(Number);return ((y2-y1)*12+(m2-m1)+(d2-d1)/30)/12};   // durata in anni, a mesi interi (01/10/2026–30/09/2028 = 2)
async function apriContratti(){
  try{S.ctL=(await api("contratti")).contratti}catch(err){toast(err.message);return}
  const anni=[...new Set(S.ctL.map(c=>c.anno))].sort((a,b)=>b-a),ca=$("ctAnno").value;
  $("ctAnno").innerHTML=`<option value="">Tutti</option>`+anni.map(a=>`<option>${a}</option>`).join("");$("ctAnno").value=anni.includes(+ca)?ca:"";
  if($("ctStato").options.length<2)$("ctStato").innerHTML+=Object.entries(STATI_CTR).map(([k,v])=>`<option value="${k}">${v}</option>`).join("");
  const cl=new Map(S.ctL.map(c=>[c.clienteId,c.cliente])),cc=$("ctCli").value;
  $("ctCli").innerHTML=`<option value="">Tutti</option>`+[...cl].sort((a,b)=>String(a[1]).localeCompare(String(b[1]),"it")).map(([id,n])=>`<option value="${id}">${esc(n)}</option>`).join("");$("ctCli").value=cc;
  $("ctNuovo").hidden=$("ctUnisci").hidden=!puoM("contratti");$("ctRepSelC").hidden=!vedeEconReport();
  if(S.ct)renderContratto();else renderContratti();
}
function ctFiltrati(){const fa=$("ctAnno").value,fs=$("ctStato").value,fc=$("ctCli").value,q=$("kTxt").value.trim().toLowerCase(),sc=$("ctScad").checked;
  return (S.ctL||[]).filter(c=>(!fa||String(c.anno)===fa)&&(!fs||c.stato===fs)&&(!fc||String(c.clienteId)===fc)&&(!sc||ctAlert(c))&&(!q||`${c.protocollo} ${c.cliente} ${c.oggetto} ${c.preventivi}`.toLowerCase().includes(q)))}
function renderContratti(){
  $("ctBar").hidden=false;
  const L=ctFiltrati(),T=S.ctL||[],vig=T.filter(c=>c.stato==="firmato");
  $("ctOff").innerHTML=`<div class="tiles4">
    <div class="tile"><small>In vigore</small><b>${vig.length}</b><span class="note">${nf.format(sum(vig.map(c=>c.valoreAnnuo||0)))} € / anno</span></div>
    <div class="tile ${T.some(c=>ctAlert(c)==="scadenza")?"bad":""}"><small>In scadenza (entro il preavviso)</small><b>${T.filter(c=>ctAlert(c)==="scadenza").length}</b></div>
    <div class="tile ${T.some(c=>ctAlert(c)==="scaduto")?"bad":""}"><small>Scaduti ancora "in vigore"</small><b>${T.filter(c=>ctAlert(c)==="scaduto").length}</b></div>
    <div class="tile"><small>Bozze e inviati</small><b>${T.filter(c=>c.stato==="bozza"||c.stato==="inviato").length}</b></div></div>
   <div class="cardwide"><table class="list"><thead><tr><th><input type="checkbox" id="ctSelAll" aria-label="Seleziona tutti" ${L.length&&L.every(c=>S.ctSel.has(c.id))?"checked":""}></th><th>N.</th><th>Data</th><th>Cliente</th><th>Oggetto</th><th class="num">Cantieri</th><th>Durata</th><th class="num">Valore annuo €</th><th class="num">Valore compl. €</th><th>Stato</th><th>Preventivi</th></tr></thead><tbody>
   ${L.length?L.map(c=>{const al=ctAlert(c);return `<tr class="click" data-ctid="${c.id}"><td><input type="checkbox" data-ctsel="${c.id}" ${S.ctSel.has(c.id)?"checked":""} aria-label="Seleziona il contratto ${esc(c.protocollo)}"></td><td><b>${esc(c.protocollo)}</b></td><td>${esc(itDate(c.data))}</td><td>${esc(c.cliente)}${c.clienteFatt?`<br><span class="note">fatturazione: ${esc(c.clienteFatt)}</span>`:""}</td><td>${esc(String(c.oggetto).slice(0,90))}</td><td class="num">${c.nCantieri||""}</td>
     <td class="${al?"over":""}">${c.decorrenza?esc(itDate(c.decorrenza))+" – "+esc(itDate(c.scadenza)):""}${al==="scadenza"?" · in scadenza":al==="scaduto"?" · scaduto":""}</td>
     <td class="num">${c.valoreAnnuo!=null?nf.format(c.valoreAnnuo):""}</td><td class="num">${c.valoreTotale!=null?nf.format(c.valoreTotale):""}</td>
     <td><span class="ctst ctst-${c.stato}">${STATI_CTR[c.stato]}</span></td><td class="note">${esc(c.preventivi)}</td></tr>`}).join("")
     :`<tr><td colspan="11" class="empty">Nessun contratto.</td></tr>`}</tbody></table></div>`;
  $("ctSelN").textContent=S.ctSel.size?`${S.ctSel.size} selezionati`:"";
}
["ctAnno","ctStato","ctCli","ctScad"].forEach(id=>$(id).addEventListener("change",()=>{if(!S.ct)renderContratti()}));$("kTxt").addEventListener("input",()=>{if(!S.ct)renderContratti()});
$("ctOff").addEventListener("click",e=>{if(e.target.closest("[data-ctsel],#ctSelAll"))return;const tr=e.target.closest("tr[data-ctid]");if(tr&&!S.ct)apriContratto(+tr.dataset.ctid)});
$("ctOff").addEventListener("change",e=>{const t=e.target;if(S.ct)return;
  if(t.dataset.ctsel){t.checked?S.ctSel.add(+t.dataset.ctsel):S.ctSel.delete(+t.dataset.ctsel);$("ctSelN").textContent=S.ctSel.size?`${S.ctSel.size} selezionati`:""}
  if(t.id==="ctSelAll"){ctFiltrati().forEach(c=>t.checked?S.ctSel.add(c.id):S.ctSel.delete(c.id));renderContratti()}});
$("ctRepSel").onclick=()=>{if(!S.ctSel.size){toast("Seleziona i contratti (casella a sinistra)");return}apriReport([...S.ctSel])};
$("ctXlsSel").onclick=()=>{if(!S.ctSel.size){toast("Seleziona i contratti (casella a sinistra)");return}excelContratti([...S.ctSel])};
$("ctRepSelC").onclick=()=>{if(!S.ctSel.size){toast("Seleziona i contratti (casella a sinistra)");return}apriReport([...S.ctSel],true)};
$("ctUnisci").onclick=async()=>{
  const L=(S.ctL||[]).filter(c=>S.ctSel.has(c.id));
  if(L.length<2){toast("Seleziona almeno due contratti da unire (casella a sinistra)");return}
  if(new Set(L.map(c=>c.clienteId)).size>1){toast("Si uniscono solo contratti dello stesso cliente",6000);return}
  if(new Set(L.map(c=>c.clienteFattId||0)).size>1){toast("I contratti selezionati hanno clienti di fatturazione diversi: non si possono unire",7000);return}
  let d=$("unDlg");if(!d){d=document.createElement("dialog");d.id="unDlg";d.className="dlg";document.body.appendChild(d)}
  L.sort((a,b)=>a.anno-b.anno||a.numero-b.numero);
  d.style.width="min(680px,94vw)";d.style.maxWidth="none";
  d.innerHTML=`<form method="dialog"><h3 style="margin-top:0">Unisci ${L.length} contratti</h3>
    <p class="note">Canoni (con budget ore e assunzioni), preventivi, file e documenti passano nel contratto che scegli; gli altri vengono eliminati. Decorrenza e scadenza diventano le più ampie.</p>
    ${L.map((c,i)=>`<label class="chk" style="flex-direction:row;align-items:flex-start;gap:8px;margin:6px 0"><input type="radio" name="unDest" value="${c.id}" ${i?"":"checked"}> <span><b>${esc(c.protocollo)}</b> · ${esc(c.cliente)} · ${esc(String(c.oggetto).slice(0,80))} <span class="note">(${c.nCantieri||0} cantieri, ${esc(STATI_CTR[c.stato])})</span></span></label>`).join("")}
    <div class="actions" style="justify-content:flex-end;margin-top:12px"><button class="btn" value="no" type="submit">Annulla</button><button class="btn primary" id="unOk" type="button">Unisci nel contratto scelto</button></div></form>`;
  d.querySelector("#unOk").onclick=async()=>{const dest=+d.querySelector("input[name=unDest]:checked").value;
    try{await api("contratti_unisci",{destinazione:dest,ids:L.map(c=>c.id)});d.close();S.ctSel.clear();toast("Contratti uniti");await caricaDati();await apriContratti();apriContratto(dest)}catch(err){toast(err.message,7000)}};
  d.showModal();
};
$("ctMailSel").onclick=()=>{if(!S.ctSel.size){toast("Seleziona i contratti (casella a sinistra)");return}apriInvioReport([...S.ctSel])};
async function apriContratto(id){try{const d=await api("contratto",undefined,"&id="+id);S.ct=d.contratto;S.ctDirty=false;renderContratto();$("ctOff").scrollIntoView({block:"start"})}catch(err){toast(err.message)}}
function committenteDa(k){if(!k)return "";const sede=[[k.citta,k.provincia?`(${k.provincia})`:""].filter(Boolean).join(" "),k.indirizzo].filter(x=>String(x||"").trim()).join(", ");
  const fisc=k.partita_iva&&k.codice_fiscale&&k.partita_iva!==k.codice_fiscale?`Codice Fiscale ${k.codice_fiscale} e Partita IVA ${k.partita_iva}`:(k.partita_iva||k.codice_fiscale?`Codice Fiscale e Partita IVA ${k.partita_iva||k.codice_fiscale}`:"");
  return `**${String(k.ragione_sociale).toUpperCase()}**${sede?" con sede in "+sede:""}${fisc?", "+fisc:""}${k.pec?", PEC: "+k.pec:""}, in persona del legale rappresentante pro tempore …`}
const sedeDa=k=>k?[k.indirizzo,[k.cap,k.citta,k.provincia?`(${k.provincia})`:""].filter(Boolean).join(" ")].filter(x=>String(x||"").trim()).join(", "):"";
$("ctNuovo").onclick=async()=>{
  let d;try{d=await api("modello_contratto",undefined,"&data="+oggiIso())}catch(err){toast(err.message);return}
  const m=d.modello;
  S.ct={id:0,protocollo:"(nuovo)",data:oggiIso(),clienteId:+$("ctCli").value||0,clienteFattId:0,maggParziale:S.maggParziale??15,oggetto:m.oggetto||"",decorrenza:"",scadenza:"",preavviso:60,valoreAnnuo:null,valoreTotale:null,stato:"bozza",
    luogo:m.luogo||"",appaltatoreNome:m.appaltatoreNome||"",appaltatore:m.appaltatore||"",committente:"",firmatario:m.firmatario||"",titolo:m.titolo||"",intestazione:m.intestazione||"",
    sezioni:clone(m.sezioni||[]),clausole:m.clausole||"",allegatiDoc:clone(m.allegati||[]),note:"",modelloId:d.versione?d.versione.id:0,stati:[],stampa:[],corredo:[],pdfContratto:[],preventivi:[],preventiviDisponibili:[],versione:0};
  const k=S.clienti.get(S.ct.clienteId);if(k){S.ct.committente=committenteDa(k);S.ct.cliente=k.ragione_sociale;S.ct.sedeCliente=sedeDa(k)}
  S.ctDirty=true;renderContratto();
};
/* corpo del contratto (usato dal contratto e dal modello): titolo, intestazione, articoli, clausole, allegati scritti */
function htmlCorpoCtr(D,kAll,m){
  const dis=m?"":"disabled";
  return `<div class="card"><h2>Testo del contratto</h2>
    <div class="frm"><label class="wide" for="cf_tit">Titolo<input id="cf_tit" data-cf="titolo" value="${esc(D.titolo||"")}" ${dis}></label>
    <label class="wide" for="cf_int">Intestazione (le parti) <span class="note">· <code>{{appaltatore}}</code> e <code>{{committente}}</code> sono i dati delle parti</span><textarea id="cf_int" data-cf="intestazione" rows="5" class="pvtxt" ${dis}>${esc(D.intestazione||"")}</textarea></label></div>
    <h3>Articoli</h3><div class="sezbox" data-sezk="main">${htmlSezioni(D.sezioni||[],m,{nonum:1,intest:1})}</div>
    <div class="frm"><label class="wide" for="cf_cl">Approvazione specifica delle clausole (artt. 1341 e 1342 c.c.) <span class="note">· vuoto = non stampata</span><textarea id="cf_cl" data-cf="clausole" rows="3" class="pvtxt" ${dis}>${esc(D.clausole||"")}</textarea></label></div></div>
  <div class="card"><div class="rowflex"><h2 style="margin:0">Allegati scritti nel contratto</h2>${m?`<button class="btn" type="button" data-aadd="1">+ Aggiungi allegato</button>`:""}</div>
    <p class="note">Ogni allegato inizia su una pagina nuova, con la stessa carta intestata. Le sezioni sono numerate 1, 2, 3…</p>
    ${(D[kAll]||[]).map((a,i)=>`<details class="ctall" data-ai="${i}" ${a._open?"open":""}><summary><b>Allegato ${esc(a.lettera)}</b> – ${esc(a.titolo)} <span class="note">(${(a.sezioni||[]).length} sezioni)</span></summary>
      <div class="rowflex" style="margin:8px 0"><span class="actions">${m?`<button class="btn small" type="button" data-amv="-1">↑</button><button class="btn small" type="button" data-amv="1">↓</button><button class="btn small danger" type="button" data-adel="1">Togli allegato</button>`:""}</span></div>
      <div class="frm"><label for="al_l${i}">Lettera<input id="al_l${i}" data-af="lettera" value="${esc(a.lettera)}" maxlength="3" style="width:70px" ${dis}></label><label for="al_t${i}">Titolo<input id="al_t${i}" data-af="titolo" value="${esc(a.titolo)}" ${dis}></label>
      <label class="wide" for="al_i${i}">Riga introduttiva<input id="al_i${i}" data-af="intro" value="${esc(a.intro||"")}" ${dis}></label>
      <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" data-af="firme" ${a.firme!==0?"checked":""} ${dis} data-libero="1"> Spazio firme in fondo all'allegato</label></div>
      <div class="sezbox" data-sezk="${i}">${htmlSezioni(a.sezioni||[],m,{nonum:1,intest:1})}</div></details>`).join("")||`<p class="note">Nessun allegato scritto.</p>`}</div>`;
}
/* eventi del corpo (titolo/intestazione/clausole, allegati, sezioni) per un contenitore e i suoi dati */
function eventiCorpoCtr(box,getD,kAll,dirty,ridisegna){
  eventiSezioni(box,t=>{const k=t.closest("[data-sezk]")?.dataset.sezk;if(k===undefined)return null;return k==="main"?getD().sezioni:getD()[kAll][+k].sezioni},dirty,()=>ridisegna());
  box.addEventListener("input",e=>{const t=e.target,D=getD();if(!D)return;
    if(t.dataset.cf){D[t.dataset.cf]=t.value;dirty();return}
    if(t.dataset.af){const a=D[kAll][+t.closest("[data-ai]").dataset.ai];a[t.dataset.af]=t.dataset.af==="firme"?(t.checked?1:0):t.dataset.af==="lettera"?t.value.toUpperCase():t.value;dirty()}});
  box.addEventListener("toggle",e=>{const d=e.target;if(d.matches&&d.matches("details[data-ai]")){const D=getD();if(D&&D[kAll][+d.dataset.ai])D[kAll][+d.dataset.ai]._open=d.open}},true);
  box.addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;const D=getD();if(!D)return;
    if(b.dataset.aadd){const L=D[kAll];const lett=String.fromCharCode(65+L.length);L.push({lettera:lett,titolo:"",intro:"Allegato al {{oggetto}} tra {{cliente}} e {{azienda}}",firme:1,sezioni:[{tipo:"testo",titolo:"",testo:"",nonum:1}],_open:true});dirty();ridisegna();return}
    const d=b.closest("[data-ai]");if(!d)return;const i=+d.dataset.ai,L=D[kAll];
    if(b.dataset.amv){const j=i+(+b.dataset.amv);if(j<0||j>=L.length)return;[L[i],L[j]]=[L[j],L[i]];dirty();ridisegna()}
    if(b.dataset.adel){if(!(await ask(`Togliere l'Allegato ${L[i].lettera} – ${L[i].titolo}?`,"Togli")))return;L.splice(i,1);dirty();ridisegna()}});
}
const pulisciAll=L=>(L||[]).map(({_open,...a})=>a);
function renderContratto(){
  rimettiEditor();
  const c=S.ct,m=puoM("contratti"),dis=m?"":"disabled";$("ctBar").hidden=true;
  const cli=[...S.clienti.values()].filter(k=>k.attivo||k.id===c.clienteId).sort((a,b)=>a.ragione_sociale.localeCompare(b.ragione_sociale,"it"));
  const al=ctAlert(c),lettere=(c.allegatiDoc||[]).map(a=>a.lettera);
  const lista=(L,ordina)=>L.length?`<table class="simple">${L.map((a,i)=>`<tr><td>${ordina?`<b>${i+1}.</b> `:""}<a href="${urlAll(a.id)}" target="_blank" rel="noopener">${esc(a.nome)}</a> <span class="note">· ${dimF(a.dimensione)} · ${esc(a.caricatoDa)}</span></td>
     ${ordina?`<td><select data-agr="${a.id}" data-nosearch="1" ${dis} aria-label="Posizione nel PDF"><option value="">in coda al contratto</option>${lettere.map(l=>`<option value="${esc(l)}" ${a.gruppo===l?"selected":""}>dopo l'Allegato ${esc(l)}</option>`).join("")}</select></td>`:""}
     <td style="text-align:right;white-space:nowrap">${m&&ordina?`<button class="btn small" type="button" data-cord="${a.id}" data-dir="-1">↑</button><button class="btn small" type="button" data-cord="${a.id}" data-dir="1">↓</button>`:""}${m?` <button class="btn small danger" type="button" data-ctadel="${a.id}">Elimina</button>`:""}</td></tr>`).join("")}</table>`:`<p class="note">Nessun file.</p>`;
  const up=(tipo,acc,lbl)=>m&&c.id?`<div class="actions" style="margin-top:6px"><input type="file" id="ctF_${tipo}" ${tipo==="contr_pdf"?"":"multiple"} accept="${acc}"><button class="btn" type="button" data-ctup="${tipo}">${lbl}</button></div>`:"";
  const anni=anniTra(c.decorrenza,c.scadenza);
  $("ctOff").innerHTML=`<button class="back" id="ctBack">← Torna all'elenco contratti</button>
  <div class="card"><div class="rowflex"><h2 style="margin:0">${c.id?`Contratto ${esc(c.protocollo)} del ${esc(itDate(c.data))}`:"Nuovo contratto"} ${c.id?`<span class="ctst ctst-${c.stato}">${STATI_CTR[c.stato]}</span>`:""}${al==="scadenza"?` <span class="pill warn">In scadenza</span>`:al==="scaduto"?` <span class="pill bad">Scaduto: aggiorna lo stato</span>`:""}</h2>
    <span class="actions">${c.id?`${btnStorico("contratti",c.id)}<button class="btn" type="button" id="ctWord">Scarica Word</button><button class="btn primary" type="button" id="ctPdf">PDF unico (contratto + allegati)</button>`:""}${m&&c.id?`<button class="btn danger" type="button" id="ctDel">Elimina</button>`:""}</span></div>
    ${c.id?`<div class="pvstati"><span class="note">Stato:</span> ${Object.entries(STATI_CTR).map(([k,v])=>`<button type="button" class="btn small ${k===c.stato?"ctst ctst-"+k:""}" data-ctst="${k}" ${dis}>${v}</button>`).join("")}</div>
      <details class="sgstor"><summary class="note">Storico (${c.stati.length})</summary><table class="simple">${c.stati.slice().reverse().map(x=>`<tr><td>${esc(itDateTime(x.quando))}</td><td><span class="ctst ctst-${x.stato}">${esc(STATI_CTR[x.stato]||x.stato)}</span></td><td>${esc(x.utente)}</td><td>${esc(x.nota)}</td></tr>`).join("")}</table></details>`:""}
    <form class="frm" autocomplete="off" onsubmit="return false">
      <label for="ct_cli">Cliente (committente)<select id="ct_cli" ${dis}><option value="0">— scegli —</option>${cli.map(k=>`<option value="${k.id}" ${k.id===c.clienteId?"selected":""}>${esc(k.ragione_sociale)}</option>`).join("")}</select></label>
      ${(()=>{const F=[...new Set([...S.canoni.values()].filter(k=>k.contrattoId===c.id).map(k=>{const kc=S.cantieri.get(k.cantiereId);return kc?(kc.clienteFattId||kc.clienteId):0}).filter(Boolean))];
        const nm=F.map(f=>(S.clienti.get(f)||{}).ragione_sociale||"?").join(", ");
        return `<label>Cliente di fatturazione <span class="note">(dai cantieri)</span><input value="${esc(F.length?nm:"— nessun cantiere —")}" disabled title="È quello dei cantieri del contratto: si cambia nell'anagrafica del cantiere" class="${F.length>1?"manca":""}">${F.length>1?`<small class="over">Cantieri con clienti di fatturazione diversi: dividili in contratti distinti</small>`:""}</label>`})()}
      <label for="ct_mp">Maggiorazione rate non piene % <span class="note">(costi non frazionabili)</span><input id="ct_mp" inputmode="decimal" value="${esc(fmtIn(c.maggParziale??S.maggParziale??15))}" ${dis}></label>
      <label for="ct_data">Data del contratto<input type="date" id="ct_data" value="${esc(c.data)}" ${dis}></label>
      <label for="ct_luogo">Luogo<input id="ct_luogo" value="${esc(c.luogo)}" ${dis}></label>
      <label for="ct_dec">Decorrenza<input type="date" id="ct_dec" value="${esc(c.decorrenza)}" ${dis}></label>
      <label for="ct_sca">Scadenza<input type="date" id="ct_sca" value="${esc(c.scadenza)}" ${dis}></label>
      <label for="ct_pre">Preavviso rinnovo/disdetta (giorni)<input id="ct_pre" inputmode="numeric" value="${esc(String(c.preavviso))}" ${dis}></label>
      <label for="ct_va">Valore annuo €<input id="ct_va" inputmode="decimal" value="${c.valoreAnnuo!=null?esc(fmtIn(c.valoreAnnuo)):""}" ${dis}></label>
      <label for="ct_vt">Valore complessivo €<input id="ct_vt" inputmode="decimal" value="${c.valoreTotale!=null?esc(fmtIn(c.valoreTotale)):""}" ${dis}></label>
      <label style="align-self:end">${m&&anni>0?`<button class="btn small" type="button" id="ctVcalc" title="Valore annuo × durata (${nf.format(anni)} anni)">= annuo × durata</button>`:""}</label>
      <label class="wide" for="ct_ogg">Oggetto <span class="note">(segnaposto <code>{{oggetto}}</code>)</span><input id="ct_ogg" value="${esc(c.oggetto)}" ${dis}></label>
      <label for="ct_an">Appaltatore (ragione sociale)<input id="ct_an" value="${esc(c.appaltatoreNome)}" ${dis}></label>
      <label for="ct_fir">Firmatario per l'appaltatore<input id="ct_fir" value="${esc(c.firmatario)}" ${dis}></label>
      <label class="wide" for="ct_app">Dati dell'appaltatore <span class="note">(<code>{{appaltatore}}</code>)</span><textarea id="ct_app" rows="3" class="pvtxt" ${dis}>${esc(c.appaltatore)}</textarea></label>
      <label class="wide" for="ct_com">Dati del committente <span class="note">(<code>{{committente}}</code>)</span> ${m?`<button class="btn small" type="button" id="ctDaCli">Prendi dall'anagrafica del cliente</button>`:""}<textarea id="ct_com" rows="3" class="pvtxt" ${dis}>${esc(c.committente)}</textarea></label>
      <label class="wide" for="ct_note">Note interne (non stampate)<textarea id="ct_note" rows="2" class="pvtxt" ${dis}>${esc(c.note)}</textarea></label>
    </form></div>
  ${c.id?`<div class="card"><h2>Preventivi collegati</h2>
    ${c.preventivi.length?`<table class="simple"><tr><th>Prot.</th><th>Data</th><th>Oggetto</th><th class="num">Valore annuo €</th><th class="num">Valore compl. €</th><th></th></tr>${c.preventivi.map(p=>`<tr><td><a href="#" data-gopv="${p.id}"><b>${esc(p.protocollo)}</b> ↗</a></td><td>${esc(itDate(p.data))}</td><td>${esc(String(p.oggetto).slice(0,100))}</td><td class="num">${p.valoreAnnuo!=null?nf.format(p.valoreAnnuo):""}</td><td class="num">${p.valoreTotale!=null?nf.format(p.valoreTotale):""}</td><td style="text-align:right">${m?`<button class="btn small" type="button" data-pvtogli="${p.id}">Scollega</button>`:""}</td></tr>`).join("")}</table>`:`<p class="note">Nessun preventivo collegato.</p>`}
    ${m?(c.preventiviDisponibili.length?`<div class="actions" style="margin-top:6px"><select id="ctPvSel"><option value="0">— preventivo accettato da collegare —</option>${c.preventiviDisponibili.map(p=>`<option value="${p.id}">${esc(p.protocollo)} · ${esc(p.cliente)} · ${esc(String(p.oggetto).slice(0,60))}</option>`).join("")}</select><button class="btn" type="button" id="ctPvAdd">Collega</button></div>`:`<p class="note">Non ci sono altri preventivi accettati da collegare.</p>`):""}</div>`:""}
  ${htmlCorpoCtr(c,"allegatiDoc",m)}
  ${c.id?`<div class="card"><h2>File da stampare con il contratto</h2><p class="note">PDF o immagini (es. planimetria) uniti nel PDF unico: scegli se metterli dopo un allegato scritto o in coda.</p>${lista(c.stampa,true)}${up("contr_stampa",".pdf,.jpg,.jpeg,.png","Carica")}</div>
  <div class="card"><h2>Documenti a corredo (non stampati)</h2><p class="note">Es. analisi dei costi, corrispondenza, DURC, polizze.</p>${lista(c.corredo,false)}${up("contr_corredo",".pdf,.xlsx,.xls,.xlsm,.docx,.doc,.csv,.txt,.zip,.jpg,.jpeg,.png,.eml,.msg","Carica")}</div>
  <div class="card"><h2>PDF del contratto (facoltativo)</h2><p class="note">Se hai ritoccato il Word o hai il contratto firmato, caricalo qui: nel PDF unico sostituisce contratto e allegati scritti generati dal programma.</p>${lista(c.pdfContratto,false)}${up("contr_pdf",".pdf",c.pdfContratto.length?"Sostituisci":"Carica")}</div>`
  :`<div class="card"><p class="note">Salva il contratto: poi potrai caricare i file, collegare i preventivi, scaricare il Word e il PDF.</p></div>`}
  ${m?`<div class="sticky-save"><span id="ctDirtyLbl" class="${S.ctDirty?"dirty":"note"}">${S.ctDirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions"><button class="btn" type="button" id="ctAnnulla">Annulla modifiche</button><button class="btn primary" type="button" id="ctSalva">Salva contratto</button></span></div>`:""}`;
  if(c.id&&!S.ctDirty){const prima=$("ctOff").querySelector(".card");if(prima)prima.insertAdjacentHTML("afterend",sezioneCanoniCtr(c))}
}
/* ---------- contratto: cantieri, canoni, budget ore e assunzioni ---------- */
function sezioneCanoniCtr(c){
  const m=puoM("contratti"),imp=vedeImporti(),K=[...S.canoni.values()].filter(k=>k.contrattoId===c.id),per=new Map();
  K.forEach(k=>{if(!per.has(k.cantiereId))per.set(k.cantiereId,[]);per.get(k.cantiereId).push(k)});
  const ass=b=>[...S.assunzioni.values()].filter(a=>a.budgetId===b.id||(a.sommati||[]).includes(b.id));
  let h=`<div class="card" id="ctCanoni"><div class="rowflex"><h2 style="margin:0">Cantieri, canoni, budget ore e assunzioni</h2><span class="actions">${bottoniReport(c.id)}</span></div>`;
  if(!per.size)h+=`<p class="note">Nessun cantiere collegato a questo contratto.${m?" Aggiungilo qui sotto.":""}</p>`;
  for(const [cid,L] of per){const k=S.cantieri.get(cid);
    h+=`<div class="ctriep"><div class="rowflex"><b>${esc(k?k.cantiere:"Cantiere non visibile")}</b>${m&&k?`<button class="btn small primary" type="button" data-ctcant="${cid}">Modifica canoni, budget e assunzioni</button>`:""}</div>
     <table class="simple"><tr><th>Canone</th><th>Periodo</th>${imp?'<th class="num">€ / mese</th>':""}<th>Budget ore</th><th class="num">Ore / 28 gg</th><th>Dipendenti</th></tr>
     ${L.map(cn=>{const B=budgetDi(cn.id);return (B.length?B:[null]).map((b,j)=>`<tr><td>${j?"":esc(cn.descrizione||"Canone")}</td><td class="note">${j?"":periodoTxt(cn.inizio,cn.fine)}</td>${imp?`<td class="num">${j||cn.importo==null?"":nf.format(cn.importo)}</td>`:""}
       <td>${b?esc(b.descrizione||(B.length>1?"Budget "+(j+1):"Budget ore")):'<span class="note">nessuno</span>'}</td><td class="num">${b?fmt(sum(normOre(b.ore)))||0:""}</td>
       <td class="note">${b?ass(b).map(a=>esc(a.dipendente)+(a.budgetId!==b.id?" (sommato)":"")).join(", "):""}</td></tr>`).join("")}).join("")}</table></div>`}
  if(m){const liberi=[...S.cantieri.values()].filter(k=>k.clienteId===c.clienteId&&!per.has(k.id)&&k.tipologia!=="generale").sort((a,b)=>a.cantiere.localeCompare(b.cantiere,"it"));
    h+=`<div class="actions" style="justify-content:flex-start;margin-top:8px"><select id="ctAddCantSel"><option value="">— cantiere del cliente da aggiungere —</option>${liberi.map(k=>`<option value="${k.id}">${esc(k.cantiere)}</option>`).join("")}</select>
      <button class="btn" type="button" data-ctaddcant="1">+ Aggiungi cantiere al contratto</button></div>
      <p class="note">Il cantiere si crea in Anagrafiche → Cantieri (dati anagrafici); qui gli assegni canone, budget ore e dipendenti dentro questo contratto.</p>`}
  return h+`</div>`;
}
const EDITOR_CASA={p:$("editor").parentNode,n:$("editor").nextSibling};
function rimettiEditor(){const e=$("editor");if(e.parentNode!==EDITOR_CASA.p)EDITOR_CASA.p.insertBefore(e,EDITOR_CASA.n);$("ctEdHost").hidden=true;$("ctOff").hidden=false}
function apriCantiereContratto(cid,nuovo){
  const c=S.ct;if(!c||!c.id)return;
  openCantiere(cid);const D=S.draft;if(!D)return;D.modo="contratto";D.contrattoId=c.id;
  if(nuovo&&!D.K.some(k=>k.contrattoId===c.id)){D.K.push({...nuovoCanone(c.decorrenza||oggiIso().slice(0,8)+"01"),contrattoId:c.id,fine:c.scadenza||"",descrizione:c.oggetto?String(c.oggetto).slice(0,150):""});S.dirty=true}
  $("ctOff").hidden=true;$("ctBar").hidden=true;$("ctEdHost").hidden=false;$("ctEdHost").appendChild($("editor"));renderEditor();scrollTo(0,0);
}
async function chiudiCantiereContratto(){
  if(S.dirty&&!(await ask("Ci sono modifiche non salvate a canoni e budget. Uscire comunque?","Esci")))return;
  S.dirty=false;S.draft=null;S.sel=null;rimettiEditor();renderEditor();await caricaDati();if(S.ct)renderContratto();
}
$("ctOff").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b||!S.ct)return;const c=S.ct;
  if(b.dataset.ctcant){if(S.ctDirty){toast("Salva prima le modifiche al contratto");return}apriCantiereContratto(+b.dataset.ctcant,false)}
  if(b.dataset.ctaddcant){const id=+$("ctAddCantSel").value;if(!id){toast("Scegli il cantiere");return}if(S.ctDirty){toast("Salva prima le modifiche al contratto");return}apriCantiereContratto(id,true)}
});
/* report PDF e invio per email */
function apriReport(ids,canone){window.open("api.php?a=contratti_report&ids="+ids.join(",")+(canone?"&canone=1":""),"_blank","noopener")}
/* pulsanti report (ore / ore + canone / invio) per un contratto: nel contratto e nella pagina dei suoi budget */
const bottoniReport=id=>`<button class="btn" type="button" data-rep="${id}">Report ore</button>${vedeEconReport()?`<button class="btn" type="button" data-rep="${id}" data-repc="1">Report ore + canone</button>`:""}<button class="btn" type="button" data-repxls="${id}">Excel</button><button class="btn" type="button" data-repmail="${id}">Invia report…</button>`;
document.addEventListener("click",e=>{const b=e.target.closest("[data-rep],[data-repmail],[data-repxls]");if(!b)return;
  if(b.dataset.rep)apriReport([+b.dataset.rep],!!b.dataset.repc);else if(b.dataset.repxls)excelContratti([+b.dataset.repxls]);else apriInvioReport([+b.dataset.repmail])});
/* Excel di ore e canoni dei contratti: un foglio per canoni, budget e assunzioni, con totali (formule) e resa oraria = canone ÷ ore medie del mese */
const ORE_MESE_28=365.25/12/28;
function excelContratti(ids){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const eco=vedeEconReport(),oggi=oggiIso(),cli=id=>(S.clienti.get(id)||{}).ragione_sociale||"";
  const ctr=id=>(S.ctL||[]).find(c=>c.id===id)||(S.contrattiBrevi||[]).find(c=>c.id===id)||(S.ct&&S.ct.id===id?S.ct:null)||{};
  const KC=[],KB=[],KA=[];
  for(const id of ids){const c=ctr(id);let K=[...S.canoni.values()].filter(k=>k.contrattoId===id);
    const att=K.filter(k=>!k.fine||k.fine>=oggi);if(att.length)K=att;   // come il PDF: solo i canoni in corso, se ce ne sono
    K.sort((a,b)=>String((S.cantieri.get(a.cantiereId)||{}).cantiere).localeCompare(String((S.cantieri.get(b.cantiereId)||{}).cantiere),"it")||String(a.inizio).localeCompare(String(b.inizio)));
    for(const cn of K){const cant=(S.cantieri.get(cn.cantiereId)||{}).cantiere||"",base=[c.protocollo||"",cli(c.clienteId),c.clienteFatt||cli(c.clienteId),cant,cn.descrizione||"Canone"];
      const B=budgetDi(cn.id);let oreC=0,oreAC=0,nd=new Set();
      B.forEach((b,j)=>{const o=sum(normOre(b.ore)),A=[...S.assunzioni.values()].filter(a=>(a.budgetId===b.id||(a.sommati||[]).includes(b.id))&&(!a.fine||a.fine>=oggi));
        const oa=sum(A.filter(a=>a.budgetId===b.id).map(a=>sum(normOre(a.ore))));oreC+=o;oreAC+=oa;A.forEach(a=>nd.add(a.id));
        KB.push([...base,b.descrizione||(B.length>1?"Budget "+(j+1):"Budget ore"),itDate(b.inizio||cn.inizio),itDate(b.fine||cn.fine),r2(o),...[0,1,2,3].map(w=>r2(sum(normOre(b.ore).slice(w*7,w*7+7)))),A.length,r2(oa)]);
        A.forEach(a=>KA.push([...base,b.descrizione||(B.length>1?"Budget "+(j+1):"Budget ore"),a.dipendente,itDate(a.inizio),itDate(a.fine),a.budgetId===b.id?r2(sum(normOre(a.ore))):0,a.budgetId===b.id?"":"sì (ore contate sul budget principale)"]))});
      KC.push([...base,itDate(cn.inizio),itDate(cn.fine),...(eco?[cn.importo!=null?+cn.importo:null]:[]),r2(oreC),nd.size,r2(oreAC)])}}
  if(!KC.length){toast("Nessun canone nei contratti scelti");return}
  const L=n=>XLSX.utils.encode_col(n);
  // foglio con intestazione, righe, colonne calcolate (formule) e riga dei totali
  function foglio(tit,head,righe,calc,somme){
    const ws=XLSX.utils.aoa_to_sheet([[tit],[],head.concat(calc.map(x=>x[0]))]);const r0=4,n=righe.length,nc=head.length;
    righe.forEach((r,i)=>{const R=r0+i;XLSX.utils.sheet_add_aoa(ws,[r],{origin:`A${R}`});calc.forEach((x,k)=>{ws[L(nc+k)+R]={t:"n",f:x[1](R)}})});
    const T=r0+n,cols=head.length+calc.length;XLSX.utils.sheet_add_aoa(ws,[["TOTALE"]],{origin:`A${T}`});
    for(const [col,f] of somme)ws[col+T]={t:"n",f:f(r0,T-1)};
    ws["!ref"]=`A1:${L(cols-1)}${T}`;ws["!cols"]=Array.from({length:cols},(_,i)=>({wch:i<5?24:14}));ws["!autofilter"]={ref:`A3:${L(cols-1)}${T-1}`};return ws}
  const S2=(c)=>(a,b)=>`SUM(${c}${a}:${c}${b})`;
  // Canoni: A..E base, F dal, G al, [H canone], ore28, dipendenti, ore ass. + calcolate
  const hC=["Contratto","Cliente","Cliente di fatturazione","Cantiere","Canone","Dal","Al",...(eco?["Canone mensile €"]:[]),"Ore budget (28 gg)","Dipendenti","Ore assunzioni (28 gg)"];
  const cO=L(eco?8:7),cH="H",nC=hC.length,cM=L(nC),cR=L(nC+1);
  const calcC=[["Ore budget medie/mese",R=>`ROUND(${cO}${R}*${ORE_MESE_28},2)`],["Differenza ore budget − assunzioni (28 gg)",R=>`${cO}${R}-${L(eco?10:9)}${R}`]];
  if(eco)calcC.push(["Resa oraria €/h (canone ÷ ore medie mese)",R=>`IF(AND(${cH}${R}>0,${cM}${R}>0),ROUND(${cH}${R}/${cM}${R},2),"")`]);
  const sC=[[cO,S2(cO)],[L(eco?9:8),S2(L(eco?9:8))],[L(eco?10:9),S2(L(eco?10:9))],[cM,S2(cM)],[cR,S2(cR)]];
  // resa totale: canoni ÷ ore dei soli canoni con importo
  if(eco){sC.push([cH,S2(cH)]);sC.push([L(nC+2),(a,b)=>`IF(SUMIF(${cH}${a}:${cH}${b},">0",${cM}${a}:${cM}${b})>0,ROUND(SUM(${cH}${a}:${cH}${b})/SUMIF(${cH}${a}:${cH}${b},">0",${cM}${a}:${cM}${b}),2),"")`])}
  const wb=XLSX.utils.book_new();
  XLSX.utils.book_append_sheet(wb,foglio(`Contratti: canoni e ore di budget (stampato il ${itDate(oggi)})`,hC,KC,calcC,sC),"Canoni");
  const hB=["Contratto","Cliente","Cliente di fatturazione","Cantiere","Canone","Budget","Dal","Al","Ore budget (28 gg)","Sett. 1","Sett. 2","Sett. 3","Sett. 4","Dipendenti","Ore assunzioni (28 gg)"];
  XLSX.utils.book_append_sheet(wb,foglio("Budget ore",hB,KB,[["Ore budget medie/mese",R=>`ROUND(I${R}*${ORE_MESE_28},2)`],["Differenza ore (28 gg)",R=>`I${R}-O${R}`]],[..."IJKLMNOPQ"].map(c=>[c,S2(c)])),"Budget");
  const hA=["Contratto","Cliente","Cliente di fatturazione","Cantiere","Canone","Budget","Dipendente","Dal","Al","Ore (28 gg)","Sommato da altro budget"];
  if(KA.length)XLSX.utils.book_append_sheet(wb,foglio("Assunzioni previste",hA,KA,[["Ore medie/mese",R=>`ROUND(J${R}*${ORE_MESE_28},2)`]],[["J",S2("J")],["L",S2("L")]]),"Assunzioni");
  const nota=[["Note"],[],["Ore medie/mese = ore del mese teorico di 28 giorni × 365,25 / 12 / 28 (= × "+String(r2(ORE_MESE_28*1000)/1000).replace(".",",")+")."],...(eco?[["Resa oraria = canone mensile ÷ ore budget medie del mese; nel totale si considerano solo le ore dei canoni con importo."]]:[]),["Sono riportati i canoni in corso (se un contratto non ne ha, tutti i suoi canoni) e le assunzioni non terminate."],["Un dipendente sommato su più budget conta le sue ore solo sul budget principale."]];
  XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(nota),"Note");
  const c1=ctr(ids[0]);XLSX.writeFile(wb,ids.length===1?`Contratto_${String(c1.protocollo||ids[0]).replace("/","-")}_ore${eco?"_canoni":""}.xlsx`:`Contratti_ore${eco?"_canoni":""}_${oggi}.xlsx`);
}
async function apriInvioReport(ids,canone){
  let d=$("repDlg");if(!d){d=document.createElement("dialog");d.id="repDlg";d.className="dlg";document.body.appendChild(d)}
  let sug=[];try{sug=(await api("contratti_report_dest",undefined,"&ids="+ids.join(","))).destinatari}catch(e){}
  const L=(S.ctL||[]).filter(c=>ids.includes(c.id)),uno=L.length===1?L[0]:(S.ct&&ids.length===1?S.ct:null);
  const az=(S.user.aziende.find(a=>a.id===S.user.aziendaId)||{}).nome||"";
  const ogg=uno?`Report contratto ${uno.protocollo} – ${uno.cliente}`:`Report contratti (${ids.length})`;
  const txt=`Buongiorno,\nin allegato il report sintetico ${uno?"del contratto "+uno.protocollo:"dei contratti"} con budget ore e assunzioni previste.\n\nCordiali saluti\n${S.user.nome||S.user.username}\n${az}`;
  d.innerHTML=`<form method="dialog" style="min-width:560px;max-width:720px;display:flex;flex-direction:column;gap:8px"><h2 style="margin:0">Invia il report per email</h2>
    <p class="note" style="margin:0">Allegato: ${ids.length===1?"Report_contratto.pdf":`Report_contratti.pdf (${ids.length} contratti)`}. <a id="repAnt" href="api.php?a=contratti_report&ids=${ids.join(",")}${canone?"&canone=1":""}" target="_blank" rel="noopener">Anteprima</a></p>
    ${vedeEconReport()?`<div class="flchk"><label class="chk" style="flex-direction:row"><input type="radio" name="repTipo" value="0" ${canone?"":"checked"}> Solo ore di budget e assunzioni</label><label class="chk" style="flex-direction:row"><input type="radio" name="repTipo" value="1" ${canone?"checked":""}> Ore + canone (importi)</label></div>`:""}
    ${sug.length?`<div class="flchk">${sug.map((x,i)=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-repsug="${esc(x.email)}"> ${esc(x.nome)} &lt;${esc(x.email)}&gt;</label>`).join("")}</div>`:""}
    <label>A (separati da virgola)<input id="repA" type="text" placeholder="nome@esempio.it"></label>
    <label>Oggetto<input id="repOgg" value="${esc(ogg)}"></label>
    <label>Testo<textarea id="repTxt" rows="7">${esc(txt)}</textarea></label>
    <div class="actions"><button class="btn" value="no" type="submit">Annulla</button><button class="btn primary" type="button" id="repInvia">Invia</button></div></form>`;
  d.onchange=e=>{const t=e.target;if(t.name==="repTipo"){canone=t.value==="1";$("repAnt").href=`api.php?a=contratti_report&ids=${ids.join(",")}${canone?"&canone=1":""}`;return}if(!t.dataset.repsug)return;const v=$("repA").value.split(/[,;\s]+/).filter(Boolean);const s2=new Set(v);t.checked?s2.add(t.dataset.repsug):s2.delete(t.dataset.repsug);$("repA").value=[...s2].join(", ")};
  d.onclick=async e=>{if(e.target.id!=="repInvia")return;const b=e.target;if(!$("repA").value.trim()){toast("Indica almeno un destinatario");return}b.disabled=true;
    try{const r=await api("contratti_report_invia",{ids,canone:canone?1:0,a:$("repA").value,oggetto:$("repOgg").value,testo:$("repTxt").value});toast(`Report inviato a ${r.inviati} ${r.inviati===1?"destinatario":"destinatari"}`);d.close()}catch(err){toast(err.message,8000)}b.disabled=false};
  d.showModal();
}
function ctSporco(){S.ctDirty=true;const l=$("ctDirtyLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
eventiCorpoCtr($("ctOff"),()=>S.ct,"allegatiDoc",ctSporco,()=>renderContratto());
$("ctOff").addEventListener("input",e=>{const c=S.ct;if(!c)return;const t=e.target,map={ct_data:"data",ct_luogo:"luogo",ct_dec:"decorrenza",ct_sca:"scadenza",ct_ogg:"oggetto",ct_an:"appaltatoreNome",ct_fir:"firmatario",ct_app:"appaltatore",ct_com:"committente",ct_note:"note"};
  if(map[t.id]){c[map[t.id]]=t.value;ctSporco()}
  if(t.id==="ct_pre"){c.preavviso=+t.value||0;ctSporco()}
  if(t.id==="ct_mp"){const v=parseImp(t.value);c.maggParziale=t.value.trim()===""||isNaN(v)?null:v;ctSporco()}
  if(t.id==="ct_va"||t.id==="ct_vt"){c[t.id==="ct_va"?"valoreAnnuo":"valoreTotale"]=t.value.trim()===""?null:parseImp(t.value);ctSporco()}});
$("ctOff").addEventListener("change",async e=>{const c=S.ct;if(!c)return;const t=e.target;
  if(t.id==="ct_cf"){c.clienteFattId=+t.value||0;ctSporco()}
  if(t.id==="ct_cli"){c.clienteId=+t.value||0;if(c.clienteFattId===c.clienteId)c.clienteFattId=0;const k=S.clienti.get(c.clienteId);if(k){c.cliente=k.ragione_sociale;c.sedeCliente=sedeDa(k);if(!c.committente.trim())c.committente=committenteDa(k)}ctSporco();renderContratto()}
  if(t.id==="ct_dec"||t.id==="ct_sca")dopoData(t,renderContratto);
  if(t.dataset.agr){const L=c.stampa.map(a=>({id:a.id,gruppo:a.id===+t.dataset.agr?t.value:a.gruppo}));try{await api("contratto_ordina",{id:c.id,allegati:L});c.stampa.find(a=>a.id===+t.dataset.agr).gruppo=t.value;toast("Posizione aggiornata")}catch(err){toast(err.message)}}});
$("ctOff").addEventListener("click",async e=>{
  const b=e.target.closest("button,a");if(!b||!S.ct)return;const c=S.ct;
  if(b.id==="ctBack"){if(S.ctDirty&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;S.ct=null;S.ctDirty=false;apriContratti();return}
  if(b.id==="ctAnnulla"){if(!c.id){S.ct=null;apriContratti();return}apriContratto(c.id);return}
  if(b.id==="ctDaCli"){const k=S.clienti.get(c.clienteId);if(!k){toast("Scegli prima il cliente");return}c.committente=committenteDa(k);$("ct_com").value=c.committente;ctSporco();return}
  if(b.id==="ctVcalc"){const a=anniTra(c.decorrenza,c.scadenza);if(c.valoreAnnuo==null){toast("Indica prima il valore annuo");return}c.valoreTotale=Math.round(c.valoreAnnuo*a*100)/100;$("ct_vt").value=fmtIn(c.valoreTotale);ctSporco();return}
  if(b.id==="ctSalva"){if(!c.clienteId){toast("Scegli il cliente");return}
    if(c.maggParziale!=null&&(c.maggParziale<0||c.maggParziale>100)){toast("Maggiorazione: indica una percentuale tra 0 e 100");return}
    if([c.valoreAnnuo,c.valoreTotale].some(v=>v!=null&&isNaN(v))){toast("Valore non valido");return}
    try{const r=await api("contratto_salva",{...c,allegatiDoc:pulisciAll(c.allegatiDoc)});toast("Contratto salvato");S.ctDirty=false;const ap=(c.allegatiDoc||[]).map(a=>!!a._open);await apriContratto(r.id);(S.ct.allegatiDoc||[]).forEach((a,i)=>a._open=ap[i]);if(ap.some(Boolean))renderContratto()}catch(err){toast(err.message,7000)}return}
  if(b.dataset.ctst){if(S.ctDirty){toast("Salva prima le modifiche");return}const st=b.dataset.ctst;if(st===c.stato)return;
    const nota=prompt(`Stato "${STATI_CTR[st]}": nota ${["disdetto","annullato"].includes(st)?"(obbligatoria: motivo)":"facoltativa"}`,"");if(nota===null)return;
    try{await api("contratto_stato",{id:c.id,stato:st,nota});toast(`Stato: ${STATI_CTR[st]}`);apriContratto(c.id)}catch(err){toast(err.message,7000)}return}
  if(b.id==="ctDel"){if(!(await ask(`Eliminare il contratto ${c.protocollo} con i suoi file? I preventivi collegati restano, scollegati.`,"Elimina")))return;try{await api("contratto_elimina",{id:c.id});S.ct=null;toast("Contratto eliminato");apriContratti()}catch(err){toast(err.message,7000)}return}
  if(b.id==="ctWord"){if(S.ctDirty){toast("Salva prima le modifiche");return}location.href="api.php?a=contratto_word&id="+c.id;return}
  if(b.id==="ctPdf"){if(S.ctDirty){toast("Salva prima le modifiche");return}pdfContrattoUnico(c);return}
  if(b.id==="ctPvAdd"){const pid=+$("ctPvSel").value;if(!pid){toast("Scegli il preventivo");return}try{await api("contratto_collega",{id:c.id,preventivoId:pid});toast("Preventivo collegato");apriContratto(c.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.pvtogli){if(!(await ask("Scollegare il preventivo da questo contratto?","Scollega")))return;try{await api("contratto_collega",{id:c.id,preventivoId:+b.dataset.pvtogli,togli:1});apriContratto(c.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.gopv){e.preventDefault();if(S.ctDirty&&!(await ask("Ci sono modifiche non salvate. Uscire comunque?","Esci")))return;S.ct=null;S.ctDirty=false;S.pv=null;showView("preventivi");apriPreventivo(+b.dataset.gopv);return}
  if(b.dataset.ctup){const f=$("ctF_"+b.dataset.ctup).files;if(!f.length){toast("Scegli prima il file");return}b.disabled=true;try{await caricaFile(b.dataset.ctup,c.id,f);toast("File caricato");apriContratto(c.id)}catch(err){toast(err.message,6000);b.disabled=false}return}
  if(b.dataset.ctadel){if(!(await ask("Eliminare il file?","Elimina")))return;try{await api("allegato_elimina",{id:+b.dataset.ctadel});apriContratto(c.id)}catch(err){toast(err.message,6000)}return}
  if(b.dataset.cord){const L=c.stampa.map(a=>({id:a.id,gruppo:a.gruppo})),i=L.findIndex(a=>a.id===+b.dataset.cord),j=i+(+b.dataset.dir);if(j<0||j>=L.length)return;[L[i],L[j]]=[L[j],L[i]];
    try{await api("contratto_ordina",{id:c.id,allegati:L});apriContratto(c.id)}catch(err){toast(err.message)}return}
});
$("kXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const aoa=[["Numero","Data","Cliente","Oggetto","Decorrenza","Scadenza","Preavviso gg","Valore annuo","Valore complessivo","Stato","Preventivi"]];
  for(const c of ctFiltrati())aoa.push([c.protocollo,itDate(c.data),c.cliente,c.oggetto,itDate(c.decorrenza),itDate(c.scadenza),c.preavviso,c.valoreAnnuo,c.valoreTotale,STATI_CTR[c.stato],c.preventivi]);
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Contratti");XLSX.writeFile(wb,`Contratti_${oggiIso()}.xlsx`);
};
/* ---------- modello del contratto: versioni con decorrenza, per azienda ---------- */
async function apriModelloCtr(id){
  try{const d=await api("modello_contratto",undefined,id?"&id="+id:"&data="+oggiIso());
    S.cmVers=d.versioni;S.cmod={...clone(d.modello),id:d.versione?d.versione.id:0,dal:d.versione?d.versione.dal:oggiIso(),nota:(d.versioni.find(v=>d.versione&&v.id===d.versione.id)||{}).nota||""};S.cmDirty=false}
  catch(err){toast(err.message);return}renderModelloCtr();
}
function renderModelloCtr(){
  const M=S.cmod,m=puoM("contratti"),dis=m?"":"disabled",az=(S.user.aziende||[]).find(a=>a.id===S.user.aziendaId),t=oggiIso();
  const L=(S.cmVers||[]),vig=(L.filter(v=>v.dal<=t).sort((a,b)=>b.dal.localeCompare(a.dal))[0]||L[L.length-1]||{}).id;
  const stato=v=>v.id===vig?`<span class="pvst pvst-accettato">In vigore</span>`:v.dal>t?`<span class="pvst pvst-inviato">Futura</span>`:`<span class="pvst pvst-standby">Superata</span>`;
  $("cmWrap").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Modello del contratto · ${esc(az?az.nome:"")}</h2>${m?`<button class="btn primary" type="button" id="cmNuova">+ Nuova versione</button>`:""}</div>
    <p class="note">Ogni versione vale dalla sua data di decorrenza fino alla successiva. Un nuovo contratto prende i testi della versione in vigore alla sua data; i contratti già fatti non cambiano.</p>
    <table class="simple pmvers"><tr><th>Valida dal</th><th>Stato</th><th>Nota</th><th class="num">Contratti</th><th>Ultima modifica</th><th></th></tr>${L.map(v=>`<tr class="click${v.id===M.id?" sel":""}" data-cmv="${v.id}"><td><b>${esc(dalTxt(v.dal))}</b></td><td>${stato(v)}</td><td>${esc(v.nota)}</td><td class="num">${v.nContratti||""}</td><td class="note">${esc(itDateTime(v.aggiornato))} · ${esc(v.aggiornatoDa)}</td><td>${v.id===M.id?`<span class="note">◀ in modifica</span>`:""}</td></tr>`).join("")}</table></div>
  <div class="card"><h2>${M.id?`Versione valida dal ${esc(dalTxt(M.dal))}`:"Nuova versione (non ancora salvata)"}</h2>
    <div class="frm"><label for="cm_dal">Valida dal<input type="date" id="cm_dal" value="${esc(M.dal||"")}" ${dis}></label><label for="cm_nota">Nota della versione<input id="cm_nota" value="${esc(M.nota||"")}" maxlength="200" ${dis}></label>
    <label for="cm_luogo">Luogo<input id="cm_luogo" value="${esc(M.luogo||"")}" ${dis}></label><label for="cm_ogg">Oggetto proposto<input id="cm_ogg" value="${esc(M.oggetto||"")}" ${dis}></label>
    <label for="cm_an">Appaltatore (ragione sociale)<input id="cm_an" value="${esc(M.appaltatoreNome||"")}" ${dis}></label><label for="cm_fir">Firmatario<input id="cm_fir" value="${esc(M.firmatario||"")}" ${dis}></label>
    <label class="wide" for="cm_app">Dati dell'appaltatore<textarea id="cm_app" rows="3" class="pvtxt" ${dis}>${esc(M.appaltatore||"")}</textarea></label></div></div>
  ${htmlCorpoCtr(M,"allegati",m)}
  ${m?`<div class="sticky-save"><span id="cmLbl" class="${S.cmDirty?"dirty":"note"}">${S.cmDirty?"Modifiche non salvate":"Nessuna modifica"}</span><span class="actions">${M.id?`<button class="btn danger" type="button" id="cmDel">Elimina versione</button>`:""}<button class="btn" type="button" id="cmAnn">Annulla modifiche</button><button class="btn primary" type="button" id="cmSalva">Salva versione</button></span></div>`:""}`;
}
function cmSporco(){S.cmDirty=true;const l=$("cmLbl");if(l){l.textContent="Modifiche non salvate";l.className="dirty"}}
eventiCorpoCtr($("cmWrap"),()=>S.cmod,"allegati",cmSporco,()=>renderModelloCtr());
$("cmWrap").addEventListener("input",e=>{const map={cm_dal:"dal",cm_nota:"nota",cm_luogo:"luogo",cm_ogg:"oggetto",cm_an:"appaltatoreNome",cm_fir:"firmatario",cm_app:"appaltatore"};if(map[e.target.id]&&S.cmod){S.cmod[map[e.target.id]]=e.target.value;cmSporco()}});
$("cmWrap").addEventListener("click",async e=>{
  const tr=e.target.closest("tr[data-cmv]");if(tr){const id=+tr.dataset.cmv;if(id===S.cmod.id)return;if(S.cmDirty&&!(await ask("Ci sono modifiche non salvate. Passare a un'altra versione?","Continua")))return;apriModelloCtr(id);return}
  const b=e.target.closest("button");if(!b)return;
  if(b.id==="cmNuova"){S.cmod={...clone(S.cmod),id:0,dal:piuGiorni(oggiIso(),1),nota:""};S.cmDirty=true;renderModelloCtr();$("cm_dal").focus();toast("Nuova versione: copia dei testi selezionati. Scegli la data di decorrenza, modifica e salva.",6000);return}
  if(b.id==="cmAnn"){apriModelloCtr(S.cmod.id||0);return}
  if(b.id==="cmDel"){if(!(await ask(`Eliminare la versione del modello valida dal ${dalTxt(S.cmod.dal)}?`,"Elimina")))return;try{await api("modello_contratto_elimina",{id:S.cmod.id});apriModelloCtr()}catch(err){toast(err.message)}return}
  if(b.id==="cmSalva"){try{const r=await api("modello_contratto_salva",{...S.cmod,allegati:pulisciAll(S.cmod.allegati)});S.cmDirty=false;toast("Versione del modello salvata");apriModelloCtr(r.id)}catch(err){toast(err.message,7000)}}
});
/* ---------- PDF del contratto: stessa impaginazione del Word (Times 12, logo, numero di pagina) ---------- */
function segnapostoCtr(c){
  const it=d=>d?itDate(d):"…",eu=v=>v==null?"€ …":"€ "+nf.format(v).replace(/,00$/,"");
  return {"{{appaltatore}}":c.appaltatore,"{{committente}}":c.committente,"{{azienda}}":c.appaltatoreNome,"{{cliente}}":c.cliente||"","{{sede_cliente}}":c.sedeCliente||"…","{{oggetto}}":c.oggetto,
    "{{decorrenza}}":it(c.decorrenza),"{{scadenza}}":it(c.scadenza),"{{preavviso}}":String(c.preavviso),"{{valore_annuo}}":eu(c.valoreAnnuo),"{{valore_totale}}":eu(c.valoreTotale),
    "{{luogo}}":c.luogo,"{{data}}":it(c.data),"{{numero}}":c.protocollo,"{{firmatario}}":c.firmatario};
}
async function scrittorePdf(doc){
  const {StandardFonts,rgb}=PDFLib;const F=await doc.embedFont(StandardFonts.TimesRoman),FB=await doc.embedFont(StandardFonts.TimesRomanBold),FI=await doc.embedFont(StandardFonts.TimesRomanItalic);
  let logo=null;try{logo=await doc.embedJpg(await (await fetch("assets/logo_documenti.jpg")).arrayBuffer())}catch(_){}
  const W=612,H=792,ML=71,larg=W-2*ML,MB=72;let pg=null,y=0,n=0;
  const W_={};
  W_.nuova=()=>{pg=doc.addPage([W,H]);n++;if(logo){const lw=98,lh=lw*logo.height/logo.width;pg.drawImage(logo,{x:(W-lw)/2,y:H-36-lh,width:lw,height:lh})}
    const s=String(n);pg.drawText(s,{x:W-ML-F.widthOfTextAtSize(s,10),y:40,size:10,font:F});y=H-110};
  const spazio=h=>{if(!pg||y-h<MB)W_.nuova()};
  W_.par=(t,o={})=>{const sz=o.size||12,lh=sz*1.5,x0=ML+(o.indent||0),wmax=larg-(o.indent||0),base=o.bold?FB:o.ital?FI:F;
    const pezzi=[];String(t).split(/(\*\*.+?\*\*)/).forEach(z=>{if(!z)return;const b=/^\*\*.+\*\*$/.test(z);(b?z.slice(2,-2):z).split(/(\s+)/).forEach(w=>{if(w)pezzi.push({w:pdfTxt(w),f:b?FB:base})})});
    const righe=[[]];let lw=0;for(const p of pezzi){const ww=p.f.widthOfTextAtSize(p.w,sz);if(lw+ww>wmax&&lw>0&&p.w.trim()){righe.push([]);lw=0}if(!righe[righe.length-1].length&&!p.w.trim())continue;righe[righe.length-1].push({...p,ww});lw+=ww}
    righe.forEach((r,ri)=>{spazio(lh);const tw=sum(r.map(p=>p.ww));let x=o.center?(W-tw)/2:x0;
      // giustificato: allarga gli spazi tranne che nell'ultima riga del paragrafo
      const sp=r.filter(p=>!p.w.trim()).length,extra=!o.center&&ri<righe.length-1&&sp?(wmax-tw)/sp:0;
      for(const p of r){if(p.w.trim())pg.drawText(p.w,{x,y:y-sz,size:sz,font:p.f,color:rgb(0,0,0)});x+=p.ww+(!p.w.trim()?extra:0)}y-=lh});
    y-=o.after??0};
  W_.testo=t=>{let lett=0;String(t||"").split(/\r?\n/).forEach(r=>{if(!r.trim())return;let m;
    if((m=r.match(/^\s*[-•]\s+(.*)$/))){spazio(18);pg.drawText("•",{x:ML+12,y:y-12,size:12,font:F});W_.par(m[1],{indent:28})}
    else if((m=r.match(/^\s*\+\s+(.*)$/))){spazio(18);const L=String.fromCharCode(65+lett++)+".";pg.drawText(L,{x:ML+14,y:y-12,size:12,font:F});W_.par(m[1],{indent:36})}
    else if((m=r.match(/^\s*::\s*(.*)$/)))W_.par(m[1],{center:true});
    else W_.par(r)})};
  W_.titolo=(t,o={})=>{spazio(60);W_.par(t,{bold:true,center:!!o.center,size:o.size||12,after:4});y-=2};
  W_.tabella=(intest,righe)=>{const cw=[260,200],tw=sum(cw),x0=(W-tw)/2,sz=11,pad=5;
    const riga=(celle,b)=>{const f=b?FB:F,linee=celle.map((c,i)=>{const out=[];let cur="";for(const w of pdfTxt(c).split(/\s+/)){const t=cur?cur+" "+w:w;if(f.widthOfTextAtSize(t,sz)>cw[i]-2*pad&&cur){out.push(cur);cur=w}else cur=t}out.push(cur);return out});
      const h=Math.max(...linee.map(l=>l.length))*sz*1.3+2*pad;spazio(h);let x=x0;
      linee.forEach((l,i)=>{pg.drawRectangle({x,y:y-h,width:cw[i],height:h,borderColor:rgb(0,0,0),borderWidth:.6});l.forEach((t,k)=>pg.drawText(t,{x:x+pad,y:y-pad-sz-k*sz*1.3+1,size:sz,font:f}));x+=cw[i]});y-=h};
    riga(intest,true);righe.forEach(r=>riga(r,false));y-=12};
  W_.firme=(c,sp)=>{spazio(110);y-=10;W_.par(sp("{{luogo}}, {{data}}"),{after:10});const y0=y;
    pg.drawText("IL COMMITTENTE",{x:ML,y:y-12,size:12,font:F});
    [["L'APPALTATORE",F],[pdfTxt(c.appaltatoreNome),FB],[pdfTxt(c.firmatario),F]].forEach(([t,f],i)=>pg.drawText(t,{x:ML+larg/2+10,y:y0-12-i*18,size:12,font:f}));y=y0-3*18-14};
  W_.sezioni=(L,sp,fmt)=>{let k=0;for(const s of L||[]){if(s.titolo)W_.titolo((s.nonum?"":fmt(++k))+sp(s.titolo),{center:!!s.nonum});W_.testo(sp(s.testo||""));
    if(s.tipo==="tariffe")W_.tabella((s.intest||["Voce","Importo"]).map(sp),(s.righe||[]).map(r=>[sp(r.voce||""),sp(r.importo||"")]));
    if(s.tipo==="offerta")W_.tabella(["Soluzione","Valore economico"],(s.righe||[]).map(r=>[sp(r.soluzione||""),`€ ${r.importo!=null?nf.format(r.importo).replace(/,00$/,""):""} ${r.nota||""}`.trim()]));
    if(s.dopo)W_.testo(sp(s.dopo));y-=4}};
  W_.fine=()=>{pg=null};   // la prossima scrittura apre una pagina nuova
  return W_;
}
async function pdfContrattoUnico(c){
  const btn=$("ctPdf");btn.disabled=true;btn.textContent="Preparazione PDF…";
  try{
    await caricaPdfLib();const {PDFDocument}=PDFLib;const saltati=[];
    const map=segnapostoCtr(c),sp=t=>String(t||"").replace(/\{\{[a-z_]+\}\}/g,k=>map[k]??k);
    const accoda=async(out,a)=>{try{const buf=await (await fetch(urlAll(a.id),{credentials:"same-origin"})).arrayBuffer();
      if(/pdf/.test(a.mime)){const src=await PDFDocument.load(buf,{ignoreEncryption:true});(await out.copyPages(src,src.getPageIndices())).forEach(p=>out.addPage(p))}
      else{const img=/png/.test(a.mime)?await out.embedPng(buf):await out.embedJpg(buf),W=595,H=842,s=Math.min((W-60)/img.width,(H-60)/img.height,1),p=out.addPage([W,H]);p.drawImage(img,{x:(W-img.width*s)/2,y:(H-img.height*s)/2,width:img.width*s,height:img.height*s})}}
      catch(_){saltati.push(a.nome)}};
    let out;
    if(c.pdfContratto.length){out=await PDFDocument.load(await (await fetch(urlAll(c.pdfContratto[0].id),{credentials:"same-origin"})).arrayBuffer(),{ignoreEncryption:true});for(const a of c.stampa)await accoda(out,a)}
    else{
      out=await PDFDocument.create();const W=await scrittorePdf(out);
      W.titolo(c.titolo,{center:true,size:13});W.testo(sp(c.intestazione));W.sezioni(c.sezioni,sp,n=>`ART. ${n} – `);W.firme(c,sp);
      if(String(c.clausole||"").trim()){W.par(sp(c.clausole),{ital:true});W.firme(c,sp)}
      for(const a of c.allegatiDoc||[]){W.fine();W.titolo(`ALLEGATO ${a.lettera}${a.titolo?" – "+sp(a.titolo):""}`,{center:true,size:13});if(a.intro)W.par(sp(a.intro),{center:true,ital:true,after:8});
        W.sezioni(a.sezioni,sp,n=>`${n}. `);if(a.firme!==0)W.firme(c,sp);
        for(const f of c.stampa.filter(f=>f.gruppo===a.lettera))await accoda(out,f);W.fine()}
      for(const f of c.stampa.filter(f=>!f.gruppo||!(c.allegatiDoc||[]).some(a=>a.lettera===f.gruppo)))await accoda(out,f);
    }
    out.setTitle(`Contratto ${c.protocollo} - ${c.cliente}`);out.setProducer("IgsaFacility");
    const blob=new Blob([await out.save()],{type:"application/pdf"}),url=URL.createObjectURL(blob),a=document.createElement("a");
    a.href=url;a.download=`Contratto_${c.protocollo.replace("/","-")}_${String(c.cliente).replace(/[^A-Za-z0-9]+/g,"_").slice(0,40)}.pdf`;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
    toast(saltati.length?`PDF creato, ma questi file non sono leggibili e sono stati saltati: ${saltati.join(", ")}`:"PDF creato",saltati.length?9000:3000);
  }catch(err){toast(err.message,7000)}
  btn.disabled=false;btn.textContent="PDF unico (contratto + allegati)";
}

$("qWrap").addEventListener("click",e=>{const a=e.target.closest("[data-qgopv]");if(!a)return;e.preventDefault();S.qDet=null;S.pv=null;showView("preventivi");apriPreventivo(+a.dataset.qgopv)});

/* ================= Gestione documentale =================
   Elenco unico di tutti i documenti (caricati qui o nelle schede di clienti, richieste, rapportini, preventivi, contratti, segnalazioni),
   con colonne per gli oggetti collegati, categoria/sottocategoria, data e scadenza; ogni campo è filtrabile. */
const DOC_OGG=[["cliente","Cliente"],["cantiere","Cantiere"],["destinazione","Destinazione"],["contratto","Contratto"],["preventivo","Preventivo"],["richiesta","Richiesta extra"],["rapportino","Rapportino"],["segnalazione","Segnalazione"],["dipendente","Dipendente"]];
const docOgg=()=>(S.dc&&S.dc.tipiOggetto)||DOC_OGG;   // oggetti collegabili della divisione (Facility o Strade)
let dcSort={k:"caricato",dir:-1},dcColNascoste=new Set();
try{dcColNascoste=new Set(JSON.parse(localStorage.getItem("dcColNascoste")||"[]"))}catch(_){}
async function apriDocumenti(){
  try{const d=await api("documenti");S.dc=d;S.dcLab={};for(const [k,L] of Object.entries(d.oggetti))S.dcLab[k]=new Map(L)}catch(err){toast(err.message);return}
  const m=puoM("documenti");$("dcNuovo").hidden=!m;$("dcCatBtn").hidden=!m;
  dcFiltriOpzioni();renderGestDoc();
}
const dcCat=id=>(S.dc.categorie||[]).find(c=>c.id===id);
function dcCatNomi(d){const c=dcCat(d.categoriaId);if(!c)return {cat:"",sub:"",catId:0};if(c.padreId){const p=dcCat(c.padreId);return {cat:p?p.nome:"",sub:c.nome,catId:c.padreId}}return {cat:c.nome,sub:"",catId:c.id}}
const dcScaduto=d=>d.scadenza&&d.scadenza<oggiIso(),dcInScad=d=>d.scadenza&&d.scadenza>=oggiIso()&&d.scadenza<=piuGiorni(oggiIso(),30);
function dcFiltriOpzioni(){
  const D=S.dc.documenti,keep=(sel,opts,ph)=>{const cur=sel.value;sel.innerHTML=`<option value="">${ph}</option>`+opts.map(([v,l])=>`<option value="${esc(v)}">${esc(l)}</option>`).join("");sel.value=opts.some(o=>String(o[0])===cur)?cur:""};
  const cats=S.dc.categorie.filter(c=>!c.padreId);keep($("dcCat"),cats.map(c=>[c.id,c.nome]),"Tutte");
  const fc=+$("dcCat").value;keep($("dcSub"),S.dc.categorie.filter(c=>c.padreId&&(!fc||c.padreId===fc)).map(c=>[c.id,(fc?"":(dcCat(c.padreId)||{}).nome+" › ")+c.nome]),"Tutte");
  keep($("dcOri"),[...new Set(D.map(d=>d.origine))].sort().map(o=>[o,o]),"Tutte");
  // filtri per oggetto: solo gli oggetti che hanno documenti
  const box=$("dcOggFil"),prev={};box.querySelectorAll("select[data-dog]").forEach(s=>prev[s.dataset.dog]=s.value);
  box.innerHTML=docOgg().map(([k,l])=>{const ids=[...new Set(D.flatMap(d=>d.rel[k]||[]))];if(!ids.length)return "";
    const o=ids.map(i=>[i,S.dcLab[k].get(i)||"#"+i]).sort((a,b)=>String(a[1]).localeCompare(String(b[1]),"it"));
    return `<label>${l}<select data-dog="${k}"><option value="">Tutti</option>${o.map(([v,t])=>`<option value="${v}" ${String(v)===prev[k]?"selected":""}>${esc(t)}</option>`).join("")}</select></label>`}).join("")||`<span class="note">Nessun documento collegato a oggetti.</span>`;
  dcAltriLbl();
}
function dcAltriLbl(){const n=[...$("dcOggFil").querySelectorAll("select[data-dog]")].filter(s=>s.value).length;$("dcAltri").textContent=`Filtri per collegamento${n?` (${n})`:""} ${$("dcAltriBox").hidden?"▾":"▴"}`;$("dcAltri").classList.toggle("on",!!n)}
function dcFiltrati(){
  const q=$("dcTxt").value.trim().toLowerCase(),fc=+$("dcCat").value,fs=+$("dcSub").value,fo=$("dcOri").value,fz=$("dcScad").value;
  const og=[...$("dcOggFil").querySelectorAll("select[data-dog]")].filter(s=>s.value).map(s=>[s.dataset.dog,+s.value]);
  const L=S.dc.documenti.filter(d=>{const c=dcCatNomi(d);
    if(fc&&c.catId!==fc)return false;if(fs&&d.categoriaId!==fs)return false;if(fo&&d.origine!==fo)return false;
    if(fz==="scaduti"&&!dcScaduto(d))return false;if(fz==="30"&&!dcInScad(d))return false;if(fz==="con"&&!d.scadenza)return false;if(fz==="senza"&&d.scadenza)return false;
    for(const [k,v] of og)if(!(d.rel[k]||[]).includes(v))return false;
    if(q){const t=[d.nome,d.descrizione,d.origine,c.cat,c.sub,...docOgg().flatMap(([k])=>(d.rel[k]||[]).map(i=>S.dcLab[k].get(i)||""))].join(" ").toLowerCase();if(!t.includes(q))return false}
    return true});
  const key=d=>{const c=dcCatNomi(d);return {nome:d.nome.toLowerCase(),categoria:(c.cat+" "+c.sub).toLowerCase(),dataDoc:d.dataDoc||"",scadenza:d.scadenza||"9999",origine:d.origine,caricato:d.caricato}[dcSort.k]};
  return L.sort((a,b)=>{const x=key(a),y=key(b);return (x<y?-1:x>y?1:0)*dcSort.dir||b.id-a.id});
}
function renderGestDoc(){
  const L=dcFiltrati(),T=S.dc.documenti,m=puoM("documenti");
  const colAtt=docOgg().filter(([k])=>!dcColNascoste.has(k)&&T.some(d=>(d.rel[k]||[]).length));
  $("dcColBox").innerHTML=`Colonne: `+docOgg().map(([k,l])=>`<label class="chk" style="display:inline-flex;flex-direction:row;margin-right:12px"><input type="checkbox" data-dcol="${k}" ${dcColNascoste.has(k)?"":"checked"} data-libero="1"> ${l}</label>`).join("");
  const th=(k,l)=>`<th class="sortable" data-dsort="${k}">${l}${dcSort.k===k?(dcSort.dir>0?" ▲":" ▼"):""}</th>`;
  const cella=(d,k)=>(d.rel[k]||[]).map(i=>`<span class="dcrel${(d.propri[k]||[]).includes(i)?"":" der"}" title="${(d.propri[k]||[]).includes(i)?"collegamento":"ricavato dall'origine del documento"}">${esc(S.dcLab[k].get(i)||"")}</span>`).join("");
  $("dcWrap").innerHTML=`<div class="tiles4"><div class="tile"><small>Documenti</small><b>${L.length}${L.length!==T.length?` <span class="note">di ${T.length}</span>`:""}</b></div>
    <div class="tile ${T.some(dcScaduto)?"bad":"good"}"><small>Scaduti</small><b>${T.filter(dcScaduto).length}</b></div>
    <div class="tile ${T.some(dcInScad)?"bad":""}"><small>In scadenza entro 30 giorni</small><b>${T.filter(dcInScad).length}</b></div>
    <div class="tile"><small>Senza categoria impostata</small><b>${T.filter(d=>!d.categoriaImpostata).length}</b></div></div>
   <div class="cardwide"><table class="list dctab"><thead><tr>${th("nome","Documento")}${th("categoria","Categoria")}${th("dataDoc","Data")}${th("scadenza","Scadenza")}${th("origine","Origine")}${colAtt.map(([,l])=>`<th>${l}</th>`).join("")}${th("caricato","Caricato")}<th></th></tr></thead><tbody>
   ${L.length?L.slice(0,1000).map(d=>{const c=dcCatNomi(d);return `<tr class="${dcScaduto(d)?"dcscad":dcInScad(d)?"dcinscad":""}"><td class="dn"><a href="${urlAll(d.id)}" target="_blank" rel="noopener"><b>${esc(d.nome)}</b></a>${d.descrizione?`<span class="note" style="display:block">${esc(d.descrizione)}</span>`:""}</td>
     <td>${esc(c.cat)}${c.sub?`<span class="note" style="display:block">› ${esc(c.sub)}</span>`:""}${d.categoriaImpostata?"":`<span class="note" style="display:block;font-style:italic">(automatica)</span>`}</td>
     <td>${esc(itDate(d.dataDoc))}</td><td class="${dcScaduto(d)?"over":""}">${esc(itDate(d.scadenza))}${dcScaduto(d)?" · scaduto":dcInScad(d)?" · in scadenza":""}</td>
     <td>${d.apri?`<a href="#" data-dapri="${esc(d.apri[0])}|${d.apri[1]}" title="Apri la scheda di origine">${esc(d.origine)} ↗</a>`:esc(d.origine)}</td>
     ${colAtt.map(([k])=>`<td>${cella(d,k)}</td>`).join("")}<td class="note">${esc(itDate(String(d.caricato).slice(0,10)))}<span style="display:block">${esc(d.caricatoDa)}</span></td>
     <td style="white-space:nowrap">${m?`<button class="btn small" type="button" data-dmod="${d.id}" title="Categoria, date e collegamenti">Modifica</button>${d.tipo==="documento"?` <button class="btn small danger" type="button" data-ddel="${d.id}">Elimina</button>`:""}`:""}</td></tr>`}).join("")
     :`<tr><td colspan="${7+colAtt.length}" class="empty">Nessun documento con i filtri scelti.</td></tr>`}</tbody></table></div>${L.length>1000?`<p class="note">Mostrati i primi 1000: restringi i filtri.</p>`:""}`;
}
["dcCat","dcSub","dcOri","dcScad"].forEach(id=>$(id).addEventListener("change",()=>{if(id==="dcCat")dcFiltriOpzioni();renderGestDoc()}));
$("dcTxt").addEventListener("input",renderGestDoc);
$("dcOggFil").addEventListener("change",()=>{dcAltriLbl();renderGestDoc()});
$("dcAltri").onclick=()=>{$("dcAltriBox").hidden=!$("dcAltriBox").hidden;dcAltriLbl()};
$("dcColBtn").onclick=()=>{$("dcColBox").hidden=!$("dcColBox").hidden};
$("dcColBox").addEventListener("change",e=>{const k=e.target.dataset.dcol;if(!k)return;e.target.checked?dcColNascoste.delete(k):dcColNascoste.add(k);try{localStorage.setItem("dcColNascoste",JSON.stringify([...dcColNascoste]))}catch(_){}renderGestDoc()});
$("dcAzzera").onclick=()=>{["dcTxt","dcCat","dcSub","dcOri","dcScad"].forEach(id=>$(id).value="");$("dcOggFil").querySelectorAll("select").forEach(s=>s.value="");dcFiltriOpzioni();renderGestDoc()};
$("dcWrap").addEventListener("click",async e=>{
  const h=e.target.closest("[data-dsort]");if(h){const k=h.dataset.dsort;dcSort=dcSort.k===k?{k,dir:-dcSort.dir}:{k,dir:k==="caricato"?-1:1};renderGestDoc();return}
  const a=e.target.closest("[data-dapri]");if(a){e.preventDefault();const [t,id]=a.dataset.dapri.split("|");apriOrigineDoc(t,+id);return}
  const b=e.target.closest("button");if(!b)return;
  if(b.dataset.dmod)apriDocDlg(S.dc.documenti.find(d=>d.id===+b.dataset.dmod));
  if(b.dataset.ddel){const d=S.dc.documenti.find(x=>x.id===+b.dataset.ddel);if(!(await ask(`Eliminare il documento "${d.nome}"?`,"Elimina")))return;try{await api("doc_elimina",{id:d.id});toast("Documento eliminato");apriDocumenti()}catch(err){toast(err.message,7000)}}
});
async function apriOrigineDoc(t,id){
  try{
    if(t==="preventivo"){S.pv=null;showView("preventivi");apriPreventivo(id)}
    else if(t==="contratto"){S.ct=null;showView("contratti");apriContratto(id)}
    else if(t==="segnalazione"){S.sg=null;showView("segnalazioni");apriSegnalazione(id)}
    else if(t==="cliente"){showView("clienti");openCliente(id)}
    else if(t==="richiesta"){const d=await api("richieste");S.richieste=d.richieste;const n=S.richieste.find(x=>x.id===id);if(!n){toast("Richiesta non visibile");return}S.qDet=clone(n);S.rend=null;showView("richieste")}
    else if(t==="rapportino"){showView("rapportini");toast(`Cerca il rapportino ${id} nell'elenco`,5000)}
    else if(t==="str_cantiere"){S.stApri={k:"cant",id};showView("strcantieri")}
    else if(t==="str_dipendente"){window.open(`#strdip/${id}`,"_blank")}
    else if(t==="str_dipdoc"){const [d,tp]=String(id).split("/");window.open(`#strdip/${d}/${tp}`,"_blank")}
    else if(["str_aq","str_att","str_odl"].includes(t)){S.stApri={k:"nodo",key:`${t.slice(4)}:${id}`};S.stF={...S.stF,ctTipo:t.slice(4)};showView("strcontratti")}
    else if(t==="fornitore"){S.fnApri=id;showView("fornitori")}
    else if(t==="articolo"){S.arApri=id;showView("articoli")}
    else if(t==="rda"){S.rdaApri=id;S.rdaDett=null;showView("rda")}
  }catch(err){toast(err.message)}
}
/* finestra di caricamento / modifica: categoria, descrizione, date, collegamenti */
function apriDocDlg(d){
  const nuovo=!d,D=d||{categoriaId:0,descrizione:"",dataDoc:oggiIso(),scadenza:"",propri:{},rel:{}};
  S.dcEd={id:d?d.id:0,link:Object.fromEntries(docOgg().map(([k])=>[k,[...((D.propri||{})[k]||[])]]))};
  const optCat=S.dc.categorie.filter(c=>!c.padreId&&(c.ambito||"archivio")==="archivio"&&(c.attivo||c.id===D.categoriaId)).map(c=>`<optgroup label="${esc(c.nome)}"><option value="${c.id}" ${c.id===(d&&d.categoriaImpostata?D.categoriaId:0)?"selected":""}>${esc(c.nome)} (generica)</option>${S.dc.categorie.filter(s=>s.padreId===c.id&&(s.attivo||s.id===D.categoriaId)).map(s=>`<option value="${s.id}" ${s.id===(d&&d.categoriaImpostata?D.categoriaId:0)?"selected":""}>${esc(s.nome)}</option>`).join("")}</optgroup>`).join("");
  const der=d?docOgg().filter(([k])=>(d.rel[k]||[]).some(i=>!(d.propri[k]||[]).includes(i))).map(([k,l])=>`${l}: ${(d.rel[k]||[]).filter(i=>!(d.propri[k]||[]).includes(i)).map(i=>esc(S.dcLab[k].get(i)||"")).join(", ")}`).join(" · "):"";
  $("docForm").innerHTML=`<h2 style="margin:0;grid-column:1/-1">${nuovo?"Carica documenti":esc(d.nome)}</h2>
    ${nuovo?`<label class="wide" style="grid-column:1/-1" for="dd_file">File (anche più di uno, avranno gli stessi dati)<input type="file" id="dd_file" multiple></label>`:`<p class="note" style="grid-column:1/-1;margin:0">Origine: ${esc(d.origine)}${d.categoriaImpostata?"":" · categoria attuale automatica: "+esc(dcCatNomi(d).cat+(dcCatNomi(d).sub?" › "+dcCatNomi(d).sub:""))}</p>`}
    <label for="dd_cat">Categoria<select id="dd_cat" data-nosearch="1"><option value="0">${nuovo?"— scegli —":"automatica (dall'origine)"}</option>${optCat}</select></label>
    <label for="dd_desc">Descrizione<input id="dd_desc" maxlength="255" value="${esc(D.descrizione||"")}"></label>
    <label for="dd_data">Data del documento<input type="date" id="dd_data" value="${esc(D.dataDoc||"")}"></label>
    <label for="dd_scad">Scadenza / validità fino al<input type="date" id="dd_scad" value="${esc(D.scadenza||"")}"></label>
    <div style="grid-column:1/-1"><b>Collegamenti</b> <span class="note">· il documento compare filtrando per uno qualsiasi di questi oggetti</span>${der?`<p class="note" style="margin:4px 0">Già collegato dall'origine: ${der}</p>`:""}
      <div class="dclinks">${docOgg().map(([k,l])=>`<div class="dclink" data-dlk="${k}"><span class="dll">${l}</span><span class="dlchips"></span><select data-dladd="${k}" aria-label="Aggiungi ${l}"><option value="">+ aggiungi…</option>${(S.dc.oggetti[k]||[]).map(([i,n])=>`<option value="${i}">${esc(n)}</option>`).join("")}</select></div>`).join("")}</div></div>
    <div class="actions" style="grid-column:1/-1;justify-content:flex-end"><button class="btn" type="button" id="ddNo">Annulla</button><button class="btn primary" type="submit" id="ddOk">${nuovo?"Carica":"Salva"}</button></div>`;
  dcChips();$("docDlg").showModal();
}
function dcChips(){document.querySelectorAll("#docForm .dclink").forEach(div=>{const k=div.dataset.dlk;div.querySelector(".dlchips").innerHTML=S.dcEd.link[k].map(i=>`<span class="dcrel">${esc(S.dcLab[k].get(i)||"#"+i)} <button type="button" class="lnk" data-dlrm="${k}|${i}" aria-label="Togli">✕</button></span>`).join("")})}
$("docForm").addEventListener("change",e=>{const k=e.target.dataset.dladd;if(!k||!e.target.value)return;const v=+e.target.value;if(!S.dcEd.link[k].includes(v))S.dcEd.link[k].push(v);e.target.value="";dcChips()});
$("docForm").addEventListener("click",e=>{const b=e.target.closest("button");if(!b)return;if(b.id==="ddNo"){$("docDlg").close();return}
  if(b.dataset.dlrm){const [k,i]=b.dataset.dlrm.split("|");S.dcEd.link[k]=S.dcEd.link[k].filter(x=>x!==+i);dcChips()}});
$("docForm").addEventListener("submit",async e=>{e.preventDefault();const E=S.dcEd,b=$("ddOk");
  const meta={categoriaId:+$("dd_cat").value||0,descrizione:$("dd_desc").value.trim(),dataDoc:$("dd_data").value,scadenza:$("dd_scad").value};
  if(meta.scadenza&&meta.dataDoc&&meta.scadenza<meta.dataDoc){toast("La scadenza è precedente alla data del documento");return}
  b.disabled=true;
  try{
    if(E.id)await api("doc_salva",{id:E.id,...meta,link:E.link});
    else{const f=$("dd_file").files;if(!f.length){toast("Scegli i file da caricare");b.disabled=false;return}if(!meta.categoriaId){toast("Scegli la categoria");b.disabled=false;return}
      await caricaFile("documento",0,f,null,{...meta,link:JSON.stringify(E.link)})}
    $("docDlg").close();toast(E.id?"Documento aggiornato":"Documenti caricati");apriDocumenti();
  }catch(err){toast(err.message,7000)}
  b.disabled=false});
$("dcNuovo").onclick=()=>apriDocDlg(null);
/* categorie a due livelli */
$("dcCatBtn").onclick=()=>showView("doccategorie");
document.addEventListener("click",e=>{const b=e.target.closest("[data-view-go]");if(b)showView(b.dataset.viewGo)});
/* sezione "Categorie dei documenti": categorie e sottocategorie della divisione; per Facility comprende i tipi dei documenti dei clienti e degli allegati delle richieste extra */
async function apriDocCategorie(){
  try{const d=await api("documenti");S.dc=d;S.dcLab={};for(const [k,L] of Object.entries(d.oggetti))S.dcLab[k]=new Map(L)}catch(err){toast(err.message);return}
  S.dcCatEd=S.dc.categorie.filter(c=>!c.padreId).map(c=>({...c,figli:S.dc.categorie.filter(s=>s.padreId===c.id).map(s=>({...s}))}));
  // prima le categorie dell'archivio, poi documenti dei clienti e allegati delle richieste
  S.dcCatEd.sort((a,b)=>((a.ambito||"archivio")==="archivio"?0:1)-((b.ambito||"archivio")==="archivio"?0:1));dcCatRender();
}
const AMB_CAT={cliente:"Tipi dei documenti nell'anagrafica dei clienti",richiesta:"Tipi degli allegati delle richieste extra e dei rapportini"};
function dcCatRender(){const m=puoM("documenti"),dis=m?"":"disabled";$("dcCatForm").innerHTML=`<div class="rowflex"><h2 style="margin:0">Categorie dei documenti</h2><button class="btn" type="button" data-view-go="documenti">← Documenti</button></div><p class="note" style="margin:0">Categorie e sottocategorie di tutti i documenti: archivio, documenti dei clienti, allegati delle richieste extra. Togli la spunta per non proporre più una voce: resta sui documenti già classificati.</p>
  <div class="dccats">${S.dcCatEd.map((c,i)=>{const amb=c.ambito||"archivio";return `<div class="dccat${amb!=="archivio"?" dcspec":""}"><div class="rowflex"><input class="tbin" data-dcn="${i}" value="${esc(c.nome)}" aria-label="Categoria" ${dis}>${amb!=="archivio"?`<span class="pill">${esc(AMB_CAT[amb])}</span>`:""}<label class="chk" style="flex-direction:row"><input type="checkbox" data-dca="${i}" ${c.attivo?"checked":""} data-libero="1" ${dis}> attiva</label></div>
    <div class="dcsubs">${c.figli.map((f,j)=>`<div class="rowflex"><span class="note">›</span><input class="tbin" data-dsn="${i}|${j}" value="${esc(f.nome)}" aria-label="Sottocategoria" ${dis}>${amb==="richiesta"?`<label class="chk" style="flex-direction:row" title="Mostrati all'amministrazione nel rapportino da fatturare"><input type="checkbox" data-dsf="${i}|${j}" ${f.inFatturazione?"checked":""} data-libero="1" ${dis}> in fatturazione</label>`:amb==="cliente"?`<label class="chk" style="flex-direction:row" title="Il documento chiede data inizio, fine, rinnovo e ISTAT"><input type="checkbox" data-dsc="${i}|${j}" ${f.campiContratto?"checked":""} data-libero="1" ${dis}> dati contratto</label>`:""}<label class="chk" style="flex-direction:row"><input type="checkbox" data-dsa="${i}|${j}" ${f.attivo?"checked":""} data-libero="1" ${dis}> attiva</label></div>`).join("")}
    ${m?`<button class="btn small" type="button" data-dsadd="${i}">+ sottocategoria</button>`:""}</div></div>`}).join("")}</div>
  ${m?`<div class="actions" style="justify-content:space-between"><button class="btn" type="button" id="dcCatAdd">+ Categoria</button><span class="actions"><button class="btn" type="button" id="dcCatNo">Annulla modifiche</button><button class="btn primary" type="button" id="dcCatSalva">Salva</button></span></div>`:""}`}
$("dcCatForm").addEventListener("input",e=>{const t=e.target,d=t.dataset;
  if(d.dcn!==undefined)S.dcCatEd[+d.dcn].nome=t.value;if(d.dca!==undefined)S.dcCatEd[+d.dca].attivo=t.checked?1:0;
  if(d.dsf){const [i,j]=d.dsf.split("|").map(Number);S.dcCatEd[i].figli[j].inFatturazione=t.checked?1:0}if(d.dsc){const [i,j]=d.dsc.split("|").map(Number);S.dcCatEd[i].figli[j].campiContratto=t.checked?1:0}
  if(d.dsn){const [i,j]=d.dsn.split("|").map(Number);S.dcCatEd[i].figli[j].nome=t.value}if(d.dsa){const [i,j]=d.dsa.split("|").map(Number);S.dcCatEd[i].figli[j].attivo=t.checked?1:0}});
$("dcCatForm").addEventListener("click",e=>{const b=e.target.closest("button");if(!b)return;
  if(b.id==="dcCatNo"){apriDocCategorie();return}
  if(b.id==="dcCatAdd"){S.dcCatEd.push({id:0,nome:"",attivo:1,figli:[]});dcCatRender()}
  if(b.dataset.dsadd!==undefined){const c=S.dcCatEd[+b.dataset.dsadd];c.figli.push({id:0,nome:"",attivo:1,ambito:c.ambito||"archivio",inFatturazione:c.ambito==="richiesta"?1:0,campiContratto:0});dcCatRender()}
  if(b.id==="dcCatSalva")salvaDocCategorie()});
async function salvaDocCategorie(){try{await api("doc_categorie_salva",{categorie:S.dcCatEd});toast("Categorie salvate");await caricaDati();apriDocCategorie()}catch(err){toast(err.message,7000)}}
$("dcXls").onclick=()=>{
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const aoa=[["Documento","Descrizione","Categoria","Sottocategoria","Data","Scadenza","Origine",...docOgg().map(([,l])=>l),"Caricato il","Caricato da"]];
  for(const d of dcFiltrati()){const c=dcCatNomi(d);aoa.push([d.nome,d.descrizione,c.cat,c.sub,itDate(d.dataDoc),itDate(d.scadenza),d.origine,...docOgg().map(([k])=>(d.rel[k]||[]).map(i=>S.dcLab[k].get(i)||"").join("; ")),itDateTime(d.caricato),d.caricatoDa])}
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Documenti");XLSX.writeFile(wb,`Documenti_${oggiIso()}.xlsx`);
};

/* ================= Amministrazione: utenti e accessi per azienda e divisione, ruoli e permessi, flussi, aziende ================= */
const TIPI_DIV={facility:"Facility Management",strade:"Strade e autostrade"};
const TIPI_PASSO={richiesta:"Richiesta",verifica:"Verifica",preventivi:"Preventivi",autorizzazione:"Autorizzazione",altro:"Altro"};
const AZIONI_PASSO={invia:"Invia",approva:"Approva / prosegue",rifiuta:"Rifiuta",rimanda:"Rimanda indietro"};
async function accStruttura(){S.acc=await api("acc_struttura");S.accDiv=S.acc.aziende.flatMap(a=>a.divisioni.map(d=>({...d,azienda:a.nome,aziendaId:a.id})));return S.acc}
const accDivLbl=d=>`${d.azienda} · ${d.nome}${d.attivo?"":" (non attiva)"}`;
function accSelDiv(sel){const cur=+sel.value||S.user.divisioneId;sel.innerHTML=S.accDiv.map(d=>`<option value="${d.id}">${esc(accDivLbl(d))}</option>`).join("");sel.value=S.accDiv.some(d=>d.id===cur)?cur:(S.accDiv[0]||{}).id||""}
/* ---------- utenti e accessi ---------- */
async function apriAccUtenti(){
  try{await accStruttura()}catch(err){toast(err.message);return}
  $("logCard").hidden=!isAdmin();
  if(isAdmin())api("registro").then(l=>{$("logTable").innerHTML=`<tr><th>Quando</th><th>Utente</th><th>Azione</th><th>Dettaglio</th></tr>`+l.registro.map(r=>`<tr><td>${esc(itDateTime(r.ts))}</td><td>${esc(r.utente)}</td><td>${esc(r.azione.replace(/_/g," "))}</td><td>${esc(r.dettaglio)}</td></tr>`).join("")}).catch(()=>{});
  S.accUt=null;renderAccUtenti();
}
function accAccessiTxt(u){return u.accessi.map(x=>{const d=S.accDiv.find(z=>z.id===x.divisioneId);if(!d)return "";const r=(d.ruoli.find(r=>r.codice===x.ruolo)||{}).nome||x.ruolo;return `<span class="dcrel">${esc(d.azienda)} · ${esc(d.nome)}: <b>${esc(r)}</b>${x.solaLettura?" (consult.)":""}</span>`}).join("")}
function renderAccUtenti(){
  const q=($("acUtQ")||{}).value||"",fa=($("acUtAz")||{}).value||"";
  const L=S.acc.utenti.filter(u=>(!q||`${u.username} ${u.nome} ${u.email}`.toLowerCase().includes(q.toLowerCase()))&&(!fa||u.accessi.some(x=>(S.accDiv.find(d=>d.id===x.divisioneId)||{}).aziendaId===+fa)||u.adminAziende.includes(+fa)));
  $("acUtBox").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Utenti e accessi</h2><button class="btn primary" type="button" id="acUtNuovo">+ Nuovo utente</button></div>
    <p class="note">Ogni utente ha un <b>ruolo per ogni azienda e divisione</b> in cui lavora (es. Direttore in IGSA · Facility Management, Capo cantiere in IGSA · Strade e autostrade) e, se serve, un'area e la sola consultazione. L'<b>amministratore generale</b> gestisce tutto; l'<b>amministratore di azienda</b> gestisce utenti, ruoli e flussi della sua azienda.</p>
    <div class="filters" style="margin-bottom:8px"><label for="acUtQ">Cerca<input id="acUtQ" type="search" value="${esc(q)}"></label><label for="acUtAz">Azienda<select id="acUtAz" data-nosearch="1"><option value="">Tutte</option>${S.acc.aziende.map(a=>`<option value="${a.id}" ${String(a.id)===fa?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label></div>
    <div class="cardwide"><table class="list"><thead><tr><th>Utente</th><th>Nome</th><th>Accessi (azienda · divisione: ruolo)</th><th>Amministratore</th><th>Stato</th><th>Ultimo accesso</th></tr></thead><tbody>
    ${L.map(u=>`<tr class="click" data-acu="${u.id}"><td><b>${esc(u.username)}</b></td><td>${esc(u.nome)}<span class="note" style="display:block">${esc(u.email)}</span></td><td>${accAccessiTxt(u)||(u.adminGenerale?`<span class="note">tutte (amministratore generale)</span>`:`<span class="pill warn">nessun accesso</span>`)}</td>
      <td>${u.adminGenerale?"<b>Generale</b>":u.adminAziende.map(a=>esc((S.acc.aziende.find(x=>x.id===a)||{}).nome||"")).join(", ")}</td><td>${u.attivo?"Attivo":`<span class="pill bad">Disattivato</span>`}</td><td class="note">${esc(itDateTime(u.ultimoAccesso||""))}</td></tr>`).join("")||`<tr><td colspan="6" class="empty">Nessun utente.</td></tr>`}</tbody></table></div></div>
    <div id="acUtEd"></div>`;
  if(S.accUt)renderAccUtente();
}
function renderAccUtente(){
  const u=S.accUt,glob=S.acc.adminGenerale,box=$("acUtEd");if(!u){box.innerHTML="";return}
  const ro=!u.modificabile;
  box.innerHTML=`<div class="card"><h2>${u.id?"Utente "+esc(u.username):"Nuovo utente"}</h2>${ro?`<p class="pill warn">Questo utente lo può modificare solo l'amministratore generale.</p>`:""}
   <form id="acUtForm" class="frm" autocomplete="off">
    <label for="au_user">Nome utente<input id="au_user" required value="${esc(u.username||"")}" ${ro?"disabled":""}></label>
    <label for="au_nome">Nome e cognome<input id="au_nome" value="${esc(u.nome||"")}" ${ro?"disabled":""}></label>
    <label for="au_mail">Email (riceve il codice di accesso)<input id="au_mail" type="email" value="${esc(u.email||"")}" ${ro?"disabled":""}></label>
    <label for="au_pass">${u.id?"Nuova password (vuoto = non cambia)":"Password iniziale"}<input id="au_pass" type="password" autocomplete="new-password" ${u.id?"":"required"} ${ro?"disabled":""}></label>
    <label class="chk"><input type="checkbox" id="au_att" ${u.attivo!==0?"checked":""} ${ro?"disabled":""}> Utente attivo</label>
    ${glob?`<label class="chk"><input type="checkbox" id="au_admin" ${u.adminGenerale?"checked":""}> Amministratore generale (accede a tutto)</label>`:""}
    <div class="wide">${S.acc.aziende.map(a=>`<fieldset class="accaz"><legend><b>${esc(a.nome)}</b></legend>
      <label class="chk" style="flex-direction:row"><input type="checkbox" class="au_adm" value="${a.id}" ${u.adminAziende.includes(a.id)?"checked":""} ${glob&&!ro?"":"disabled"}> Amministratore di questa azienda (utenti, ruoli e flussi di ${esc(a.nome)})</label>
      <table class="simple"><tr><th>Divisione</th><th>Ruolo</th><th>Area</th><th>Sola consultazione</th></tr>
      ${a.divisioni.map(d=>{const x=u.accessi.find(z=>z.divisioneId===d.id)||{};return `<tr data-aud="${d.id}"><td>${esc(d.nome)}${d.attivo?"":` <span class="note">(non attiva)</span>`}</td>
        <td><select class="au_r" data-nosearch="1" ${ro?"disabled":""}><option value="">— nessun accesso —</option>${d.ruoli.map(r=>`<option value="${esc(r.codice)}" ${r.codice===x.ruolo?"selected":""}>${esc(r.nome)}</option>`).join("")}</select></td>
        <td><select class="au_a" data-nosearch="1" ${ro?"disabled":""}><option value="0">— tutti i cantieri —</option>${S.acc.aree.filter(r=>r.divisioneId===d.id&&(r.attivo||r.id===x.areaId)).map(r=>`<option value="${r.id}" ${+r.id===x.areaId?"selected":""}>${esc(r.nome)}</option>`).join("")}</select></td>
        <td><input type="checkbox" class="au_l" ${x.solaLettura?"checked":""} ${ro?"disabled":""} aria-label="Sola consultazione"></td></tr>`}).join("")}</table></fieldset>`).join("")}</div>
    <p class="note wide" style="margin:0">La password iniziale o reimpostata va cambiata dall'utente al primo accesso (minimo 10 caratteri, con lettere e numeri). Cosa può fare in ogni divisione dipende dal ruolo: vedi <b>Ruoli e permessi</b>.</p>
    <div class="actions wide"><button class="btn" type="button" id="auChiudi">Chiudi</button>${u.id&&isAdmin()&&u.dispositivi?`<button class="btn" type="button" id="auRev">Revoca ${u.dispositivi} dispositivi ricordati</button>`:""}${u.id&&isAdmin()&&u.id!==S.user.id?`<button class="btn danger" type="button" id="auDel">Elimina utente</button>`:""}${ro?"":`<button class="btn primary" type="submit">Salva utente</button>`}</div>
   </form></div>`;
  box.scrollIntoView({behavior:"smooth",block:"start"});
}
document.addEventListener("input",e=>{if(e.target.id==="acUtQ"){renderAccUtenti();const q=$("acUtQ");q.focus();q.setSelectionRange(q.value.length,q.value.length)}});
document.addEventListener("change",e=>{if(e.target.id==="acUtAz")renderAccUtenti()});
$("acUtBox").addEventListener("click",async e=>{
  if(e.target.id==="acUtNuovo"){S.accUt={id:0,attivo:1,accessi:[],adminAziende:[],modificabile:true};renderAccUtente();$("au_user").focus();return}
  const tr=e.target.closest("tr[data-acu]");if(tr){S.accUt=clone(S.acc.utenti.find(u=>u.id===+tr.dataset.acu));renderAccUtente();return}
  if(e.target.id==="auChiudi"){S.accUt=null;renderAccUtente();return}
  if(e.target.id==="auRev"){try{await api("utente_revoca_dispositivi",{id:S.accUt.id});toast("Dispositivi revocati");apriAccUtenti()}catch(err){toast(err.message)}return}
  if(e.target.id==="auDel"){if(!(await ask(`Eliminare l'utente ${S.accUt.username}?`,"Elimina")))return;try{await api("acc_utente_elimina",{id:S.accUt.id});toast("Utente eliminato");apriAccUtenti()}catch(err){toast(err.message,6000)}}
});
$("acUtBox").addEventListener("submit",async e=>{if(e.target.id!=="acUtForm")return;e.preventDefault();
  const accessi=[...document.querySelectorAll("#acUtForm tr[data-aud]")].map(tr=>({divisioneId:+tr.dataset.aud,ruolo:tr.querySelector(".au_r").value,areaId:+tr.querySelector(".au_a").value,solaLettura:tr.querySelector(".au_l").checked?1:0})).filter(x=>x.ruolo);
  const glob=S.acc.adminGenerale,admin=glob&&$("au_admin").checked;
  if(!admin&&!accessi.length&&!document.querySelectorAll(".au_adm:checked").length&&!(await ask("L'utente non ha accesso a nessuna divisione: salvarlo comunque?","Salva")))return;
  const body={id:S.accUt.id||0,username:$("au_user").value.trim(),nome:$("au_nome").value.trim(),email:$("au_mail").value.trim(),password:$("au_pass").value,attivo:$("au_att").checked?1:0,
    adminGenerale:admin?1:0,adminAziende:[...document.querySelectorAll(".au_adm:checked")].map(x=>+x.value),accessi};
  try{await api("acc_utente_salva",body);toast("Utente salvato");S.accUt=null;await accStruttura();renderAccUtenti()}catch(err){toast(err.message,7000)}});
/* ---------- ruoli e permessi per azienda e divisione ---------- */
async function apriAccPermessi(){try{await accStruttura();accSelDiv($("acDivP"));await caricaAccPermessi()}catch(err){toast(err.message)}}
$("acDivP").addEventListener("change",async()=>{if(S.pmDirty&&!(await ask("Ci sono permessi non salvati: verranno persi. Continuare?","Continua")))return;caricaAccPermessi()});
async function caricaAccPermessi(){const id=+$("acDivP").value;if(!id){$("pmBox").innerHTML=`<div class="empty">Nessuna divisione amministrabile.</div>`;return}
  S.pm=await api("acc_permessi",undefined,"&divisione="+id);S.pmDraft=clone(S.pm.permessi);S.pmDirty=false;renderAccPermessi()}
function renderAccPermessi(){
  const P=S.pm,R=P.elencoRuoli,d=P.divisione,altre=S.accDiv.filter(x=>x.codice===d.codice&&x.id!==d.id);
  const opt=(t,v)=>t==="azione"?`<option value="N" ${v!=="M"?"selected":""}>No</option><option value="M" ${v==="M"?"selected":""}>Sì</option>`
    :`<option value="N" ${v==="N"?"selected":""}>Nessun accesso</option><option value="L" ${v==="L"?"selected":""}>Sola lettura</option><option value="M" ${v==="M"?"selected":""}>Modifica</option>`;
  $("pmBox").innerHTML=`<div class="card" style="max-width:1200px"><div class="rowflex"><h2 style="margin:0">Ruoli · ${esc(accDivLbl(S.accDiv.find(x=>x.id===d.id)||d))}</h2>
     ${altre.length?`<span class="actions"><select id="pmCopiaDa" data-nosearch="1">${altre.map(x=>`<option value="${x.id}">${esc(accDivLbl(x))}</option>`).join("")}</select><button class="btn" type="button" id="pmCopia">Copia ruoli e permessi da qui</button></span>`:""}</div>
    <p class="note">I ruoli valgono solo per questa azienda e divisione. Un ruolo nuovo parte senza accessi. Si elimina solo se non è assegnato a nessun utente.</p>
    <table class="simple"><tr><th>Ruolo</th><th>Codice</th><th class="num">Utenti</th><th></th></tr>
    ${R.map(r=>`<tr><td><input class="tbin" data-rln="${esc(r.codice)}" value="${esc(r.nome)}" maxlength="60" aria-label="Nome ruolo"></td><td class="note">${esc(r.codice)}</td><td class="num">${r.utenti}</td>
      <td style="text-align:right;white-space:nowrap"><button class="btn small" data-rls="${esc(r.codice)}" type="button">Salva</button> <button class="btn small danger" data-rld="${esc(r.codice)}" type="button" ${r.utenti?`disabled title="Assegnato a ${r.utenti} utenti"`:""}>Elimina</button></td></tr>`).join("")}
    <tr><td><input class="tbin" data-rln="" placeholder="Nuovo ruolo, es. Capo cantiere" maxlength="60" aria-label="Nuovo ruolo"></td><td></td><td></td><td style="text-align:right"><button class="btn small primary" data-rls="" type="button">Aggiungi</button></td></tr></table></div>
  <div class="card" style="max-width:1200px"><div class="rowflex"><h2 style="margin:0">Permessi per ruolo</h2>${P.funzioni.length?`<button class="btn primary" id="pmSave" type="button" ${S.pmDirty?"":"disabled"}>Salva permessi</button>`:""}</div>
    ${P.funzioni.length?`<p class="note"><b>Nessun accesso</b>: la sezione non compare; <b>Sola lettura</b>: la vede senza modificare; <b>Modifica</b>. Le azioni sono Sì/No.</p>
    <div style="overflow:auto"><table class="simple perm"><tr><th>Funzione</th>${R.map(r=>`<th>${esc(r.nome)}</th>`).join("")}</tr>
    ${P.funzioni.map(f=>`<tr class="${f.tipo}"><td>${f.tipo==="azione"?"↳ ":""}${esc(f.nome)}</td>${R.map(r=>{const v=(S.pmDraft[r.codice]||{})[f.chiave]||"N";return `<td><select data-pr="${esc(r.codice)}" data-pf="${f.chiave}" class="lv-${v}" data-nosearch="1">${opt(f.tipo,v)}</select></td>`}).join("")}</tr>`).join("")}</table></div>`
    :`<p class="note">Le funzioni della divisione ${esc(d.nome)} saranno aggiunte con i programmi dedicati. Per ora i ruoli servono ad assegnare gli utenti e a costruire il <b>flusso autorizzativo degli acquisti</b>.</p>`}</div>`;
}
$("pmBox").addEventListener("change",e=>{const t=e.target;if(!t.dataset.pr)return;S.pmDraft[t.dataset.pr]=S.pmDraft[t.dataset.pr]||{};S.pmDraft[t.dataset.pr][t.dataset.pf]=t.value;t.className="lv-"+t.value;S.pmDirty=true;$("pmSave").disabled=false});
$("pmBox").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;const div=S.pm.divisione.id;
  try{
    if(b.dataset.rls!==undefined){const c=b.dataset.rls,nome=document.querySelector(`[data-rln="${CSS.escape(c)}"]`).value.trim();if(!nome){toast("Scrivi il nome del ruolo");return}
      await api("acc_ruolo_salva",{divisioneId:div,codice:c,nome});toast(c?"Ruolo rinominato":`Ruolo "${nome}" creato`);caricaAccPermessi()}
    if(b.dataset.rld){if(!(await ask("Eliminare il ruolo e i suoi permessi?","Elimina")))return;await api("acc_ruolo_elimina",{divisioneId:div,codice:b.dataset.rld});toast("Ruolo eliminato");caricaAccPermessi()}
    if(b.id==="pmSave"){await api("acc_permessi_salva",{divisioneId:div,permessi:S.pmDraft});S.pmDirty=false;toast("Permessi salvati: valgono dal prossimo accesso (o ricaricando la pagina)");caricaAccPermessi()}
    if(b.id==="pmCopia"){const da=S.accDiv.find(x=>x.id===+$("pmCopiaDa").value);if(!(await ask(`Copiare ruoli e permessi da ${accDivLbl(da)}? I ruoli con lo stesso codice vengono aggiornati, gli altri restano.`,"Copia")))return;
      await api("acc_ruoli_copia",{daId:da.id,aId:div});toast("Ruoli e permessi copiati");await accStruttura();caricaAccPermessi()}
  }catch(err){toast(err.message,7000)}});
/* ---------- flussi autorizzativi ---------- */
async function apriAccFlussi(){try{await accStruttura();accSelDiv($("acDivF"));await caricaAccFlusso()}catch(err){toast(err.message)}}
$("acDivF").addEventListener("change",async()=>{if(S.flDirty&&!(await ask("Ci sono modifiche non salvate al flusso. Continuare?","Continua")))return;caricaAccFlusso()});
async function caricaAccFlusso(){const id=+$("acDivF").value;if(!id){$("flBox").innerHTML=`<div class="empty">Nessuna divisione amministrabile.</div>`;return}
  const d=await api("acc_flusso",undefined,`&divisione=${id}&tipo=${$("acFTipo").value}`);S.fl={...d,divisioneId:id};S.flDirty=false;renderAccFlusso()}
function renderAccFlusso(){
  const F=S.fl,R=Object.entries(F.ruoli),m=true;
  const schema=F.passi.length?`<div class="flschema">${F.passi.map((p,i)=>`<div class="flnodo"><small>${i+1}. ${esc(TIPI_PASSO[p.tipo]||"")}</small><b>${esc(p.nome||"…")}</b><span>${p.ruoli.map(r=>esc(F.ruoli[r]||r)).join(p.approvatori==="tutti"?" + ":" / ")}</span>${p.sogliaMin!=null||p.sogliaMax!=null?`<em>${p.sogliaMin!=null?"da "+nf.format(p.sogliaMin)+" €":""}${p.sogliaMax!=null?" fino a "+nf.format(p.sogliaMax)+" €":""}</em>`:""}${p.saltabile?`<em>saltabile${p.seSalta==="chiudi"?" → chiude":""}</em>`:""}</div>${i<F.passi.length-1?`<span class="flfreccia">→</span>`:""}`).join("")}</div>`:"";
  $("flBox").innerHTML=`<div class="card" style="max-width:1150px"><div class="rowflex"><h2 style="margin:0">Flusso autorizzativo degli acquisti</h2><span class="actions"><button class="btn" type="button" id="flProposta">Usa il flusso proposto</button><button class="btn" type="button" id="flAdd">+ Passo</button><button class="btn primary" type="button" id="flSalva">Salva flusso</button></span></div>
    <p class="note">Il flusso è di questa azienda e divisione: ogni passo è svolto da uno o più <b>ruoli</b>. Le soglie limitano il passo agli importi indicati (es. i titolari autorizzano solo sopra 1.000 €); un passo <b>saltabile</b> può chiudere la richiesta o proseguire (es. se il magazzino ha disponibilità). RdA, preventivi e ordini verranno costruiti su questo flusso.${F.aggiornato?` Ultima modifica: ${esc(itDateTime(F.aggiornato))} · ${esc(F.aggiornatoDa)}.`:""}</p>
    ${schema}${!R.length?`<p class="pill warn">La divisione non ha ruoli: creali prima in Ruoli e permessi.</p>`:""}</div>
  ${F.passi.map((p,i)=>`<div class="card flpasso" data-fp="${i}" style="max-width:1150px"><div class="rowflex"><h3 style="margin:0">Passo ${i+1}</h3><span class="actions"><button class="btn small" type="button" data-fmv="-1">↑</button><button class="btn small" type="button" data-fmv="1">↓</button><button class="btn small danger" type="button" data-fdel="1">Togli</button></span></div>
    <div class="frm"><label>Nome del passo<input data-ff="nome" value="${esc(p.nome)}"></label>
      <label>Tipo<select data-ff="tipo" data-nosearch="1">${Object.entries(TIPI_PASSO).map(([k,v])=>`<option value="${k}" ${p.tipo===k?"selected":""}>${v}</option>`).join("")}</select></label>
      <label>Con più ruoli o persone<select data-ff="approvatori" data-nosearch="1"><option value="uno" ${p.approvatori!=="tutti"?"selected":""}>basta uno</option><option value="tutti" ${p.approvatori==="tutti"?"selected":""}>devono approvare tutti</option></select></label>
      <label>Si applica da (€)<input data-ff="sogliaMin" inputmode="decimal" value="${p.sogliaMin!=null?esc(fmtIn(p.sogliaMin)):""}" placeholder="qualsiasi importo"></label>
      <label>fino a (€)<input data-ff="sogliaMax" inputmode="decimal" value="${p.sogliaMax!=null?esc(fmtIn(p.sogliaMax)):""}" placeholder="nessun limite"></label>
      <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" data-ff="saltabile" ${p.saltabile?"checked":""} data-libero="1"> Passo saltabile</label>
      <label>Se saltato<select data-ff="seSalta" data-nosearch="1" ${p.saltabile?"":"disabled"}><option value="prosegui" ${p.seSalta!=="chiudi"?"selected":""}>prosegue al passo successivo</option><option value="chiudi" ${p.seSalta==="chiudi"?"selected":""}>chiude la richiesta</option></select></label>
      <div class="wide"><b style="font-size:13px">Ruoli che svolgono il passo</b><div class="flchk">${R.map(([c,n])=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-fr="${esc(c)}" ${p.ruoli.includes(c)?"checked":""} data-libero="1"> ${esc(n)}</label>`).join("")||`<span class="note">nessun ruolo</span>`}</div></div>
      <div class="wide"><b style="font-size:13px">Azioni possibili</b><div class="flchk">${Object.entries(AZIONI_PASSO).map(([c,n])=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-fa="${c}" ${(p.azioni||[]).includes(c)?"checked":""} data-libero="1"> ${n}</label>`).join("")}</div></div>
      <label class="wide">Note<input data-ff="note" value="${esc(p.note||"")}"></label></div></div>`).join("")||`<div class="card"><p class="note">Nessun passo: usa il flusso proposto oppure aggiungi i passi.</p></div>`}`;
}
const flPasso=t=>S.fl.passi[+t.closest("[data-fp]").dataset.fp];
$("flBox").addEventListener("input",e=>{const t=e.target,w=t.closest("[data-fp]");if(!w)return;const p=flPasso(t);S.flDirty=true;
  if(t.dataset.ff){const k=t.dataset.ff;if(k==="saltabile"){p.saltabile=t.checked?1:0;renderAccFlusso();return}p[k]=k==="sogliaMin"||k==="sogliaMax"?(t.value.trim()===""?null:parseImp(t.value)):t.value;if(["tipo","approvatori","nome"].includes(k)&&e.type==="change")renderAccFlusso()}
  if(t.dataset.fr){p.ruoli=t.checked?[...new Set([...p.ruoli,t.dataset.fr])]:p.ruoli.filter(r=>r!==t.dataset.fr)}
  if(t.dataset.fa){p.azioni=t.checked?[...new Set([...(p.azioni||[]),t.dataset.fa])]:(p.azioni||[]).filter(r=>r!==t.dataset.fa)}});
$("flBox").addEventListener("change",e=>{const t=e.target;if(t.closest("[data-fp]")&&(t.tagName==="SELECT"||t.dataset.fr||t.dataset.fa)){const sy=scrollY;renderAccFlusso();scrollTo(0,sy)}});
$("flBox").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;const F=S.fl;
  if(b.id==="flAdd"){F.passi.push({nome:"",tipo:"autorizzazione",ruoli:[],approvatori:"uno",sogliaMin:null,sogliaMax:null,saltabile:0,seSalta:"",azioni:["approva","rimanda","rifiuta"],note:""});S.flDirty=true;renderAccFlusso();return}
  if(b.id==="flProposta"){if(F.passi.length&&!(await ask("Sostituire i passi attuali con il flusso proposto (richiesta → verifica magazzino → preventivi → autorizzazione)?","Sostituisci")))return;
    F.passi=clone(F.proposta).map(p=>({...p,ruoli:p.ruoli.filter(r=>F.ruoli[r])}));S.flDirty=true;renderAccFlusso();if(F.passi.some(p=>!p.ruoli.length))toast("Alcuni ruoli proposti non esistono in questa divisione: scegli i ruoli nei passi segnati.",7000);return}
  if(b.id==="flSalva"){if(F.passi.some(p=>isNaN(p.sogliaMin)||isNaN(p.sogliaMax))){toast("Soglia non valida");return}
    try{await api("acc_flusso_salva",{divisioneId:F.divisioneId,tipo:$("acFTipo").value,passi:F.passi});S.flDirty=false;toast("Flusso salvato");caricaAccFlusso()}catch(err){toast(err.message,7000)}return}
  const w=b.closest("[data-fp]");if(!w)return;const i=+w.dataset.fp;
  if(b.dataset.fmv){const j=i+(+b.dataset.fmv);if(j<0||j>=F.passi.length)return;[F.passi[i],F.passi[j]]=[F.passi[j],F.passi[i]];S.flDirty=true;renderAccFlusso()}
  if(b.dataset.fdel){F.passi.splice(i,1);S.flDirty=true;renderAccFlusso()}});
/* ---------- aziende e divisioni (amministratore generale) ---------- */
/* storico delle modifiche alle anagrafiche */
const btnStorico=(tab,id)=>`<button class="btn" type="button" data-storico="${tab}|${id}" title="Chi ha modificato cosa, con i valori prima e dopo">Storico</button>`;
const ETI_CAMPO=c=>({ragione_sociale:"ragione sociale",partita_iva:"partita IVA",codice_fiscale:"codice fiscale",codice_sdi:"codice SDI",cliente_id:"cliente",cliente_fatt_id:"cliente di fatturazione",
  destinazione_id:"destinazione",area_id:"area",servizio_id:"servizio",gestione_festivi:"gestione festivi",codice_project:"codice project",cdc_project:"centri di costo project",azienda_id:"azienda",
  valore_annuo:"valore annuo",valore_totale:"valore complessivo",preavviso_gg:"preavviso (giorni)",magg_parziale:"maggiorazione rate non piene %",appaltatore_nome:"appaltatore",conto_ricavo_id:"conto di ricavo",
  frequenza_id:"frequenza",committente_id:"committente",contratto_id:"contratto",aq_id:"accordo quadro",att_id:"attuativo",odl_id:"ODL",livelli_str:"livelli (Strade)",password_hash:"password"}[c]||c.replace(/_/g," "));
const ETI_TAB={clienti:"Cliente",fornitori:"Fornitore",dipendenti:"Dipendente",destinazioni:"Destinazione",cantieri:"Cantiere",contratti:"Contratto",utenti:"Utente",articoli:"Articolo",str_cantieri:"Cantiere Strade",piano_conti:"Conto",servizi:"Servizio",frequenze_fatturazione:"Frequenza",giustificativi:"Giustificativo"};
const AZ_STO={nuovo:"Creato",modifica:"Modificato",eliminato:"Eliminato"};
function righeStorico(L,conRecord){return L.length?`<table class="simple sto"><tr><th>Quando</th><th>Chi</th>${conRecord?"<th>Cosa</th>":""}<th>Operazione</th><th>Campo</th><th>Prima</th><th>Dopo</th></tr>${L.map(r=>{const C=r.campi.length?r.campi:[{campo:"",prima:"",dopo:""}];
  return C.map((c,i)=>`<tr class="${i?"":"sto-h"}"><td>${i?"":esc(itDateTime(r.quando))}</td><td>${i?"":esc(r.utente)}</td>${conRecord?`<td>${i?"":`<b>${esc(ETI_TAB[r.tabella]||r.tabella)}</b> ${esc(r.descrizione)}${r.azienda?` <span class="note">· ${esc(r.azienda)}</span>`:""}`}</td>`:""}<td>${i?"":`<span class="pill">${AZ_STO[r.azione]||r.azione}</span>`}</td>
    <td>${esc(c.campo?ETI_CAMPO(c.campo):"")}</td><td class="note">${esc(c.prima??"")}</td><td>${esc(c.dopo??"")}</td></tr>`).join("")}).join("")}</table>`:`<p class="note">Nessuna modifica registrata (lo storico parte dalla versione 81 del programma).</p>`}
document.addEventListener("click",async e=>{const b=e.target.closest("[data-storico]");if(!b)return;e.preventDefault();const [tab,id]=b.dataset.storico.split("|");
  let d=$("stoDlg");if(!d){d=document.createElement("dialog");d.id="stoDlg";d.className="dlg";d.style.width="min(1100px,96vw)";d.style.maxWidth="none";document.body.appendChild(d)}
  let L=[];try{L=(await api("storico",undefined,`&tabella=${encodeURIComponent(tab)}&id=${id}`)).storico}catch(err){toast(err.message);return}
  d.innerHTML=`<div style="display:flex;flex-direction:column;gap:8px;max-height:80vh"><div class="rowflex"><h2 style="margin:0">Storico modifiche · ${esc(ETI_TAB[tab]||tab)}${L[0]?" "+esc(L[0].descrizione):""}</h2><button class="btn" type="button" id="stoChiudi">Chiudi</button></div><div style="overflow:auto">${righeStorico(L,false)}</div></div>`;
  d.querySelector("#stoChiudi").onclick=()=>d.close();d.showModal()});
async function apriStoricoGen(){
  const f=S.stoF||(S.stoF={tab:"",q:"",dal:"",al:""});
  $("stoBox").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Storico modifiche alle anagrafiche</h2></div>
    <div class="actions" style="justify-content:flex-start;flex-wrap:wrap;margin:8px 0"><select id="stoTab"><option value="">Tutte le anagrafiche</option>${Object.entries(ETI_TAB).map(([k,v])=>`<option value="${k}" ${f.tab===k?"selected":""}>${v}</option>`).join("")}</select>
      <input id="stoQ" placeholder="cerca nome, utente, valore" value="${esc(f.q)}"><label class="note">dal <input type="date" id="stoDal" value="${esc(f.dal)}"></label><label class="note">al <input type="date" id="stoAl" value="${esc(f.al)}"></label><button class="btn primary" type="button" id="stoCerca">Cerca</button></div>
    <div id="stoRis"><p class="note">Caricamento…</p></div></div>`;
  let L=[];try{L=(await api("storico",undefined,`&tabella=${encodeURIComponent(f.tab)}&q=${encodeURIComponent(f.q)}&dal=${f.dal}&al=${f.al}`)).storico}catch(err){$("stoRis").innerHTML=`<p class="over">${esc(err.message)}</p>`;return}
  $("stoRis").innerHTML=`<p class="note">${L.length} operazioni${L.length===500?" (le ultime 500: restringi la ricerca)":""}</p>`+righeStorico(L,true);
  $("stoCerca").onclick=()=>{Object.assign(f,{tab:$("stoTab").value,q:$("stoQ").value.trim(),dal:$("stoDal").value,al:$("stoAl").value});apriStoricoGen()};
}
/* controllo integrità dei dati (amministratore generale) */
async function apriIntegrita(){
  $("intBox").innerHTML=`<div class="card"><h2>Controllo integrità</h2><p class="note">Verifica in corso…</p></div>`;
  let d;try{d=await api("integrita")}catch(err){$("intBox").innerHTML=`<div class="card"><p class="over">${esc(err.message)}</p></div>`;return}
  const L=d.controlli,per=new Map();L.forEach(c=>{if(!per.has(c.area))per.set(c.area,[]);per.get(c.area).push(c)});
  const tot=sum(L.map(c=>c.n));
  $("intBox").innerHTML=`<div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">Controllo integrità dei dati</h2><button class="btn" type="button" id="intRif">Ripeti il controllo</button></div>
    <p class="note">Cerca doppioni, collegamenti rotti, dati formalmente errati (partita IVA, codice fiscale, SDI, IBAN, email) e date incoerenti in tutte le aziende. I nuovi inserimenti sono già controllati: qui si vedono i dati da sistemare. Controllo del ${esc(itDateTime(d.quando))}.</p>
    ${tot?`<p><span class="pill bad">${tot} ${tot===1?"caso da sistemare":"casi da sistemare"}</span></p>`:`<p><span class="pill ok">Nessun problema trovato</span></p>`}
    ${[...per].map(([a,C])=>`<h3>${esc(a)}</h3><table class="simple">${C.map(c=>`<tr><td style="width:40%"><b>${esc(c.problema)}</b></td><td class="num" style="width:60px">${c.n}</td><td class="note">${c.esempi.map(esc).join("<br>")}${c.n>c.esempi.length?`<br>… e altri ${c.n-c.esempi.length}`:""}</td></tr>`).join("")}</table>`).join("")}</div>`;
  $("intRif").onclick=apriIntegrita;
}
async function apriAccAziende(){try{await accStruttura();renderAccAziende()}catch(err){toast(err.message)}if(isAdmin())caricaDeploy();else $("depBox").innerHTML=""}
/* aggiornamento remoto dei file (aggiorna.php), solo admin generale */
async function caricaDeploy(x){let d=x;if(!d)try{d=await api("deploy_stato")}catch(err){$("depBox").innerHTML="";return}
  $("depBox").innerHTML=`<div class="card" style="max-width:1000px;margin-top:14px"><h2>Aggiornamento remoto del programma</h2>
    <p class="note">Con questa chiave Claude pubblica direttamente le nuove versioni dei file del programma (pagina, API, grafica, librerie), senza caricarle a mano in hPanel. Non può toccare config.php, il database, .htaccess né gli allegati; prima di ogni sostituzione salva una copia dei file in allegati/backup_aggiornamenti e ogni operazione è nel registro. Puoi disattivarla quando vuoi: la chiave smette subito di funzionare.</p>
    <p>${d.attivo?`<span class="pill">Attiva</span> creata il ${esc(itDateTime(d.creata))} da ${esc(d.creataDa)}${d.ultimoUso?` · ultimo uso ${esc(itDateTime(d.ultimoUso))}`:""}`:`<span class="pill bad">Non attiva</span>`}</p>
    ${d.chiave?`<div class="rcalc" style="font-size:13px"><b>Nuova chiave</b> (viene mostrata solo ora: copiala e incollala nella chat con Claude):<br><code id="depKey" style="user-select:all;font-size:14px">${esc(d.chiave)}</code> <button class="btn small" type="button" id="depCopia">Copia</button></div>`:""}
    <div class="actions" style="justify-content:flex-start;margin-top:8px"><button class="btn primary" type="button" id="depGen">${d.attivo?"Genera una nuova chiave (la vecchia smette di funzionare)":"Attiva e genera la chiave"}</button>${d.attivo?`<button class="btn danger" type="button" id="depOff">Disattiva</button>`:""}</div>
    ${d.ultimi&&d.ultimi.length?`<details style="margin-top:8px"><summary class="note">Ultimi aggiornamenti (${d.ultimi.length})</summary><table class="simple">${d.ultimi.map(r=>`<tr><td>${esc(itDateTime(r.ts))}</td><td class="note">${esc(r.dettaglio)}</td></tr>`).join("")}</table></details>`:""}</div>`}
$("depBox").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;
  if(b.id==="depCopia"){try{await navigator.clipboard.writeText($("depKey").textContent);toast("Chiave copiata")}catch(err){toast("Seleziona e copia la chiave a mano")}return}
  if(b.id==="depGen"){if(!(await ask("Generare una nuova chiave di aggiornamento remoto? Un'eventuale chiave precedente smette di funzionare.","Genera")))return;try{caricaDeploy(await api("deploy_chiave",{}))}catch(err){toast(err.message)}return}
  if(b.id==="depOff"){if(!(await ask("Disattivare l'aggiornamento remoto? La chiave smette subito di funzionare.","Disattiva")))return;try{caricaDeploy(await api("deploy_disattiva",{}));toast("Aggiornamento remoto disattivato")}catch(err){toast(err.message)}}});
function renderAccAziende(){
  $("azBox").innerHTML=`<div class="card" style="max-width:1000px"><div class="rowflex"><h2 style="margin:0">Aziende e divisioni</h2></div>
    <p class="note">Ogni azienda ha le sue divisioni. I programmi realizzati finora sono nella divisione <b>Facility Management</b>; la divisione <b>Strade e autostrade</b> avrà le sue funzioni. Clienti, dipendenti e destinazioni sono dell'azienda e condivisi tra le sue divisioni.</p>
    ${S.acc.aziende.map(a=>`<fieldset class="accaz" data-azi="${a.id}"><legend><b>${esc(a.nome)}</b></legend>
      <div class="actions"><input class="tbin" data-aznome value="${esc(a.nome)}" aria-label="Nome azienda" style="width:240px"><button class="btn small" type="button" data-azsalva="1">Rinomina</button></div>
      <table class="simple" style="margin-top:6px"><tr><th>Divisione</th><th>Tipo</th><th>Attiva</th><th></th></tr>
      ${a.divisioni.map(d=>`<tr data-dvi="${d.id}"><td><input class="tbin" data-dvnome value="${esc(d.nome)}" aria-label="Nome divisione"></td><td>${esc(TIPI_DIV[d.codice]||d.codice)}</td><td><input type="checkbox" data-dvatt ${d.attivo?"checked":""} aria-label="Attiva"></td><td><button class="btn small" type="button" data-dvsalva="1">Salva</button></td></tr>`).join("")}
      ${Object.keys(TIPI_DIV).filter(k=>!a.divisioni.some(d=>d.codice===k)).map(k=>`<tr><td colspan="3" class="note">${esc(TIPI_DIV[k])} non presente</td><td><button class="btn small primary" type="button" data-dvnuova="${k}">Aggiungi</button></td></tr>`).join("")}</table></fieldset>`).join("")}
    <div class="actions" style="margin-top:10px"><input class="tbin" id="azNuovaNome" placeholder="Nuova azienda" style="width:240px"><button class="btn primary" type="button" id="azNuova">+ Aggiungi azienda</button></div>
    <p class="note">Una nuova azienda parte con la divisione Facility Management; i ruoli si copiano da un'altra divisione dello stesso tipo. Poi abilita gli utenti in Utenti e accessi.</p></div>`;
}
$("azBox").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;const fs=b.closest("[data-azi]");
  try{
    if(b.dataset.azsalva){await api("acc_azienda_salva",{id:+fs.dataset.azi,nome:fs.querySelector("[data-aznome]").value.trim()});toast("Azienda rinominata")}
    if(b.dataset.dvsalva){const tr=b.closest("[data-dvi]");await api("acc_divisione_salva",{id:+tr.dataset.dvi,nome:tr.querySelector("[data-dvnome]").value.trim(),attivo:tr.querySelector("[data-dvatt]").checked?1:0});toast("Divisione salvata")}
    if(b.dataset.dvnuova){await api("acc_divisione_salva",{id:0,aziendaId:+fs.dataset.azi,codice:b.dataset.dvnuova,nome:TIPI_DIV[b.dataset.dvnuova],attivo:1});toast("Divisione aggiunta")}
    if(b.id==="azNuova"){const n=$("azNuovaNome").value.trim();if(!n){toast("Scrivi il nome dell'azienda");return}await api("acc_azienda_salva",{id:0,nome:n});toast("Azienda aggiunta")}
    await apriAccAziende();
  }catch(err){toast(err.message,7000)}});
/* ---------- divisione Strade e autostrade (per ora: il flusso autorizzativo degli acquisti) ---------- */
async function apriStrade(){
  let d;try{d=await api("flusso_divisione")}catch(err){toast(err.message);return}
  $("strBox").innerHTML=`<div class="card" style="max-width:1000px"><h2>${esc(S.user.aziende.find(a=>a.id===S.user.aziendaId)?.nome||"")} · ${esc(d.divisione)}</h2>
    <p>Richieste d'acquisto, preventivi dei fornitori e ordini saranno costruiti su questo flusso (in preparazione).</p>
    <h3>Flusso autorizzativo degli acquisti</h3>
    ${d.passi.length?`<div class="flschema">${d.passi.map((p,i)=>`<div class="flnodo"><small>${i+1}. ${esc(TIPI_PASSO[p.tipo]||"")}</small><b>${esc(p.nome)}</b><span>${p.ruoli.map(r=>esc(d.ruoli[r]||r)).join(p.approvatori==="tutti"?" + ":" / ")}</span>${p.sogliaMin!=null||p.sogliaMax!=null?`<em>${p.sogliaMin!=null?"da "+nf.format(p.sogliaMin)+" €":""}${p.sogliaMax!=null?" fino a "+nf.format(p.sogliaMax)+" €":""}</em>`:""}${p.saltabile?`<em>saltabile${p.seSalta==="chiudi"?" → chiude":""}</em>`:""}</div>${i<d.passi.length-1?`<span class="flfreccia">→</span>`:""}`).join("")}</div>`:`<p class="note">Flusso non ancora impostato.</p>`}
    ${puoAmm()?`<p class="note">Si modifica in Amministrazione → Flussi autorizzativi.</p>`:""}</div>`;
}

/* ================= Divisione Strade e autostrade: committenti, fornitori, accordi quadro / attuativi / ODL, cantieri ================= */
const STR_TIPI={aq:"Accordo quadro",att:"Attuativo",odl:"ODL"},STR_SIGLE={aq:"AQ",att:"ATT",odl:"ODL"},STR_ORD=["aq","att","odl"];
async function strCarica(){
  S.st=await api("str_dati");
  S.stComm=new Map(S.st.committenti.map(c=>[c.id,c]));S.st.contratti.forEach(n=>n.key=`${n.tipo}:${n.id}`);S.stNodi=new Map(S.st.contratti.map(n=>[n.key,n]));
  return S.st;
}
const strNodo=k=>S.stNodi.get(k);
/* accordo quadro, attuativo e ODL collegati al cantiere (tre campi indipendenti) */
const strLivK=k=>STR_ORD.map(t=>k[t+"Id"]?strNodo(`${t}:${k[t+"Id"]}`):null).filter(Boolean);
/* livello superiore richiamato: l'attuativo richiama l'accordo quadro, l'ODL l'attuativo */
const strSopra=n=>!n?null:n.tipo==="att"&&n.aqId?strNodo(`aq:${n.aqId}`):n.tipo==="odl"&&n.attId?strNodo(`att:${n.attId}`):null;
const strCodCli=n=>n&&n.codiceCommittente?` (cliente: ${n.codiceCommittente})`:"";
/* listino valido per il cantiere: quello dell'ODL, altrimenti dell'attuativo, altrimenti dell'accordo quadro */
function strListinoDi(k){for(const t of ["odl","att","aq"]){const n=k[t+"Id"]?strNodo(`${t}:${k[t+"Id"]}`):null;if(n&&n.listinoId){const l=(S.st.listini||[]).find(x=>x.id===n.listinoId);if(l)return {l,da:n}}}return null}
const STR_MAX_RIGHE=500;

const strNodoLbl=n=>n?`${STR_SIGLE[n.tipo]} ${n.codice}`:"";
const strM=k=>S.st&&S.st.perm[k]==="M";
const strImp=()=>!!(S.st&&S.st.perm.importi);
const strEur=v=>v===null||v===undefined?"":nf.format(v)+" €";
const strNum=(v,campo)=>{const s=String(v??"").trim();if(!s)return null;const n=parseImp(s);if(isNaN(n))throw new Error(campo+" non valido");return n};
const strLiv=c=>(c&&c.livelli||STR_ORD).map(l=>`<span class="stsig st-${l}">${STR_SIGLE[l]}</span>`).join("");
const strFld=(id,lab,v,o={})=>`<label for="${id}" class="${o.wide?"wide":""}">${lab}${o.area?`<textarea id="${id}" rows="${o.rows||4}" ${o.ro?"disabled":""}>${esc(v??"")}</textarea>`
  :`<input id="${id}" value="${esc(v??"")}" ${o.type?`type="${o.type}"`:""} ${o.req?"required":""} ${o.ph?`placeholder="${esc(o.ph)}"`:""} ${o.ro?"disabled":""} ${o.max?`maxlength="${o.max}"`:""} ${o.im?`inputmode="${o.im}"`:""}>`}</label>`;
const strV=id=>($(id)?.value??"").trim();
const strOggi=()=>oggiIso();
function strErr(err){toast(err.message,7000)}
async function strApri(v){
  ["scoBox","sctBox","scaBox"].forEach(id=>$(id).innerHTML="");
  try{await strCarica()}catch(err){strErr(err);return}
  const p=S.stApri;S.stApri=null;S.stEd=null;
  if(p&&p.k==="cant"){const k=S.st.cantieri.find(x=>x.id===p.id);if(k)S.stEd={k:"cant",...clone(k)}}
  if(p&&p.k==="nodo"){const n=strNodo(p.key);if(n)S.stEd={k:"nodo",...clone(n)}}
  if(p&&p.k==="nuovoCant")S.stEd=p.E;
  if(v==="strcommittenti")renderStrComm();if(v==="strcontratti")renderStrContr();if(v==="strcantieri")renderStrCant();
}
async function strRicarica(render){try{await strCarica();render()}catch(err){strErr(err)}}

/* ---------- contatti (committenti e fornitori) ---------- */
function strContattiHtml(L,ro){
  const sc=Object.entries((S.an&&S.an.scopi)||(S.st&&S.st.scopi)||{});
  return `<div class="wide"><div class="rowflex"><b style="font-size:13px">Contatti</b>${ro?"":`<button class="btn small" type="button" data-cadd="1">+ Contatto</button>`}</div>
   <p class="note" style="margin:2px 0 6px">Spunta a cosa serve ogni contatto: gli avvisi e i documenti (ordini, preventivi, alert…) andranno alle email segnate per quello scopo.</p>
   ${L.length?`<div style="overflow:auto"><table class="simple stcont"><tr><th>Nome</th><th>Ruolo</th><th>Email</th><th>Telefono</th><th>Riceve</th><th>Note</th><th></th></tr>
   ${L.map((c,i)=>`<tr data-ci="${i}"><td><input data-cf="nome" value="${esc(c.nome)}" aria-label="Nome" ${ro?"disabled":""}></td><td><input data-cf="ruolo" value="${esc(c.ruolo)}" aria-label="Ruolo" placeholder="es. Ufficio acquisti" ${ro?"disabled":""}></td>
     <td><input data-cf="email" type="email" value="${esc(c.email)}" aria-label="Email" ${ro?"disabled":""}></td><td><input data-cf="telefono" value="${esc(c.telefono)}" aria-label="Telefono" style="width:120px" ${ro?"disabled":""}></td>
     <td><div class="flchk">${sc.map(([k,n])=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-cs="${k}" ${(c.scopi||[]).includes(k)?"checked":""} ${ro?"disabled":""}> ${esc(n)}</label>`).join("")}</div></td>
     <td><input data-cf="note" value="${esc(c.note)}" aria-label="Note" ${ro?"disabled":""}></td><td>${ro?"":`<button class="btn small danger" type="button" data-cdel="${i}" aria-label="Togli contatto">✕</button>`}</td></tr>`).join("")}</table></div>`
   :`<p class="note">Nessun contatto.</p>`}</div>`;
}
function strContattiEventi(box,rer){
  box.addEventListener("input",e=>{const t=e.target,tr=t.closest("tr[data-ci]");if(!tr||!S.stEd)return;const c=S.stEd.contatti[+tr.dataset.ci];
    if(t.dataset.cf)c[t.dataset.cf]=t.value;if(t.dataset.cs)c.scopi=t.checked?[...new Set([...(c.scopi||[]),t.dataset.cs])]:(c.scopi||[]).filter(x=>x!==t.dataset.cs)});
  box.addEventListener("click",e=>{const b=e.target.closest("button");if(!b||!S.stEd)return;
    if(b.dataset.cadd){strLeggi();S.stEd.contatti.push({nome:"",ruolo:"",email:"",telefono:"",scopi:[],note:""});rer()}
    if(b.dataset.cdel!==undefined){strLeggi();S.stEd.contatti.splice(+b.dataset.cdel,1);rer()}});
}
/* legge i campi dell'editor corrente in S.stEd (prima di ridisegnare) */
function strLeggi(){const E=S.stEd;if(!E)return;document.querySelectorAll(".view.active [data-sf]").forEach(el=>{E[el.dataset.sf]=el.type==="checkbox"?el.checked:el.value})}

/* ---------- allegati (accordi/attuativi/ODL, cantieri, fornitori) ---------- */
function strAllegati(tipo,ref){const box=$("stAll");if(!box)return;box.dataset.allbox=`${tipo}|${ref}`;box.innerHTML="<b style=\"font-size:13px\">Documenti</b>";allCarica(box)}
/* ---------- committenti ---------- */
function renderStrComm(){
  const box=$("scoBox");if(S.stEd&&S.stEd.k==="comm"){renderStrCommEd();return}
  const q=(S.stF?.coQ||"").toLowerCase(),soloAtt=S.stF?.coAtt!==false,M=strM("anagrafiche");
  const L=S.st.committenti.filter(c=>(!soloAtt||c.attivo)&&(!q||`${c.nome} ${c.partitaIva||""} ${c.citta||""}`.toLowerCase().includes(q)));
  box.innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Committenti</h2>${M?`<button class="btn primary" type="button" id="coNuovo">+ Nuovo committente</button>`:""}</div>
   <p class="note">I committenti sono i clienti dell'azienda usati nella divisione stradale: un cliente può lavorare con entrambe le divisioni senza doppioni. Per ognuno indichi quali livelli usa (accordo quadro, attuativo, ODL).</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters"><label for="coQ">Cerca<input id="coQ" type="search" value="${esc(S.stF?.coQ||"")}"></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="coAtt" ${soloAtt?"checked":""}> solo attivi</label>
     ${M&&S.st.altriClienti.length?`<label for="coAgg">Aggiungi da clienti esistenti<select id="coAgg"><option value="">— scegli un cliente —</option>${S.st.altriClienti.map(c=>`<option value="${c.id}">${esc(c.nome)}</option>`).join("")}</select></label><button class="btn" type="button" id="coAggBtn" style="align-self:flex-end">Aggiungi</button>`:""}</div></div>
   <div class="cardwide"><table class="list"><thead><tr><th>Committente</th><th>P. IVA</th><th>Città</th><th>Livelli</th><th class="num">Contatti</th><th class="num">AQ / Att. / ODL</th><th class="num">Cantieri</th><th>Anche Facility</th></tr></thead><tbody>
   ${L.map(c=>`<tr class="click" data-coid="${c.id}"><td><b>${esc(c.nome)}</b>${c.attivo?"":` <span class="pill bad">non attivo</span>`}</td><td>${esc(c.partitaIva||"")}</td><td>${esc(c.citta||"")}</td><td>${strLiv(c)}</td>
     <td class="num">${(c.contatti||[]).length||""}</td><td class="num">${c.nContratti||""}</td><td class="num">${c.nCantieri||""}</td><td>${c.ancheFacility?"Sì":""}</td></tr>`).join("")||`<tr><td colspan="8" class="empty">Nessun committente.</td></tr>`}</tbody></table></div></div>`;
}
function renderStrCommEd(){
  const E=S.stEd,ro=!strM("anagrafiche"),box=$("scoBox"),hf=S.st.haFacility;
  box.innerHTML=`<div class="card" style="max-width:1150px"><div class="rowflex"><h2 style="margin:0">${E.id?esc(E.nome):"Nuovo committente"}</h2><button class="btn back" type="button" data-stback="1">← Elenco</button></div>
   <form id="coForm" class="frm" autocomplete="off">
    <label class="wide">Ragione sociale<input data-sf="nome" value="${esc(E.nome||"")}" required maxlength="200" ${ro?"disabled":""}></label>
    ${[["partitaIva","Partita IVA"],["codiceFiscale","Codice fiscale"],["codiceSdi","Codice SDI"],["indirizzo","Indirizzo"],["cap","CAP"],["citta","Città"],["provincia","Provincia"],["telefono","Telefono"],["email","Email generale"],["pec","PEC"]]
      .map(([k,l])=>`<label>${l}<input data-sf="${k}" value="${esc(E[k]||"")}" ${ro?"disabled":""}></label>`).join("")}
    <label class="chk"><input type="checkbox" data-sf="attivo" ${E.attivo!==0?"checked":""} ${ro?"disabled":""}> Attivo</label>
    ${hf?`<label class="chk"><input type="checkbox" data-sf="ancheFacility" ${E.ancheFacility?"checked":""} ${ro||E.nFacility?"disabled":""}> È anche cliente di Facility Management${E.nFacility?` (ha ${E.nFacility} cantieri Facility)`:""}</label>`:""}
    <div class="wide"><b style="font-size:13px">Livelli usati con questo committente</b>
      <div class="flchk">${STR_ORD.map(l=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-sliv="${l}" ${(E.livelli||STR_ORD).includes(l)?"checked":""} ${ro?"disabled":""}> ${STR_TIPI[l]}</label>`).join("")}</div>
      <p class="note" style="margin:2px 0 0">L'albero segue quest'ordine: ogni livello sta sotto il precedente usato (es. AQ → Attuativo → ODL; solo Attuativo → ODL; AQ → Attuativo senza ODL). Il cantiere si collega al livello più basso disponibile.</p></div>
    <label class="wide">Note<textarea data-sf="note" rows="2" ${ro?"disabled":""}>${esc(E.note||"")}</textarea></label>
    <div id="coCont" class="wide">${strContattiHtml(E.contatti,ro)}</div>
    <div class="actions wide">${E.id?btnStorico("clienti",E.id):""}${E.id&&!ro?`<button class="btn danger" type="button" id="coTogli">${E.ancheFacility||E.nFacility?"Togli dalla divisione Strade":"Elimina committente"}</button>`:""}<button class="btn back" type="button" data-stback="1">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
}
$("scoBox").addEventListener("input",e=>{if(e.target.id==="coQ"){S.stF={...S.stF,coQ:e.target.value};renderStrComm();const q=$("coQ");q.focus();q.setSelectionRange(q.value.length,q.value.length)}});
$("scoBox").addEventListener("change",e=>{if(e.target.id==="coAtt"){S.stF={...S.stF,coAtt:e.target.checked};renderStrComm()}});
strContattiEventi($("scoBox"),()=>{$("coCont").innerHTML=strContattiHtml(S.stEd.contatti,false)});
$("scoBox").addEventListener("click",async e=>{
  const tr=e.target.closest("tr[data-coid]");if(tr){S.stEd={k:"comm",...clone(S.stComm.get(+tr.dataset.coid))};renderStrComm();scrollTo(0,0);return}
  const b=e.target.closest("button");if(!b)return;
  if(b.dataset.stback){S.stEd=null;renderStrComm();return}
  if(b.id==="coNuovo"){S.stEd={k:"comm",id:0,attivo:1,livelli:[...STR_ORD],contatti:[],ancheFacility:false};renderStrComm();return}
  if(b.id==="coAggBtn"){const id=+$("coAgg").value;if(!id){toast("Scegli il cliente");return}try{await api("str_committente_aggiungi",{clienteId:id});toast("Cliente aggiunto ai committenti");await strCarica();S.stEd={k:"comm",...clone(S.stComm.get(id))};renderStrComm()}catch(err){strErr(err)}return}
  if(b.id==="coTogli"){const E=S.stEd;if(!(await ask(E.ancheFacility||E.nFacility?`Togliere ${E.nome} dai committenti della divisione Strade? Resta cliente di Facility Management.`:`Eliminare il committente ${E.nome}?`,"Conferma")))return;
    try{const r=await api("str_committente_togli",{id:E.id});toast(r.esito==="eliminato"?"Committente eliminato":"Tolto dalla divisione Strade");S.stEd=null;strRicarica(renderStrComm)}catch(err){strErr(err)}}
});
$("scoBox").addEventListener("submit",async e=>{e.preventDefault();strLeggi();const E=S.stEd;
  E.livelli=[...document.querySelectorAll("[data-sliv]:checked")].map(x=>x.dataset.sliv);
  try{const r=await api("str_committente_salva",{...E,attivo:E.attivo?1:0,ancheFacility:E.ancheFacility?1:0});toast("Committente salvato");await strCarica();S.stEd={k:"comm",...clone(S.stComm.get(r.id))};renderStrComm()}catch(err){strErr(err)}});

/* ---------- accordi quadro, attuativi, ODL: tre elenchi separati (nessun albero) ---------- */
function strScad(n){if(!n.dataScadenza||n.stato==="concluso")return "";const g=Math.round((Date.parse(n.dataScadenza)-Date.parse(strOggi()))/864e5);
  return g<0?`<span class="pill bad">scaduto</span>`:g<=60?`<span class="pill warn">scade tra ${g} gg</span>`:""}
function renderStrContr(){
  const box=$("sctBox");if(S.stEd&&S.stEd.k==="nodo"){renderStrNodoEd();return}
  const F=S.stF||{},M=strM("contratti"),imp=strImp(),q=(F.ctQ||"").toLowerCase(),tipo=F.ctTipo||"aq";
  const L0=S.st.contratti.filter(n=>n.tipo===tipo&&(!F.ctComm||n.committenteId===+F.ctComm)&&(F.ctConclusi||n.stato!=="concluso")
    &&(!q||`${n.codice} ${n.codiceCommittente} ${n.descrizione} ${n.cig} ${n.cup} ${(strSopra(n)||{}).codice||""}`.toLowerCase().includes(q)));
  const L=L0.slice(0,STR_MAX_RIGHE);
  const nc=imp?10:8;
  const comm=S.st.committenti.filter(c=>(!F.ctComm||c.id===+F.ctComm)&&(c.livelli||STR_ORD).includes(tipo));
  const corpo=comm.map(c=>{const R=L.filter(n=>n.committenteId===c.id);if(!R.length&&(q||!F.ctComm))return "";
    return `<tr class="sthead"><td colspan="${nc}"><b>${esc(c.nome)}</b>${M?` <button class="btn small" type="button" data-ndnew="${c.id}">+ ${STR_TIPI[tipo]}</button>`:""}</td></tr>`
      +(R.map(n=>{const res=imp&&n.importo!=null?n.importo-n.stimato:null;
        return `<tr class="click" data-ndk="${n.key}"><td style="white-space:nowrap"><span class="stsig st-${n.tipo}">${STR_SIGLE[n.tipo]}</span> <b>${esc(n.codice)}</b></td>
      <td>${esc(n.codiceCommittente)}</td><td>${esc(n.descrizione)}${strSopra(n)?`<br><span class="note">${STR_SIGLE[strSopra(n).tipo]} ${esc(strSopra(n).codice)} · ${esc(strSopra(n).descrizione)}</span>`:""}</td><td class="note">${n.cig?"CIG "+esc(n.cig):""}${n.cup?`<br>CUP ${esc(n.cup)}`:""}</td>
      <td class="note" style="white-space:nowrap">${itDate(n.dataInizio)}${n.dataScadenza?" → "+itDate(n.dataScadenza):""} ${strScad(n)}</td><td>${esc(S.st.stati[n.stato]||n.stato)}</td>
      ${imp?`<td class="num">${strEur(n.importo)}</td><td class="num">${n.nCantieri?`${n.nCantieri} · ${strEur(n.stimato)}`:""}</td><td class="num ${res!=null&&res<0?"neg":""}">${res==null?"":strEur(res)}</td>`:`<td class="num">${n.nCantieri||""}</td>`}
      <td style="text-align:right">${strM("cantieri")?`<button class="btn small" type="button" data-ndcant="${n.key}" title="Nuovo cantiere collegato">+ Cantiere</button>`:""}</td></tr>`}).join("")||`<tr><td colspan="${nc}" class="empty">Nessun elemento.</td></tr>`)}).join("")
    +(L0.length>L.length?`<tr><td colspan="${nc}" class="note">Mostrati ${L.length} di ${L0.length}: usa la ricerca o il filtro per committente.</td></tr>`:"");
  const nT=t=>S.st.contratti.filter(n=>n.tipo===t&&(!F.ctComm||n.committenteId===+F.ctComm)&&(F.ctConclusi||n.stato!=="concluso")).length;
  box.innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Accordi quadro, attuativi e ODL</h2><span class="actions"><button class="btn" type="button" id="ctXlsS">Scarica Excel</button>${M?`<button class="btn primary" type="button" id="ndNuovo">+ Nuovo ${STR_TIPI[tipo]}</button>`:""}</span></div>
   <p class="note">Tre elenchi separati e indipendenti: il cantiere si collega a un accordo quadro, a un attuativo e a un ODL con tre campi distinti. ${imp?"<b>Cantieri</b> è la somma degli importi stimati dei cantieri collegati; <b>Residuo</b> = importo − cantieri.":""}</p>
   <div class="actions" style="justify-content:flex-start;margin:6px 0 10px">${STR_ORD.map(t=>`<button type="button" class="btn ${t===tipo?"primary":""}" data-cttipo="${t}">${STR_TIPI[t]} <span class="note">(${nT(t)})</span></button>`).join("")}</div>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
     <label for="ctCommS">Committente<select id="ctCommS" data-nosearch="1"><option value="">Tutti</option>${S.st.committenti.map(c=>`<option value="${c.id}" ${String(c.id)===String(F.ctComm||"")?"selected":""}>${esc(c.nome)}</option>`).join("")}</select></label>
     <label for="ctQS">Cerca<input id="ctQS" type="search" value="${esc(F.ctQ||"")}" placeholder="codice, descrizione, CIG…"></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="ctConclS" ${F.ctConclusi?"checked":""}> mostra conclusi</label></div></div>
   <div class="cardwide"><table class="list sttree"><thead><tr><th>Codice</th><th>Cod. committente</th><th>Descrizione</th><th>CIG / CUP</th><th>Periodo</th><th>Stato</th>${imp?`<th class="num">Importo</th><th class="num">Cantieri</th><th class="num">Residuo</th>`:`<th class="num">Cantieri</th>`}<th></th></tr></thead>
   <tbody>${corpo||`<tr><td colspan="${nc}" class="empty">${S.st.committenti.length?`Nessun committente usa "${STR_TIPI[tipo]}" (si imposta nella scheda del committente).`:"Nessun committente: crealo prima in Committenti."}</td></tr>`}</tbody></table></div></div>`;
}
function renderStrNodoEd(){
  const E=S.stEd,ro=!strM("contratti"),imp=strImp(),c=S.stComm.get(+E.committenteId),liv=c?c.livelli:STR_ORD;
  const cant=E.id?S.st.cantieri.filter(k=>k[E.tipo+"Id"]===E.id).slice(0,200):[];
  $("sctBox").innerHTML=`<div class="card" style="max-width:1150px"><div class="rowflex"><h2 style="margin:0">${E.id?`${STR_TIPI[E.tipo]} ${esc(E.codice)}`:`Nuovo ${STR_TIPI[E.tipo]}`}</h2><button class="btn back" type="button" data-stback="1">← Elenco</button></div>
   ${E.id&&E.aggiornato?`<p class="note">Ultima modifica ${esc(itDateTime(E.aggiornato))} ${esc(E.aggiornatoDa)}</p>`:""}
   <form id="ndForm" class="frm" autocomplete="off">
    <label>Committente<select data-sf="committenteId" id="ndComm" data-nosearch="1" ${ro?"disabled":""}><option value="">— scegli —</option>${S.st.committenti.filter(x=>(x.attivo||x.id===+E.committenteId)&&(x.livelli||STR_ORD).includes(E.tipo)).map(x=>`<option value="${x.id}" ${x.id===+E.committenteId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>
    <label>Tipo<select data-sf="tipo" id="ndTipo" data-nosearch="1" ${ro||E.id?"disabled":""}>${STR_ORD.filter(l=>!c||liv.includes(l)||l===E.tipo).map(l=>`<option value="${l}" ${l===E.tipo?"selected":""}>${STR_TIPI[l]}</option>`).join("")}</select></label>
    ${E.tipo==="att"||E.tipo==="odl"?(()=>{const pt=E.tipo==="att"?"aq":"att",f=pt+"Id",opz=S.st.contratti.filter(n=>n.tipo===pt&&n.committenteId===+E.committenteId&&(n.stato!=="concluso"||n.id===+E[f]));
      return `<label class="wide">${STR_TIPI[pt]} di riferimento<select data-sf="${f}" data-nosearch="${opz.length>30?"":"1"}" ${ro?"disabled":""}><option value="">— nessuno —</option>${opz.map(n=>`<option value="${n.id}" ${n.id===+E[f]?"selected":""}>${esc(n.codice)} · ${esc(n.descrizione)}${pt==="att"&&strSopra(n)?` (AQ ${esc(strSopra(n).codice)})`:""}</option>`).join("")}</select></label>`})():""}
    <label>Codice (nostro)<input data-sf="codice" value="${esc(E.codice||"")}" required maxlength="60" ${ro?"disabled":""}></label>
    <label>Codice del committente<input data-sf="codiceCommittente" value="${esc(E.codiceCommittente||"")}" maxlength="80" placeholder="come lo identifica il committente" ${ro?"disabled":""}></label>
    <label class="wide">Descrizione<input data-sf="descrizione" value="${esc(E.descrizione||"")}" required maxlength="255" ${ro?"disabled":""}></label>
    <label>CIG<input data-sf="cig" value="${esc(E.cig||"")}" maxlength="20" ${ro?"disabled":""}></label><label>CUP<input data-sf="cup" value="${esc(E.cup||"")}" maxlength="20" ${ro?"disabled":""}></label>
    ${imp?`<label>Importo (€)<input data-sf="importo" inputmode="decimal" value="${E.importo!=null?esc(typeof E.importo==="number"?fmtIn(E.importo):E.importo):""}" ${ro?"disabled":""}></label>`:""}
    <label>Stato<select data-sf="stato" data-nosearch="1" ${ro?"disabled":""}>${Object.entries(S.st.stati).map(([k,v])=>`<option value="${k}" ${k===(E.stato||"attivo")?"selected":""}>${v}</option>`).join("")}</select></label>
    <label>Data stipula / emissione<input type="date" data-sf="dataStipula" value="${esc(E.dataStipula||"")}" ${ro?"disabled":""}></label>
    <label>Inizio<input type="date" data-sf="dataInizio" value="${esc(E.dataInizio||"")}" ${ro?"disabled":""}></label>
    <label>Scadenza<input type="date" data-sf="dataScadenza" value="${esc(E.dataScadenza||"")}" ${ro?"disabled":""}></label>
    <label>Listino (elenco prezzi)<select data-sf="listinoId" data-nosearch="1" ${ro?"disabled":""}><option value="">— nessuno${E.tipo!=="aq"?" (vale quello del livello superiore)":""} —</option>${(S.st.listini||[]).filter(l=>l.attivo||l.id===+E.listinoId).map(l=>`<option value="${l.id}" ${l.id===+E.listinoId?"selected":""}>${esc(l.codice)} · ${esc(l.nome)}${l.ribasso?` · ribasso ${nf.format(l.ribasso)}%`:""}</option>`).join("")}</select></label>
    <label class="wide">Note<textarea data-sf="note" rows="2" ${ro?"disabled":""}>${esc(E.note||"")}</textarea></label>
    ${E.id&&imp?`<div class="wide stsum"><span>Importo <b>${strEur(E.importo)||"—"}</b></span><span>Cantieri (${E.nCantieri}) <b>${strEur(E.stimato)||"—"}</b></span>${E.importo!=null?`<span>Residuo <b class="${E.importo-E.stimato<0?"neg":""}">${strEur(E.importo-E.stimato)}</b></span>`:""}</div>`:""}
    ${cant.length?`<div class="wide"><b style="font-size:13px">Cantieri collegati</b><div class="flchk">${cant.map(k=>`<a href="#strcantieri" data-kgo="${k.id}">${esc(k.codice)} · ${esc(k.descrizione)}</a>`).join("")}</div></div>`:""}
    ${E.id?`<div class="wide" id="stAll"></div>`:`<p class="note wide">Salva per caricare i documenti (contratto, verbali, ODL in PDF…).</p>`}
    <div class="actions wide">${E.id&&!ro?`<button class="btn danger" type="button" id="ndDel">Elimina</button>`:""}${E.id&&strM("cantieri")?`<button class="btn" type="button" data-ndcant="${E.tipo}:${E.id}">+ Crea cantiere</button>`:""}<button class="btn back" type="button" data-stback="1">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
  if(E.id)strAllegati("str_"+E.tipo,E.id);
}
/* nuovo cantiere dall'accordo quadro, dall'attuativo o dall'ODL: si riportano anche i livelli superiori */
function strNuovoCantDa(n){if(!n)return;const E={k:"cant",id:0,attivo:1,committenteId:n.committenteId,areaId:S.st.areaUtente||0,descrizione:n.tipo==="odl"?n.descrizione:"",codiceCommittente:""};
  let x=n;while(x){E[x.tipo+"Id"]=x.id;x=strSopra(x)}
  // codice proposto: come nel gestionale, codice dell'ODL (o dell'attuativo) con il numero progressivo successivo
  const m=/^(\d{9})000$/.exec(n.codice||"");if(m){const pre=m[1];let mx=0;for(const k of S.st.cantieri)if(k.codice.length===12&&k.codice.startsWith(pre))mx=Math.max(mx,+k.codice.slice(9));E.codice=pre+String(mx+1).padStart(3,"0")}
  S.stApri={k:"nuovoCant",E};showView("strcantieri");scrollTo(0,0)}
function strNuovoNodo(cid,tipo){S.stEd={k:"nodo",id:0,committenteId:cid||"",tipo:tipo||"aq",stato:"attivo"};renderStrContr();scrollTo(0,0)}
$("sctBox").addEventListener("input",e=>{if(e.target.id==="ctQS"){S.stF={...S.stF,ctQ:e.target.value};renderStrContr();const q=$("ctQS");q.focus();q.setSelectionRange(q.value.length,q.value.length)}});
$("sctBox").addEventListener("change",e=>{const t=e.target;
  if(t.id==="ctCommS"){S.stF={...S.stF,ctComm:t.value};renderStrContr()}
  if(t.id==="ctConclS"){S.stF={...S.stF,ctConclusi:t.checked};renderStrContr()}
  if(t.id==="ndComm"||t.id==="ndTipo"){strLeggi();renderStrContr()}});
$("sctBox").addEventListener("click",async e=>{
  const a=e.target.closest("[data-kgo]");if(a){e.preventDefault();S.stApri={k:"cant",id:+a.dataset.kgo};showView("strcantieri");return}
  const b=e.target.closest("button");
  if(b&&b.dataset.cttipo){S.stF={...S.stF,ctTipo:b.dataset.cttipo};renderStrContr();return}
  if(b&&b.dataset.ndnew){strNuovoNodo(+b.dataset.ndnew,(S.stF||{}).ctTipo||"aq");return}
  if(b&&b.dataset.ndcant){e.stopPropagation();strNuovoCantDa(strNodo(b.dataset.ndcant));return}
  const tr=e.target.closest("tr[data-ndk]");if(tr&&!b){S.stEd={k:"nodo",...clone(strNodo(tr.dataset.ndk))};renderStrContr();scrollTo(0,0);return}
  if(!b)return;
  if(b.dataset.stback){S.stEd=null;renderStrContr();return}
  if(b.id==="ndNuovo"){const t=(S.stF||{}).ctTipo||"aq";const c=+(S.stF?.ctComm||0)||(S.st.committenti.find(x=>(x.livelli||STR_ORD).includes(t))||{}).id||0;strNuovoNodo(c,t);return}
  if(b.id==="ctXlsS")strXlsContr();
  if(b.id==="ndDel"){if(!(await ask(`Eliminare ${STR_TIPI[S.stEd.tipo]} ${S.stEd.codice} con i suoi documenti?`,"Elimina")))return;try{await api("str_contratto_elimina",{id:S.stEd.id,tipo:S.stEd.tipo});toast("Eliminato");S.stEd=null;strRicarica(renderStrContr)}catch(err){strErr(err)}}
});
$("sctBox").addEventListener("submit",async e=>{e.preventDefault();strLeggi();const E=S.stEd;
  try{const body={...E,committenteId:+E.committenteId,aqId:+E.aqId||0,attId:+E.attId||0,listinoId:+E.listinoId||0};if(strImp())body.importo=strNum(E.importo,"Importo");
    const r=await api("str_contratto_salva",body);toast("Salvato");await strCarica();S.stF={...S.stF,ctTipo:r.tipo};S.stEd={k:"nodo",...clone(strNodo(`${r.tipo}:${r.id}`))};renderStrContr()}catch(err){strErr(err)}});
function strXlsContr(){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const imp=strImp(),aoa=[["Committente","Tipo","Codice","Codice committente","Descrizione","CIG","CUP","Stipula","Inizio","Scadenza","Stato",...(imp?["Importo","Importo cantieri","Residuo"]:[]),"N. cantieri"]];
  for(const t of STR_ORD)for(const n of S.st.contratti.filter(x=>x.tipo===t))aoa.push([(S.stComm.get(n.committenteId)||{}).nome||"",STR_TIPI[n.tipo],n.codice,n.codiceCommittente,n.descrizione,n.cig,n.cup,itDate(n.dataStipula),itDate(n.dataInizio),itDate(n.dataScadenza),S.st.stati[n.stato]||n.stato,
    ...(imp?[n.importo,n.stimato,n.importo!=null?n.importo-n.stimato:null]:[]),n.nCantieri]);
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"AQ attuativi ODL");XLSX.writeFile(wb,`Accordi_attuativi_ODL_${oggiIso()}.xlsx`);
}

/* ---------- cantieri stradali ---------- */
const STR_STATI_K={dapro:"Da programmare",programmato:"Programmato",incorso:"In corso",concluso:"Concluso"};
function strStatoK(k){return k.effFine?"concluso":k.effInizio?"incorso":k.progInizio?"programmato":"dapro"}
function strRitardo(k){const o=strOggi();return (!k.effInizio&&k.progInizio&&k.progInizio<o)?"inizio in ritardo":(!k.effFine&&k.progFine&&k.progFine<o)?"fine in ritardo":""}
const strMappa=k=>k.latitudine!=null&&k.longitudine!=null?`https://www.google.com/maps?q=${k.latitudine},${k.longitudine}`:"";
function renderStrCant(){
  const box=$("scaBox");if(S.stEd&&S.stEd.k==="cant"){renderStrCantEd();return}
  const F=S.stF||{},M=strM("cantieri"),imp=strImp(),q=(F.kQ||"").toLowerCase();
  const nodoOk=k=>{if(!F.kNodo)return true;const [t,id]=F.kNodo.split(":");return k[t+"Id"]===+id};
  const L0=S.st.cantieri.filter(k=>(!F.kComm||k.committenteId===+F.kComm)&&(!F.kArea||k.areaId===+F.kArea)&&nodoOk(k)&&(!F.kStato||strStatoK(k)===F.kStato)&&(F.kTutti||k.attivo)
    &&(!q||`${k.codice} ${k.codiceProject} ${k.codiceCommittente} ${k.descrizione} ${strLivK(k).map(n=>n.codice+" "+n.codiceCommittente).join(" ")}`.toLowerCase().includes(q)));
  const L=L0.slice(0,STR_MAX_RIGHE);
  const tot=L0.reduce((s,k)=>s+(k.importoStimato||0),0);
  const per=(a,b)=>a||b?`${itDate(a)||"…"} → ${itDate(b)||"…"}`:"";
  box.innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Cantieri</h2><span class="actions">${M&&strM("contratti")&&strM("anagrafiche")?`<label class="btn" title="Elenco cantieri esportato dal gestionale: committenti, accordi quadro, attuativi, ODL e cantieri (rapportini). Ripetibile: aggiorna senza cancellare">Importa dal gestionale<input type="file" id="kImpS" accept=".xlsx,.xls" hidden></label>`:""}<button class="btn" type="button" id="kXlsS">Scarica Excel</button>${M?`<button class="btn primary" type="button" id="kNuovo">+ Nuovo cantiere</button>`:""}</span></div>
   <p class="note">Lavorazioni presso punti stradali. Ogni cantiere è del suo committente e si collega con tre campi separati ad accordo quadro, attuativo e ODL.${S.st.areaUtente?" Vedi solo i cantieri del tuo gruppo.":""}</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
     <label for="kCommS">Committente<select id="kCommS" data-nosearch="1"><option value="">Tutti</option>${S.st.committenti.map(c=>`<option value="${c.id}" ${String(c.id)===String(F.kComm||"")?"selected":""}>${esc(c.nome)}</option>`).join("")}</select></label>
     <label for="kNodoS">AQ / Attuativo / ODL<select id="kNodoS"><option value="">Tutti</option>${["aq","att"].map(t=>{const N=S.st.contratti.filter(n=>n.tipo===t&&(!F.kComm||n.committenteId===+F.kComm));return N.length?`<optgroup label="${STR_TIPI[t]}">${N.map(n=>`<option value="${n.key}" ${n.key===(F.kNodo||"")?"selected":""}>${esc(strNodoLbl(n))} · ${esc(String(n.descrizione).slice(0,40))}</option>`).join("")}</optgroup>`:""}).join("")}</select></label>
     ${S.st.areaUtente?"":`<label for="kAreaS">Gruppo<select id="kAreaS" data-nosearch="1"><option value="">Tutti</option>${S.st.aree.map(a=>`<option value="${a.id}" ${String(a.id)===String(F.kArea||"")?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label>`}
     <label for="kStatoS">Stato<select id="kStatoS" data-nosearch="1"><option value="">Tutti</option>${Object.entries(STR_STATI_K).map(([k,v])=>`<option value="${k}" ${k===F.kStato?"selected":""}>${v}</option>`).join("")}</select></label>
     <label for="kQS">Cerca<input id="kQS" type="search" value="${esc(F.kQ||"")}" placeholder="codice, descrizione…"></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="kTuttiS" ${F.kTutti?"checked":""}> anche non attivi</label></div></div>
   <div class="cardwide"><table class="list"><thead><tr><th>Codice</th><th>Cod. Project</th><th>Cod. committente</th><th>Descrizione</th><th>Committente</th><th>AQ · Attuativo · ODL</th><th>Gruppo</th>${imp?`<th class="num">Importo stimato</th>`:""}<th>Previste</th><th>Programmate</th><th>Effettive</th><th>Stato</th><th></th></tr></thead><tbody>
   ${L.map(k=>{const st=strStatoK(k),rit=strRitardo(k),m=strMappa(k);return `<tr class="click" data-kid="${k.id}"><td><b>${esc(k.codice)}</b>${k.attivo?"":` <span class="pill bad">non attivo</span>`}</td><td>${esc(k.codiceProject)}</td><td>${esc(k.codiceCommittente)}</td><td>${esc(k.descrizione)}</td>
     <td>${esc((S.stComm.get(k.committenteId)||{}).nome||"")}</td><td class="note">${strLivK(k).map(n=>`${esc(strNodoLbl(n))}${n.codiceCommittente?` <i>(${esc(n.codiceCommittente)})</i>`:""}`).join("<br>")}</td><td>${esc(k.area)}</td>${imp?`<td class="num">${strEur(k.importoStimato)}</td>`:""}
     <td class="note" style="white-space:nowrap">${per(k.prevInizio,k.prevFine)}</td><td class="note" style="white-space:nowrap">${per(k.progInizio,k.progFine)}</td><td class="note" style="white-space:nowrap">${per(k.effInizio,k.effFine)}</td>
     <td><span class="pill stk-${st}">${STR_STATI_K[st]}</span>${rit?` <span class="pill warn">${rit}</span>`:""}</td><td>${m?`<a href="${m}" target="_blank" rel="noopener" title="Apri sulla mappa" data-nomap="1">📍</a>`:""}</td></tr>`}).join("")||`<tr><td colspan="${imp?13:12}" class="empty">Nessun cantiere.</td></tr>`}</tbody>
   ${imp&&L.length?`<tfoot><tr><td colspan="7"><b>${L0.length} cantieri</b></td><td class="num"><b>${strEur(tot)}</b></td><td colspan="5"></td></tr></tfoot>`:""}</table></div>
   ${L0.length>L.length?`<p class="note">Mostrati ${L.length} di ${L0.length} cantieri: usa la ricerca o i filtri.</p>`:""}</div>`;
}
function strLivelliSel(E,ro){
  const c=S.stComm.get(+E.committenteId);if(!c)return `<p class="note wide">Scegli il committente per collegare il cantiere ad accordo quadro, attuativo e ODL.</p>`;
  const liv=c.livelli||STR_ORD,out=[];
  for(const l of liv){const sel=+E[l+"Id"]||0;
    let opts=S.st.contratti.filter(n=>n.committenteId===c.id&&n.tipo===l&&(n.stato!=="concluso"||n.id===sel));
    if(l==="att"&&+E.aqId)opts=opts.filter(n=>!n.aqId||n.aqId===+E.aqId||n.id===sel);
    if(l==="odl"&&+E.attId)opts=opts.filter(n=>!n.attId||n.attId===+E.attId||n.id===sel);
    const tanti=opts.length>300,mostra=tanti?opts.filter(n=>n.id===sel):opts,n=sel?strNodo(`${l}:${sel}`):null;
    out.push(`<label>${STR_TIPI[l]}${n&&n.codiceCommittente?` <small class="note">cod. cliente ${esc(n.codiceCommittente)}</small>`:""}<select data-sf="${l}Id" data-klv="${l}" data-nosearch="${opts.length>20?"":"1"}" ${ro?"disabled":""}><option value="">— nessuno —</option>${mostra.map(x=>`<option value="${x.id}" ${x.id===sel?"selected":""}>${esc(x.codice)} · ${esc(x.descrizione)}${x.codiceCommittente?" ("+esc(x.codiceCommittente)+")":""}</option>`).join("")}</select>${tanti?`<small class="note">${opts.length} elementi: scegli prima ${l==="odl"?"l'attuativo":"l'accordo quadro"} oppure cerca qui sotto</small><input data-klvq="${l}" placeholder="cerca codice o ODL del cliente…">`:""}</label>`)}
  const li=strListinoDi(E);
  out.push(`<p class="note wide" style="margin:0">${li?`Listino: <b>${esc(li.l.codice)} · ${esc(li.l.nome)}</b>${li.l.ribasso?` · ribasso ${nf.format(li.l.ribasso)}%`:""} (da ${STR_TIPI[li.da.tipo]} ${esc(li.da.codice)})`:"Nessun listino collegato ad accordo quadro, attuativo o ODL."}</p>`);
  return out.join("");
}
function renderStrCantEd(){
  const E=S.stEd,ro=!strM("cantieri"),imp=strImp(),m=strMappa(E);
  const d=(p,n)=>`<tr><td>${n}</td><td><input type="date" data-sf="${p}Inizio" value="${esc(E[p+"Inizio"]||"")}" aria-label="${n}: inizio" ${ro?"disabled":""}></td><td><input type="date" data-sf="${p}Fine" value="${esc(E[p+"Fine"]||"")}" aria-label="${n}: fine" ${ro?"disabled":""}></td></tr>`;
  $("scaBox").innerHTML=`<div class="card" style="max-width:1150px"><div class="rowflex"><h2 style="margin:0">${E.id?`Cantiere ${esc(E.codice)}`:"Nuovo cantiere"}</h2><button class="btn back" type="button" data-stback="1">← Elenco</button></div>
   ${E.id?`<p class="note">Stato: <b>${STR_STATI_K[strStatoK(E)]}</b>${strRitardo(E)?` · <span class="pill warn">${strRitardo(E)}</span>`:""}${E.aggiornato?` · ultima modifica ${esc(itDateTime(E.aggiornato))} ${esc(E.aggiornatoDa)}`:""}</p>`:""}
   <form id="kForm" class="frm" autocomplete="off">
    <label>Codice<input data-sf="codice" value="${esc(E.codice||"")}" required maxlength="40" ${ro?"disabled":""}></label>
    <label>Codice Project<input data-sf="codiceProject" value="${esc(E.codiceProject||"")}" maxlength="40" ${ro?"disabled":""}></label>
    <label>Codice del committente<input data-sf="codiceCommittente" value="${esc(E.codiceCommittente||"")}" maxlength="80" ${ro?"disabled":""}></label>
    <label class="wide">Descrizione<input data-sf="descrizione" value="${esc(E.descrizione||"")}" required maxlength="255" placeholder="es. A14 km 120+300 carreggiata nord" ${ro?"disabled":""}></label>
    <label class="wide">Descrizione lunga<textarea data-sf="descrizioneLunga" rows="4" ${ro?"disabled":""}>${esc(E.descrizioneLunga||"")}</textarea></label>
    <label>Latitudine<input data-sf="latitudine" id="kLat" inputmode="decimal" value="${E.latitudine!=null?esc(String(E.latitudine)):""}" placeholder="es. 44.4183 (o incolla «lat, long»)" ${ro?"disabled":""}></label>
    <label>Longitudine<input data-sf="longitudine" id="kLng" inputmode="decimal" value="${E.longitudine!=null?esc(String(E.longitudine)):""}" placeholder="es. 12.2035" ${ro?"disabled":""}></label>
    <p class="note" style="align-self:end" id="kMap">${m?`<a href="${m}" target="_blank" rel="noopener">📍 Apri sulla mappa</a>`:"Coordinate in gradi decimali (WGS84)."}</p>
    <label>Committente<select data-sf="committenteId" id="kComm" data-nosearch="1" required ${ro?"disabled":""}><option value="">— scegli —</option>${S.st.committenti.filter(c=>c.attivo||c.id===+E.committenteId).map(c=>`<option value="${c.id}" ${c.id===+E.committenteId?"selected":""}>${esc(c.nome)}</option>`).join("")}</select></label>
    <div class="wide frm" id="kLiv" style="padding:0">${strLivelliSel(E,ro)}</div>
    <label>Gruppo<select data-sf="areaId" data-nosearch="1" ${ro||S.st.areaUtente?"disabled":""}><option value="0">— nessuno —</option>${S.st.aree.map(a=>`<option value="${a.id}" ${a.id===(+E.areaId||S.st.areaUtente)?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label>
    ${imp?`<label>Importo stimato (€)<input data-sf="importoStimato" inputmode="decimal" value="${E.importoStimato!=null?esc(typeof E.importoStimato==="number"?fmtIn(E.importoStimato):E.importoStimato):""}" ${ro?"disabled":""}></label>`:""}
    <label class="chk"><input type="checkbox" data-sf="attivo" ${E.attivo!==0?"checked":""} ${ro?"disabled":""}> Attivo</label>
    <div class="wide"><table class="simple stdate"><tr><th>Date</th><th>Inizio</th><th>Fine</th></tr>${d("prev","Previste")}${d("prog","Programmate")}${d("eff","Effettive")}</table></div>
    <label class="wide">Note<textarea data-sf="note" rows="2" ${ro?"disabled":""}>${esc(E.note||"")}</textarea></label>
    ${E.id?`<div class="wide" id="kPrest"><b style="font-size:13px">Documenti prestazione</b> <span class="note">caricamento…</span></div>`:""}
    ${E.id?`<div class="wide" id="stAll"></div>`:`<p class="note wide">Salva il cantiere per caricare i documenti (foto, verbali, planimetrie, KML…).</p>`}
    <div class="actions wide">${E.id?btnStorico("str_cantieri",E.id):""}${E.id&&!ro?`<button class="btn danger" type="button" id="kDel">Elimina cantiere</button>`:""}<button class="btn back" type="button" data-stback="1">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
  if(E.id){strAllegati("str_cantiere",E.id);if(puoV("str_prestazioni"))psDelCantiere(E.id);else $("kPrest").remove()}
}
$("scaBox").addEventListener("input",e=>{const t=e.target;
  if(t.dataset.klvq){const l=t.dataset.klvq,q=t.value.trim().toLowerCase(),E=S.stEd,sel=t.closest("label").querySelector("select");if(q.length<2)return;
    const opts=S.st.contratti.filter(n=>n.committenteId===+E.committenteId&&n.tipo===l&&`${n.codice} ${n.codiceCommittente} ${n.descrizione}`.toLowerCase().includes(q)).slice(0,100);
    sel.innerHTML=`<option value="">— ${opts.length} trovati: scegli —</option>`+opts.map(x=>`<option value="${x.id}">${esc(x.codice)} · ${esc(x.descrizione)}${x.codiceCommittente?" ("+esc(x.codiceCommittente)+")":""}</option>`).join("");return}
  if(t.id==="kQS"){S.stF={...S.stF,kQ:t.value};renderStrCant();const q=$("kQS");q.focus();q.setSelectionRange(q.value.length,q.value.length)}
  if(t.id==="kLat"||t.id==="kLng"){const m=t.value.match(/^\s*(-?\d+(?:[.,]\d+)?)\s*[,;\s]\s*(-?\d+(?:[.,]\d+)?)\s*$/);if(m&&t.id==="kLat"){$("kLat").value=m[1].replace(",",".");$("kLng").value=m[2].replace(",",".")}
    const la=+$("kLat").value.replace(",","."),lo=+$("kLng").value.replace(",",".");$("kMap").innerHTML=$("kLat").value&&$("kLng").value&&!isNaN(la)&&!isNaN(lo)?`<a href="https://www.google.com/maps?q=${la},${lo}" target="_blank" rel="noopener">📍 Apri sulla mappa</a>`:"Coordinate in gradi decimali (WGS84)."}});
$("scaBox").addEventListener("change",e=>{const t=e.target,F=S.stF||{};
  const fl={kCommS:"kComm",kNodoS:"kNodo",kAreaS:"kArea",kStatoS:"kStato"};if(fl[t.id]){S.stF={...F,[fl[t.id]]:t.value,...(t.id==="kCommS"?{kNodo:""}:{})};renderStrCant();return}
  if(t.id==="kTuttiS"){S.stF={...F,kTutti:t.checked};renderStrCant();return}
  if(t.id==="kImpS"&&t.files[0]){strImportaGestionale(t.files[0]);t.value="";return}
  if(t.id==="kComm"){strLeggi();STR_ORD.forEach(l=>S.stEd[l+"Id"]=0);$("kLiv").innerHTML=strLivelliSel(S.stEd,false);return}
  if(t.dataset.klv){strLeggi();const E=S.stEd,l=t.dataset.klv,n=+t.value?strNodo(`${l}:${+t.value}`):null;
    // scegliendo un livello si riportano quelli superiori; cambiando un livello superiore si tolgono quelli inferiori non coerenti
    let x=n?strSopra(n):null;while(x){E[x.tipo+"Id"]=x.id;x=strSopra(x)}
    if(l==="aq"){const a=+E.attId?strNodo(`att:${+E.attId}`):null;if(a&&a.aqId&&a.aqId!==+E.aqId)E.attId=0}
    if(l!=="odl"){const o=+E.odlId?strNodo(`odl:${+E.odlId}`):null;if(o&&o.attId&&o.attId!==+E.attId)E.odlId=0}
    $("kLiv").innerHTML=strLivelliSel(E,false)}});
$("scaBox").addEventListener("click",async e=>{
  if(e.target.closest("[data-nomap]"))return;
  const tr=e.target.closest("tr[data-kid]");if(tr){S.stEd={k:"cant",...clone(S.st.cantieri.find(k=>k.id===+tr.dataset.kid))};renderStrCant();scrollTo(0,0);return}
  const b=e.target.closest("button");if(!b)return;
  if(b.dataset.stback){S.stEd=null;renderStrCant();return}
  if(b.dataset.psnuova){psNuova(+b.dataset.psnuova);return}
  if(b.dataset.psapri){psApriDoc(+b.dataset.psapri);return}
  if(b.id==="kNuovo"){const F=S.stF||{};const [nt,ni]=(F.kNodo||":").split(":");S.stEd={k:"cant",id:0,attivo:1,committenteId:+F.kComm||0,...(nt?{[nt+"Id"]:+ni}:{}),areaId:S.st.areaUtente||+F.kArea||0};renderStrCant();scrollTo(0,0);return}
  if(b.id==="kXlsS")strXlsCant();
  if(b.id==="kDel"){if(!(await ask(`Eliminare il cantiere ${S.stEd.codice} con i suoi documenti?`,"Elimina")))return;try{await api("str_cantiere_elimina",{id:S.stEd.id});toast("Cantiere eliminato");S.stEd=null;strRicarica(renderStrCant)}catch(err){strErr(err)}}
});
$("scaBox").addEventListener("submit",async e=>{e.preventDefault();strLeggi();const E=S.stEd;
  try{const body={...E,committenteId:+E.committenteId,aqId:+E.aqId||0,attId:+E.attId||0,odlId:+E.odlId||0,areaId:+E.areaId||0,attivo:E.attivo?1:0,latitudine:String(E.latitudine??"").replace(",","."),longitudine:String(E.longitudine??"").replace(",",".")};
    if(strImp())body.importoStimato=strNum(E.importoStimato,"Importo stimato");
    const r=await api("str_cantiere_salva",body);toast("Cantiere salvato");await strCarica();S.stEd={k:"cant",...clone(S.st.cantieri.find(k=>k.id===r.id))};renderStrCant()}catch(err){strErr(err)}});
/* importazione dell'elenco cantieri del gestionale (colonne: cliente, descrizione, P.IVA, C.F., località, provincia, indirizzo, livello 1-4, Cod.Cantiere, Descr.Cantiere, n. rapportino, ODL cliente) */
async function strImportaGestionale(file){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  let rows;try{const wb=XLSX.read(await file.arrayBuffer(),{type:"array"});rows=XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]],{header:1,raw:false,defval:""})}catch(err){toast("File non leggibile: "+err.message,7000);return}
  const h=(rows[0]||[]).map(x=>String(x).toLowerCase());
  if(!h[7]||!h[7].includes("livello")||!h[11]||!h[11].includes("cantiere")){toast("Il file non ha le colonne attese (cliente … livello 1-4, Cod.Cantiere, Descr.Cantiere…).",8000);return}
  rows=rows.slice(1).filter(r=>r&&r[0]);
  if(!(await ask(`Importare ${rows.length} righe? Si creano o aggiornano committenti, accordi quadro, attuativi, ODL e cantieri. Non si cancella nulla.`,"Importa")))return;
  const T={righe:0,committenti_nuovi:0,aq:0,att:0,odl:0,cantieri_nuovi:0,cantieri_aggiornati:0,saltate:0};
  for(let i=0;i<rows.length;i+=2500){toast(`Importazione: ${Math.min(i+2500,rows.length)} di ${rows.length} righe…`,60000);
    try{const r=await api("str_importa",{righe:rows.slice(i,i+2500)});for(const k in T)T[k]+=r[k]||0}catch(err){toast("Importazione interrotta: "+err.message,10000);break}}
  toast(`Importate ${T.righe} righe: ${T.committenti_nuovi} committenti nuovi, ${T.aq} accordi quadro, ${T.att} attuativi, ${T.odl} ODL nuovi; cantieri ${T.cantieri_nuovi} nuovi e ${T.cantieri_aggiornati} aggiornati${T.saltate?`; ${T.saltate} righe saltate`:""}.`,12000);
  strRicarica(renderStrCant);
}
function strXlsCant(){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const imp=strImp(),aoa=[["Codice","Codice Project","Codice committente","Descrizione","Descrizione lunga","Committente","Accordo quadro","Attuativo","ODL","ODL del cliente","Gruppo","Latitudine","Longitudine",...(imp?["Importo stimato"]:[]),
    "Inizio previsto","Fine prevista","Inizio programmato","Fine programmata","Inizio effettivo","Fine effettiva","Stato","Attivo"]];
  for(const k of S.st.cantieri){const c={};strLivK(k).forEach(n=>c[n.tipo]=n.codice);
    aoa.push([k.codice,k.codiceProject,k.codiceCommittente,k.descrizione,k.descrizioneLunga,(S.stComm.get(k.committenteId)||{}).nome||"",c.aq||"",c.att||"",c.odl||"",(strLivK(k).find(n=>n.tipo==="odl")||{}).codiceCommittente||"",k.area,k.latitudine,k.longitudine,...(imp?[k.importoStimato]:[]),
      itDate(k.prevInizio),itDate(k.prevFine),itDate(k.progInizio),itDate(k.progFine),itDate(k.effInizio),itDate(k.effFine),STR_STATI_K[strStatoK(k)],k.attivo?"Sì":"No"])}
  const ws=XLSX.utils.aoa_to_sheet(aoa),wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,"Cantieri");XLSX.writeFile(wb,`Cantieri_strade_${oggiIso()}.xlsx`);
}

/* ---------- elenco prezzi (voci distinte dagli articoli di magazzino) e listini con ribasso ---------- */
async function sprApri(){try{S.spr=await api("str_prezzi");if(!S.st)await strCarica()}catch(err){strErr(err);return}renderSpr()}
const sprNetto=(p,r)=>p==null?null:Math.round(p*(1-(r||0)/100)*10000)/10000;
const eurP=v=>v==null||v===""?"":new Intl.NumberFormat("it-IT",{minimumFractionDigits:2,maximumFractionDigits:4}).format(v)+" €";
function renderSpr(){
  const box=$("sprBox"),P=S.spr,M=P.modifica,tab=S.sprTab||"listini";
  if(S.sprEd){renderSprListino();return}
  const q=(S.sprQ||"").toLowerCase();
  const head=`<div class="card"><div class="rowflex"><h2 style="margin:0">Elenco prezzi e listini</h2><span class="actions">${M&&tab==="listini"?`<button class="btn primary" type="button" id="sprNuovoL">+ Nuovo listino</button>`:""}${M&&tab==="voci"?`<button class="btn primary" type="button" id="sprNuovaV">+ Nuova voce</button>`:""}</span></div>
   <p class="note">Le <b>voci di elenco prezzi</b> sono distinte dagli articoli di magazzino. Un <b>listino</b> dà il prezzo alle voci e ha la <b>% di ribasso</b> (prezzo netto = prezzo × (1 − ribasso)); si collega ad accordi quadro, attuativi o ODL e vale per i loro cantieri (prima quello dell'ODL, poi dell'attuativo, poi dell'accordo quadro).</p>
   <div class="actions" style="justify-content:flex-start;margin:6px 0 10px"><button type="button" class="btn ${tab==="listini"?"primary":""}" data-sprtab="listini">Listini (${P.listini.length})</button><button type="button" class="btn ${tab==="voci"?"primary":""}" data-sprtab="voci">Voci (${P.voci.length})</button>
     <input id="sprQ" type="search" value="${esc(S.sprQ||"")}" placeholder="cerca…" style="margin-left:10px"></div>`;
  if(tab==="listini"){
    const L=P.listini.filter(l=>!q||`${l.codice} ${l.nome}`.toLowerCase().includes(q));
    box.innerHTML=head+`<div class="cardwide"><table class="list"><thead><tr><th>Codice</th><th>Nome</th><th>Committente</th><th class="num">Ribasso</th><th class="num">Voci</th><th>Collegato a</th></tr></thead><tbody>
      ${L.map(l=>`<tr class="click" data-sprl="${l.id}"><td><b>${esc(l.codice)}</b>${l.attivo?"":` <span class="pill bad">non attivo</span>`}</td><td>${esc(l.nome)}</td><td>${esc((S.stComm.get(l.committenteId)||{}).nome||"")}</td><td class="num">${nf.format(l.ribasso)}%</td><td class="num">${l.nVoci}</td>
        <td class="note">${l.collegati.slice(0,6).map(c=>`${STR_SIGLE[c.tipo]} ${esc(c.codice)}`).join(", ")}${l.collegati.length>6?` e altri ${l.collegati.length-6}`:""}</td></tr>`).join("")||`<tr><td colspan="6" class="empty">Nessun listino.</td></tr>`}</tbody></table></div></div>`;
  }else{
    const L0=P.voci.filter(v=>!q||`${v.codice} ${v.descrizione}`.toLowerCase().includes(q)),L=L0.slice(0,STR_MAX_RIGHE),ed=S.sprVoce;
    box.innerHTML=head+(ed?`<form id="sprVForm" class="frm" style="margin-bottom:10px;border:1px solid var(--line);border-radius:10px;padding:10px">
      <label>Codice<input id="svCod" value="${esc(ed.codice||"")}" required maxlength="40" ${M?"":"disabled"}></label><label>Unità di misura<input id="svUm" value="${esc(ed.um||"")}" maxlength="12" ${M?"":"disabled"}></label>
      <label class="chk"><input type="checkbox" id="svAtt" ${ed.attivo!==0?"checked":""} ${M?"":"disabled"}> Attiva</label>
      <label class="wide">Descrizione<textarea id="svDesc" rows="4" required ${M?"":"disabled"}>${esc(ed.descrizione||"")}</textarea></label>
      <label class="wide">Note<input id="svNote" value="${esc(ed.note||"")}" ${M?"":"disabled"}></label>
      <div class="actions wide">${ed.id&&M?`<button class="btn danger" type="button" id="svDel">Elimina</button>`:""}<button class="btn" type="button" id="svAnn">Chiudi</button>${M?`<button class="btn primary" type="submit">Salva</button>`:""}</div></form>`:"")
      +`<div class="cardwide"><table class="list"><thead><tr><th>Codice</th><th>Descrizione</th><th>U.M.</th><th class="num">Listini</th></tr></thead><tbody>
      ${L.map(v=>`<tr class="click" data-sprv="${v.id}"><td><b>${esc(v.codice)}</b>${v.attivo?"":` <span class="pill bad">non attiva</span>`}</td><td>${esc(v.descrizione.slice(0,220))}${v.descrizione.length>220?"…":""}</td><td>${esc(v.um)}</td><td class="num">${v.nListini}</td></tr>`).join("")||`<tr><td colspan="4" class="empty">Nessuna voce.</td></tr>`}</tbody></table></div>
      ${L0.length>L.length?`<p class="note">Mostrate ${L.length} di ${L0.length}: usa la ricerca.</p>`:""}</div>`;
  }
}
async function sprApriListino(id){
  const l=id?S.spr.listini.find(x=>x.id===id):{id:0,codice:"",nome:"",committenteId:0,ribasso:0,note:"",attivo:1,collegati:[]};
  let righe=[];if(id){try{righe=(await api("str_listino",undefined,`&id=${id}`)).righe}catch(err){strErr(err);return}}
  S.sprEd={...clone(l),righe};renderSpr();scrollTo(0,0)}
function renderSprListino(){
  const E=S.sprEd,M=S.spr.modifica,ro=!M,rib=+String(E.ribasso).replace(",",".")||0,q=(S.sprRq||"").toLowerCase();
  const R0=E.righe.filter(r=>!q||`${r.codice} ${r.descrizione}`.toLowerCase().includes(q)),R=R0.slice(0,STR_MAX_RIGHE);
  $("sprBox").innerHTML=`<div class="card" style="max-width:1200px"><div class="rowflex"><h2 style="margin:0">${E.id?`Listino ${esc(E.codice)}`:"Nuovo listino"}</h2><button class="btn back" type="button" id="slBack">← Elenco</button></div>
   ${E.id&&E.aggiornato?`<p class="note">Ultima modifica ${esc(itDateTime(E.aggiornato))} ${esc(E.aggiornatoDa)}</p>`:""}
   <form id="slForm" class="frm" autocomplete="off">
    <label>Codice<input id="slCod" value="${esc(E.codice)}" required maxlength="40" ${ro?"disabled":""}></label>
    <label class="wide">Nome<input id="slNome" value="${esc(E.nome)}" required maxlength="200" ${ro?"disabled":""}></label>
    <label>Committente<select id="slComm" data-nosearch="1" ${ro?"disabled":""}><option value="">— tutti —</option>${S.st.committenti.map(c=>`<option value="${c.id}" ${c.id===+E.committenteId?"selected":""}>${esc(c.nome)}</option>`).join("")}</select></label>
    <label>Ribasso %<input id="slRib" inputmode="decimal" value="${esc(String(E.ribasso).replace(".",","))}" ${ro?"disabled":""}></label>
    <label class="chk"><input type="checkbox" id="slAtt" ${E.attivo?"checked":""} ${ro?"disabled":""}> Attivo</label>
    <label class="wide">Note<input id="slNote" value="${esc(E.note||"")}" ${ro?"disabled":""}></label>
    <div class="wide"><b style="font-size:13px">Collegato a</b> <span class="note">(i cantieri di questi elementi usano il listino)</span>
      <div class="flchk" style="margin:4px 0">${E.collegati.map((c,i)=>`<span class="pill">${STR_SIGLE[c.tipo]} ${esc(c.codice)} · ${esc(String(c.descrizione).slice(0,40))}${ro?"":` <a href="#" data-slcol="${i}" title="Scollega">✕</a>`}</span>`).join("")||`<span class="note">nessuno</span>`}</div>
      ${ro?"":`<input id="slColQ" placeholder="collega: cerca accordo quadro, attuativo o ODL (codice o descrizione)…" style="width:420px"><div id="slColR" class="flchk"></div>`}</div>
    <div class="wide"><div class="rowflex"><b style="font-size:13px">Prezzi (${E.righe.length} voci)</b><span class="actions">${ro?"":`<label class="btn small" title="Excel con colonne: codice, descrizione, unità di misura, prezzo (le voci mancanti si creano)">Importa da Excel<input type="file" id="slImp" accept=".xlsx,.xls,.csv" hidden></label>`}<input id="slRq" type="search" value="${esc(S.sprRq||"")}" placeholder="cerca voce…"></span></div>
      <div style="overflow:auto;max-height:60vh"><table class="list"><thead><tr><th>Codice</th><th>Descrizione</th><th>U.M.</th><th class="num">Prezzo</th><th class="num">Netto (−${nf.format(rib)}%)</th><th></th></tr></thead><tbody>
      ${R.map(r=>`<tr><td><b>${esc(r.codice)}</b></td><td class="note" title="${esc(r.descrizione)}">${esc(r.descrizione.slice(0,160))}${r.descrizione.length>160?"…":""}</td><td>${esc(r.um)}</td>
        <td class="num"><input data-slp="${r.voceId}" inputmode="decimal" value="${esc(String(r.prezzo).replace(".",","))}" style="width:90px;text-align:right" ${ro?"disabled":""}></td><td class="num">${eurP(sprNetto(r.prezzo,rib))}</td>
        <td>${ro?"":`<button class="btn small danger" type="button" data-sldel="${r.voceId}" title="Togli dal listino">✕</button>`}</td></tr>`).join("")||`<tr><td colspan="6" class="empty">Nessun prezzo: importa da Excel o aggiungi una voce.</td></tr>`}</tbody></table></div>
      ${R0.length>R.length?`<p class="note">Mostrate ${R.length} di ${R0.length}: usa la ricerca.</p>`:""}
      ${ro?"":`<div style="margin-top:6px"><input id="slAddQ" placeholder="aggiungi voce: cerca codice o descrizione…" style="width:420px"><div id="slAddR" class="flchk"></div></div>`}</div>
    <div class="actions wide">${E.id&&!ro?`<button class="btn danger" type="button" id="slDel">Elimina listino</button>`:""}<button class="btn back" type="button" id="slBack2">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
}
function sprLeggi(){const E=S.sprEd;if(!E||!$("slCod"))return;E.codice=$("slCod").value;E.nome=$("slNome").value;E.committenteId=+$("slComm").value||0;E.ribasso=$("slRib").value;E.attivo=$("slAtt").checked?1:0;E.note=$("slNote").value;
  document.querySelectorAll("[data-slp]").forEach(i=>{const r=E.righe.find(x=>x.voceId===+i.dataset.slp);if(r){const n=parseImp(i.value);if(!isNaN(n))r.prezzo=n}})}
$("sprBox").addEventListener("input",e=>{const t=e.target;
  if(t.id==="sprQ"){S.sprQ=t.value;renderSpr();const x=$("sprQ");x.focus();x.setSelectionRange(x.value.length,x.value.length);return}
  if(t.id==="slRq"){sprLeggi();S.sprRq=t.value;renderSprListino();const x=$("slRq");x.focus();x.setSelectionRange(x.value.length,x.value.length);return}
  if(t.id==="slColQ"){const q=t.value.trim().toLowerCase();$("slColR").innerHTML=q.length<2?"":S.st.contratti.filter(n=>`${n.codice} ${n.codiceCommittente} ${n.descrizione}`.toLowerCase().includes(q)).slice(0,30).map(n=>`<button class="btn small" type="button" data-slcadd="${n.key}">${STR_SIGLE[n.tipo]} ${esc(n.codice)} · ${esc(String(n.descrizione).slice(0,40))}</button>`).join("");return}
  if(t.id==="slAddQ"){const q=t.value.trim().toLowerCase(),gia=new Set(S.sprEd.righe.map(r=>r.voceId));$("slAddR").innerHTML=q.length<2?"":S.spr.voci.filter(v=>!gia.has(v.id)&&`${v.codice} ${v.descrizione}`.toLowerCase().includes(q)).slice(0,30).map(v=>`<button class="btn small" type="button" data-sladd="${v.id}">${esc(v.codice)} · ${esc(v.descrizione.slice(0,50))}</button>`).join("");return}});
$("sprBox").addEventListener("change",async e=>{const t=e.target;
  if(t.id==="slRib"){sprLeggi();setTimeout(renderSprListino,0);return}
  if(t.id==="slImp"&&t.files[0]){const f=t.files[0];t.value="";const E=S.sprEd;
    if(!E.id){toast("Salva prima il listino, poi importa i prezzi.");return}
    let rows;try{const wb=XLSX.read(await f.arrayBuffer(),{type:"array"});rows=XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]],{header:1,raw:true,defval:""})}catch(err){toast("File non leggibile: "+err.message,7000);return}
    rows=rows.filter(r=>r&&String(r[0]).trim()&&r[3]!==""&&!isNaN(typeof r[3]==="number"?r[3]:parseImp(String(r[3]))));
    if(!rows.length){toast("Nessuna riga valida: servono le colonne codice, descrizione, unità di misura, prezzo.",8000);return}
    try{const r=await api("str_listino_importa",{id:E.id,righe:rows.map(r=>[r[0],r[1],r[2],typeof r[3]==="number"?r[3]:parseImp(String(r[3]))])});
      toast(`Importate ${r.prezzi} righe (${r.voci_nuove} voci nuove)`,7000);S.spr=await api("str_prezzi");await sprApriListino(E.id)}catch(err){strErr(err)}}});
$("sprBox").addEventListener("click",async e=>{const t=e.target,b=t.closest("button,a,tr");if(!b)return;
  if(b.dataset.sprtab){S.sprTab=b.dataset.sprtab;S.sprVoce=null;renderSpr();return}
  if(b.dataset.sprl){sprApriListino(+b.dataset.sprl);return}
  if(b.dataset.sprv){S.sprVoce=clone(S.spr.voci.find(v=>v.id===+b.dataset.sprv));renderSpr();scrollTo(0,0);return}
  if(b.id==="sprNuovaV"){S.sprVoce={id:0,attivo:1};renderSpr();return}
  if(b.id==="sprNuovoL"){sprApriListino(0);return}
  if(b.id==="svAnn"){S.sprVoce=null;renderSpr();return}
  if(b.id==="svDel"){if(!(await ask("Eliminare la voce?","Elimina")))return;try{await api("str_voce_elimina",{id:S.sprVoce.id});S.sprVoce=null;sprApri()}catch(err){strErr(err)}return}
  if(b.id==="slBack"||b.id==="slBack2"){S.sprEd=null;S.sprRq="";renderSpr();return}
  if(b.dataset.slcol!==undefined){e.preventDefault();sprLeggi();S.sprEd.collegati.splice(+b.dataset.slcol,1);renderSprListino();return}
  if(b.dataset.slcadd){sprLeggi();const n=strNodo(b.dataset.slcadd);if(n&&!S.sprEd.collegati.some(c=>c.tipo===n.tipo&&c.id===n.id))S.sprEd.collegati.push({tipo:n.tipo,id:n.id,codice:n.codice,descrizione:n.descrizione});renderSprListino();return}
  if(b.dataset.sladd){sprLeggi();const v=S.spr.voci.find(x=>x.id===+b.dataset.sladd);if(v)S.sprEd.righe.push({voceId:v.id,codice:v.codice,descrizione:v.descrizione,um:v.um,prezzo:0});renderSprListino();return}
  if(b.dataset.sldel){sprLeggi();S.sprEd.righe=S.sprEd.righe.filter(r=>r.voceId!==+b.dataset.sldel);renderSprListino();return}
  if(b.id==="slDel"){if(!(await ask(`Eliminare il listino ${S.sprEd.codice} con i suoi prezzi?`,"Elimina")))return;try{await api("str_listino_elimina",{id:S.sprEd.id});S.sprEd=null;await sprApri();await strCarica()}catch(err){strErr(err)}return}});
$("sprBox").addEventListener("submit",async e=>{e.preventDefault();
  if(e.target.id==="sprVForm"){const v=S.sprVoce;try{await api("str_voce_salva",{id:v.id||0,codice:$("svCod").value,um:$("svUm").value,descrizione:$("svDesc").value,note:$("svNote").value,attivo:$("svAtt").checked});toast("Voce salvata");S.sprVoce=null;sprApri()}catch(err){strErr(err)}return}
  sprLeggi();const E=S.sprEd;
  try{const r=await api("str_listino_salva",{id:E.id,codice:E.codice,nome:E.nome,committenteId:E.committenteId,ribasso:parseImp(String(E.ribasso))||0,note:E.note,attivo:E.attivo,
      righe:E.righe.map(x=>({voceId:x.voceId,prezzo:x.prezzo})),collegati:E.collegati.map(c=>({tipo:c.tipo,id:c.id}))});
    toast("Listino salvato");S.spr=await api("str_prezzi");await strCarica();await sprApriListino(r.id)}catch(err){strErr(err)}});

/* ---------- mezzi e attrezzature ---------- */
async function srsApri(){try{S.srs=await api("str_risorse")}catch(err){strErr(err);return}renderSrs()}
const SRS_SCAD={scad_bollo:"bollo",scad_revisione:"revisione",scad_assicurazione:"assicurazione",scad_tachigrafo:"tachigrafo"};
function srsArea(id){const a=(S.srs.aree||[]).find(x=>x.id===id);return a?a.nome:""}
/* scadenze: rosso scaduto, giallo entro 30 giorni */
function srsScadHtml(x){const o=oggiIso(),tra=iso(fromIso(o)+30);return Object.entries(SRS_SCAD).filter(([k])=>x.campi[k]).map(([k,l])=>{const d=x.campi[k];return `<span class="pill ${d<o?"bad":d<=tra?"warn":"rule"}" title="${l}">${l.slice(0,3)} ${itDate(d)}</span>`}).join("")}
function renderSrs(){
  const R=S.srs,M=R.modifica,g=S.srsG||"mezzo",L=g==="mezzo"?R.mezzi:R.attrezzature,ed=S.srsEd,F=S.srsF=S.srsF||{stato:"in_forza"},q=(F.q||"").toLowerCase();
  if(ed){renderSrsEd();return}
  const tipi=[...new Set(L.map(x=>x.tipo).filter(Boolean))].sort((a,b)=>a.localeCompare(b));
  const ok=x=>(!F.stato||x.stato===F.stato)&&(!F.area||x.areaId===+F.area||x.aree.includes(+F.area))&&(!F.tipo||x.tipo===F.tipo)&&(!F.scad||Object.keys(SRS_SCAD).some(k=>x.campi&&x.campi[k]&&x.campi[k]<=iso(fromIso(oggiIso())+30)))
    &&(!q||`${x.codice} ${x.descrizione} ${x.targa||""} ${x.matricola||""} ${x.tipo} ${x.campi.marca_modello||""} ${x.campi.cespite||""} ${x.campi.codice_project||""} ${x.ubicazione}`.toLowerCase().includes(q));
  // albero: le gru (montate) sotto il mezzo
  const figli=new Map();if(g==="mezzo")L.forEach(x=>{if(x.padreId){if(!figli.has(x.padreId))figli.set(x.padreId,[]);figli.get(x.padreId).push(x)}});
  const radici=L.filter(x=>!(g==="mezzo"&&x.padreId&&L.some(p=>p.id===x.padreId)));
  const vis=radici.filter(x=>ok(x)||(figli.get(x.id)||[]).some(ok));
  const riga=(x,liv)=>`<tr class="click" data-srs="${x.id}" style="${liv?"background:#f6f9fb":""}"><td>${liv?'<span style="color:var(--muted);margin-left:10px">└ </span>':""}<b>${esc(x.codice)}</b>${x.anomalie?` <span class="pill ${x.anomalie.fermo?"bad":"warn"}" title="anomalie aperte">⚠ ${x.anomalie.n}</span>`:""}</td>
    ${g==="mezzo"?`<td>${esc(x.targa)}</td>`:`<td>${esc(x.matricola)}</td>`}<td>${esc(x.tipo)}</td><td>${esc(x.campi.marca_modello||x.descrizione)}${liv&&x.campi.portata_max?` <span class="note">max ${esc(x.campi.portata_max)} kg</span>`:""}</td>
    <td>${esc(srsArea(x.areaId))}${x.aree.length?` <span class="note">+${x.aree.length}</span>`:""}${x.ubicazione&&!x.areaId?`<span class="note">${esc(x.ubicazione.slice(0,40))}</span>`:""}</td>
    ${g==="mezzo"?`<td>${srsScadHtml(x)}</td>`:`<td>${esc(x.campi.cespite||"")}</td>`}<td>${esc(x.campi.codice_project||"")}</td><td>${x.stato!=="in_forza"?`<span class="pill bad">${esc(R.stati[x.stato]||x.stato)}</span>`:""}</td></tr>`;
  let n=0;const righe=vis.slice(0,S.srsTutti?99999:400).map(x=>{n++;return riga(x,0)+(figli.get(x.id)||[]).map(f=>riga(f,1)).join("")}).join("");
  $("srsBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Mezzi e attrezzature</h2>${M?`<span class="actions"><button class="btn primary" type="button" id="srsNuovo">+ Nuovo ${g==="mezzo"?"mezzo":"attrezzatura"}</button>${g==="mezzo"?`<button class="btn" type="button" id="srsXls">Excel</button>`:`<button class="btn" type="button" id="srsXls">Excel</button>`}</span>`:`<button class="btn" type="button" id="srsXls">Excel</button>`}</div>
   <p class="note">Anagrafica completa (dall'elenco mezzi): area principale e aree secondarie decidono quali capi cantiere li vedono nella programmazione. Le gru sono collegate sotto il mezzo su cui sono montate. Le abilitazioni richieste a chi guida sono verificate nella programmazione e nei documenti prestazione.</p>
   <div class="actions" style="justify-content:flex-start;margin:6px 0 10px;flex-wrap:wrap;gap:6px"><button type="button" class="btn ${g==="mezzo"?"primary":""}" data-srsg="mezzo">Mezzi (${R.mezzi.length})</button><button type="button" class="btn ${g!=="mezzo"?"primary":""}" data-srsg="attrezzatura">Attrezzature (${R.attrezzature.length})</button>
    <input id="srsQ" type="search" value="${esc(F.q||"")}" placeholder="cerca: targa, codice, modello, cespite…" style="margin-left:10px;min-width:220px">
    <select id="srsFS"><option value="">tutti gli stati</option>${Object.entries(R.stati).map(([k,v])=>`<option value="${k}" ${F.stato===k?"selected":""}>${esc(v)}</option>`).join("")}</select>
    <select id="srsFA"><option value="">tutte le aree</option>${R.aree.map(a=>`<option value="${a.id}" ${+F.area===a.id?"selected":""}>${esc(a.nome)}</option>`).join("")}</select>
    <select id="srsFT"><option value="">tutte le tipologie</option>${tipi.map(t=>`<option ${F.tipo===t?"selected":""}>${esc(t)}</option>`).join("")}</select>
    ${g==="mezzo"?`<label class="chk" style="flex-direction:row;align-items:center;margin:0"><input type="checkbox" id="srsFSc" ${F.scad?"checked":""}> scadenze entro 30 giorni</label>`:""}<span class="note">${vis.length} elementi</span></div>
   <div style="overflow:auto"><table class="list"><thead><tr><th>Codice</th><th>${g==="mezzo"?"Targa":"Matricola"}</th><th>Tipologia</th><th>Marca / modello</th><th>Area</th><th>${g==="mezzo"?"Scadenze":"Cespite"}</th><th>Project</th><th></th></tr></thead><tbody>
   ${righe||`<tr><td colspan="8" class="empty">Nessun elemento.</td></tr>`}</tbody></table>${vis.length>400&&!S.srsTutti?`<p class="note">Mostrati i primi 400. <a href="#" id="srsTutti">Mostra tutti</a></p>`:""}</div></div>`;
}
function renderSrsEd(){
  const R=S.srs,M=R.modifica,g=S.srsG||"mezzo",ed=S.srsEd,C=R.campi[g],dis=M?"":"disabled",v=k=>ed.campi[k]==null?"":String(ed.campi[k]);
  const campo=(k)=>{const c=C[k];const val=v(k);if(c.tipo==="x")return `<label class="wide">${esc(c.etichetta)}<textarea data-src="${k}" rows="2" ${dis}>${esc(val)}</textarea></label>`;
    return `<label>${esc(c.etichetta)}<input data-src="${k}" ${c.tipo==="d"?'type="date"':c.tipo==="n"||c.tipo==="i"?'inputmode="decimal"':""} value="${esc(c.tipo==="n"&&val!==""?val.replace(".",","):val)}" ${dis}></label>`};
  const gruppi=[...new Set(Object.values(C).map(c=>c.gruppo))].filter(x=>g==="mezzo"||x!=="Gru");
  const isGru=g==="mezzo"&&(ed.padreId||/gru/i.test(ed.tipo||""));
  const padri=g==="mezzo"?R.mezzi.filter(x=>!x.padreId&&x.id!==ed.id):[];
  const sez=gr=>`<fieldset class="wide" style="border:1px solid var(--line);border-radius:10px;padding:8px 10px;margin:4px 0"><legend style="font-size:13px;font-weight:700;padding:0 6px">${esc(gr)}</legend><div class="frm" style="padding:0">${Object.keys(C).filter(k=>C[k].gruppo===gr).map(campo).join("")}
    ${gr==="Gru"?`<div class="wide"><b style="font-size:12.5px">Diagramma di portata</b> <span class="note">(raggio in metri → kg)</span><table class="simple" style="max-width:420px">${(ed.portate||[]).map((p,i)=>`<tr><td><input data-srpr="${i}" value="${esc(String(p[0]).replace(".",","))}" ${dis} style="width:80px"> m</td><td><input data-srpk="${i}" value="${esc(String(p[1]))}" ${dis} style="width:90px"> kg</td><td>${M?`<button class="btn small danger" type="button" data-srprd="${i}">✕</button>`:""}</td></tr>`).join("")}</table>${M?`<button class="btn small" type="button" id="srPrAdd">+ Raggio</button>`:""}</div>`:""}</div></fieldset>`;
  $("srsBox").innerHTML=`<div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">${ed.id?esc(ed.codice):"Nuovo"} ${g==="mezzo"?(isGru?"· gru":"· mezzo"):"· attrezzatura"}</h2><button class="btn" type="button" id="srAnn">← Elenco</button></div>
   <form id="srsForm" class="frm" style="margin-top:8px">
     <label>Codice<input id="srCod" value="${esc(ed.codice||"")}" required maxlength="40" ${dis}></label>
     <label class="wide">Descrizione<input id="srDesc" value="${esc(ed.descrizione||"")}" required maxlength="200" ${dis}></label>
     <label>${g==="mezzo"?"Targa":"Matricola"}<input id="srTarga" value="${esc((g==="mezzo"?ed.targa:ed.matricola)||"")}" ${dis}></label>
     <label>Tipologia<input id="srTipo" list="srTipi" value="${esc(ed.tipo||"")}" ${dis}><datalist id="srTipi">${[...new Set((g==="mezzo"?R.mezzi:R.attrezzature).map(x=>x.tipo).filter(Boolean))].sort().map(t=>`<option>${esc(t)}</option>`).join("")}</datalist></label>
     <label>Stato<select id="srStato" ${dis}>${Object.entries(R.stati).map(([k,l])=>`<option value="${k}" ${ed.stato===k?"selected":""}>${esc(l)}</option>`).join("")}</select></label>
     <label>Area principale<select id="srArea" ${dis}><option value="">—</option>${R.aree.map(a=>`<option value="${a.id}" ${a.id===ed.areaId?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label>
     <div class="wide"><b style="font-size:13px">Aree secondarie</b> <span class="note">(anche questi capi cantiere lo vedono nella programmazione)</span><div class="flchk" style="align-items:center;gap:6px">${ed.aree.map(id=>`<span class="pill" style="font-size:12.5px">${esc(srsArea(id))}${M?` <a href="#" data-sraredel="${id}">✕</a>`:""}</span>`).join("")||`<span class="note">nessuna</span>`}
       ${M?`<select id="srAreaAdd"><option value="">+ aggiungi area…</option>${R.aree.filter(a=>a.id!==ed.areaId&&!ed.aree.includes(a.id)).map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("")}</select>`:""}</div></div>
     <label class="wide">Ubicazione / dove si trova<input id="srUbi" value="${esc(ed.ubicazione||"")}" ${dis}></label>
     ${g==="mezzo"?`<label>Montata su (per gru e attrezzature fisse)<select id="srPadre" ${dis}><option value="">— nessuno —</option>${padri.map(x=>`<option value="${x.id}" ${x.id===ed.padreId?"selected":""}>${esc(x.targa||x.codice)} · ${esc(x.campi.marca_modello||x.descrizione)}</option>`).join("")}</select></label>`:""}
     <label>Costo orario €<input id="srCosto" inputmode="decimal" value="${ed.costoOrario!=null?esc(String(ed.costoOrario).replace(".",",")):""}" ${dis}></label>
     ${g==="mezzo"?`<label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="srFurg" ${ed.furgone?"checked":""} ${dis}> furgone di squadra (carica materiali con i BT)</label>
     <label>Caposquadra del furgone<select id="srCapo" ${dis}><option value="">—</option>${(R.capisquadra||[]).map(x=>`<option value="${x.id}" ${x.id===ed.caposquadraId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>`:""}
     <label class="chk"><input type="checkbox" id="srAtt" ${ed.attivo!==0?"checked":""} ${dis}> Attivo</label>
     <label class="wide">Note<textarea id="srNote" rows="2" ${dis}>${esc(ed.note||"")}</textarea></label>
     ${gruppi.filter(gr=>gr!=="Gru"||isGru).map(sez).join("")}
     <div class="wide"><b style="font-size:13px">Cosa serve per guidarlo / usarlo</b> <span class="note">(patente con categoria, abilitazioni: verificate sui documenti del dipendente nella programmazione e nei documenti prestazione)</span>
       <table class="simple">${(ed.abilitazioni||[]).map((a,i)=>{const t=R.tipiDoc.find(x=>x.id===a.tipoId);return `<tr><td><select data-srab="${i}" data-nosearch="1" ${dis}>${R.tipiDoc.map(x=>`<option value="${x.id}" ${x.id===a.tipoId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></td><td>${t&&t.speciale==="patente"?`<select data-srcat="${i}" data-nosearch="1" ${dis}><option value="">qualsiasi categoria</option>${R.categoriePatente.map(c=>`<option ${c===a.categoria?"selected":""}>${c}</option>`).join("")}</select>`:""}</td><td>${M?`<button class="btn small danger" type="button" data-srabd="${i}">✕</button>`:""}</td></tr>`}).join("")}</table>
       ${M?`<button class="btn small" type="button" id="srAbAdd">+ Requisito</button>`:""}</div>
     ${ed.id&&g==="mezzo"?allBoxHtml("str_mezzo",ed.id,"Documenti del mezzo (libretto, assicurazione, certificazioni)"):""}
     <div class="actions wide">${ed.id&&M?`<button class="btn danger" type="button" id="srDel">Elimina</button>`:""}<button class="btn" type="button" id="srAnn2">Chiudi</button>${M?`<button class="btn primary" type="submit">Salva</button>`:""}</div></form></div>`;
  allCaricaTutti($("srsBox"));
}
function srsLeggiAb(){const E=S.srsEd;document.querySelectorAll("[data-srab]").forEach(s=>E.abilitazioni[+s.dataset.srab].tipoId=+s.value);document.querySelectorAll("[data-srcat]").forEach(s=>E.abilitazioni[+s.dataset.srcat].categoria=s.value)}
function srsMantieni(){const E=S.srsEd;if(!$("srCod"))return;srsLeggiAb();const g=S.srsG||"mezzo";
  E.codice=$("srCod").value;E.descrizione=$("srDesc").value;E.targa=E.matricola=$("srTarga").value;E.tipo=$("srTipo").value;E.note=$("srNote").value;E.attivo=$("srAtt").checked?1:0;E.stato=$("srStato").value;E.areaId=+$("srArea").value||0;E.ubicazione=$("srUbi").value;
  E.costoOrario=$("srCosto").value.trim()===""?null:parseImp($("srCosto").value);if($("srFurg")){E.furgone=$("srFurg").checked?1:0;E.caposquadraId=+$("srCapo").value||0}if($("srPadre"))E.padreId=+$("srPadre").value||0;
  document.querySelectorAll("[data-src]").forEach(x=>{const k=x.dataset.src,c=S.srs.campi[g][k];E.campi[k]=x.value});
  document.querySelectorAll("[data-srpr]").forEach(x=>{const i=+x.dataset.srpr;E.portate[i]=[x.value,(document.querySelector(`[data-srpk="${i}"]`)||{}).value||""]})}
$("srsBox").addEventListener("input",e=>{if(e.target.id==="srsQ"){S.srsF.q=e.target.value;clearTimeout(S.srsT);S.srsT=setTimeout(()=>{renderSrs();const x=$("srsQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)},250)}});
$("srsBox").addEventListener("change",e=>{const t=e.target,F=S.srsF;
  if(t.id==="srsFS"){F.stato=t.value;renderSrs();return}if(t.id==="srsFA"){F.area=t.value;renderSrs();return}if(t.id==="srsFT"){F.tipo=t.value;renderSrs();return}if(t.id==="srsFSc"){F.scad=t.checked;renderSrs();return}
  if(!S.srsEd)return;
  if(t.id==="srAreaAdd"&&t.value){srsMantieni();S.srsEd.aree.push(+t.value);renderSrsEd();return}
  if(t.dataset.srab!==undefined||t.id==="srPadre"||t.id==="srTipo"){srsMantieni();renderSrsEd()}});
$("srsBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr,a");if(!b)return;const g=S.srsG||"mezzo";
  if(b.id==="srsTutti"){e.preventDefault();S.srsTutti=1;renderSrs();return}
  if(b.dataset.srsg){S.srsG=b.dataset.srsg;S.srsEd=null;renderSrs();return}
  if(b.dataset.srs){const x=clone((g==="mezzo"?S.srs.mezzi:S.srs.attrezzature).find(x=>x.id===+b.dataset.srs));x.portate=x.portate||[];S.srsEd=x;renderSrs();scrollTo(0,0);return}
  if(b.id==="srsXls"){srsXls();return}
  if(b.id==="srsNuovo"){S.srsEd={id:0,attivo:1,stato:"in_forza",abilitazioni:[],aree:[],campi:{},portate:[],areaId:S.srs.areaUtente||0};renderSrs();return}
  if(!S.srsEd)return;
  if(b.dataset.sraredel){e.preventDefault();srsMantieni();S.srsEd.aree=S.srsEd.aree.filter(x=>x!==+b.dataset.sraredel);renderSrsEd();return}
  if(b.id==="srAbAdd"){srsMantieni();const p=S.srs.tipiDoc.find(x=>x.speciale==="patente")||S.srs.tipiDoc[0];S.srsEd.abilitazioni.push({tipoId:p.id,categoria:""});renderSrsEd();return}
  if(b.dataset.srabd!==undefined){srsMantieni();S.srsEd.abilitazioni.splice(+b.dataset.srabd,1);renderSrsEd();return}
  if(b.id==="srPrAdd"){srsMantieni();S.srsEd.portate.push(["",""]);renderSrsEd();return}
  if(b.dataset.srprd!==undefined){srsMantieni();S.srsEd.portate.splice(+b.dataset.srprd,1);renderSrsEd();return}
  if(b.id==="srAnn"||b.id==="srAnn2"){S.srsEd=null;renderSrs();return}
  if(b.id==="srDel"){if(!(await ask("Eliminare?","Elimina")))return;try{await api("str_risorsa_elimina",{id:S.srsEd.id,genere:g});S.srsEd=null;srsApri()}catch(err){strErr(err)}}});
$("srsBox").addEventListener("submit",async e=>{e.preventDefault();const g=S.srsG||"mezzo";srsMantieni();const E=S.srsEd;
  try{await api("str_risorsa_salva",{id:E.id||0,genere:g,codice:E.codice,descrizione:E.descrizione,targa:E.targa,matricola:E.matricola,tipo:E.tipo,note:E.note,attivo:E.attivo,stato:E.stato,areaId:E.areaId,aree:E.aree,ubicazione:E.ubicazione,
    abilitazioni:E.abilitazioni||[],costoOrario:E.costoOrario,furgone:E.furgone||0,caposquadraId:E.caposquadraId||0,padreId:E.padreId||0,campi:Object.fromEntries(Object.entries(E.campi).map(([k,v])=>[k,S.srs.campi[g][k]&&S.srs.campi[g][k].tipo==="n"&&v!==""&&v!=null?parseImp(String(v)):v])),
    portate:(E.portate||[]).map(p=>[String(p[0]).replace(",","."),String(p[1]).replace(",",".")])});
    toast("Salvato");S.srsEd=null;srsApri()}catch(err){strErr(err)}});
async function srsXls(){if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}const R=S.srs,g=S.srsG||"mezzo",L=g==="mezzo"?R.mezzi:R.attrezzature,C=R.campi[g];
  const padre=id=>{const p=R.mezzi.find(x=>x.id===id);return p?(p.targa||p.codice):""};
  const H=["Codice","Descrizione",g==="mezzo"?"Targa":"Matricola","Tipologia","Stato","Area","Aree secondarie","Ubicazione",...(g==="mezzo"?["Montata su"]:[]),...Object.values(C).map(c=>c.etichetta),"Note"];
  const rows=L.map(x=>[x.codice,x.descrizione,g==="mezzo"?x.targa:x.matricola,x.tipo,R.stati[x.stato]||x.stato,srsArea(x.areaId),x.aree.map(srsArea).join(", "),x.ubicazione,...(g==="mezzo"?[padre(x.padreId)]:[]),...Object.keys(C).map(k=>x.campi[k]),x.note]);
  const ws=XLSX.utils.aoa_to_sheet([H,...rows]);const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,ws,g==="mezzo"?"Mezzi":"Attrezzature");XLSX.writeFile(wb,g==="mezzo"?"mezzi.xlsx":"attrezzature.xlsx")}

/* ---------- documenti prestazione: uno o più per giorno e cantiere ---------- */
const PS_TIPI={personale:"Personale",mezzo:"Mezzi",attrezzatura:"Attrezzature",materiale:"Materiali",noleggio:"Noleggi"};
const PS_ORIGINI={magazzino:"Scarico da magazzino",mezzo:"Scarico da mezzo",ordine:"Ordine fornitore",ddt:"DDT fornitore"};
const fmtQ=v=>v==null?"":new Intl.NumberFormat("it-IT",{maximumFractionDigits:3}).format(v);
async function psApri(){
  if(S.psDoc){renderPsDoc();return}
  const F=S.psF||(S.psF={dal:iso(fromIso(oggiIso())-30),al:"",q:""});
  try{S.ps=await api("str_prestazioni",undefined,`&dal=${F.dal||""}&al=${F.al||""}&q=${encodeURIComponent(F.q||"")}`)}catch(err){strErr(err);return}
  const L=S.ps.prestazioni,tot=k=>sum(L.map(p=>p[k]||0));
  $("sprsBox").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Documenti prestazione</h2>${S.ps.modifica?`<button class="btn primary" type="button" id="psNuova">+ Nuovo documento</button>`:""}</div>
   <p class="note">Ogni documento è di un cantiere e di un giorno (anche più documenti nello stesso giorno): personale, mezzi e attrezzature con le ore, materiali scaricati da magazzino o da mezzo, da ordine o DDT del fornitore, noleggi. Il meteo del giorno si scarica da Open-Meteo con la posizione della timbratura di inizio del caposquadra (o le coordinate del cantiere). I materiali usati dal furgone scaricano il furgone e caricano il cantiere.</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
     <label>Dal<input type="date" id="psDal" value="${esc(F.dal||"")}"></label><label>Al<input type="date" id="psAl" value="${esc(F.al||"")}"></label>
     <label>Cerca<input id="psQ" type="search" value="${esc(F.q||"")}" placeholder="cantiere, rapportino…"></label><button class="btn" type="button" id="psCerca">Cerca</button></div></div>
   <div class="cardwide"><table class="list"><thead><tr><th>N°</th><th>Data</th><th>Cantiere</th><th>Descrizione</th><th>Meteo</th><th class="num">Ore personale</th><th class="num">Ore mezzi</th><th class="num">Ore attrezz.</th><th class="num">Materiali/noleggi</th></tr></thead><tbody>
   ${L.map(p=>`<tr class="click" data-psid="${p.id}"><td><b>${esc(p.numero)}</b></td><td>${itDate(p.data)}</td><td><b>${esc(p.cantiere)}</b><br><span class="note">${esc(p.cantiereDesc)}</span></td><td>${esc(p.descrizione)}</td>
     <td class="note">${p.meteo?`${esc(p.meteo.descr)} ${p.meteo.tmin!=null?`${nf.format(p.meteo.tmin)}/${nf.format(p.meteo.tmax)}°C`:""}`:(p.meteoErrore?`<span class="over">${esc(p.meteoErrore)}</span>`:"")}</td>
     <td class="num">${fmtQ(p.orePersonale)}</td><td class="num">${fmtQ(p.oreMezzi)}</td><td class="num">${fmtQ(p.oreAttrezzature)}</td><td class="num">${p.nMateriali||""}</td></tr>`).join("")||`<tr><td colspan="9" class="empty">Nessun documento nel periodo.</td></tr>`}</tbody>
   ${L.length?`<tfoot><tr><td colspan="5"><b>${L.length} documenti</b>${L.length>=500?" (primi 500)":""}</td><td class="num"><b>${fmtQ(tot("orePersonale"))}</b></td><td class="num"><b>${fmtQ(tot("oreMezzi"))}</b></td><td class="num"><b>${fmtQ(tot("oreAttrezzature"))}</b></td><td></td></tr></tfoot>`:""}</table></div></div>`;
}
$("sprsBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr,a");if(!b)return;
  if(b.id==="psCerca"){S.psF={dal:$("psDal").value,al:$("psAl").value,q:$("psQ").value.trim()};psApri();return}
  if(b.id==="psNuova"){psNuova(0);return}
  if(b.dataset.psid){psApriDoc(+b.dataset.psid);return}
  psClick(e,b)});
$("sprsBox").addEventListener("keydown",e=>{if(e.target.id==="psQ"&&e.key==="Enter"){e.preventDefault();$("psCerca").click()}});
async function psDelCantiere(kid){
  let d;try{d=await api("str_prestazioni",undefined,`&cantiere=${kid}`)}catch(err){$("kPrest").remove();return}
  const box=$("kPrest");if(!box)return;
  box.innerHTML=`<div class="rowflex"><b style="font-size:13px">Documenti prestazione (${d.prestazioni.length})</b>${d.modifica?`<button class="btn small" type="button" data-psnuova="${kid}">+ Nuovo documento prestazione</button>`:""}</div>
   ${d.prestazioni.length?`<table class="simple"><tr><th>N°</th><th>Data</th><th>Descrizione</th><th>Meteo</th><th class="num">Ore pers.</th><th class="num">Ore mezzi</th><th class="num">Ore attr.</th></tr>${d.prestazioni.map(p=>`<tr><td><a href="#" data-psapri="${p.id}">${esc(p.numero)}</a></td><td>${itDate(p.data)}</td><td>${esc(p.descrizione)}</td><td class="note">${p.meteo?esc(p.meteo.descr):""}</td><td class="num">${fmtQ(p.orePersonale)}</td><td class="num">${fmtQ(p.oreMezzi)}</td><td class="num">${fmtQ(p.oreAttrezzature)}</td></tr>`).join("")}</table>`:`<p class="note">Nessun documento.</p>`}`;
  box.querySelectorAll("[data-psapri]").forEach(a=>a.addEventListener("click",ev=>{ev.preventDefault();ev.stopPropagation();psApriDoc(+a.dataset.psapri)}));
  box.querySelectorAll("[data-psnuova]").forEach(a=>a.addEventListener("click",ev=>{ev.stopPropagation();psNuova(kid)}));
}
async function psTabelle(){if(!S.psTab){const d=await api("str_prestazione",undefined,"&tabelle=1");S.psTab=d.tabelle}if(!S.st)await strCarica();return S.psTab}
async function psNuova(kid){try{await psTabelle()}catch(err){strErr(err);return}
  const T=S.psTab,io=T.io||0,fg=(T.furgoni||[]).find(x=>+x.caposquadra_id===io);
  S.psDoc={id:0,cantiereId:kid||0,data:oggiIso(),descrizione:"",note:"",righe:io?[{tipo:"personale",dipendenteId:io,quantita:8}]:[],versione:0,modifica:true,caposquadraId:io,furgoneId:fg?+fg.id:0,schede:[]};S.psGiac=null;showView("strprestazioni");renderPsDoc();scrollTo(0,0)}
async function psApriDoc(id){let d;try{await psTabelle();d=await api("str_prestazione",undefined,`&id=${id}`)}catch(err){strErr(err);return}
  S.psDoc={...d.prestazione,modifica:d.modifica};S.psGiac=null;showView("strprestazioni");renderPsDoc();scrollTo(0,0)}
function psMeteoHtml(D){
  if(!D.id)return `<p class="note">Il meteo si scarica al salvataggio con la posizione della timbratura di inizio del caposquadra (altrimenti con le coordinate del cantiere).</p>`;
  const m=D.meteo;if(!m)return `<p class="note">${D.meteoErrore?`<span class="over">Meteo non disponibile: ${esc(D.meteoErrore)}</span>`:"Meteo non ancora scaricato."} ${D.modifica?`<button class="btn small" type="button" id="psMeteo">Scarica meteo</button>`:""}</p>`;
  const O=D.ore||[],T=O.map(o=>o[1]).filter(v=>v!=null),mn=Math.min(...T)-1,mx=Math.max(...T)+1,w=480,h=70;
  const pts=O.map((o,i)=>o[1]==null?"":`${(i/(Math.max(1,O.length-1))*w).toFixed(1)},${(h-(o[1]-mn)/(mx-mn||1)*h).toFixed(1)}`).filter(Boolean).join(" ");
  const pmax=Math.max(1,...O.map(o=>o[2]||0));const bars=O.map((o,i)=>o[2]>0?`<rect x="${(i/(Math.max(1,O.length-1))*w-4).toFixed(1)}" y="${(h-(o[2]/pmax)*h*0.6).toFixed(1)}" width="8" height="${((o[2]/pmax)*h*0.6).toFixed(1)}" fill="#7fb3e6"/>`:"").join("");
  return `<div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap"><div><b style="font-size:15px">${esc(m.descr)}</b><br>min <b>${m.tmin!=null?nf.format(m.tmin):"—"}°C</b> · max <b>${m.tmax!=null?nf.format(m.tmax):"—"}°C</b> · pioggia <b>${m.pioggia!=null?nf.format(m.pioggia):"—"} mm</b> · vento max <b>${m.vento!=null?nf.format(m.vento):"—"} km/h</b>
     <br><span class="note">Fonte Open-Meteo${D.meteoFonte?` · posizione: ${D.meteoFonte==="timbratura"?"timbratura del caposquadra":"coordinate del cantiere"}`:""}, scaricato il ${esc(itDateTime(m.il))} · <a href="${esc(m.link)}" target="_blank" rel="noopener">apri la pagina del giorno ↗</a>${D.modifica?` · <a href="#" id="psMeteo">aggiorna</a>`:""}</span></div>
     ${pts?`<svg width="${w}" height="${h+14}" viewBox="0 -2 ${w} ${h+16}" style="background:#f7f9fb;border:1px solid var(--line);border-radius:6px">${bars}<polyline points="${pts}" fill="none" stroke="#d9534f" stroke-width="2"/>${[0,6,12,18,23].map(i=>`<text x="${(i/(Math.max(1,O.length-1))*w).toFixed(0)}" y="${h+12}" font-size="10" fill="#666" text-anchor="middle">${String(i).padStart(2,"0")}</text>`).join("")}</svg>`:""}</div>`;
}
function renderPsDoc(){
  const D=S.psDoc,T=S.psTab,ro=!D.modifica,k=S.st.cantieri.find(x=>x.id===+D.cantiereId);
  const opt=(L,sel,lab)=>`<option value="">— scegli —</option>`+L.map(x=>`<option value="${x.id}" ${x.id===+sel?"selected":""}>${esc(lab(x))}</option>`).join("");
  const sez=tp=>{const R=D.righe.map((r,i)=>[r,i]).filter(([r])=>r.tipo===tp);let h="";
    if(tp==="personale"||tp==="mezzo"||tp==="attrezzatura"){const L=tp==="personale"?T.dipendenti:tp==="mezzo"?T.mezzi:T.attrezzature,f=tp==="personale"?"dipendenteId":tp==="mezzo"?"mezzoId":"attrezzaturaId",lab=tp==="personale"?x=>x.nominativo:x=>`${x.codice} · ${x.descrizione}${x.targa?" ("+x.targa+")":""}`;
      const CP=psCoppie(D);const RR=tp==="mezzo"?R.filter(([r,i])=>!CP.usati.has(i)):R;
      h=RR.map(([r,i])=>`<tr data-psr="${i}"><td><select data-pf="${f}" ${ro?"disabled":""}>${opt(L,r[f],lab)}</select>${tp!=="personale"?`<br><select data-pf="operatoreId" title="Chi lo ha usato: si verificano le abilitazioni" ${ro?"disabled":""}><option value="">— operatore —</option>${T.dipendenti.map(x=>`<option value="${x.id}" ${x.id===+r.operatoreId?"selected":""}>${esc(x.nominativo)}</option>`).join("")}</select>`:""}
        ${r.avvisi?`<br><span class="pill warn" title="${esc(r.avvisi)}">⚠ ${esc(r.avvisi)}</span>`:""}</td><td><input data-pf="quantita" inputmode="decimal" value="${r.quantita?esc(String(r.quantita).replace(".",",")):""}" style="width:70px;text-align:right" ${ro?"disabled":""}></td><td><input data-pf="note" value="${esc(r.note||"")}" ${ro?"disabled":""}></td><td>${ro?"":`<button class="btn small danger" type="button" data-psdel="${i}">✕</button>`}</td></tr>`).join("");
      if(tp==="mezzo"&&!RR.length)return ro?"":`<div class="wide" style="margin-top:4px"><button class="btn small" type="button" data-psadd="mezzo">+ Mezzo senza persona</button></div>`;
      h=`<table class="simple"><tr><th>${tp==="personale"?"Dipendente":tp==="mezzo"?"Mezzo":"Attrezzatura"}</th><th class="num">Ore</th><th>Note</th><th></th></tr>${h}<tr><td class="num"><b>Totale ore</b></td><td class="num"><b>${fmtQ(sum(RR.map(([r])=>+r.quantita||0)))}</b></td><td colspan="2"></td></tr></table>`;
    }else{
      h=R.map(([r,i])=>`<tr data-psr="${i}">${tp==="materiale"?`<td><select data-pf="origine" ${ro?"disabled":""}>${Object.entries(PS_ORIGINI).map(([a,b])=>`<option value="${a}" ${a===r.origine?"selected":""}>${b}</option>`).join("")}</select>${r.origine==="mezzo"?`<br><select data-pf="mezzoId" ${ro?"disabled":""}>${opt(T.mezzi,r.mezzoId,x=>`${x.codice} · ${x.descrizione}`)}</select>`:""}</td>
          <td><select data-pf="articoloId" ${ro?"disabled":""}><option value="">— articolo di magazzino —</option>${T.articoli.map(x=>`<option value="${x.id}" ${x.id===+r.articoloId?"selected":""}>${esc(x.codice)} · ${esc(x.descrizione)}</option>`).join("")}</select><br><input data-pf="descrizione" value="${esc(r.descrizione||"")}" placeholder="descrizione (se non è un articolo)" ${ro?"disabled":""}></td>`
          :`<td colspan="2"><input data-pf="descrizione" value="${esc(r.descrizione||"")}" placeholder="cosa è stato noleggiato" ${ro?"disabled":""}></td>`}
        <td><input data-pf="quantita" inputmode="decimal" value="${r.quantita?esc(String(r.quantita).replace(".",",")):""}" style="width:70px;text-align:right" ${ro?"disabled":""}></td><td><input data-pf="um" value="${esc(r.um||"")}" style="width:50px" ${ro?"disabled":""}></td>
        <td><input data-pf="costoUnitario" inputmode="decimal" value="${r.costoUnitario!=null?esc(String(r.costoUnitario).replace(".",",")):""}" style="width:80px;text-align:right" ${ro?"disabled":""}></td>
        <td>${(tp==="noleggio"||["ordine","ddt"].includes(r.origine))?`<select data-pf="fornitoreId" ${ro?"disabled":""}>${opt(T.fornitori,r.fornitoreId,x=>x.nome)}</select><br><input data-pf="documento" value="${esc(r.documento||"")}" placeholder="n. ordine / DDT / contratto" ${ro?"disabled":""}>`:`<input data-pf="documento" value="${esc(r.documento||"")}" placeholder="rif. scarico" ${ro?"disabled":""}>`}</td>
        <td class="num">${r.costoUnitario!=null&&r.quantita?eurP(Math.round(r.costoUnitario*r.quantita*100)/100):""}</td><td>${ro?"":`<button class="btn small danger" type="button" data-psdel="${i}">✕</button>`}</td></tr>`).join("");
      const tot=sum(R.map(([r])=>(+r.costoUnitario||0)*(+r.quantita||0)));
      h=`<table class="simple"><tr>${tp==="materiale"?"<th>Provenienza</th><th>Articolo / descrizione</th>":"<th colspan=2>Descrizione</th>"}<th class="num">Quantità</th><th>U.M.</th><th class="num">Costo unit.</th><th>Fornitore / documento</th><th class="num">Importo</th><th></th></tr>${h}<tr><td colspan="6" class="num"><b>Totale</b></td><td class="num"><b>${eurP(Math.round(tot*100)/100)}</b></td><td></td></tr></table>`;
    }
    return `<div class="wide" style="margin-top:6px"><div class="rowflex"><b style="font-size:13px">${PS_TIPI[tp]}</b>${ro?"":`<button class="btn small" type="button" data-psadd="${tp}">+ ${tp==="personale"?"Dipendente":tp==="mezzo"?"Mezzo":tp==="attrezzatura"?"Attrezzatura":tp==="materiale"?"Materiale":"Noleggio"}</button>`}</div>${R.length?h:`<p class="note" style="margin:2px 0">Nessuna riga.</p>`}</div>`};
  $("sprsBox").innerHTML=`<div class="card" style="max-width:1200px"><div class="rowflex"><h2 style="margin:0">${D.id?`Documento prestazione ${esc(D.numero)}`:"Nuovo documento prestazione"}</h2><button class="btn back" type="button" id="psBack">← Elenco</button></div>
   ${D.id?`<p class="note">Creato da ${esc(D.creatoDa)} il ${esc(itDateTime(D.creato))}${D.aggiornato?` · ultima modifica ${esc(itDateTime(D.aggiornato))} ${esc(D.aggiornatoDa)}`:""}</p>`:""}
   <form id="psForm" class="frm" autocomplete="off">
    <label class="wide">Cantiere ${k?`<small class="note">${esc(strLivK(k).map(n=>strNodoLbl(n)+(n.codiceCommittente?" ("+n.codiceCommittente+")":"")).join(" · "))}</small>`:""}
      <div style="display:flex;gap:6px">${ro?"":`<input id="psKq" placeholder="cerca cantiere: codice, descrizione, ODL o rapportino del cliente…" style="flex:1">`}<b id="psKsel" style="align-self:center">${k?`${esc(k.codice)} · ${esc(k.descrizione)}`:"nessuno"}</b></div><div id="psKr" class="flchk"></div></label>
    <label>Data di esecuzione<input type="date" id="psData" value="${esc(D.data||"")}" required ${ro?"disabled":""}></label>
    <label>Caposquadra<select id="psCapo" ${ro?"disabled":""}>${opt(T.dipendenti,D.caposquadraId,x=>x.nominativo)}</select></label>
    <label>Furgone della squadra<select id="psFurg" ${ro?"disabled":""}><option value="">—</option>${(T.furgoni||[]).map(x=>`<option value="${x.id}" ${x.id===+D.furgoneId?"selected":""}>${esc(x.codice)} · ${esc(x.descrizione)}${x.targa?" ("+esc(x.targa)+")":""}</option>`).join("")}</select></label>
    <label class="wide">Descrizione<input id="psDesc" value="${esc(D.descrizione||"")}" maxlength="255" placeholder="lavorazioni eseguite" ${ro?"disabled":""}></label>
    <div class="wide" style="border:1px solid var(--line);border-radius:10px;padding:8px 10px"><b style="font-size:13px">Meteo del giorno</b><div id="psMeteoBox">${psMeteoHtml(D)}</div></div>
    ${psPersMezziHtml(D,T,ro,opt)}${sez("mezzo").replace(">Mezzi</b>",">Altri mezzi (senza persona)</b>")}${sez("attrezzatura")}
    ${psFurgoneHtml(D,ro)}
    ${["materiale","noleggio"].map(sez).join("")}
    ${(D.documentiMag||[]).length?`<div class="wide"><b style="font-size:13px">Documenti di magazzino</b> <span class="note">(generati al salvataggio: scarico del furgone al cantiere per il materiale usato, lista di rientro al magazzino per quello rimasto sul furgone)</span><br>${D.documentiMag.map(x=>`<a class="btn small" href="#" data-psmd="${x.id}">${esc(x.numero)} · ${esc(x.tipo)} (${esc(x.statoNome)})</a>`).join(" ")}</div>`:""}
    ${(D.schede||[]).length?`<div class="wide"><b style="font-size:13px">Schede di sicurezza del giorno</b> ${D.schede.map(x=>`<a class="btn small" href="api.php?a=sic_scheda&id=${x.id}" target="_blank" rel="noopener">${esc(x.titolo)} · ${esc(x.dipendente)} ${esc(x.ora)}${x.esito==="con_no"?" ⚠":""}</a>`).join(" ")}</div>`:""}
    ${D.id&&!ro?`<div class="wide" style="border:1px dashed var(--accent);border-radius:10px;padding:8px"><b style="font-size:13px">📷 Foto delle lavorazioni</b> <span class="note">(dal telefono si apre la fotocamera)</span><div class="actions" style="justify-content:flex-start;margin-top:4px"><input type="file" id="psFoto" accept="image/*" capture="environment" multiple><button class="btn" type="button" id="psFotoUp">Carica le foto</button></div></div>`:""}
    <label class="wide">Note<textarea id="psNote" rows="2" ${ro?"disabled":""}>${esc(D.note||"")}</textarea></label>
    ${D.id?`<div class="wide" id="stAll"></div>`:`<p class="note wide">Salva per caricare foto e documenti.</p>`}
    <div class="actions wide">${D.id&&!ro?`<button class="btn danger" type="button" id="psDel">Elimina</button><button class="btn" type="button" id="psCopia" title="Nuovo documento con le stesse righe, per un altro giorno">Copia su un altro giorno</button>`:""}<button class="btn back" type="button" id="psBack2">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
  if(D.id)strAllegati("str_prest",D.id);
}
function psFurgoneHtml(D,ro){if(!D.furgoneId)return `<div class="wide note">Scegli il furgone della squadra per usare i materiali caricati con i BT.</div>`;
  const G=S.psGiac&&S.psGiac.furgone===+D.furgoneId?S.psGiac.L:null;
  if(!G){if(!S.psGiacCar){S.psGiacCar=1;api("mag_giacenze",undefined,`&tipo=mezzo&id=${D.furgoneId}&esclusa=${D.id||0}`).then(r=>{S.psGiac={furgone:+D.furgoneId,L:r.giacenze};S.psGiacCar=0;psLeggi();renderPsDoc()}).catch(err=>{S.psGiacCar=0;strErr(err)})}return `<div class="wide note">Carico i materiali del furgone…</div>`}
  const usato=a=>{const r=D.righe.find(x=>x.tipo==="materiale"&&x.origine==="mezzo"&&+x.mezzoId===+D.furgoneId&&+x.articoloId===a);return r?r.quantita:null};
  return `<div class="wide" style="border:1px solid var(--line);border-radius:10px;padding:8px 10px"><b style="font-size:13px">Materiali sul furgone</b> <span class="note">indica la quantità effettivamente usata: scarica il furgone e carica il cantiere</span>
   ${G.length?`<table class="simple" style="width:100%"><tr><th>Articolo</th><th class="num">Sul furgone</th><th class="num">Usata</th></tr>${G.map(g=>{const u=usato(g.articoloId);return `<tr><td>${esc(g.codice)} · ${esc(g.descrizione)}</td><td class="num">${fmtQ(g.quantita)} ${esc(g.um||"")}</td>
     <td class="num"><input data-psgu="${g.articoloId}" inputmode="decimal" value="${u!=null?esc(String(u).replace(".",",")):""}" style="width:80px;text-align:right" ${ro?"disabled":""}>${u!=null&&u>g.quantita?' <span class="over" title="più di quanto risulta sul furgone">⚠</span>':""}</td></tr>`}).join("")}</table>`:`<p class="note" style="margin:2px 0">Nessun materiale sul furgone (carica con un BT dal magazzino).</p>`}</div>`}
function psLeggi(){const D=S.psDoc;if(!D||!$("psForm"))return;D.data=$("psData").value;if($("psCapo"))D.caposquadraId=+$("psCapo").value||0;if($("psFurg"))D.furgoneId=+$("psFurg").value||0;D.descrizione=$("psDesc").value;D.note=$("psNote").value;
  document.querySelectorAll("#psForm [data-psr]").forEach(tr=>{const r=D.righe[+tr.dataset.psr];tr.querySelectorAll("[data-pf]").forEach(el=>{const f=el.dataset.pf;let v=el.value;
    if(["quantita","costoUnitario"].includes(f))v=v.trim()===""?null:parseImp(v);else if(f.endsWith("Id"))v=+v||0;r[f]=v})})
  document.querySelectorAll("#psForm [data-psmq]").forEach(el=>{const r=D.righe[+el.dataset.psmq];if(r&&!r.oreDaDip)r.quantita=el.value.trim()===""?null:parseImp(el.value)})
  psSyncOre()}
/* persona e mezzo sulla stessa riga: il mezzo (operatore = la persona) prende le ore della persona, modificabili */
function psCoppie(D){const pair=new Map(),usati=new Set();
  D.righe.forEach((r,i)=>{if(r.tipo!=="personale"||!+r.dipendenteId)return;const j=D.righe.findIndex((x,jj)=>x.tipo==="mezzo"&&!usati.has(jj)&&+x.operatoreId===+r.dipendenteId);if(j>=0){pair.set(i,j);usati.add(j)}});return {pair,usati}}
function psPersMezziHtml(D,T,ro,opt){const CP=psCoppie(D),R=D.righe.map((r,i)=>[r,i]).filter(([r])=>r.tipo==="personale");
  const labM=x=>`${x.targa?x.targa+" · ":""}${x.codice} · ${x.descrizione}`;
  const righe=R.map(([r,i])=>{const j=CP.pair.get(i),m=j!=null?D.righe[j]:null;
    return `<tr data-psr="${i}" data-psm="${j!=null?j:""}"><td data-l="Dipendente" style="min-width:200px"><select data-pf="dipendenteId" ${ro?"disabled":""}>${opt(T.dipendenti,r.dipendenteId,x=>x.nominativo)}</select>${r.avvisi?`<br><span class="pill warn" title="${esc(r.avvisi)}">⚠ ${esc(r.avvisi)}</span>`:""}</td>
      <td data-l="Ore"><input data-pf="quantita" inputmode="decimal" value="${r.quantita?esc(String(r.quantita).replace(".",",")):""}" style="width:64px;text-align:right" ${ro?"disabled":""}></td>
      <td data-l="Mezzo usato" style="min-width:220px"><select data-psmz="${i}" ${ro||!+r.dipendenteId?"disabled":""}><option value="">— nessun mezzo —</option>${T.mezzi.map(x=>`<option value="${x.id}" ${m&&x.id===+m.mezzoId?"selected":""}>${esc(labM(x))}</option>`).join("")}</select>${m&&m.avvisi?`<br><span class="pill warn" title="${esc(m.avvisi)}">⚠ ${esc(m.avvisi)}</span>`:""}</td>
      <td data-l="${m?"Ore mezzo":""}">${m?`<input data-psmq="${j}" inputmode="decimal" value="${m.quantita?esc(String(m.quantita).replace(".",",")):""}" style="width:64px;text-align:right${m.oreDaDip?";color:var(--muted)":""}" title="${m.oreDaDip?"stesse ore della persona: scrivi per cambiarle":"ore del mezzo"}" ${ro?"disabled":""}>${!m.oreDaDip&&!ro?`<br><a href="#" class="note" data-psmlink="${j}" title="torna alle ore della persona">↺ come persona</a>`:""}`:""}</td>
      <td><input data-pf="note" value="${esc(r.note||"")}" ${ro?"disabled":""}></td><td>${ro?"":`<button class="btn small danger" type="button" data-psdel="${i}">✕</button>`}</td></tr>`}).join("");
  const oreP=sum(R.map(([r])=>+r.quantita||0)),oreM=sum([...CP.pair.values()].map(j=>+D.righe[j].quantita||0));
  return `<div class="wide" style="margin-top:6px"><div class="rowflex"><b style="font-size:13px">Personale e mezzi</b>${ro?"":`<button class="btn small" type="button" data-psadd="personale">+ Dipendente</button>`}</div>
    ${R.length?`<table class="simple ps-pm"><tr><th>Dipendente</th><th class="num">Ore</th><th>Mezzo usato</th><th class="num">Ore mezzo</th><th>Note</th><th></th></tr>${righe}<tr><td class="num"><b>Totale</b></td><td class="num"><b>${fmtQ(oreP)}</b></td><td></td><td class="num"><b>${fmtQ(oreM)}</b></td><td colspan="2"></td></tr></table>
    <p class="note" style="margin:2px 0">Il mezzo prende le ore della persona; se le scrivi a mano restano quelle.</p>`:`<p class="note" style="margin:2px 0">Nessuna riga.</p>`}</div>`}
/* mezzi e attrezzature collegati: stesse ore del dipendente */
function psSyncOre(){const D=S.psDoc;if(!D)return;const ore={};D.righe.forEach(r=>{if(r.tipo==="personale"&&+r.dipendenteId)ore[+r.dipendenteId]=(ore[+r.dipendenteId]||0)+(+r.quantita||0)});
  D.righe.forEach(r=>{if(r.tipo!=="personale"&&r.oreDaDip){if(ore[+r.operatoreId]!=null)r.quantita=Math.min(24,ore[+r.operatoreId]);else r.oreDaDip=0}})}
async function psClick(e,b){const D=S.psDoc;if(!D)return;
  if(b.id==="psBack"||b.id==="psBack2"){S.psDoc=null;psApri();return}
  if(b.dataset.psadd){psLeggi();const tp=b.dataset.psadd;D.righe.push({tipo:tp,quantita:["personale","mezzo","attrezzatura"].includes(tp)?8:null,um:tp==="noleggio"?"GG":"",origine:tp==="materiale"?"magazzino":tp==="noleggio"?"noleggio":"",costoUnitario:null});renderPsDoc();return}
  if(b.dataset.psmd){e.preventDefault();S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={id:+b.dataset.psmd};showView("strdoc");return}
  if(b.dataset.psscoll!==undefined){e.preventDefault();psLeggi();const r=D.righe[+b.dataset.psscoll];if(r)r.oreDaDip=0;renderPsDoc();return}
  if(b.dataset.psmlink!==undefined){e.preventDefault();psLeggi();const r=D.righe[+b.dataset.psmlink];if(r)r.oreDaDip=1;psSyncOre();renderPsDoc();return}
  if(b.dataset.psdel!==undefined){psLeggi();const r=D.righe[+b.dataset.psdel],tr=b.closest("[data-psm]"),m=tr&&tr.dataset.psm!==""?D.righe[+tr.dataset.psm]:null;
    D.righe=D.righe.filter(x=>x!==r&&x!==m);renderPsDoc();return}
  if(b.dataset.pskid){psLeggi();D.cantiereId=+b.dataset.pskid;renderPsDoc();return}
  if(b.id==="psMeteo"){e.preventDefault();try{const r=await api("str_prestazione_meteo",{id:D.id});if(r.meteoErrore)toast("Meteo: "+r.meteoErrore,7000);psApriDoc(D.id)}catch(err){strErr(err)}return}
  if(b.id==="psFotoUp"){const f=$("psFoto").files;if(!f.length){toast("Scatta o scegli le foto");return}b.disabled=true;try{await caricaFile("str_prest",D.id,f);toast(`${f.length} foto caricate`);strAllegati("str_prest",D.id);$("psFoto").value=""}catch(err){strErr(err)}b.disabled=false;return}
  if(b.id==="psCopia"){psLeggi();S.psDoc={...clone(D),id:0,numero:"",data:"",meteo:null,meteoErrore:"",ore:[],versione:0,righe:D.righe.map(r=>({...r,id:0}))};renderPsDoc();toast("Copia pronta: scegli la data e salva");return}
  if(b.id==="psDel"){if(!(await ask(`Eliminare il documento ${D.numero} con i suoi allegati?`,"Elimina")))return;try{await api("str_prestazione_elimina",{id:D.id});S.psDoc=null;psApri()}catch(err){strErr(err)}}}
$("sprsBox").addEventListener("input",e=>{const t=e.target;if(t.id!=="psKq")return;const q=t.value.trim().toLowerCase();if(q.length<2){$("psKr").innerHTML="";return}
  const L=S.st.cantieri.filter(k=>k.attivo&&`${k.codice} ${k.descrizione} ${k.codiceCommittente} ${strLivK(k).map(n=>n.codice+" "+n.codiceCommittente).join(" ")}`.toLowerCase().includes(q)).slice(0,25);
  $("psKr").innerHTML=L.map(k=>`<button class="btn small" type="button" data-pskid="${k.id}">${esc(k.codice)} · ${esc(k.descrizione.slice(0,50))}</button>`).join("")||`<span class="note">Nessun cantiere.</span>`});
$("sprsBox").addEventListener("change",e=>{const t=e.target;if(!S.psDoc)return;
  if(t.dataset.psgu){psLeggi();const D=S.psDoc,a=+t.dataset.psgu,q=t.value.trim()===""?0:parseImp(t.value),i=D.righe.findIndex(x=>x.tipo==="materiale"&&x.origine==="mezzo"&&+x.mezzoId===+D.furgoneId&&+x.articoloId===a);
    const g=(S.psGiac.L||[]).find(x=>x.articoloId===a);if(!q){if(i>=0)D.righe.splice(i,1)}else if(i>=0)D.righe[i].quantita=q;else D.righe.push({tipo:"materiale",origine:"mezzo",mezzoId:D.furgoneId,articoloId:a,quantita:q,um:g?g.um:"",costoUnitario:null,descrizione:""});renderPsDoc();return}
  if(t.id==="psFurg"){psLeggi();S.psGiac=null;renderPsDoc();return}
  if(t.dataset.pscoll){const i=+t.dataset.pscoll,[g,id]=t.value.split("|");if(!id)return;psLeggi();const D=S.psDoc,p=D.righe[i];
    D.righe.push(g==="mezzo"?{tipo:"mezzo",mezzoId:+id,operatoreId:+p.dipendenteId,oreDaDip:1,quantita:p.quantita||8,note:""}:{tipo:"attrezzatura",attrezzaturaId:+id,operatoreId:+p.dipendenteId,oreDaDip:1,quantita:p.quantita||8,note:""});psSyncOre();renderPsDoc();return}
  if(t.dataset.pf==="dipendenteId"){const D=S.psDoc,tr=t.closest("[data-psr]"),r=D.righe[+tr.dataset.psr];if(r&&r.tipo==="personale"){const old=+r.dipendenteId,j=tr.dataset.psm;psLeggi();
    if(j!==undefined&&j!==""&&D.righe[+j])D.righe[+j].operatoreId=+r.dipendenteId;else if(old)D.righe.forEach(x=>{if(x.tipo!=="personale"&&x.oreDaDip&&+x.operatoreId===old)x.operatoreId=+r.dipendenteId});psSyncOre();setTimeout(renderPsDoc,0);return}}
  if(t.dataset.psmz){psLeggi();const D=S.psDoc,i=+t.dataset.psmz,p=D.righe[i],j=t.closest("[data-psr]").dataset.psm;
    if(!t.value){if(j!=="")D.righe.splice(+j,1)}else if(j!=="")D.righe[+j].mezzoId=+t.value;else D.righe.push({tipo:"mezzo",mezzoId:+t.value,operatoreId:+p.dipendenteId,oreDaDip:1,quantita:p.quantita||null,note:""});
    psSyncOre();setTimeout(renderPsDoc,0);return}
  if(t.dataset.psmq){const D=S.psDoc,r=D.righe[+t.dataset.psmq];r.oreDaDip=0;psLeggi();setTimeout(renderPsDoc,0);return}
  if(t.dataset.pf==="quantita"&&S.psDoc.righe.some(x=>x.oreDaDip)){psLeggi();setTimeout(()=>{if(S.psDoc){psLeggi();renderPsDoc()}},0);return}
  if(t.dataset.pf==="operatoreId"){psLeggi();const D=S.psDoc,r=D.righe[+t.closest("[data-psr]").dataset.psr],p=D.righe.find(x=>x.tipo==="personale"&&+x.dipendenteId===+r.operatoreId);if(p&&p.quantita)r.quantita=p.quantita;renderPsDoc();return}
  if(t.dataset.pf&&["origine","articoloId"].includes(t.dataset.pf)){psLeggi();const D=S.psDoc,r=D.righe[+t.closest("[data-psr]").dataset.psr];
  if(t.dataset.pf==="articoloId"){const a=S.psTab.articoli.find(x=>x.id===+t.value);if(a&&!r.um)r.um=a.um||""}renderPsDoc()}});
$("sprsBox").addEventListener("submit",async e=>{e.preventDefault();psLeggi();const D=S.psDoc;
  if(!D.cantiereId){toast("Scegli il cantiere.");return}
  try{const r=await api("str_prestazione_salva",{id:D.id,versione:D.versione,cantiereId:D.cantiereId,data:D.data,descrizione:D.descrizione,note:D.note,righe:D.righe,caposquadraId:D.caposquadraId||0,furgoneId:D.furgoneId||0});
    const dm=(r.documentiMag||[]).map(x=>x.numero).join(", ");toast((r.avvisi&&r.avvisi.length?`Salvato con avvisi sui documenti del personale: ${r.avvisi.join("; ")}. `:"Documento salvato. ")+(dm?`Magazzino: ${dm}. `:"")+((r.avvisiMagazzino||[]).length?r.avvisiMagazzino.join(" ")+" ":"")+(r.meteoErrore?`Meteo non scaricato: ${r.meteoErrore}`:""),r.avvisi&&r.avvisi.length||r.meteoErrore||(r.avvisiMagazzino||[]).length?10000:5000);psApriDoc(r.id)}catch(err){strErr(err)}});

/* ---------- costi orari per mese ---------- */
async function tfApri(){const F=S.tf||(S.tf={genere:"dipendente",anno:+oggiIso().slice(0,4),tutti:false});
  try{S.tfD=await api("str_tariffe",undefined,`&genere=${F.genere}&anno=${F.anno}${F.tutti?"&tutti=1":""}`)}catch(err){strErr(err);return}S.tfMod=new Map();renderTf()}
function renderTf(){const F=S.tf,D=S.tfD,M=D.modifica,q=(F.q||"").toLowerCase();
  const L=D.righe.filter(r=>!q||r.nome.toLowerCase().includes(q));
  const v=(r,m)=>{const k=r.id+"|"+m;return S.tfMod.has(k)?S.tfMod.get(k):r.costi[m]};
  $("stfBox").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Costi orari per mese</h2>${M?`<span class="actions"><button class="btn primary" type="button" id="tfSalva" ${S.tfMod.size?"":"disabled"}>Salva${S.tfMod.size?` (${S.tfMod.size})`:""}</button></span>`:""}</div>
   <p class="note">Costo orario di ogni dipendente, mezzo e attrezzatura per mese e anno: valorizza le ore dei documenti prestazione nella vista dei costi. Cella vuota = costo non indicato (il costo risulterà mancante). ${M?"Con «→» copi il valore nei mesi successivi.":""}</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
    <div class="actions" style="justify-content:flex-start">${[["dipendente","Dipendenti"],["mezzo","Mezzi"],["attrezzatura","Attrezzature"]].map(([g,n])=>`<button type="button" class="btn ${F.genere===g?"primary":""}" data-tfg="${g}">${n}</button>`).join("")}</div>
    <label>Anno<input type="number" id="tfAnno" value="${F.anno}" style="width:90px"></label>
    <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="tfTutti" ${F.tutti?"checked":""}> tutti gli attivi (non solo quelli usati nell'anno o con costi)</label>
    <label>Cerca<input id="tfQ" type="search" value="${esc(F.q||"")}"></label></div></div>
   <div class="cardwide" style="overflow:auto"><table class="list"><thead><tr><th>${F.genere==="dipendente"?"Dipendente":F.genere==="mezzo"?"Mezzo":"Attrezzatura"}</th>${MESI3.map(m=>`<th class="num">${m}</th>`).join("")}</tr></thead><tbody>
   ${L.map(r=>`<tr><td style="white-space:nowrap">${esc(r.nome)}</td>${MESI3.map((_,m)=>{const x=v(r,m);return `<td class="num" style="white-space:nowrap"><input data-tfc="${r.id}|${m}" inputmode="decimal" value="${x==null?"":esc(String(x).replace(".",","))}" style="width:62px;text-align:right;${S.tfMod.has(r.id+"|"+m)?"background:#fff7d6":""}" ${M?"":"disabled"}>${M&&m<11?`<a href="#" data-tfcp="${r.id}|${m}" title="Copia nei mesi successivi" style="text-decoration:none">→</a>`:""}</td>`}).join("")}</tr>`).join("")
     ||`<tr><td colspan="13" class="empty">${F.tutti?"Nessun elemento.":"Nessuno usato nei documenti prestazione dell'anno: spunta «tutti gli attivi» per inserire i costi in anticipo."}</td></tr>`}</tbody></table></div></div>`;
}
$("stfBox").addEventListener("change",e=>{const t=e.target,F=S.tf;
  if(t.dataset.tfc){const n=t.value.trim()===""?null:parseImp(t.value);if(n!=null&&isNaN(n)){toast("Valore non valido");return}S.tfMod.set(t.dataset.tfc,n);$("tfSalva").disabled=false;$("tfSalva").textContent=`Salva (${S.tfMod.size})`;t.style.background="#fff7d6";return}
  if(t.id==="tfAnno"){F.anno=+t.value||F.anno;tfApri()}if(t.id==="tfTutti"){F.tutti=t.checked;tfApri()}});
$("stfBox").addEventListener("input",e=>{if(e.target.id==="tfQ"){S.tf.q=e.target.value;renderTf();const x=$("tfQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)}});
$("stfBox").addEventListener("click",async e=>{const b=e.target.closest("button,a");if(!b)return;
  if(b.dataset.tfg){if(S.tfMod.size&&!(await ask("Ci sono costi non salvati: cambiando li perdi. Continuare?","Continua")))return;S.tf.genere=b.dataset.tfg;tfApri();return}
  if(b.dataset.tfcp){e.preventDefault();const [id,m]=b.dataset.tfcp.split("|").map(Number);const inp=document.querySelector(`[data-tfc="${id}|${m}"]`);const n=inp.value.trim()===""?null:parseImp(inp.value);
    for(let i=m;i<12;i++)S.tfMod.set(`${id}|${i}`,n);renderTf();return}
  if(b.id==="tfSalva"){const celle=[...S.tfMod].map(([k,c])=>{const [refId,m]=k.split("|").map(Number);return {refId,mese:m+1,costo:c}});
    try{await api("str_tariffe_salva",{genere:S.tf.genere,anno:S.tf.anno,celle});toast("Costi salvati");tfApri()}catch(err){strErr(err)}}});

/* ---------- vista del capo cantiere: costi per giorno, contabilità sulle voci di elenco prezzi, costi/ricavi ---------- */
const CO_SEZ={personale:"Manodopera",mezzo:"Mezzi",attrezzatura:"Attrezzature",materiale:"Materiali",noleggio:"Noleggi"};
async function coApri(){const F=S.coF||(S.coF={q:"",con:true});
  try{S.coK=(await api("str_costi_cantieri",undefined,`&q=${encodeURIComponent(F.q)}${F.con?"&conCosti=1":""}`)).cantieri}catch(err){strErr(err);return}renderCo()}
function renderCo(){
  const F=S.coF,C=S.co,G=S.coG;
  const lista=`<div class="card" style="padding:10px;max-width:none"><b>Cantieri</b>
     <input id="coQ" type="search" value="${esc(F.q)}" placeholder="codice, descrizione, ODL o rapportino…" style="width:100%;margin:6px 0">
     <label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" id="coCon" ${F.con?"checked":""}> solo cantieri con costi registrati</label>
     <div style="max-height:70vh;overflow:auto;margin-top:6px">${S.coK.map(k=>`<div class="click" data-cok="${k.id}" style="padding:5px 6px;border-radius:6px;cursor:pointer;${C&&C.cantiere.id===k.id?"background:var(--accent-soft)":""}"><b>${esc(k.codice)}</b> <span class="note">${k.giorni?`${k.giorni} gg · ult. ${itDate(k.ultima)}`:""}</span><br><span style="font-size:12.5px">${esc(k.descrizione)}</span><br><span class="note">${esc(k.committente)}${k.odlCliente?` · ODL ${esc(k.odlCliente)}`:""}${k.codiceCommittente?` · R ${esc(k.codiceCommittente)}`:""}</span></div>`).join("")||`<p class="note">Nessun cantiere.</p>`}</div>
     ${S.coK.length>=300?`<p class="note">Primi 300: affina la ricerca.</p>`:""}</div>`;
  const date=C?`<div class="card" style="padding:10px;max-width:none"><b>Giorni con costi</b>
     <div style="max-height:70vh;overflow:auto;margin-top:6px"><div class="click" data-cod="" style="padding:5px 6px;border-radius:6px;cursor:pointer;${G&&G.data===""?"background:var(--accent-soft)":""}"><b>Tutto il cantiere</b></div>
     ${C.date.map(d=>`<div class="click" data-cod="${d.data}" style="padding:5px 6px;border-radius:6px;cursor:pointer;${G&&G.data===d.data?"background:var(--accent-soft)":""}"><b>${itDate(d.data)}</b>${d.mancanti?` <span class="pill warn" title="Costi orari o unitari mancanti">!</span>`:""}<br><span class="note">${fmtQ(d.ore)} h · costi ${eurP(d.costi)}${d.ricavi?` · ricavi ${eurP(d.ricavi)}`:""}</span></div>`).join("")||`<p class="note">Nessun costo registrato.</p>`}</div>
     ${C.modifica?`<div style="margin-top:8px"><label style="font-size:12.5px">Altro giorno<input type="date" id="coAltro"></label></div>`:""}</div>`:"";
  $("scoBox2").innerHTML=`<div style="display:grid;grid-template-columns:300px ${C?"210px":""} 1fr;gap:12px;align-items:start">${lista}${date}<div id="coDett">${C?(G?coDettHtml():`<div class="card"><p class="note">Scegli un giorno (o «Tutto il cantiere»).</p></div>`):`<div class="card"><h2 style="margin-top:0">Costi e contabilità dei cantieri</h2><p class="note">Scegli un cantiere a sinistra: vedrai i giorni con costi e, per ogni giorno, il dettaglio dei costi (manodopera persona per persona, mezzi, attrezzature, materiali, noleggi), la contabilità sulle voci di elenco prezzi e l'analisi costi/ricavi.</p></div>`}</div></div>`;
}
function coDettHtml(){
  const C=S.co,G=S.coG,tutto=G.data==="";
  const sez=tp=>{const X=G.costi[tp];if(!X.righe.length)return "";const ore=["personale","mezzo","attrezzatura"].includes(tp);
    return `<tr class="sthead"><td colspan="${tutto?7:6}"><b>${CO_SEZ[tp]}</b></td></tr>${X.righe.map(r=>`<tr><td>${esc(r.nome)}${r.origine&&tp==="materiale"?` <span class="note">(${esc(PS_ORIGINI[r.origine]||r.origine)}${r.fornitore?" · "+esc(r.fornitore):""}${r.documento?" · "+esc(r.documento):""})</span>`:""}${tp==="noleggio"&&r.fornitore?` <span class="note">(${esc(r.fornitore)}${r.documento?" · "+esc(r.documento):""})</span>`:""}</td>
      ${tutto?`<td class="note">${ore?esc(r.mese):itDate(r.data)}</td>`:""}<td class="note">${Object.entries(r.documenti).map(([n,id])=>`<a href="#" data-psapri="${id}">${esc(n)}</a>`).join(" ")}</td>
      <td class="num">${fmtQ(r.quantita)} ${esc(r.um||"")}</td><td class="num">${r.costoUnitario==null?`<span class="pill warn" title="${ore?"Manca il costo orario del mese":"Manca il costo unitario"}">manca</span>`:eurP(r.costoUnitario)}</td><td class="num">${eurP(r.importo)}</td><td></td></tr>`).join("")}
      <tr><td colspan="${tutto?3:2}" class="num"><i>Totale ${CO_SEZ[tp].toLowerCase()}</i></td><td class="num"><b>${ore?fmtQ(X.quantita)+" h":""}</b></td><td></td><td class="num"><b>${eurP(X.importo)}</b></td><td></td></tr>`};
  const M=C.modifica&&!tutto,L=C.listino;
  const cont=G.contabilita;
  const contHtml=`<div class="card" style="max-width:none;margin-top:10px"><div class="rowflex"><h3 style="margin:0">Contabilità — voci di elenco prezzi${tutto?" (tutti i giorni)":""}</h3>${M?`<span class="actions"><button class="btn" type="button" disabled title="Arriverà con la fase 4: proposta di voci e quantità dalle contabilità passate">Proponi con AI</button><button class="btn primary" type="button" id="coContSalva">Salva contabilità</button></span>`:""}</div>
    <p class="note">${L?`Listino <b>${esc(L.codice)}</b> · ${esc(L.nome)} · ribasso <b>${nf.format(L.ribasso)}%</b> (da ${esc(L.da)})`:`<span class="over">Nessun listino collegato ad accordo quadro, attuativo o ODL del cantiere: collegalo in Elenco prezzi e listini.</span>`}</p>
    <table class="list"><thead><tr>${tutto?"<th>Data</th>":""}<th>Voce</th><th>Descrizione</th><th class="num">Quantità</th><th>U.M.</th><th class="num">Prezzo</th><th class="num">Netto</th><th class="num">Importo</th>${M?"<th></th>":""}</tr></thead><tbody>
    ${cont.map((r,i)=>`<tr data-coi="${i}">${tutto?`<td>${itDate(r.data)}</td>`:""}<td><b>${esc(r.codice)}</b></td><td class="note" title="${esc(r.descrizione)}">${esc(r.descrizione.slice(0,120))}${r.descrizione.length>120?"…":""}</td>
      <td class="num">${M?`<input data-coq="${i}" inputmode="decimal" value="${esc(String(r.quantita).replace(".",","))}" style="width:80px;text-align:right">`:fmtQ(r.quantita)}</td><td>${esc(r.um)}</td><td class="num">${eurP(r.prezzo)}</td><td class="num">${eurP(r.netto)}</td><td class="num">${eurP(r.importo)}</td>${M?`<td><button class="btn small danger" type="button" data-codel="${i}">✕</button></td>`:""}</tr>`).join("")||`<tr><td colspan="9" class="empty">Nessuna voce.</td></tr>`}</tbody>
    <tfoot><tr><td colspan="${tutto?7:6}" class="num"><b>Totale ricavi</b></td><td class="num"><b>${eurP(G.ricavi)}</b></td>${M?"<td></td>":""}</tr></tfoot></table>
    ${M&&L?`<div style="margin-top:6px"><input id="coVq" placeholder="aggiungi voce: cerca codice o descrizione…" style="width:420px"><div id="coVr" class="flchk"></div></div>`:""}</div>`;
  const cc=G.costi,marg=G.margine;
  const analisi=`<div class="card" style="max-width:none;margin-top:10px"><h3 style="margin-top:0">Analisi costi / ricavi${tutto?" del cantiere":" del giorno"}</h3>
    <table class="list" style="max-width:520px"><tbody><tr><td><b>Ricavi</b> (contabilità netta)</td><td class="num"><b>${eurP(G.ricavi)}</b></td></tr>
    ${Object.keys(CO_SEZ).map(tp=>`<tr><td style="padding-left:20px">${CO_SEZ[tp]}</td><td class="num">${eurP(cc[tp].importo)}</td></tr>`).join("")}
    <tr><td><b>Costi</b></td><td class="num"><b>${eurP(G.totaleCosti)}</b></td></tr>
    <tr><td><b>Margine</b></td><td class="num ${marg<0?"neg":""}"><b>${eurP(marg)}</b>${G.marginePerc!=null?` (${nf.format(G.marginePerc)}%)`:""}</td></tr></tbody></table>
    ${G.costiMancanti?`<p class="note"><span class="pill warn">!</span> ${G.costiMancanti} righe senza costo (orario del mese o unitario): il costo è sottostimato. Inserisci i costi in Costi → Costi orari.</p>`:""}</div>`;
  return `<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">${esc(C.cantiere.codice)} · ${tutto?"tutto il cantiere":itDate(G.data)}</h2>${!tutto&&C.modifica&&puoM("str_prestazioni")?`<button class="btn small" type="button" data-conuova="1">+ Documento prestazione</button>`:""}</div>
    <p class="note">${esc(C.cantiere.descrizione)} · ${C.cantiere.livelli.map(n=>`${STR_SIGLE[n.tipo]} ${esc(n.codice)}${n.codiceCommittente?` (${esc(n.codiceCommittente)})`:""}`).join(" · ")}${C.cantiere.codiceCommittente?` · rapportino ${esc(C.cantiere.codiceCommittente)}`:""}</p>
    <table class="list"><thead><tr><th>Voce di costo</th>${tutto?"<th>Mese / data</th>":""}<th>Documenti</th><th class="num">Quantità</th><th class="num">Costo unit.</th><th class="num">Importo</th><th></th></tr></thead>
    <tbody>${Object.keys(CO_SEZ).map(sez).join("")||`<tr><td colspan="7" class="empty">Nessun costo registrato${tutto?"":" in questo giorno"}.</td></tr>`}</tbody>
    <tfoot><tr><td colspan="${tutto?5:4}" class="num"><b>Totale costi</b></td><td class="num"><b>${eurP(G.totaleCosti)}</b></td><td></td></tr></tfoot></table></div>${contHtml}${analisi}${tutto&&C.documenti?coDocHtml(C.documenti):""}`;
}
/* ordini e documenti del cantiere (motore documenti): ordinato e fatturato al cliente, acquisti dai fornitori */
function coDocHtml(X){const r=(l,v,b)=>`<tr><td>${b?"<b>":""}${l}${b?"</b>":""}</td><td class="num">${b?"<b>":""}${v==null?"—":eurP(v)}${b?"</b>":""}</td></tr>`;
  return `<div class="card" style="max-width:none;margin-top:10px"><h3 style="margin:0 0 6px">Ordini e documenti del cantiere</h3>
   <div style="display:flex;gap:16px;flex-wrap:wrap"><table class="list" style="max-width:420px"><tbody><tr class="sthead"><td colspan="2"><b>Cliente</b></td></tr>${r("Importo stimato del cantiere",X.importoStimato)}${r("Ordinato dal cliente",X.ordinatoCliente,1)}${r("Fatturato",X.fatturatoCliente)}${r("Da fatturare",X.daFatturare,1)}
     ${X.importoStimato!=null?r("Stimato non ancora ordinato",X.importoStimato-X.ordinatoCliente):""}</tbody></table>
    <table class="list" style="max-width:420px"><tbody><tr class="sthead"><td colspan="2"><b>Fornitori</b></td></tr>${r("Ordinato ai fornitori",X.ordinatoFornitori,1)}${r("Ricevuto (DDT)",X.ricevutoFornitori)}${r("Fatturato dai fornitori",X.fatturatoFornitori)}</tbody></table></div>
   ${X.documenti.length?`<table class="list" style="margin-top:8px"><thead><tr><th>Documento</th><th>Data</th><th>Intestatario</th><th class="num">Totale</th><th>Stato</th></tr></thead><tbody>${X.documenti.map(d=>`<tr class="click" data-codoc="${d.id}"><td><b>${esc(d.numero)}</b> <span class="note">${esc(d.tipo)}</span></td><td>${itDate(d.data)}</td><td>${esc(d.intestatario)}</td><td class="num">${d.totale!=null?eurP(d.totale):""}</td><td>${esc((S.md&&S.md.dati?S.md.dati.stati:{})[d.stato]||d.stato)}</td></tr>`).join("")}</tbody></table>`:`<p class="note">Nessun documento collegato al cantiere.</p>`}</div>`;
}
async function coApriCantiere(id){try{S.co=await api("str_costi_cantiere",undefined,`&id=${id}`)}catch(err){strErr(err);return}S.coG=null;renderCo();if(S.co.date.length)coApriGiorno(S.co.date[0].data)}
async function coApriGiorno(d){try{S.coG=await api("str_costi_giorno",undefined,`&id=${S.co.cantiere.id}&data=${d}`)}catch(err){strErr(err);return}renderCo()}
function coLeggi(){document.querySelectorAll("[data-coq]").forEach(i=>{const r=S.coG.contabilita[+i.dataset.coq];const n=parseImp(i.value);if(!isNaN(n)){r.quantita=n;r.importo=Math.round(n*r.netto*100)/100}})}
$("scoBox2").addEventListener("click",async e=>{const dc=e.target.closest("[data-codoc]");if(dc){S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={id:+dc.dataset.codoc};showView("strdoc");return}const b=e.target.closest("[data-cok],[data-cod],button,a");if(!b)return;
  if(b.dataset.cok){coApriCantiere(+b.dataset.cok);return}
  if(b.dataset.cod!==undefined){coApriGiorno(b.dataset.cod);return}
  if(b.dataset.psapri){e.preventDefault();psApriDoc(+b.dataset.psapri);return}
  if(b.dataset.conuova){await psTabelle().catch(()=>{});S.psDoc={id:0,cantiereId:S.co.cantiere.id,data:S.coG.data,descrizione:"",note:"",righe:[],versione:0,modifica:true};showView("strprestazioni");renderPsDoc();return}
  if(b.dataset.codel!==undefined){coLeggi();S.coG.contabilita.splice(+b.dataset.codel,1);renderCo();return}
  if(b.dataset.coadd){coLeggi();const v=S.co.voci.find(x=>x.id===+b.dataset.coadd),L=S.co.listino;const n=Math.round(v.prezzo*(1-L.ribasso/100)*10000)/10000;
    S.coG.contabilita.push({voceId:v.id,codice:v.codice,descrizione:v.descrizione,um:v.um,quantita:1,prezzo:v.prezzo,ribasso:L.ribasso,netto:n,importo:Math.round(n*100)/100,note:""});renderCo();return}
  if(b.id==="coContSalva"){coLeggi();try{await api("str_contabilita_salva",{cantiereId:S.co.cantiere.id,data:S.coG.data,righe:S.coG.contabilita.map(r=>({voceId:r.voceId,quantita:r.quantita,note:r.note||""}))});
    toast("Contabilità salvata");const d=S.coG.data;await coApriCantiere(S.co.cantiere.id);coApriGiorno(d)}catch(err){strErr(err)}}});
$("scoBox2").addEventListener("change",e=>{const t=e.target;
  if(t.id==="coCon"){S.coF.con=t.checked;coApri()}
  if(t.id==="coAltro"&&t.value){S.coG={data:t.value,costi:{personale:{righe:[],quantita:0,importo:0},mezzo:{righe:[],quantita:0,importo:0},attrezzatura:{righe:[],quantita:0,importo:0},materiale:{righe:[],quantita:0,importo:0},noleggio:{righe:[],quantita:0,importo:0}},totaleCosti:0,costiMancanti:0,contabilita:[],ricavi:0,margine:0,marginePerc:null};coApriGiorno(t.value)}});
$("scoBox2").addEventListener("input",e=>{const t=e.target;
  if(t.id==="coQ"){clearTimeout(S.coT);S.coT=setTimeout(()=>{S.coF.q=t.value.trim();coApri().then(()=>{const x=$("coQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)})},350);return}
  if(t.id==="coVq"){const q=t.value.trim().toLowerCase();$("coVr").innerHTML=q.length<2?"":S.co.voci.filter(v=>`${v.codice} ${v.descrizione}`.toLowerCase().includes(q)).slice(0,30).map(v=>`<button class="btn small" type="button" data-coadd="${v.id}" title="${esc(v.descrizione)}">${esc(v.codice)} · ${esc(v.descrizione.slice(0,50))} · ${eurP(v.prezzo)}/${esc(v.um)}</button>`).join("")||`<span class="note">Nessuna voce nel listino.</span>`}});

/* ================= Strade: personale (anagrafica, documenti, riepilogo come il foglio Excel) ================= */
const DIP_CAMPI_LAB={data:"Data",scadenza:"Scadenza",prevista:"Data prevista di acquisizione",numero:"Numero",ore:"Ore",livello:"Livello",rischio:"Livello di rischio",tronco:"Tronco",contratto:"Accordo quadro / attuativo",categorie:"Categorie",stato:"Stato",giudizio:"Giudizio",limitazioni:"Limitazioni / prescrizioni",tipo_contratto:"Tipo di contratto",ccnl:"CCNL e livello",tag:"Tag (esperienze, abilità)",descrizione:"Descrizione"};
const dipNome=d=>`${d.cognome} ${d.nome}`.trim();
const pdTab=(t,id)=>((S.pd.tabelle[t]||[]).find(x=>x.id===id)||{}).valore||"";
const pdTipo=id=>S.pd.tipi.find(t=>t.id===id);
const pdArea=id=>(S.pd.aree.find(a=>a.id===id)||{}).nome||"";
function pdStatoDoc(x){if(!x)return "";const st=(x.stato||"").toLowerCase();if(["ritirata","da convertire","non può guidare","rigettato","sospesa"].includes(st))return "bad";
  if(st==="da fare")return "dafare";const g=giorniA(x.scadenza);return g==null?"ok":g<0?"bad":g<=60?"warn":"ok"}
const PD_COL={bad:"#f8d7da",warn:"#ffe8b3",ok:"#e6f4ea",dafare:"#e3ecfa"};
/* documento "attuale" di un tipo: il più recente per scadenza o data */
function pdAttuale(L){return [...L].sort((a,b)=>((b.scadenza||b.data||"")+"").localeCompare((a.scadenza||a.data||"")+""))[0]}
function pdCella(d,t){
  const L=d.docs.filter(x=>x.tipoId===t.id);if(!L.length)return {txt:"",cls:""};
  if(t.speciale==="patente"){const x=pdAttuale(L);const cat=(x.categorie||[]).map(c=>c.cat+(c.scadenza?` (${itDate(c.scadenza)})`:"")).join(", ");return {txt:(x.stato&&x.stato!=="valida"?x.stato.toUpperCase()+" · ":"")+(cat||"")+(x.scadenza?` · scad. ${itDate(x.scadenza)}`:""),cls:pdStatoDoc(x),cerca:(x.categorie||[]).map(c=>c.cat).join(" ")}}
  if(t.speciale==="assunzione"){const x=pdAttuale(L.filter(y=>!y.padreId));const v=d.docs.filter(y=>y.padreId===x.id).sort((a,b)=>(b.data||"").localeCompare(a.data||""))[0];const term=v?v.scadenza:x.scadenza;
    const lv=S.pd.ccnl.flatMap(c=>c.livelli.map(l=>({...l,c}))).find(l=>l.id===((v&&v.ccnlLivelloId)||x.ccnlLivelloId));
    return {txt:`${itDate(x.data)||"?"}${term?" → "+itDate(term):" · indet."}${L.filter(y=>!y.padreId).length>1?` (${L.filter(y=>!y.padreId).length})`:""}${lv?` · ${lv.c.nome}${lv.c.variante?" "+lv.c.variante:""} ${lv.livello}`:""}`,cls:v&&v.tipoContratto==="cessazione"?"bad":(term?pdStatoDoc({scadenza:term}):"ok")}}
  if(t.speciale==="permesso"){const val=L.filter(x=>pdStatoDoc(x)!=="bad");const mn=val.map(x=>x.scadenza).filter(Boolean).sort()[0];
    return {txt:`${val.length} validi${mn?` · 1ª scad. ${itDate(mn)}`:""}`,cls:val.length?pdStatoDoc({scadenza:mn}):"bad",title:L.map(x=>`${pdContratto(x)} · ${x.numero||""} · ${itDate(x.scadenza)||x.stato}`).join("\n")}}
  if(t.speciale==="ods"||t.speciale==="visita"){const x=pdAttuale(L);return {txt:(t.speciale==="visita"?(itDate(x.scadenza)||itDate(x.data))+" ":"")+(x.limitazioni||"").split("\n").filter(Boolean).join("; "),cls:t.speciale==="visita"?pdStatoDoc(x):"",title:x.limitazioni}}
  if(t.campi.includes("tronco")&&L.some(x=>x.tronco))return {txt:L.map(x=>`${x.tronco||""} ${itDate(x.data)||x.stato||""}`.trim()).join(", "),cls:pdStatoDoc(pdAttuale(L))};
  const x=pdAttuale(L);return {txt:x.stato==="da fare"?`da fare${x.prevista?" "+itDate(x.prevista):""}`:(itDate(x.scadenza)||itDate(x.data)||x.stato||x.descrizione||"✓")+(x.livello?` liv.${x.livello}`:""),cls:pdStatoDoc(x),title:x.note||""};
}
/* testo breve della cella (vista compatta): date gg/mm/aa, dettagli nel suggerimento */
const dBreve=d=>d?`${d.slice(8,10)}/${d.slice(5,7)}/${d.slice(2,4)}`:"";
function pdCellaBreve(d,t){const c=pdCella(d,t);if(!c.txt)return c;const L=d.docs.filter(x=>x.tipoId===t.id);let txt=c.txt;
  if(t.speciale==="patente"){const x=pdAttuale(L);txt=(x.stato&&x.stato!=="valida"?"⚠ ":"")+(x.categorie||[]).map(k=>k.cat.replace("CQC merci","CQC")).join(" ")}
  else if(t.speciale==="assunzione"){const x=pdAttuale(L.filter(y=>!y.padreId));const v=d.docs.filter(y=>y.padreId===x.id).sort((a,b)=>(b.data||"").localeCompare(a.data||""))[0];const term=v?v.scadenza:x.scadenza;txt=term?dBreve(term):"indet."}
  else if(t.speciale==="permesso"){txt=String(L.filter(x=>pdStatoDoc(x)!=="bad").length)}
  else if(t.speciale==="ods"){txt=pdAttuale(L).limitazioni?"⚠":""}
  else if(t.speciale==="visita"){const x=pdAttuale(L);txt=dBreve(x.scadenza)||dBreve(x.data)}
  else{const x=pdAttuale(L);txt=x.stato==="da fare"?(x.prevista?"→"+dBreve(x.prevista):"da fare"):(dBreve(x.scadenza)||dBreve(x.data)||(x.stato?x.stato.slice(0,8):"✓"))+(L.length>1&&t.campi.includes("tronco")?` (${L.length})`:"")}
  return {...c,txt,title:c.title||c.txt}}
function pdContratto(x){const a=x.attId?S.pd.att.find(y=>y.id===x.attId):null,q=x.aqId?S.pd.aq.find(y=>y.id===x.aqId):null;return a?`ATT ${a.codice}`:q?`AQ ${q.codice}`:(x.contratto?`contratto ${x.contratto} (da collegare)`:"")}
async function pdApri(){
  const F=S.pdF||(S.pdF={q:"",area:"",mans:"",pat:"",gruppo:"",scad:"",cessati:false,estesa:true});
  if(S.dipApri){const id=S.dipApri;S.dipApri=null;try{await pdCarica()}catch(err){strErr(err);return}pdScheda(id,S.dipVaiT);S.dipVaiT=null;return}
  try{await pdCarica()}catch(err){strErr(err);return}
  if(S.dipEd)renderPdScheda();else renderPd();
}
async function pdCarica(){const v=S.pdF&&S.pdF.statoV||"in_forza";S.pd=await api("str_pers_dati",undefined,`&stato=${v}`)}
function pdNascoste(){if(!S.pdHide){try{S.pdHide=new Set(JSON.parse(localStorage.getItem("pdColNascoste")||"[]"))}catch(e){S.pdHide=new Set()}}return S.pdHide}
function pdColonne(){const F=S.pdF,H=pdNascoste();return S.pd.tipi.filter(t=>t.attivo&&t.inRiepilogo&&t.speciale!=="variazione"&&(!F.gruppo||t.gruppo===F.gruppo)&&!H.has(t.id))}
/* ---------- filtri avanzati: un campo per filtro, più valori (OR tra i valori, AND tra i filtri) ---------- */
const PD_STATI_DOC={valido:"Valido",scadenza:"In scadenza (60 gg)",scaduto:"Scaduto / non valido",dafare:"Da fare",mancante:"Mancante"};
const PD_CLS2ST={ok:"valido",warn:"scadenza",bad:"scaduto",dafare:"dafare","":"mancante"};
function pdCampiFiltro(){
  const P=S.pd,T=P.tabelle,tab=t=>()=>(T[t]||[]).map(x=>[x.id,x.valore]),pat=P.tipi.find(t=>t.speciale==="patente"),ass=P.tipi.find(t=>t.speciale==="assunzione"),perm=P.tipi.find(t=>t.speciale==="permesso");
  const liv=P.ccnl.flatMap(c=>c.livelli.map(l=>({...l,c})));
  const assAtt=d=>{const L=ass?d.docs.filter(x=>x.tipoId===ass.id&&!x.padreId):[];return L.length?pdAttuale(L):null};
  const F=[
    {k:"area",g:"Anagrafica",n:"Area (principale o aggiuntiva)",o:()=>P.aree.map(a=>[a.id,a.nome]),v:d=>[...new Set([d.areaId,...d.aree])].filter(Boolean)},
    {k:"mansione",g:"Anagrafica",n:"Mansione",o:tab("mansione"),v:d=>[d.mansioneId]},
    {k:"dettagli",g:"Anagrafica",n:"Dettagli mansione",o:tab("dettaglio_mansione"),v:d=>d.dettagli},
    {k:"alloggio",g:"Anagrafica",n:"Alloggio",o:()=>[[0,"(nessuno)"],...P.alloggi.map(a=>[a.id,a.nome])],v:d=>[d.alloggioId||0]},
    {k:"cittadinanza",g:"Anagrafica",n:"Cittadinanza",o:tab("cittadinanza"),v:d=>[d.cittadinanzaId]},
    {k:"luogo",g:"Anagrafica",n:"Comune / stato di nascita",o:tab("luogo_nascita"),v:d=>[d.luogoNascitaId]},
    {k:"sesso",g:"Anagrafica",n:"Sesso",o:()=>[["M","M"],["F","F"],["","(non indicato)"]],v:d=>[d.sesso||""]},
    {k:"eta",g:"Anagrafica",n:"Fascia d'età",o:()=>[["<30","meno di 30"],["30-44","30–44"],["45-59","45–59"],["60+","60 e oltre"],["?","(data mancante)"]],v:d=>{if(!d.dataNascita)return ["?"];const a=(Date.now()-Date.parse(d.dataNascita))/31557600000;return [a<30?"<30":a<45?"30-44":a<60?"45-59":"60+"]}},
    {k:"contatti",g:"Anagrafica",n:"Contatti mancanti",o:()=>[["email","senza email"],["tel","senza telefono"],["cf","senza codice fiscale"]],v:d=>[!d.email&&"email",!d.telefono&&"tel",!d.codiceFiscale&&"cf"].filter(Boolean)},
    {k:"t_scarpe",g:"Taglie",n:"Taglia scarpe",o:tab("taglia_scarpe"),v:d=>[d.tagliaScarpeId]},
    {k:"t_giubbotto",g:"Taglie",n:"Taglia giubbotto",o:tab("taglia_giubbotto"),v:d=>[d.tagliaGiubbottoId]},
    {k:"t_maglia",g:"Taglie",n:"Taglia maglia",o:tab("taglia_maglia"),v:d=>[d.tagliaMagliaId]},
    {k:"t_pantaloni",g:"Taglie",n:"Taglia pantaloni",o:tab("taglia_pantaloni"),v:d=>[d.tagliaPantaloniId]},
  ];
  if(pat)F.push({k:"patcat",g:"Contratto e guida",n:"Patente: categoria valida",o:()=>P.categoriePatente.map(c=>[c,c]),v:d=>d.docs.filter(x=>x.tipoId===pat.id&&!["ritirata","da convertire","non può guidare"].includes(x.stato)).flatMap(x=>(x.categorie||[]).filter(c=>!c.scadenza||c.scadenza>=oggiIso()).map(c=>c.cat))});
  if(ass){F.push({k:"contratto",g:"Contratto e guida",n:"Tipo di contratto",o:()=>Object.entries(P.tipiContratto).filter(([k])=>!["proroga","trasformazione","cessazione"].includes(k)),v:d=>{const x=assAtt(d);return x?[x.tipoContratto]:[]}});
    F.push({k:"ccnl",g:"Contratto e guida",n:"CCNL",o:()=>P.ccnl.map(c=>[c.id,c.nome+(c.variante?" "+c.variante:"")]),v:d=>{const x=assAtt(d),l=x&&liv.find(y=>y.id===x.ccnlLivelloId);return l?[l.c.id]:[]}});
    F.push({k:"livello",g:"Contratto e guida",n:"Livello / qualifica",o:()=>liv.map(l=>[l.id,`${l.c.nome}${l.c.variante?" "+l.c.variante:""} · ${l.livello} ${l.qualifica}`]),v:d=>{const x=assAtt(d);return x&&x.ccnlLivelloId?[x.ccnlLivelloId]:[]}});
    F.push({k:"termine",g:"Contratto e guida",n:"Termine del contratto",o:()=>[["indet","indeterminato / senza termine"],["30","entro 30 giorni"],["90","entro 90 giorni"],["passato","già passato"]],v:d=>{const x=assAtt(d);if(!x)return [];const v=d.docs.filter(y=>y.padreId===x.id).sort((a,b)=>(b.data||"").localeCompare(a.data||""))[0];const term=v?v.scadenza:x.scadenza;const g=giorniA(term||null);return g==null?["indet"]:[g<0?"passato":g<=30?"30":g<=90?"90":"oltre"]}})}
  if(perm)F.push({k:"permesso",g:"Permessi a manovre",n:"Permesso valido per",o:()=>[...P.aq.map(a=>["aq:"+a.id,"AQ "+a.codice+" · "+a.descrizione]),...P.att.map(a=>["att:"+a.id,"ATT "+a.codice+" · "+a.descrizione])],v:d=>d.docs.filter(x=>x.tipoId===perm.id&&pdStatoDoc(x)!=="bad").flatMap(x=>[x.attId&&"att:"+x.attId,x.aqId&&"aq:"+x.aqId].filter(Boolean))});
  // ogni tipo di documento: stato (valido, in scadenza, scaduto, da fare, mancante)
  for(const t of P.tipi.filter(t=>t.attivo&&t.speciale!=="variazione"&&t.speciale!=="permesso"))F.push({k:"doc:"+t.id,g:"Documenti: "+t.gruppo,n:t.nome,o:()=>Object.entries(PD_STATI_DOC),v:d=>[PD_CLS2ST[pdCella(d,t).cls||""]||"valido"]});
  const NASC=new Set(P.campiNascosti||[]),dip={cittadinanza:"cittadinanza",luogo:"luogo_nascita",sesso:"sesso",eta:"data_nascita",alloggio:"alloggio",mansione:"mansione",dettagli:"mansione",t_scarpe:"taglie",t_giubbotto:"taglie",t_maglia:"taglie",t_pantaloni:"taglie"};
  return F.filter(f=>!(dip[f.k]&&NASC.has(dip[f.k]))&&!(f.k==="contatti"&&NASC.size));
}
function pdFiltrati(){const F=S.pdF,q=F.q.toLowerCase(),AV=(F.av||[]).filter(f=>f.valori.length),C=pdCampiFiltro();
  const def=Object.fromEntries(C.map(c=>[c.k,c]));
  return S.pd.dipendenti.filter(d=>(!q||`${d.codiceProject} ${dipNome(d)} ${d.codiceFiscale} ${d.email} ${d.telefono}`.toLowerCase().includes(q))&&(!F.area||d.aree.includes(+F.area)||d.areaId===+F.area)
    &&AV.every(f=>{const c=def[f.k];if(!c)return true;const v=c.v(d).map(String);return f.escludi?!f.valori.some(x=>v.includes(String(x))):f.valori.some(x=>v.includes(String(x)))})
    &&(!F.scad||pdColonne().some(t=>{const c=pdCella(d,t).cls;return F.scad==="scaduti"?c==="bad":F.scad==="60"?c==="warn"||c==="bad":c==="dafare"})))}
/* viste salvate (filtri + colonne) nel browser */
function pdViste(){try{return JSON.parse(localStorage.getItem("pdViste")||"{}")}catch(e){return {}}}
function pdVisteSalva(v){try{localStorage.setItem("pdViste",JSON.stringify(v))}catch(e){toast("Il browser non permette di salvare le viste")}}
function pdFiltriHtml(){
  const F=S.pdF,AV=F.av||(F.av=[]),C=pdCampiFiltro(),def=Object.fromEntries(C.map(c=>[c.k,c])),gr=[...new Set(C.map(c=>c.g))];
  const righe=AV.map((f,i)=>{const c=def[f.k];if(!c)return "";const O=c.o(),q=(f.q||"").toLowerCase();
    const sel=f.valori.map(x=>(O.find(o=>String(o[0])===String(x))||[x,x])[1]);
    return `<div class="rowflex" style="align-items:flex-start;gap:8px;padding:4px 0;border-bottom:1px solid var(--line)">
      <div style="min-width:220px"><b style="font-size:12.5px">${esc(c.n)}</b><br><span class="note">${esc(c.g)}</span><br><label class="chk" style="flex-direction:row;font-size:12px"><input type="checkbox" data-avesc="${i}" ${f.escludi?"checked":""}> escludi</label></div>
      <div style="flex:1"><details ${f.aperto?"open":""} data-avdet="${i}"><summary style="cursor:pointer;font-size:12.5px">${sel.length?sel.map(x=>`<span class="pill">${esc(x)}</span>`).join(" "):`<span class="note">scegli uno o più valori…</span>`}</summary>
        <div style="margin-top:4px">${O.length>12?`<input data-avq="${i}" value="${esc(f.q||"")}" placeholder="cerca tra ${O.length} valori…" style="width:260px;margin-bottom:4px">`:""}
        <div class="flchk" style="max-height:180px;overflow:auto">${O.filter(o=>!q||String(o[1]).toLowerCase().includes(q)).slice(0,300).map(o=>`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" data-avv="${i}" value="${esc(String(o[0]))}" ${f.valori.map(String).includes(String(o[0]))?"checked":""}> ${esc(o[1])}</label>`).join("")}</div></div></details></div>
      <button class="btn small danger" type="button" data-avdel="${i}" title="Togli il filtro">✕</button></div>`}).join("");
  const viste=pdViste();
  return `<div class="card" style="max-width:none;padding:8px 10px;margin-bottom:8px"><div class="rowflex"><b>Filtri avanzati</b><span class="actions">
     <select id="avAdd" style="max-width:280px"><option value="">+ Aggiungi un filtro…</option>${gr.map(g=>`<optgroup label="${esc(g)}">${C.filter(c=>c.g===g&&!AV.some(f=>f.k===c.k)).map(c=>`<option value="${c.k}">${esc(c.n)}</option>`).join("")}</optgroup>`).join("")}</select>
     ${AV.length?`<button class="btn small" type="button" id="avReset">Azzera</button>`:""}<button class="btn small" type="button" id="avChiudi">Chiudi</button></span></div>
    ${righe||`<p class="note" style="margin:4px 0">Aggiungi i campi su cui filtrare: per ognuno scegli uno o più valori (basta uno dei valori; con «escludi» il contrario). Più filtri insieme devono valere tutti. Per i documenti filtri per stato: valido, in scadenza, scaduto, da fare, mancante.</p>`}
    <div class="rowflex" style="margin-top:6px"><span class="note">Viste salvate (filtri e colonne, in questo browser):</span><span class="actions"><select id="avVista"><option value="">—</option>${Object.keys(viste).map(n=>`<option>${esc(n)}</option>`).join("")}</select>${Object.keys(viste).length?`<button class="btn small danger" type="button" id="avVistaDel">Elimina vista</button>`:""}<input id="avVistaNome" placeholder="nome della vista" style="width:150px"><button class="btn small" type="button" id="avVistaSalva">Salva vista</button></span></div></div>`;
}
function renderPd(){
  const P=S.pd,F=S.pdF,C=pdColonne(),L=pdFiltrati(),M=P.modifica,comp=!F.estesa;
  const gruppi=[...new Set(P.tipi.filter(t=>t.inRiepilogo).map(t=>t.gruppo))];
  $("spdBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Personale</h2><span class="actions"><button class="btn" type="button" id="pdXls" title="Riepilogo con tutta l'anagrafica e le colonne visibili + foglio con tutti i documenti">Esporta in Excel</button>${M?`<button class="btn" type="button" id="pdConf">Tabelle e tipi di documento</button><button class="btn primary" type="button" id="pdNuovo">+ Nuovo dipendente</button>`:""}</span></div>
   <p class="note">Riepilogo come il foglio del personale: una riga per dipendente, una colonna per tipo di documento (rosso scaduto, arancio entro 60 giorni, blu da fare). Clic su nome o cella: scheda e documenti in un'altra pagina del browser.${P.sensibili?"":" I dati sensibili (es. visite mediche) non sono visibili con il tuo profilo."}${P.areaUtente?" Vedi solo i dipendenti della tua area.":""}</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
    <label>Cerca<input id="pdQ" type="search" value="${esc(F.q)}" placeholder="nome, matricola, CF…"></label>
    <label>Area<select id="pdArea" data-nosearch="1"><option value="">Tutte</option>${P.aree.map(a=>`<option value="${a.id}" ${String(a.id)===F.area?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label>
    <label>Colonne<select id="pdGr" data-nosearch="1"><option value="">Tutte</option>${gruppi.map(g=>`<option ${g===F.gruppo?"selected":""}>${esc(g)}</option>`).join("")}</select></label>
    <label>Scadenze<select id="pdScad" data-nosearch="1"><option value="">—</option><option value="scaduti" ${F.scad==="scaduti"?"selected":""}>con documenti scaduti</option><option value="60" ${F.scad==="60"?"selected":""}>scaduti o entro 60 giorni</option><option value="dafare" ${F.scad==="dafare"?"selected":""}>con formazioni da fare</option></select></label>
    <label>Stato<select id="pdCess" data-nosearch="1">${[["in_forza","In forza"],["potenziale","Potenziali (candidati)"],["cessato","Cessati"],["tutti","Tutti"]].map(([k,v])=>`<option value="${k}" ${(F.statoV||"in_forza")===k?"selected":""}>${v}</option>`).join("")}</select></label>
    <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="pdComp" ${F.estesa?"":"checked"}> vista compatta</label>
    <button class="btn small ${(F.av||[]).some(f=>f.valori.length)?"primary":""}" type="button" id="pdAvBtn">Filtri avanzati${(F.av||[]).filter(f=>f.valori.length).length?` (${(F.av||[]).filter(f=>f.valori.length).length})`:""}</button>
    <button class="btn small" type="button" id="pdColBtn">Colonne (${C.length} di ${P.tipi.filter(t=>t.attivo&&t.inRiepilogo&&t.speciale!=="variazione").length})</button></div></div>
   ${S.pdAvAperto?pdFiltriHtml():""}
   ${S.pdColAperto?`<div class="card" style="max-width:none;padding:8px 10px;margin-bottom:8px"><div class="rowflex"><b>Colonne da mostrare</b><span class="actions"><button class="btn small" type="button" data-pdcolall="1">Tutte</button><button class="btn small" type="button" data-pdcolall="0">Nessuna</button><button class="btn small" type="button" id="pdColBtn">Chiudi</button></span></div>
     ${[...new Set(P.tipi.filter(t=>t.attivo&&t.inRiepilogo&&t.speciale!=="variazione").map(t=>t.gruppo))].map(g=>`<div style="margin-top:4px"><b style="font-size:12.5px">${esc(g)}</b><div class="flchk">${P.tipi.filter(t=>t.attivo&&t.inRiepilogo&&t.speciale!=="variazione"&&t.gruppo===g).map(t=>`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" data-pdcol="${t.id}" ${pdNascoste().has(t.id)?"":"checked"}> ${esc(t.nome)}</label>`).join("")}</div></div>`).join("")}
     <p class="note" style="margin:4px 0 0">La scelta resta salvata in questo browser. Le colonne che non compaiono qui vanno segnate «nel riepilogo» in Tabelle → Tipi di documento.</p></div>`:""}
   <div id="pdTopBar" style="overflow-x:auto;overflow-y:hidden;height:14px"><div style="height:1px"></div></div>
   <div class="cardwide" id="pdTab" style="overflow:auto;max-height:75vh"><table class="list" style="font-size:12px"><thead style="position:sticky;top:0;z-index:2"><tr><th style="position:sticky;left:0;background:var(--bg2,#f4f6f8);z-index:3">Dipendente</th><th>Area</th>${comp?"":"<th>Mansione</th><th>Alloggio</th><th>Telefono</th>"}${C.map(t=>comp?`<th title="${esc(t.nome)}" style="vertical-align:bottom;padding:4px 2px;min-width:44px"><div style="writing-mode:vertical-rl;transform:rotate(180deg);white-space:nowrap;max-height:170px;overflow:hidden;text-overflow:ellipsis;font-size:11.5px">${esc(t.nome)}${t.sensibile?" 🔒":""}</div></th>`:`<th style="min-width:90px" title="${esc(t.nome)}">${esc(t.nome)}${t.sensibile?" 🔒":""}</th>`).join("")}</tr></thead><tbody>
   ${L.map(d=>`<tr><td style="position:sticky;left:0;background:#fff;${comp?"min-width:150px;max-width:190px;white-space:normal;line-height:1.25":"white-space:nowrap"}" title="${esc(dipNome(d))} · ${esc(pdTab("mansione",d.mansioneId))}"><a href="#strdip/${d.id}" target="_blank" rel="noopener"><b>${esc(dipNome(d))}</b></a><br><span class="note">${esc(d.codiceProject||"")}${d.stato==="cessato"?" · cessato":d.stato==="potenziale"?' · <span class="pill warn">potenziale</span>':""}</span></td>
     <td style="white-space:nowrap">${esc(pdArea(d.areaId))}${d.aree.length>1?` <span class="note">+${d.aree.length-1}</span>`:""}</td>${comp?"":`<td style="max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="${esc(pdTab("mansione",d.mansioneId))}">${esc(pdTab("mansione",d.mansioneId))}</td><td>${esc(((P.alloggi.find(a=>a.id===d.alloggioId))||{}).nome||"")}</td><td style="white-space:nowrap">${esc(d.telefono)}</td>`}
     ${C.map(t=>{const c=comp?pdCellaBreve(d,t):pdCella(d,t);return `<td style="${c.cls?`background:${PD_COL[c.cls]};`:""}white-space:nowrap;max-width:${comp?90:220}px;overflow:hidden;text-overflow:ellipsis;${comp?"padding:4px 3px;text-align:center":""}" title="${esc(c.title||c.txt)}">${c.txt?`<a href="#strdip/${d.id}/${t.id}" target="_blank" rel="noopener" style="color:inherit;text-decoration:none">${esc(c.txt)}</a>`:""}</td>`}).join("")}</tr>`).join("")||`<tr><td colspan="${(comp?2:5)+C.length}" class="empty">Nessun dipendente.</td></tr>`}</tbody></table></div>
   <p class="note">${L.length} dipendenti · ${C.length} colonne di documenti${C.length>12?" (scorri in orizzontale: la barra è anche sopra la tabella)":""}.</p></div>`;
  const top=$("pdTopBar"),tab=$("pdTab");if(top&&tab){top.firstElementChild.style.width=tab.scrollWidth+"px";top.onscroll=()=>{tab.scrollLeft=top.scrollLeft};tab.addEventListener("scroll",()=>{top.scrollLeft=tab.scrollLeft})}
}
$("spdBox").addEventListener("change",e=>{const t=e.target,F=S.pdF;
  if(S.dipEd){if((t.id==="dpDetAdd"||t.id==="dpAreaAdd")&&t.value){pdLeggiDip();const D=S.dipEd,v=+t.value;if(t.id==="dpDetAdd")D.dettagli=[...new Set([...D.dettagli,v])];else D.aree=[...new Set([...D.aree,v])];pdRidisegna(false)}
    if(t.id==="dpArea"){pdLeggiDip();pdRidisegna(false)}return}
  const m={pdArea:"area",pdMans:"mans",pdPat:"pat",pdGr:"gruppo",pdScad:"scad"};if(m[t.id]){F[m[t.id]]=t.value;renderPd();return}
  if(t.id==="pdCess"){F.statoV=t.value;pdApri()}
  if(t.id==="pdComp"){F.estesa=!t.checked;renderPd()}
  if(t.id==="avAdd"&&t.value){(F.av=F.av||[]).push({k:t.value,valori:[],aperto:true});renderPd();return}
  if(t.dataset.avv!==undefined){const f=F.av[+t.dataset.avv];f.aperto=true;const v=t.value;f.valori=t.checked?[...new Set([...f.valori,v])]:f.valori.filter(x=>String(x)!==v);renderPd();return}
  if(t.dataset.avesc!==undefined){F.av[+t.dataset.avesc].escludi=t.checked;renderPd();return}
  if(t.id==="avVista"&&t.value){const v=pdViste()[t.value];if(v){S.pdF={...S.pdF,av:clone(v.av||[]),scad:v.scad||"",area:v.area||"",gruppo:v.gruppo||""};S.pdHide=new Set(v.nascoste||[]);try{localStorage.setItem("pdColNascoste",JSON.stringify(v.nascoste||[]))}catch(e){}toast(`Vista «${t.value}» applicata`)}renderPd();return}
  if(t.dataset.pdcol){const H=pdNascoste(),id=+t.dataset.pdcol;if(t.checked)H.delete(id);else H.add(id);try{localStorage.setItem("pdColNascoste",JSON.stringify([...H]))}catch(e){}renderPd()}});
$("spdBox").addEventListener("toggle",e=>{const d=e.target;if(d.dataset){if(d.dataset.tnodo){const id=+d.dataset.tnodo;if(d.open)S.treeOpen.add(id);else S.treeOpen.delete(id)}if(d.dataset.tstor){const id=+d.dataset.tstor;if(d.open)S.storOpen.add(id);else S.storOpen.delete(id)}if(d.dataset.gnodo!==undefined){if(d.open)S.treeChiusi.delete(d.dataset.gnodo);else S.treeChiusi.add(d.dataset.gnodo)}}if(d.dataset&&d.dataset.avdet!==undefined&&S.pdF.av[+d.dataset.avdet])S.pdF.av[+d.dataset.avdet].aperto=d.open},true);
$("spdBox").addEventListener("input",e=>{if(e.target.dataset.avq!==undefined){const i=+e.target.dataset.avq;S.pdF.av[i].q=e.target.value;S.pdF.av[i].aperto=true;renderPd();const x=document.querySelector(`[data-avq="${i}"]`);if(x){x.focus();x.setSelectionRange(x.value.length,x.value.length)}return}
  if(e.target.id==="pdQ"){S.pdF.q=e.target.value;clearTimeout(S.pdT);S.pdT=setTimeout(()=>{renderPd();const x=$("pdQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)},250)}});
$("spdBox").addEventListener("click",async e=>{const b=e.target.closest("button,a");if(!b)return;
  if(b.id==="pdNuovo"){S.dipEd={id:0,cognome:"",nome:"",aree:S.pd.areaUtente?[S.pd.areaUtente]:[],areaId:S.pd.areaUtente||0,dettagli:[],stato:"in_forza",docs:[],versione:0};S.docEd=null;renderPdScheda();return}
  if(b.id==="pdConf"){showView("strpersconf");return}
  if(b.id==="pdXls"){pdXls();return}
  if(b.id==="pdColBtn"){S.pdColAperto=!S.pdColAperto;renderPd();return}
  if(b.id==="pdAvBtn"||b.id==="avChiudi"){S.pdAvAperto=b.id==="pdAvBtn"?!S.pdAvAperto:false;renderPd();return}
  if(b.id==="avReset"){S.pdF.av=[];renderPd();return}
  if(b.dataset.avdel!==undefined){S.pdF.av.splice(+b.dataset.avdel,1);renderPd();return}
  if(b.id==="avVistaSalva"){const n=($("avVistaNome").value||"").trim();if(!n){toast("Scrivi il nome della vista");$("avVistaNome").focus();return}const v=pdViste();v[n.trim()]={av:(S.pdF.av||[]).map(f=>({k:f.k,valori:f.valori,escludi:!!f.escludi})),scad:S.pdF.scad||"",area:S.pdF.area||"",gruppo:S.pdF.gruppo||"",nascoste:[...pdNascoste()]};pdVisteSalva(v);toast("Vista salvata");renderPd();return}
  if(b.id==="avVistaDel"){const n=$("avVista").value;if(!n){toast("Scegli prima la vista da eliminare");return}const v=pdViste();delete v[n];pdVisteSalva(v);renderPd();return}
  if(b.dataset.pdcolall!==undefined){const H=pdNascoste();H.clear();if(b.dataset.pdcolall==="0")S.pd.tipi.forEach(t=>H.add(t.id));try{localStorage.setItem("pdColNascoste",JSON.stringify([...H]))}catch(e){}renderPd();return}
  pdClickScheda(e,b)});
function pdXls(){if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const P=S.pd,T=P.tabelle,C=pdColonne(),L=pdFiltrati(),tv=(t,id)=>pdTab(t,id),dt=d=>d?new Date(d+"T00:00:00"):"";
  const all=id=>((P.alloggi.find(a=>a.id===id))||{}).nome||"";
  const head=["Codice Project","Cognome","Nome","Sesso","Codice fiscale","Data di nascita","Comune / stato di nascita","Cittadinanza","Email","Telefono","Mansione","Dettagli mansione","Area principale","Aree","Alloggio","Taglia scarpe","Taglia giubbotto","Taglia maglia","Taglia pantaloni","Stato",...C.map(t=>t.nome)];
  const aoa=[head];
  for(const d of L)aoa.push([d.codiceProject,d.cognome,d.nome,d.sesso,d.codiceFiscale,dt(d.dataNascita),tv("luogo_nascita",d.luogoNascitaId),tv("cittadinanza",d.cittadinanzaId),d.email,d.telefono,tv("mansione",d.mansioneId),d.dettagli.map(x=>tv("dettaglio_mansione",x)).join(", "),
    pdArea(d.areaId),d.aree.map(pdArea).join(", "),all(d.alloggioId),tv("taglia_scarpe",d.tagliaScarpeId),tv("taglia_giubbotto",d.tagliaGiubbottoId),tv("taglia_maglia",d.tagliaMagliaId),tv("taglia_pantaloni",d.tagliaPantaloniId),d.stato==="cessato"?"Cessato":d.stato==="potenziale"?"Potenziale":"In forza",...C.map(t=>pdCella(d,t).txt)]);
  const docs=[["Codice Project","Cognome","Nome","Gruppo","Documento","Data","Scadenza","Data prevista","Stato","Numero","Ore","Livello","Rischio","Tronco","Accordo quadro / attuativo","Tipo contratto","CCNL e livello","Categorie patente","Giudizio","Limitazioni","Descrizione","Note","Allegati"]];
  const livelli=P.ccnl.flatMap(c=>c.livelli.map(l=>({...l,c})));
  for(const d of L)for(const x of d.docs){const t=pdTipo(x.tipoId);if(!t)continue;const lv=livelli.find(l=>l.id===x.ccnlLivelloId);
    docs.push([d.codiceProject,d.cognome,d.nome,t.gruppo,t.nome,dt(x.data),dt(x.scadenza),dt(x.prevista),x.stato,x.numero,x.ore,x.livello,x.rischio,x.tronco,pdContratto(x),P.tipiContratto[x.tipoContratto]||"",lv?`${lv.c.nome} ${lv.c.variante} ${lv.livello} ${lv.qualifica}`.replace(/\s+/g," ").trim():"",
      (x.categorie||[]).map(k=>k.cat+(k.scadenza?" "+itDate(k.scadenza):"")).join(", "),x.giudizio,x.limitazioni,x.descrizione,x.note,x.nAllegati||""])}
  const wb=XLSX.utils.book_new(),ws=XLSX.utils.aoa_to_sheet(aoa,{cellDates:true}),ws2=XLSX.utils.aoa_to_sheet(docs,{cellDates:true});
  ws["!cols"]=head.map((h,i)=>({wch:i<3?16:i<20?14:18}));ws["!freeze"]={xSplit:3,ySplit:1};ws2["!cols"]=docs[0].map(()=>({wch:16}));
  XLSX.utils.book_append_sheet(wb,ws,"Riepilogo");XLSX.utils.book_append_sheet(wb,ws2,"Documenti");XLSX.writeFile(wb,`Personale_${oggiIso()}.xlsx`,{cellDates:true});
  toast(`Excel con ${L.length} dipendenti: foglio Riepilogo (colonne visibili) e foglio Documenti (tutti i documenti, una riga ciascuno)`,6000)}
/* ---------- scheda del dipendente ---------- */
async function pdScheda(id,tipoId){let d;try{d=(await api("str_dip",undefined,`&id=${id}`)).dipendente}catch(err){strErr(err);return}S.dipEd=d;S.docEd=null;S.dipVai=tipoId||null;renderPdScheda()}
function pdSel(id,L,val,lab,ro,vuoto){return `<select id="${id}" ${ro?"disabled":""}><option value="">${vuoto||"—"}</option>${L.map(x=>`<option value="${x.id}" ${x.id===+val?"selected":""}>${esc(lab(x))}</option>`).join("")}</select>`}
function renderPdScheda(){
  S.treeOpen=S.treeOpen||new Set();S.storOpen=S.storOpen||new Set();S.treeChiusi=S.treeChiusi||new Set();
  const P=S.pd,D=S.dipEd,M=P.modifica,ro=!M,T=P.tabelle,tv=x=>x.valore;
  const NASC=new Set(P.campiNascosti||[]),SENS=new Set(P.campiSensibili||[]),lk=k=>SENS.has(k)?" 🔒":"";
  const cs=(k,html,lab)=>NASC.has(k)?`<label>${lab} 🔒<input value="riservato" disabled style="font-style:italic;color:#888"></label>`:html;
  const tipi=P.tipi.filter(t=>(t.attivo||D.docs.some(x=>x.tipoId===t.id))&&t.speciale!=="variazione"&&(P.sensibili||!t.sensibile));
  const gruppi=[...new Set(tipi.map(t=>t.gruppo))];
  const docRiga=(x,t,att)=>{const v=[];
    if(t.speciale==="patente")v.push((x.categorie||[]).map(c=>`<b>${esc(c.cat)}</b>${c.scadenza?" "+itDate(c.scadenza):""}`).join(", "));
    if(x.data)v.push(`${t.speciale==="assunzione"?"assunto il":"data"} ${itDate(x.data)}`);if(x.scadenza)v.push(`scadenza <b>${itDate(x.scadenza)}</b>`);if(x.prevista)v.push(`prevista ${itDate(x.prevista)}`);
    if(x.stato)v.push(`<i>${esc(x.stato)}</i>`);if(x.numero)v.push(`n. ${esc(x.numero)}`);if(x.tronco)v.push(esc(x.tronco));if(x.ore!=null)v.push(`${fmtQ(x.ore)} h`);if(x.livello)v.push(`livello ${esc(x.livello)}`);if(x.rischio)v.push(`rischio ${esc(x.rischio)}`);
    if(x.tipoContratto)v.push(esc(P.tipiContratto[x.tipoContratto]||x.tipoContratto));if(x.ccnlLivelloId){const l=P.ccnl.flatMap(c=>c.livelli.map(y=>({...y,c}))).find(y=>y.id===x.ccnlLivelloId);if(l)v.push(`${esc(l.c.nome)}${l.c.variante?" "+esc(l.c.variante):""} · ${esc(l.livello)} ${esc(l.qualifica)}`)}
    if(t.speciale==="permesso"||x.aqId||x.attId||x.contratto)v.push(esc(pdContratto(x)));if(x.giudizio)v.push(esc(x.giudizio));if(x.limitazioni)v.push(`<span title="${esc(x.limitazioni)}">limitazioni: ${esc(x.limitazioni.split("\n").join("; "))}</span>`);
    if(x.tag)v.push(x.tag.split(",").map(t=>t.trim()).filter(Boolean).map(t=>`<span class="pill tip">${esc(t)}</span>`).join(""));if(x.descrizione)v.push(esc(x.descrizione));if(x.note)v.push(`<span class="note">${esc(x.note)}</span>`);
    if((x.rinnovi||[]).length)v.push(`<span class="note" title="Date precedenti nello storico del documento">🔁 ${x.rinnovi.length} rinnov${x.rinnovi.length===1?"o":"i"} precedent${x.rinnovi.length===1?"e":"i"}</span>`);
    return `<tr style="background:${PD_COL[pdStatoDoc(x)]||""}"><td>${v.filter(Boolean).join(" · ")}</td><td class="note" style="white-space:nowrap">${x.nAllegati?`📎 ${x.nAllegati}`:""}</td>
      <td style="white-space:nowrap;text-align:right">${t.speciale==="ods"?`<a class="btn small" href="api.php?a=str_ods_stampa&id=${x.id}" target="_blank" rel="noopener">Stampa</a>`:""}${t.speciale==="assunzione"&&M?`<button class="btn small" type="button" data-dvar="${x.id}">+ Proroga / variazione</button>`:""}${M&&att&&!["assunzione","ods","variazione"].includes(t.speciale)?`<button class="btn small" type="button" data-dren="${x.id}" title="${t.rinnovo==="aggiorna"?"Nuove date e nuovo allegato sullo stesso documento: le date attuali passano nello storico":"Nuovo documento dello stesso tipo: questo passa nello storico"}">🔁 Rinnova</button>`:""}<button class="btn small" type="button" data-ded="${x.id}">${M?"Modifica":"Apri"}</button></td></tr>
      ${S.docEd&&S.docEd.id===x.id?`<tr><td colspan="3" style="padding:0">${pdDocForm()}</td></tr>`:""}
      ${t.speciale==="assunzione"&&S.docEd&&!S.docEd.id&&S.docEd.padreId===x.id?`<tr><td colspan="3" style="padding:0">${pdDocForm()}</td></tr>`:""}
      ${t.speciale==="assunzione"?D.docs.filter(y=>y.padreId===x.id).map(y=>`<tr><td style="padding-left:24px">↳ ${esc(P.tipiContratto[y.tipoContratto]||"Variazione")} ${y.data?"dal "+itDate(y.data):""}${y.scadenza?" · termine "+itDate(y.scadenza):""}${y.note?` · <span class="note">${esc(y.note)}</span>`:""}</td><td class="note">${y.nAllegati?`📎 ${y.nAllegati}`:""}</td><td style="text-align:right"><button class="btn small" type="button" data-ded="${y.id}">${M?"Modifica":"Apri"}</button></td></tr>${S.docEd&&S.docEd.id===y.id?`<tr><td colspan="3" style="padding:0">${pdDocForm()}</td></tr>`:""}`).join(""):""}`};
  /* albero: gruppo → tipo di documento → documenti attuali e storico (più documenti dello stesso tipo) */
  const chiave=(x,t)=>t.speciale==="permesso"?`${x.attId||""}|${x.aqId||""}|${x.contratto||""}`:(t.campi.includes("tronco")?x.tronco||"":"");
  const dividi=(L,t)=>{const per=new Map();L.forEach(x=>{const k=chiave(x,t);(per.get(k)||per.set(k,[]).get(k)).push(x)});const att=[],sto=[];
    per.forEach(G=>{const a=pdAttuale(G);att.push(a);G.filter(x=>x!==a).forEach(x=>sto.push(x))});const ord=(a,b)=>((b.scadenza||b.data||"")+"").localeCompare((a.scadenza||a.data||"")+"");return [att.sort(ord),sto.sort(ord)]};
  const aperto=t=>S.treeOpen.has(t.id)||S.dipVai===t.id||(S.docEd&&(S.docEd.tipoId===t.id||D.docs.some(x=>x.id===S.docEd.padreId&&x.tipoId===t.id)));
  const tipoNodo=t=>{const L=D.docs.filter(x=>x.tipoId===t.id&&!x.padreId);const [att,sto]=dividi(L,t);const c=pdCella(D,t);
    const nuovo=S.docEd&&!S.docEd.id&&!S.docEd.padreId&&S.docEd.tipoId===t.id;
    return `<details id="dt-${t.id}" data-tnodo="${t.id}" ${aperto(t)||nuovo?"open":""} style="margin:2px 0 2px 14px;${S.dipVai===t.id?"outline:2px solid var(--accent);border-radius:6px;padding:2px 4px":""}">
      <summary style="cursor:pointer;padding:3px 0;display:flex;align-items:center;gap:8px;flex-wrap:wrap"><span style="font-weight:600;font-size:13px">${esc(t.nome)}${t.sensibile?" 🔒":""}</span><span class="note" title="${t.rinnovo==="aggiorna"?"Al rinnovo si aggiornano date e allegati dello stesso documento":"Al rinnovo si aggiunge un nuovo documento"}">${t.rinnovo==="aggiorna"?"↻ si aggiorna":"＋ nuovo a ogni rinnovo"}</span>
        ${L.length?`<span class="pill" style="background:${PD_COL[c.cls]||"#eef1f4"};color:#123">${esc(c.txt.length>60?c.txt.slice(0,60)+"…":c.txt)}</span>`:`<span class="note">nessun documento</span>`}
        <span class="note">${att.length?`${att.length} attual${att.length===1?"e":"i"}`:""}${sto.length?` · ${sto.length} nello storico`:""}</span>
        ${M&&(t.rinnovo!=="aggiorna"||!L.length||t.campi.includes("tronco"))?`<button class="btn small" type="button" data-dnew="${t.id}" style="margin-left:auto">+ ${t.speciale==="permesso"?"Permesso":"Nuovo"}</button>`:""}</summary>
      <div style="padding:2px 0 6px 14px">${nuovo?pdDocForm():""}
        ${att.length?`<table class="simple" style="width:100%">${att.map(x=>docRiga(x,t,true)).join("")}</table>`:""}
        ${sto.length?`<details ${S.storOpen.has(t.id)?"open":""} data-tstor="${t.id}" style="margin-top:4px"><summary class="note" style="cursor:pointer">Storico: ${sto.length} document${sto.length===1?"o passato":"i passati"}</summary><table class="simple" style="width:100%;opacity:.85">${sto.map(x=>docRiga(x,t,false)).join("")}</table></details>`:""}
        ${!L.length&&!nuovo?`<p class="note" style="margin:2px 0">Nessun documento.</p>`:""}</div></details>`};
  const sezDoc=g=>{const T=tipi.filter(t=>t.gruppo===g),n=T.reduce((a,t)=>a+D.docs.filter(x=>x.tipoId===t.id&&!x.padreId).length,0),scad=T.filter(t=>pdCella(D,t).cls==="bad").length;
    return `<details class="wide" data-gnodo="${esc(g)}" ${S.treeChiusi.has(g)?"":"open"} style="margin-top:6px;border-left:3px solid var(--line);padding-left:6px"><summary style="cursor:pointer;font-size:15px;font-weight:700;padding:4px 0">${esc(g)} <span class="note" style="font-weight:400">${T.length} tipi · ${n} documenti${scad?` · <span style="color:#b42318">${scad} scadut${scad===1?"o":"i"}</span>`:""}</span></summary>${T.map(tipoNodo).join("")}</details>`};
  const albero=`<div class="wide" style="margin-top:10px"><div class="rowflex"><h3 style="margin:0">Documenti</h3><span class="actions"><button class="btn small" type="button" data-talbero="1">Apri tutto</button><button class="btn small" type="button" data-talbero="0">Chiudi tutto</button></span></div>${gruppi.map(sezDoc).join("")}</div>`;
  $("spdBox").innerHTML=`<div class="card" style="max-width:1200px"><div class="rowflex"><h2 style="margin:0">${D.id?esc(dipNome(D)):"Nuovo dipendente"}</h2><button class="btn back" type="button" id="pdBack">← Riepilogo</button></div>
   ${D.id&&D.aggiornato?`<p class="note">Ultima modifica ${esc(itDateTime(D.aggiornato))} ${esc(D.aggiornatoDa)}</p>`:""}
   <form id="pdForm" class="frm" autocomplete="off">
    <label>Codice Project<input id="dpCp" value="${esc(D.codiceProject||"")}" maxlength="20" ${ro?"disabled":""}></label>
    <label>Cognome<input id="dpCog" value="${esc(D.cognome)}" required ${ro?"disabled":""}></label><label>Nome<input id="dpNom" value="${esc(D.nome)}" required ${ro?"disabled":""}></label>
    ${cs("sesso",`<label>Sesso${lk("sesso")}<select id="dpSex" data-nosearch="1" ${ro?"disabled":""}><option value=""></option><option value="M" ${D.sesso==="M"?"selected":""}>M</option><option value="F" ${D.sesso==="F"?"selected":""}>F</option></select></label>`,"Sesso")}
    ${cs("codice_fiscale",`<label>Codice fiscale${lk("codice_fiscale")}<input id="dpCf" value="${esc(D.codiceFiscale||"")}" maxlength="16" ${ro?"disabled":""}></label>`,"Codice fiscale")}
    ${cs("data_nascita",`<label>Data di nascita${lk("data_nascita")}<input type="date" id="dpDn" value="${esc(D.dataNascita||"")}" ${ro?"disabled":""}></label>`,"Data di nascita")}
    ${cs("luogo_nascita",`<label>Comune / stato estero di nascita${lk("luogo_nascita")}${pdSel("dpLn",T.luogo_nascita||[],D.luogoNascitaId,tv,ro)}</label>`,"Comune / stato di nascita")}
    ${cs("cittadinanza",`<label>Cittadinanza${lk("cittadinanza")}${pdSel("dpCit",T.cittadinanza||[],D.cittadinanzaId,tv,ro)}</label>`,"Cittadinanza")}
    ${cs("email",`<label>Email${lk("email")}<input id="dpMail" type="email" value="${esc(D.email||"")}" ${ro?"disabled":""}></label>`,"Email")}${cs("telefono",`<label>Telefono${lk("telefono")}<input id="dpTel" value="${esc(D.telefono||"")}" ${ro?"disabled":""}></label>`,"Telefono")}
    ${cs("residenza",`<label class="wide">Indirizzo di residenza${lk("residenza")}<input id="dpInd" value="${esc(D.indirizzo||"")}" ${ro?"disabled":""}></label><label>CAP<input id="dpCap" value="${esc(D.cap||"")}" maxlength="10" ${ro?"disabled":""}></label><label>Comune<input id="dpCom" value="${esc(D.comune||"")}" ${ro?"disabled":""}></label><label>Provincia<input id="dpProv" value="${esc(D.provincia||"")}" maxlength="4" ${ro?"disabled":""}></label>`,"Indirizzo di residenza")}
    ${cs("mansione",`<label>Mansione${lk("mansione")}${pdSel("dpMan",T.mansione||[],D.mansioneId,tv,ro)}</label>
    <div class="wide"><b style="font-size:13px">Dettagli mansione${lk("mansione")}</b><div class="flchk" style="align-items:center">${D.dettagli.map(id=>`<span class="pill" style="font-size:12.5px">${esc(pdTab("dettaglio_mansione",id))}${ro?"":` <a href="#" data-ddetdel="${id}" title="Togli">✕</a>`}</span>`).join("")||`<span class="note">nessuno</span>`}
      ${ro?"":`<select id="dpDetAdd" style="max-width:260px"><option value="">+ aggiungi dettaglio…</option>${(T.dettaglio_mansione||[]).filter(x=>x.attivo&&!D.dettagli.includes(x.id)).map(x=>`<option value="${x.id}">${esc(x.valore)}</option>`).join("")}</select>`}</div></div>`,"Mansione")}
    <label>Area principale${pdSel("dpArea",P.aree,D.areaId,x=>x.nome,ro)}</label>
    <div class="wide"><b style="font-size:13px">Aree</b> <span class="note">(decidono quali capi cantiere vedono il dipendente; la principale è compresa)</span><div class="flchk" style="align-items:center">${[...new Set([D.areaId,...D.aree].filter(Boolean))].map(id=>`<span class="pill" style="font-size:12.5px">${esc(pdArea(id))}${id===D.areaId?" (principale)":ro?"":` <a href="#" data-dareadel="${id}" title="Togli">✕</a>`}</span>`).join("")||`<span class="note">nessuna</span>`}
      ${ro?"":`<select id="dpAreaAdd" style="max-width:260px"><option value="">+ aggiungi area…</option>${P.aree.filter(a=>!D.aree.includes(a.id)&&a.id!==D.areaId).map(a=>`<option value="${a.id}">${esc(a.nome)}</option>`).join("")}</select>`}</div></div>
    ${cs("alloggio",`<label>Alloggio IGSA${lk("alloggio")}${pdSel("dpAll",P.alloggi.filter(a=>a.attivo||a.id===D.alloggioId),D.alloggioId,x=>x.nome,ro,"nessuno")}</label>`,"Alloggio")}
    ${cs("taglie",`<label>Taglia scarpe${lk("taglie")}${pdSel("dpTs",T.taglia_scarpe||[],D.tagliaScarpeId,tv,ro)}</label><label>Taglia giubbotto${pdSel("dpTg",T.taglia_giubbotto||[],D.tagliaGiubbottoId,tv,ro)}</label>
    <label>Taglia maglia${pdSel("dpTm",T.taglia_maglia||[],D.tagliaMagliaId,tv,ro)}</label><label>Taglia pantaloni${pdSel("dpTp",T.taglia_pantaloni||[],D.tagliaPantaloniId,tv,ro)}</label>`,"Taglie")}
    <div class="wide" style="border:1px solid var(--line);border-radius:10px;padding:8px 10px"><b style="font-size:13px">Timbrature e programma</b>
     <div class="frm" style="padding:6px 0 0">
      <label>Utente del programma<select id="dpUt" ${ro?"disabled":""}><option value="">— nessuno —</option>${(P.utenti||[]).map(x=>`<option value="${x.id}" ${x.id===D.utenteId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>
      <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="dpCapo" ${D.caposquadra?"checked":""} ${ro?"disabled":""}> caposquadra <small class="note">(compila le schede di sicurezza all'inizio)</small></label>
      <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="dpFisso" ${D.timbraFisso?"checked":""} ${ro?"disabled":""}> timbra sempre in un luogo fisso</label>
      <label>Luogo fisso<input id="dpFLuogo" value="${esc(D.timbraLuogo||"")}" placeholder="es. magazzino Ravenna" ${ro?"disabled":""}></label>
      <label>Latitudine<input id="dpFLat" inputmode="decimal" value="${D.timbraLat!=null?esc(String(D.timbraLat)):""}" ${ro?"disabled":""}></label><label>Longitudine<input id="dpFLon" inputmode="decimal" value="${D.timbraLon!=null?esc(String(D.timbraLon)):""}" ${ro?"disabled":""}></label>
      ${D.id?`<div class="wide actions" style="justify-content:flex-start;flex-wrap:wrap"><span class="note">Link personale per timbrare dallo smartphone:</span><button class="btn small" type="button" data-tblink="${D.id}">Copia il link</button><button class="btn small" type="button" data-tbwa="${D.id}">Invia su WhatsApp</button>${M?`<button class="btn small" type="button" data-tbnuovo="${D.id}" title="Il link precedente smette di funzionare">Nuovo link</button>`:""}</div>`:""}
     </div><p class="note" style="margin:2px 0 0">Senza luogo fisso la timbratura si confronta con le coordinate del cantiere scelto.</p></div>
    <label>Stato<select id="dpStato" data-nosearch="1" ${ro?"disabled":""}><option value="in_forza">In forza</option><option value="potenziale" ${D.stato==="potenziale"?"selected":""}>Potenziale (candidato)</option><option value="cessato" ${D.stato==="cessato"?"selected":""}>Cessato</option></select></label>
    ${cs("note",`<label class="wide">Note${lk("note")}<textarea id="dpNote" rows="2" ${ro?"disabled":""}>${esc(D.note||"")}</textarea></label>`,"Note")}
    <div class="actions wide">${D.id&&M?`<button class="btn danger" type="button" id="dpDel">Elimina</button>`:""}<button class="btn back" type="button" id="pdBack2">Annulla</button>${M?`<button class="btn primary" type="submit">Salva anagrafica</button>`:""}</div>
   </form>
   <div class="frm">${D.id?albero:`<p class="note wide">Salva l'anagrafica per aggiungere documenti, formazione e permessi.</p>`}</div></div>`;
  if(S.docEd&&S.docEd.id)allCaricaTutti($("pdDocBox"));
  if(S.docEd&&S.docVai){const el=$("pdDocBox");if(el)el.scrollIntoView({block:"nearest",behavior:"smooth"});S.docVai=false}
  if(S.dipVai){const el=$("dt-"+S.dipVai);if(el)el.scrollIntoView({block:"center"});S.dipVai=null}
}
function pdDocDi(id){return (S.dipEd&&S.dipEd.docs||[]).find(x=>x.id===id)}
function pdDocForm(){
  const P=S.pd,X=S.docEd,t=pdTipo(X.tipoId),c=t.campi,ro=!P.modifica,f=(k,h)=>c.includes(k)?h:"";
  const ccnlOpt=P.ccnl.map(cc=>`<optgroup label="${esc(cc.nome)}${cc.variante?" "+esc(cc.variante):""}">${cc.livelli.map(l=>`<option value="${l.id}" ${l.id===X.ccnlLivelloId?"selected":""}>${esc(l.livello)} ${esc(l.qualifica)}${l.descrizione?" · "+esc(l.descrizione):""}</option>`).join("")}</optgroup>`).join("");
  const variaz=t.speciale==="variazione";
  const dt=x=>[x.data?"data "+itDate(x.data):"",x.scadenza?"scadenza "+itDate(x.scadenza):""].filter(Boolean).join(" · ")||"senza date";
  const R=X.rinnovi||[],agg=t.rinnovo==="aggiorna";
  return `<div id="pdDocBox" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:8px 0"><div class="rowflex"><b>${X.rinnovo||X.rinnovoDa?"Rinnovo":X.id?"Modifica":"Nuovo"}: ${esc(t.nome)}${t.sensibile?" 🔒 (dato sensibile)":""}</b><button class="btn small" type="button" id="ddAnn">Chiudi</button></div>
   ${X.rinnovo?`<p class="note" style="background:#eef6ff;padding:6px 8px;border-radius:6px;margin:6px 0">Rinnovo sullo stesso documento: inserisci la <b>nuova data</b> (e la scadenza, se non si calcola da sola) e allega il <b>nuovo attestato</b> qui sotto. Le date attuali (${esc(dt(X.prec||{}))}) passano nello storico del documento; gli allegati precedenti restano.</p>`:""}
   ${X.rinnovoDa?`<p class="note" style="background:#eef6ff;padding:6px 8px;border-radius:6px;margin:6px 0">Rinnovo con un <b>nuovo documento</b>: quello precedente (${esc(dt(pdDocDi(X.rinnovoDa)||{}))}) resta nello storico con i suoi allegati.</p>`:""}
   <form id="pdDocForm" class="frm" autocomplete="off">
    ${f("data",`<label>${t.speciale==="assunzione"?"Data assunzione":variaz?"Dal":"Data"}<input type="date" id="ddData" value="${esc(X.data||"")}" ${ro?"disabled":""} ${X.rinnovo||X.rinnovoDa?"required":""}></label>`)}
    ${f("scadenza",`<label>${t.speciale==="assunzione"||variaz?"Termine":"Scadenza"}${t.validitaMesi?` <small class="note">(vuota = data + ${t.validitaMesi} mesi)</small>`:""}<input type="date" id="ddScad" value="${esc(X.scadenza||"")}" ${ro?"disabled":""}></label>`)}
    ${f("prevista",`<label>Data prevista di acquisizione<input type="date" id="ddPrev" value="${esc(X.prevista||"")}" ${ro?"disabled":""}></label>`)}
    ${f("tipo_contratto",`<label>Tipo<select id="ddTc" data-nosearch="1" ${ro?"disabled":""}><option value=""></option>${Object.entries(P.tipiContratto).filter(([k])=>variaz?["proroga","trasformazione","cessazione"].includes(k):!["proroga","trasformazione","cessazione"].includes(k)).map(([k,v])=>`<option value="${k}" ${k===X.tipoContratto?"selected":""}>${v}</option>`).join("")}</select></label>`)}
    ${f("ccnl",`<label class="wide">CCNL, livello e qualifica<select id="ddCcnl" ${ro?"disabled":""}><option value="">—</option>${ccnlOpt}</select></label>`)}
    ${f("numero",`<label>Numero<input id="ddNum" value="${esc(X.numero||"")}" ${ro?"disabled":""}></label>`)}
    ${f("stato",`<label>Stato<input id="ddStato" value="${esc(X.stato||"")}" list="ddStati" ${ro?"disabled":""}><datalist id="ddStati">${(t.speciale==="patente"?["valida","ritirata","da convertire","non può guidare"]:t.speciale==="permesso"?["","rigettato","sospesa"]:["valido","in rinnovo","appuntamento","illimitato","da fare"]).map(v=>`<option value="${v}">`).join("")}</datalist></label>`)}
    ${f("ore",`<label>Ore<input id="ddOre" inputmode="decimal" value="${X.ore!=null?esc(String(X.ore).replace(".",",")):""}" ${ro?"disabled":""}></label>`)}
    ${f("livello",`<label>Livello<input id="ddLiv" value="${esc(X.livello||"")}" ${ro?"disabled":""}></label>`)}
    ${f("rischio",`<label>Livello di rischio<select id="ddRis" data-nosearch="1" ${ro?"disabled":""}>${["","basso","medio","alto"].map(v=>`<option ${v===X.rischio?"selected":""}>${v}</option>`).join("")}</select></label>`)}
    ${f("tronco",`<label>Tronco<input id="ddTr" value="${esc(X.tronco||"")}" placeholder="es. DT3" ${ro?"disabled":""}></label>`)}
    ${f("contratto",`<label class="wide">Accordo quadro o attuativo<select id="ddCon" ${ro?"disabled":""}><option value="">—</option><optgroup label="Accordi quadro">${P.aq.map(a=>`<option value="aq:${a.id}" ${a.id===X.aqId&&!X.attId?"selected":""}>${esc(a.codice)} · ${esc(a.descrizione)}${a.cliente?" ("+esc(a.cliente)+")":""}</option>`).join("")}</optgroup><optgroup label="Attuativi">${P.att.map(a=>`<option value="att:${a.id}" ${a.id===X.attId?"selected":""}>${esc(a.codice)} · ${esc(a.descrizione)}${a.cliente?" ("+esc(a.cliente)+")":""}</option>`).join("")}</optgroup></select></label>
      <label>Codice contratto del cliente<input id="ddCc" value="${esc(X.contratto||"")}" ${ro?"disabled":""}></label>`)}
    ${f("categorie",`<div class="wide"><b style="font-size:13px">Categorie e abilitazioni</b><table class="simple">${(X.categorie||[]).map((k,i)=>`<tr><td><select data-dcat="${i}" data-nosearch="1" ${ro?"disabled":""}>${P.categoriePatente.map(v=>`<option ${v===k.cat?"selected":""}>${v}</option>`).join("")}</select></td><td><input type="date" data-dcs="${i}" value="${esc(k.scadenza||"")}" ${ro?"disabled":""}></td><td>${ro?"":`<button class="btn small danger" type="button" data-dcdel="${i}">✕</button>`}</td></tr>`).join("")}</table>${ro?"":`<button class="btn small" type="button" id="ddCatAdd">+ Categoria</button>`}</div>`)}
    ${f("giudizio",`<label>Giudizio<select id="ddGiu" data-nosearch="1" ${ro?"disabled":""}>${["","idoneo","idoneo con prescrizioni","idoneo con limitazioni","non idoneo temporaneo","non idoneo permanente"].map(v=>`<option ${v===X.giudizio?"selected":""}>${v}</option>`).join("")}</select></label>`)}
    ${f("limitazioni",`<label class="wide">Limitazioni / prescrizioni (una per riga)<textarea id="ddLim" rows="3" ${ro?"disabled":""}>${esc(X.limitazioni||"")}</textarea></label>${t.speciale==="visita"&&!ro?`<label class="chk wide" style="flex-direction:row"><input type="checkbox" id="ddOds" ${X.id?"":"checked"}> genera l'ordine di servizio con le limitazioni (visibile a chi non vede i dati sensibili)</label>`:""}`)}
    ${f("tag",`<label class="wide">Tag: esperienze, abilità, lingue… <small class="note">(separati da virgola: servono per cercare i candidati)</small><input id="ddTag" value="${esc(X.tag||"")}" placeholder="es. escavatore, patente C, segnaletica, inglese" ${ro?"disabled":""}></label>`)}
    ${f("descrizione",`<label class="wide">Descrizione<textarea id="ddDesc" rows="2" ${ro?"disabled":""}>${esc(X.descrizione||"")}</textarea></label>`)}
    <label class="wide">Note<input id="ddNote" value="${esc(X.note||"")}" ${ro?"disabled":""}></label>
    ${agg&&X.id&&R.length?`<div class="wide"><b style="font-size:13px">Storico delle date</b> <span class="note">(validità precedenti dello stesso documento)</span><table class="simple">${R.map(r=>`<tr><td>${r.data?itDate(r.data):"—"}</td><td>${r.scadenza?"scad. "+itDate(r.scadenza):""}</td><td class="note">${[r.numero?"n. "+esc(r.numero):"",r.ore!=null?fmtQ(r.ore)+" h":"",r.livello?esc(r.livello):"",r.stato?esc(r.stato):""].filter(Boolean).join(" · ")}</td><td class="note">sostituite il ${esc(itDateTime(r.registrato))} ${esc(r.registratoDa)}</td><td>${ro?"":`<button class="btn small" type="button" data-drdel="${r.id}" title="Togli dallo storico (riga inserita per errore)">✕</button>`}</td></tr>`).join("")}</table></div>`:""}
    ${X.id?allBoxHtml("str_dipdoc",X.id,agg?"Allegati (tutte le versioni: a ogni rinnovo carica qui il nuovo attestato)":"Allegati (documento firmato, attestato, copia della patente…)"):`<p class="note wide">Salva per allegare il documento.</p>`}
    <div class="actions wide">${X.id&&!ro?`<button class="btn danger" type="button" id="ddDel">Elimina</button>`:""}${ro?"":`<button class="btn primary" type="submit">${X.rinnovo||X.rinnovoDa?"Salva rinnovo":"Salva documento"}</button>`}</div>
   </form></div>`;
}
function pdLeggiDoc(){const X=S.docEd;if(!X||!$("pdDocForm"))return;const v=id=>$(id)?$(id).value:undefined;
  Object.assign(X,{data:v("ddData")??X.data,scadenza:v("ddScad")??X.scadenza,prevista:v("ddPrev")??X.prevista,tipoContratto:v("ddTc")??X.tipoContratto,ccnlLivelloId:$("ddCcnl")?+$("ddCcnl").value||0:X.ccnlLivelloId,numero:v("ddNum")??X.numero,
    stato:v("ddStato")??X.stato,ore:$("ddOre")?($("ddOre").value.trim()===""?null:parseImp($("ddOre").value)):X.ore,livello:v("ddLiv")??X.livello,rischio:v("ddRis")??X.rischio,tronco:v("ddTr")??X.tronco,contratto:v("ddCc")??X.contratto,
    giudizio:v("ddGiu")??X.giudizio,limitazioni:v("ddLim")??X.limitazioni,descrizione:v("ddDesc")??X.descrizione,tag:v("ddTag")??X.tag,note:v("ddNote")??X.note});
  if($("ddCon")){const [k,id]=($("ddCon").value||":").split(":");X.aqId=k==="aq"?+id:0;X.attId=k==="att"?+id:0}
  document.querySelectorAll("[data-dcat]").forEach(s=>X.categorie[+s.dataset.dcat].cat=s.value);document.querySelectorAll("[data-dcs]").forEach(s=>X.categorie[+s.dataset.dcs].scadenza=s.value)}
function pdLeggiDip(){const D=S.dipEd;if(!$("pdForm"))return;const v=id=>$(id)?$(id).value:"";
  Object.assign(D,{codiceProject:v("dpCp"),cognome:v("dpCog"),nome:v("dpNom"),sesso:v("dpSex"),codiceFiscale:v("dpCf"),dataNascita:v("dpDn"),luogoNascitaId:+v("dpLn")||0,cittadinanzaId:+v("dpCit")||0,email:v("dpMail"),telefono:v("dpTel"),
    mansioneId:+v("dpMan")||0,areaId:+v("dpArea")||0,alloggioId:+v("dpAll")||0,tagliaScarpeId:+v("dpTs")||0,tagliaGiubbottoId:+v("dpTg")||0,tagliaMagliaId:+v("dpTm")||0,tagliaPantaloniId:+v("dpTp")||0,stato:v("dpStato"),note:v("dpNote"),
    indirizzo:v("dpInd"),cap:v("dpCap"),comune:v("dpCom"),provincia:v("dpProv"),utenteId:+v("dpUt")||0,caposquadra:$("dpCapo")&&$("dpCapo").checked?1:0,timbraFisso:$("dpFisso")&&$("dpFisso").checked?1:0,timbraLuogo:v("dpFLuogo"),
    timbraLat:v("dpFLat").trim()===""?null:+v("dpFLat").replace(",","."),timbraLon:v("dpFLon").trim()===""?null:+v("dpFLon").replace(",","."),
  });D.aree=[...new Set([D.areaId,...D.aree].filter(Boolean))]}
/* ridisegna la scheda senza spostare la pagina; il documento aperto resta sotto la sua riga */
function pdRidisegna(vai=true){const y=scrollY;S.docVai=false;renderPdScheda();scrollTo(0,y);if(vai&&S.docEd){S.docVai=true;const el=$("pdDocBox");if(el)el.scrollIntoView({block:"nearest",behavior:"smooth"})}}
async function pdClickScheda(e,b){const D=S.dipEd;if(!D)return;
  if(b.dataset.tblink||b.dataset.tbwa||b.dataset.tbnuovo){try{const nuovo=!!b.dataset.tbnuovo;if(nuovo&&!(await ask("Creare un nuovo link? Il precedente smette di funzionare.","Nuovo link")))return;
    const r=nuovo?await api("tb_link",{id:+b.dataset.tbnuovo,nuovo:1}):await api("tb_link",undefined,`&id=${b.dataset.tblink||b.dataset.tbwa}`);
    if(b.dataset.tbwa){if(!r.telefono){toast("Manca il cellulare del dipendente");return}window.open(`https://wa.me/${r.telefono}?text=${encodeURIComponent(`Ciao ${r.nome}, questo è il tuo link per timbrare inizio e fine del lavoro (aprilo dal telefono e salvalo tra i preferiti): ${r.url}`)}`,"_blank")}
    else{try{await navigator.clipboard.writeText(r.url);toast("Link copiato: "+r.url,8000)}catch(x){await ask(r.url,"OK",true)}}}catch(err){strErr(err)}return}
  if(b.id==="pdBack"||b.id==="pdBack2"){S.dipEd=null;S.docEd=null;if(location.hash.startsWith("#strdip"))history.replaceState(null,"","#strpersonale");pdApri();return}
  if(b.dataset.ddetdel||b.dataset.dareadel){e.preventDefault();pdLeggiDip();const D=S.dipEd;if(b.dataset.ddetdel)D.dettagli=D.dettagli.filter(x=>x!==+b.dataset.ddetdel);else D.aree=D.aree.filter(x=>x!==+b.dataset.dareadel);pdRidisegna(false);return}
  if(b.dataset.talbero!==undefined){const ap=b.dataset.talbero==="1";S.treeChiusi.clear();if(ap)S.pd.tipi.forEach(t=>S.treeOpen.add(t.id));else{S.treeOpen.clear();S.pd.tipi.forEach(t=>S.treeChiusi.add(t.gruppo))}pdRidisegna(false);return}
  if(b.dataset.dnew){e.preventDefault();S.treeOpen.add(+b.dataset.dnew);pdLeggiDip();const t=pdTipo(+b.dataset.dnew);S.docEd={id:0,tipoId:t.id,categorie:t.speciale==="patente"?[{cat:"B",scadenza:""}]:[],stato:""};pdRidisegna();return}
  if(b.dataset.dvar){pdLeggiDip();const v=S.pd.tipi.find(t=>t.speciale==="variazione");if(!v){toast("Manca il tipo «variazione»");return}S.docEd={id:0,tipoId:v.id,padreId:+b.dataset.dvar,tipoContratto:"proroga"};pdRidisegna();return}
  if(b.dataset.ded){pdLeggiDip();S.docEd=clone(D.docs.find(x=>x.id===+b.dataset.ded));pdRidisegna();return}
  if(b.dataset.dren){pdLeggiDip();const x=D.docs.find(y=>y.id===+b.dataset.dren),t=pdTipo(x.tipoId);S.treeOpen.add(t.id);
    if(t.rinnovo==="aggiorna")S.docEd={...clone(x),rinnovo:true,prec:{data:x.data,scadenza:x.scadenza},data:"",scadenza:"",prevista:""};
    else S.docEd={id:0,tipoId:t.id,rinnovoDa:x.id,tronco:x.tronco||"",aqId:x.aqId||0,attId:x.attId||0,contratto:x.contratto||"",rischio:x.rischio||"",livello:x.livello||"",ore:x.ore,categorie:clone(x.categorie||[]),stato:""};
    pdRidisegna();return}
  if(b.dataset.drdel){if(!(await ask("Togliere queste date dallo storico del documento?","Togli")))return;pdLeggiDoc();try{await api("str_dipdoc_rinnovo_elimina",{id:+b.dataset.drdel});const X=S.docEd,y=scrollY;await pdScheda(D.id);const n=S.dipEd.docs.find(x=>x.id===X.id);if(n)S.docEd={...X,rinnovi:n.rinnovi};renderPdScheda();scrollTo(0,y)}catch(err){strErr(err)}return}
  if(b.id==="ddAnn"){S.docEd=null;pdRidisegna(false);return}
  if(b.id==="ddCatAdd"){pdLeggiDoc();S.docEd.categorie.push({cat:"C",scadenza:""});pdRidisegna(false);return}
  if(b.dataset.dcdel!==undefined){pdLeggiDoc();S.docEd.categorie.splice(+b.dataset.dcdel,1);pdRidisegna(false);return}
  if(b.id==="ddDel"){if(!(await ask("Eliminare il documento con i suoi allegati?","Elimina")))return;try{await api("str_dipdoc_elimina",{id:S.docEd.id});const y=scrollY;await pdScheda(D.id);scrollTo(0,y)}catch(err){strErr(err)}return}
  if(b.id==="dpDel"){if(!(await ask(`Eliminare ${dipNome(D)}?`,"Elimina")))return;try{await api("str_dip_elimina",{id:D.id});S.dipEd=null;pdApri()}catch(err){strErr(err)}}}
$("spdBox").addEventListener("submit",async e=>{e.preventDefault();const D=S.dipEd;
  if(e.target.id==="pdDocForm"){pdLeggiDoc();const X=S.docEd;
    try{const r=await api("str_dipdoc_salva",{...X,dipendenteId:D.id,generaOds:$("ddOds")?$("ddOds").checked:false});toast(r.odsId?"Documento salvato e ordine di servizio generato":"Documento salvato");
      const y=scrollY,nuovo=!X.id,ren=X.rinnovo||X.rinnovoDa;await pdScheda(D.id);S.docEd=nuovo||ren?clone(S.dipEd.docs.find(x=>x.id===r.id))||null:null;renderPdScheda();scrollTo(0,y);if((nuovo||ren)&&S.docEd)toast(ren?"Rinnovo salvato: ora allega il nuovo attestato":"Ora puoi allegare il file al documento",5000);if(r.odsId)window.open(`api.php?a=str_ods_stampa&id=${r.odsId}`,"_blank")}catch(err){strErr(err)}return}
  pdLeggiDip();try{const r=await api("str_dip_salva",D);toast("Anagrafica salvata");await pdCarica();pdScheda(r.id)}catch(err){strErr(err)}});

/* ---------- tabelle del personale: tipi di documento, valori, alloggi, CCNL ---------- */
async function pcApri(){try{S.pd=await api("str_pers_dati")}catch(err){strErr(err);return}renderPc()}
function renderPc(){
  const P=S.pd,tab=S.pcTab||"tipi",M=P.modifica,E=S.pcEd;
  const CAMPI=Object.keys(DIP_CAMPI_LAB);
  let h="";
  const fTipi=E?`<form id="pcForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0 10px">
      <label class="wide">Nome<input id="pcNome" value="${esc(E.nome||"")}" required></label><label>Gruppo<input id="pcGr" value="${esc(E.gruppo||"Formazione")}" list="pcGrL"><datalist id="pcGrL">${[...new Set(P.tipi.map(t=>t.gruppo))].map(g=>`<option value="${esc(g)}">`).join("")}</datalist></label>
      <label>Validità (mesi)<input id="pcVal" inputmode="numeric" value="${E.validitaMesi||""}"></label>
      <label class="wide">DPI e attrezzatura occorrente per partecipare <small class="note">(proposti negli eventi del calendario e negli avvisi ai dipendenti)</small><textarea id="pcOcc" rows="2">${esc(E.occorrente||"")}</textarea></label>
      <label class="wide">Alla scadenza / al rinnovo<select id="pcRin" data-nosearch="1"><option value="nuovo">si aggiunge un nuovo documento (una riga per ogni documento, es. visita medica)</option><option value="aggiorna" ${E.rinnovo==="aggiorna"?"selected":""}>si aggiorna lo stesso documento: nuovo allegato e nuove date, le precedenti restano nello storico (es. formazione sicurezza)</option></select></label><label>Ordine<input id="pcOrd" inputmode="numeric" value="${E.ordine||0}"></label>
      <label class="chk"><input type="checkbox" id="pcRie" ${E.inRiepilogo!==0?"checked":""}> nel riepilogo</label><label class="chk"><input type="checkbox" id="pcSens" ${E.sensibile?"checked":""} ${P.sensibili?"":"disabled"}> sensibile</label><label class="chk"><input type="checkbox" id="pcAtt" ${E.attivo!==0?"checked":""}> attivo</label>
      <div class="wide"><b style="font-size:13px">Campi</b>${E.speciale?` <span class="note">(tipo di sistema «${esc(E.speciale)}»)</span>`:""}<div class="flchk">${CAMPI.map(k=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-pccampo="${k}" ${(E.campi||["data","scadenza","prevista"]).includes(k)?"checked":""}> ${esc(DIP_CAMPI_LAB[k])}</label>`).join("")}</div></div>
      <div class="actions wide">${E.id&&!E.speciale?`<button class="btn danger" type="button" id="pcDel">Elimina</button>`:""}<button class="btn" type="button" id="pcAnn">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form>`:"";
  if(tab==="tipi")h=`<p class="note">Qui si creano e si parametrizzano tutti i documenti del personale (anche patente, assunzione, visita medica e permessi a manovre: per questi alcuni comportamenti sono fissi). Ogni tipo può avere i campi che servono; «nel riepilogo» lo mostra come colonna; «sensibile» lo rende visibile solo a chi ha il permesso dei dati sensibili; la validità calcola la scadenza dalla data. «Al rinnovo» decide cosa succede alla scadenza: <b>nuovo documento</b> (si aggiunge una riga, es. visita medica) oppure <b>aggiorna</b> (stessa riga: nuovo allegato e nuove date, le date precedenti restano nello storico del documento, es. formazione sicurezza).</p>

    ${M?`<button class="btn small primary" type="button" id="pcNuovo" style="margin-bottom:8px">+ Nuovo tipo di documento</button>`:""}
    ${E&&!E.id?fTipi:""}
    <table class="list"><thead><tr><th>Tipo di documento</th><th>Gruppo</th><th>Campi</th><th class="num">Validità</th><th>Al rinnovo</th><th>Riepilogo</th><th>Sensibile</th></tr></thead><tbody>${P.tipi.map(t=>`<tr class="click" data-pct="${t.id}"><td><b>${esc(t.nome)}</b>${t.attivo?"":` <span class="pill bad">non attivo</span>`}</td><td>${esc(t.gruppo)}</td><td class="note">${t.campi.map(k=>DIP_CAMPI_LAB[k]).join(", ")}</td><td class="num">${t.validitaMesi?t.validitaMesi+" mesi":""}</td><td class="note" style="white-space:nowrap">${t.rinnovo==="aggiorna"?"↻ aggiorna":"＋ nuovo documento"}</td><td>${t.inRiepilogo?"✓":""}</td><td>${t.sensibile?"🔒":""}</td></tr>${E&&E.id===t.id?`<tr><td colspan="7" style="padding:0">${fTipi}</td></tr>`:""}`).join("")}</tbody></table>`;
  if(tab==="campi")h=P.sensibili?`<p class="note">I campi dell'anagrafica segnati qui sono <b>sensibili</b>: li vede (anche nel riepilogo, nei filtri e nell'Excel) solo chi ha il permesso «dati sensibili»; gli altri vedono «riservato» e non li possono modificare. Lo stesso vale per i tipi di documento segnati come sensibili.</p>
     <div class="flchk" style="flex-direction:column;align-items:flex-start;gap:4px">${(P.campi||[]).map(c=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-pcsens="${c.k}" ${(P.campiSensibili||[]).includes(c.k)?"checked":""}> ${esc(c.nome)}</label>`).join("")}</div>
     <div class="actions" style="justify-content:flex-start;margin-top:8px"><button class="btn primary" type="button" id="pcSensSalva">Salva</button></div>`:`<p class="note">Solo chi ha il permesso «dati sensibili» decide quali campi lo sono.</p>`;
  if(tab==="tabelle"){const tp=S.pcTabT||"mansione",L=P.tabelle[tp]||[];
    h=`<div class="actions" style="justify-content:flex-start;margin-bottom:8px">${Object.entries(P.nomiTabelle).map(([k,v])=>`<button type="button" class="btn small ${k===tp?"primary":""}" data-pctt="${k}">${esc(v)}</button>`).join("")}</div>
     ${M?`<div style="display:flex;gap:6px;margin-bottom:8px"><input id="pcVal1" placeholder="nuovo valore"${tp==="luogo_nascita"?"":""}>${tp==="luogo_nascita"?`<input id="pcCod1" placeholder="codice catastale" style="width:130px">`:""}<button class="btn small primary" type="button" id="pcAddVal">Aggiungi</button></div>`:""}
     <table class="list" style="max-width:700px"><tbody>${L.map(x=>`<tr><td>${M?`<input data-pcv="${x.id}" value="${esc(x.valore)}">`:esc(x.valore)}</td>${tp==="luogo_nascita"?`<td>${M?`<input data-pcc="${x.id}" value="${esc(x.codice)}" style="width:90px">`:esc(x.codice)}</td>`:""}<td>${M?`<label class="chk" style="flex-direction:row"><input type="checkbox" data-pca="${x.id}" ${x.attivo?"checked":""}> attivo</label>`:""}</td><td>${M?`<button class="btn small" type="button" data-pcsv="${x.id}">Salva</button> <button class="btn small danger" type="button" data-pcdv="${x.id}">✕</button>`:""}</td></tr>`).join("")||`<tr><td class="empty">Nessun valore.</td></tr>`}</tbody></table>`}
  const fAll=E&&tab==="alloggi"?`<form id="pcForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0 10px"><label>Nome<input id="paNome" value="${esc(E.nome||"")}" required></label><label class="wide">Indirizzo<input id="paInd" value="${esc(E.indirizzo||"")}"></label><label>Posti letto<input id="paPosti" inputmode="numeric" value="${E.posti||""}"></label><label class="chk"><input type="checkbox" id="paAtt" ${E.attivo!==0?"checked":""}> attivo</label><label class="wide">Note<input id="paNote" value="${esc(E.note||"")}"></label>
      <div class="actions wide">${E.id?`<button class="btn danger" type="button" id="pcDel">Elimina</button>`:""}<button class="btn" type="button" id="pcAnn">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form>`:"";
  if(tab==="alloggi")h=`
    ${M?`<button class="btn small primary" type="button" id="pcNuovo">+ Nuovo alloggio</button>`:""}${E&&!E.id?fAll:""}
    <table class="list"><thead><tr><th>Alloggio</th><th>Indirizzo</th><th class="num">Posti</th><th class="num">Occupanti</th></tr></thead><tbody>${P.alloggi.map(a=>`<tr class="click" data-pcal="${a.id}"><td><b>${esc(a.nome)}</b>${a.attivo?"":` <span class="pill bad">non attivo</span>`}</td><td>${esc(a.indirizzo)}</td><td class="num">${a.posti??""}</td><td class="num">${P.dipendenti.filter(d=>d.alloggioId===a.id).length}</td></tr>${E&&E.id===a.id?`<tr><td colspan="4" style="padding:0">${fAll}</td></tr>`:""}`).join("")}</tbody></table>`;
  const fCcnl=E&&tab==="ccnl"?`<form id="pcForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0 10px"><label>CCNL<input id="pcNome" value="${esc(E.nome||"")}" required placeholder="es. Agricoltura"></label><label>Variante territoriale<input id="pcVar" value="${esc(E.variante||"")}" placeholder="es. RA"></label><label class="chk"><input type="checkbox" id="pcAtt" ${E.attivo!==0?"checked":""}> attivo</label><label class="wide">Note<input id="pcNote" value="${esc(E.note||"")}"></label>
      <div class="wide"><b style="font-size:13px">Livelli e qualifiche</b><table class="simple">${(E.livelli||[]).map((l,i)=>`<tr><td><input data-pcl="${i}" data-k="livello" value="${esc(l.livello)}" placeholder="livello" style="width:90px"></td><td><input data-pcl="${i}" data-k="qualifica" value="${esc(l.qualifica)}" placeholder="qualifica"></td><td><input data-pcl="${i}" data-k="descrizione" value="${esc(l.descrizione||"")}" placeholder="descrizione"></td><td><button class="btn small danger" type="button" data-pcld="${i}">✕</button></td></tr>`).join("")}</table><button class="btn small" type="button" id="pcLadd">+ Livello</button></div>
      ${E.id?allBoxHtml("str_ccnl",E.id,"Testo del CCNL e allegati"):""}
      <div class="actions wide">${E.id?`<button class="btn danger" type="button" id="pcDel">Elimina</button>`:""}<button class="btn" type="button" id="pcAnn">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form>`:"";
  if(tab==="ccnl")h=`
    ${M?`<button class="btn small primary" type="button" id="pcNuovo">+ Nuovo CCNL</button>`:""}${E&&!E.id?fCcnl:""}
    <table class="list"><thead><tr><th>CCNL</th><th>Variante</th><th>Livelli</th><th></th></tr></thead><tbody>${P.ccnl.map(c=>`<tr class="click" data-pcc2="${c.id}"><td><b>${esc(c.nome)}</b></td><td>${esc(c.variante)}</td><td class="note">${c.livelli.map(l=>`${esc(l.livello)} ${esc(l.qualifica)}`).join(", ")}</td><td class="note">${c.nAllegati?`📎 ${c.nAllegati}`:""}</td></tr>${E&&E.id===c.id?`<tr><td colspan="4" style="padding:0">${fCcnl}</td></tr>`:""}`).join("")}</tbody></table>`;
  $("spcBox").innerHTML=`<div class="card" style="max-width:1100px"><div class="rowflex"><h2 style="margin:0">Personale: tabelle e tipi di documento</h2><button class="btn back" type="button" id="pcBack">← Personale</button></div>
    <div class="actions" style="justify-content:flex-start;margin:8px 0">${[["tipi","Tipi di documento"],["campi","Campi sensibili"],["tabelle","Tabelle"],["alloggi","Alloggi"],["ccnl","CCNL e livelli"]].map(([k,v])=>`<button type="button" class="btn ${k===tab?"primary":""}" data-pctab="${k}">${v}</button>`).join("")}</div>${h}</div>`;
  if(E&&E.id&&tab==="ccnl")allCaricaTutti($("spcBox"));
  if(E&&S.pcVai){S.pcVai=false;const el=$("pcForm");if(el)el.scrollIntoView({block:"nearest",behavior:"smooth"})}
}
function pcLeggiLiv(){document.querySelectorAll("[data-pcl]").forEach(i=>S.pcEd.livelli[+i.dataset.pcl][i.dataset.k]=i.value)}
$("spcBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr");if(!b)return;const P=S.pd,tab=S.pcTab||"tipi";
  if(b.id==="pcBack"){showView("strpersonale");return}
  if(b.id==="pcSensSalva"){try{await api("str_campi_sensibili_salva",{campi:[...document.querySelectorAll("[data-pcsens]:checked")].map(x=>x.dataset.pcsens)});toast("Campi sensibili salvati");pcApri()}catch(err){strErr(err)}return}
  if(b.dataset.pctab){S.pcTab=b.dataset.pctab;S.pcEd=null;renderPc();return}
  if(b.dataset.pctt){S.pcTabT=b.dataset.pctt;renderPc();return}
  if(b.dataset.pct&&e.target.closest("#pcForm"))return;
  if(b.dataset.pct){S.pcEd=clone(P.tipi.find(t=>t.id===+b.dataset.pct));S.pcVai=true;renderPc();return}
  if(b.dataset.pcal){S.pcEd=clone(P.alloggi.find(t=>t.id===+b.dataset.pcal));S.pcVai=true;renderPc();return}
  if(b.dataset.pcc2){S.pcEd=clone(P.ccnl.find(t=>t.id===+b.dataset.pcc2));S.pcVai=true;renderPc();return}
  if(b.id==="pcNuovo"){S.pcEd=tab==="ccnl"?{id:0,livelli:[],attivo:1}:tab==="tipi"?{id:0,attivo:1,inRiepilogo:1,campi:["data","scadenza","prevista","descrizione"],gruppo:"Formazione",ordine:(Math.max(0,...S.pd.tipi.map(t=>t.ordine))+10)}:{id:0,attivo:1};S.pcVai=true;renderPc();return}
  if(b.id==="pcAnn"){S.pcEd=null;renderPc();return}
  if(b.id==="pcLadd"){pcLeggiLiv();S.pcEd.livelli.push({id:0,livello:"",qualifica:"",descrizione:""});renderPc();return}
  if(b.dataset.pcld!==undefined){pcLeggiLiv();S.pcEd.livelli.splice(+b.dataset.pcld,1);renderPc();return}
  if(b.id==="pcDel"){if(!(await ask("Eliminare?","Elimina")))return;try{if(tab==="tipi")await api("str_doctipo_elimina",{id:S.pcEd.id});else await api("str_perstab_elimina",{cosa:tab==="alloggi"?"alloggio":"ccnl",id:S.pcEd.id});S.pcEd=null;pcApri()}catch(err){strErr(err)}return}
  if(b.id==="pcAddVal"){try{await api("str_perstab_salva",{cosa:"tabella",tipo:S.pcTabT||"mansione",valore:$("pcVal1").value,codice:$("pcCod1")?$("pcCod1").value:"",attivo:1});pcApri()}catch(err){strErr(err)}return}
  if(b.dataset.pcsv){const id=+b.dataset.pcsv;try{await api("str_perstab_salva",{cosa:"tabella",id,tipo:S.pcTabT||"mansione",valore:document.querySelector(`[data-pcv="${id}"]`).value,codice:document.querySelector(`[data-pcc="${id}"]`)?.value||"",attivo:document.querySelector(`[data-pca="${id}"]`).checked});toast("Salvato");pcApri()}catch(err){strErr(err)}return}
  if(b.dataset.pcdv){try{await api("str_perstab_elimina",{cosa:"tabella",id:+b.dataset.pcdv});pcApri()}catch(err){strErr(err)}}});
$("spcBox").addEventListener("change",e=>{if(e.target.id==="pcTabSel"){S.pcTabT=e.target.value;renderPc()}});
$("spcBox").addEventListener("submit",async e=>{e.preventDefault();const tab=S.pcTab||"tipi",E=S.pcEd;
  try{if(tab==="tipi")await api("str_doctipo_salva",{id:E.id||0,nome:$("pcNome").value,gruppo:$("pcGr").value,validitaMesi:+$("pcVal").value||0,rinnovo:$("pcRin").value,occorrente:$("pcOcc").value,ordine:+$("pcOrd").value||0,inRiepilogo:$("pcRie").checked,sensibile:$("pcSens").checked,attivo:$("pcAtt").checked,campi:[...document.querySelectorAll("[data-pccampo]:checked")].map(x=>x.dataset.pccampo)});
    if(tab==="alloggi")await api("str_perstab_salva",{cosa:"alloggio",id:E.id||0,nome:$("paNome").value,indirizzo:$("paInd").value,posti:+$("paPosti").value||0,note:$("paNote").value,attivo:$("paAtt").checked});
    if(tab==="ccnl"){pcLeggiLiv();await api("str_perstab_salva",{cosa:"ccnl",id:E.id||0,nome:$("pcNome").value,variante:$("pcVar").value,note:$("pcNote").value,attivo:$("pcAtt").checked,livelli:E.livelli})}
    toast("Salvato");S.pcEd=null;pcApri()}catch(err){strErr(err)}});

/* ================= Acquisti (tutte le divisioni): fornitori, articoli, documenti, richieste d'acquisto, notifiche ================= */
const acqF=()=>S.user&&S.user.divisione==="strade"?"str_anagrafiche":"acq_anagrafiche";
async function anagCarica(){S.an=await api("anag_dati");S.anForn=new Map(S.an.fornitori.map(f=>[f.id,f]));return S.an}
const anM=()=>!!(S.an&&S.an.modifica);
const eur4=v=>v===null||v===undefined||v===""?"":new Intl.NumberFormat("it-IT",{minimumFractionDigits:2,maximumFractionDigits:4}).format(v)+" €";

/* ---------- documenti (fornitori, articoli, elementi stradali): riquadro riutilizzabile ---------- */
function allBoxHtml(tipo,ref,titolo){return `<div class="wide allbox" data-allbox="${tipo}|${ref}"><b style="font-size:13px">${esc(titolo||"Documenti")}</b><p class="note">Caricamento…</p></div>`}
async function allCarica(box){
  const [tipo,ref]=box.dataset.allbox.split("|");const tit=box.querySelector("b")?.outerHTML||"";
  try{const d=await api("all_elenco",undefined,`&tipo=${tipo}&ref=${ref}`);
    box.innerHTML=`${tit}${listaAllegati(d.allegati,d.modifica,false)}${d.modifica?`<div class="actions" style="justify-content:flex-start;margin-top:6px"><input type="file" multiple data-libero="1" data-allf="1"><button class="btn small" type="button" data-allup="1">Carica</button></div>`:""}`;
  }catch(err){box.innerHTML=`${tit}<p class="note">${esc(err.message)}</p>`}
}
function allCaricaTutti(root){(root||document).querySelectorAll("[data-allbox]").forEach(allCarica)}
document.addEventListener("click",async e=>{const box=e.target.closest("[data-allbox]");if(!box)return;const b=e.target.closest("button");if(!b)return;const [tipo,ref]=box.dataset.allbox.split("|");
  if(b.dataset.allup){e.stopPropagation();const f=box.querySelector("[data-allf]").files;if(!f.length){toast("Scegli i file");return}b.disabled=true;try{await caricaFile(tipo,+ref,f);toast("Documenti caricati");allCarica(box)}catch(err){toast(err.message,7000)}b.disabled=false}
  if(b.dataset.adel){e.stopPropagation();if(!(await ask("Eliminare il documento?","Elimina")))return;try{await api("allegato_elimina",{id:+b.dataset.adel});toast("Documento eliminato");allCarica(box)}catch(err){toast(err.message,7000)}}},true);

/* ---------- fornitori ---------- */
async function fornApri(){S.fnEd=null;$("sfoBox").innerHTML="";try{await anagCarica();if(S.fnApri&&S.anForn.has(S.fnApri))S.fnEd=clone(S.anForn.get(S.fnApri));S.fnApri=null;renderForn()}catch(err){toast(err.message,7000)}}
const tipoFNome=id=>(S.an.tipiFornitore.find(t=>t.id===id)||{}).nome||"";
function renderForn(){
  const box=$("sfoBox");if(S.fnEd){renderFornEd();return}
  const F=S.fnF||{},q=(F.q||"").toLowerCase(),soloAtt=F.att!==false,M=anM();
  const L=S.an.fornitori.filter(f=>(!soloAtt||f.attivo)&&(!F.tipo||f.tipi.includes(+F.tipo))&&(!q||`${f.nome} ${f.partitaIva} ${f.citta} ${f.categorie}`.toLowerCase().includes(q)));
  box.innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Fornitori</h2><span class="actions"><button class="btn" type="button" id="foXls">Scarica Excel</button>${M?`<button class="btn" type="button" id="foTipi">Tipologie</button><button class="btn primary" type="button" id="foNuovo">+ Nuovo fornitore</button>`:""}</span></div>
   <p class="note">Fornitori dell'azienda, comuni a tutte le divisioni: tipologia, contatti (a chi mandare richieste di offerta, ordini, avvisi) e documenti (DURC, visura, certificazioni).</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters"><label for="foQ">Cerca<input id="foQ" type="search" value="${esc(F.q||"")}" placeholder="nome, città, categoria…"></label>
     <label for="foTipo">Tipologia<select id="foTipo" data-nosearch="1"><option value="">Tutte</option>${S.an.tipiFornitore.map(t=>`<option value="${t.id}" ${String(t.id)===String(F.tipo||"")?"selected":""}>${esc(t.nome)}</option>`).join("")}</select></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="foAtt" ${soloAtt?"checked":""}> solo attivi</label></div></div>
   <div class="cardwide"><table class="list"><thead><tr><th>Fornitore</th><th>Tipologia</th><th>P. IVA</th><th>Città</th><th>Categorie</th><th>Email / PEC</th><th class="num">Contatti</th><th class="num">Articoli</th><th class="num">Documenti</th></tr></thead><tbody>
   ${L.map(f=>`<tr class="click" data-foid="${f.id}"><td><b>${esc(f.nome)}</b>${f.attivo?"":` <span class="pill bad">non attivo</span>`}</td><td>${f.tipi.map(t=>`<span class="pill tip">${esc(tipoFNome(t))}</span>`).join(" ")}</td><td>${esc(f.partitaIva)}</td><td>${esc(f.citta)}${f.provincia?` (${esc(f.provincia)})`:""}</td><td>${esc(f.categorie)}</td>
     <td class="note">${esc(f.email)}${f.pec?`<br>${esc(f.pec)}`:""}</td><td class="num">${f.contatti.length||""}</td><td class="num">${f.nArticoli||""}</td><td class="num">${f.nAllegati||""}</td></tr>`).join("")||`<tr><td colspan="9" class="empty">Nessun fornitore.</td></tr>`}</tbody></table></div></div>`;
}
function renderFornEd(){
  const E=S.fnEd,ro=!anM();
  const T=S.an.tipiFornitore.filter(t=>t.attivo||(E.tipi||[]).includes(t.id));
  $("sfoBox").innerHTML=`<div class="card" style="max-width:1150px"><div class="rowflex"><h2 style="margin:0">${E.id?esc(E.nome):"Nuovo fornitore"}</h2><button class="btn back" type="button" data-fnback="1">← Elenco</button></div>
   <form id="foForm" class="frm" autocomplete="off">
    <label class="wide">Ragione sociale<input data-sf="nome" value="${esc(E.nome||"")}" required maxlength="200" ${ro?"disabled":""}></label>
    <div class="wide"><b style="font-size:13px">Tipologia</b><div class="flchk">${T.map(t=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-ftipo="${t.id}" ${(E.tipi||[]).includes(t.id)?"checked":""} ${ro?"disabled":""}> ${esc(t.nome)}</label>`).join("")}</div></div>
    ${[["partitaIva","Partita IVA"],["codiceFiscale","Codice fiscale"],["indirizzo","Indirizzo"],["cap","CAP"],["citta","Città"],["provincia","Provincia"],["telefono","Telefono"],["email","Email generale"],["pec","PEC"],["iban","IBAN"]]
      .map(([k,l])=>`<label>${l}<input data-sf="${k}" value="${esc(E[k]||"")}" ${ro?"disabled":""}></label>`).join("")}
    <label class="wide">Categorie merceologiche / lavorazioni<input data-sf="categorie" value="${esc(E.categorie||"")}" placeholder="es. bitumi, segnaletica, noleggio mezzi" ${ro?"disabled":""}></label>
    <label class="chk"><input type="checkbox" data-sf="attivo" ${E.attivo!==0?"checked":""} ${ro?"disabled":""}> Attivo</label>
    <label class="wide">Note<textarea data-sf="note" rows="2" ${ro?"disabled":""}>${esc(E.note||"")}</textarea></label>
    <div id="foCont" class="wide">${strContattiHtml(E.contatti,ro)}</div>
    ${E.id?allBoxHtml("str_fornitore",E.id,"Documenti (DURC, visura, certificazioni…)"):`<p class="note wide">Salva il fornitore per caricare i documenti.</p>`}
    <div class="actions wide">${E.id?btnStorico("fornitori",E.id):""}${E.id&&!ro?`<button class="btn danger" type="button" id="foDel">Elimina fornitore</button>`:""}<button class="btn back" type="button" data-fnback="1">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
  allCaricaTutti($("sfoBox"));
}
function fnLeggi(){const E=S.fnEd;if(!E)return;$("sfoBox").querySelectorAll("[data-sf]").forEach(el=>{E[el.dataset.sf]=el.type==="checkbox"?el.checked:el.value});E.tipi=[...$("sfoBox").querySelectorAll("[data-ftipo]:checked")].map(x=>+x.dataset.ftipo)}
$("sfoBox").addEventListener("input",e=>{if(e.target.id==="foQ"){S.fnF={...S.fnF,q:e.target.value};renderForn();const q=$("foQ");q.focus();q.setSelectionRange(q.value.length,q.value.length)}
  const t=e.target,tr=t.closest("tr[data-ci]");if(tr&&S.fnEd){const c=S.fnEd.contatti[+tr.dataset.ci];if(t.dataset.cf)c[t.dataset.cf]=t.value;if(t.dataset.cs)c.scopi=t.checked?[...new Set([...(c.scopi||[]),t.dataset.cs])]:(c.scopi||[]).filter(x=>x!==t.dataset.cs)}});
$("sfoBox").addEventListener("change",e=>{if(e.target.id==="foAtt"){S.fnF={...S.fnF,att:e.target.checked};renderForn()}if(e.target.id==="foTipo"){S.fnF={...S.fnF,tipo:e.target.value};renderForn()}});
$("sfoBox").addEventListener("click",async e=>{
  const tr=e.target.closest("tr[data-foid]");if(tr){S.fnEd=clone(S.anForn.get(+tr.dataset.foid));renderForn();scrollTo(0,0);return}
  const b=e.target.closest("button");if(!b)return;
  if(b.dataset.fnback){S.fnEd=null;renderForn();return}
  if(b.dataset.cadd&&S.fnEd){fnLeggi();S.fnEd.contatti.push({nome:"",ruolo:"",email:"",telefono:"",scopi:[],note:""});$("foCont").innerHTML=strContattiHtml(S.fnEd.contatti,false);return}
  if(b.dataset.cdel!==undefined&&S.fnEd){fnLeggi();S.fnEd.contatti.splice(+b.dataset.cdel,1);$("foCont").innerHTML=strContattiHtml(S.fnEd.contatti,false);return}
  if(b.id==="foNuovo"){S.fnEd={id:0,attivo:1,contatti:[],tipi:[]};renderForn();return}
  if(b.id==="foTipi"){apriTipiForn();return}
  if(b.id==="foXls")xlsForn();
  if(b.id==="foDel"){if(!(await ask(`Eliminare il fornitore ${S.fnEd.nome} con i suoi documenti e i codici articolo?`,"Elimina")))return;try{await api("str_fornitore_elimina",{id:S.fnEd.id});toast("Fornitore eliminato");S.fnEd=null;fornApri()}catch(err){toast(err.message,7000)}}
});
$("sfoBox").addEventListener("submit",async e=>{e.preventDefault();fnLeggi();const E=S.fnEd;
  try{const r=await api("str_fornitore_salva",{...E,attivo:E.attivo?1:0});toast("Fornitore salvato");await anagCarica();S.fnEd=clone(S.anForn.get(r.id));renderForn()}catch(err){toast(err.message,7000)}});
function xlsForn(){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const aoa=[["Fornitore","Tipologia","Partita IVA","Codice fiscale","Indirizzo","CAP","Città","Provincia","Telefono","Email","PEC","IBAN","Categorie","Attivo","Contatti"]];
  for(const f of S.an.fornitori)aoa.push([f.nome,f.tipi.map(tipoFNome).join(", "),f.partitaIva,f.codiceFiscale,f.indirizzo,f.cap,f.citta,f.provincia,f.telefono,f.email,f.pec,f.iban,f.categorie,f.attivo?"Sì":"No",
    f.contatti.map(c=>[c.nome,c.ruolo,c.email,c.telefono].filter(Boolean).join(" ")).join("; ")]);
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Fornitori");XLSX.writeFile(wb,`Fornitori_${oggiIso()}.xlsx`);
}
/* tipologie dei fornitori (tabella) */
function apriTipiForn(){
  let d=$("tfDlg");if(!d){d=document.createElement("dialog");d.id="tfDlg";d.className="dlg";document.body.appendChild(d)}
  S.tfEd=clone(S.an.tipiFornitore);
  const render=()=>{d.innerHTML=`<form method="dialog" class="frm" style="min-width:420px"><h2 class="wide" style="margin:0">Tipologie dei fornitori</h2><p class="note wide" style="margin:0">Togli la spunta per non proporla più: resta sui fornitori già classificati.</p>
    ${S.tfEd.map((t,i)=>`<div class="wide rowflex"><input class="tbin" data-tfn="${i}" value="${esc(t.nome)}" aria-label="Tipologia" style="flex:1"><label class="chk" style="flex-direction:row"><input type="checkbox" data-tfa="${i}" ${t.attivo?"checked":""}> attiva</label></div>`).join("")}
    <div class="actions wide" style="justify-content:space-between"><button class="btn" type="button" id="tfAdd">+ Tipologia</button><span class="actions"><button class="btn" type="button" id="tfNo">Annulla</button><button class="btn primary" type="button" id="tfOk">Salva</button></span></div></form>`};
  render();
  d.oninput=e=>{const t=e.target;if(t.dataset.tfn!==undefined)S.tfEd[+t.dataset.tfn].nome=t.value;if(t.dataset.tfa!==undefined)S.tfEd[+t.dataset.tfa].attivo=t.checked?1:0};
  d.onclick=async e=>{const b=e.target.closest("button");if(!b)return;
    if(b.id==="tfAdd"){S.tfEd.push({id:0,nome:"",attivo:1});render()}
    if(b.id==="tfNo")d.close();
    if(b.id==="tfOk"){try{await api("forn_tipi_salva",{tipi:S.tfEd});d.close();toast("Tipologie salvate");await anagCarica();renderForn()}catch(err){toast(err.message,7000)}}};
  d.showModal();
}

/* ---------- articoli (stessa anagrafica in tutte le divisioni) ---------- */
async function renderArticoli(){S.arEd=null;$("artBox").innerHTML="";try{await anagCarica();const a=S.arApri&&S.an.articoli.find(x=>x.id===S.arApri);if(a)S.arEd=clone(a);S.arApri=null;renderArt()}catch(err){toast(err.message,7000)}}
const CATEG_ART=()=>S.an.categorie||{};
function renderArt(){
  const box=$("artBox");if(S.arEd){renderArtEd();return}
  const F=S.arF||{},q=(F.q||"").toLowerCase(),M=anM(),fac=S.an.divisione==="facility";
  const att=F.att===undefined?"1":F.att;
  const L=S.an.articoli.filter(a=>(!q||`${a.codice} ${a.descrizione} ${a.note} ${a.fornitori.map(f=>f.codice).join(" ")}`.toLowerCase().includes(q))&&(!F.cat||a.categoria===F.cat)&&(att===""||String(a.attivo)===att)
    &&(!F.dpi||a.dpi)&&(!F.forn||a.fornitori.some(f=>f.fornitoreId===+F.forn))&&(!fac||F.conto===undefined||F.conto===""||String(a.contoId||0)===F.conto));
  const conto=id=>{const c=S.an.conti.find(x=>x.id===id);return c?`${c.codice} · ${c.descrizione}`:""};
  box.innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Articoli</h2><span class="actions"><button class="btn" type="button" id="arXlsN">Scarica Excel</button>${M?`<button class="btn primary" type="button" id="arNuovo">+ Nuovo articolo</button>`:""}</span></div>
   <p class="note">Anagrafica unica dell'azienda, usata in tutte le divisioni: ${fac?"budget Mat/Att, listini, rendicontazione delle richieste extra e ":""}richieste d'acquisto. Per ogni articolo: codici dei fornitori, scheda tecnica e scheda di sicurezza, indicazione DPI.</p>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
     <label for="arQ">Cerca<input id="arQ" type="search" value="${esc(F.q||"")}" placeholder="codice, descrizione, codice fornitore…"></label>
     <label for="arCatN">Categoria<select id="arCatN" data-nosearch="1"><option value="">Tutte</option>${Object.entries(CATEG_ART()).map(([k,v])=>`<option value="${k}" ${k===F.cat?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
     ${fac?`<label for="arContoN">Voce di spesa<select id="arContoN"><option value="">Tutte</option><option value="0" ${F.conto==="0"?"selected":""}>— senza voce di spesa —</option>${S.an.conti.map(c=>`<option value="${c.id}" ${String(c.id)===F.conto?"selected":""}>${esc(c.codice)} · ${esc(c.descrizione)}</option>`).join("")}</select></label>`:""}
     <label for="arFornN">Fornitore<select id="arFornN"><option value="">Tutti</option>${S.an.fornitori.map(f=>`<option value="${f.id}" ${String(f.id)===String(F.forn||"")?"selected":""}>${esc(f.nome)}</option>`).join("")}</select></label>
     <label for="arAttN">Stato<select id="arAttN" data-nosearch="1"><option value="">Tutti</option><option value="1" ${att==="1"?"selected":""}>Attivi</option><option value="0" ${att==="0"?"selected":""}>Non attivi</option></select></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="arDpiN" ${F.dpi?"checked":""}> solo DPI</label></div></div>
   <div class="cardwide"><table class="list"><thead><tr><th>Codice</th><th>Descrizione</th><th>UM</th><th>Categoria</th>${fac?"<th>Voce di spesa</th>":""}<th>DPI</th><th>Fornitori (codice)</th><th>Schede</th><th>Stato</th></tr></thead><tbody>
   ${L.map(a=>`<tr class="click" data-arid="${a.id}"><td><b>${esc(a.codice)}</b></td><td>${esc(a.descrizione)}</td><td>${esc(a.um)}</td><td>${esc(CATEG_ART()[a.categoria]||a.categoria)}</td>${fac?`<td class="note">${esc(conto(a.contoId))}</td>`:""}
     <td>${a.dpi?`<span class="pill warn">DPI</span>`:""}</td><td class="note">${a.fornitori.map(f=>`${f.preferito?"★ ":""}${esc((S.anForn.get(f.fornitoreId)||{}).nome||"")}${f.codice?` (${esc(f.codice)})`:""}`).join("<br>")}</td>
     <td class="note">${a.nTecnica?"tecnica ":""}${a.nSicurezza?"sicurezza":""}</td><td>${a.attivo?"Attivo":`<span class="pill bad">non attivo</span>`}</td></tr>`).join("")||`<tr><td colspan="${fac?9:8}" class="empty">Nessun articolo.</td></tr>`}</tbody></table></div>
   <p class="note">${L.length} di ${S.an.articoli.length} articoli.</p></div>`;
}
function renderArtEd(){
  const E=S.arEd,ro=!anM(),fac=S.an.divisione==="facility",pz=S.an.prezzi;
  const fopt=sel=>`<option value="">— scegli —</option>`+S.an.fornitori.filter(f=>f.attivo||f.id===sel).map(f=>`<option value="${f.id}" ${f.id===sel?"selected":""}>${esc(f.nome)}</option>`).join("");
  $("artBox").innerHTML=`<div class="card" style="max-width:1150px"><div class="rowflex"><h2 style="margin:0">${E.id?`Articolo ${esc(E.codice)}`:"Nuovo articolo"}</h2><button class="btn back" type="button" data-arback="1">← Elenco</button></div>
   <form id="arForm" class="frm" autocomplete="off">
    <label>Codice<input data-af="codice" value="${esc(E.codice||"")}" required maxlength="40" ${ro?"disabled":""}></label>
    <label class="wide">Descrizione<input data-af="descrizione" value="${esc(E.descrizione||"")}" required maxlength="200" ${ro?"disabled":""}></label>
    <label>Unità di misura<input data-af="um" value="${esc(E.um||"")}" maxlength="10" placeholder="pz, lt, kg…" ${ro?"disabled":""}></label>
    <label>Categoria<select data-af="categoria" data-nosearch="1" ${ro?"disabled":""}>${Object.entries(CATEG_ART()).map(([k,v])=>`<option value="${k}" ${k===(E.categoria||"materiale")?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
    ${fac?`<label>Voce di spesa (analitica)<select data-af="contoId" ${ro?"disabled":""}><option value="0">— nessuna —</option>${S.an.conti.filter(c=>(c.attivo&&c.tipo==="costo")||c.id===E.contoId).map(c=>`<option value="${c.id}" ${c.id===E.contoId?"selected":""}>${esc(c.codice)} · ${esc(c.descrizione)}</option>`).join("")}</select></label>`:""}
    <label class="chk"><input type="checkbox" data-af="dpi" ${E.dpi?"checked":""} ${ro?"disabled":""}> È un DPI (dispositivo di protezione individuale)</label>
    <label class="chk"><input type="checkbox" data-af="attivo" ${E.attivo!==0?"checked":""} ${ro?"disabled":""}> Attivo</label>
    <label class="wide">Note<textarea data-af="note" rows="2" ${ro?"disabled":""}>${esc(E.note||"")}</textarea></label>
    <div class="wide"><div class="rowflex"><b style="font-size:13px">Fornitori e loro codici</b>${ro?"":`<button class="btn small" type="button" data-afadd="1">+ Fornitore</button>`}</div>
     <p class="note" style="margin:2px 0 6px">Il codice e la descrizione con cui il fornitore identifica l'articolo (compaiono nelle richieste d'offerta).${pz?" Il prezzo è l'ultimo noto, proposto nel confronto offerte delle RdA.":""}</p>
     ${E.fornitori.length?`<div style="overflow:auto"><table class="simple stcont"><tr><th>Fornitore</th><th>Codice del fornitore</th><th>Descrizione del fornitore</th>${pz?"<th>Prezzo (€)</th>":""}<th>Preferito</th><th>Note</th><th></th></tr>
     ${E.fornitori.map((f,i)=>`<tr data-afi="${i}"><td><select data-aff="fornitoreId" ${ro?"disabled":""}>${fopt(f.fornitoreId)}</select></td><td><input data-aff="codice" value="${esc(f.codice||"")}" ${ro?"disabled":""}></td><td><input data-aff="descrizione" value="${esc(f.descrizione||"")}" ${ro?"disabled":""}></td>
       ${pz?`<td><input data-aff="prezzo" inputmode="decimal" value="${f.prezzo!=null?esc(fmtIn(f.prezzo)):""}" style="width:100px" ${ro?"disabled":""}></td>`:""}<td style="text-align:center"><input type="radio" name="afpref" data-afpref="${i}" ${f.preferito?"checked":""} ${ro?"disabled":""} aria-label="Preferito"></td>
       <td><input data-aff="note" value="${esc(f.note||"")}" ${ro?"disabled":""}></td><td>${ro?"":`<button class="btn small danger" type="button" data-afdel="${i}" aria-label="Togli">✕</button>`}</td></tr>`).join("")}</table></div>`:`<p class="note">Nessun fornitore collegato.</p>`}</div>
    ${E.id?allBoxHtml("art_tecnica",E.id,"Scheda tecnica")+allBoxHtml("art_sicurezza",E.id,"Scheda di sicurezza"):`<p class="note wide">Salva l'articolo per caricare scheda tecnica e scheda di sicurezza.</p>`}
    <div class="actions wide">${E.id&&!ro?`<button class="btn danger" type="button" id="arDel">Elimina articolo</button>`:""}${E.id&&fac&&typeof btnDuplica==="function"?btnDuplica("articolo",E.id):""}<button class="btn back" type="button" data-arback="1">Annulla</button>${ro?"":`<button class="btn primary" type="submit">Salva</button>`}</div>
   </form></div>`;
  allCaricaTutti($("artBox"));
}
function arLeggi(){const E=S.arEd;if(!E)return;$("artBox").querySelectorAll("[data-af]").forEach(el=>{E[el.dataset.af]=el.type==="checkbox"?el.checked:el.value});
  $("artBox").querySelectorAll("tr[data-afi]").forEach(tr=>{const f=E.fornitori[+tr.dataset.afi];tr.querySelectorAll("[data-aff]").forEach(el=>f[el.dataset.aff]=el.value);f.fornitoreId=+f.fornitoreId||0;if(f.prezzo!==undefined&&typeof f.prezzo==="string")f.prezzo=f.prezzo.trim()===""?null:parseImp(f.prezzo);f.preferito=tr.querySelector("[data-afpref]").checked?1:0})}
$("artBox").addEventListener("input",e=>{if(e.target.id==="arQ"){S.arF={...S.arF,q:e.target.value};renderArt();const q=$("arQ");q.focus();q.setSelectionRange(q.value.length,q.value.length)}});
$("artBox").addEventListener("change",e=>{const t=e.target,m={arCatN:"cat",arContoN:"conto",arFornN:"forn",arAttN:"att"};if(m[t.id]){S.arF={...S.arF,[m[t.id]]:t.value};renderArt()}if(t.id==="arDpiN"){S.arF={...S.arF,dpi:t.checked};renderArt()}});
$("artBox").addEventListener("click",async e=>{
  const tr=e.target.closest("tr[data-arid]");if(tr){S.arEd=clone(S.an.articoli.find(a=>a.id===+tr.dataset.arid));renderArt();scrollTo(0,0);return}
  const b=e.target.closest("button");if(!b||b.dataset.dup)return;
  if(b.dataset.arback){S.arEd=null;renderArt();return}
  if(b.id==="arNuovo"){S.arEd={id:0,attivo:1,dpi:0,categoria:"materiale",fornitori:[],contoId:(S.an.conti.find(c=>c.codice==="C02")||{}).id||0};renderArt();return}
  if(b.dataset.afadd){arLeggi();S.arEd.fornitori.push({fornitoreId:0,codice:"",descrizione:"",prezzo:null,preferito:S.arEd.fornitori.length?0:1,note:""});renderArtEd();return}
  if(b.dataset.afdel!==undefined){arLeggi();S.arEd.fornitori.splice(+b.dataset.afdel,1);renderArtEd();return}
  if(b.id==="arXlsN")xlsArt();
  if(b.id==="arDel"){if(!(await ask(`Eliminare l'articolo ${S.arEd.codice} con le sue schede?`,"Elimina")))return;try{await api("art_elimina",{id:S.arEd.id});toast("Articolo eliminato");S.arEd=null;await renderArticoli();if(S.user.divisione==="facility")caricaDati()}catch(err){toast(err.message,7000)}}
});
$("artBox").addEventListener("submit",async e=>{e.preventDefault();arLeggi();const E=S.arEd;
  try{const body={...E,attivo:E.attivo?1:0,dpi:E.dpi?1:0,contoId:+E.contoId||0,fornitori:E.fornitori.filter(f=>f.fornitoreId).map(f=>({...f,prezzo:S.an.prezzi?(f.prezzo===null||f.prezzo===undefined||f.prezzo===""?null:(isNaN(f.prezzo)?(()=>{throw new Error("Prezzo non valido")})():f.prezzo)):null}))};
    if(S.an.divisione!=="facility")delete body.contoId;
    const r=await api("art_salva",body);toast("Articolo salvato");await anagCarica();S.arEd=clone(S.an.articoli.find(a=>a.id===r.id));renderArt();if(S.user.divisione==="facility")caricaDati()}catch(err){toast(err.message,7000)}});
function xlsArt(){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const fac=S.an.divisione==="facility",aoa=[["Codice","Descrizione","UM","Categoria",...(fac?["Codice conto","Voce di spesa"]:[]),"DPI","Fornitori (codice)","Scheda tecnica","Scheda di sicurezza","Note","Attivo"]];
  for(const a of S.an.articoli){const c=S.an.conti.find(x=>x.id===a.contoId);aoa.push([a.codice,a.descrizione,a.um,CATEG_ART()[a.categoria]||a.categoria,...(fac?[c?c.codice:"",c?c.descrizione:""]:[]),a.dpi?"Sì":"",
    a.fornitori.map(f=>`${(S.anForn.get(f.fornitoreId)||{}).nome||""}${f.codice?" ("+f.codice+")":""}`).join("; "),a.nTecnica?"Sì":"",a.nSicurezza?"Sì":"",a.note,a.attivo?"Sì":"No"])}
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Articoli");XLSX.writeFile(wb,`Articoli_${oggiIso()}.xlsx`);
}

/* ---------- richieste d'acquisto (RdA) ---------- */
const RDA_AZ={salva:"Salva bozza",inserisci:"Inserisci la richiesta",annulla:"Annulla la RdA",rimanda_richiedente:"Rimanda al richiedente",salva_magazzino:"Salva",verifica:"Verifica completata",
  conferma_ritiro:"Conferma ritiro dal magazzino",prendi_in_carico:"Prendi in carico",salva_offerte:"Salva offerte",invia_autorizzazione:"Chiedi autorizzazione",approva:"Approva",rimanda_acquisti:"Rimanda ad acquisti",rifiuta:"Rifiuta"};
const RDA_EV={creata:"Creata",inserisci:"Inserita",verifica:"Verifica del magazzino",rimanda_richiedente:"Rimandata al richiedente",annulla:"Annullata",conferma_ritiro:"Ritiro confermato",prendi_in_carico:"Presa in carico",
  invia_autorizzazione:"Inviata in autorizzazione",approva:"Approvata",rimanda_acquisti:"Rimandata ad acquisti",rifiuta:"Rifiutata",documenti:"Documenti"};
const RDA_NOTA={annulla:"Motivo dell'annullamento",rimanda_richiedente:"Cosa deve correggere il richiedente",rimanda_acquisti:"Cosa deve rivedere l'ufficio acquisti",rifiuta:"Motivo del rifiuto"};
const RDA_NOTA_OPZ={approva:"Nota (facoltativa)",invia_autorizzazione:"Nota per chi autorizza (facoltativa)",prendi_in_carico:"Nota (facoltativa)",verifica:"Nota (facoltativa)",inserisci:"Nota (facoltativa)",conferma_ritiro:"Nota (facoltativa)"};
const rdaStPill=(s,parz)=>`<span class="pill rdas-${s}">${esc((S.rd?.stati||{})[s]||s)}${parz&&s!=="disponibile"&&!["annullata","rifiutata","chiusa"].includes(s)?" · in parte pronto":""}</span>`;
const qf=v=>v===null||v===undefined?"":String(Math.round(v*1000)/1000).replace(".",",");
async function rdaApri(){
  S.rdaDett=null;$("rdaBox").innerHTML="";
  try{S.rd=await api("rda_dati")}catch(err){toast(err.message,7000);return}
  const id=S.rdaApri;S.rdaApri=null;
  if(id)rdaApriDett(id);else renderRdaLista();
}
function renderRdaLista(){
  const D=S.rd,F=S.rdF||{aperte:true},q=(F.q||"").toLowerCase(),me=D.utenteId;
  const chiuse=["annullata","rifiutata","chiusa"];
  const L=D.rda.filter(r=>(!F.aperte||!chiuse.includes(r.stato))&&(!F.stato||r.stato===F.stato)&&(!F.mie||r.richiedenteId===me)&&(!F.tocca||r.tocca)&&(!F.cant||r.cantiereId===+F.cant)
    &&(!q||`${r.numero} ${r.oggetto} ${r.richiedente} ${r.cantiere}`.toLowerCase().includes(q)));
  const dt=(r,s)=>r.date[s]?itDate(String(r.date[s]).slice(0,10)):"";
  $("rdaBox").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">Richieste d'acquisto</h2><span class="actions"><button class="btn" type="button" id="rdXls">Scarica Excel</button>${D.puoCreare?`<button class="btn primary" type="button" id="rdNuova">+ Nuova richiesta</button>`:""}</span></div>
   <div class="flschema" style="margin:8px 0">${D.flusso.map((p,i)=>`<div class="flnodo"><small>${i+1}. ${esc(p.nome)}</small><span>${p.ruoli.map(esc).join(p.approvatori==="tutti"?" + ":" / ")}</span>${p.sogliaMin!=null||p.sogliaMax!=null?`<em>${p.sogliaMin!=null?"da "+nf.format(p.sogliaMin)+" €":""}${p.sogliaMax!=null?" fino a "+nf.format(p.sogliaMax)+" €":""}</em>`:""}</div>${i<D.flusso.length-1?`<span class="flfreccia">→</span>`:""}`).join("")||`<p class="pill warn">Flusso acquisti non impostato: chiedi all'amministratore (Amministrazione → Flussi autorizzativi).</p>`}</div>
   <div class="toolbar" style="border:0;padding:0 0 8px;background:none"><div class="filters">
     <label for="rdQ">Cerca<input id="rdQ" type="search" value="${esc(F.q||"")}" placeholder="numero, oggetto, richiedente…"></label>
     <label for="rdSt">Stato<select id="rdSt" data-nosearch="1"><option value="">Tutti</option>${Object.entries(D.stati).map(([k,v])=>`<option value="${k}" ${k===F.stato?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
     <label for="rdCant">Cantiere<select id="rdCant"><option value="">Tutti</option>${D.cantieri.map(k=>`<option value="${k.id}" ${String(k.id)===String(F.cant||"")?"selected":""}>${esc(k.nome)}</option>`).join("")}</select></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="rdAperte" ${F.aperte?"checked":""}> solo aperte</label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="rdTocca" ${F.tocca?"checked":""}> da fare da me</label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="rdMie" ${F.mie?"checked":""}> solo mie</label></div></div>
   <div class="cardwide"><table class="list"><thead><tr><th>Numero</th><th>Oggetto</th><th>Richiedente</th><th>Cantiere</th><th>Esecuzione</th><th>Stato</th><th>Inserita</th><th>Verificata</th><th>Presa in carico</th><th>Autorizzata</th><th>Pronto dal</th>${D.prezzi?`<th class="num">Totale</th>`:""}<th></th></tr></thead><tbody>
   ${L.map(r=>`<tr class="click" data-rdid="${r.id}"><td><b>${esc(r.numero)}</b><span class="note" style="display:block">${itDate(String(r.creato).slice(0,10))}</span></td><td>${esc(r.oggetto)}</td><td>${esc(r.richiedente)}</td><td class="note">${esc(r.cantiere)}</td><td>${itDate(r.dataEsecuzione)}</td>
     <td>${rdaStPill(r.stato,r.parziale)}${r.tocca?` <span class="pill tocca">tocca a te</span>`:""}</td><td class="note">${dt(r,"inserita")}</td><td class="note">${dt(r,"disponibile")||dt(r,"da_acquistare")}</td><td class="note">${dt(r,"presa_in_carico")}</td><td class="note">${dt(r,"autorizzata")}</td><td class="note">${itDate(r.dataPronto)}</td>
     ${D.prezzi?`<td class="num">${r.totale!=null?strEur(r.totale):""}</td>`:""}<td class="note">${r.nMsg?`💬 ${r.nMsg}`:""}</td></tr>`).join("")||`<tr><td colspan="${D.prezzi?13:12}" class="empty">Nessuna richiesta.</td></tr>`}</tbody></table></div></div>`;
}
$("rdaBox").addEventListener("input",e=>{if(e.target.id==="rdQ"){S.rdF={...(S.rdF||{aperte:true}),q:e.target.value};renderRdaLista();const q=$("rdQ");q.focus();q.setSelectionRange(q.value.length,q.value.length)}});
$("rdaBox").addEventListener("change",e=>{const t=e.target,F=S.rdF||{aperte:true};
  if(t.id==="rdSt"){S.rdF={...F,stato:t.value,aperte:t.value?false:F.aperte};renderRdaLista()}
  if(t.id==="rdCant"){S.rdF={...F,cant:t.value};renderRdaLista()}
  if(["rdAperte","rdTocca","rdMie"].includes(t.id)){S.rdF={...F,[{rdAperte:"aperte",rdTocca:"tocca",rdMie:"mie"}[t.id]]:t.checked};renderRdaLista()}
  if(S.rdaDett&&t.closest("#rdRighe")&&t.dataset.rr==="articoloId"){rdaLeggi();const R=S.rdaDett.righe[+t.closest("tr").dataset.ri],a=S.rd.articoli.find(x=>x.id===+t.value);if(a){R.descrizione=a.descrizione;R.um=a.um}renderRdaDett()}
  if(S.rdaDett&&t.id==="rdFpSel"){rdaLeggi();renderRdaDett()}});
async function rdaApriDett(id){try{const d=await api("rda",undefined,"&id="+id);S.rdaDett=d.rda;S.rdaDirty=false;renderRdaDett();history.replaceState(null,"","#rda/"+id);scrollTo(0,0)}catch(err){toast(err.message,7000);renderRdaLista()}}
function rdaTappe(R){
  const ev=R.eventi,last=az=>{for(let i=ev.length-1;i>=0;i--)if(az(ev[i]))return ev[i];return null};
  const T=[["Creata",last(e=>e.azione==="creata")],["Inserita",last(e=>e.azione==="inserisci")],["Verifica magazzino",last(e=>e.azione==="verifica")]];
  const mag=["disponibile"].includes(R.stato)||(R.stato==="chiusa"&&!last(e=>e.azione==="prendi_in_carico"));
  if(mag)T.push([`Pronto${R.dataPronto?" dal "+itDate(R.dataPronto):""}`,last(e=>e.a==="disponibile")],["Ritirato",last(e=>e.azione==="conferma_ritiro")]);
  else T.push(["Presa in carico acquisti",last(e=>e.azione==="prendi_in_carico")],["Richiesta autorizzazione",last(e=>e.azione==="invia_autorizzazione")],["Autorizzata",last(e=>e.a==="autorizzata")]);
  const fin={annullata:last(e=>e.a==="annullata"),rifiutata:last(e=>e.a==="rifiutata")}[R.stato];
  return `<div class="rdtappe">${T.map(([n,e])=>`<div class="rdtap ${e?"ok":""}"><b>${esc(n)}</b>${e?`<span>${esc(itDateTime(e.ts))}</span><span>${esc(e.utente)}</span>`:`<span class="note">—</span>`}</div>`).join("")}
    ${fin?`<div class="rdtap ko"><b>${esc(S.rd.stati[R.stato])}</b><span>${esc(itDateTime(fin.ts))}</span><span>${esc(fin.utente)}</span></div>`:""}</div>`;
}
function renderRdaDett(){
  const R=S.rdaDett,A=R.azioni,ed=A.includes("salva"),mg=A.includes("salva_magazzino"),of=A.includes("salva_offerte");
  const verif=R.righe.some(x=>x.qtaDisp!==null)||mg;
  const daAcq=x=>Math.max(0,x.qta-(x.qtaDisp||0));
  const artOpt=sel=>`<option value="0">— descrizione libera —</option>`+S.rd.articoli.filter(a=>a.attivo||a.id===sel).map(a=>`<option value="${a.id}" ${a.id===sel?"selected":""}>${esc(a.codice)} · ${esc(a.descrizione)}${a.dpi?" (DPI)":""}</option>`).join("");
  const righe=ed?`<table class="simple rdrighe" id="rdRighe"><tr><th>Articolo</th><th>Descrizione</th><th>UM</th><th>Quantità</th><th>Note</th><th></th></tr>
     ${R.righe.map((x,i)=>`<tr data-ri="${i}"><td><select data-rr="articoloId">${artOpt(x.articoloId)}</select></td><td><input data-rr="descrizione" value="${esc(x.descrizione)}" maxlength="255"></td><td><input data-rr="um" value="${esc(x.um)}" style="width:60px" maxlength="10"></td>
       <td><input data-rr="qta" inputmode="decimal" value="${esc(typeof x.qta==="number"?qf(x.qta):x.qta)}" style="width:80px"></td><td><input data-rr="note" value="${esc(x.note)}"></td><td><button class="btn small danger" type="button" data-rrdel="${i}" aria-label="Togli riga">✕</button></td></tr>`).join("")}</table>
     <button class="btn small" type="button" id="rdAddR" style="margin-top:6px">+ Riga</button>`
    :`<table class="simple rdrighe" id="rdRighe"><tr><th>Articolo / descrizione</th><th>UM</th><th class="num">Richiesta</th>${R.strade&&(mg||verif)?`<th class="num">Giacenza nel centrale</th>`:""}${verif?`<th class="num">Disponibile in magazzino</th><th class="num">Da acquistare</th>`:""}${R.strade&&R.righe.some(x=>x.evasa)?`<th class="num">Evasa</th>`:""}<th>Note</th></tr>
     ${R.righe.map((x,i)=>`<tr data-ri="${i}"><td>${x.articolo?`<b>${esc(x.articolo)}</b> `:""}${esc(x.descrizione)}${x.dpi?` <span class="pill warn">DPI</span>`:""}</td><td>${esc(x.um)}</td><td class="num">${qf(x.qta)}</td>${R.strade&&(mg||verif)?`<td class="num ${x.giacenzaCentrale!=null&&x.giacenzaCentrale<x.qta?"over":""}">${x.giacenzaCentrale!=null?qf(x.giacenzaCentrale):"—"}</td>`:""}
       ${verif?`<td class="num">${mg?`<input data-rd="qtaDisp" inputmode="decimal" value="${x.qtaDisp===null?"":esc(qf(x.qtaDisp))}" style="width:80px;text-align:right" aria-label="Quantità disponibile">`:qf(x.qtaDisp)}</td><td class="num">${x.qtaDisp===null&&!mg?"":qf(daAcq(x))}</td>`:""}${R.strade&&R.righe.some(y=>y.evasa)?`<td class="num">${x.evasa?qf(x.evasa):""}</td>`:""}<td class="note">${esc(x.note)}</td></tr>`).join("")}</table>
     ${R.strade&&R.documenti&&R.documenti.length?`<p class="note" style="margin-top:6px">Documenti: ${R.documenti.map(d=>`<a href="#" data-rdmd="${d.id}">${esc(d.numero)}</a> ${esc(d.tipo)} (${esc(d.stato)})`).join(" · ")}</p>`:""}
     ${R.strade&&["da_acquistare","presa_in_carico","in_autorizzazione","autorizzata"].includes(R.stato)&&R.righe.some(x=>daAcq(x)>0&&x.qta-(x.evasa||0)>0.0005)?`<button class="btn small primary" type="button" id="rdGenOF" style="margin-top:6px">📄 Genera ordine al fornitore</button>`:""}`;
  const magBox=(mg||R.dataPronto||R.noteMagazzino)?`<div class="card rdsez"><div class="rowflex"><h3 style="margin:0">Magazzino</h3>${mg?`<span class="actions">${R.strade?`<button class="btn small" type="button" id="rdGiac" title="propone come disponibile la giacenza del magazzino centrale">Proponi dalla giacenza</button>`:""}<button class="btn small" type="button" id="rdTutto">Tutto disponibile</button><button class="btn small" type="button" id="rdMagSalva">Salva</button></span>`:""}</div>
    <div class="frm"><label>Materiale pronto dal<input type="date" id="rdPronto" value="${esc(R.dataPronto)}" ${mg?"":"disabled"}></label><label class="wide">Note del magazzino<textarea id="rdNoteMag" rows="2" ${mg?"":"disabled"}>${esc(R.noteMagazzino)}</textarea></label></div>
    ${R.ritiratoIl?`<p class="note">Ritirato il ${esc(itDateTime(R.ritiratoIl))}.</p>`:""}</div>`:"";
  $("rdaBox").innerHTML=`<div class="card"><div class="rowflex"><h2 style="margin:0">RdA ${esc(R.numero)} · ${esc(R.oggetto||"(senza oggetto)")} ${rdaStPill(R.stato,R.parziale)}</h2><span class="actions"><button class="btn small" type="button" id="rdRic" title="Aggiorna">↻</button><button class="btn back" type="button" id="rdBack">← Elenco</button></span></div>
    <p class="note">Richiesta da <b>${esc(R.richiedente)}</b> il ${esc(itDateTime(R.creato))}${R.cantiere?` · cantiere <b>${esc(R.cantiere)}</b>`:""}${R.dataEsecuzione?` · esecuzione lavorazione <b>${itDate(R.dataEsecuzione)}</b>`:""}${R.fornitoreProp?` · fornitore proposto <b>${esc(R.fornitoreProp)}</b>`:""}</p>
    ${rdaTappe(R)}
    ${R.autorizzazione?`<div class="rdaut"><b>Autorizzazione ${R.autorizzazione.passi>1?`(passo ${R.autorizzazione.passo} di ${R.autorizzazione.passi}: ${esc(R.autorizzazione.nome)})`:""}</b> · ${esc(R.autorizzazione.ruoli.join(R.autorizzazione.approvatori==="tutti"?" + ":" / "))} · ${R.autorizzazione.approvatori==="tutti"?"devono approvare tutti":"basta uno"}
      ${R.autorizzazione.approvatoDa.length?` · approvato da ${esc(R.autorizzazione.approvatoDa.join(", "))}`:""}${R.autorizzazione.daApprovare.length?` · in attesa di ${esc(R.autorizzazione.daApprovare.join(", "))}`:""}</div>`:""}
    <div class="actions" style="justify-content:flex-start;flex-wrap:wrap;margin-top:8px">${A.filter(a=>!["messaggio","salva","salva_magazzino","salva_offerte"].includes(a)).map(a=>`<button class="btn ${["annulla","rifiuta"].includes(a)?"danger":["inserisci","verifica","prendi_in_carico","invia_autorizzazione","approva"].includes(a)?"primary":""}" type="button" data-rdaz="${a}">${RDA_AZ[a]}</button>`).join("")}</div></div>
   <div class="card rdsez"><div class="rowflex"><h3 style="margin:0">Richiesta</h3>${ed?`<button class="btn" type="button" data-rdsave="1">Salva bozza</button>`:""}</div>
    <div class="frm">${ed?`<label class="wide">Oggetto<input id="rdOgg" value="${esc(R.oggetto)}" maxlength="200" required placeholder="es. Materiale per rifacimento segnaletica km 12"></label>
      <label>Cantiere<select id="rdCantSel"><option value="0">— nessuno (uso generale) —</option>${S.rd.cantieri.filter(k=>k.attivo||k.id===R.cantiereId).map(k=>`<option value="${k.id}" ${k.id===R.cantiereId?"selected":""}>${esc(k.nome)}</option>`).join("")}</select></label>
      <label>Data di esecuzione della lavorazione<input type="date" id="rdEsec" value="${esc(R.dataEsecuzione)}"></label>
      <label>Fornitore proposto<select id="rdFpSel"><option value="0">— nessuno / scrivo il nome —</option>${S.rd.fornitori.filter(f=>f.attivo||f.id===R.fornitorePropId).map(f=>`<option value="${f.id}" ${f.id===R.fornitorePropId?"selected":""}>${esc(f.nome)}</option>`).join("")}</select></label>
      ${R.fornitorePropId?"":`<label>…oppure nome del fornitore<input id="rdFpTxt" value="${esc(R.fornitoreProp)}" maxlength="200"></label>`}
      <label class="wide">Descrizione e precisazioni<textarea id="rdDesc" rows="3">${esc(R.descrizione)}</textarea></label>`
      :`<p class="wide" style="white-space:pre-wrap;margin:0">${esc(R.descrizione)||`<span class="note">Nessuna descrizione.</span>`}</p>`}</div>
    <h3 style="margin:12px 0 4px">Righe</h3>${righe}</div>
   ${magBox}
   ${R.prezzi&&(of||R.fornitori.length)?rdaOfferteHtml(R,of):""}
   ${R.prezzi&&R.totale!=null&&!of?`<div class="card rdsez"><b>Totale della scelta: ${strEur(R.totale)}</b></div>`:""}
   <div class="rdbassi">
    <div class="card rdsez"><h3 style="margin:0 0 6px">Domande e risposte</h3><div class="rdchat">${R.messaggi.map(m=>`<div class="rdmsg ${m.utenteId===S.rd.utenteId?"mio":""}"><small>${esc(m.utente)} · ${esc(itDateTime(m.ts))}</small><div>${esc(m.testo)}</div></div>`).join("")||`<p class="note">Nessun messaggio. Scrivi qui domande e risposte: le ricevono le persone coinvolte.</p>`}</div>
      ${A.includes("messaggio")?`<div class="rowflex" style="gap:6px;margin-top:6px"><textarea id="rdMsg" rows="2" style="flex:1" placeholder="Scrivi un messaggio…" data-libero="1"></textarea><button class="btn primary" type="button" id="rdMsgInv">Invia</button></div>`:""}</div>
    <div class="card rdsez"><h3 style="margin:0 0 6px">Documenti</h3>
      ${R.allegati.length?`<div class="att">${R.allegati.map(a=>`<div class="row"><span><a href="${urlAll(a.id)}" target="_blank" rel="noopener">${esc(a.nome)}</a> <span class="note">· ${dimF(a.dimensione)} · ${esc(a.caricatoDa)} ${esc(itDateTime(a.caricato))}${a.fase?" · "+esc((S.rd.stati[Object.keys(S.rd.stati).find(k=>k.slice(0,5)===a.fase)]||"")):""}</span></span>${!["annullata","rifiutata","chiusa"].includes(R.stato)&&(a.caricatoDa===S.user.username||isAdmin())?`<button class="btn small danger" type="button" data-rdadel="${a.id}">Elimina</button>`:""}</div>`).join("")}</div>`:`<p class="note">Nessun documento.</p>`}
      ${A.includes("messaggio")&&!["annullata","rifiutata","chiusa"].includes(R.stato)?`<div class="actions" style="justify-content:flex-start;margin-top:6px"><input type="file" id="rdFile" multiple data-libero="1"><button class="btn small" type="button" id="rdUp">Carica</button></div>`:""}</div>
   </div>
   <div class="card rdsez"><h3 style="margin:0 0 6px">Storico</h3><table class="simple"><tr><th>Quando</th><th>Chi</th><th>Cosa</th><th>Stato</th><th>Nota</th></tr>
    ${R.eventi.map(e=>`<tr><td class="note" style="white-space:nowrap">${esc(itDateTime(e.ts))}</td><td>${esc(e.utente)}</td><td>${esc(RDA_EV[e.azione]||e.azione)}</td><td class="note">${e.a?`${esc(S.rd.stati[e.da]||e.da)} → <b>${esc(S.rd.stati[e.a]||e.a)}</b>`:""}</td><td class="note" style="white-space:pre-wrap">${esc(e.nota)}</td></tr>`).join("")}</table></div>`;
}
/* confronto offerte: righe da acquistare × fornitori interpellati */
function rdaOfferteHtml(R,of){
  const righe=R.righe.filter(x=>x.qta-(x.qtaDisp||0)>0),F=R.fornitori;
  const prezzo=(x,fid)=>(x.offerte.find(o=>o.fornitoreId===fid)||{}).prezzo;
  const scelta=x=>(x.offerte.find(o=>o.scelta)||{}).fornitoreId||0;
  const totF=fid=>{let t=0,ok=true;righe.forEach(x=>{const p=prezzo(x,fid);if(p==null)ok=false;else t+=(x.qta-(x.qtaDisp||0))*p});return ok?t:null};
  const totS=righe.reduce((t,x)=>{const s=scelta(x);const p=s?prezzo(x,s):null;return p==null?t:t+(x.qta-(x.qtaDisp||0))*p},0);
  return `<div class="card rdsez"><div class="rowflex"><h3 style="margin:0">Offerte dei fornitori</h3>${of?`<span class="actions"><select id="rdAddF"><option value="">— aggiungi un fornitore al confronto —</option>${S.rd.fornitori.filter(f=>f.attivo&&!F.some(x=>x.fornitoreId===f.id)).map(f=>`<option value="${f.id}">${esc(f.nome)}</option>`).join("")}</select><button class="btn small" type="button" id="rdAddFBtn">Aggiungi</button><button class="btn" type="button" data-rdoff="1">Salva offerte</button></span>`:""}</div>
   <p class="note">Prezzi unitari IVA esclusa; scegli per ogni riga l'offerta da autorizzare. I prezzi già noti dall'anagrafica articoli vengono proposti quando aggiungi il fornitore.</p>
   ${F.length?`<div style="overflow:auto"><table class="simple rdoff"><tr><th>Riga</th><th class="num">Da acquistare</th>${F.map((f,j)=>`<th class="rdfcol"><b>${esc(f.nome)}</b>${of?` <button class="btn small danger" type="button" data-rdfdel="${j}" aria-label="Togli fornitore">✕</button>`:""}
      <div class="note">Consegna ${of?`<input type="date" data-rdfc="${j}" value="${esc(f.consegna)}">`:itDate(f.consegna)||"—"}</div>${of?`<input data-rdfn="${j}" value="${esc(f.note)}" placeholder="note / riferimento offerta">`:f.note?`<div class="note">${esc(f.note)}</div>`:""}</th>`).join("")}</tr>
    ${righe.map(x=>`<tr data-rid="${x.id}"><td>${esc(x.descrizione)}${x.articolo?` <span class="note">(${esc(x.articolo)})</span>`:""}</td><td class="num">${qf(x.qta-(x.qtaDisp||0))} ${esc(x.um)}</td>
      ${F.map(f=>{const p=prezzo(x,f.fornitoreId),cod=(x.codiciFornitore||{})[f.fornitoreId];return `<td class="${scelta(x)===f.fornitoreId?"rdsel":""}">${of?`<input data-rdp="${f.fornitoreId}" inputmode="decimal" value="${p!=null?esc(fmtIn(p)):""}" style="width:90px;text-align:right" aria-label="Prezzo unitario"> <label class="chk" style="display:inline-flex;flex-direction:row"><input type="radio" name="rds${x.id}" data-rds="${f.fornitoreId}" ${scelta(x)===f.fornitoreId?"checked":""}> scelta</label>`
        :`${p!=null?eur4(p):"—"}${scelta(x)===f.fornitoreId?" ✓":""}`}${cod&&cod.codice?`<div class="note">cod. ${esc(cod.codice)}</div>`:""}${p!=null?`<div class="note">${strEur((x.qta-(x.qtaDisp||0))*p)}</div>`:""}</td>`}).join("")}</tr>`).join("")}
    <tr class="tot"><td colspan="2"><b>Totale per fornitore</b></td>${F.map(f=>`<td class="num"><b>${totF(f.fornitoreId)!=null?strEur(totF(f.fornitoreId)):"incompleto"}</b></td>`).join("")}</tr></table></div>
    <p style="margin:8px 0 0"><b>Totale delle offerte scelte: ${strEur(totS)}</b></p>`:`<p class="note">Aggiungi i fornitori interpellati e i loro prezzi.</p>`}</div>`;
}
/* legge nel modello i campi modificabili visibili */
function rdaLeggi(){const R=S.rdaDett;if(!R)return;
  if($("rdOgg")){R.oggetto=$("rdOgg").value;R.cantiereId=+$("rdCantSel").value;R.dataEsecuzione=$("rdEsec").value;R.fornitorePropId=+$("rdFpSel").value;R.fornitoreProp=$("rdFpTxt")?$("rdFpTxt").value:"";R.descrizione=$("rdDesc").value;
    document.querySelectorAll("#rdRighe tr[data-ri]").forEach(tr=>{const x=R.righe[+tr.dataset.ri];tr.querySelectorAll("[data-rr]").forEach(el=>{x[el.dataset.rr]=el.dataset.rr==="articoloId"?+el.value:el.dataset.rr==="qta"?el.value:el.value})})}
  if($("rdPronto")&&!$("rdPronto").disabled){R.dataPronto=$("rdPronto").value;R.noteMagazzino=$("rdNoteMag").value;document.querySelectorAll("#rdRighe tr[data-ri]").forEach(tr=>{const i=tr.querySelector("[data-rd=qtaDisp]");if(i){const v=i.value.trim();R.righe[+tr.dataset.ri].qtaDisp=v===""?null:parseImp(v)}})}
  if(document.querySelector(".rdoff [data-rdp]")){R.fornitori.forEach((f,j)=>{const c=document.querySelector(`[data-rdfc="${j}"]`),n=document.querySelector(`[data-rdfn="${j}"]`);if(c)f.consegna=c.value;if(n)f.note=n.value});
    document.querySelectorAll(".rdoff tr[data-rid]").forEach(tr=>{const x=R.righe.find(r=>r.id===+tr.dataset.rid);const off=[];let sc=0;
      tr.querySelectorAll("[data-rdp]").forEach(i=>{const v=i.value.trim();if(v!=="")off.push({fornitoreId:+i.dataset.rdp,prezzo:parseImp(v),scelta:0})});
      const r=tr.querySelector("[data-rds]:checked");if(r)sc=+r.dataset.rds;off.forEach(o=>o.scelta=o.fornitoreId===sc?1:0);x.offerte=off})}
}
function rdaBodyOfferte(){const R=S.rdaDett,off=[],sc={};
  R.righe.forEach(x=>(x.offerte||[]).forEach(o=>{if(isNaN(o.prezzo))throw new Error("Prezzo non valido nella riga "+x.descrizione);off.push({rigaId:x.id,fornitoreId:o.fornitoreId,prezzo:o.prezzo});if(o.scelta)sc[x.id]=o.fornitoreId}));
  return {fornitori:R.fornitori.map(f=>({fornitoreId:f.fornitoreId,consegna:f.consegna,note:f.note})),offerte:off,scelte:sc}}
function rdaBodySalva(){const R=S.rdaDett;return {id:R.id,oggetto:R.oggetto,cantiereId:R.cantiereId,dataEsecuzione:R.dataEsecuzione,fornitorePropId:R.fornitorePropId,fornitoreProp:R.fornitoreProp,descrizione:R.descrizione,
  righe:R.righe.map(x=>({articoloId:x.articoloId||0,descrizione:x.descrizione,um:x.um,qta:String(x.qta).replace(",","."),note:x.note}))}}
function rdaChiediNota(az){
  return new Promise(res=>{let d=$("rdNotaDlg");if(!d){d=document.createElement("dialog");d.id="rdNotaDlg";d.className="dlg";document.body.appendChild(d)}
    const obb=!!RDA_NOTA[az];
    d.innerHTML=`<form method="dialog" style="min-width:420px;display:flex;flex-direction:column;gap:8px"><h2 style="margin:0">${esc(RDA_AZ[az])}</h2><label>${esc(RDA_NOTA[az]||RDA_NOTA_OPZ[az]||"Nota")}<textarea id="rdNotaTxt" rows="4" style="width:100%"></textarea></label>
      <div class="actions"><button class="btn" value="no" type="submit">Annulla</button><button class="btn primary" value="ok" type="submit">${esc(RDA_AZ[az])}</button></div></form>`;
    d.onclose=()=>{const v=$("rdNotaTxt").value.trim();if(d.returnValue!=="ok")return res(null);if(obb&&!v){toast("Scrivi la nota: è obbligatoria.");return res(null)}res(v)};
    d.returnValue="";d.showModal();setTimeout(()=>$("rdNotaTxt").focus(),50)})}
async function rdaEsegui(fn){try{const d=await fn();if(d&&d.rda){S.rdaDett=d.rda;S.rdaDirty=false;renderRdaDett()}return true}catch(err){toast(err.message,8000);return false}}
$("rdaBox").addEventListener("click",async e=>{
  const tr=e.target.closest("tr[data-rdid]");if(tr&&!S.rdaDett){rdaApriDett(+tr.dataset.rdid);return}
  const lk=e.target.closest("a[data-rdmd]");if(lk){e.preventDefault();S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={id:+lk.dataset.rdmd};showView("strdoc");return}
  const b=e.target.closest("button");if(!b)return;const R=S.rdaDett;
  if(b.id==="rdNuova"){S.rdaDett={id:0,numero:"nuova",oggetto:"",descrizione:"",dataEsecuzione:"",cantiereId:+(S.rdF?.cant||0),fornitorePropId:0,fornitoreProp:"",richiedente:S.user.nome||S.user.username,creato:"",
    stato:"bozza",parziale:0,dataPronto:"",ritiratoIl:"",noteMagazzino:"",righe:[{articoloId:0,descrizione:"",um:"",qta:"",note:""}],fornitori:[],eventi:[],messaggi:[],allegati:[],azioni:["salva","inserisci"],prezzi:false};renderRdaDett();scrollTo(0,0);return}
  if(b.id==="rdXls"){rdaXls();return}
  if(!R)return;
  if(b.id==="rdBack"){if(S.rdaDirty&&!(await ask("Ci sono modifiche non salvate: uscire comunque?","Esci")))return;S.rdaDett=null;history.replaceState(null,"","#rda");rdaApri();return}
  if(b.id==="rdRic"){rdaApriDett(R.id);return}
  if(b.id==="rdAddR"){rdaLeggi();R.righe.push({articoloId:0,descrizione:"",um:"",qta:"",note:""});renderRdaDett();return}
  if(b.dataset.rrdel!==undefined){rdaLeggi();R.righe.splice(+b.dataset.rrdel,1);if(!R.righe.length)R.righe.push({articoloId:0,descrizione:"",um:"",qta:"",note:""});renderRdaDett();return}
  if(b.dataset.rdsave){rdaLeggi();try{const r=await api("rda_salva",rdaBodySalva());toast("Bozza salvata");await rdaApriDett(r.id);S.rd=await api("rda_dati")}catch(err){toast(err.message,8000)}return}
  if(b.id==="rdTutto"){rdaLeggi();R.righe.forEach(x=>x.qtaDisp=x.qta);renderRdaDett();return}
  if(b.id==="rdGiac"){rdaLeggi();R.righe.forEach(x=>x.qtaDisp=x.giacenzaCentrale==null?0:Math.max(0,Math.min(x.qta,x.giacenzaCentrale)));renderRdaDett();toast("Proposta dalla giacenza del magazzino centrale: controlla e verifica");return}
  if(b.id==="rdGenOF"){S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={proposta:{tipo:"OF",rdaId:R.id}};showView("strdoc");return}
  if(b.dataset.rdmd){e.preventDefault();S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={id:+b.dataset.rdmd};showView("strdoc");return}
  if(b.id==="rdAddFBtn"){const fid=+$("rdAddF").value;if(!fid){toast("Scegli il fornitore");return}rdaLeggi();const f=S.rd.fornitori.find(x=>x.id===fid);R.fornitori.push({fornitoreId:fid,nome:f.nome,consegna:"",note:""});
    R.righe.forEach(x=>{const c=(x.codiciFornitore||{})[fid];if(c&&c.prezzo!=null&&!(x.offerte||[]).some(o=>o.fornitoreId===fid))(x.offerte=x.offerte||[]).push({fornitoreId:fid,prezzo:c.prezzo,scelta:0})});S.rdaDirty=true;renderRdaDett();return}
  if(b.dataset.rdfdel!==undefined){rdaLeggi();const f=R.fornitori.splice(+b.dataset.rdfdel,1)[0];R.righe.forEach(x=>x.offerte=(x.offerte||[]).filter(o=>o.fornitoreId!==f.fornitoreId));S.rdaDirty=true;renderRdaDett();return}
  if(b.dataset.rdoff){rdaLeggi();await rdaEsegui(()=>api("rda_offerte_salva",{id:R.id,...rdaBodyOfferte()}));toast("Offerte salvate");return}
  if(b.id==="rdMsgInv"){const t=$("rdMsg").value.trim();if(!t)return;b.disabled=true;await rdaEsegui(()=>api("rda_messaggio",{id:R.id,testo:t}));b.disabled=false;return}
  if(b.id==="rdUp"){const f=$("rdFile").files;if(!f.length){toast("Scegli i file");return}b.disabled=true;try{await caricaFile("rda",R.id,f);toast("Documenti caricati");await rdaApriDett(R.id)}catch(err){toast(err.message,7000)}b.disabled=false;return}
  if(b.dataset.rdadel){if(!(await ask("Eliminare il documento?","Elimina")))return;try{await api("allegato_elimina",{id:+b.dataset.rdadel});await rdaApriDett(R.id)}catch(err){toast(err.message,7000)}return}
  if(b.dataset.rdaz){const az=b.dataset.rdaz;rdaLeggi();
    // prima salva ciò che si sta compilando
    try{
      if(az==="inserisci"){const r=await api("rda_salva",rdaBodySalva());if(!R.id){R.id=r.id}}
      if(az==="verifica")await api("rda_magazzino_salva",{id:R.id,righe:R.righe.map(x=>({id:x.id,qtaDisp:x.qtaDisp})),dataPronto:R.dataPronto,noteMagazzino:R.noteMagazzino});
    }catch(err){toast(err.message,8000);return}
    const nota=await rdaChiediNota(az);if(nota===null){if(az==="inserisci"||az==="verifica")rdaApriDett(R.id);return}
    const body={id:R.id,azione:az,nota};
    if(az==="verifica")Object.assign(body,{righe:R.righe.map(x=>({id:x.id,qtaDisp:x.qtaDisp})),dataPronto:R.dataPronto,noteMagazzino:R.noteMagazzino});
    if(az==="invia_autorizzazione"&&document.querySelector(".rdoff [data-rdp]")){try{Object.assign(body,rdaBodyOfferte())}catch(err){toast(err.message);return}}
    if(await rdaEsegui(()=>api("rda_azione",body))){toast(`${RDA_AZ[az]}: fatto`);S.rd=await api("rda_dati").catch(()=>S.rd);notifAggiorna()}
  }
});
$("rdaBox").addEventListener("input",e=>{if(S.rdaDett&&e.target.closest(".card")&&e.target.id!=="rdMsg")S.rdaDirty=true});
$("rdaBox").addEventListener("change",async e=>{if(e.target.id==="rdPronto"||e.target.dataset.rd)S.rdaDirty=true});
/* magazzino: salva senza completare */
document.addEventListener("click",async e=>{const b=e.target.closest("#rdMagSalva");if(!b||!S.rdaDett)return;rdaLeggi();const R=S.rdaDett;
  await rdaEsegui(()=>api("rda_magazzino_salva",{id:R.id,righe:R.righe.map(x=>({id:x.id,qtaDisp:x.qtaDisp})),dataPronto:R.dataPronto,noteMagazzino:R.noteMagazzino}));toast("Salvato")});
function rdaXls(){
  if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const D=S.rd,aoa=[["Numero","Creata","Oggetto","Richiedente","Cantiere","Esecuzione","Stato","Inserita","Verificata","Presa in carico","Autorizzata","Pronto dal",...(D.prezzi?["Totale"]:[])]];
  const dt=(r,s)=>r.date[s]?itDate(String(r.date[s]).slice(0,10)):"";
  for(const r of D.rda)aoa.push([r.numero,itDate(String(r.creato).slice(0,10)),r.oggetto,r.richiedente,r.cantiere,itDate(r.dataEsecuzione),D.stati[r.stato]||r.stato,dt(r,"inserita"),dt(r,"disponibile")||dt(r,"da_acquistare"),dt(r,"presa_in_carico"),dt(r,"autorizzata"),itDate(r.dataPronto),...(D.prezzi?[r.totale]:[])]);
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"RdA");XLSX.writeFile(wb,`Richieste_acquisto_${oggiIso()}.xlsx`);
}

/* ---------- notifiche (campanella) ---------- */
let notifTimer=null;
async function notifAggiorna(){
  if(!S.user)return;
  try{const d=await api("notifiche");S.notif=d;$("ntBtn").hidden=false;$("ntNum").hidden=!d.nonLette;$("ntNum").textContent=d.nonLette>99?"99+":d.nonLette;if(!$("ntPanel").hidden)renderNotif()}catch(e){}
}
function avviaNotifiche(){notifAggiorna();clearInterval(notifTimer);notifTimer=setInterval(()=>{if(document.visibilityState==="visible")notifAggiorna()},60000)}
function renderNotif(){const d=S.notif||{notifiche:[]};
  $("ntPanel").innerHTML=`<div class="rowflex"><b>Notifiche</b>${d.nonLette?`<button class="btn small" type="button" id="ntTutte">Segna tutte come lette</button>`:""}</div>
   ${d.notifiche.map(n=>`<button type="button" class="ntitem ${n.letta?"":"nuova"}" data-ntid="${n.id}"><span>${esc(n.testo.split("\n")[0])}</span>${n.testo.includes("\n")?`<small>${esc(n.testo.split("\n").slice(1).join(" ").slice(0,140))}</small>`:""}<small>${esc(n.dove)} · ${esc(itDateTime(n.ts))}</small></button>`).join("")||`<p class="note">Nessuna notifica.</p>`}`}
$("ntBtn").onclick=e=>{e.stopPropagation();const p=$("ntPanel");p.hidden=!p.hidden;$("ntBtn").setAttribute("aria-expanded",String(!p.hidden));if(!p.hidden){renderNotif();notifAggiorna()}};
document.addEventListener("click",e=>{if(!e.target.closest(".ntwrap"))$("ntPanel").hidden=true});
$("ntPanel").addEventListener("click",async e=>{e.stopPropagation();const b=e.target.closest("button");if(!b)return;
  if(b.id==="ntTutte"){await api("notifiche_lette",{tutte:1}).catch(()=>{});notifAggiorna();return}
  const n=(S.notif.notifiche||[]).find(x=>x.id===+b.dataset.ntid);if(!n)return;
  await api("notifiche_lette",{ids:[n.id]}).catch(()=>{});$("ntPanel").hidden=true;
  if(!n.rdaId){notifAggiorna();return}
  if((S.dirty||S.kDirty||S.rdaDirty)&&!(await ask("Ci sono modifiche non salvate. Continuare?","Continua")))return;
  try{
    if(n.aziendaId&&n.aziendaId!==S.user.aziendaId){await api("azienda_scegli",{aziendaId:n.aziendaId})}
    if(n.divisioneId&&(n.divisioneId!==S.user.divisioneId||n.aziendaId!==S.user.aziendaId)){await api("divisione_scegli",{divisioneId:n.divisioneId});S.dirty=S.kDirty=false;location.hash="#rda/"+n.rdaId;location.reload();return}
    S.rdaApri=n.rdaId;S.rdaDett=null;showView("rda");notifAggiorna();
  }catch(err){toast(err.message,7000)}
});

/* ---------- aree (gruppi di visibilità) per azienda e divisione ---------- */
async function apriAccAree(){try{await accStruttura();accSelDiv($("acDivA"));await caricaAccAree()}catch(err){toast(err.message)}}
$("acDivA").addEventListener("change",()=>caricaAccAree());
async function caricaAccAree(){const id=+$("acDivA").value;if(!id){$("arBoxA").innerHTML=`<div class="empty">Nessuna divisione amministrabile.</div>`;return}
  try{const d=await api("acc_aree",undefined,"&divisione="+id);S.arA={divisioneId:id,aree:d.aree};renderAccAree()}catch(err){toast(err.message,7000)}}
function renderAccAree(){
  const A=S.arA,dv=S.accDiv.find(x=>x.id===A.divisioneId);
  $("arBoxA").innerHTML=`<div class="card" style="max-width:1000px"><h2 style="margin:0 0 4px">Aree · ${esc(dv?accDivLbl(dv):"")}</h2>
   <p class="note">Le aree (gruppi) limitano la visibilità: un utente a cui assegni un'area in questa divisione (Utenti e accessi) vede e lavora solo i cantieri di quell'area; chi non ha area vede tutto.
     Valgono solo per questa azienda e divisione. Un'area usata non si elimina: rendila non attiva e non verrà più proposta.</p>
   <table class="simple"><tr><th>Area</th><th class="num">Utenti</th><th class="num">Cantieri</th><th>Attiva</th><th></th></tr>
   ${A.aree.map(a=>`<tr data-arid="${a.id}"><td><input class="tbin" data-arn value="${esc(a.nome)}" maxlength="100" aria-label="Nome area"></td><td class="num">${a.utenti||""}</td><td class="num">${a.cantieri||""}</td>
     <td><input type="checkbox" data-ara ${a.attivo?"checked":""} aria-label="Attiva"></td><td style="text-align:right;white-space:nowrap"><button class="btn small" type="button" data-arsave="1">Salva</button> <button class="btn small danger" type="button" data-ardel="1" ${a.utenti||a.cantieri||a.altro?'disabled title="Area in uso: rendila non attiva"':""}>Elimina</button></td></tr>`).join("")}
   <tr data-arid="0"><td><input class="tbin" data-arn placeholder="Nuova area, es. Torino Nord" maxlength="100" aria-label="Nuova area"></td><td></td><td></td><td></td><td style="text-align:right"><button class="btn small primary" type="button" data-arsave="1">Aggiungi</button></td></tr></table></div>`;
}
$("arBoxA").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;const tr=b.closest("tr[data-arid]");if(!tr)return;const id=+tr.dataset.arid,A=S.arA;
  try{
    if(b.dataset.arsave){const nome=tr.querySelector("[data-arn]").value.trim();if(!nome){toast("Scrivi il nome dell'area");return}
      await api("acc_area_salva",{divisioneId:A.divisioneId,id,nome,attivo:id?(tr.querySelector("[data-ara]").checked?1:0):1});toast(id?"Area salvata":`Area "${nome}" creata`);caricaAccAree()}
    if(b.dataset.ardel){if(!(await ask("Eliminare l'area?","Elimina")))return;await api("acc_area_elimina",{divisioneId:A.divisioneId,id});toast("Area eliminata");caricaAccAree()}
  }catch(err){toast(err.message,7000)}});

/* ================= Calendario dell'ufficio personale (Strade): corsi, visite, eventi; avvisi; costi e RP ================= */
const CAL_H0=7,CAL_H1=20,CAL_PX=48;   // ore visibili e altezza di un'ora (px)
const calIso=d=>`${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,"0")}-${String(d.getDate()).padStart(2,"0")}`;
const calD=s=>{const [y,m,g]=s.split("-").map(Number);return new Date(y,m-1,g)};
const calAdd=(s,n)=>{const d=calD(s);d.setDate(d.getDate()+n);return calIso(d)};
const calLun=s=>{const d=calD(s),w=(d.getDay()+6)%7;d.setDate(d.getDate()-w);return calIso(d)};
const CAL_GG=["Lun","Mar","Mer","Gio","Ven","Sab","Dom"],MESI_IT=["gennaio","febbraio","marzo","aprile","maggio","giugno","luglio","agosto","settembre","ottobre","novembre","dicembre"];
const calMin=h=>{if(!h)return null;const [a,b]=h.split(":").map(Number);return a*60+b};
function calRange(){const C=S.cal,r=C.rif;
  if(C.vista==="giorno")return [r,r];
  if(C.vista==="settimana"){const l=calLun(r);return [l,calAdd(l,6)]}
  const p=r.slice(0,8)+"01",l=calLun(p),d=calD(p);d.setMonth(d.getMonth()+1);d.setDate(0);const u=calAdd(calLun(calIso(d)),6);return [l,u]}
async function calApri(){S.cal=S.cal||{vista:"settimana",rif:calIso(new Date())};const [dal,al]=calRange();
  try{S.cal.dati=await api("str_eventi_dati",undefined,`&dal=${dal}&al=${al}`)}catch(err){strErr(err);return}
  renderCal();if(S.cal.apri){const id=S.cal.apri;S.cal.apri=null;const e=S.cal.dati.eventi.find(x=>x.id===id);if(e)calEdita(e)}}
function calTitolo(){const C=S.cal,[a,b]=calRange();
  if(C.vista==="giorno"){const d=calD(C.rif);return `${["domenica","lunedì","martedì","mercoledì","giovedì","venerdì","sabato"][d.getDay()]} ${d.getDate()} ${MESI_IT[d.getMonth()]} ${d.getFullYear()}`}
  if(C.vista==="mese"){const d=calD(C.rif);return `${MESI_IT[d.getMonth()]} ${d.getFullYear()}`}
  const x=calD(a),y=calD(b);return `${x.getDate()} ${x.getMonth()!==y.getMonth()?MESI_IT[x.getMonth()]+" ":""}– ${y.getDate()} ${MESI_IT[y.getMonth()]} ${y.getFullYear()}`}
function calEvHtml(e,compatto){const n=e.partecipanti.length;
  return `<div class="calev st-${e.stato}" data-cev="${e.id}" title="${esc(`${e.oraInizio?e.oraInizio+(e.oraFine?"-"+e.oraFine:"")+" · ":""}${e.titolo}\n${e.luogo||""}${e.fornitore?" · "+e.fornitore:""}\n${n} partecipanti`)}">
    <b>${e.oraInizio?esc(e.oraInizio)+" ":""}${esc(e.titolo)}</b>${compatto?` <span>(${n})</span>`:`<span>${n} part.${e.luogo?" · "+esc(e.luogo):""}</span>`}</div>`}
function renderCal(){const C=S.cal,P=C.dati,M=P.modifica,[dal,al]=calRange(),oggi=P.oggi;
  const per={};P.eventi.forEach(e=>(per[e.data]=per[e.data]||[]).push(e));
  let corpo="";
  if(C.vista==="mese"){const mese=C.rif.slice(0,7);let h=`<div class="calm">${CAL_GG.map(g=>`<div class="calmh">${g}</div>`).join("")}`;
    for(let d=dal;d<=al;d=calAdd(d,1)){const L=per[d]||[];h+=`<div class="calmc ${d.slice(0,7)!==mese?"fuori":""} ${d===oggi?"oggi":""}" data-cday="${d}"><div class="calmn"><a href="#" data-cgo="${d}">${+d.slice(8)}</a></div>${L.slice(0,4).map(e=>calEvHtml(e,true)).join("")}${L.length>4?`<a href="#" class="note" data-cgo="${d}">+${L.length-4} altri</a>`:""}</div>`}
    corpo=h+"</div>"}
  else{const giorni=[];for(let d=dal;d<=al;d=calAdd(d,1))giorni.push(d);const H=(CAL_H1-CAL_H0)*CAL_PX;
    const col=d=>{const L=(per[d]||[]).filter(e=>e.oraInizio);const lane=[];const pos=L.map(e=>{const s=calMin(e.oraInizio),f=Math.max(s+30,calMin(e.oraFine)||s+60);let k=0;while(lane[k]!=null&&lane[k]>s)k++;lane[k]=f;return {e,s,f,k}});
      const nl=Math.max(1,lane.length);
      return pos.map(({e,s,f,k})=>{const top=Math.max(0,(s-CAL_H0*60)/60*CAL_PX),h=Math.max(20,(f-s)/60*CAL_PX);return `<div class="calpos" style="top:${top}px;height:${h}px;left:${k*100/nl}%;width:${100/nl}%">${calEvHtml(e)}</div>`}).join("")};
    corpo=`<div class="calw" style="grid-template-columns:52px repeat(${giorni.length},minmax(0,1fr))">
      <div class="calwh"></div>${giorni.map((d,i)=>`<div class="calwh ${d===oggi?"oggi":""}"><a href="#" data-cgo="${d}">${CAL_GG[(calD(d).getDay()+6)%7]} ${+d.slice(8)}/${+d.slice(5,7)}</a></div>`).join("")}
      <div class="calwa note">giornata</div>${giorni.map(d=>`<div class="calwa" data-cday="${d}">${(per[d]||[]).filter(e=>!e.oraInizio).map(e=>calEvHtml(e,true)).join("")}</div>`).join("")}
      <div class="calore" style="height:${H}px">${Array.from({length:CAL_H1-CAL_H0},(_,i)=>`<div style="height:${CAL_PX}px">${String(CAL_H0+i).padStart(2,"0")}:00</div>`).join("")}</div>
      ${giorni.map(d=>`<div class="calcol ${d===oggi?"oggi":""}" style="height:${H}px">${Array.from({length:(CAL_H1-CAL_H0)*2},(_,i)=>`<div class="calslot" data-cslot="${d}|${String(CAL_H0+Math.floor(i/2)).padStart(2,"0")}:${i%2?"30":"00"}"></div>`).join("")}${col(d)}</div>`).join("")}</div>`}
  const cfg=P.config;
  $("calBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex" style="flex-wrap:wrap;gap:8px"><h2 style="margin:0">Calendario personale</h2>
    <span class="actions" style="flex-wrap:wrap">${M?`<button class="btn primary" type="button" id="calNuovo">+ Nuovo evento</button>`:""}<button class="btn" type="button" data-cstampa="giorno">🖨 Stampa giorno</button><button class="btn" type="button" data-cstampa="settimana">🖨 Stampa settimana</button>${M?`<button class="btn" type="button" id="calCfg">⚙ Avvisi</button>`:""}</span></div>
    <div class="rowflex" style="margin:10px 0 6px;flex-wrap:wrap;gap:8px"><span class="actions"><button class="btn small" type="button" data-cnav="-1">‹</button><button class="btn small" type="button" data-cnav="0">Oggi</button><button class="btn small" type="button" data-cnav="1">›</button>
      <b style="font-size:16px;margin-left:8px">${esc(calTitolo())}</b></span>
      <span class="seg">${["giorno","settimana","mese"].map(v=>`<button type="button" class="btn small ${C.vista===v?"primary":""}" data-cvista="${v}">${v[0].toUpperCase()+v.slice(1)}</button>`).join("")}</span></div>
    ${M&&cfg&&cfg.canale==="nessuno"?`<p class="note" style="margin:0 0 6px">Avvisi ai dipendenti: per ora solo email. Per WhatsApp o SMS apri ⚙ Avvisi.</p>`:""}
    <p class="note" style="margin:0 0 6px">${M?"Clicca su un orario libero per creare l'evento in quell'ora, su un evento per aprirlo. ":""}<span class="calev st-programmato" style="display:inline-block;padding:0 6px">programmato</span> <span class="calev st-svolto" style="display:inline-block;padding:0 6px">svolto</span> <span class="calev st-annullato" style="display:inline-block;padding:0 6px">annullato</span></p>
    ${corpo}</div>`;
  if(C.vista!=="mese"){const el=document.querySelector(".calw");if(el&&!C.scrollato){C.scrollato=1}}
}
function calNuovo(data,ora){const P=S.cal.dati;if(!P.modifica)return;
  const fine=ora?(()=>{const m=calMin(ora)+60;return `${String(Math.floor(m/60)).padStart(2,"0")}:${String(m%60).padStart(2,"0")}`})():"";
  calEdita({id:0,titolo:"",tipoId:0,data,oraInizio:ora||"08:30",oraFine:ora?fine:"12:30",fornitoreId:0,luogo:"",occorrente:"",note:"",stato:"programmato",partecipanti:[]})}
function calEdita(e){S.cal.ed=clone(e);S.cal.sugg=null;renderEv();const d=$("evDlg");if(!d.open)d.showModal()}
function calTipo(id){return S.cal.dati.tipi.find(t=>t.id===id)}
function calAvvisiHtml(p){const A=p.avvisi||[];if(!A.length)return `<span class="note">—</span>`;
  const ult={};A.forEach(a=>{ult[a.canale]=a});
  return Object.values(ult).map(a=>`<span title="${esc(`${a.canale} · ${a.momento==="conferma"?"conferma":a.momento==="modifica"?"variazione":a.momento==="annullato"?"annullamento":"promemoria "+a.momento+" gg"} · ${itDateTime(a.inviato)}${a.dettaglio?"\n"+a.dettaglio:""}`)}" style="margin-right:6px">${a.canale==="email"?"✉":a.canale==="whatsapp"?"🟢":"💬"}${a.esito==="ok"?"✓":"⚠"}</span>`).join("")+`<span class="note">${A.filter(a=>a.esito==="ok").length} inviati</span>`}
function renderEv(){const C=S.cal,P=C.dati,E=C.ed,M=P.modifica,ro=!M||E.stato!=="programmato",dis=ro?"disabled":"";
  const tp=calTipo(E.tipoId),gruppi=[...new Set(P.tipi.map(t=>t.gruppo))];
  const dip=new Map(P.dipendenti.map(d=>[d.id,d]));
  const docTxt=p=>{if(!E.tipoId)return "";if(p.docData&&p.esito==="presente")return `fatto il ${itDate(p.docData)}${p.docScadenza?" · scad. "+itDate(p.docScadenza):""}`;
    if(!p.docId)return `<span class="note">collegato al salvataggio</span>`;return `${p.docScadenza?`scad. attuale ${itDate(p.docScadenza)}`:"da fare"}${p.docPrevista?` · prevista ${itDate(p.docPrevista)}`:""}`};
  const passato=E.id&&E.data<=P.oggi&&E.stato==="programmato";
  $("evDlg").innerHTML=`<div class="rowflex"><h2 style="margin:0">${E.id?(ro?"Evento":"Modifica evento"):"Nuovo evento"} ${E.stato!=="programmato"?`<span class="pill ${E.stato==="svolto"?"ok":"bad"}">${E.stato}</span>`:""}</h2><button class="btn small" type="button" id="evChiudi">Chiudi</button></div>
   <form id="evForm" class="frm" autocomplete="off" style="margin-top:8px">
    <label class="wide">Documento da fare / aggiornare<select id="evTipo" ${dis}><option value="">— nessuno (evento generico) —</option>${gruppi.map(g=>`<optgroup label="${esc(g)}">${P.tipi.filter(t=>t.gruppo===g&&(t.attivo||t.id===E.tipoId)).map(t=>`<option value="${t.id}" ${t.id===E.tipoId?"selected":""}>${esc(t.nome)}${t.sensibile?" 🔒":""}</option>`).join("")}</optgroup>`).join("")}</select>
      ${tp?`<small class="note">${tp.rinnovo==="aggiorna"?"Al corso svolto si aggiornano data e scadenza del documento del dipendente (le precedenti vanno nello storico).":"Al corso svolto il documento da fare prende la data del corso."} La data prevista di acquisizione è quella dell'evento.</small>`:""}</label>
    <label class="wide">Descrizione<input id="evTit" value="${esc(E.titolo)}" required maxlength="200" ${dis}></label>
    <label>Data<input type="date" id="evData" value="${esc(E.data)}" required ${dis}></label><label>Dalle<input type="time" id="evOi" value="${esc(E.oraInizio)}" step="900" ${dis}></label><label>Alle<input type="time" id="evOf" value="${esc(E.oraFine)}" step="900" ${dis}></label>
    <label>Fornitore<select id="evForn" ${dis}><option value="">—</option>${P.fornitori.filter(f=>f.attivo||f.id===E.fornitoreId).map(f=>`<option value="${f.id}" ${f.id===E.fornitoreId?"selected":""}>${esc(f.nome)}</option>`).join("")}</select></label>
    <label class="wide">Luogo<input id="evLuogo" value="${esc(E.luogo)}" maxlength="255" placeholder="indirizzo o sede" ${dis}></label>
    <label class="wide">DPI e attrezzatura occorrente <small class="note">(dal tipo di documento; si può adattare a questo evento)</small><textarea id="evOcc" rows="2" ${dis}>${esc(E.occorrente)}</textarea></label>
    <label class="wide">Note<textarea id="evNote" rows="2" ${dis}>${esc(E.note)}</textarea></label>
    <div class="wide"><div class="rowflex"><b>Partecipanti (${E.partecipanti.length})</b>${!ro?`<span class="actions">${E.tipoId?`<button class="btn small" type="button" id="evSugg">Suggeriti: scaduti e in scadenza</button>`:""}<select id="evAdd" style="max-width:280px"><option value="">+ aggiungi dipendente…</option>${P.dipendenti.filter(d=>d.inForza&&!E.partecipanti.some(p=>p.id===d.id)).map(d=>`<option value="${d.id}">${esc(d.nome)}${d.matricola?" ("+esc(d.matricola)+")":""}</option>`).join("")}</select></span>`:""}</div>
      ${C.sugg?`<div style="border:1px dashed var(--line);border-radius:8px;padding:6px 8px;margin:6px 0"><div class="rowflex"><span class="note">Dipendenti in forza con «${esc(tp?tp.nome:"")}» scaduto o in scadenza entro <input id="evSgg" value="${C.sugg.giorni}" inputmode="numeric" style="width:46px"> giorni <label class="chk" style="display:inline-flex;flex-direction:row"><input type="checkbox" id="evSman" ${C.sugg.mancanti?"checked":""}> anche chi non lo ha</label>, non già programmati</span><span class="actions"><button class="btn small" type="button" id="evSaggTutti">Aggiungi selezionati</button><button class="btn small" type="button" id="evSchiudi">✕</button></span></div>
        ${C.sugg.L.length?`<div class="flchk" style="max-height:180px;overflow:auto">${C.sugg.L.filter(x=>!E.partecipanti.some(p=>p.id===x.id)).map(x=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-evsg="${x.id}" checked> ${esc((dip.get(x.id)||{}).nome||x.id)} <span class="note">${x.stato}${x.scadenza?" "+itDate(x.scadenza):""}</span></label>`).join("")}</div>`:`<p class="note" style="margin:4px 0">Nessuno.</p>`}</div>`:""}
      <table class="simple" style="width:100%;margin-top:4px"><thead><tr><th>Dipendente</th><th>Contatti</th>${E.tipoId?"<th>Documento</th>":""}<th>Avvisi</th>${E.stato==="svolto"?"<th>Esito</th>":""}<th></th></tr></thead><tbody>
      ${E.partecipanti.map(p=>{const d=dip.get(p.id)||{};return `<tr><td>${esc(p.nome||d.nome||"")}</td><td class="note">${d.email?"✉":"<span title='manca email'>✉✕</span>"} ${d.tel?"📱":"<span title='manca telefono'>📱✕</span>"}</td>${E.tipoId?`<td class="note">${docTxt(p)}</td>`:""}<td>${calAvvisiHtml(p)}</td>${E.stato==="svolto"?`<td>${p.esito==="presente"?'<span class="pill ok">presente</span>':p.esito==="assente"?'<span class="pill bad">assente</span>':""}</td>`:""}
        <td style="text-align:right">${p.docId?`<a class="btn small" href="#strdip/${p.id}/${E.tipoId}" title="Apri il documento nella scheda del dipendente">Scheda</a>`:""}${!ro?` <button class="btn small" type="button" data-evdel="${p.id}" title="Togli">✕</button>`:""}</td></tr>`}).join("")||`<tr><td colspan="6" class="note">Nessun partecipante.</td></tr>`}</tbody></table>
      ${!ro?`<p class="note" style="margin:4px 0">Al salvataggio i nuovi partecipanti ricevono subito l'avviso (email${P.config&&P.config.canale!=="nessuno"?" e "+(P.config.canale==="whatsapp"?"WhatsApp":"SMS"):""}); poi i promemoria 7, 3 e 1 giorno prima. Se cambi data, ora o luogo tutti ricevono la variazione.</p>`:""}</div>
    ${passato&&M?`<div class="wide" style="border:2px solid var(--ok);border-radius:8px;padding:8px"><b>Esito del corso</b> <span class="note">spunta chi era presente: il suo documento prende la data del corso${tp&&tp.validitaMesi?` e la scadenza a ${tp.validitaMesi} mesi`:""}; per gli assenti si toglie la data prevista.</span>
      <div class="flchk">${E.partecipanti.map(p=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-evpres="${p.id}" checked> ${esc(p.nome)}</label>`).join("")}</div><button class="btn" type="button" id="evEsito" style="margin-top:6px">Registra corso svolto${E.tipoId?" e aggiorna i documenti":""}</button></div>`:""}
    <div class="actions wide">${E.id&&M&&E.stato!=="svolto"?`<button class="btn danger" type="button" id="evDel">Elimina</button>`:""}${E.id&&M&&E.stato==="programmato"?`<button class="btn danger" type="button" id="evAnn">Annulla evento</button><button class="btn" type="button" id="evRiavv" title="Reinvia la conferma a chi non l'ha ricevuta">Reinvia avvisi mancanti</button>`:""}
      ${E.id?`<a class="btn" href="api.php?a=str_eventi_stampa&dal=${E.data}&al=${E.data}" target="_blank" rel="noopener">🖨 Stampa</a>`:""}${!ro?`<button class="btn primary" type="submit">Salva${E.id?"":" e avvisa"}</button>`:""}</div>
    ${E.id?`<p class="note wide" style="margin:0">Ultima modifica ${esc(itDateTime(E.aggiornato))} ${esc(E.aggiornatoDa||"")}</p>`:""}
   </form>`}
function evLeggi(){const E=S.cal.ed;if(!$("evForm")||!$("evTit"))return;const v=id=>$(id)?$(id).value:"";
  Object.assign(E,{tipoId:+v("evTipo")||0,titolo:v("evTit"),data:v("evData"),oraInizio:v("evOi"),oraFine:v("evOf"),fornitoreId:+v("evForn")||0,luogo:v("evLuogo"),occorrente:v("evOcc"),note:v("evNote")})}
function evAvvisiMsg(a){if(!a)return "";const t=[];["conferma","modifica"].forEach(k=>{const n=a[k];if(!n||Array.isArray(n))return;if(n.email)t.push(`${n.email} email`);if(n.messaggi)t.push(`${n.messaggi} messaggi`);if(n.errori)t.push(`${n.errori} errori`);if(n.senzaEmail)t.push(`${n.senzaEmail} senza email`);if(n.senzaTelefono)t.push(`${n.senzaTelefono} senza telefono`)});return t.length?" Avvisi: "+t.join(", ")+".":""}
async function evRicarica(id){await calApri();const e=S.cal.dati.eventi.find(x=>x.id===id);if(e&&$("evDlg").open){S.cal.ed=clone(e);renderEv()}}
$("calBox").addEventListener("click",e=>{const b=e.target.closest("button,a,[data-cslot],[data-cday],[data-cev]");if(!b||!S.cal)return;const C=S.cal;
  if(b.dataset.cev){e.preventDefault();const ev=C.dati.eventi.find(x=>x.id===+b.dataset.cev);if(ev)calEdita(ev);return}
  if(b.dataset.cgo){e.preventDefault();C.rif=b.dataset.cgo;C.vista="giorno";calApri();return}
  if(b.dataset.cnav!==undefined){const n=+b.dataset.cnav;if(!n)C.rif=calIso(new Date());else if(C.vista==="giorno")C.rif=calAdd(C.rif,n);else if(C.vista==="settimana")C.rif=calAdd(C.rif,7*n);else{const d=calD(C.rif);d.setDate(1);d.setMonth(d.getMonth()+n);C.rif=calIso(d)}calApri();return}
  if(b.dataset.cvista){C.vista=b.dataset.cvista;calApri();return}
  if(b.dataset.cstampa){const [a,z]=b.dataset.cstampa==="giorno"?[C.rif,C.rif]:[calLun(C.rif),calAdd(calLun(C.rif),6)];window.open(`api.php?a=str_eventi_stampa&dal=${a}&al=${z}`,"_blank");return}
  if(b.id==="calNuovo"){calNuovo(C.vista==="giorno"?C.rif:C.rif<C.dati.oggi&&C.vista!=="mese"?C.dati.oggi:C.rif,"08:30");return}
  if(b.id==="calCfg"){calCfgApri();return}
  if(b.dataset.cslot){const [d,o]=b.dataset.cslot.split("|");calNuovo(d,o);return}
  if(b.dataset.cday&&e.target===b){calNuovo(b.dataset.cday,C.vista==="mese"?"08:30":"");return}});
$("evDlg").addEventListener("change",e=>{const C=S.cal;if(!C||!C.ed)return;
  if(e.target.id==="evTipo"){const prima=calTipo(C.ed.tipoId);evLeggi();const t=calTipo(C.ed.tipoId);
    if(!C.ed.titolo.trim()||(prima&&C.ed.titolo===prima.nome))C.ed.titolo=t?t.nome:"";if(!C.ed.occorrente.trim()||(prima&&C.ed.occorrente===prima.occorrente))C.ed.occorrente=t?t.occorrente||"":"";C.sugg=null;renderEv();return}
  if(e.target.id==="evAdd"&&e.target.value){evLeggi();const d=C.dati.dipendenti.find(x=>x.id===+e.target.value);if(d)C.ed.partecipanti.push({id:d.id,nome:d.nome,matricola:d.matricola,esito:"",docId:0,avvisi:[]});renderEv();return}
  if(e.target.id==="evSgg"||e.target.id==="evSman"){evSuggerisci(+$("evSgg").value||60,$("evSman").checked)}});
async function evSuggerisci(giorni=60,mancanti=false){const C=S.cal;evLeggi();try{const r=await api("str_eventi_scadenze",undefined,`&tipo=${C.ed.tipoId}&giorni=${giorni}${mancanti?"&mancanti=1":""}`);C.sugg={giorni,mancanti,L:r.dipendenti};renderEv()}catch(err){strErr(err)}}
$("evDlg").addEventListener("click",async e=>{const b=e.target.closest("button,a");if(!b||!S.cal)return;const C=S.cal,E=C.ed;
  if(b.id==="evChiudi"){$("evDlg").close();C.ed=null;return}
  if(b.getAttribute("href")&&b.getAttribute("href").startsWith("#strdip")){$("evDlg").close();return}
  if(b.dataset.evdel){evLeggi();E.partecipanti=E.partecipanti.filter(p=>p.id!==+b.dataset.evdel);renderEv();return}
  if(b.id==="evSugg"){evSuggerisci();return}
  if(b.id==="evSchiudi"){evLeggi();C.sugg=null;renderEv();return}
  if(b.id==="evSaggTutti"){evLeggi();document.querySelectorAll("[data-evsg]:checked").forEach(x=>{const d=C.dati.dipendenti.find(y=>y.id===+x.dataset.evsg);if(d&&!E.partecipanti.some(p=>p.id===d.id))E.partecipanti.push({id:d.id,nome:d.nome,matricola:d.matricola,esito:"",docId:0,avvisi:[]})});C.sugg=null;renderEv();return}
  try{
    if(b.id==="evDel"){if(!(await ask("Eliminare l'evento? I documenti «da fare» creati dall'evento e mai compilati vengono tolti.","Elimina")))return;await api("str_evento_elimina",{id:E.id});$("evDlg").close();toast("Evento eliminato");calApri();return}
    if(b.id==="evAnn"){if(!(await ask(`Annullare l'evento?${E.data>=C.dati.oggi?" I partecipanti ricevono l'avviso di annullamento.":""}`,"Annulla evento")))return;const r=await api("str_evento_annulla",{id:E.id});toast("Evento annullato"+evAvvisiMsg({conferma:r.avvisi}),7000);evRicarica(E.id);return}
    if(b.id==="evRiavv"){const r=await api("str_evento_riavvisa",{id:E.id});toast("Fatto."+(evAvvisiMsg({conferma:r.avvisi})||" Nessun avviso mancante."),7000);evRicarica(E.id);return}
    if(b.id==="evEsito"){const pres=[...document.querySelectorAll("[data-evpres]:checked")].map(x=>+x.dataset.evpres);if(!(await ask(`Registrare il corso come svolto con ${pres.length} presenti su ${E.partecipanti.length}?${E.tipoId?" I documenti dei presenti prendono la data del corso.":""}`,"Registra")))return;
      const r=await api("str_evento_esito",{id:E.id,presenti:pres});toast(`Corso registrato: ${r.presenti} presenti, ${r.assenti} assenti, ${r.documenti} documenti aggiornati. Carica gli attestati nella scheda dei dipendenti.`,8000);evRicarica(E.id);return}
  }catch(err){strErr(err)}});
$("evDlg").addEventListener("submit",async e=>{if(e.target.id!=="evForm")return;e.preventDefault();const C=S.cal;evLeggi();const E=C.ed;
  try{const r=await api("str_evento_salva",{...E,partecipanti:E.partecipanti.map(p=>p.id)});toast("Evento salvato."+evAvvisiMsg(r.avvisi),8000);C.rif=E.data;await evRicarica(r.id)}catch(err){strErr(err)}});
/* impostazioni degli avvisi: canale dei messaggi, telefono da avvisare, email dell'amministrazione */
function calCfgApri(){const c=S.cal.dati.config;$("evDlg").innerHTML=`<div class="rowflex"><h2 style="margin:0">Avvisi ai dipendenti</h2><button class="btn small" type="button" id="evChiudi">Chiudi</button></div>
  <form id="cfgForm" class="frm" autocomplete="off" style="margin-top:8px">
   <p class="note wide" style="margin:0">Gli avvisi partono al salvataggio dell'evento e 7, 3 e 1 giorno prima, per email e con il canale scelto qui, con i dati (email e telefono) dell'anagrafica del dipendente.</p>
   <label class="chk wide" style="flex-direction:row"><input type="checkbox" id="cfMail" ${c.emailAttiva?"checked":""}> invia anche l'email</label>
   <label class="wide">Messaggio sul telefono<select id="cfCan" data-nosearch="1"><option value="nessuno">Nessuno (solo email)</option><option value="whatsapp" ${c.canale==="whatsapp"?"selected":""}>WhatsApp (API Cloud di Meta: circa 2-3 centesimi a messaggio)</option><option value="sms" ${c.canale==="sms"?"selected":""}>SMS (smshosting.it: circa 6-8 centesimi a messaggio)</option></select></label>
   <label>Numero da avvisare se non si può partecipare<input id="cfTel" value="${esc(c.telefonoAvvisi)}"></label>
   <label class="wide">Email dell'amministrazione (richieste di pagamento; più indirizzi separati da virgola)<input id="cfAmm" value="${esc(c.emailAmministrazione)}" placeholder="amministrazione@…"></label>
   <fieldset class="wide" id="cfWa" style="border:1px solid var(--line);border-radius:8px" ${c.canale!=="whatsapp"?"hidden":""}><legend>WhatsApp</legend><div class="frm" style="padding:0">
     <label>Token di accesso permanente<input id="cfWaTok" type="password" placeholder="${c.waToken?"••••••• impostato (lascia vuoto per non cambiarlo)":"incolla il token"}"></label><label>ID del numero di telefono<input id="cfWaPid" value="${esc(c.waPhoneId)}"></label>
     <label>Nome del modello approvato<input id="cfWaTpl" value="${esc(c.waTemplate)}"></label><label>Lingua del modello<input id="cfWaLin" value="${esc(c.waLingua)}"></label><label>Versione API<input id="cfWaVer" value="${esc(c.waVersione)}"></label>
     <p class="note wide" style="margin:0">Da creare in Meta Business (WhatsApp Manager → Modelli), categoria <b>Utilità</b>, lingua italiano, con 7 variabili in questo ordine:<br><code>{{1}} - {{2}}, sei inserito in: {{3}}. Quando: {{4}}. Dove: {{5}}. DPI e attrezzatura da portare: {{6}}. Se non puoi partecipare avvisa subito il {{7}}.</code><br>(1 = tipo di avviso, 2 = nome, 3 = evento, 4 = data e ora, 5 = luogo e fornitore, 6 = occorrente, 7 = numero da avvisare)</p></div></fieldset>
   <fieldset class="wide" id="cfSms" style="border:1px solid var(--line);border-radius:8px" ${c.canale!=="sms"?"hidden":""}><legend>SMS (smshosting.it)</legend><div class="frm" style="padding:0">
     <label>AUTH_KEY<input id="cfSk" value="${esc(c.smsKey)}"></label><label>AUTH_SECRET<input id="cfSs" type="password" placeholder="${c.smsSecret?"••••••• impostato":"incolla il secret"}"></label><label>Mittente (max 11 caratteri)<input id="cfSm" value="${esc(c.smsMittente)}" maxlength="11"></label></div></fieldset>
   <div class="actions wide"><button class="btn primary" type="submit">Salva impostazioni</button></div>
   <fieldset class="wide" style="border:1px solid var(--line);border-radius:8px"><legend>Prova</legend><div class="frm" style="padding:0"><label>Cellulare<input id="cfPt" placeholder="es. 340…"></label><label>Email<input id="cfPe" type="email"></label><div class="actions" style="align-self:end"><button class="btn" type="button" id="cfProva">Invia prova</button></div><p class="note wide" id="cfPres" style="margin:0"></p></div></fieldset>
  </form>`;const d=$("evDlg");if(!d.open)d.showModal()}
$("evDlg").addEventListener("change",e=>{if(e.target.id==="cfCan"){$("cfWa").hidden=e.target.value!=="whatsapp";$("cfSms").hidden=e.target.value!=="sms"}});
$("evDlg").addEventListener("submit",async e=>{if(e.target.id!=="cfgForm")return;e.preventDefault();e.stopImmediatePropagation();const v=id=>$(id)?$(id).value:"";
  try{const r=await api("str_avvisi_config_salva",{canale:v("cfCan"),emailAttiva:$("cfMail").checked,telefonoAvvisi:v("cfTel"),emailAmministrazione:v("cfAmm"),waToken:v("cfWaTok"),waPhoneId:v("cfWaPid"),waTemplate:v("cfWaTpl"),waLingua:v("cfWaLin"),waVersione:v("cfWaVer"),smsKey:v("cfSk"),smsSecret:v("cfSs"),smsMittente:v("cfSm")});
    S.cal.dati.config=r.config;toast("Impostazioni salvate");calCfgApri();renderCal()}catch(err){strErr(err)}},true);
$("evDlg").addEventListener("click",async e=>{if(e.target.id!=="cfProva")return;try{const r=await api("str_avvisi_prova",{telefono:$("cfPt").value,email:$("cfPe").value});
  $("cfPres").textContent=Object.entries(r.esito).map(([k,x])=>`${k}: ${x[0]} ${x[1]}`).join(" · ")+" — Testo: "+r.testo}catch(err){strErr(err)}});

/* ---------- corsi e pagamenti: totale da pagare, richiesta all'amministrazione, pagato, RP ---------- */
async function coPApri(){S.cp=S.cp||{anno:new Date().getFullYear(),f:{forn:"",stato:"",svolti:false,q:""},sel:new Set(),aperti:new Set(),ck:{},listini:{}};
  try{S.cp.dati=await api("str_corsi",undefined,`&anno=${S.cp.anno}`)}catch(err){strErr(err);return}renderCoP()}
function coPFiltrati(){const {dati,f}=S.cp,q=f.q.trim().toLowerCase();return dati.eventi.filter(e=>(!f.forn||String(e.fornitoreId)===f.forn)&&(!f.svolti||e.stato==="svolto")&&
  (!f.stato||(f.stato==="pagato"?e.pagamento==="pagato":f.stato==="richiesto"?e.pagamento!=="pagato"&&e.pagRichiesto:e.pagamento!=="pagato"&&!e.pagRichiesto))&&(!q||(e.titolo+" "+e.tipoNome+" "+e.fornitore).toLowerCase().includes(q)))}
function renderCoP(){const C=S.cp,P=C.dati,L=coPFiltrati(),M=P.modifica,PG=P.pagamenti;
  const forn=[...new Map(P.eventi.filter(e=>e.fornitoreId).map(e=>[e.fornitoreId,e.fornitore])).entries()].sort((a,b)=>a[1].localeCompare(b[1]));
  const sel=L.filter(e=>C.sel.has(e.id)),tot=a=>a.reduce((s,e)=>s+(e.importo||0),0);
  const anni=[...new Set([new Date().getFullYear(),...P.anni,C.anno])].sort((a,b)=>b-a);
  $("cpBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Corsi e pagamenti</h2><span class="note">documenti da fare/aggiornare, fornitori, totale da pagare e stato</span></div>
   <div class="frm" style="display:flex;flex-wrap:wrap;gap:10px;margin:10px 0;align-items:end;padding:0">
    <label>Anno<select id="cpAnno" data-nosearch="1">${anni.map(a=>`<option ${a===C.anno?"selected":""}>${a}</option>`).join("")}</select></label>
    <label>Fornitore<select id="cpForn"><option value="">tutti</option>${forn.map(([id,n])=>`<option value="${id}" ${String(id)===C.f.forn?"selected":""}>${esc(n)}</option>`).join("")}</select></label>
    <label>Stato<select id="cpStato" data-nosearch="1"><option value="">tutti</option><option value="dapagare" ${C.f.stato==="dapagare"?"selected":""}>da pagare (non richiesti)</option><option value="richiesto" ${C.f.stato==="richiesto"?"selected":""}>pagamento richiesto</option><option value="pagato" ${C.f.stato==="pagato"?"selected":""}>pagati</option></select></label>
    <label class="chk" style="flex-direction:row"><input type="checkbox" id="cpSvolti" ${C.f.svolti?"checked":""}> solo svolti</label>
    <label>Cerca<input id="cpQ" value="${esc(C.f.q)}" placeholder="corso, documento, fornitore"></label></div>
   <div class="rowflex" style="flex-wrap:wrap;gap:8px;margin-bottom:6px"><span class="note">${sel.length?`<b>${sel.length} selezionati · ${eur(tot(sel))}</b>`:"Seleziona le righe per chiedere il pagamento, segnarle pagate o preparare l'RP."}</span>
    <span class="actions" style="flex-wrap:wrap">${M?`<button class="btn" type="button" id="cpRich" ${sel.length?"":"disabled"} title="Email a ${esc(P.emailAmministrazione||"(email non impostata)")}">✉ Chiedi pagamento all'amministrazione</button>`:""}
     ${PG?`<input type="date" id="cpData" value="${new Date().toISOString().slice(0,10)}" title="Data di pagamento" style="width:150px"><button class="btn" type="button" id="cpPag" ${sel.length?"":"disabled"}>✓ Segna pagati</button><button class="btn" type="button" id="cpNonPag" ${sel.length?"":"disabled"}>Rimetti da pagare</button>`:""}
     ${M||PG?`<button class="btn" type="button" id="cpRp" ${sel.length?"":"disabled"}>Genera RP (prefatturazione)</button>`:""}</span></div>
   <div style="overflow:auto"><table class="list"><thead><tr><th><input type="checkbox" id="cpTutti" ${L.length&&L.every(e=>C.sel.has(e.id))?"checked":""}></th><th>Data corso</th><th>Documento da fare / aggiornare</th><th>Fornitore</th><th class="num">Partecipanti</th><th>Corso</th><th class="num">Totale da pagare</th><th>Stato</th><th>RP</th></tr></thead><tbody>
   ${L.map(e=>{const blocc=e.pagamento==="pagato"||e.rpId;return `<tr><td><input type="checkbox" data-cpsel="${e.id}" ${C.sel.has(e.id)?"checked":""}></td><td style="white-space:nowrap">${itDate(e.data)}</td>
     <td><a href="#" data-cpev="${e.id}"><b>${esc(e.tipoNome||"—")}</b></a><br><span class="note">${esc(e.titolo)}</span></td><td>${esc(e.fornitore||"—")}</td><td class="num">${e.nPresenti}${e.stato==="svolto"&&e.nPresenti!==e.partecipanti.length?` / ${e.partecipanti.length}`:""}</td>
     <td>${e.stato==="svolto"?'<span class="pill ok">svolto</span>':'<span class="pill rule">programmato</span>'}</td>
     <td class="num" style="white-space:nowrap">${M&&!blocc&&!e.costi.length?`<input class="tbin" data-cpimp="${e.id}" inputmode="decimal" value="${e.importo!=null?esc(String(e.importo).replace(".",",")):""}" placeholder="0,00" style="width:100px;text-align:right">`:eur(e.importo)}
       <br><a href="#" class="note" data-cktog="${e.id}">${C.aperti.has(e.id)?"▾":"▸"} ${e.costi.length?`${e.costi.length} voci`:(M&&!blocc?"voci dal listino":"")}</a></td>
     <td style="white-space:nowrap">${e.pagamento==="pagato"?`<span class="pill ok">pagato</span> <span class="note">${itDate(e.pagatoIl)}</span>`:`<span class="pill bad">da pagare</span>${e.pagRichiesto?`<br><span class="note">richiesto ${esc(itDateTime(e.pagRichiesto))}</span>`:""}`}</td>
     <td>${e.rpId?`<a href="api.php?a=str_rp_stampa&id=${e.rpId}" target="_blank" rel="noopener">${esc(e.rpNumero)}</a>`:""}</td></tr>${C.aperti.has(e.id)?coPCostiHtml(e,M&&!blocc):""}`}).join("")||`<tr><td colspan="9" class="note">Nessun corso.</td></tr>`}
   </tbody><tfoot><tr><th colspan="6" style="text-align:right">Totale (${L.length} righe) · da pagare ${eur(tot(L.filter(e=>e.pagamento!=="pagato")))}</th><th class="num">${eur(tot(L))}</th><th colspan="2"></th></tr></tfoot></table></div>
   <h3 style="margin:16px 0 6px">RP di prefatturazione ${C.anno}</h3>
   ${P.rp.length?`<table class="list"><thead><tr><th>Numero</th><th>Data</th><th>Fornitore</th><th class="num">Righe</th><th class="num">Totale</th><th>Preparato da</th><th></th></tr></thead><tbody>${P.rp.map(r=>`<tr><td><b>${esc(r.numero)}</b></td><td>${itDate(r.data)}</td><td>${esc(r.fornitore)}</td><td class="num">${r.n}</td><td class="num">${eur(r.totale)}</td><td>${esc(r.creatoDa)}</td>
     <td style="text-align:right"><a class="btn small" href="api.php?a=str_rp_stampa&id=${r.id}" target="_blank" rel="noopener">🖨 Apri</a>${M||PG?` <button class="btn small danger" type="button" data-cprpdel="${r.id}">Elimina</button>`:""}</td></tr>`).join("")}</tbody></table>`:`<p class="note">Nessun RP.</p>`}</div>`}
$("cpBox").addEventListener("change",async e=>{const C=S.cp,t=e.target;if(!C)return;
  if(t.id==="cpAnno"){C.anno=+t.value;C.sel.clear();coPApri();return}
  if(t.id==="cpForn"||t.id==="cpStato"||t.id==="cpSvolti"){C.f.forn=$("cpForn").value;C.f.stato=$("cpStato").value;C.f.svolti=$("cpSvolti").checked;renderCoP();return}
  if(t.id==="cpTutti"){coPFiltrati().forEach(x=>t.checked?C.sel.add(x.id):C.sel.delete(x.id));renderCoP();return}
  if(t.dataset.cpsel){t.checked?C.sel.add(+t.dataset.cpsel):C.sel.delete(+t.dataset.cpsel);renderCoP();return}
  if(t.dataset.cpimp){const id=+t.dataset.cpimp,v=t.value.trim()===""?null:parseImp(t.value);if(v!==null&&(isNaN(v)||v<0)){toast("Importo non valido");return}
    try{await api("str_corso_importo",{id,importo:v});const x=C.dati.eventi.find(y=>y.id===id);if(x)x.importo=v;renderCoP();toast("Totale salvato")}catch(err){strErr(err)}}});
$("cpBox").addEventListener("input",e=>{if(e.target.id==="cpQ"){S.cp.f.q=e.target.value;clearTimeout(S.cp.qt);S.cp.qt=setTimeout(()=>{renderCoP();const q=$("cpQ");q.focus();q.setSelectionRange(q.value.length,q.value.length)},300)}});
$("cpBox").addEventListener("click",async e=>{const b=e.target.closest("button,a");if(!b||!S.cp)return;const C=S.cp,ids=coPFiltrati().filter(x=>C.sel.has(x.id)).map(x=>x.id);
  if(b.dataset.cpev){e.preventDefault();const ev=C.dati.eventi.find(x=>x.id===+b.dataset.cpev);S.cal={vista:"settimana",rif:ev.data,apri:ev.id};showView("strcalendario");return}
  try{
    if(b.id==="cpRich"){if(!(await ask(`Inviare all'amministrazione (${C.dati.emailAmministrazione||"email non impostata"}) la richiesta di pagamento di ${ids.length} corsi?`,"Invia")))return;const r=await api("str_corsi_richiedi_pagamento",{ids});toast(`Richiesta inviata a ${r.a}`,6000);coPApri();return}
    if(b.id==="cpPag"||b.id==="cpNonPag"){const pag=b.id==="cpPag";if(!(await ask(`${pag?"Segnare come pagati":"Rimettere da pagare"} ${ids.length} corsi?`,pag?"Pagati":"Conferma")))return;await api("str_corsi_pagato",{ids,pagato:pag,data:$("cpData").value});toast("Fatto");C.sel.clear();coPApri();return}
    if(b.id==="cpRp"){if(!(await ask(`Preparare l'RP di prefatturazione con ${ids.length} righe (stesso fornitore)?`,"Genera RP")))return;const r=await api("str_rp_genera",{ids});C.sel.clear();window.open(`api.php?a=str_rp_stampa&id=${r.id}`,"_blank");coPApri();return}
    if(b.dataset.cprpdel){if(!(await ask("Eliminare l'RP? Le righe tornano disponibili.","Elimina")))return;await api("str_rp_elimina",{id:+b.dataset.cprpdel});coPApri();return}
  }catch(err){strErr(err)}});

/* righe di costo sotto il corso: voci dal listino del fornitore o righe libere, totale sulla riga del corso */
function coPCostiHtml(e,m){const C=S.cp,R=C.ck[e.id]||(C.ck[e.id]=clone(e.costi)),L=(e.fornitoreId&&C.listini[e.fornitoreId])||null;
  if(e.fornitoreId&&!L&&!C.listini["c"+e.fornitoreId]){C.listini["c"+e.fornitoreId]=1;api("str_forn_listino",undefined,`&fornitore=${e.fornitoreId}`).then(r=>{C.listini[e.fornitoreId]=r.voci;renderCoP()}).catch(strErr)}
  const tot=R.reduce((a,r)=>a+Math.round((+r.quantita||0)*(+r.prezzo||0)*100)/100,0),mod=JSON.stringify(R)!==JSON.stringify(e.costi);
  return `<tr class="cksub"><td></td><td colspan="8" style="background:var(--bg);padding:6px 10px">
   <table class="simple" style="width:100%"><thead><tr><th>Voce</th><th>U.M.</th><th class="num">Quantità</th><th class="num">Prezzo</th><th class="num">Importo</th><th></th></tr></thead><tbody>
   ${R.map((r,i)=>`<tr><td>${m?`<input class="tbin" data-ckf="descrizione" data-ckr="${e.id}|${i}" value="${esc(r.descrizione)}" style="width:100%">`:esc(r.descrizione)}${r.voceId?' <span class="note">(listino)</span>':""}</td>
     <td>${m?`<input class="tbin" data-ckf="um" data-ckr="${e.id}|${i}" value="${esc(r.um)}" style="width:60px">`:esc(r.um)}</td>
     <td class="num">${m?`<input class="tbin" data-ckf="quantita" data-ckr="${e.id}|${i}" value="${esc(String(r.quantita).replace(".",","))}" inputmode="decimal" style="width:70px;text-align:right">`:fmtQ(r.quantita)}</td>
     <td class="num">${m?`<input class="tbin" data-ckf="prezzo" data-ckr="${e.id}|${i}" value="${esc(String(r.prezzo).replace(".",","))}" inputmode="decimal" style="width:90px;text-align:right">`:eur(r.prezzo)}</td>
     <td class="num">${eur(Math.round((+r.quantita||0)*(+r.prezzo||0)*100)/100)}</td><td>${m?`<button class="btn small" type="button" data-ckdel="${e.id}|${i}">✕</button>`:""}</td></tr>`).join("")||`<tr><td colspan="6" class="note">Nessuna voce: il totale è quello scritto sulla riga.</td></tr>`}
   </tbody><tfoot><tr><th colspan="4" style="text-align:right">Totale voci</th><th class="num">${eur(tot)}</th><th></th></tr></tfoot></table>
   ${m?`<div class="actions" style="margin-top:6px;flex-wrap:wrap">${e.fornitoreId?`<select data-cklist="${e.id}" data-nosearch="1" style="max-width:340px"><option value="">+ voce dal listino di ${esc(e.fornitore)}…</option>${(L||[]).filter(v=>v.attivo).map(v=>`<option value="${v.id}">${esc((v.codice?v.codice+" · ":"")+v.descrizione)} · ${eur(v.prezzo)}/${esc(v.um)}</option>`).join("")}</select>
      <button class="btn small" type="button" data-cklistino="${e.fornitoreId}">Listino del fornitore</button>`:`<span class="note">Indica il fornitore nell'evento per usare il suo listino.</span>`}
      <button class="btn small" type="button" data-ckadd="${e.id}">+ riga libera</button><button class="btn small ${mod?"primary":""}" type="button" data-cksave="${e.id}" ${mod?"":"disabled"}>Salva voci e totale</button></div>`:""}</td></tr>`}
function coPCkLeggi(){document.querySelectorAll("[data-ckr]").forEach(x=>{const [id,i]=x.dataset.ckr.split("|"),r=(S.cp.ck[id]||[])[+i];if(!r)return;const f=x.dataset.ckf;r[f]=f==="quantita"||f==="prezzo"?(x.value.trim()===""?0:parseImp(x.value)):x.value})}
$("cpBox").addEventListener("click",async e=>{const b=e.target.closest("[data-cktog],[data-ckdel],[data-ckadd],[data-cksave],[data-cklistino]");if(!b||!S.cp)return;e.preventDefault();e.stopPropagation();const C=S.cp;
  if(b.dataset.cktog){const id=+b.dataset.cktog;C.aperti.has(id)?C.aperti.delete(id):C.aperti.add(id);renderCoP();return}
  coPCkLeggi();
  if(b.dataset.ckdel){const [id,i]=b.dataset.ckdel.split("|");C.ck[id].splice(+i,1);renderCoP();return}
  if(b.dataset.ckadd){const ev=C.dati.eventi.find(x=>x.id===+b.dataset.ckadd);C.ck[ev.id].push({voceId:0,descrizione:"",um:"cad",quantita:ev.nPresenti||1,prezzo:0});renderCoP();return}
  if(b.dataset.cksave){const id=+b.dataset.cksave;try{const r=await api("str_evento_costi_salva",{id,righe:C.ck[id]});const ev=C.dati.eventi.find(x=>x.id===id);ev.costi=clone(C.ck[id]);if(r.importo!=null)ev.importo=r.importo;toast("Voci salvate: totale "+eur(ev.importo));renderCoP()}catch(err){strErr(err)}return}
  if(b.dataset.cklistino){flApri(+b.dataset.cklistino)}},true);
$("cpBox").addEventListener("change",e=>{const t=e.target;if(!S.cp)return;
  if(t.dataset.cklist&&t.value){coPCkLeggi();const ev=S.cp.dati.eventi.find(x=>x.id===+t.dataset.cklist),v=(S.cp.listini[ev.fornitoreId]||[]).find(x=>x.id===+t.value);if(v)S.cp.ck[ev.id].push({voceId:v.id,descrizione:(v.codice?v.codice+" · ":"")+v.descrizione,um:v.um,quantita:v.um==="cad"||v.um==="pers"?(ev.nPresenti||1):1,prezzo:v.prezzo});renderCoP();e.stopPropagation();return}
  if(t.dataset.ckr){coPCkLeggi();renderCoP();e.stopPropagation()}},true);
/* listino del fornitore: voci dei corsi con prezzo */
async function flApri(fid){let r;try{r=await api("str_forn_listino",undefined,`&fornitore=${fid}`)}catch(err){strErr(err);return}S.fl={fid,voci:r.voci,nome:(S.cp.dati.eventi.find(x=>x.fornitoreId===fid)||{}).fornitore||""};flRender();const d=$("flDlg");if(!d.open)d.showModal()}
function flRender(){const F=S.fl;$("flDlg").innerHTML=`<div class="rowflex"><h2 style="margin:0">Listino di ${esc(F.nome)}</h2><button class="btn small" type="button" id="flChiudi">Chiudi</button></div>
  <p class="note">Voci dei corsi del fornitore (es. corso antincendio a persona). Nelle righe di costo dei corsi si scelgono da qui; la quantità proposta è il numero di partecipanti per le voci a persona («pers» o «cad»).</p>
  <table class="simple" style="width:100%"><thead><tr><th>Codice</th><th>Descrizione</th><th>U.M.</th><th class="num">Prezzo €</th><th>Attiva</th><th></th></tr></thead><tbody>
  ${F.voci.map((v,i)=>`<tr><td><input class="tbin" data-flf="codice" data-fli="${i}" value="${esc(v.codice)}" style="width:90px"></td><td><input class="tbin" data-flf="descrizione" data-fli="${i}" value="${esc(v.descrizione)}" style="width:100%"></td>
    <td><input class="tbin" data-flf="um" data-fli="${i}" value="${esc(v.um)}" style="width:60px"></td><td class="num"><input class="tbin" data-flf="prezzo" data-fli="${i}" value="${esc(String(v.prezzo).replace(".",","))}" inputmode="decimal" style="width:90px;text-align:right"></td>
    <td><input type="checkbox" data-flf="attivo" data-fli="${i}" ${v.attivo?"checked":""}></td><td><button class="btn small" type="button" data-fldel="${i}">✕</button></td></tr>`).join("")}</tbody></table>
  <div class="actions" style="margin-top:8px"><button class="btn" type="button" id="flAdd">+ Voce</button><button class="btn primary" type="button" id="flSalva">Salva listino</button></div>`}
function flLeggi(){document.querySelectorAll("[data-fli]").forEach(x=>{const v=S.fl.voci[+x.dataset.fli],f=x.dataset.flf;v[f]=f==="attivo"?(x.checked?1:0):f==="prezzo"?parseImp(x.value):x.value})}
$("flDlg").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b||!S.fl)return;
  if(b.id==="flChiudi"){$("flDlg").close();return}
  flLeggi();
  if(b.id==="flAdd"){S.fl.voci.push({id:0,codice:"",descrizione:"",um:"pers",prezzo:0,attivo:1});flRender();return}
  if(b.dataset.fldel){S.fl.voci.splice(+b.dataset.fldel,1);flRender();return}
  if(b.id==="flSalva"){try{await api("str_forn_listino_salva",{fornitoreId:S.fl.fid,voci:S.fl.voci});toast("Listino salvato");$("flDlg").close();delete S.cp.listini[S.fl.fid];delete S.cp.listini["c"+S.fl.fid];renderCoP()}catch(err){strErr(err)}}});

/* ================= Selezione e assunzioni (Personale) e Richieste al personale (Operativo) ================= */
const HR_COL={inviata:"#e8eef9",presa_in_carico:"#fff1cc",programmato:"#ffe7c2",colloquio_fatto:"#e6f2ff",proposta:"#efe8f7",chiusa:"#dff1e6",annullata:"#eee",
  bozza:"#eee",da_autorizzare:"#fff1cc",autorizzata:"#e6f2ff",accettata:"#dff1e6",rifiutata:"#fde3e1",firmata:"#cdebd7",da_valutare:"#e8eef9",idoneo:"#dff1e6",non_idoneo:"#fde3e1",assunto:"#cdebd7",ritirato:"#eee"};
const hrPill=(gr,k)=>`<span class="pill" style="background:${HR_COL[k]||"#eee"};color:#123">${esc((S.hr.dati.stati[gr]||{})[k]||k)}</span>`;
const hrDt=s=>s?itDateTime(s):"";
async function hrApri(modo){S.hr=S.hr&&S.hr.modo===modo?S.hr:{modo,tab:modo==="operativo"?"richieste":"richieste",f:{stato:"aperte",q:""},aperta:null,nuova:null,lettera:null};
  try{S.hr.dati=await api("hr_dati")}catch(err){strErr(err);return}
  if(S.hr.apriLettera){const id=S.hr.apriLettera;S.hr.apriLettera=null;return hrLettera(id)}
  hrRender()}
function hrBox(){return $(S.hr.modo==="operativo"?"hrOpBox":"hrBox")}
function hrRender(){const H=S.hr,P=H.dati,G=P.permessi,op=H.modo==="operativo";
  if(H.lettera)return hrRenderLettera();
  const daAut=P.lettere.filter(l=>l.stato==="da_autorizzare").length;
  const tabs=op?[]:[["richieste",`Richieste (${P.richieste.filter(r=>!["chiusa","annullata"].includes(r.stato)).length})`],...(G.vedeLettere?[["proposte","Proposte"],["assunzioni","Assunzioni"]]:[]),...(G.autorizza?[["autorizza",`Da autorizzare (${daAut})`]]:[]),...(G.gestisci?[["cv","Cerca nei CV"]]:[])];
  let corpo="";
  if(H.tab==="richieste")corpo=hrRichiesteHtml();
  else if(H.tab==="cv")corpo=hrCvHtml();
  else corpo=hrLettereHtml(H.tab==="proposte"?"proposta":H.tab==="assunzioni"?"assunzione":null);
  hrBox().innerHTML=`<div class="card" style="max-width:none"><div class="rowflex" style="flex-wrap:wrap;gap:8px"><h2 style="margin:0">${op?"Richieste all'ufficio personale":"Selezione e assunzioni"}</h2>
    <span class="actions" style="flex-wrap:wrap">${G.richiedi?`<button class="btn primary" type="button" data-hrnew="cv">+ Valutazione di un CV</button><button class="btn" type="button" data-hrnew="ricerca">+ Ricerca e selezione</button>`:""}
    ${!op&&G.gestisci?`<button class="btn" type="button" id="hrPropDir">+ Proposta a un dipendente</button><button class="btn" type="button" id="hrCfg">⚙ Impostazioni</button>`:""}${!op&&G.autorizza?`<button class="btn" type="button" id="hrFirma">✍ La mia firma</button>`:""}</span></div>
    ${tabs.length?`<div class="seg" style="margin:10px 0">${tabs.map(([k,v])=>`<button type="button" class="btn small ${H.tab===k?"primary":""}" data-hrtab="${k}">${v}</button>`).join("")}</div>`:""}
    ${H.nuova?hrNuovaHtml():""}${H.cfg?hrCfgHtml():""}${H.propDir?hrPropDirHtml():""}
    ${corpo}</div>`;
  allCaricaTutti(hrBox())}
function hrFiltriHtml(stati){const f=S.hr.f;return `<div class="frm" style="display:flex;flex-wrap:wrap;gap:10px;align-items:end;padding:0;margin:6px 0"><label>Stato<select id="hrFst" data-nosearch="1"><option value="aperte">in corso</option><option value="" ${f.stato===""?"selected":""}>tutti</option>${Object.entries(stati).map(([k,v])=>`<option value="${k}" ${f.stato===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
  <label>Cerca<input id="hrFq" value="${esc(f.q)}" placeholder="nome, ruolo, area, utente"></label></div>`}
const HR_CHIUSI=["chiusa","annullata","rifiutata","firmata"];
function hrRichiesteHtml(){const H=S.hr,P=H.dati,f=H.f,q=f.q.trim().toLowerCase();
  const L=P.richieste.filter(r=>(f.stato==="aperte"?!HR_CHIUSI.includes(r.stato):!f.stato||r.stato===f.stato)&&(!q||[r.ruolo,r.area,r.richiedente,r.note,...r.candidati.map(c=>c.dipendente.nome)].join(" ").toLowerCase().includes(q)));
  return hrFiltriHtml(P.stati.richiesta)+`<div style="overflow:auto"><table class="list"><thead><tr><th>N.</th><th>Tipo</th><th>Ruolo / candidati</th><th>Area</th><th>Richiesta da</th><th>Stato</th><th>Ultimo aggiornamento</th></tr></thead><tbody>
   ${L.map(r=>`<tr class="click" data-hrric="${r.id}" style="${H.aperta===r.id?"background:var(--accent-soft)":""}"><td><b>${r.id}</b></td><td>${r.tipo==="cv"?"Valutazione CV":"Ricerca"}${r.origine==="personale"?' <span class="note">(personale)</span>':""}</td>
     <td>${r.ruolo?`<b>${esc(r.ruolo)}</b>${r.tipo==="ricerca"&&r.posti>1?` · ${r.posti} posti`:""}<br>`:""}<span class="note">${r.candidati.map(c=>esc(c.dipendente.nome)).join(", ")||"nessun candidato"}</span></td>
     <td>${esc(r.area||"—")}</td><td>${esc(r.richiedente)}<br><span class="note">${hrDt(r.richiestoIl)}</span></td>
     <td>${hrPill("richiesta",r.stato)}${r.dataColloquio&&["programmato"].includes(r.stato)?`<br><span class="note">colloquio ${hrDt(r.dataColloquio)}</span>`:""}</td><td class="note">${hrDt(r.aggiornato)} ${esc(r.aggiornatoDa)}</td></tr>
     ${H.aperta===r.id?`<tr><td colspan="7" style="padding:0">${hrRichiestaDett(r)}</td></tr>`:""}`).join("")||`<tr><td colspan="7" class="note">Nessuna richiesta.</td></tr>`}</tbody></table></div>`}
function hrStoricoHtml(L,gr){return L&&L.length?`<details style="margin-top:6px"><summary class="note" style="cursor:pointer">Storico (${L.length})</summary><table class="simple">${L.slice().reverse().map(s=>`<tr><td class="note" style="white-space:nowrap">${hrDt(s.quando)}</td><td>${hrPill(gr,s.stato)}</td><td>${esc(s.nota)}</td><td class="note">${esc(s.utente)}</td></tr>`).join("")}</table></details>`:""}
function hrRichiestaDett(r){const H=S.hr,P=H.dati,G=P.permessi,gest=G.gestisci&&H.modo!=="operativo",mia=r.richiestoDa===P.utente.username;
  const lett=c=>P.lettere.filter(l=>l.candidatoId===c.id);
  return `<div style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0">
   <div class="rowflex"><b>${r.tipo==="cv"?"Valutazione di un CV":"Ricerca e selezione"} n. ${r.id}</b><button class="btn small" type="button" data-hrric="${r.id}">Chiudi</button></div>
   ${r.descrizione?`<p style="margin:6px 0"><b>Descrizione del ruolo:</b> ${esc(r.descrizione)}</p>`:""}${r.note?`<p style="margin:6px 0"><b>Note:</b> ${esc(r.note)}</p>`:""}
   <p class="note" style="margin:4px 0">Richiesta da ${esc(r.richiedente)} il ${hrDt(r.richiestoIl)}${r.assegnatoA?` · in carico a ${esc(r.assegnatoA)}`:""}${r.dataColloquio?` · colloquio ${hrDt(r.dataColloquio)}`:""}</p>
   ${gest?`<div class="actions" style="flex-wrap:wrap;margin:6px 0">${["presa_in_carico","colloquio_fatto","proposta","chiusa","annullata"].map(k=>`<button class="btn small ${r.stato===k?"primary":""}" type="button" data-hrst="${r.id}|${k}">${esc(P.stati.richiesta[k])}</button>`).join("")}
     <input type="datetime-local" id="hrDc${r.id}" value="${esc((r.dataColloquio||"").replace(" ","T").slice(0,16))}" style="width:200px"><button class="btn small" type="button" data-hrst="${r.id}|programmato">Programma colloquio</button>
     <input id="hrNota${r.id}" placeholder="nota (facoltativa)" style="width:220px"></div>`:mia&&r.stato==="inviata"?`<div class="actions"><button class="btn small danger" type="button" data-hrst="${r.id}|annullata">Annulla la richiesta</button></div>`:""}
   <b style="font-size:13px">Candidati</b>
   <table class="simple" style="width:100%"><thead><tr><th>Candidato</th><th>Contatti</th><th>Stato</th><th>Colloquio</th><th>CV</th><th>Lettere</th><th></th></tr></thead><tbody>
   ${r.candidati.map(c=>`<tr><td><a href="#strdip/${c.dipendente.id}" target="_blank" rel="noopener"><b>${esc(c.dipendente.nome)}</b></a> ${c.dipendente.stato==="potenziale"?'<span class="pill warn">potenziale</span>':""}${c.note?`<br><span class="note">${esc(c.note)}</span>`:""}</td>
     <td class="note">${esc(c.dipendente.telefono)}<br>${esc(c.dipendente.email)}</td>
     <td>${gest?`<select data-hrcst="${c.id}" data-nosearch="1">${Object.entries(P.stati.candidato).map(([k,v])=>`<option value="${k}" ${c.stato===k?"selected":""}>${esc(v)}</option>`).join("")}</select>`:hrPill("candidato",c.stato)}</td>
     <td>${gest?`<input type="datetime-local" data-hrcdc="${c.id}" value="${esc((c.dataColloquio||"").replace(" ","T").slice(0,16))}">`:hrDt(c.dataColloquio)}</td>
     <td>${c.cvDoc?`<a class="btn small" href="#strdip/${c.dipendente.id}" target="_blank" rel="noopener" title="Apri la scheda con il CV">CV</a>`:""}</td>
     <td>${lett(c).map(l=>`<a href="#" data-hrlet="${l.id}">${esc(l.numero)}</a> ${hrPill("lettera",l.stato)}`).join("<br>")}</td>
     <td style="text-align:right;white-space:nowrap">${gest?`<button class="btn small" type="button" data-hrprop="${c.id}">Crea proposta</button> <button class="btn small" type="button" data-hrctogli="${c.id}">✕</button>`:""}</td></tr>
     ${c.cvDoc&&(gest||mia)?`<tr><td colspan="7" style="padding:2px 8px">${allBoxHtml("str_dipdoc",c.cvDoc,"File del CV di "+c.dipendente.nome)}</td></tr>`:""}
     ${H.propCand===c.id?`<tr><td colspan="7">${hrPropFormHtml("c"+c.id)}</td></tr>`:""}`).join("")||`<tr><td colspan="7" class="note">Nessun candidato.</td></tr>`}</tbody></table>
   ${gest?`<details style="margin-top:6px" ${H.addCand===r.id?"open":""}><summary style="cursor:pointer"><b>+ Aggiungi candidato</b></summary><div class="frm" style="padding:6px 0">
     <label class="wide">Dipendente esistente (potenziali, in forza, cessati)<select id="hrAcDip${r.id}"><option value="">— oppure inserisci un nuovo candidato qui sotto —</option>${P.dipendenti.filter(d=>!r.candidati.some(c=>c.dipendente.id===d.id)).map(d=>`<option value="${d.id}">${esc(d.nome)}${d.stato!=="in_forza"?" ("+d.stato+")":""}</option>`).join("")}</select></label>
     <label>Cognome<input id="hrAcCog${r.id}"></label><label>Nome<input id="hrAcNom${r.id}"></label><label>Telefono<input id="hrAcTel${r.id}"></label><label>Email<input id="hrAcMail${r.id}" type="email"></label>
     <label class="wide">Tag del CV (esperienze, abilità)<input id="hrAcTag${r.id}" placeholder="es. escavatore, patente C"></label><label class="wide">File del CV<input type="file" id="hrAcFile${r.id}" multiple></label>
     <div class="actions wide"><button class="btn primary" type="button" data-hracadd="${r.id}">Aggiungi</button></div></div></details>`:""}
   ${hrStoricoHtml(r.storico,"richiesta")}</div>`}
function hrNuovaHtml(){const H=S.hr,P=H.dati,n=H.nuova,cv=n.tipo==="cv";
  return `<form id="hrNuovaForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:8px 0" autocomplete="off">
   <div class="wide rowflex"><b>${cv?"Nuova richiesta di valutazione di un CV":"Nuova richiesta di ricerca e selezione"}</b><button class="btn small" type="button" id="hrNuovaChiudi">Chiudi</button></div>
   ${cv?`<label>Cognome del candidato<input id="hnCog" required></label><label>Nome<input id="hnNom"></label><label>Telefono<input id="hnTel"></label><label>Email<input id="hnMail" type="email"></label>
     <label class="wide">Ruolo per cui valutarlo<input id="hnRuolo" placeholder="es. operaio manutenzione stradale"></label>
     <label class="wide">Tag (esperienze, abilità) <small class="note">facoltativi</small><input id="hnTag" placeholder="es. escavatore, patente C"></label>
     <label class="wide">File del CV<input type="file" id="hnFile" multiple required></label>`
    :`<label class="wide">Ruolo ricercato<input id="hnRuolo" required></label><label>Numero di persone<input id="hnPosti" inputmode="numeric" value="1"></label>
     <label class="wide">Descrizione del ruolo<textarea id="hnDesc" rows="3" placeholder="attività, requisiti, patenti e abilitazioni, periodo…"></textarea></label>`}
   <label>Area<select id="hnArea"><option value="">—</option>${P.aree.map(a=>`<option value="${a.id}" ${a.id===P.utente.areaId?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label>
   <label class="wide">Note<textarea id="hnNote" rows="2"></textarea></label>
   <div class="actions wide"><button class="btn primary" type="submit">Invia la richiesta all'ufficio personale</button></div></form>`}
function hrLettereHtml(gen){const H=S.hr,P=H.dati,f=H.f,q=f.q.trim().toLowerCase();
  const L=P.lettere.filter(l=>(gen?l.genere===gen:l.stato==="da_autorizzare")&&(gen?(f.stato==="aperte"?!HR_CHIUSI.includes(l.stato):!f.stato||l.stato===f.stato):true)&&(!q||[l.dipendente.nome,l.ccnl,l.numero,l.creatoDa,l.autorizzataDa].join(" ").toLowerCase().includes(q)));
  return (gen?hrFiltriHtml(P.stati.lettera):`<p class="note">Proposte e lettere di assunzione in attesa della tua autorizzazione: aprile, controlla il testo e autorizza (la tua firma viene stampata sulla lettera).</p>`)+`<div style="overflow:auto"><table class="list"><thead><tr><th>N.</th><th>Candidato</th><th>CCNL</th><th>Stato</th><th>Creata</th><th>Autorizzata</th><th>Inviata</th><th>Esito</th></tr></thead><tbody>
   ${L.map(l=>`<tr class="click" data-hrlet="${l.id}"><td><b>${esc(l.numero)}</b>${l.genere==="assunzione"?"":""}</td><td>${esc(l.dipendente.nome)} ${l.dipendente.stato==="potenziale"?'<span class="pill warn">potenziale</span>':""}</td><td>${esc(l.ccnl)}</td><td>${hrPill("lettera",l.stato)}</td>
     <td class="note">${hrDt(l.creato)}<br>${esc(l.creatoDa)}</td><td class="note">${l.autorizzataIl?hrDt(l.autorizzataIl)+"<br>"+esc(l.autorizzataDa):""}</td><td class="note">${l.inviataIl?hrDt(l.inviataIl)+"<br>"+esc(l.inviataA):""}</td><td class="note">${l.esitoIl?hrDt(l.esitoIl):""}</td></tr>`).join("")||`<tr><td colspan="8" class="note">Nessuna.</td></tr>`}</tbody></table></div>`}
function hrCvHtml(){const H=S.hr,R=H.cvRis;return `<div class="frm" style="display:flex;gap:10px;align-items:end;padding:0;margin:6px 0"><label style="flex:1">Cerca nei CV e nei documenti con tag (esperienze, abilità, nome)<input id="hrCvQ" value="${esc(H.cvQ||"")}" placeholder="es. escavatore patente C"></label><button class="btn" type="button" id="hrCvVai">Cerca</button></div>
  ${R?`<table class="list"><thead><tr><th>Persona</th><th>Documento</th><th>Tag</th><th>Data</th><th></th></tr></thead><tbody>${R.map(x=>`<tr><td><b>${esc(x.dipendente.nome)}</b> ${x.dipendente.stato!=="in_forza"?`<span class="pill warn">${esc(x.dipendente.stato)}</span>`:""}</td><td>${esc(x.tipo)}${x.descrizione?`<br><span class="note">${esc(x.descrizione)}</span>`:""}</td>
    <td>${x.tag.split(",").filter(t=>t.trim()).map(t=>`<span class="pill tip">${esc(t.trim())}</span>`).join("")}</td><td>${itDate(x.data)}</td><td><a class="btn small" href="#strdip/${x.dipendente.id}/${x.tipoId}" target="_blank" rel="noopener">Scheda${x.nAllegati?" 📎"+x.nAllegati:""}</a></td></tr>`).join("")||`<tr><td colspan="5" class="note">Nessun risultato.</td></tr>`}</tbody></table>`:`<p class="note">I tag si scrivono nei documenti CV (e negli altri tipi con il campo «Tag») della scheda del dipendente o del candidato.</p>`}`}
function hrPropFormHtml(k){const P=S.hr.dati,F=S.hr.pf||{};const cc=P.ccnl.find(c=>c.id===F.ccnl);const mod=P.modelli.filter(m=>m.genere==="proposta"&&m.attivo&&(!m.ccnl.length||m.ccnl.includes(F.ccnl)));
  return `<div class="frm" style="border:1px dashed var(--accent);border-radius:8px;padding:8px" data-pfk="${k}"><label>CCNL<select id="pfCcnl" data-nosearch="1"><option value="">— scegli —</option>${P.ccnl.filter(c=>c.attivo).map(c=>`<option value="${c.id}" ${c.id===F.ccnl?"selected":""}>${esc(c.nome)}</option>`).join("")}</select></label>
   <label>Livello e qualifica<select id="pfLiv" data-nosearch="1"><option value="">—</option>${(cc?cc.livelli:[]).map(l=>`<option value="${l.id}">${esc(l.nome)}</option>`).join("")}</select></label>
   <label>Modello<select id="pfMod" data-nosearch="1">${mod.map(m=>`<option value="${m.id}">${esc(m.nome)}</option>`).join("")||`<option value="">nessun modello per questo CCNL</option>`}</select></label>
   <div class="actions" style="align-self:end"><button class="btn primary" type="button" data-pfcrea="${k}">Crea la proposta</button><button class="btn" type="button" data-pfann="1">Annulla</button></div></div>`}
function hrPropDirHtml(){const P=S.hr.dati;return `<div style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:8px 0"><div class="rowflex"><b>Proposta di assunzione a un dipendente (senza richiesta)</b><button class="btn small" type="button" id="hrPropDirChiudi">Chiudi</button></div>
  <label class="frm" style="padding:6px 0">Dipendente o candidato<select id="pfDip"><option value="">— scegli —</option>${P.dipendenti.map(d=>`<option value="${d.id}" ${d.id===S.hr.pfDip?"selected":""}>${esc(d.nome)}${d.stato!=="in_forza"?" ("+d.stato+")":""}</option>`).join("")}</select></label>${hrPropFormHtml("d")}</div>`}
function hrCfgHtml(){const c=S.hr.dati.config;return `<form id="hrCfgForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:8px 0" autocomplete="off"><div class="wide rowflex"><b>Impostazioni della selezione</b><button class="btn small" type="button" id="hrCfgChiudi">Chiudi</button></div>
  <label>Ragione sociale breve {{azienda}}<input id="hcAz" value="${esc(c.aziendaNome)}"></label><label>Legale rappresentante {{rappresentante}}<input id="hcRap" value="${esc(c.rappresentante)}"></label><label>Luogo della firma {{luogo}}<input id="hcLuogo" value="${esc(c.luogo)}"></label>
  <label class="wide">Dati del datore di lavoro {{azienda_dati}}<textarea id="hcDati" rows="3">${esc(c.aziendaDati)}</textarea></label>
  <label class="wide">Email dell'ufficio personale (avviso di nuove richieste)<input id="hcMp" value="${esc(c.emailPersonale)}"></label><label class="wide">Email di chi autorizza (avviso di lettere da autorizzare)<input id="hcMa" value="${esc(c.emailAutorizzazioni)}"></label>
  <label>Validità della proposta (giorni)<input id="hcVal" inputmode="numeric" value="${c.validitaGiorni}"></label><div class="actions wide"><button class="btn primary" type="submit">Salva</button></div></form>`}
/* ---- eventi della lista ---- */
async function hrRicarica(){try{S.hr.dati=await api("hr_dati")}catch(err){strErr(err);return}hrRender()}
function hrClick(e){const b=e.target.closest("button,a,tr[data-hrric],tr[data-hrlet]");if(!b||!S.hr)return;const H=S.hr,P=H.dati,ds=b.dataset;
  if(b.tagName==="A"&&b.getAttribute("href")&&!b.getAttribute("href").startsWith("#strdip")&&!ds.hrlet)return;
  if(b.tagName==="A"&&b.getAttribute("href")&&b.getAttribute("href").startsWith("#strdip"))return;
  (async()=>{try{
  if(ds.hrtab){H.tab=ds.hrtab;H.f.stato="aperte";hrRender();return}
  if(ds.hrnew){H.nuova={tipo:ds.hrnew};hrRender();return}
  if(b.id==="hrNuovaChiudi"){H.nuova=null;hrRender();return}
  if(b.id==="hrCfg"){H.cfg=!H.cfg;hrRender();return}if(b.id==="hrCfgChiudi"){H.cfg=false;hrRender();return}
  if(b.id==="hrPropDir"){H.propDir=true;H.pf={};hrRender();return}if(b.id==="hrPropDirChiudi"){H.propDir=false;hrRender();return}
  if(b.id==="hrFirma"){hrFirmaApri();return}
  if(ds.hrric&&!e.target.closest("input,select,textarea,.allbox")){e.preventDefault();H.aperta=H.aperta===+ds.hrric?null:+ds.hrric;H.propCand=null;hrRender();return}
  if(ds.hrlet){e.preventDefault();hrLettera(+ds.hrlet);return}
  if(ds.hrst){const [id,st]=ds.hrst.split("|");const nota=$("hrNota"+id)?$("hrNota"+id).value:"";const dc=$("hrDc"+id)?$("hrDc"+id).value:"";
    if(st==="annullata"&&!(await ask("Annullare la richiesta?","Annulla richiesta")))return;await api("hr_richiesta_stato",{id:+id,stato:st,nota,dataColloquio:dc});toast("Stato aggiornato");hrRicarica();return}
  if(ds.hrprop){H.propCand=H.propCand===+ds.hrprop?null:+ds.hrprop;H.pf={};hrRender();return}
  if(ds.pfann){H.propCand=null;H.propDir=false;hrRender();return}
  if(ds.pfcrea){const k=ds.pfcrea,body={genere:"proposta",ccnlId:+$("pfCcnl").value||0,livelloId:+$("pfLiv").value||0,modelloId:+$("pfMod").value||0};
    if(k==="d"){body.dipendenteId=+$("pfDip").value||0;if(!body.dipendenteId){toast("Scegli il dipendente");return}}else body.candidatoId=+k.slice(1);
    if(!body.ccnlId){toast("Scegli il CCNL");return}const r=await api("hr_lettera_nuova",body);toast("Proposta creata: completa i dati");H.propCand=null;H.propDir=false;await hrRicarica();hrLettera(r.id);return}
  if(ds.hrctogli){if(!(await ask("Togliere il candidato dalla richiesta? (resta tra i potenziali)","Togli")))return;await api("hr_candidato_togli",{id:+ds.hrctogli});hrRicarica();return}
  if(ds.hracadd){const r=+ds.hracadd,v=id=>$(id+r)?$(id+r).value:"";const dip=+v("hrAcDip")||0,files=$("hrAcFile"+r).files;
    if(!dip&&!v("hrAcCog").trim()){toast("Scegli un dipendente o scrivi il cognome del nuovo candidato");return}
    const x=await api("hr_candidato_salva",{richiestaId:r,dipendenteId:dip,candidato:{cognome:v("hrAcCog"),nome:v("hrAcNom"),telefono:v("hrAcTel"),email:v("hrAcMail")},conCv:files.length?1:0,tag:v("hrAcTag")});
    if(files.length&&x.docId)await caricaFile("str_dipdoc",x.docId,files);toast("Candidato aggiunto");H.addCand=null;hrRicarica();return}
  if(b.id==="hrCvVai"){H.cvQ=$("hrCvQ").value;const r=await api("hr_cv_cerca",undefined,`&q=${encodeURIComponent(H.cvQ)}`);H.cvRis=r.risultati;hrRender();return}
  }catch(err){strErr(err)}})()}
function hrChange(e){const t=e.target;if(!S.hr)return;const H=S.hr;
  if(t.id==="hrFst"){H.f.stato=t.value;hrRender();return}
  if(t.id==="pfCcnl"){H.pf={ccnl:+t.value||0};if($("pfDip"))H.pfDip=+$("pfDip").value||0;hrRender();return}
  if(t.dataset.hrcst||t.dataset.hrcdc){const id=+(t.dataset.hrcst||t.dataset.hrcdc),row=t.closest("tr");const st=row.querySelector("[data-hrcst]").value,dc=row.querySelector("[data-hrcdc]").value;
    const c=H.dati.richieste.flatMap(r=>r.candidati).find(x=>x.id===id);api("hr_candidato_salva",{id,stato:st,dataColloquio:dc,note:c?c.note:""}).then(()=>{toast("Candidato aggiornato");hrRicarica()}).catch(strErr)}}
function hrInput(e){if(e.target.id==="hrFq"){S.hr.f.q=e.target.value;clearTimeout(S.hr.qt);S.hr.qt=setTimeout(()=>{hrRender();const q=$("hrFq");if(q){q.focus();q.setSelectionRange(q.value.length,q.value.length)}},300)}}
async function hrSubmit(e){const H=S.hr;if(!H)return;
  if(e.target.id==="hrNuovaForm"){e.preventDefault();const v=id=>$(id)?$(id).value:"",cv=H.nuova.tipo==="cv";
    try{const r=await api("hr_richiesta_salva",{tipo:H.nuova.tipo,daOperativo:H.modo==="operativo",areaId:+v("hnArea")||0,ruolo:v("hnRuolo"),descrizione:v("hnDesc"),posti:+v("hnPosti")||1,note:v("hnNote"),tag:v("hnTag"),
      candidato:cv?{cognome:v("hnCog"),nome:v("hnNom"),telefono:v("hnTel"),email:v("hnMail")}:null});
      if(cv&&r.docId&&$("hnFile").files.length)await caricaFile("str_dipdoc",r.docId,$("hnFile").files);
      toast("Richiesta inviata all'ufficio personale",6000);H.nuova=null;H.aperta=r.id;hrRicarica()}catch(err){strErr(err)}return}
  if(e.target.id==="hrCfgForm"){e.preventDefault();const v=id=>$(id).value;try{const r=await api("hr_cfg_salva",{aziendaNome:v("hcAz"),rappresentante:v("hcRap"),luogo:v("hcLuogo"),aziendaDati:v("hcDati"),emailPersonale:v("hcMp"),emailAutorizzazioni:v("hcMa"),validitaGiorni:+v("hcVal")||7});
    H.dati.config=r.config;H.cfg=false;toast("Impostazioni salvate");hrRender()}catch(err){strErr(err)}}}
["hrBox","hrOpBox"].forEach(id=>{const el=$(id);el.addEventListener("click",hrClick);el.addEventListener("change",hrChange);el.addEventListener("input",hrInput);el.addEventListener("submit",hrSubmit)});
function hrFirmaApri(){const P=S.hr.dati;$("flDlg").innerHTML=`<div class="rowflex"><h2 style="margin:0">La mia firma</h2><button class="btn small" type="button" onclick="this.closest('dialog').close()">Chiudi</button></div>
  <p class="note">Immagine (PNG o JPG, meglio con sfondo bianco o trasparente) della tua firma: viene stampata sulle proposte e sulle lettere di assunzione che autorizzi. Carica un nuovo file per sostituirla.</p>${allBoxHtml("str_hr_firma",P.utente.id,"Firma")}`;
  const d=$("flDlg");if(!d.open)d.showModal();allCaricaTutti(d)}

/* ---- lettera (proposta o assunzione) ---- */
async function hrLettera(id){try{const r=await api("hr_lettera",undefined,`&id=${id}`);S.hr.lettera=r.lettera;S.hr.lettOrig=JSON.stringify(r.lettera)}catch(err){strErr(err);return}hrRenderLettera();scrollTo(0,0)}
function hrTestoHtml(C,m,modulo){const dis=m?"":"disabled";
  return `<label class="wide">Titolo <small class="note">(una riga per ogni riga del titolo)</small><textarea data-hrt="titolo" rows="2" ${dis}>${esc(C.titolo||"")}</textarea></label>
   ${modulo&&C.file!==undefined&&C.file?"":`<label class="wide">Intestazione${modulo?"":" (le parti)"}<textarea data-hrt="intestazione" rows="4" ${dis}>${esc(C.intestazione||"")}</textarea></label>
   <div class="wide"><b style="font-size:13px">${modulo?"Testo":"Articoli"}</b> <span class="note">${modulo?"":"(numerati da soli «Art. 1) …»; «senza numero» per articoli come 3bis)"}</span>
   ${(C.sezioni||[]).map((s,i)=>`<div class="pvs" data-hrsi="${i}" style="border:1px solid var(--line);border-radius:8px;padding:6px;margin:6px 0"><div class="rowflex"><input class="tbin" data-hrs="titolo" value="${esc(s.titolo)}" placeholder="Titolo dell'articolo" style="flex:1" ${dis}>
     ${modulo?"":`<label class="chk" style="flex-direction:row;font-size:12px"><input type="checkbox" data-hrs="nonum" ${s.nonum?"checked":""} ${dis}> senza numero</label>`}
     ${m?`<span class="actions"><button class="btn small" type="button" data-hrsm="${i}|-1">↑</button><button class="btn small" type="button" data-hrsm="${i}|1">↓</button><button class="btn small danger" type="button" data-hrsdel="${i}">✕</button></span>`:""}</div>
     <textarea data-hrs="testo" rows="${Math.min(12,Math.max(3,Math.ceil(String(s.testo).length/110)+String(s.testo).split("\n").length))}" style="width:100%" ${dis}>${esc(s.testo)}</textarea></div>`).join("")}
   ${m?`<button class="btn small" type="button" data-hrsadd="1">+ ${modulo?"Paragrafo":"Articolo"}</button>`:""}</div>
   ${modulo?`<label>Firme<select data-hrt="firme" data-nosearch="1" ${dis}>${[["lavoratore","Firma del lavoratore"],["entrambi","Ditta e lavoratore"],["ricevuta","Firma per ricevuta"],["nessuna","Nessuna"]].map(([k,v])=>`<option value="${k}" ${(C.firme||"lavoratore")===k?"selected":""}>${v}</option>`).join("")}</select></label>
     <label class="wide">Testo dopo le firme<textarea data-hrt="dopoFirme" rows="2" ${dis}>${esc(C.dopoFirme||"")}</textarea></label>`
   :`<label class="wide">Chiusura (prima delle firme)<textarea data-hrt="chiusura" rows="1" ${dis}>${esc(C.chiusura||"")}</textarea></label>
     <label class="wide">Per accettazione (ex art. 1341 c.c.) <small class="note">vuoto = non stampata</small><textarea data-hrt="accettazione" rows="4" ${dis}>${esc(C.accettazione||"")}</textarea></label>
     <label class="wide">Per ricevuta <small class="note">vuoto = non stampata</small><textarea data-hrt="ricevuta" rows="2" ${dis}>${esc(C.ricevuta||"")}</textarea></label>`}`}
   <p class="note wide">Nei testi: una riga che inizia con <b>-</b> è un punto elenco, con <b>::</b> è centrata; <b>**testo**</b> in grassetto. I segnaposto <code>{{…}}</code> si riempiono da soli con i dati della lettera e del dipendente.</p>`}
function hrTestoLeggi(box,C){box.querySelectorAll("[data-hrt]").forEach(x=>C[x.dataset.hrt]=x.value);box.querySelectorAll("[data-hrsi]").forEach(d=>{const s=C.sezioni[+d.dataset.hrsi];d.querySelectorAll("[data-hrs]").forEach(x=>{s[x.dataset.hrs]=x.type==="checkbox"?(x.checked?1:0):x.value})})}
function hrTestoClick(b,C){if(b.dataset.hrsm){const [i,d]=b.dataset.hrsm.split("|").map(Number),j=i+d;if(j<0||j>=C.sezioni.length)return true;[C.sezioni[i],C.sezioni[j]]=[C.sezioni[j],C.sezioni[i]];return true}
  if(b.dataset.hrsdel){C.sezioni.splice(+b.dataset.hrsdel,1);return true}if(b.dataset.hrsadd){C.sezioni=C.sezioni||[];C.sezioni.push({titolo:"",testo:"",nonum:0});return true}return false}
function hrRenderLettera(){const H=S.hr,P=H.dati,G=P.permessi,L=H.lettera,D=L.dati,m=G.gestisci&&L.stato==="bozza",dis=m?"":"disabled",prop=L.genere==="proposta";
  const cc=P.ccnl.find(c=>c.id===L.ccnlId),mods=P.modelli.filter(x=>x.genere===L.genere&&(x.attivo||x.id===L.modelloId)),moduli=P.modelli.filter(x=>x.genere==="modulo"&&(x.attivo||L.moduli.includes(x.id)));
  const inp=(k,tipo="text",w="")=>`<label${w?` class="${w}"`:""}>${esc(P.campi[k])}<input type="${tipo}" data-hrd="${k}" value="${esc(D[k]||"")}" ${dis}></label>`;
  const st=L.stato,az=[];
  if(G.gestisci&&st==="bozza")az.push(`<button class="btn primary" type="button" id="hlSalva">Salva</button><button class="btn" type="button" data-hla="chiedi">Chiedi autorizzazione</button>`);
  if(G.autorizza&&["bozza","da_autorizzare"].includes(st))az.push(`<button class="btn primary" type="button" data-hla="autorizza">✍ Autorizza e firma</button>`);
  if(G.autorizza&&st==="da_autorizzare")az.push(`<button class="btn" type="button" data-hla="respingi">Respingi</button>`);
  if(G.gestisci&&["autorizzata","inviata"].includes(st))az.push(`<button class="btn" type="button" id="hlMail">✉ Invia per email</button><button class="btn" type="button" id="hlWa">WhatsApp</button>`);
  if(G.gestisci&&prop&&["autorizzata","inviata"].includes(st))az.push(`<button class="btn" type="button" data-hla="accettata">Accettata</button><button class="btn" type="button" data-hla="rifiutata">Rifiutata</button>`);
  if(G.gestisci&&!prop&&["autorizzata","inviata"].includes(st))az.push(`<button class="btn primary" type="button" data-hla="firmata">Firmata: assunto</button>`);
  if(G.gestisci&&prop&&st==="accettata")az.push(`<button class="btn primary" type="button" id="hlAssumi">Prepara la lettera di assunzione</button>`);
  if(G.gestisci&&["da_autorizzare","autorizzata","inviata","rifiutata"].includes(st))az.push(`<button class="btn" type="button" data-hla="bozza">Riporta in bozza</button>`);
  if(G.gestisci&&!["annullata","firmata"].includes(st))az.push(`<button class="btn danger" type="button" data-hla="annulla">Annulla</button>`);
  const ass=P.lettere.filter(x=>x.propostaId===L.id),pr=L.propostaId?P.lettere.find(x=>x.id===L.propostaId):null;
  hrBox().innerHTML=`<div class="card" style="max-width:none"><button class="btn back" type="button" id="hlBack">← ${H.modo==="operativo"?"Richieste":"Selezione e assunzioni"}</button>
   <div class="rowflex" style="flex-wrap:wrap;gap:8px;margin-top:8px"><h2 style="margin:0">${prop?"Proposta di assunzione":"Lettera di assunzione"} ${esc(L.numero)} · ${esc(L.dipendente.nome)} ${hrPill("lettera",st)}</h2>
    <span class="actions" style="flex-wrap:wrap"><a class="btn" href="api.php?a=hr_lettera_stampa&id=${L.id}" target="_blank" rel="noopener">🖨 Anteprima / stampa</a><a class="btn" href="api.php?a=hr_lettera_word&id=${L.id}">Word</a>${prop?"":`<a class="btn" href="api.php?a=hr_pacchetto&id=${L.id}" title="Lettera con i moduli di testo (Word) e i moduli PDF">Pacchetto (ZIP)</a>`}</span></div>
   <p class="note">Creata ${hrDt(L.creato)} da ${esc(L.creatoDa)}${L.autorizzataIl?` · autorizzata ${hrDt(L.autorizzataIl)} da ${esc(L.autorizzataDa)}`:""}${L.inviataIl?` · inviata ${hrDt(L.inviataIl)} a ${esc(L.inviataA)} (${esc(L.inviataDa)})`:""}${L.esitoIl?` · esito ${hrDt(L.esitoIl)}`:""}
    ${pr?` · dalla proposta <a href="#" data-hrlet="${pr.id}">${esc(pr.numero)}</a>`:""}${ass.length?` · assunzione ${ass.map(x=>`<a href="#" data-hrlet="${x.id}">${esc(x.numero)}</a> ${hrPill("lettera",x.stato)}`).join(", ")}`:""}${L.docId?` · <a href="#strdip/${L.dipendente.id}" target="_blank" rel="noopener">documento nella scheda</a>`:""}</p>
   ${az.length?`<div class="actions" style="flex-wrap:wrap;margin:6px 0">${az.join("")}<input id="hlNota" placeholder="nota per lo storico (facoltativa)" style="width:240px"></div>`:""}
   ${(L.mancanti||[]).length?`<p style="background:#fff1cc;padding:6px 10px;border-radius:6px">Nell'anagrafica del candidato mancano: <b>${L.mancanti.map(esc).join(", ")}</b> — <a href="#strdip/${L.dipendente.id}" target="_blank" rel="noopener">completa la scheda</a>, poi ricarica questa pagina.</p>`:""}
   ${st==="bozza"&&G.gestisci?`<p class="note">In bozza si modifica tutto; dopo «Chiedi autorizzazione» il datore di lavoro autorizza e la sua firma viene stampata. Una modifica dopo l'autorizzazione la riporta in bozza.</p>`:""}
   <form id="hlForm" class="frm" autocomplete="off">
    <label>Candidato<input value="${esc(L.dipendente.nome)} · ${esc(L.dipendente.telefono||"")} ${esc(L.dipendente.email||"")}" disabled></label>
    <label>CCNL<select id="hlCcnl" data-nosearch="1" ${dis}>${P.ccnl.map(c=>`<option value="${c.id}" ${c.id===L.ccnlId?"selected":""}>${esc(c.nome)}</option>`).join("")}</select></label>
    <label>Livello e qualifica<select id="hlLiv" data-nosearch="1" ${dis}><option value="">—</option>${(cc?cc.livelli:[]).map(l=>`<option value="${l.id}" ${l.id===L.livelloId?"selected":""}>${esc(l.nome)}</option>`).join("")}</select></label>
    <label>Modello<select id="hlMod" data-nosearch="1" ${dis}>${mods.map(x=>`<option value="${x.id}" ${x.id===L.modelloId?"selected":""}>${esc(x.nome)}${x.ccnl.length&&!x.ccnl.includes(L.ccnlId)?" (altro CCNL)":""}</option>`).join("")}</select>${m?`<button class="btn small" type="button" id="hlRicarica" title="Rimette il testo del modello scelto (le modifiche al testo di questa lettera si perdono)">Ricarica il testo dal modello</button>`:""}</label>
    <div class="wide"><b style="font-size:13px">Dati del contratto</b></div>
    <label>${esc(P.campi.tempo)}<select data-hrd="tempo" data-nosearch="1" ${dis}><option value="pieno">tempo pieno</option><option value="parziale" ${D.tempo==="parziale"?"selected":""}>tempo parziale</option></select></label>
    <label>${esc(P.campi.durata)}<select data-hrd="durata" data-nosearch="1" ${dis}><option value="determinato">tempo determinato</option><option value="indeterminato" ${D.durata==="indeterminato"?"selected":""}>tempo indeterminato</option></select></label>
    ${inp("decorrenza","date")}${inp("scadenza","date")}${inp("durata_mesi")}${prop?inp("validita","date"):""}${inp("decorrenza_libera","text","wide")}
    ${inp("luogo_lavoro","text","wide")}${inp("categoria")}${inp("qualifica")}${inp("livello")}${inp("mansione")}
    <label class="wide">${esc(P.campi.retribuzione)}<textarea data-hrd="retribuzione" rows="2" ${dis} placeholder="es. Le viene riconosciuta una retribuzione mensile pari a € 1.750,00 al lordo… / La paga oraria lorda prevista per il livello è pari a € 11,596">${esc(D.retribuzione||"")}</textarea></label>
    ${inp("ore_settimanali")}${inp("giornate")}${inp("prova","text","wide")}${inp("esigenze")}${inp("luogo")}${inp("data","date")}${inp("pagine")}
    <label class="wide">${esc(P.campi.note)}<textarea data-hrd="note" rows="1" ${dis}>${esc(D.note||"")}</textarea></label>
    ${prop?"":`<div class="wide"><b style="font-size:13px">Moduli da stampare con l'assunzione</b> <span class="note">(moduli della qualità; i PDF vanno nel pacchetto ZIP)</span><div class="flchk">${moduli.map(x=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-hrmod="${x.id}" ${L.moduli.includes(x.id)?"checked":""} ${dis}> ${esc(x.nome)}${x.file?" (PDF)":""}${x.ccnl.length&&!x.ccnl.includes(L.ccnlId)?' <span class="note">altro CCNL</span>':""}</label>`).join("")}</div></div>`}
    <details class="wide" ${H.testoAperto?"open":""} id="hlTesto"><summary style="cursor:pointer"><b>Testo della lettera</b> <span class="note">(modificabile solo per questa lettera)</span></summary><div class="frm" style="padding:6px 0">${hrTestoHtml(L.contenuto,m,false)}</div></details>
    <details class="wide"><summary style="cursor:pointer"><b>Segnaposto e valori</b></summary><table class="simple">${P.segnaposto.map(k=>`<tr><td><code>{{${k}}}</code></td><td>${esc(L.valori[k]||"")}</td></tr>`).join("")}</table></details>
   </form>${hrStoricoHtml(L.storico,"lettera")}</div>`}
function hrLetteraLeggi(){const L=S.hr.lettera;if(!$("hlForm"))return;document.querySelectorAll("[data-hrd]").forEach(x=>L.dati[x.dataset.hrd]=x.value);
  L.ccnlId=+$("hlCcnl").value||L.ccnlId;L.livelloId=+$("hlLiv").value||0;L.modelloId=+$("hlMod").value||0;if(document.querySelector("[data-hrmod]"))L.moduli=[...document.querySelectorAll("[data-hrmod]:checked")].map(x=>+x.dataset.hrmod);
  hrTestoLeggi($("hlForm"),L.contenuto)}
async function hrLetteraSalva(){const L=S.hr.lettera;hrLetteraLeggi();await api("hr_lettera_salva",{id:L.id,ccnlId:L.ccnlId,livelloId:L.livelloId,modelloId:L.modelloId,dati:L.dati,contenuto:L.contenuto,moduli:L.moduli})}
async function hrLetteraClick(e){const b=e.target.closest("button,a");if(!b||!S.hr||!S.hr.lettera)return;const H=S.hr,L=H.lettera;
  if(b.id==="hlBack"){H.lettera=null;hrRicarica();return}
  if(b.dataset.hrlet){e.preventDefault();hrLettera(+b.dataset.hrlet);return}
  if(b.tagName==="A")return;
  if(hrTestoClick(b,(hrLetteraLeggi(),L.contenuto))){H.testoAperto=true;hrRenderLettera();return}
  try{
    if(b.id==="hlSalva"){await hrLetteraSalva();toast("Salvato");hrLettera(L.id);return}
    if(b.id==="hlRicarica"){if(!(await ask("Rimettere il testo del modello scelto? Le modifiche al testo di questa lettera si perdono.","Ricarica")))return;hrLetteraLeggi();const r=await api("hr_modello",undefined,`&id=${L.modelloId}`);L.contenuto=r.modello.contenuto;H.testoAperto=true;hrRenderLettera();toast("Testo ricaricato: salva per confermare");return}
    if(b.dataset.hla){const a=b.dataset.hla,nota=$("hlNota")?$("hlNota").value:"";
      const msg={chiedi:"Inviare la lettera al datore di lavoro per l'autorizzazione?",autorizza:"Autorizzare la lettera? Verrà stampata la tua firma.",respingi:"Respingere (torna in bozza)?",bozza:"Riportare in bozza? Servirà una nuova autorizzazione.",accettata:"Segnare la proposta come accettata dal candidato?",rifiutata:"Segnare la proposta come rifiutata?",firmata:"Segnare la lettera come firmata? Il dipendente diventa «in forza» e la lettera va tra i suoi documenti (assunzione).",annulla:"Annullare la lettera?"}[a];
      if(!(await ask(msg,"Conferma")))return;if(L.stato==="bozza"&&H.dati.permessi.gestisci&&["chiedi","autorizza"].includes(a))await hrLetteraSalva();
      await api("hr_lettera_stato",{id:L.id,azione:a,nota});toast("Fatto");await hrRicarica();hrLettera(L.id);return}
    if(b.id==="hlMail"){if(!(await ask(`Inviare per email a ${L.dipendente.email||"(email mancante)"} la lettera in Word e il link per leggerla?`,"Invia")))return;await api("hr_lettera_invia",{id:L.id,canale:"email"});toast("Inviata per email");await hrRicarica();hrLettera(L.id);return}
    if(b.id==="hlWa"){const w=window.open("about:blank","_blank");try{const r=await api("hr_lettera_invia",{id:L.id,canale:"whatsapp"});if(w)w.location=r.whatsapp;else window.open(r.whatsapp,"_blank");toast("Si apre WhatsApp con il messaggio e il link alla lettera: invialo dal tuo telefono",7000)}catch(err){if(w)w.close();throw err}await hrRicarica();hrLettera(L.id);return}
    if(b.id==="hlAssumi"){const r=await api("hr_lettera_nuova",{genere:"assunzione",propostaId:L.id});toast("Lettera di assunzione creata dalla proposta: controlla dati e moduli");await hrRicarica();hrLettera(r.id);return}
  }catch(err){strErr(err)}}
["hrBox","hrOpBox"].forEach(id=>{$(id).addEventListener("click",e=>{if(S.hr&&S.hr.lettera)hrLetteraClick(e)});$(id).addEventListener("change",e=>{if(!S.hr||!S.hr.lettera)return;
  if(e.target.id==="hlCcnl"){hrLetteraLeggi();S.hr.lettera.livelloId=0;hrRenderLettera()}})});

/* ---- modelli di proposta e di assunzione per CCNL, moduli della qualità ---- */
async function hmApri(){try{S.hm=Object.assign(S.hm||{},{dati:await api("hr_dati")});}catch(err){strErr(err);return}hmRender()}
function hmRender(){const M=S.hm,P=M.dati,m=P.permessi.gestisci,ccn=id=>(P.ccnl.find(c=>c.id===id)||{}).nome||"?";
  const gruppo=(g,tit,desc)=>`<h3 style="margin:16px 0 4px">${tit}</h3><p class="note" style="margin:0 0 6px">${desc}</p>${m?`<button class="btn small" type="button" data-hmnew="${g}">+ Nuovo</button>`:""}
   <table class="list" style="margin-top:6px"><thead><tr><th>Nome</th><th>CCNL</th>${g==="modulo"?"<th>Tipo</th><th>Sempre</th>":""}<th>Attivo</th><th>Aggiornato</th></tr></thead><tbody>
   ${P.modelli.filter(x=>x.genere===g).map(x=>`<tr class="click" data-hmed="${x.id}"><td><b>${esc(x.nome)}</b></td><td>${x.ccnl.length?x.ccnl.map(ccn).map(esc).join(", "):"tutti"}</td>${g==="modulo"?`<td>${x.file?"PDF":"testo"}</td><td>${x.sempre?"✓":""}</td>`:""}<td>${x.attivo?"✓":'<span class="pill bad">no</span>'}</td><td class="note">${hrDt(x.aggiornato)} ${esc(x.aggiornatoDa)}</td></tr>
     ${M.ed&&M.ed.id===x.id?`<tr><td colspan="6" style="padding:0">${hmFormHtml()}</td></tr>`:""}`).join("")}
   ${M.ed&&!M.ed.id&&M.ed.genere===g?`<tr><td colspan="6" style="padding:0">${hmFormHtml()}</td></tr>`:""}</tbody></table>`;
  $("hmBox").innerHTML=`<div class="card" style="max-width:none"><h2 style="margin:0">Modelli di lettere e moduli</h2>
   <p class="note">Ogni modello si collega ai CCNL a cui si applica: creando la proposta o l'assunzione si propone quello del CCNL scelto. Il testo usa i segnaposto <code>{{…}}</code> (dati del dipendente, del CCNL e della lettera) e si può poi adattare nella singola lettera.</p>
   ${gruppo("proposta","Proposte di assunzione","Testo della proposta per CCNL.")}${gruppo("assunzione","Lettere di assunzione","Testo della lettera di assunzione per CCNL.")}
   ${gruppo("modulo","Moduli della qualità (allegati all'assunzione)","Moduli di testo (stampati dopo la lettera, con i dati del dipendente) o file PDF (es. detrazioni, TFR, decreto trasparenza); «sempre» = proposti in ogni assunzione dei CCNL indicati.")}</div>`;
  allCaricaTutti($("hmBox"))}
function hmFormHtml(){const M=S.hm,P=M.dati,E=M.ed,m=P.permessi.gestisci,dis=m?"":"disabled",mod=E.genere==="modulo";
  return `<form id="hmForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0" autocomplete="off">
   <label class="wide">Nome<input id="hmNome" value="${esc(E.nome||"")}" required ${dis}></label>
   <div class="wide"><b style="font-size:13px">CCNL</b> <span class="note">(nessuno = tutti)</span><div class="flchk">${P.ccnl.map(c=>`<label class="chk" style="flex-direction:row"><input type="checkbox" data-hmccnl="${c.id}" ${(E.ccnl||[]).includes(c.id)?"checked":""} ${dis}> ${esc(c.nome)}</label>`).join("")}</div></div>
   <label class="chk" style="flex-direction:row"><input type="checkbox" id="hmAtt" ${E.attivo!==0?"checked":""} ${dis}> attivo</label>${mod?`<label class="chk" style="flex-direction:row"><input type="checkbox" id="hmSempre" ${E.sempre?"checked":""} ${dis}> sempre nell'assunzione</label>`:""}
   ${mod?`<label>Tipo di modulo<select id="hmTipo" data-nosearch="1" ${dis}><option value="testo">testo (con i dati del dipendente)</option><option value="file" ${E.tipoFile?"selected":""}>file PDF da stampare</option></select></label>`:""}
   ${mod&&E.tipoFile?(E.id?`${E.fileSistema?`<p class="note wide">File di partenza: ${esc(E.fileSistema)} <a href="api.php?a=hr_modulo_file&id=${E.id}" target="_blank" rel="noopener">apri</a>. Caricane uno qui sotto per sostituirlo (es. la versione aggiornata del modulo).</p>`:""}${allBoxHtml("str_hr_modello",E.id,"File del modulo (PDF)")}`:`<p class="note wide">Salva il modulo per caricare il file PDF.</p>`):hrTestoHtml(E.contenuto,m,mod)}
   <div class="actions wide">${E.id&&m?`<button class="btn danger" type="button" id="hmDel">Elimina</button><button class="btn" type="button" id="hmDup">Duplica</button>`:""}<button class="btn" type="button" id="hmChiudi">Chiudi</button>${m?`<button class="btn primary" type="submit">Salva</button>`:""}</div></form>`}
function hmLeggi(){const E=S.hm.ed;if(!$("hmForm"))return;E.nome=$("hmNome").value;E.ccnl=[...document.querySelectorAll("[data-hmccnl]:checked")].map(x=>+x.dataset.hmccnl);E.attivo=$("hmAtt").checked?1:0;if($("hmSempre"))E.sempre=$("hmSempre").checked?1:0;
  if($("hmTipo"))E.tipoFile=$("hmTipo").value==="file";hrTestoLeggi($("hmForm"),E.contenuto)}
$("hmBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr[data-hmed]");if(!b||!S.hm)return;const M=S.hm;
  if(e.target.closest(".allbox,input,select,textarea")&&!b.matches("button"))return;
  if(b.dataset.hmed&&!e.target.closest("#hmForm")){if(M.ed&&M.ed.id===+b.dataset.hmed){M.ed=null;hmRender();return}try{const r=await api("hr_modello",undefined,`&id=${b.dataset.hmed}`);M.ed=r.modello;M.ed.tipoFile=!!(r.modello.contenuto.file||M.dati.modelli.find(x=>x.id===r.modello.id).file);M.ed.contenuto.sezioni=M.ed.contenuto.sezioni||[];hmRender()}catch(err){strErr(err)}return}
  if(b.dataset.hmnew){M.ed={id:0,genere:b.dataset.hmnew,nome:"",ccnl:[],attivo:1,sempre:b.dataset.hmnew==="modulo"?1:0,contenuto:{titolo:"",intestazione:"",sezioni:[{titolo:"",testo:""}],firme:"lavoratore"}};hmRender();return}
  if(b.id==="hmChiudi"){M.ed=null;hmRender();return}
  hmLeggi();
  if(hrTestoClick(b,M.ed.contenuto)){hmRender();return}
  try{
    if(b.id==="hmDup"){M.ed={...clone(M.ed),id:0,nome:M.ed.nome+" (copia)"};hmRender();return}
    if(b.id==="hmDel"){if(!(await ask("Eliminare il modello? Se è già usato da qualche lettera viene solo disattivato.","Elimina")))return;const r=await api("hr_modello_elimina",{id:M.ed.id});toast(r.disattivato?"Usato da lettere: disattivato":"Eliminato");M.ed=null;hmApri();return}
  }catch(err){strErr(err)}});
$("hmBox").addEventListener("change",e=>{if(e.target.id==="hmTipo"&&S.hm&&S.hm.ed){hmLeggi();hmRender()}});
$("hmBox").addEventListener("submit",async e=>{if(e.target.id!=="hmForm")return;e.preventDefault();const M=S.hm;hmLeggi();const E=M.ed;
  const C=E.tipoFile?{file:E.contenuto.file||E.fileSistema||"modulo.pdf",firme:"nessuna"}:E.contenuto;
  try{const r=await api("hr_modello_salva",{id:E.id,genere:E.genere,nome:E.nome,ccnl:E.ccnl,attivo:E.attivo,sempre:E.sempre,contenuto:C});toast("Modello salvato");const id=r.id;M.dati=await api("hr_dati");const x=await api("hr_modello",undefined,`&id=${id}`);M.ed=x.modello;M.ed.tipoFile=E.tipoFile;M.ed.contenuto.sezioni=M.ed.contenuto.sezioni||[];hmRender()}catch(err){strErr(err)}});

/* ================= Magazzini: BT (magazzino → furgone), carichi, resi e giacenze ================= */
const MG_TIPI={bt:"BT magazzino → mezzo",carico:"Carico in magazzino",reso:"Reso mezzo → magazzino"};
async function mgApri(anag){S.mg=S.mg||{tab:"evadere",ed:null,giac:null};if(anag!==undefined){S.mg.anag=!!anag;S.mg.ed=null;S.mg.mag=null;S.mg.tab=anag?"magazzini":(S.mg.tab==="magazzini"?"evadere":S.mg.tab)}try{S.mg.dati=await api("mag_dati");S.mg.md=await api("md_dati",undefined,"&stato=aperti");if(S.mg.soloMiei===undefined)S.mg.soloMiei=S.mg.md.mieiMagazzini.length>0}catch(err){strErr(err);return}mgRender()}
/* documenti da evadere: richieste al magazzino (RM) e liste di prelievo (LP), anche dalle RdA */
function mgEvadereHtml(){const G=S.mg,D=G.md,mie=D.mieiMagazzini;
  const L=D.documenti.filter(d=>["RM","LP","LR"].includes(d.tipo)&&["confermato","parziale"].includes(d.stato)&&(!G.soloMiei||!mie.length||mie.some(id=>{const m=G.dati.magazzini.find(x=>x.id===id);return m&&(d.orig===m.nome||d.dest===m.nome)})));
  return `<div class="actions" style="justify-content:flex-start;margin:6px 0;gap:8px;flex-wrap:wrap">${mie.length?`<label class="chk" style="flex-direction:row;align-items:center;margin:0"><input type="checkbox" id="mgMiei" ${G.soloMiei?"checked":""}> solo i miei magazzini (${mie.map(id=>esc((G.dati.magazzini.find(x=>x.id===id)||{}).nome||"")).join(", ")})</label>`:`<span class="note">Non sei collegato a un magazzino: vedi tutte le richieste (il collegamento si fa in Anagrafica magazzini).</span>`}
    <button class="btn small" type="button" id="mgTuttiDoc">Tutti i documenti di magazzino</button></div>
   <p class="note">Le richieste al magazzino nascono dalla programmazione validata (al magazzino dell'area del cantiere, altrimenti al centrale); le liste di prelievo anche dalle RdA verificate dal magazzino centrale. Dalla richiesta si genera la lista di prelievo, dalla lista lo scarico che carica il furgone.</p>
   <table class="list"><thead><tr><th>Documento</th><th>Per il</th><th>Cantiere</th><th>Da → A</th><th class="num">Righe</th><th>Stato</th><th></th></tr></thead><tbody>
   ${L.map(d=>`<tr><td><a href="#" data-mgmd="${d.id}"><b>${esc(d.numero)}</b></a><br><span class="note">${esc(d.tipoNome)}${d.rdaId?" · da RdA":""}</span></td><td>${itDate(d.data)}</td><td>${esc(d.cantiere)}</td><td class="note">${esc(d.orig)} → ${esc(d.dest)}</td><td class="num">${d.righe}</td>
     <td><span class="pill ${MD_STCL[d.stato]}">${esc(D.stati[d.stato])}</span></td><td>${D.modifica?(d.tipo==="RM"?`<button class="btn small primary" type="button" data-mggen="LP|${d.id}">→ Lista di prelievo</button>`:d.tipo==="LR"?`<button class="btn small primary" type="button" data-mggen="RS|${d.id}">→ Conferma il rientro (reso)</button>`:`<button class="btn small primary" type="button" data-mggen="SM|${d.id}">→ Scarico / carico furgone</button>`):""}</td></tr>`).join("")||`<tr><td colspan="7" class="note">Nessun documento da evadere.</td></tr>`}</tbody></table>`}
function mgRender(){const G=S.mg,P=G.dati,M=P.modifica,mag=id=>(P.magazzini.find(x=>x.id===id)||{}).nome||"";
  let h="";
  if(G.tab==="evadere")h=mgEvadereHtml();
  if(G.tab==="documenti_vecchi")h=`${M?`<div class="actions" style="justify-content:flex-start;margin:6px 0">${Object.entries(MG_TIPI).map(([k,v])=>`<button class="btn ${k==="bt"?"primary":""}" type="button" data-mgnew="${k}">+ ${v}</button>`).join("")}</div>`:""}
    ${G.ed&&!G.ed.id?mgFormHtml():""}
    <table class="list"><thead><tr><th>Documento</th><th>Data</th><th>Magazzino</th><th>Mezzo / caposquadra</th><th class="num">Righe</th><th>Creato da</th></tr></thead><tbody>
    ${P.documenti.map(d=>`<tr class="click" data-mged="${d.id}"><td><b>${esc(d.numero)}</b><br><span class="note">${esc(MG_TIPI[d.tipo]||d.tipo)}</span></td><td>${itDate(d.data)}</td><td>${esc(d.magazzino)}</td><td>${esc(d.mezzo)}${d.caposquadra?`<br><span class="note">${esc(d.caposquadra)}</span>`:""}</td><td class="num">${d.righe}</td><td class="note">${esc(d.creatoDa)} ${hrDt(d.creato)}</td></tr>
      ${G.ed&&G.ed.id===d.id?`<tr><td colspan="6" style="padding:0">${mgFormHtml()}</td></tr>`:""}`).join("")||`<tr><td colspan="6" class="note">Nessun documento.</td></tr>`}</tbody></table>`;
  if(G.tab==="giacenze")h=`<div class="frm" style="display:flex;gap:10px;align-items:end;padding:0;margin:6px 0"><label>Luogo<select id="mgLuogo" data-nosearch="1"><option value="">— scegli —</option><optgroup label="Magazzini">${P.magazzini.map(x=>`<option value="magazzino|${x.id}" ${G.luogo==="magazzino|"+x.id?"selected":""}>${esc(x.nome)}</option>`).join("")}</optgroup><optgroup label="Mezzi e furgoni">${P.mezzi.map(x=>`<option value="mezzo|${x.id}" ${G.luogo==="mezzo|"+x.id?"selected":""}>${esc(x.nome)}${x.capo?" · "+esc(x.capo):""}</option>`).join("")}</optgroup></select></label></div>
    ${G.giac?`<table class="list"><thead><tr><th>Articolo</th><th class="num">Giacenza</th><th class="num">Riservata ai cantieri</th><th class="num">Libera</th><th>U.M.</th><th>Ultimo movimento</th></tr></thead><tbody>${G.giac.map(x=>`<tr><td>${esc(x.codice)} · ${esc(x.descrizione)}</td><td class="num ${x.quantita<0?"over":""}"><b>${fmtQ(x.quantita)}</b></td><td class="num" title="${esc(x.riservataPer||"")}">${x.riservata?fmtQ(x.riservata):""}${x.riservataPer?`<br><span class="note">${esc(x.riservataPer)}</span>`:""}</td><td class="num">${fmtQ(x.quantita-(x.riservata||0))}</td><td>${esc(x.um||"")}</td><td>${itDate(x.ultimo)}</td></tr>`).join("")||`<tr><td colspan="6" class="note">Nessun articolo.</td></tr>`}</tbody></table>`:`<p class="note">Scegli un magazzino o un mezzo.</p>`}`;
  if(G.tab==="magazzini")h=`${M?`<button class="btn small" type="button" data-mganew="1" style="margin:6px 0">+ Magazzino</button>`:""}<table class="list"><thead><tr><th>Magazzino</th><th>Indirizzo</th><th>Area</th><th>Attivo</th></tr></thead><tbody>
    ${[...P.magazzini,...(G.mag&&!G.mag.id?[G.mag]:[])].map(x=>G.mag&&G.mag.id===x.id?`<tr><td colspan="4"><form id="mgaForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px"><label>Nome<input id="mgaNome" value="${esc(x.nome||"")}" required></label><label class="wide">Indirizzo<input id="mgaInd" value="${esc(x.indirizzo||"")}"></label><label>Latitudine<input id="mgaLat" value="${x.lat!=null?x.lat:""}"></label><label>Longitudine<input id="mgaLon" value="${x.lon!=null?x.lon:""}"></label><label class="chk" style="flex-direction:row"><input type="checkbox" id="mgaAtt" ${x.attivo!==0?"checked":""}> attivo</label><label class="chk" style="flex-direction:row"><input type="checkbox" id="mgaCen" ${x.centrale?"checked":""}> magazzino centrale (riceve le RdA)</label>
      <label>Area principale<select id="mgaArea" data-nosearch="1"><option value="">—</option>${P.aree.map(a=>`<option value="${a.id}" ${a.id===x.areaId?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></label>
      <div class="wide"><b style="font-size:13px">Aree secondarie</b> <span class="note">(le richieste dei cantieri di queste aree arrivano a questo magazzino)</span><div class="flchk" style="max-height:140px;overflow:auto">${P.aree.map(a=>`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" data-mgaa="${a.id}" ${(x.aree||[]).includes(a.id)?"checked":""}> ${esc(a.nome)}</label>`).join("")}</div></div>
      <div class="wide"><b style="font-size:13px">Magazzinieri di riferimento</b><div class="flchk" style="max-height:140px;overflow:auto">${P.utenti.map(u=>`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" data-mgau="${u.id}" ${(x.utenti||[]).includes(u.id)?"checked":""}> ${esc(u.nome)}</label>`).join("")}</div></div><div class="actions wide"><button class="btn" type="button" id="mgaChiudi">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form></td></tr>`
      :`<tr class="click" data-mga="${x.id}"><td><b>${esc(x.nome)}</b>${x.centrale?' <span class="pill ok">centrale</span>':""}</td><td>${esc(x.indirizzo)}</td><td class="note">${esc((P.aree.find(a=>a.id===x.areaId)||{}).nome||"")}${x.aree&&x.aree.length?` +${x.aree.length}`:""}${x.utenti&&x.utenti.length?`<br>${x.utenti.length} magazzinieri`:""}</td><td>${x.attivo?"✓":"no"}</td></tr>`).join("")}</tbody></table>`;
  if(G.anag){$("mgBox").innerHTML="";$("mgaBox").innerHTML=`<div class="card" style="max-width:none"><h2 style="margin:0">Magazzini</h2><p class="note">Anagrafica dei magazzini: area, aree servite, magazzino centrale e magazzinieri di riferimento.</p>${h}</div>`;return}
  $("mgaBox").innerHTML="";$("mgBox").innerHTML=`<div class="card" style="max-width:none"><h2 style="margin:0">Magazzini e materiali</h2>
   <p class="note">Il BT scarica il magazzino e carica il mezzo (furgone) del caposquadra; nel documento prestazione il caposquadra indica quanto ha usato: scarica il furgone e carica il cantiere.</p>
   <div class="seg" style="margin:8px 0">${[["evadere",`Da evadere${G.md?" ("+G.md.documenti.filter(d=>["RM","LP","LR"].includes(d.tipo)&&["confermato","parziale"].includes(d.stato)).length+")":""}`],["giacenze","Giacenze"]].map(([k,v])=>`<button type="button" class="btn small ${G.tab===k?"primary":""}" data-mgtab="${k}">${v}</button>`).join("")}</div>${h}</div>`}
function mgFormHtml(){const P=S.mg.dati,E=S.mg.ed,M=P.modifica,dis=M?"":"disabled";
  return `<form id="mgForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0" autocomplete="off"><div class="wide rowflex"><b>${E.id?esc(E.numero):"Nuovo: "+esc(MG_TIPI[E.tipo])}</b><button class="btn small" type="button" id="mgChiudi">Chiudi</button></div>
   <label>Data<input type="date" id="mgData" value="${esc(E.data)}" ${dis}></label>
   <label>Magazzino<select id="mgMag" data-nosearch="1" ${dis}><option value="">—</option>${P.magazzini.filter(x=>x.attivo||x.id===E.magazzinoId).map(x=>`<option value="${x.id}" ${x.id===E.magazzinoId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>
   ${E.tipo!=="carico"?`<label>Mezzo / furgone<select id="mgMz" ${dis}><option value="">—</option>${P.mezzi.map(x=>`<option value="${x.id}" ${x.id===E.mezzoId?"selected":""}>${esc(x.nome)}${x.capo?" · "+esc(x.capo):""}</option>`).join("")}</select></label>
   <label>Caposquadra<select id="mgCs" ${dis}><option value="">—</option>${P.capisquadra.map(x=>`<option value="${x.id}" ${x.id===E.caposquadraId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>`:""}
   <div class="wide"><table class="simple" style="width:100%"><tr><th>Articolo</th><th class="num">Quantità</th><th>Note</th><th></th></tr>
   ${E.righe.map((r,i)=>`<tr><td><select data-mgr="${i}" data-mgf="articoloId" ${dis}><option value="">— articolo —</option>${P.articoli.map(a=>`<option value="${a.id}" ${a.id===r.articoloId?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></td>
     <td class="num"><input data-mgr="${i}" data-mgf="quantita" inputmode="decimal" value="${r.quantita!=null?esc(String(r.quantita).replace(".",",")):""}" style="width:90px;text-align:right" ${dis}> <span class="note">${esc((P.articoli.find(a=>a.id===r.articoloId)||{}).um||"")}</span></td>
     <td><input data-mgr="${i}" data-mgf="note" value="${esc(r.note||"")}" ${dis}></td><td>${M?`<button class="btn small" type="button" data-mgdel="${i}">✕</button>`:""}</td></tr>`).join("")}</table>${M?`<button class="btn small" type="button" id="mgAdd">+ Articolo</button>`:""}</div>
   <label class="wide">Note<input id="mgNote" value="${esc(E.note||"")}" ${dis}></label>
   <div class="actions wide">${E.id&&M?`<button class="btn danger" type="button" id="mgDel">Elimina</button>`:""}${M?`<button class="btn primary" type="submit">Salva</button>`:""}</div></form>`}
function mgLeggi(){const E=S.mg.ed;if(!$("mgForm"))return;E.data=$("mgData").value;E.magazzinoId=+$("mgMag").value||0;if($("mgMz")){E.mezzoId=+$("mgMz").value||0;E.caposquadraId=+$("mgCs").value||0}E.note=$("mgNote").value;
  document.querySelectorAll("[data-mgr]").forEach(x=>{const r=E.righe[+x.dataset.mgr],f=x.dataset.mgf;r[f]=f==="articoloId"?+x.value||0:f==="quantita"?(x.value.trim()===""?null:parseImp(x.value)):x.value})}
["mgBox","mgaBox"].forEach(bx=>$(bx).addEventListener("click",async e=>{const b=e.target.closest("button,tr[data-mged],tr[data-mga],a[data-mgmd]");if(!b||!S.mg)return;const G=S.mg;
  if(b.dataset.mgmd){e.preventDefault();S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={id:+b.dataset.mgmd};showView("strdoc");return}
  if(b.dataset.mggen){const[tp,id]=b.dataset.mggen.split("|");S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={proposta:{tipo:tp,ids:[+id]}};showView("strdoc");return}
  if(b.id==="mgTuttiDoc"){S.md=S.md||{F:{},ed:null};S.md.F={ciclo:"magazzino",stato:"aperti"};S.md.ed=null;showView("strdoc");return}
  if(b.dataset.mgtab){G.tab=b.dataset.mgtab;G.ed=null;mgRender();return}
  if(b.dataset.mgnew){G.ed={id:0,tipo:b.dataset.mgnew,data:oggiIso(),magazzinoId:(G.dati.magazzini[0]||{}).id||0,mezzoId:0,caposquadraId:0,note:"",righe:[{articoloId:0,quantita:null,note:""}]};mgRender();return}
  if(b.dataset.mged){if(G.ed&&G.ed.id===+b.dataset.mged){G.ed=null;mgRender();return}try{G.ed=(await api("bt",undefined,`&id=${b.dataset.mged}`)).documento;mgRender()}catch(err){strErr(err)}return}
  if(b.id==="mgChiudi"){G.ed=null;mgRender();return}
  if(b.dataset.mga){G.mag=clone(G.dati.magazzini.find(x=>x.id===+b.dataset.mga));mgRender();return}if(b.dataset.mganew){G.mag={id:0,nome:"",indirizzo:"",lat:null,lon:null,attivo:1};mgRender();return}if(b.id==="mgaChiudi"){G.mag=null;mgRender();return}
  mgLeggi();
  if(b.id==="mgAdd"){G.ed.righe.push({articoloId:0,quantita:null,note:""});mgRender();return}
  if(b.dataset.mgdel){G.ed.righe.splice(+b.dataset.mgdel,1);mgRender();return}
  if(b.id==="mgDel"){if(!(await ask("Eliminare il documento? I movimenti si annullano.","Elimina")))return;try{await api("bt_elimina",{id:G.ed.id});G.ed=null;mgApri()}catch(err){strErr(err)}}}));
["mgBox","mgaBox"].forEach(bx=>$(bx).addEventListener("change",async e=>{const t=e.target;
  if(t.id==="mgMiei"){S.mg.soloMiei=t.checked;mgRender();return}if(t.id==="mgLuogo"&&S.mg){S.mg.luogo=t.value;if(!t.value){S.mg.giac=null;mgRender();return}const [tp,id]=t.value.split("|");try{S.mg.giac=(await api("mag_giacenze",undefined,`&tipo=${tp}&id=${id}`)).giacenze;mgRender()}catch(err){strErr(err)}return}
  if(t.id==="mgMz"&&S.mg.ed){mgLeggi();const m=S.mg.dati.mezzi.find(x=>x.id===S.mg.ed.mezzoId);if(m&&m.caposquadraId&&!S.mg.ed.caposquadraId)S.mg.ed.caposquadraId=m.caposquadraId;mgRender()}}));
["mgBox","mgaBox"].forEach(bx=>$(bx).addEventListener("submit",async e=>{e.preventDefault();const G=S.mg;
  if(e.target.id==="mgaForm"){const x=G.mag;try{await api("mag_salva",{id:x.id,centrale:$("mgaCen").checked?1:0,areaId:+$("mgaArea").value||0,aree:[...document.querySelectorAll("[data-mgaa]:checked")].map(i=>+i.dataset.mgaa),utenti:[...document.querySelectorAll("[data-mgau]:checked")].map(i=>+i.dataset.mgau),nome:$("mgaNome").value,indirizzo:$("mgaInd").value,lat:$("mgaLat").value.trim()===""?null:+$("mgaLat").value.replace(",","."),lon:$("mgaLon").value.trim()===""?null:+$("mgaLon").value.replace(",","."),attivo:$("mgaAtt").checked});G.mag=null;toast("Salvato");mgApri()}catch(err){strErr(err)}return}
  mgLeggi();const E=G.ed;try{await api("bt_salva",{...E,righe:E.righe.filter(r=>r.articoloId)});toast("Documento salvato: giacenze aggiornate");G.ed=null;mgApri()}catch(err){strErr(err)}}));

/* ================= Motore documenti: ordini, DDT, fatture, richieste, liste di prelievo, scarichi ================= */
async function mdApri(){S.md=S.md||{F:{stato:"aperti"},ed:null};try{const q=new URLSearchParams(Object.entries(S.md.F).filter(([k,v])=>v)).toString();S.md.dati=await api("md_dati",undefined,"&"+q);if(!S.md.cfg)S.md.cfg=await api("md_config")}catch(err){strErr(err);return}
  if(S.md.apri){const x=S.md.apri;S.md.apri=null;if(x.id)return mdApriDoc(x.id);if(x.proposta)return mdProposta(x.proposta.tipo,x.proposta.ids||[],x.proposta.rdaId||0)}mdRender()}
document.querySelectorAll('nav.tabs button[data-view="strdoc"]').forEach(b=>b.addEventListener("click",()=>{if(S.md){S.md.ed=null;S.md.apri=null}},true));
const mdVisibile=()=>$("v-strdoc").classList.contains("active")&&S.md&&S.md.dati;
async function mdApriDoc(id){if(!mdVisibile()){S.md.apri={id};showView("strdoc");return}try{S.md.ed=(await api("md",undefined,`&id=${id}`)).documento;mdRender();scrollTo(0,0)}catch(err){strErr(err)}}
async function mdProposta(tipo,ids,rdaId){if(!mdVisibile()){S.md.apri={proposta:{tipo,ids,rdaId}};showView("strdoc");return}try{S.md.ed=(await api("md_proposta",{tipo,ids,rdaId})).documento;mdRender();scrollTo(0,0);toast("Proposta pronta: controlla e salva o conferma",5000)}catch(err){strErr(err)}}
const MD_STCL={bozza:"rule",confermato:"warn",parziale:"warn",evaso:"ok",chiuso:"ok",annullato:"bad"};
function mdTipo(c){return (S.md.dati.tipi||[]).find(t=>t.codice===c)||{}}
function mdRender(){const M=S.md,D=M.dati;if(M.ed){mdEdRender();return}const F=M.F;
  const cicli=Object.entries(D.cicli);
  $("mdBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Documenti</h2>${D.modifica?`<span class="actions"><select id="mdNuovo" data-nosearch="1"><option value="">+ Nuovo documento…</option>${cicli.map(([c,l])=>`<optgroup label="${esc(l)}">${D.tipi.filter(t=>t.ciclo===c&&t.attivo).map(t=>`<option value="${t.codice}">${esc(t.nome)}</option>`).join("")}</optgroup>`).join("")}</select>
      <select id="mdDaRda" data-nosearch="1"><option value="">+ Da richiesta d'acquisto…</option><optgroup label="Ordine al fornitore (quantità da acquistare)">${(M.cfg.rda||[]).map(r=>`<option value="OF|${r.id}">${esc(r.numero)} (${esc(r.stato)})</option>`).join("")}</optgroup><optgroup label="Lista di prelievo (quantità disponibile)">${(M.cfg.rda||[]).map(r=>`<option value="LP|${r.id}">${esc(r.numero)} (${esc(r.stato)})</option>`).join("")}</optgroup></select></span>`:""}</div>
   <p class="note">Ogni documento ha testa e righe; si evade riga per riga in un documento successivo (es. richiesta → lista di prelievo → scarico; ordine fornitore → DDT fornitore → fattura). Alla conferma la causale genera i movimenti di magazzino.</p>
   <div class="seg" style="margin:6px 0;flex-wrap:wrap">${[["","Tutti"],...cicli].map(([c,l])=>`<button type="button" class="btn small ${(F.ciclo||"")===c?"primary":""}" data-mdciclo="${c}">${esc(l.replace(/ \(.*\)/,""))}</button>`).join("")}</div>
   <div class="actions" style="justify-content:flex-start;gap:6px;flex-wrap:wrap;margin:6px 0"><select id="mdFT" data-nosearch="1"><option value="">tutti i tipi</option>${D.tipi.filter(t=>!F.ciclo||t.ciclo===F.ciclo).map(t=>`<option value="${t.codice}" ${F.tipo===t.codice?"selected":""}>${esc(t.nome)}${t.aperti?` (${t.aperti} da evadere)`:""}</option>`).join("")}</select>
    <select id="mdFS" data-nosearch="1"><option value="aperti" ${F.stato==="aperti"?"selected":""}>bozze e da evadere</option>${Object.entries(D.stati).map(([k,v])=>`<option value="${k}" ${F.stato===k?"selected":""}>${esc(v)}</option>`).join("")}<option value="tutti" ${F.stato==="tutti"?"selected":""}>tutti</option></select>
    <select id="mdFM" data-nosearch="1"><option value="">tutti i magazzini</option>${M.cfg.magazzini.map(m=>`<option value="${m.id}" ${+F.mag===m.id?"selected":""}>${esc(m.nome)}${D.mieiMagazzini.includes(m.id)?" (mio)":""}</option>`).join("")}</select>
    <input type="search" id="mdFQ" value="${esc(F.q||"")}" placeholder="numero, fornitore, cliente, cantiere…"><span class="note">${D.documenti.length} documenti</span></div>
   <table class="list"><thead><tr><th>Documento</th><th>Data</th><th>Intestatario / cantiere</th><th>Da → A</th><th class="num">Righe</th><th class="num">Totale</th><th>Stato</th></tr></thead><tbody>
   ${D.documenti.map(d=>`<tr class="click" data-mdid="${d.id}"><td><b>${esc(d.numero)}</b><br><span class="note">${esc(d.tipoNome)}${d.riferimento?` · rif. ${esc(d.riferimento)}`:""}</span></td><td>${itDate(d.data)}</td><td>${esc(d.intestatario)}${d.cantiere?`<br><span class="note">${esc(d.cantiere)}</span>`:""}</td>
     <td class="note">${esc(d.orig)}${d.orig||d.dest?" → ":""}${esc(d.dest)}</td><td class="num">${d.righe}</td><td class="num">${d.totale!=null?strEur(d.totale):""}</td><td><span class="pill ${MD_STCL[d.stato]}">${esc(D.stati[d.stato])}</span></td></tr>`).join("")||`<tr><td colspan="7" class="note">Nessun documento.</td></tr>`}</tbody></table></div>`}
function mdEdRender(){if(S.md.ed.ciclo==="attivo"&&S.md.ed.cantiereId&&!(S.md.voci&&S.md.voci[S.md.ed.cantiereId]))setTimeout(()=>mdVoci(+S.md.ed.cantiereId),0);const M=S.md,D=M.dati,C=M.cfg,E=M.ed,ro=!D.modifica||E.stato!=="bozza",dis=ro?"disabled":"",T=mdTipo(E.tipo),V=E.valorizzato;
  const caus=D.causali.filter(c=>(E.causaliAmmesse||[]).includes(c.codice));const cs=D.causali.find(c=>c.id===+E.causaleId)||null;
  const luogoSel=(lato,tp,val)=>{if(!tp)return "";const L=tp==="magazzino"?C.magazzini:tp==="mezzo"?C.mezzi:null;
    if(tp==="cantiere")return `<label>${lato==="orig"?"Da":"A"}: cantiere<input value="${esc(E.cantiere||"")}" disabled placeholder="dal cantiere del documento"></label>`;
    return L?`<label>${lato==="orig"?"Da":"A"}: ${esc(D.luoghi[tp])}<select data-mdl="${lato}" ${dis}><option value="">— scegli —</option>${L.map(x=>`<option value="${x.id}" ${x.id===+val?"selected":""}>${esc(x.nome)}${x.centrale?" (centrale)":""}</option>`).join("")}</select></label>`:""};
  const oT=cs?(cs.daTipo==="esterno"?"":cs.daTipo):E.origTipo,dT=cs?(cs.aTipo==="esterno"?"":cs.aTipo):E.destTipo;
  const succ=D.tipi.filter(t=>t.attivo&&t.evadibileDa.includes(E.tipo));
  const tot=E.righe.reduce((a,r)=>a+(r.prezzo!=null?(+r.quantita||0)*r.prezzo*(1-(+r.sconto||0)/100):0),0);
  $("mdBox").innerHTML=`<div class="card" style="max-width:1200px"><div class="rowflex"><h2 style="margin:0">${E.id?esc(E.numero):"Nuovo: "+esc(E.tipoNome)} <span class="pill ${MD_STCL[E.stato]}">${esc(D.stati[E.stato])}</span></h2><button class="btn" type="button" id="mdChiudi">← Elenco</button></div>
   ${E.origini&&E.origini.length?`<p class="note">Da: ${E.origini.map(o=>o.id?`<a href="#" data-mdlink="${o.id}">${esc(o.numero)}</a>`:esc(o.numero)).join(", ")}</p>`:""}${E.successivi&&E.successivi.length?`<p class="note">Documenti successivi: ${E.successivi.map(o=>`<a href="#" data-mdlink="${o.id}">${esc(o.numero)}</a> (${esc(D.stati[o.stato])})`).join(", ")}</p>`:""}
   <form id="mdForm" class="frm" autocomplete="off" style="margin-top:6px">
    <label>Data<input type="date" id="mdData" value="${esc(E.data)}" ${dis}></label>
    ${E.intestatario==="cliente"?`<label class="wide">Cliente<select id="mdCli" ${dis}><option value="">— scegli —</option>${C.clienti.map(x=>`<option value="${x.id}" ${x.id===+E.clienteId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>`:""}
    ${E.intestatario==="fornitore"?`<label class="wide">Fornitore<select id="mdFor" ${dis}><option value="">— scegli —</option>${C.fornitori.map(x=>`<option value="${x.id}" ${x.id===+E.fornitoreId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>`:""}
    ${caus.length?`<label class="wide">Causale<select id="mdCaus" data-nosearch="1" ${dis}>${caus.map(c=>`<option value="${c.id}" ${c.id===+E.causaleId?"selected":""}>${esc(c.codice)} · ${esc(c.nome)}</option>`).join("")}</select></label>`:""}
    ${luogoSel("orig",oT||E.origTipo,E.origId)}${luogoSel("dest",dT||E.destTipo,E.destId)}
    ${!caus.length?`<label>Destinazione<select id="mdDestT" data-nosearch="1" ${dis}>${Object.entries(D.luoghi).filter(([k])=>k!=="esterno").map(([k,v])=>`<option value="${k}" ${k===(E.destTipo||"")?"selected":""}>${esc(v)}</option>`).join("")}</select></label>`:""}
    <label class="wide">Cantiere<input id="mdKq" placeholder="${E.cantiere?esc(E.cantiere):"cerca cantiere…"}" ${dis}><span id="mdKr"></span></label>
    <label>Caposquadra<select id="mdCs" ${dis}><option value="">—</option>${C.capisquadra.map(x=>`<option value="${x.id}" ${x.id===+E.caposquadraId?"selected":""}>${esc(x.nome)}</option>`).join("")}</select></label>
    <label>Riferimento esterno<input id="mdRif" value="${esc(E.riferimento||"")}" placeholder="es. n. DDT del fornitore" ${dis}></label><label>Data del riferimento<input type="date" id="mdDRif" value="${esc(E.dataRif||"")}" ${dis}></label>
    ${E.ciclo==="passivo"||E.ciclo==="attivo"?`<label>Consegna prevista<input type="date" id="mdDCons" value="${esc(E.dataConsegna||"")}" ${dis}></label>`:""}
    ${E.rda?`<p class="wide note">Collegato a ${esc(E.rda)}</p>`:""}
    ${E.ciclo==="attivo"&&E.cantiereId?`<p class="wide note">${M.voci&&M.voci[E.cantiereId]?(M.voci[E.cantiereId].listino?`Elenco prezzi del cantiere: <b>${esc(M.voci[E.cantiereId].listino)}</b> — scegli la voce nella riga per descrizione, U.M. e prezzo.`:"Il cantiere non ha un elenco prezzi."):"Carico l'elenco prezzi del cantiere…"}</p>`:""}
    <div class="wide"><table class="simple"><tr>${E.ciclo==="attivo"?`<th>Voce di elenco prezzi</th>`:""}<th>Articolo</th><th>Descrizione</th><th class="num">Quantità</th><th>U.M.</th>${E.origTipo==="magazzino"&&E.id?`<th class="num">Giacenza</th>`:""}${V?`<th class="num">Prezzo</th><th class="num">Sc. %</th><th class="num">IVA %</th><th class="num">Importo</th>`:""}${E.id&&E.stato!=="bozza"?`<th class="num">Evasa</th>`:""}${E.ciclo==="passivo"||E.tipo==="CM"?`<th title="merce riservata al cantiere nel magazzino">Riservata al cantiere</th>`:""}<th>Note</th><th></th></tr>
     ${E.righe.map((r,i)=>`<tr data-mdr="${i}">${E.ciclo==="attivo"?`<td style="min-width:200px"><select data-mf="voceId" ${dis}><option value="">—</option>${((M.voci&&M.voci[E.cantiereId]||{}).voci||[]).map(v=>`<option value="${v.id}" ${v.id===+r.voceId?"selected":""}>${esc(v.nome)}</option>`).join("")}</select></td>`:""}<td style="min-width:220px"><select data-mf="articoloId" ${dis}><option value="">—</option>${C.articoli.map(a=>`<option value="${a.id}" ${a.id===+r.articoloId?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></td>
       <td><input data-mf="descrizione" value="${esc(r.descrizione||"")}" ${r.articoloId?"disabled":dis}></td><td class="num"><input data-mf="quantita" inputmode="decimal" value="${r.quantita!=null?esc(String(r.quantita).replace(".",",")):""}" style="width:80px;text-align:right" ${dis}></td>
       <td><input data-mf="um" value="${esc(r.um||"")}" style="width:50px" ${dis}></td>${E.origTipo==="magazzino"&&E.id?`<td class="num ${r.libera!=null&&r.libera<r.quantita?"over":""}">${r.giacenza!=null?fmtQ(r.giacenza):""}${r.libera!=null&&r.libera!==r.giacenza?`<br><span class="note" title="al netto della merce riservata ad altri cantieri">libera ${fmtQ(r.libera)}</span>`:""}</td>`:""}
       ${V?`<td class="num"><input data-mf="prezzo" inputmode="decimal" value="${r.prezzo!=null?esc(String(r.prezzo).replace(".",",")):""}" style="width:80px;text-align:right" ${dis}></td><td class="num"><input data-mf="sconto" inputmode="decimal" value="${r.sconto!=null?esc(String(r.sconto).replace(".",",")):""}" style="width:50px;text-align:right" ${dis}></td><td class="num"><input data-mf="iva" inputmode="decimal" value="${r.iva!=null?esc(String(r.iva).replace(".",",")):""}" style="width:45px;text-align:right" ${dis}></td><td class="num">${r.prezzo!=null?strEur((+r.quantita||0)*r.prezzo*(1-(+r.sconto||0)/100)):""}</td>`:""}
       ${E.id&&E.stato!=="bozza"?`<td class="num">${fmtQ(r.evasa)}${r.chiusa?" (chiusa)":""}</td>`:""}${E.ciclo==="passivo"||E.tipo==="CM"?`<td style="text-align:center"><input type="checkbox" data-mf="riservata" ${r.riservata?"checked":""} ${dis} title="riservata al cantiere ${esc(E.cantiere||"")}"></td>`:""}<td><input data-mf="note" value="${esc(r.note||"")}" ${dis}></td><td>${ro?"":`<button class="btn small danger" type="button" data-mdrdel="${i}">✕</button>`}</td></tr>`).join("")}
     ${V?`<tr><td colspan="${(E.origTipo==="magazzino"&&E.id?8:7)+(E.ciclo==="attivo"?1:0)}" class="num"><b>Totale ${strEur(tot)}</b></td><td colspan="3"></td></tr>`:""}</table>${ro?"":`<button class="btn small" type="button" id="mdAdd">+ Riga</button>`}</div>
    <label class="wide">Note<textarea id="mdNote" rows="2" ${dis}>${esc(E.note||"")}</textarea></label>
    <div class="actions wide" style="flex-wrap:wrap">${E.id&&E.stato==="bozza"&&D.modifica?`<button class="btn danger" type="button" data-mdaz="elimina">Elimina</button>`:""}
      ${E.id&&E.stato!=="bozza"&&E.stato!=="annullato"&&D.modifica?`<button class="btn danger" type="button" data-mdaz="annulla">Annulla</button><button class="btn" type="button" data-mdaz="riapri">Riapri in bozza</button>${["confermato","parziale"].includes(E.stato)?`<button class="btn" type="button" data-mdaz="chiudi" title="chiude le quantità residue senza evaderle">Chiudi il residuo</button>`:""}`:""}
      ${E.id?`<a class="btn" href="api.php?a=md_stampa&id=${E.id}" target="_blank" rel="noopener">🖨 Stampa</a>`:""}
      ${E.id&&["confermato","parziale"].includes(E.stato)&&D.modifica?succ.map(t=>`<button class="btn primary" type="button" data-mdgen="${t.codice}">→ ${esc(t.nome)}</button>`).join(""):""}
      ${!ro?`<button class="btn" type="submit">Salva bozza</button><button class="btn primary" type="button" id="mdConf">Salva e conferma</button>`:""}</div></form></div>`;
}
function mdLeggi(){const E=S.md.ed;if(!E||!$("mdForm"))return;const v=id=>$(id)?$(id).value:undefined;
  E.data=v("mdData");if($("mdCli"))E.clienteId=+v("mdCli")||0;if($("mdFor"))E.fornitoreId=+v("mdFor")||0;if($("mdCaus"))E.causaleId=+v("mdCaus")||0;if($("mdCs"))E.caposquadraId=+v("mdCs")||0;
  E.riferimento=v("mdRif");E.dataRif=v("mdDRif");if($("mdDCons"))E.dataConsegna=v("mdDCons");E.note=v("mdNote");if($("mdDestT"))E.destTipo=v("mdDestT");
  const cs=S.md.dati.causali.find(c=>c.id===+E.causaleId);if(cs){E.origTipo=cs.daTipo==="esterno"?"":cs.daTipo;E.destTipo=cs.aTipo==="esterno"?"":cs.aTipo}
  document.querySelectorAll("[data-mdl]").forEach(x=>{if(x.dataset.mdl==="orig")E.origId=+x.value||0;else E.destId=+x.value||0});
  document.querySelectorAll("#mdForm [data-mdr]").forEach(tr=>{const r=E.righe[+tr.dataset.mdr];tr.querySelectorAll("[data-mf]").forEach(el=>{const f=el.dataset.mf;let x=el.value;if(f==="riservata")x=el.checked?1:0;else if(["quantita","prezzo","sconto","iva"].includes(f))x=x.trim()===""?null:parseImp(x);else if(f==="articoloId"||f==="voceId")x=+x||0;r[f]=x})})}
async function mdVoci(k){const M=S.md;M.voci=M.voci||{};if(!k||M.voci[k])return;try{M.voci[k]=await api("md_voci",undefined,`&cantiere=${k}`)}catch(_){M.voci[k]={voci:[],listino:""}}
  const E=M.ed;if(E&&E.ciclo==="attivo"&&+E.cantiereId===k&&!E.clienteId&&M.voci[k].committenteId)E.clienteId=M.voci[k].committenteId;if(M.ed)mdRender()}
async function mdSalva(conferma){mdLeggi();const E=S.md.ed;try{const r=await api("md_salva",{...E,conferma:conferma?1:0});S.md.ed=r.documento;toast(conferma?"Documento confermato":"Bozza salvata");mdRender()}catch(err){strErr(err)}}
$("mdBox").addEventListener("change",async e=>{const t=e.target,M=S.md;if(!M)return;
  if(t.id==="mdNuovo"&&t.value){const T=mdTipo(t.value),cc=M.dati.causali.find(c=>c.codice===(T.causali||[])[0]);M.ed={id:0,tipo:T.codice,tipoNome:T.nome,ciclo:T.ciclo,intestatario:T.intestatario,valorizzato:T.valorizzato,causaliAmmesse:T.causali,causaleId:cc?cc.id:0,
    origTipo:cc?(cc.daTipo!=="esterno"?cc.daTipo:""):(["magazzino","interno"].includes(T.ciclo)?"magazzino":""),destTipo:cc?(cc.aTipo!=="esterno"?cc.aTipo:""):T.destinazione,data:oggiIso(),stato:"bozza",righe:[{articoloId:0,descrizione:"",quantita:null,um:""}],origini:[],successivi:[],note:"",riferimento:""};
    const mio=M.dati.mieiMagazzini[0];if(mio&&M.ed.origTipo==="magazzino")M.ed.origId=mio;mdRender();return}
  if(t.id==="mdDaRda"&&t.value){const[tp,id]=t.value.split("|");mdProposta(tp,[],+id);return}
  if(["mdFT","mdFS","mdFM"].includes(t.id)){M.F[{mdFT:"tipo",mdFS:"stato",mdFM:"mag"}[t.id]]=t.value;mdApri();return}
  if(!M.ed)return;
  if(t.dataset.mf==="voceId"){mdLeggi();const tr=t.closest("[data-mdr]"),r=M.ed.righe[+tr.dataset.mdr],v=((M.voci||{})[M.ed.cantiereId]||{voci:[]}).voci.find(x=>x.id===r.voceId);if(v){r.descrizione=v.nome;r.um=v.um;r.prezzo=v.prezzo;r.articoloId=0}mdRender();return}
  if(t.dataset.mf==="articoloId"){mdLeggi();const tr=t.closest("[data-mdr]"),r=M.ed.righe[+tr.dataset.mdr],a=M.cfg.articoli.find(x=>x.id===r.articoloId);if(a){r.um=a.um||r.um;r.descrizione="";r.articolo=a.nome}mdRender();return}
  if(t.id==="mdCaus"||t.dataset.mdl||t.id==="mdDestT"){mdLeggi();mdRender();return}
  if(t.dataset.mf==="quantita"||t.dataset.mf==="prezzo"||t.dataset.mf==="sconto"){mdLeggi();if(M.ed.valorizzato)mdRender()}});
$("mdBox").addEventListener("input",e=>{const t=e.target,M=S.md;
  if(t.id==="mdFQ"){M.F.q=t.value;clearTimeout(M.t);M.t=setTimeout(async()=>{await mdApri();const x=$("mdFQ");if(x){x.focus();x.setSelectionRange(x.value.length,x.value.length)}},350);return}
  if(t.id==="mdKq"){const q=t.value.toLowerCase();clearTimeout(M.tk);M.tk=setTimeout(async()=>{if(q.length<2){$("mdKr").innerHTML="";return}try{const L=(await api("prog_cantieri",undefined,`&q=${encodeURIComponent(q)}`)).cantieri;$("mdKr").innerHTML=L.slice(0,12).map(k=>`<button class="btn small" type="button" data-mdk="${k.id}" data-mdkn="${esc(k.codice+" · "+k.descrizione)}">${esc(k.codice)} · ${esc(k.descrizione.slice(0,40))}</button>`).join("")}catch(_){}},300)}});
$("mdBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr[data-mdid],a[data-mdlink]");if(!b||!S.md)return;const M=S.md;
  if(b.dataset.mdid){mdApriDoc(+b.dataset.mdid);return}
  if(b.dataset.mdlink){e.preventDefault();mdApriDoc(+b.dataset.mdlink);return}
  if(b.dataset.mdciclo!==undefined){M.F.ciclo=b.dataset.mdciclo;M.F.tipo="";mdApri();return}
  if(b.id==="mdChiudi"){M.ed=null;mdApri();return}
  if(!M.ed)return;
  if(b.dataset.mdk){mdLeggi();M.ed.cantiereId=+b.dataset.mdk;M.ed.cantiere=b.dataset.mdkn;mdRender();if(M.ed.ciclo==="attivo")mdVoci(M.ed.cantiereId);return}
  if(b.id==="mdAdd"){mdLeggi();M.ed.righe.push({articoloId:0,descrizione:"",quantita:null,um:""});mdRender();return}
  if(b.dataset.mdrdel){mdLeggi();M.ed.righe.splice(+b.dataset.mdrdel,1);mdRender();return}
  if(b.id==="mdConf"){mdSalva(true);return}
  if(b.dataset.mdgen){mdProposta(b.dataset.mdgen,[M.ed.id],0);return}
  if(b.dataset.mdaz){const az=b.dataset.mdaz;if(!(await ask({elimina:"Eliminare la bozza?",annulla:"Annullare il documento? I movimenti di magazzino vengono tolti.",riapri:"Riaprire in bozza? I movimenti si tolgono fino alla nuova conferma.",chiudi:"Chiudere le quantità non evase?"}[az],"Conferma")))return;
    try{await api("md_azione",{id:M.ed.id,azione:az});toast("Fatto");if(az==="elimina"){M.ed=null;mdApri()}else mdApriDoc(M.ed.id)}catch(err){strErr(err)}}});
$("mdBox").addEventListener("submit",e=>{e.preventDefault();mdSalva(false)});

/* ---------- parametri: riepilogo e configurazione di tipi di documento e causali ---------- */
async function mcApri(){try{S.mc={dati:await api("md_dati",undefined,"&stato=tutti&tipo=__nessuno"),ed:null}}catch(err){strErr(err);return}mcRender()}
function mcRender(){const C=S.mc,D=C.dati,cfg=D.config,E=C.ed;const caus=D.causali,cod=c=>(caus.find(x=>x.codice===c)||{}).nome||c;
  const formT=E&&E.k==="t"?`<form id="mcForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><label>Codice<input id="mcCod" value="${esc(E.codice||"")}" maxlength="10" required></label><label class="wide">Nome<input id="mcNome" value="${esc(E.nome||"")}" required></label>
     <label>Ciclo<select id="mcCiclo" data-nosearch="1">${Object.entries(D.cicli).map(([k,v])=>`<option value="${k}" ${E.ciclo===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
     <label>Intestatario<select id="mcInt" data-nosearch="1">${Object.entries(D.intestatari).map(([k,v])=>`<option value="${k}" ${E.intestatario===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
     <label>Destinazione proposta<select id="mcDest" data-nosearch="1">${Object.entries(D.luoghi).filter(([k])=>k!=="esterno").map(([k,v])=>`<option value="${k}" ${E.destinazione===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="mcVal" ${E.valorizzato?"checked":""}> con prezzi e totali</label><label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="mcAtt" ${E.attivo!==0?"checked":""}> attivo</label><label>Ordine<input id="mcOrd" type="number" value="${E.ordine||0}"></label>
     <div class="wide"><b style="font-size:13px">Causali di magazzino ammesse</b> <span class="note">(la prima è proposta; nessuna = il documento non movimenta il magazzino)</span><div class="flchk">${caus.map(c=>`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" data-mccaus="${c.codice}" ${(E.causali||[]).includes(c.codice)?"checked":""}> ${esc(c.codice)} · ${esc(c.nome)}</label>`).join("")}</div></div>
     <div class="wide"><b style="font-size:13px">Si genera evadendo</b> <span class="note">(i documenti di origine da cui si possono prendere le righe residue)</span><div class="flchk">${[...D.tipi.filter(t=>t.codice!==E.codice).map(t=>[t.codice,t.nome]),["RDA","Richiesta d'acquisto (RdA)"]].map(([c,n])=>`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="checkbox" data-mcev="${c}" ${(E.evadibileDa||[]).includes(c)?"checked":""}> ${esc(n)}</label>`).join("")}</div></div>
     <label class="wide">Note<input id="mcNote" value="${esc(E.note||"")}"></label><div class="actions wide"><button class="btn" type="button" id="mcAnn">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form>`
   :E&&E.k==="c"?`<form id="mcForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><label>Codice<input id="mcCod" value="${esc(E.codice||"")}" maxlength="20" required></label><label class="wide">Nome<input id="mcNome" value="${esc(E.nome||"")}" required></label>
     <label>Il materiale esce da<select id="mcDa" data-nosearch="1">${Object.entries(D.luoghi).map(([k,v])=>`<option value="${k}" ${E.daTipo===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label><label>e va a<select id="mcA" data-nosearch="1">${Object.entries(D.luoghi).map(([k,v])=>`<option value="${k}" ${E.aTipo===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label>
     <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="mcAtt" ${E.attivo!==0?"checked":""}> attiva</label><label class="wide">Note<input id="mcNote" value="${esc(E.note||"")}"></label><div class="actions wide"><button class="btn" type="button" id="mcAnn">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form>`:"";
  $("mcBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Tipi di documento e causali di magazzino</h2>${cfg?`<span class="actions"><button class="btn" type="button" id="mcNuovoT">+ Tipo di documento</button><button class="btn" type="button" id="mcNuovoC">+ Causale</button></span>`:""}</div>
   <p class="note">Riepilogo dei documenti presenti per tipo. Ogni tipo indica il ciclo, l'intestatario, le causali (che generano i movimenti di magazzino alla conferma) e da quali documenti si genera evadendo le righe residue.</p>${formT}
   ${Object.entries(D.cicli).map(([ci,l])=>`<h3 style="margin:12px 0 4px">${esc(l)}</h3><table class="list"><thead><tr><th>Codice</th><th>Tipo</th><th>Intestatario</th><th>Causali</th><th>Si genera da</th><th class="num">Da evadere</th><th class="num">Totale</th><th></th></tr></thead><tbody>
     ${D.tipi.filter(t=>t.ciclo===ci).map(t=>`<tr class="${cfg?"click":""}" data-mct="${t.id}"><td><b>${esc(t.codice)}</b></td><td>${esc(t.nome)}${t.valorizzato?' <span class="pill rule">€</span>':""}${t.attivo?"":' <span class="pill bad">non attivo</span>'}</td><td>${esc(D.intestatari[t.intestatario]||"")}</td>
       <td class="note">${t.causali.map(c=>esc(c)).join(", ")||"—"}</td><td class="note">${t.evadibileDa.map(c=>c==="RDA"?"RdA":esc(c)).join(", ")||"—"}</td><td class="num">${t.aperti||""}</td><td class="num">${t.totale||""}</td><td><a href="#" class="note" data-mcvedi="${t.codice}">vedi</a></td></tr>`).join("")}</tbody></table>`).join("")}
   <h3 style="margin:14px 0 4px">Causali di magazzino</h3><table class="list"><thead><tr><th>Codice</th><th>Causale</th><th>Esce da</th><th>Va a</th></tr></thead><tbody>
   ${caus.map(c=>`<tr class="${cfg?"click":""}" data-mcc="${c.id}"><td><b>${esc(c.codice)}</b></td><td>${esc(c.nome)}${c.attivo?"":' <span class="pill bad">non attiva</span>'}</td><td>${esc(D.luoghi[c.daTipo]||"—")}</td><td>${esc(D.luoghi[c.aTipo]||"—")}</td></tr>`).join("")}</tbody></table></div>`}
$("mcBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr,a");if(!b||!S.mc)return;const C=S.mc;
  if(b.dataset.mcvedi){e.preventDefault();e.stopPropagation();S.md=S.md||{F:{},ed:null};S.md.F={tipo:b.dataset.mcvedi,stato:"tutti"};S.md.ed=null;showView("strdoc");return}
  if(!C.dati.config)return;
  if(b.dataset.mct){C.ed={k:"t",...clone(C.dati.tipi.find(t=>t.id===+b.dataset.mct))};mcRender();scrollTo(0,0);return}
  if(b.dataset.mcc){C.ed={k:"c",...clone(C.dati.causali.find(t=>t.id===+b.dataset.mcc))};mcRender();scrollTo(0,0);return}
  if(b.id==="mcNuovoT"){C.ed={k:"t",id:0,ciclo:"magazzino",intestatario:"",causali:[],evadibileDa:[],attivo:1,valorizzato:0,destinazione:""};mcRender();return}
  if(b.id==="mcNuovoC"){C.ed={k:"c",id:0,daTipo:"",aTipo:"",attivo:1};mcRender();return}
  if(b.id==="mcAnn"){C.ed=null;mcRender()}});
$("mcBox").addEventListener("submit",async e=>{e.preventDefault();const C=S.mc,E=C.ed;
  try{if(E.k==="t")await api("md_tipo_salva",{id:E.id,codice:$("mcCod").value,nome:$("mcNome").value,ciclo:$("mcCiclo").value,intestatario:$("mcInt").value,destinazione:$("mcDest").value,valorizzato:$("mcVal").checked?1:0,attivo:$("mcAtt").checked?1:0,ordine:+$("mcOrd").value||0,note:$("mcNote").value,
      causali:[...document.querySelectorAll("[data-mccaus]:checked")].map(x=>x.dataset.mccaus),evadibileDa:[...document.querySelectorAll("[data-mcev]:checked")].map(x=>x.dataset.mcev)});
    else await api("md_causale_salva",{id:E.id,codice:$("mcCod").value,nome:$("mcNome").value,daTipo:$("mcDa").value,aTipo:$("mcA").value,attivo:$("mcAtt").checked?1:0,note:$("mcNote").value});
    toast("Salvato");mcApri()}catch(err){strErr(err)}});

/* ================= La mia giornata (smartphone): timbratura con le schede di sicurezza e documento prestazione ================= */
async function giApri(){const box=$("giBox");box.innerHTML=`<p class="note">Caricamento…</p>`;S.gi=S.gi||{aperti:new Set()};
  let url="",P={squadre:[],collegato:false,mezzi:[]};
  try{url=(await api("tb_link")).url}catch(err){box.innerHTML=`<div class="card"><p>${esc(err.message)}</p></div>`;return}
  try{P=await api("prog_mia")}catch(_){}
  S.gi.url=url;S.gi.P=P;giRender()}
function giRender(){const G=S.gi,P=G.P,url=G.url;
  const sq=s=>{const pre=s.sonoPreposto;
    return `<div class="card gi-sq" style="max-width:640px;padding:10px;border-left:6px solid ${s.stato==="presa"?"var(--ok)":"#e0a100"}">
     <div class="rowflex"><div><b>Squadra ${s.numero}</b> · ${esc(({diurno:"diurno",notturno:"notturno",diurno_notturno:"diurno e notturno"})[s.turno]||s.turno)}${s.orario?` ${esc(s.orario)}`:""}<br>${s.cantiere?`<b>${esc(s.cantiere.codice)}</b> <span class="note">${esc(s.cantiere.descrizione)}</span>`:""}</div>
      ${pre?(s.stato==="presa"?`<span class="pill ok">✔ presa in carico</span>`:`<button class="btn primary" type="button" data-gipresa="${s.id}">Prendo in carico</button>`):""}</div>
     ${s.descrizione?`<p style="margin:6px 0;white-space:pre-wrap">${esc(s.descrizione)}</p>`:""}
     <div class="note" style="margin:4px 0">${s.membri.map(m=>`<span class="pill ${m.ruoli.includes("preposto")?"warn":"rule"}">${esc(m.nome)}${m.ruoli.length?` (${m.ruoli.map(pgRuoloSig).join(", ")})`:""}</span>`).join(" ")}</div>
     ${s.risorse.length?`<div class="note">${s.risorse.map(r=>`🚚 <b>${esc(r.targa||r.codice)}</b> ${esc(r.tipo||"")}${r.dipendenteId?` → ${esc((s.membri.find(m=>m.dipendenteId===r.dipendenteId)||{}).nome||"")}`:""}`).join("<br>")}</div>`:""}
     ${pre&&s.nErrori?`<p class="over" style="margin:6px 0">⚠ ${s.nErrori} incongruenze sui documenti: vedi sotto.</p>`:""}
     ${s.allegati.length?`<div style="margin:6px 0"><b style="font-size:13px">Documenti della squadra</b><br>${s.allegati.map(a=>`<a href="api.php?a=allegato&id=${a.id}" target="_blank" rel="noopener">📄 ${esc(a.nome)}</a>`).join("<br>")}</div>`:""}
     ${pre?`<div class="actions" style="justify-content:flex-start;flex-wrap:wrap;margin-top:6px"><button class="btn" type="button" data-gidoc="${s.id}">${G.aperti.has(s.id)?"▾":"▸"} Documenti delle persone</button>
       <button class="btn primary" type="button" data-giprest="${s.id}">📝 ${s.prestazione?"Documento prestazione "+esc(s.prestazione.numero):"Crea documento prestazione"}</button></div>
       ${G.aperti.has(s.id)?(s.documenti||[]).map(p=>{const av=(s.membri.find(m=>m.dipendenteId===p.dipendenteId)||{avvisi:[]}).avvisi;
         return `<div style="border-top:1px solid var(--line);padding:6px 0"><b>${esc(p.nome)}</b>${av.length?pgAvv(av):""}${p.documenti.map(d=>`<div style="font-size:13px;margin:2px 0">${d.scaduto?'<span class="pill bad">scaduto</span>':""}${esc(d.tipo)}${d.categorie?` <b>${esc(d.categorie)}</b>`:""} <span class="note">${d.scadenza?"scad. "+itDate(d.scadenza):d.data?"del "+itDate(d.data):""}</span>${d.limitazioni?`<br><span class="note">limitazioni: ${esc(d.limitazioni)}</span>`:""} ${d.allegati.map(a=>`<a href="api.php?a=allegato&id=${a.id}" target="_blank" rel="noopener">📄</a>`).join(" ")}</div>`).join("")||`<span class="note"> nessun documento</span>`}</div>`}).join(""):""}`:""}
    </div>`};
  const targhe=[...new Map([...P.squadre.flatMap(s=>s.risorse.filter(r=>r.targa).map(r=>[r.targa,r.targa+" · "+(r.tipo||r.descrizione)])),...(P.mezzi||[]).map(m=>[m.targa,m.targa+" · "+m.nome])]).entries()];
  $("giBox").innerHTML=`<div class="card" style="max-width:640px;padding:10px"><div class="rowflex"><h2 style="margin:0">La mia giornata</h2><button class="btn" type="button" id="giPrest">📝 Documento prestazione di oggi</button></div>
     ${P.collegato?(P.squadre.length?"":`<p class="note">Nessuna programmazione validata per oggi.</p>`):`<p class="note">Il tuo utente non è collegato a un dipendente: chiedi all'ufficio personale di collegarlo (scheda del dipendente).</p>`}</div>
    ${P.squadre.map(sq).join("")}
    <div class="card" style="max-width:640px;padding:10px"><b>Timbratura</b><iframe src="${esc(url)}" style="width:100%;height:640px;border:1px solid var(--line);border-radius:10px;margin-top:8px" title="Timbratura"></iframe>
    <p class="note">Puoi aprire la timbratura anche da sola (da salvare tra i preferiti del telefono): <a href="${esc(url)}" target="_blank" rel="noopener">link personale</a>.</p></div>
    <div class="card" style="max-width:640px;padding:10px"><b>🔧 Segnala un'anomalia di un mezzo</b>
     <form id="giAnForm" class="frm" style="padding:6px 0"><label class="wide">Targa<input id="giAnTarga" list="giAnL" required placeholder="targa" style="text-transform:uppercase"><datalist id="giAnL">${targhe.map(([t,l])=>`<option value="${esc(t)}">${esc(l)}</option>`).join("")}</datalist></label>
      <label class="wide">Descrizione del problema<textarea id="giAnDesc" rows="3" required></textarea></label><label class="chk wide" style="flex-direction:row;align-items:center"><input type="checkbox" id="giAnFermo"> il mezzo non è utilizzabile</label>
      <label class="wide">Foto<input type="file" id="giAnFoto" accept="image/*" capture="environment" multiple></label><div class="actions wide"><button class="btn primary" type="submit">Invia segnalazione</button></div></form></div>`}
async function giPrestazione(s){try{await psTabelle()}catch(err){strErr(err);return}
  if(s.prestazione){psApriDoc(s.prestazione.id);return}
  const io=S.gi.P.io,T=S.psTab,fg=(T.furgoni||[]).find(x=>+x.caposquadra_id===io)||null;
  const righe=[...s.membri.map(m=>({tipo:"personale",dipendenteId:m.dipendenteId,quantita:8})),...s.risorse.map(r=>r.genere==="mezzo"?{tipo:"mezzo",mezzoId:r.refId,operatoreId:r.dipendenteId||0,oreDaDip:r.dipendenteId?1:0,quantita:8}:{tipo:"attrezzatura",attrezzaturaId:r.refId,operatoreId:r.dipendenteId||0,oreDaDip:r.dipendenteId?1:0,quantita:8})];
  S.psDoc={id:0,cantiereId:s.cantiereId,data:oggiIso(),descrizione:(s.descrizione||"").slice(0,250),note:"",righe,versione:0,modifica:true,caposquadraId:io,furgoneId:fg?+fg.id:0,schede:[]};S.psGiac=null;showView("strprestazioni");renderPsDoc();scrollTo(0,0);
  toast("Documento preparato dalla programmazione: controlla le ore e salva (poi puoi aggiungere le foto).",6000)}
$("giBox").addEventListener("click",async e=>{const b=e.target.closest("button");if(!b)return;const G=S.gi;
  if(b.id==="giPrest"){try{await psTabelle();const io=S.psTab.io;const L=(await api("str_prestazioni",undefined,`&dal=${oggiIso()}&al=${oggiIso()}`)).prestazioni;
    const mia=L.find(p=>io&&p.caposquadraId===io);if(mia){psApriDoc(mia.id);return}psNuova(0)}catch(err){strErr(err)}return}
  if(b.dataset.gipresa){try{await api("prog_presa",{id:+b.dataset.gipresa});toast("Programmazione presa in carico");giApri()}catch(err){strErr(err)}return}
  if(b.dataset.gidoc){const id=+b.dataset.gidoc;G.aperti.has(id)?G.aperti.delete(id):G.aperti.add(id);giRender();return}
  if(b.dataset.giprest){giPrestazione(G.P.squadre.find(s=>s.id===+b.dataset.giprest));return}});
$("giBox").addEventListener("submit",async e=>{if(e.target.id!=="giAnForm")return;e.preventDefault();const s=(S.gi.P.squadre||[])[0];
  try{await anInvia($("giAnTarga").value,$("giAnDesc").value,$("giAnFermo").checked,$("giAnFoto").files,s?s.cantiereId:0);toast("Segnalazione inviata");e.target.reset()}catch(err){strErr(err)}});

/* ================= Programmazione delle squadre (trascina e rilascia) ================= */
async function pgApri(){S.pg=S.pg||{data:iso(fromIso(oggiIso())+1),qK:"",qD:"",qR:"",aperte:new Set()};await pgCarica()}
async function pgCarica(){try{const d=await api("prog_dati",undefined,`&data=${S.pg.data}`);Object.assign(S.pg,{dati:d});if(S.pg.areaF===undefined)S.pg.areaF=d.areaUtente||""}catch(err){strErr(err);return}pgRender()}
const pgLiv=A=>A.some(a=>a.livello==="errore")?"bad":A.length?"warn":"";
const pgAvv=A=>A.length?`<div class="pg-avv">${A.map(a=>`<span class="${a.livello==="errore"?"over":"note"}">${a.livello==="errore"?"✖":"⚠"} ${esc(a.testo)}</span>`).join("")}</div>`:"";
function pgRuoloSig(c){return {preposto:"P",primo_soccorso:"PS",antincendio:"AI"}[c]||c.slice(0,2).toUpperCase()}
function pgRender(){
  const P=S.pg,D=P.dati,M=D.modifica,qK=P.qK.toLowerCase(),qD=P.qD.toLowerCase(),qR=P.qR.toLowerCase();
  const gg=new Date(P.data+"T12:00:00").toLocaleDateString("it-IT",{weekday:"long",day:"2-digit",month:"long",year:"numeric"});
  const K=(P.cerca&&qK.length>=2?P.cerca:D.cantieri).filter(k=>!qK||`${k.codice} ${k.descrizione} ${k.odl}`.toLowerCase().includes(qK));
  const Dp=D.dipendenti.filter(d=>(!qD||`${d.nome} ${d.matricola} ${d.mansione}`.toLowerCase().includes(qD))&&(!P.liberi||!d.squadre.length));
  const R=D.risorse.filter(r=>!r.padreId&&(P.senzaArea||!D.areaUtente||r.areaId)&&(!qR||`${r.codice} ${r.targa} ${r.descrizione} ${r.tipo}`.toLowerCase().includes(qR))&&(!P.liberi||!r.squadre.length)&&(P.rG?r.genere===P.rG:true));
  const drag=(k,o)=>M?`draggable="true" data-pgdrag='${esc(JSON.stringify({k,...o}))}'`:"";
  const dipNome=id=>(D.dipendenti.find(x=>x.id===id)||{}).nome||"";
  const squadra=s=>{const sel=P.sel===s.id,nomi=Object.fromEntries(D.ruoli.map(r=>[r.codice,r.nome]));
    const membri=s.membri.map(m=>{const mm=s.risorse.filter(r=>r.dipendenteId===m.dipendenteId);
      return `<tr data-pgdrop="membro" data-sid="${s.id}" data-dip="${m.dipendenteId}" class="${in_ruolo(m,"preposto")?"pg-pp":""}"><td style="width:38%"><span ${drag("dip",{id:m.dipendenteId,da:s.id})} class="pg-chip">${esc(m.nome)}</span> <span class="note">${esc(m.matricola)}</span>
        <div class="pg-ruoli">${D.ruoli.map(r=>`<button type="button" class="pg-r ${m.ruoli.includes(r.codice)?"on":""}" data-pgruolo="${r.codice}" data-sid="${s.id}" data-dip="${m.dipendenteId}" title="${esc(r.nome)}" ${M?"":"disabled"}>${pgRuoloSig(r.codice)}</button>`).join("")}</div>${pgAvv(m.avvisi)}</td>
        <td>${mm.map(r=>`<div><span ${drag("ris",{genere:r.genere,id:r.refId,da:s.id})} class="pg-chip ris">${esc(r.targa||r.codice)} <small>${esc(r.tipo||r.descrizione)}</small></span>${M?` <a href="#" data-pgrtogli="${r.genere}|${r.refId}" data-sid="${s.id}" title="togli">✕</a>`:""}${pgAvv(r.avvisi)}</div>`).join("")||`<span class="note">${M?"trascina qui il mezzo che guida":""}</span>`}</td>
        <td style="width:24px">${M?`<a href="#" data-pgmtogli="${m.dipendenteId}" data-sid="${s.id}" title="togli dalla squadra">✕</a>`:""}</td></tr>`}).join("");
    const libere=s.risorse.filter(r=>!r.dipendenteId||!s.membri.some(m=>m.dipendenteId===r.dipendenteId));
    const nE=s.nErrori,nA=[...s.avvisi,...s.membri.flatMap(m=>m.avvisi),...s.risorse.flatMap(r=>r.avvisi)].length-nE;
    return `<div class="pg-sq ${sel?"sel":""} ${s.turno}" data-pgdrop="squadra" data-sid="${s.id}">
      <div class="pg-sqh"><b class="pg-n">${s.numero}</b>
        <div style="flex:1;min-width:0" data-pgsel="${s.id}">${s.cantiere?`<b>${esc(s.cantiere.codice)}</b>${s.cantiere.odl?` <span class="note">ODL ${esc(s.cantiere.odl)}</span>`:""}<br><span class="note">${esc(s.cantiere.descrizione)}</span>`:`<span class="over">trascina qui il cantiere</span>`}</div>
        <span class="pill ${s.stato==="bozza"?"rule":s.stato==="presa"?"ok":"warn"}" title="${s.stato==="presa"?`preso in carico da ${esc(s.presaDa)} ${itDateTime(s.presaIl)}`:s.validataIl?`validato da ${esc(s.validataDa)} ${itDateTime(s.validataIl)}`:""}">${{bozza:"bozza",validata:"validata",presa:"✔ presa in carico"}[s.stato]}</span>
        ${nE?`<span class="pill bad">✖ ${nE}</span>`:""}${nA>0?`<span class="pill warn">⚠ ${nA}</span>`:""}${s.rmag?`<a href="#" class="pill ${s.rmag.stato==="evaso"?"ok":"rule"}" data-pgrm="${s.rmag.id}" title="richiesta al magazzino">📦 ${esc(s.rmag.numero)} ${esc(s.rmag.statoNome)}</a>`:""}
        ${M?`<span class="actions">${s.stato==="bozza"?`<button class="btn small primary" type="button" data-pgval="${s.id}">Valida</button>`:`<button class="btn small" type="button" data-pgrit="${s.id}">Ritira</button>`}<button class="btn small" type="button" data-pgmat="${s.id}" title="Materiale necessario: alla validazione diventa la richiesta al magazzino">📦${s.materiali.length?" "+s.materiali.length:""}</button><button class="btn small" type="button" data-pgall="${s.id}">📎${s.nAllegati?" "+s.nAllegati:""}</button><button class="btn small danger" type="button" data-pgdel="${s.id}">✕</button></span>`:""}</div>
      <div class="pg-sqb"><div class="pg-lav"><textarea data-pgdesc="${s.id}" rows="3" placeholder="descrizione dei lavori" ${M?"":"disabled"}>${esc(s.descrizione)}</textarea>
          <div style="display:flex;gap:4px"><select data-pgturno="${s.id}" ${M?"":"disabled"}>${Object.entries(D.turni).map(([k,v])=>`<option value="${k}" ${s.turno===k?"selected":""}>${esc(v)}</option>`).join("")}</select><input data-pgorario="${s.id}" value="${esc(s.orario)}" placeholder="orario" style="width:90px" ${M?"":"disabled"}></div></div>
        <div style="flex:1;min-width:0"><table class="pg-mem">${membri||`<tr><td class="note">${M?"Trascina qui le persone":"Nessuna persona"}</td></tr>`}</table>
          ${libere.length?`<div class="pg-lib"><span class="note">Mezzi e attrezzature senza conducente in squadra:</span> ${libere.map(r=>`<span ${drag("ris",{genere:r.genere,id:r.refId,da:s.id})} class="pg-chip ris">${esc(r.targa||r.codice)} <small>${esc(r.tipo||r.descrizione)}</small></span>${M?`<a href="#" data-pgrtogli="${r.genere}|${r.refId}" data-sid="${s.id}">✕</a>`:""}${pgAvv(r.avvisi)}`).join(" ")}</div>`:""}
          ${pgAvv(s.avvisi)}</div></div>
      ${P.matAperte&&P.matAperte.has(s.id)?pgMatHtml(s,M):s.materiali.length?`<div class="note" style="margin-top:4px">📦 ${s.materiali.map(m=>`${esc(m.articolo||m.descrizione)} <b>${fmtQ(m.quantita)}</b> ${esc(m.um)}`).join(" · ")}</div>`:""}
      ${P.aperte.has(s.id)?allBoxHtml("str_prog",s.id,"Documenti per la squadra (visibili al preposto)"):""}</div>`};
  $("pgBox").innerHTML=`<div class="pg-wrap">
   <div class="pg-col"><b>Cantieri</b><input type="search" id="pgQK" value="${esc(P.qK)}" placeholder="cerca codice, ODL, descrizione…"><div class="pg-list">${K.map(k=>`<div class="pg-it" ${drag("cantiere",{id:k.id})} data-pgadd="cantiere|${k.id}"><b>${esc(k.codice)}</b>${k.odl?` <span class="note">${esc(k.odl)}</span>`:""}<br><span class="note">${esc(k.descrizione)}</span></div>`).join("")||`<p class="note">Cerca il cantiere (almeno 2 caratteri).</p>`}</div></div>
   <div class="pg-col"><b>Persone</b> <span class="note">(${Dp.length})</span><input type="search" id="pgQD" value="${esc(P.qD)}" placeholder="cerca nome, matricola…"><div class="pg-list">${Dp.map(d=>`<div class="pg-it ${d.squadre.length?"usato":""}" ${drag("dip",{id:d.id})} data-pgadd="dip|${d.id}">${d.caposquadra?"★ ":""}<b>${esc(d.nome)}</b> <span class="note">${esc(d.matricola)}</span>${d.squadre.length?` <span class="pill rule">sq ${d.squadre.join(",")}</span>`:""}<br><span class="note">${esc(d.mansione)}</span></div>`).join("")}</div></div>
   <div class="pg-col"><b>Mezzi e attrezzature</b> <select id="pgRG" style="font-size:12px"><option value="">tutti</option><option value="mezzo" ${P.rG==="mezzo"?"selected":""}>mezzi</option><option value="attrezzatura" ${P.rG==="attrezzatura"?"selected":""}>attrezzature</option></select><input type="search" id="pgQR" value="${esc(P.qR)}" placeholder="cerca targa, tipo…">${D.areaUtente?`<label class="chk" style="flex-direction:row;align-items:center;margin:0;font-size:12px"><input type="checkbox" id="pgSA" ${P.senzaArea?"checked":""}> anche quelli senza area</label>`:""}<div class="pg-list">${R.slice(0,400).map(r=>`<div class="pg-it ${r.squadre.length?"usato":""}" ${drag("ris",{genere:r.genere,id:r.id})} data-pgadd="ris|${r.genere}|${r.id}">${r.genere==="mezzo"?"🚚":"🔧"} <b>${esc(r.targa||r.codice)}</b>${r.squadre.length?` <span class="pill rule">sq ${r.squadre.join(",")}</span>`:""}<br><span class="note">${esc(r.tipo)} · ${esc(r.descrizione)}</span></div>`).join("")}</div></div>
   <div class="pg-board"><div class="rowflex" style="flex-wrap:wrap;gap:6px"><h2 style="margin:0">Programmazione squadre</h2>
      <span class="actions" style="flex-wrap:wrap"><button class="btn small" type="button" data-pgg="-1">‹</button><input type="date" id="pgData" value="${esc(P.data)}"><button class="btn small" type="button" data-pgg="1">›</button>
      <label class="chk" style="flex-direction:row;align-items:center;margin:0"><input type="checkbox" id="pgLiberi" ${P.liberi?"checked":""}> solo liberi</label>
      ${M?`<button class="btn" type="button" id="pgCopia">Copia dal giorno prima</button><button class="btn" type="button" id="pgValTutte">Valida tutte</button>`:""}<button class="btn" type="button" id="pgStampa">Stampa</button>${M?`<button class="btn" type="button" id="pgRuoli">Ruoli</button>`:""}</span></div>
     <p class="note" style="margin:4px 0">${esc(gg)} · trascina un cantiere per creare la squadra, poi le persone e i mezzi (sopra la persona che lo guida). Ruoli: ${D.ruoli.map(r=>`<b>${pgRuoloSig(r.codice)}</b> ${esc(r.nome)}`).join(" · ")}. Dopo la validazione il preposto vede la squadra dallo smartphone e la prende in carico.</p>
     ${P.ruoliAperti?pgRuoliHtml():""}
     ${D.squadre.map(squadra).join("")}
     ${M?`<div class="pg-nuova" data-pgdrop="nuova">＋ Trascina qui un cantiere per una nuova squadra (o <a href="#" id="pgNuova">squadra senza cantiere</a>)</div>`:""}</div></div>`;
  allCaricaTutti($("pgBox"));
  function in_ruolo(m,c){return m.ruoli.includes(c)}
}
/* materiale necessario per l'intervento (righe di articolo): alla validazione diventa la richiesta al magazzino */
function pgMatHtml(s,M){const P=S.pg,D=P.dati,E=P.matEd[s.id];const dis=M?"":"disabled";
  return `<div class="pg-mat" style="border:2px solid var(--accent);border-radius:10px;padding:8px;margin-top:6px"><b style="font-size:13px">📦 Materiale necessario</b> <span class="note">alla validazione si crea la richiesta al magazzino, che il magazziniere trasforma in lista di prelievo e poi in BT verso il furgone del caposquadra</span>
   <table class="simple"><tr><th>Articolo di magazzino</th><th>oppure descrizione</th><th class="num">Quantità</th><th>U.M.</th><th>Note</th><th></th></tr>
   ${E.map((r,i)=>`<tr><td style="min-width:240px"><select data-pgma="${s.id}|${i}" ${dis}><option value="">—</option>${D.articoli.map(a=>`<option value="${a.id}" ${a.id===r.articoloId?"selected":""}>${esc(a.nome)}</option>`).join("")}</select></td>
     <td><input data-pgmf="${s.id}|${i}|descrizione" value="${esc(r.descrizione||"")}" ${r.articoloId?"disabled":""} ${dis}></td><td><input data-pgmf="${s.id}|${i}|quantita" inputmode="decimal" value="${r.quantita!=null?esc(String(r.quantita).replace(".",",")):""}" style="width:80px;text-align:right" ${dis}></td>
     <td><input data-pgmf="${s.id}|${i}|um" value="${esc(r.um||"")}" style="width:55px" ${dis}></td><td><input data-pgmf="${s.id}|${i}|note" value="${esc(r.note||"")}" ${dis}></td><td>${M?`<button class="btn small danger" type="button" data-pgmdel="${s.id}|${i}">✕</button>`:""}</td></tr>`).join("")}</table>
   ${M?`<div class="actions" style="justify-content:flex-start"><button class="btn small" type="button" data-pgmadd="${s.id}">+ Articolo</button><span style="flex:1"></span><button class="btn small" type="button" data-pgmchiudi="${s.id}">Chiudi</button><button class="btn small primary" type="button" data-pgmsalva="${s.id}">Salva materiale</button></div>`:""}
   ${s.rmag&&s.rmag.stato!=="richiesta"?`<p class="over" style="margin:4px 0">La richiesta al magazzino ${esc(s.rmag.numero)} è già ${esc(s.rmag.statoNome.toLowerCase())}: le modifiche vanno comunicate al magazzino.</p>`:""}</div>`}
function pgMatLeggi(sid){const E=S.pg.matEd[sid];if(!E)return;document.querySelectorAll(`[data-pgma^="${sid}|"]`).forEach(x=>{const i=+x.dataset.pgma.split("|")[1];E[i].articoloId=+x.value||0});
  document.querySelectorAll(`[data-pgmf^="${sid}|"]`).forEach(x=>{const[,i,f]=x.dataset.pgmf.split("|");E[+i][f]=f==="quantita"?(x.value.trim()===""?null:parseImp(x.value)):x.value})}
function pgRuoliHtml(){const D=S.pg.dati,R=S.pg.ruoliEd||(S.pg.ruoliEd=clone(D.ruoli));
  return `<div class="card" style="border:2px solid var(--accent);margin:6px 0;max-width:none"><b>Ruoli di sicurezza della squadra</b><p class="note">Per ogni ruolo: gli attestati che servono (basta uno dei tipi indicati, valido alla data). Il preposto è obbligatorio ed è unico.</p>
   <table class="simple">${R.map((r,i)=>`<tr><td style="width:180px"><input data-pgrn="${i}" value="${esc(r.nome)}" ${r.codice==="preposto"?"readonly":""}></td><td><div class="flchk">${D.tipiDoc.map(t=>`<label class="chk" style="flex-direction:row;font-size:12px"><input type="checkbox" data-pgrt="${i}" value="${esc(t.codice)}" ${r.tipi.includes(t.codice)?"checked":""}> ${esc(t.nome)}</label>`).join("")}</div></td>
     <td style="white-space:nowrap"><label class="chk" style="flex-direction:row"><input type="checkbox" data-pgrr="${i}" ${r.richiesto?"checked":""}> obbligatorio</label></td><td>${r.codice!=="preposto"?`<button class="btn small danger" type="button" data-pgrdel="${i}">✕</button>`:""}</td></tr>`).join("")}</table>
   <div class="actions"><button class="btn small" type="button" id="pgRAdd">+ Ruolo</button><span style="flex:1"></span><button class="btn" type="button" id="pgRChiudi">Chiudi</button><button class="btn primary" type="button" id="pgRSalva">Salva</button></div></div>`}
function pgRuoliLeggi(){const R=S.pg.ruoliEd;R.forEach((r,i)=>{const n=document.querySelector(`[data-pgrn="${i}"]`);if(n)r.nome=n.value;r.tipi=[...document.querySelectorAll(`[data-pgrt="${i}"]:checked`)].map(x=>x.value);const q=document.querySelector(`[data-pgrr="${i}"]`);if(q)r.richiesto=q.checked?1:0})}
async function pgValida(ids){try{const r=await api("prog_valida",{ids});const nm=S.pg.dati.squadre.filter(s=>ids.includes(s.id)&&s.materiali.length).length;
  toast(`${r.n} squadre validate${nm?`: ${nm} richieste al magazzino`:""}`+(r.avvisi&&r.avvisi.length?"\n"+r.avvisi.join("\n"):""),r.avvisi&&r.avvisi.length?9000:4000);await pgCarica()}catch(err){strErr(err)}}
async function pgAzione(a,body,msg){try{await api(a,body);if(msg)toast(msg);await pgCarica()}catch(err){strErr(err)}}
async function pgDrop(o,t){const P=S.pg,sid=+t.dataset.sid||0,dip=+t.dataset.dip||0;
  if(o.k==="cantiere"){if(t.dataset.pgdrop==="nuova")return pgAzione("prog_squadra_salva",{data:P.data,cantiereId:o.id},"Squadra creata");
    const s=P.dati.squadre.find(x=>x.id===sid);if(s)return pgAzione("prog_squadra_salva",{id:sid,cantiereId:o.id,descrizione:s.descrizione,turno:s.turno,orario:s.orario,note:s.note})}
  if(!sid)return;
  if(o.k==="dip")return pgAzione("prog_membro",{squadraId:sid,dipendenteId:o.id,daSquadraId:o.da||0});
  if(o.k==="ris")return pgAzione("prog_risorsa",dip?{squadraId:sid,genere:o.genere,refId:o.id,dipendenteId:dip,daSquadraId:o.da||0}:{squadraId:sid,genere:o.genere,refId:o.id,daSquadraId:o.da||0})}
$("pgBox").addEventListener("dragstart",e=>{const x=e.target.closest("[data-pgdrag]");if(!x)return;e.dataTransfer.setData("text/plain",x.dataset.pgdrag);e.dataTransfer.effectAllowed="move"});
$("pgBox").addEventListener("dragover",e=>{const t=e.target.closest("[data-pgdrop]");if(!t)return;e.preventDefault();document.querySelectorAll(".pg-over").forEach(x=>x.classList.remove("pg-over"));t.classList.add("pg-over")});
$("pgBox").addEventListener("dragleave",e=>{const t=e.target.closest("[data-pgdrop]");if(t&&!t.contains(e.relatedTarget))t.classList.remove("pg-over")});
$("pgBox").addEventListener("drop",e=>{const t=e.target.closest("[data-pgdrop]");if(!t)return;e.preventDefault();t.classList.remove("pg-over");let o;try{o=JSON.parse(e.dataTransfer.getData("text/plain"))}catch(_){return}
  // un mezzo lasciato sulla riga della persona: guidato da lei; altrove nella squadra: senza conducente
  pgDrop(o,t)});
$("pgBox").addEventListener("input",e=>{const t=e.target,P=S.pg;if(t.id==="pgQK"){P.qK=t.value;clearTimeout(P.tk);P.tk=setTimeout(async()=>{if(P.qK.length>=2){try{P.cerca=(await api("prog_cantieri",undefined,`&q=${encodeURIComponent(P.qK)}`)).cantieri}catch(_){}}else P.cerca=null;pgRender();const x=$("pgQK");x.focus();x.setSelectionRange(x.value.length,x.value.length)},300);return}
  if(t.id==="pgQD"||t.id==="pgQR"){P[t.id==="pgQD"?"qD":"qR"]=t.value;clearTimeout(P.tk);P.tk=setTimeout(()=>{pgRender();const x=$(t.id);x.focus();x.setSelectionRange(x.value.length,x.value.length)},250)}});
$("pgBox").addEventListener("change",e=>{const t=e.target,P=S.pg;
  if(t.dataset.pgma){const[sid,i]=t.dataset.pgma.split("|").map(Number);pgMatLeggi(sid);const r=P.matEd[sid][i],a=P.dati.articoli.find(x=>x.id===r.articoloId);if(a){r.um=a.um||r.um;r.descrizione=""}pgRender();return}
  if(t.dataset.pgmf)return;
  if(t.id==="pgData"){P.data=t.value;pgCarica();return}if(t.id==="pgLiberi"){P.liberi=t.checked;pgRender();return}if(t.id==="pgRG"){P.rG=t.value;pgRender();return}if(t.id==="pgSA"){P.senzaArea=t.checked;pgRender();return}
  const sid=+(t.dataset.pgdesc||t.dataset.pgturno||t.dataset.pgorario||0);if(sid){const s=P.dati.squadre.find(x=>x.id===sid);
    pgAzione("prog_squadra_salva",{id:sid,cantiereId:s.cantiereId,descrizione:document.querySelector(`[data-pgdesc="${sid}"]`).value,turno:document.querySelector(`[data-pgturno="${sid}"]`).value,orario:document.querySelector(`[data-pgorario="${sid}"]`).value,note:s.note})}});
$("pgBox").addEventListener("click",async e=>{const b=e.target.closest("button,a,[data-pgadd],[data-pgsel]");if(!b)return;const P=S.pg,D=P.dati;
  if(b.dataset.pgg){P.data=iso(fromIso(P.data)+(+b.dataset.pgg));pgCarica();return}
  if(b.dataset.pgsel){P.sel=P.sel===+b.dataset.pgsel?0:+b.dataset.pgsel;pgRender();return}
  if(b.dataset.pgadd&&D.modifica){if(!P.sel){if(b.dataset.pgadd.startsWith("cantiere|")){pgDrop({k:"cantiere",id:+b.dataset.pgadd.split("|")[1]},{dataset:{pgdrop:"nuova"}});return}toast("Seleziona prima una squadra (clic sul suo cantiere) o trascina l'elemento.");return}
    const p=b.dataset.pgadd.split("|");const t={dataset:{sid:P.sel,pgdrop:"squadra"}};if(p[0]==="cantiere")pgDrop({k:"cantiere",id:+p[1]},t);else if(p[0]==="dip")pgDrop({k:"dip",id:+p[1]},t);else pgDrop({k:"ris",genere:p[1],id:+p[2]},t);return}
  if(b.id==="pgNuova"){e.preventDefault();pgAzione("prog_squadra_salva",{data:P.data},"Squadra creata");return}
  if(b.dataset.pgruolo){const sid=+b.dataset.sid,dip=+b.dataset.dip,s=D.squadre.find(x=>x.id===sid),m=s.membri.find(x=>x.dipendenteId===dip);const r=b.dataset.pgruolo;
    const ruoli=m.ruoli.includes(r)?m.ruoli.filter(x=>x!==r):[...m.ruoli,r];pgAzione("prog_membro",{squadraId:sid,dipendenteId:dip,ruoli});return}
  if(b.dataset.pgmtogli){e.preventDefault();pgAzione("prog_membro",{squadraId:+b.dataset.sid,dipendenteId:+b.dataset.pgmtogli,azione:"togli"});return}
  if(b.dataset.pgrtogli){e.preventDefault();const[g,id]=b.dataset.pgrtogli.split("|");pgAzione("prog_risorsa",{squadraId:+b.dataset.sid,genere:g,refId:+id,azione:"togli"});return}
  if(b.dataset.pgval){const s=D.squadre.find(x=>x.id===+b.dataset.pgval);if(s.nErrori&&!(await ask(`Nella squadra ${s.numero} ci sono ${s.nErrori} incongruenze (documenti scaduti o mancanti). Validare comunque?`,"Valida")))return;pgValida([s.id]);return}
  if(b.id==="pgValTutte"){const L=D.squadre.filter(s=>s.stato==="bozza");if(!L.length){toast("Nessuna squadra in bozza");return}const nE=L.reduce((a,s)=>a+s.nErrori,0);
    if(!(await ask(`Validare ${L.length} squadre?${nE?` Ci sono ${nE} incongruenze.`:""}`,"Valida")))return;pgValida(L.map(s=>s.id));return}
  if(b.dataset.pgrit){pgAzione("prog_valida",{ids:[+b.dataset.pgrit],annulla:1},"Validazione ritirata");return}
  if(b.dataset.pgdel){if(!(await ask("Eliminare la squadra?","Elimina")))return;pgAzione("prog_squadra_elimina",{id:+b.dataset.pgdel});return}
  if(b.dataset.pgrm){e.preventDefault();S.md=S.md||{F:{stato:"aperti"},ed:null};S.md.apri={id:+b.dataset.pgrm};showView("strdoc");return}
  if(b.dataset.pgmat){const id=+b.dataset.pgmat;P.matAperte=P.matAperte||new Set();P.matEd=P.matEd||{};if(P.matAperte.has(id)){P.matAperte.delete(id)}else{const s=D.squadre.find(x=>x.id===id);P.matEd[id]=clone(s.materiali);if(!P.matEd[id].length)P.matEd[id].push({articoloId:0,descrizione:"",quantita:null,um:"",note:""});P.matAperte.add(id)}pgRender();return}
  if(b.dataset.pgmadd){const id=+b.dataset.pgmadd;pgMatLeggi(id);P.matEd[id].push({articoloId:0,descrizione:"",quantita:null,um:"",note:""});pgRender();return}
  if(b.dataset.pgmdel){const[id,i]=b.dataset.pgmdel.split("|").map(Number);pgMatLeggi(id);P.matEd[id].splice(i,1);pgRender();return}
  if(b.dataset.pgmchiudi){P.matAperte.delete(+b.dataset.pgmchiudi);pgRender();return}
  if(b.dataset.pgmsalva){const id=+b.dataset.pgmsalva;pgMatLeggi(id);try{const r=await api("prog_materiali_salva",{squadraId:id,righe:P.matEd[id]});P.matAperte.delete(id);toast(`Materiale salvato (${r.n} righe)`);await pgCarica()}catch(err){strErr(err)}return}
  if(b.dataset.pgall){const id=+b.dataset.pgall;P.aperte.has(id)?P.aperte.delete(id):P.aperte.add(id);pgRender();return}
  if(b.id==="pgCopia"){const da=iso(fromIso(P.data)-1);if(!(await ask(`Copiare le squadre del ${itDate(da)} sul ${itDate(P.data)}?`,"Copia")))return;pgAzione("prog_copia",{da,a:P.data},"Squadre copiate");return}
  if(b.id==="pgStampa"){window.open(`api.php?a=prog_stampa&data=${P.data}`,"_blank");return}
  if(b.id==="pgRuoli"){P.ruoliAperti=!P.ruoliAperti;P.ruoliEd=null;pgRender();return}if(b.id==="pgRChiudi"){P.ruoliAperti=false;pgRender();return}
  if(b.id==="pgRAdd"){pgRuoliLeggi();P.ruoliEd.push({codice:"",nome:"Nuovo ruolo",tipi:[],richiesto:0,unico:0});pgRender();return}
  if(b.dataset.pgrdel){pgRuoliLeggi();P.ruoliEd.splice(+b.dataset.pgrdel,1);pgRender();return}
  if(b.id==="pgRSalva"){pgRuoliLeggi();try{await api("prog_ruoli_salva",{ruoli:P.ruoliEd});P.ruoliAperti=false;toast("Ruoli salvati");pgCarica()}catch(err){strErr(err)}return}});

/* ================= Anomalie dei mezzi (PC) ================= */
async function anApri(){S.an=S.an||{stato:"aperte"};try{S.an.dati=await api("anom_dati",undefined,`&stato=${S.an.stato}`)}catch(err){strErr(err);return}anRender()}
function anRender(){const A=S.an,D=A.dati,M=D.modifica,q=(A.q||"").toLowerCase();
  const L=D.anomalie.filter(a=>!q||`${a.targa} ${a.mezzo} ${a.descrizione} ${a.segnalatoDa} ${a.area} ${a.cantiere}`.toLowerCase().includes(q));
  $("anBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Anomalie dei mezzi</h2><button class="btn primary" type="button" id="anNuova">+ Segnala</button></div>
   <p class="note">Segnalazioni dei capi cantiere e capisquadra (anche da smartphone, con le foto). Un mezzo «fermo» compare come errore nella programmazione delle squadre finché l'anomalia non è risolta.</p>
   <div class="actions" style="justify-content:flex-start;gap:6px;margin:6px 0"><select id="anStato"><option value="aperte" ${A.stato==="aperte"?"selected":""}>aperte e in lavorazione</option>${Object.entries(D.stati).map(([k,v])=>`<option value="${k}" ${A.stato===k?"selected":""}>${esc(v)}</option>`).join("")}<option value="tutte" ${A.stato==="tutte"?"selected":""}>tutte</option></select><input type="search" id="anQ" value="${esc(A.q||"")}" placeholder="cerca targa, descrizione…"><span class="note">${L.length} segnalazioni</span></div>
   ${A.nuova?anFormHtml():""}
   <table class="list"><thead><tr><th>Data</th><th>Mezzo</th><th>Problema</th><th>Segnalata da</th><th>Stato</th><th></th></tr></thead><tbody>
   ${L.map(a=>`<tr class="click" data-an="${a.id}" style="${a.fermo&&a.stato!=="risolta"?"background:#fdecea":""}"><td>${itDateTime(a.creato)}</td><td><b>${esc(a.targa)}</b><br><span class="note">${esc(a.mezzo)}${a.area?` · ${esc(a.area)}`:""}</span></td><td>${a.fermo?'<span class="pill bad">fermo</span>':""}${esc(a.descrizione)}${a.nFoto?` <span class="note">📷 ${a.nFoto}</span>`:""}</td><td>${esc(a.segnalatoDa)}${a.cantiere?`<br><span class="note">${esc(a.cantiere)}</span>`:""}</td>
     <td><span class="pill ${a.stato==="risolta"?"ok":a.stato==="in_carico"?"warn":"bad"}">${esc(D.stati[a.stato])}</span>${a.gestitoDa?`<br><span class="note">${esc(a.gestitoDa)} ${itDateTime(a.gestitoIl)}</span>`:""}</td><td></td></tr>
     ${A.aperta===a.id?`<tr><td colspan="6" style="background:#f6f9fb"><div class="frm">${M?`<label>Stato<select id="anSt">${Object.entries(D.stati).map(([k,v])=>`<option value="${k}" ${a.stato===k?"selected":""}>${esc(v)}</option>`).join("")}</select></label><label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="anFermo" ${a.fermo?"checked":""}> mezzo fermo (non utilizzabile)</label>
       <label class="wide">Note di gestione (officina, intervento)<textarea id="anNote" rows="2">${esc(a.noteGestione)}</textarea></label><div class="actions wide"><button class="btn danger" type="button" data-andel="${a.id}">Elimina</button><button class="btn primary" type="button" data-ansalva="${a.id}">Salva</button></div>`:`<p class="wide">${esc(a.noteGestione)}</p>`}
       ${allBoxHtml("str_anomalia",a.id,"Foto e documenti")}</div></td></tr>`:""}`).join("")||`<tr><td colspan="6" class="empty">Nessuna segnalazione.</td></tr>`}</tbody></table></div>`;
  allCaricaTutti($("anBox"))}
function anFormHtml(){return `<form id="anForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><label>Targa<input id="anTarga" required placeholder="es. GM 544 GA" style="text-transform:uppercase"></label>
  <label class="chk" style="flex-direction:row;align-items:center"><input type="checkbox" id="anFermoN"> il mezzo non è utilizzabile (fermo)</label><label class="wide">Descrizione del problema<textarea id="anDesc" rows="3" required></textarea></label>
  <label class="wide">Foto<input type="file" id="anFoto" accept="image/*" capture="environment" multiple></label><div class="actions wide"><button class="btn" type="button" id="anAnn">Annulla</button><button class="btn primary" type="submit">Invia segnalazione</button></div></form>`}
async function anInvia(targa,desc,fermo,files,cantiereId){const r=await api("anom_salva",{targa,descrizione:desc,fermo:fermo?1:0,cantiereId:cantiereId||0});if(files&&files.length)await caricaFile("str_anomalia",r.id,files);return r}
$("anBox").addEventListener("click",async e=>{const b=e.target.closest("button,tr");if(!b)return;const A=S.an;
  if(b.id==="anNuova"){A.nuova=!A.nuova;anRender();return}if(b.id==="anAnn"){A.nuova=false;anRender();return}
  if(b.dataset.an){A.aperta=A.aperta===+b.dataset.an?0:+b.dataset.an;anRender();return}
  if(b.dataset.ansalva){try{await api("anom_salva",{id:+b.dataset.ansalva,stato:$("anSt").value,fermo:$("anFermo").checked?1:0,noteGestione:$("anNote").value});toast("Salvato");anApri()}catch(err){strErr(err)}return}
  if(b.dataset.andel){if(!(await ask("Eliminare la segnalazione?","Elimina")))return;try{await api("anom_elimina",{id:+b.dataset.andel});A.aperta=0;anApri()}catch(err){strErr(err)}}});
$("anBox").addEventListener("change",e=>{if(e.target.id==="anStato"){S.an.stato=e.target.value;anApri()}});
$("anBox").addEventListener("input",e=>{if(e.target.id==="anQ"){S.an.q=e.target.value;clearTimeout(S.an.t);S.an.t=setTimeout(()=>{anRender();const x=$("anQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)},250)}});
$("anBox").addEventListener("submit",async e=>{if(e.target.id!=="anForm")return;e.preventDefault();try{await anInvia($("anTarga").value,$("anDesc").value,$("anFermoN").checked,$("anFoto").files);toast("Segnalazione inviata");S.an.nuova=false;anApri()}catch(err){strErr(err)}});

/* ================= Schede di sicurezza «3 minuti» (elenco, PDF, invio) ================= */
async function scApri(){S.sc=S.sc||{dal:iso(fromIso(oggiIso())-30),al:oggiIso(),sel:new Set()};try{S.sc.dati=await api("sic_elenco",undefined,`&dal=${S.sc.dal}&al=${S.sc.al}`)}catch(err){strErr(err);return}scRender()}
function scRender(){const C=S.sc,D=C.dati,q=(C.q||"").toLowerCase();
  const L=D.schede.filter(x=>(!q||`${x.dipendente} ${x.cantiere} ${x.titolo}`.toLowerCase().includes(q))&&(!C.mod||x.modulo===C.mod)&&(!C.no||x.nNo));
  const tutti=L.length&&L.every(x=>C.sel.has(x.id));
  $("scBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Schede di sicurezza «3 minuti»</h2><span class="actions"><button class="btn" type="button" id="scPdf" ${C.sel.size?"":"disabled"}>PDF delle selezionate (${C.sel.size})</button><button class="btn primary" type="button" id="scMail" ${C.sel.size?"":"disabled"}>Invia per email</button></span></div>
   <p class="note">Schede compilate dai capisquadra alla timbratura di inizio («3 minuti per la sicurezza» e checklist) e di fine (3ª fase). Il PDF ricostruisce i moduli cartacei con le risposte date: si stampa o si invia.</p>
   <div class="actions" style="justify-content:flex-start;gap:6px;margin:6px 0;flex-wrap:wrap"><label>Dal <input type="date" id="scDal" value="${esc(C.dal)}"></label><label>al <input type="date" id="scAl" value="${esc(C.al)}"></label>
    <select id="scMod"><option value="">tutti i moduli</option><option value="3minuti" ${C.mod==="3minuti"?"selected":""}>3 minuti per la sicurezza</option><option value="checklist" ${C.mod==="checklist"?"selected":""}>Checklist 3 minuti</option><option value="checklist3" ${C.mod==="checklist3"?"selected":""}>Checklist 3ª fase</option></select>
    <label class="chk" style="flex-direction:row;align-items:center;margin:0"><input type="checkbox" id="scNo" ${C.no?"checked":""}> solo con risposte NO</label><input type="search" id="scQ" value="${esc(C.q||"")}" placeholder="cerca caposquadra, cantiere…"><span class="note">${L.length} schede</span></div>
   ${C.mail?`<div class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><label class="wide">A (più indirizzi separati da virgola)<input id="scA" type="email" multiple></label><label class="wide">Messaggio<textarea id="scMsg" rows="2"></textarea></label><div class="actions wide"><button class="btn" type="button" id="scMailAnn">Annulla</button><button class="btn primary" type="button" id="scMailVai">Invia ${C.sel.size} schede</button></div></div>`:""}
   <table class="list"><thead><tr><th><input type="checkbox" id="scTutti" ${tutti?"checked":""}></th><th>Data e ora</th><th>Modulo</th><th>Compilata da</th><th>Cantiere</th><th>Esito</th><th></th></tr></thead><tbody>
   ${L.map(x=>`<tr><td><input type="checkbox" data-scsel="${x.id}" ${C.sel.has(x.id)?"checked":""}></td><td>${itDate(x.data)} ${esc(x.ora)}</td><td>${esc(x.titolo)}</td><td><b>${esc(x.dipendente)}</b>${x.firma&&x.firma!==x.dipendente?`<br><span class="note">firma: ${esc(x.firma)}</span>`:""}</td><td>${esc(x.cantiere)}${x.prestazione?`<br><a href="#" class="note" data-scps="${x.prestazione.id}">prestazione ${esc(x.prestazione.numero)}</a>`:""}</td>
     <td>${x.nNo?`<span class="pill bad">${x.nNo} NO</span>`:'<span class="pill ok">ok</span>'}</td><td><a href="api.php?a=sic_pdf&ids=${x.id}" target="_blank" rel="noopener">PDF</a></td></tr>`).join("")||`<tr><td colspan="7" class="empty">Nessuna scheda nel periodo.</td></tr>`}</tbody></table></div>`;
  C.vis=L}
$("scBox").addEventListener("change",e=>{const t=e.target,C=S.sc;
  if(t.id==="scDal"||t.id==="scAl"){C[t.id==="scDal"?"dal":"al"]=t.value;scApri();return}if(t.id==="scMod"){C.mod=t.value;scRender();return}if(t.id==="scNo"){C.no=t.checked;scRender();return}
  if(t.id==="scTutti"){C.vis.forEach(x=>t.checked?C.sel.add(x.id):C.sel.delete(x.id));scRender();return}if(t.dataset.scsel){t.checked?C.sel.add(+t.dataset.scsel):C.sel.delete(+t.dataset.scsel);scRender()}});
$("scBox").addEventListener("input",e=>{if(e.target.id==="scQ"){S.sc.q=e.target.value;clearTimeout(S.sc.t);S.sc.t=setTimeout(()=>{scRender();const x=$("scQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)},250)}});
$("scBox").addEventListener("click",async e=>{const b=e.target.closest("button,a");if(!b)return;const C=S.sc;
  if(b.dataset.scps){e.preventDefault();psApriDoc(+b.dataset.scps);return}
  if(b.id==="scPdf"){window.open(`api.php?a=sic_pdf&ids=${[...C.sel].join(",")}`,"_blank");return}
  if(b.id==="scMail"){C.mail=true;scRender();return}if(b.id==="scMailAnn"){C.mail=false;scRender();return}
  if(b.id==="scMailVai"){b.disabled=true;try{await api("sic_invia",{ids:[...C.sel],email:$("scA").value,messaggio:$("scMsg").value});toast("Schede inviate");C.mail=false;scRender()}catch(err){strErr(err);b.disabled=false}}});

/* ================= Control room: verifica delle ore ================= */
async function crApri(){S.cr=S.cr||{data:iso(fromIso(oggiIso())-1),sel:{}};try{S.cr.dati=await api("cr_verifica",undefined,`&data=${S.cr.data}`)}catch(err){strErr(err);return}S.cr.sel={};crRender()}
function crRender(){const C=S.cr,P=C.dati,M=P.modifica,cf=P.config;
  const ore=v=>v==null?"—":fmtQ(v);
  const riga=(r,i)=>{const s=C.sel[i]||(r.scelta?{fonte:r.scelta.fonte,ore:r.scelta.ore}:r.coincide?{fonte:r.prestazione?"prestazione":"timbrature",ore:r.prestazione?r.prestazione.ore:r.timbrature.nette}:null);
    const opz=(f,v,lab)=>v==null?"":`<label class="chk" style="flex-direction:row;font-size:12.5px"><input type="radio" name="cr${i}" data-crf="${i}" value="${f}" data-v="${v}" ${s&&s.fonte===f?"checked":""} ${M?"":"disabled"}> ${lab} <b>${fmtQ(v)}</b></label>`;
    const t=r.timbrature,g=r.gps;
    return `<tr style="${r.scelta?"background:#eef8f1":r.coincide?"":"background:#fff7e6"}"><td><b>${esc(r.nome)}</b><br><span class="note">${esc(r.matricola)}</span></td><td class="note">${esc(r.cantiere||"—")}</td>
     <td class="num">${r.prestazione?`<b>${ore(r.prestazione.ore)}</b><br>${r.prestazione.documenti.map(d=>`<a href="#" data-crps="${d.id}" class="note">${esc(d.numero)}</a>`).join(" ")}`:"—"}</td>
     <td>${t?`${esc(t.inizio||"?")}–${esc(t.fine||(t.aperta?"aperta":"?"))}<br><span class="note">lorde ${ore(t.lorde)}${t.pausa?` − pausa ${fmtQ(t.pausa)}`:""} = </span><b>${ore(t.nette)}</b>${t.fuori?` <span class="over" title="${esc(t.dettaglio.filter(x=>x.esito!=="ok").map(x=>`${x.tipo} ${x.ora}: ${x.esito}${x.distanza!=null?" "+x.distanza+" m da "+x.luogo:""}`).join("\n"))}">⚠ luogo</span>`:""}`:"—"}</td>
     <td>${g&&g.righe.length?`${g.righe.map(x=>`${esc(x.mezzo)} ${esc(x.inizio)}–${esc(x.fine)}${x.km!=null?` · ${fmtQ(x.km)} km`:""}`).join("<br>")}<br><span class="note">ore ${ore(g.ore)}${g.pausa?` − ${fmtQ(g.pausa)}`:""} = </span><b>${ore(g.nette)}</b>`:"—"}</td>
     <td>${r.coincide?'<span class="pill ok">coincidono</span>':'<span class="pill warn">da scegliere</span>'}${r.scelta?`<br><span class="note">scelte ${fmtQ(r.scelta.ore)} (${esc(r.scelta.fonte)}) · ${esc(r.scelta.da)}</span>`:""}</td>
     <td style="min-width:230px">${opz("prestazione",r.prestazione&&r.prestazione.ore,"prestazione")}${opz("timbrature",t&&t.nette,"timbrature")}${opz("gps",g&&g.nette,"GPS mezzo")}
       <label class="chk" style="flex-direction:row;font-size:12.5px"><input type="radio" name="cr${i}" data-crf="${i}" value="manuale" ${s&&s.fonte==="manuale"?"checked":""} ${M?"":"disabled"}> altro <input data-crm="${i}" inputmode="decimal" value="${s&&s.fonte==="manuale"?esc(String(s.ore).replace(".",",")):""}" style="width:60px" ${M?"":"disabled"}></label>
       ${r.scelta&&M?`<a href="#" class="note" data-crtogli="${i}">togli la scelta</a>`:""}</td></tr>`};
  const nDa=P.righe.filter(r=>!r.scelta).length,nCo=P.righe.filter(r=>!r.scelta&&r.coincide).length;
  $("crBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex" style="flex-wrap:wrap;gap:8px"><h2 style="margin:0">Control room: verifica delle ore</h2>
    <span class="actions">${M?`<button class="btn" type="button" id="crRec">📡 Collegamento Record</button><button class="btn" type="button" id="crGps">Importa GPS da file</button><button class="btn" type="button" id="crCfg">⚙ Parametri</button>`:""}</span></div>
   <p class="note">Per ogni dipendente: ore del documento prestazione, ore dalle timbrature (pausa di ${fmtQ(cf.pausa)} h tolta oltre ${fmtQ(cf.sogliaPausa)} h) e ore del mezzo dal GPS. Se coincidono (scarto ≤ ${fmtQ(cf.tolleranza)} h) basta confermare; altrimenti scegli le ore giuste: valgono per presenze, paghe e costi del cantiere.</p>
   ${C.cfgAperta?`<form id="crCfgForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><label>Raggio di tolleranza della posizione (m)<input id="crRag" value="${cf.raggio}"></label><label>Pausa automatica oltre (ore)<input id="crSog" value="${String(cf.sogliaPausa).replace(".",",")}"></label><label>Ore di pausa<input id="crPau" value="${String(cf.pausa).replace(".",",")}"></label><label>Scarto tollerato tra le fonti (ore)<input id="crTol" value="${String(cf.tolleranza).replace(".",",")}"></label><div class="actions wide"><button class="btn" type="button" id="crCfgChiudi">Chiudi</button><button class="btn primary" type="submit">Salva</button></div></form>`:""}
   ${C.recAperta?crRecHtml():""}
   ${C.gpsAperta?`<div style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><b>Importa i dati GPS dei mezzi</b><p class="note">File Excel o CSV esportato dal software GPS (Record): servono le colonne targa, data, ora di inizio, ora di fine; facoltative km e autista. Il mezzo si riconosce dalla targa, il dipendente dal nome dell'autista (cognome nome).</p>
     <input type="file" id="crGpsF" accept=".xlsx,.xls,.csv"> <button class="btn primary" type="button" id="crGpsVai">Importa</button> <button class="btn" type="button" id="crGpsChiudi">Chiudi</button><p class="note" id="crGpsEs"></p></div>`:""}
   <div class="frm" style="display:flex;gap:10px;align-items:end;padding:0;margin:8px 0"><label>Giorno<input type="date" id="crData" value="${esc(C.data)}"></label><button class="btn small" type="button" data-crg="-1">‹</button><button class="btn small" type="button" data-crg="1">›</button>
    <span class="note">${P.righe.length} righe · ${nDa} da confermare (${nCo} coincidenti)</span>${M?`<span class="actions"><button class="btn" type="button" id="crConfCo" ${nCo?"":"disabled"}>Conferma le coincidenti</button><button class="btn primary" type="button" id="crSalva">Salva le scelte</button></span>`:""}</div>
   <div style="overflow:auto"><table class="list"><thead><tr><th>Dipendente</th><th>Cantiere</th><th class="num">Prestazione</th><th>Timbrature</th><th>GPS mezzo</th><th>Stato</th><th>Ore da usare</th></tr></thead><tbody>${P.righe.map(riga).join("")||`<tr><td colspan="7" class="note">Nessun dato per il giorno.</td></tr>`}</tbody></table></div></div>`}
function crLeggi(){const C=S.cr;document.querySelectorAll("[data-crf]:checked").forEach(x=>{const i=+x.dataset.crf,f=x.value;const mi=document.querySelector(`[data-crm="${i}"]`);if(f==="manuale"&&(!mi||mi.value.trim()===""))return;const v=f==="manuale"?parseImp(mi.value):+x.dataset.v;C.sel[i]={fonte:f,ore:v}})}
async function crSalva(righe){if(!righe.length){toast("Nessuna riga da salvare");return}try{const r=await api("cr_scelte_salva",{data:S.cr.data,righe});toast(`${r.n} righe salvate`);crApri()}catch(err){strErr(err)}}
$("crBox").addEventListener("click",async e=>{const b=e.target.closest("button,a");if(!b||!S.cr)return;const C=S.cr,P=C.dati;
  if(b.dataset.crg){C.data=iso(fromIso(C.data)+(+b.dataset.crg));crApri();return}
  if(b.dataset.crps){e.preventDefault();psApriDoc(+b.dataset.crps);return}
  if(b.id==="crCfg"){C.cfgAperta=!C.cfgAperta;crRender();return}if(b.id==="crCfgChiudi"){C.cfgAperta=false;crRender();return}
  if(b.id==="crGps"){C.gpsAperta=!C.gpsAperta;crRender();return}if(b.id==="crGpsChiudi"){C.gpsAperta=false;crRender();return}
  if(b.id==="crGpsVai"){crGpsImporta();return}
  if(b.id==="crRec"){C.recAperta=!C.recAperta;if(C.recAperta&&!C.rec){try{C.rec=(await api("rec_cfg")).config}catch(err){strErr(err);C.recAperta=false;return}}crRender();return}
  if(b.id==="crRecChiudi"){C.recAperta=false;crRender();return}
  if(b.id==="crRecProva"){crRecProva();return}if(b.id==="crRecSync"){crRecSync();return}
  if(b.dataset.crtogli){e.preventDefault();const r=P.righe[+b.dataset.crtogli];crSalva([{dipendenteId:r.dipendenteId,cantiereId:r.cantiereId,togli:1}]);return}
  if(b.id==="crConfCo"){crSalva(P.righe.filter(r=>!r.scelta&&r.coincide).map(r=>({dipendenteId:r.dipendenteId,cantiereId:r.cantiereId,ore:r.prestazione?r.prestazione.ore:r.timbrature.nette,fonte:r.prestazione?"prestazione":"timbrature",inizio:r.timbrature?r.timbrature.inizio:"",fine:r.timbrature?r.timbrature.fine:"",pausa:r.timbrature?r.timbrature.pausa:0})));return}
  if(b.id==="crSalva"){crLeggi();const R=Object.entries(C.sel).filter(([i,s])=>s&&s.ore!=null&&!isNaN(s.ore)).map(([i,s])=>{const r=P.righe[+i];return {dipendenteId:r.dipendenteId,cantiereId:r.cantiereId,ore:s.ore,fonte:s.fonte,inizio:r.timbrature?r.timbrature.inizio:"",fine:r.timbrature?r.timbrature.fine:"",pausa:s.fonte==="timbrature"&&r.timbrature?r.timbrature.pausa:0}});crSalva(R);return}});
$("crBox").addEventListener("change",e=>{const t=e.target;if(!S.cr)return;if(t.id==="crData"){S.cr.data=t.value;crApri();return}if(t.dataset.crf||t.dataset.crm){crLeggi()}});
$("crBox").addEventListener("submit",async e=>{if(e.target.id==="crRecForm"){e.preventDefault();crRecSalva();return}if(e.target.id!=="crCfgForm")return;e.preventDefault();try{await api("cr_cfg_salva",{raggio:+$("crRag").value,sogliaPausa:$("crSog").value,pausa:$("crPau").value,tolleranza:$("crTol").value});S.cr.cfgAperta=false;toast("Parametri salvati");crApri()}catch(err){strErr(err)}});
/* collegamento alle API del GPS Record: parametri (segreti mai rimandati al browser), prova e scaricamento */
function crRecHtml(){const c=S.cr.rec||{},m=c.mappa||{},u=c.ultimo,v=k=>esc(c[k]==null?"":String(c[k])),sel=(id,k,o)=>`<select id="${id}">${o.map(([a,l])=>`<option value="${a}" ${c[k]===a?"selected":""}>${l}</option>`).join("")}</select>`;
  const ieri=iso(fromIso(oggiIso())-1);
  return `<form id="crRecForm" class="frm" style="border:2px solid var(--accent);border-radius:10px;padding:10px;margin:6px 0"><b class="wide">Collegamento al GPS Record (API / web service)</b>
   <p class="note wide">Record fornisce le API su richiesta: chiedi all'assistenza Record (0541 626892) l'indirizzo delle API per lo storico dei viaggi, il tipo di accesso e la chiave. Le chiavi e le password restano cifrate nel programma e non vengono più mostrate. Quando il collegamento è attivo, ogni 2 ore il programma scarica i viaggi di ieri e di oggi: li trovi nella colonna «GPS mezzo».</p>
   ${u?`<p class="wide note">Ultimo scaricamento: <b>${esc(new Date(u.quando.replace(" ","T")+"Z").toLocaleString("it-IT",{dateStyle:"short",timeStyle:"short"}))}</b> (${esc(u.dal)} → ${esc(u.al)}, ${esc(u.da)}): ${u.ok?`<span class="pill ok">${u.n} righe${u.senzaMezzo?`, ${u.senzaMezzo} targhe non trovate tra i mezzi`:""}</span>`:`<span class="pill warn">${esc(u.errore||"errore")}</span>`}</p>`:""}
   <label class="chk wide" style="flex-direction:row"><input type="checkbox" id="rcAtt" ${c.attivo?"checked":""}> Collegamento attivo (scaricamento automatico)</label>
   <label class="wide">Indirizzo delle API per i viaggi<input id="rcUrl" value="${v("url")}" placeholder="https://..."></label>
   <label>Metodo${sel("rcMet","metodo",[["GET","GET"],["POST","POST"]])}</label>
   <label>Accesso${sel("rcAuth","auth",[["header","chiave nell'intestazione"],["query","chiave nell'indirizzo"],["basic","utente e password (basic)"],["login","utente e password → token"],["nessuna","nessuno"]])}</label>
   <label>Chiave API / token<input id="rcChiave" type="password" autocomplete="new-password" placeholder="${c.chiaveImpostata?"impostata: scrivi per cambiarla":""}"></label>
   <label>Utente<input id="rcUtente" value="${v("utente")}" autocomplete="off"></label>
   <label>Password<input id="rcPwd" type="password" autocomplete="new-password" placeholder="${c.passwordImpostata?"impostata: scrivi per cambiarla":""}"></label>
   <label>Parametri del periodo<input id="rcPar" value="${v("parametri")}" title="{dal} e {al} = giorni; {dalOra} e {alOra} = con ora"></label>
   <label>Formato delle date${sel("rcFmt","formatoData",[["Y-m-d","2026-12-01"],["d/m/Y","01/12/2026"],["d-m-Y","01-12-2026"],["Ymd","20261201"],["U","timestamp"]])}</label>
   <label>Giorni indietro da riscaricare<input id="rcGg" type="number" min="0" max="7" value="${v("giorni")}"></label>
   <details class="wide"><summary class="note">Dettagli tecnici (da compilare con le indicazioni di Record)</summary><div class="frm" style="padding:6px 0">
    <label>Nome intestazione<input id="rcHN" value="${v("headerNome")}"></label><label>Prefisso della chiave<input id="rcPre" value="${v("prefisso")}"></label><label>Nome parametro chiave<input id="rcPN" value="${v("paramNome")}"></label>
    <label class="wide">Indirizzo di accesso (per «utente e password → token»)<input id="rcLog" value="${v("loginUrl")}"></label><label>Campo utente<input id="rcCU" value="${v("campoUtente")}"></label><label>Campo password<input id="rcCP" value="${v("campoPassword")}"></label><label>Campo del token nella risposta<input id="rcCT" value="${v("campoToken")}"></label>
    <label>Elenco dei viaggi nella risposta (percorso)<input id="rcPerc" value="${v("percorso")}" placeholder="automatico"></label>
    <p class="note wide">Campi della risposta (vuoto = riconoscimento automatico): ${["targa","data","inizio","fine","km","autista"].map(k=>`<label style="display:inline-block;width:150px">${k}<input data-rcm="${k}" value="${esc(m[k]||"")}"></label>`).join(" ")}</p></div></details>
   <div class="actions wide"><button class="btn" type="button" id="crRecChiudi">Chiudi</button><button class="btn primary" type="submit">Salva</button></div>
   <div class="wide" style="border-top:1px solid #ddd;padding-top:8px;display:flex;gap:8px;align-items:end;flex-wrap:wrap"><label>Dal<input type="date" id="rcDal" value="${ieri}"></label><label>Al<input type="date" id="rcAl" value="${ieri}"></label>
    <button class="btn" type="button" id="crRecProva">Prova (non salva)</button><button class="btn primary" type="button" id="crRecSync">Scarica e salva</button></div>
   <div class="wide" id="rcEsito"></div></form>`}
function crRecDati(){const g=id=>$(id).value,d={attivo:$("rcAtt").checked?1:0,url:g("rcUrl"),metodo:g("rcMet"),auth:g("rcAuth"),utente:g("rcUtente"),parametri:g("rcPar"),formatoData:g("rcFmt"),giorni:+g("rcGg")||0,
  headerNome:g("rcHN"),prefisso:g("rcPre"),paramNome:g("rcPN"),loginUrl:g("rcLog"),campoUtente:g("rcCU"),campoPassword:g("rcCP"),campoToken:g("rcCT"),percorso:g("rcPerc"),mappa:{}};
  document.querySelectorAll("[data-rcm]").forEach(x=>d.mappa[x.dataset.rcm]=x.value);if(g("rcChiave").trim())d.chiave=g("rcChiave");if(g("rcPwd").trim())d.password=g("rcPwd");return d}
async function crRecSalva(silenzioso){try{const r=await api("rec_cfg_salva",crRecDati());S.cr.rec=r.config;if(!silenzioso){toast("Collegamento salvato");crRender()}return true}catch(err){strErr(err);return false}}
async function crRecProva(){if(!await crRecSalva(true))return;const E=$("rcEsito");E.innerHTML='<p class="note">Chiamo Record…</p>';
  try{const r=await api("rec_prova",{dal:$("rcDal").value,al:$("rcAl").value});const C=r.colonne||{};
   if(!(r.http>=200&&r.http<300)){E.innerHTML=`<p class="over"><b>${r.http?`Record ha risposto HTTP ${r.http}`:"Collegamento non riuscito"}</b> · ${esc(r.url||"")}</p><pre style="white-space:pre-wrap;max-height:200px;overflow:auto;font-size:11px">${esc(r.anteprima)}</pre>`;return}
   E.innerHTML=`<p><b>Risposta HTTP ${r.http}</b> <span class="note">${esc(r.tipo||"")} · ${r.lunghezza} caratteri · ${esc(r.url||"")}</span></p>
    <p class="note">Righe lette: ${r.nGrezze}. Campi trovati: ${esc((r.campiTrovati||[]).join(", ")||"—")}</p>
    <p class="note">Abbinamento: ${["targa","data","inizio","fine","km","autista"].map(k=>`${k} → <b>${esc(C[k]||"non trovato")}</b>`).join(" · ")}</p>
    ${r.righe.length?`<table class="list"><thead><tr><th>Targa</th><th>Data</th><th>Inizio</th><th>Fine</th><th class="num">Km</th><th>Autista</th></tr></thead><tbody>${r.righe.map(x=>`<tr><td>${esc(x.targa)}</td><td>${esc(x.data)}</td><td>${esc(x.inizio)}</td><td>${esc(x.fine)}</td><td class="num">${esc(String(x.km))}</td><td>${esc(x.autista)}</td></tr>`).join("")}</tbody></table>`:""}
    <details><summary class="note">Risposta di Record (inizio)</summary><pre style="white-space:pre-wrap;max-height:260px;overflow:auto;font-size:11px">${esc(r.anteprima)}</pre></details>`}catch(err){E.innerHTML=`<p class="over">${esc(err.message||String(err))}</p>`}}
async function crRecSync(){if(!await crRecSalva(true))return;const E=$("rcEsito");E.innerHTML='<p class="note">Scarico da Record…</p>';
  try{const r=await api("rec_sincronizza",{dal:$("rcDal").value,al:$("rcAl").value});toast(`${r.n} righe GPS salvate`);S.cr.rec=(await api("rec_cfg")).config;crApri()}catch(err){E.innerHTML=`<p class="over">${esc(err.message||String(err))}</p>`}}
async function crGpsImporta(){const f=$("crGpsF").files[0];if(!f){toast("Scegli il file");return}if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata: riprova tra un attimo.");return}
  const wb=XLSX.read(await f.arrayBuffer(),{type:"array",cellDates:true});const R=XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]],{header:1,raw:false,dateNF:"yyyy-mm-dd"});
  let hi=R.findIndex(r=>r.some(c=>/targa/i.test(String(c))));if(hi<0){toast("Non trovo la colonna «targa» nel file");return}
  const H=R[hi].map(c=>String(c||"").toLowerCase()),col=re=>H.findIndex(h=>re.test(h));
  const ct=col(/targa/),cd=col(/^data|giorno/),ci=col(/inizio|partenza|accensione|dalle/),cf=col(/fine|arrivo|spegnimento|alle/),ck=col(/km|chilometr/),ca=col(/autista|conducente|driver/);
  if(cd<0||ci<0||cf<0){toast("Servono le colonne data, ora di inizio e ora di fine");return}
  const dIso=v=>{v=String(v||"").trim();let m=v.match(/^(\d{4})-(\d{2})-(\d{2})/);if(m)return `${m[1]}-${m[2]}-${m[3]}`;m=v.match(/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{2,4})/);if(m){const y=m[3].length===2?"20"+m[3]:m[3];return `${y}-${m[2].padStart(2,"0")}-${m[1].padStart(2,"0")}`}return ""};
  const ora=v=>{const m=String(v||"").match(/(\d{1,2}):(\d{2})/);return m?`${m[1].padStart(2,"0")}:${m[2]}`:""};
  const righe=R.slice(hi+1).filter(r=>r[ct]).map(r=>({targa:r[ct],data:dIso(r[cd]),inizio:ora(r[ci]),fine:ora(r[cf]),km:ck>=0?r[ck]:"",autista:ca>=0?r[ca]:""})).filter(r=>r.data);
  try{const x=await api("gps_importa",{righe});$("crGpsEs").textContent=`${x.n} righe importate${x.senzaMezzo?`, ${x.senzaMezzo} con targa non presente tra i mezzi`:""}.`;toast("GPS importato");setTimeout(crApri,800)}catch(err){strErr(err)}}

/* ================= Rilevazione presenze (ore scelte) ================= */
async function prApri(){S.prs=S.prs||{mese:oggiIso().slice(0,7)};try{S.prs.dati=await api("presenze",undefined,`&mese=${S.prs.mese}`)}catch(err){strErr(err);return}prRender()}
function prRender(){const R=S.prs,P=R.dati,n=P.giorni,[a,m]=P.mese.split("-").map(Number),q=(R.q||"").toLowerCase();
  const gg=Array.from({length:n},(_,i)=>i+1),dow=d=>new Date(a,m-1,d).getDay();
  const L=P.righe.filter(r=>!q||r.nome.toLowerCase().includes(q));
  $("prBox").innerHTML=`<div class="card" style="max-width:none"><div class="rowflex"><h2 style="margin:0">Rilevazione presenze</h2><span class="actions"><button class="btn" type="button" id="prXls">Excel per le paghe</button></span></div>
   <p class="note">Ore scelte dalla control room per dipendente e giorno (somma dei cantieri). In giallo i giorni con ore nei documenti prestazione ancora da verificare.</p>
   <div class="frm" style="display:flex;gap:10px;align-items:end;padding:0;margin:6px 0"><label>Mese<input type="month" id="prMese" value="${esc(P.mese)}"></label><label>Cerca<input id="prQ" value="${esc(R.q||"")}"></label></div>
   <div style="overflow:auto"><table class="list" style="font-size:12px"><thead><tr><th style="position:sticky;left:0;background:var(--surface)">Dipendente</th>${gg.map(d=>`<th class="num" style="${[0,6].includes(dow(d))?"background:var(--sun)":""}">${d}</th>`).join("")}<th class="num">Totale</th></tr></thead><tbody>
   ${L.map(r=>{const k=d=>`${P.mese}-${String(d).padStart(2,"0")}`;let tot=0;return `<tr><td style="position:sticky;left:0;background:var(--surface);white-space:nowrap"><b>${esc(r.nome)}</b> <span class="note">${esc(r.matricola)}</span></td>${gg.map(d=>{const s=r.scelte[k(d)],v=r.daVerificare[k(d)];if(s)tot+=s.ore;
     return `<td class="num" style="${[0,6].includes(dow(d))?"background:var(--sun);":""}${v!=null?"background:#fff1cc":""}" title="${s?"fonte: "+esc(s.fonti):v!=null?"da verificare: "+fmtQ(v)+" h nel documento prestazione":""}">${s?fmtQ(s.ore):v!=null?`<span class="note">${fmtQ(v)}?</span>`:""}</td>`}).join("")}<td class="num"><b>${fmtQ(tot)}</b></td></tr>`}).join("")||`<tr><td colspan="${n+2}" class="note">Nessun dato.</td></tr>`}</tbody></table></div></div>`}
$("prBox").addEventListener("change",e=>{if(e.target.id==="prMese"&&e.target.value){S.prs.mese=e.target.value;prApri()}});
$("prBox").addEventListener("input",e=>{if(e.target.id==="prQ"){S.prs.q=e.target.value;prRender();const x=$("prQ");x.focus();x.setSelectionRange(x.value.length,x.value.length)}});
$("prBox").addEventListener("click",e=>{if(e.target.id!=="prXls")return;if(typeof XLSX==="undefined"){toast("Libreria Excel non ancora caricata");return}const P=S.prs.dati,n=P.giorni;
  const aoa=[["Matricola","Dipendente",...Array.from({length:n},(_,i)=>i+1),"Totale"],...P.righe.map(r=>{let t=0;const c=Array.from({length:n},(_,i)=>{const s=r.scelte[`${P.mese}-${String(i+1).padStart(2,"0")}`];if(s){t+=s.ore;return s.ore}return ""});return [r.matricola,r.nome,...c,Math.round(t*100)/100]})];
  const wb=XLSX.utils.book_new();XLSX.utils.book_append_sheet(wb,XLSX.utils.aoa_to_sheet(aoa),"Presenze");XLSX.writeFile(wb,`Presenze_${P.mese}.xlsx`)});
