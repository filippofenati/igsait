/* IGSA lavoro — app degli operai e dei capisquadra (funziona anche senza rete).
   Schermate guidate a pulsanti grandi. Tutto quello che si fa senza rete resta in coda nel telefono e si invia appena c'è rete (una volta sola: uuid). */
"use strict";
const VERSIONE = "1.3.1";
const BASE = (window.IGSA_SERVER || new URL("../", location.href).href).replace(/\/?$/, "/");
const CAP = window.Capacitor || null;
const NATIVO = !!(CAP && CAP.isNativePlatform && CAP.isNativePlatform());
const PLUG = n => { try { return CAP ? (CAP.registerPlugin ? CAP.registerPlugin(n) : CAP.Plugins[n]) : null } catch (x) { return null } };
const $ = id => document.getElementById(id);
const esc = s => String(s ?? "").replace(/[&<>"']/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const ore = n => (Math.round((+n || 0) * 100) / 100).toLocaleString("it-IT", { maximumFractionDigits: 2 });
const GIORNI = ["domenica", "lunedì", "martedì", "mercoledì", "giovedì", "venerdì", "sabato"], MESI = ["gennaio", "febbraio", "marzo", "aprile", "maggio", "giugno", "luglio", "agosto", "settembre", "ottobre", "novembre", "dicembre"];
const dataTesto = iso => { const d = new Date(iso + "T12:00:00"); if (L.cod !== "it") try { return d.toLocaleDateString(L.cod, { weekday: "long", day: "numeric", month: "long" }) } catch (x) { } return `${GIORNI[d.getDay()]} ${d.getDate()} ${MESI[d.getMonth()]}` };
const oraLocale = d => new Date(d).toLocaleTimeString("it-IT", { hour: "2-digit", minute: "2-digit" });
const uuid = () => crypto.randomUUID ? crypto.randomUUID() : ([1e7] + -1e3 + -4e3 + -8e3 + -1e11).replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
const S = { token: null, stato: null, coda: [], esiti: {}, online: navigator.onLine, sync: false, flusso: null };

/* ---------------- lingua: italiano o la lingua della nazionalità del dipendente ----------------
   Le traduzioni sono in lingue/<codice>.json (chiave = testo italiano). Ogni schermata viene tradotta dopo essere stata disegnata:
   si traducono solo i testi fissi dell'app (nomi, cantieri e descrizioni restano come sono); quello che manca resta in italiano. */
const L = { cod: "it", diz: null, rtl: false };
function t(s, v) { let x = (L.diz && L.diz[s]) || s; if (v) for (const k in v) x = x.split("{" + k + "}").join(v[k]); return x }
async function linguaImposta(cod) {
  cod = cod || "it"; let diz = null;
  if (cod !== "it") {
    try { const r = await fetch("lingue/" + cod + ".json?v=" + VERSIONE); if (r.ok) { diz = await r.json(); await kv("diz:" + cod, diz) } } catch (x) { }
    if (!diz) diz = await kv("diz:" + cod);
    if (!diz) cod = "it";
  }
  L.cod = cod; L.diz = diz; L.rtl = !!(diz && diz._rtl);
  document.documentElement.lang = cod; document.documentElement.dir = L.rtl ? "rtl" : "ltr";
  await kv("lingua", cod);
}
function traduci(root) {
  if (!L.diz || !root) return;
  const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, { acceptNode: n => n.parentElement && n.parentElement.closest(".no-tr,script,style,textarea") ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT });
  for (let n = w.nextNode(); n; n = w.nextNode()) { const raw = n.nodeValue, k = raw.trim(); if (k && L.diz[k]) n.nodeValue = raw.replace(k, L.diz[k]) }
  root.querySelectorAll("[placeholder]").forEach(e => { const k = e.getAttribute("placeholder"); if (L.diz[k]) e.setAttribute("placeholder", L.diz[k]) });
}
/* lingue che il dipendente può scegliere: italiano e quella della sua nazionalità (se c'è la traduzione) */
async function lingueDisponibili() { return (S.stato && S.stato.lingue) || (await kv("lingue")) || [{ codice: "it", nome: "Italiano" }] }
const _alert = window.alert.bind(window); window.alert = m => _alert(t(String(m)));

/* ---------------- archivio nel telefono (IndexedDB) ---------------- */
const DB = {
  db: null,
  apri() { return new Promise((ok, ko) => { const r = indexedDB.open("igsa-app", 1); r.onupgradeneeded = () => { const d = r.result; d.createObjectStore("kv"); d.createObjectStore("coda", { keyPath: "uuid" }); d.createObjectStore("file") }; r.onsuccess = () => { this.db = r.result; ok() }; r.onerror = () => ko(r.error) }) },
  _t(st, modo, f) { return new Promise((ok, ko) => { const t = this.db.transaction(st, modo); const r = f(t.objectStore(st)); t.oncomplete = () => ok(r && r.result); t.onerror = () => ko(t.error) }) },
  get(st, k) { return this._t(st, "readonly", s => s.get(k)) },
  put(st, v, k) { return this._t(st, "readwrite", s => k === undefined ? s.put(v) : s.put(v, k)) },
  del(st, k) { return this._t(st, "readwrite", s => s.delete(k)) },
  tutti(st) { return this._t(st, "readonly", s => s.getAll()) },
  chiavi(st) { return this._t(st, "readonly", s => s.getAllKeys()) },
  svuota(st) { return this._t(st, "readwrite", s => s.clear()) }
};
const kv = (k, v) => v === undefined ? DB.get("kv", k) : DB.put("kv", v, k);

/* ---------------- chiamate al gestionale ---------------- */
class ErrRete extends Error { }
async function api(a, { body, form, q = "", tempo = 20000 } = {}) {
  const ac = new AbortController(); const t = setTimeout(() => ac.abort(), tempo);
  const h = { "X-App-Versione": VERSIONE, "X-App-Lingua": L.cod }; if (S.token) h["X-App-Token"] = S.token;
  let o = { method: "GET", headers: h, signal: ac.signal };
  if (body) o = { ...o, method: "POST", headers: { ...h, "Content-Type": "application/json" }, body: JSON.stringify(body) };
  if (form) o = { ...o, method: "POST", body: form };
  let r;
  try { r = await fetch(BASE + "api.php?a=" + a + q, o) } catch (x) { reteStato(false); throw new ErrRete("Senza rete") } finally { clearTimeout(t) }
  reteStato(true);
  if (r.status === 401 && a !== "app_attiva") { let d = {}; try { d = await r.json() } catch (x) { } await disattivato(d.errore); throw new Error(d.errore || "Telefono non attivo") }
  if (a === "app_allegato") { if (!r.ok) { let d = {}; try { d = await r.json() } catch (x) { } throw new Error(d.errore || "Documento non disponibile") } return r }
  let d = {}; try { d = await r.json() } catch (x) { if (r.status >= 500 || r.status === 0) throw new ErrRete("Server non raggiungibile") }
  if (!r.ok) { if (r.status >= 500) throw new ErrRete(d.errore || "Server non raggiungibile"); throw new Error(d.errore || "Errore") }
  return d;
}
function reteStato(on) { S.online = on; testa() }
function testa() {
  const n = S.coda.filter(x => x.stato !== "errore").length; const r = $("rete"); if (!r) return;
  r.className = "rete" + (S.online ? "" : " off"); r.textContent = t(S.online ? "● in linea" : "○ senza rete") + (n ? " · " + t("{n} da inviare", { n }) : "");
  $("chi").textContent = S.stato ? S.stato.dipendente.nome : "";
}

/* ---------------- avvio, attivazione e PIN ---------------- */
async function avvio() {
  try { await DB.apri() } catch (x) { vista(`<div class="card ko">Il telefono non permette di salvare i dati dell'app (${esc(x.message)}).</div>`); return }
  if ("serviceWorker" in navigator && !NATIVO && location.protocol.startsWith("http")) navigator.serviceWorker.register("sw.js").catch(() => { });
  S.token = await kv("token"); S.stato = await kv("stato") || null; S.coda = await DB.tutti("coda"); await linguaImposta(await kv("lingua"));
  window.addEventListener("online", () => { reteStato(true); aggiorna() }); window.addEventListener("offline", () => reteStato(false));
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) { S.nascosta = Date.now(); return }
    if (S.token && S.sbloccato && S.nascosta && Date.now() - S.nascosta > 10 * 60000 && !S.inCorso) { S.sbloccato = false; pinVista("sblocca") } else if (S.sbloccato) aggiorna();
  });
  setInterval(() => { if (!document.hidden && S.sbloccato) aggiorna() }, 120000);
  setInterval(() => { if (S.sbloccato) gpsControlla() }, 60000);
  testa();
  if (!S.token) return attivaVista();
  if (!(await kv("pin"))) return pinVista("nuovo");
  pinVista("sblocca");
}
function vista(h, nome) { S.schermata = nome || null; $("m").innerHTML = h; traduci($("m")); scrollTo(0, 0); testa() }
function attivaVista(msg) {
  vista(`<div class="card centro"><h1>Benvenuto</h1><p>Per usare l'app scrivi il codice di attivazione che ti ha dato l'ufficio.</p>
    <input id="cod" class="codice" maxlength="9" autocomplete="off" autocapitalize="characters" placeholder="XXXX-XXXX">
    <button class="big verde" id="vai">Attiva</button><p class="ko" id="err">${esc(t(msg || ""))}</p></div>`);
  const c = $("cod"); c.oninput = () => { let v = c.value.toUpperCase().replace(/[^A-Z0-9]/g, "").slice(0, 8); c.value = v.length > 4 ? v.slice(0, 4) + "-" + v.slice(4) : v };
  $("vai").onclick = async () => {
    const b = $("vai"); b.disabled = true; $("err").textContent = "";
    try {
      const r = await api("app_attiva", { body: { codice: c.value, nome: navigator.userAgent.match(/\(([^)]+)\)/)?.[1]?.slice(0, 100) || "", piattaforma: NATIVO ? CAP.getPlatform() : "web", versione: VERSIONE } });
      S.token = r.token; await kv("token", r.token); await kv("nome", r.nome); await kv("lingue", r.lingue || null);
      if ((r.lingue || []).length > 1) return linguaVista(() => pinVista("nuovo", r.nome), r.nome);
      pinVista("nuovo", r.nome);
    } catch (x) { $("err").textContent = t(x instanceof ErrRete ? "Serve la rete per attivare l'app: riprova quando c'è campo." : x.message); b.disabled = false }
  };
}
async function hashPin(pin, sale) { const b = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(sale + ":" + pin)); return [...new Uint8Array(b)].map(x => x.toString(16).padStart(2, "0")).join("") }
function pinVista(modo, nome, primo) {
  let p = "";
  const tit = { nuovo: "Scegli un PIN di 4 cifre", conferma: "Scrivi di nuovo il PIN", sblocca: "Scrivi il tuo PIN" }[modo];
  vista(`<div class="card centro"><div id="lsw"></div>${nome ? `<p>${esc(t("Ciao {nome}, il telefono è attivato.", { nome }))}</p>` : ""}<h1>${tit}</h1>${modo === "nuovo" ? `<p class="nota">Il PIN protegge l'app se qualcun altro usa il tuo telefono.</p>` : ""}
    <div class="pin">${"<span></span>".repeat(4)}</div><p class="ko" id="err"></p>
    <div class="tast">${[1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => `<button data-n="${n}">${n}</button>`).join("")}<button data-n="c">⌫</button><button data-n="0">0</button><button data-n=""></button></div>
    ${modo === "sblocca" ? `<button class="btn chiaro piccolo" id="dim" style="margin-top:18px">Ho dimenticato il PIN</button>` : ""}</div>`);
  linguaInterruttore($("lsw"), () => pinVista(modo, nome, primo));
  const pallini = () => document.querySelectorAll(".pin span").forEach((s, i) => s.className = i < p.length ? "si" : "");
  document.querySelectorAll(".tast button").forEach(b => b.onclick = async () => {
    const n = b.dataset.n; if (n === "") return; if (n === "c") { p = p.slice(0, -1); pallini(); return }
    if (p.length >= 4) return; p += n; pallini(); if (p.length < 4) return;
    if (modo === "nuovo") return pinVista("conferma", null, p);
    if (modo === "conferma") { if (p !== primo) { pinVista("nuovo"); setTimeout(() => $("err").textContent = t("I due PIN non coincidono: riprova."), 0); return } const sale = uuid(); await kv("pin", { sale, h: await hashPin(p, sale), errori: 0 }); return sbloccato() }
    const P = await kv("pin");
    if (await hashPin(p, P.sale) === P.h) { P.errori = 0; await kv("pin", P); return sbloccato() }
    P.errori = (P.errori || 0) + 1; await kv("pin", P); p = ""; pallini();
    if (P.errori >= 5) { await disattivato("PIN sbagliato 5 volte: per sicurezza l'app è stata azzerata. Chiedi un nuovo codice all'ufficio."); return }
    $("err").textContent = t("PIN sbagliato (ancora {n} tentativi).", { n: 5 - P.errori });
  });
  const d = $("dim"); if (d) d.onclick = async () => { if (await conferma("Per un nuovo PIN devi riattivare l'app con un nuovo codice dell'ufficio. Le azioni non ancora inviate verranno perse. Continuare?")) disattivato("Chiedi un nuovo codice all'ufficio.") };
}
async function sbloccato() { S.sbloccato = true; home(); aggiorna() }
async function disattivato(msg) {
  S.token = null; S.stato = null; S.coda = []; S.sbloccato = false; gpsFerma();
  for (const st of ["kv", "coda", "file"]) try { await DB.svuota(st) } catch (x) { }
  attivaVista(msg || "Questo telefono è stato disattivato.");
}
function conferma(testo, si = "Sì", no = "No") {
  return new Promise(ok => {
    const box = document.createElement("div"); box.style.cssText = "position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:20;display:flex;align-items:flex-end;justify-content:center";
    box.innerHTML = `<div class="card" style="width:100%;max-width:560px;margin:0;border-radius:18px 18px 0 0;padding-bottom:calc(16px + env(safe-area-inset-bottom))"><p style="font-size:19px">${esc(t(testo))}</p><button class="big verde" data-r="1">${esc(t(si))}</button><button class="big chiaro" data-r="0">${esc(t(no))}</button></div>`;
    box.onclick = e => { const b = e.target.closest("[data-r]"); if (!b) return; box.remove(); ok(b.dataset.r === "1") }; document.body.appendChild(box);
  });
}

/* ---------------- dati: aggiornamento e coda degli invii ---------------- */
async function aggiorna() {
  await sincronizza();
  try { const st = await api("app_stato"); S.stato = st; await kv("stato", st); await kv("lingue", st.lingue || null); if (!(st.lingue || []).some(x => x.codice === L.cod)) await linguaImposta("it"); testa(); if (S.schermata === "home") home(); scaricaDocumenti() } catch (x) { }
  gpsControlla();
}
async function accoda(ev) { ev.uuid = uuid(); ev.creato = new Date().toISOString(); ev.stato = "attesa"; await DB.put("coda", ev); S.coda = await DB.tutti("coda"); testa(); return ev }
async function sincronizza() {
  if (S.sync || !S.token) return; S.sync = true;
  try {
    S.coda = await DB.tutti("coda");
    const da = S.coda.filter(x => x.stato !== "errore").sort((a, b) => a.quando.localeCompare(b.quando));
    const ev = da.filter(x => x.tipo !== "anomalia");
    if (ev.length) {
      const r = await api("app_sync", { body: { eventi: ev.map(x => ({ uuid: x.uuid, tipo: x.tipo, quando: x.quando, ...x.dati })) } });
      for (const e of r.esiti) {
        const x = ev.find(c => c.uuid === e.uuid); if (!x) continue; S.esiti[x.uuid] = e;
        if (e.ok) { await DB.del("coda", x.uuid); applica(x, e) } else if (!e.riprova) { x.stato = "errore"; x.errore = e.errore; await DB.put("coda", x) }
      }
      if (S.stato) await kv("stato", S.stato);
    }
    for (const x of da.filter(c => c.tipo === "anomalia")) {
      const fd = new FormData(); fd.append("uuid", x.uuid); for (const [k, v] of Object.entries(x.dati)) fd.append(k, v);
      (x.foto || []).forEach((f, i) => fd.append("file[]", f, `foto${i + 1}.jpg`));
      try { const r = await api("app_anomalia", { form: fd, tempo: 90000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
  } catch (x) { if (!(x instanceof ErrRete)) console.warn(x) }
  finally { S.coda = await DB.tutti("coda"); S.sync = false; testa() }
}
/* evento accettato dal gestionale: aggiorna i dati salvati, così sono giusti anche se poi manca la rete */
function applica(x, e) {
  if (x.tipo !== "timbratura" || !S.stato) return;
  const t = { tipo: x.dati.tbTipo, ora: e.ora || oraLocale(x.quando), cantiere: x.cantiere || "", esito: e.esito || "ok" };
  if (!e.doppia) S.stato.timbratureOggi = [...(S.stato.timbratureOggi || []), t];
  S.stato.aperta = x.dati.tbTipo === "inizio" ? { ora: t.ora, quando: x.quando, cantiereId: x.dati.cantiereId || 0, cantiere: x.cantiere || "" } : null;
}
/* stato attuale: quello del gestionale più le timbrature non ancora inviate */
function aperta() {
  let a = S.stato ? S.stato.aperta : null;
  for (const x of S.coda.filter(c => c.tipo === "timbratura" && c.stato !== "errore").sort((p, q) => p.quando.localeCompare(q.quando)))
    a = x.dati.tbTipo === "inizio" ? { ora: oraLocale(x.quando), quando: x.quando, cantiereId: x.dati.cantiereId || 0, cantiere: x.cantiere || "", locale: true } : null;
  return a;
}

/* scelta della lingua (dopo l'attivazione e da «Telefono e aiuto") */
async function linguaVista(poi, nome) {
  const Lg = await lingueDisponibili();
  vista(`<div class="card centro">${nome ? `<p class="no-tr"><b>${esc(nome)}</b></p>` : ""}<div class="fatto">🌐</div>
    ${Lg.map(x => `<button class="big ${x.codice === L.cod ? "verde" : "chiaro"} no-tr" data-l="${esc(x.codice)}" dir="${x.rtl ? "rtl" : "ltr"}" lang="${esc(x.codice)}">${esc(x.nativo || x.nome)}</button>`).join("")}</div>`, "lingua");
  document.querySelectorAll("[data-l]").forEach(b => b.onclick = async () => { await linguaImposta(b.dataset.l); poi() });
}
/* interruttore della lingua sulla schermata d'ingresso (PIN) */
async function linguaInterruttore(box, ridisegna) {
  const Lg = await lingueDisponibili(); if (!box || Lg.length < 2) return;
  box.innerHTML = `<div class="no-tr" style="display:flex;gap:8px;justify-content:center;margin-bottom:10px">${Lg.map(x => `<button class="btn ${x.codice === L.cod ? "" : "chiaro"} piccolo" style="width:auto;margin:0;padding:8px 16px" data-l="${esc(x.codice)}" lang="${esc(x.codice)}">${esc(x.nativo || x.nome)}</button>`).join("")}</div>`;
  box.querySelectorAll("[data-l]").forEach(b => b.onclick = async () => { if (b.dataset.l === L.cod) return; await linguaImposta(b.dataset.l); ridisegna() });
}

/* ---------------- home ---------------- */
function home() {
  S.flusso = null;
  const st = S.stato, ap = aperta(), errati = S.coda.filter(x => x.stato === "errore");
  if (!st) { vista(`<div class="card centro"><h2>Primo collegamento</h2><p>Serve la rete per scaricare i tuoi dati la prima volta.</p><div class="giro"></div><button class="btn" id="rip">Riprova</button></div>`, "home"); $("rip").onclick = aggiorna; return }
  const d = st.dipendente, sq = st.squadre || [];
  let h = errati.map(x => `<div class="card" style="border:2px solid #b3261e"><b class="ko">⚠ ${({ anomalia: "Segnalazione", apertura: "Apertura documento", presa: "Presa in carico", prestazione: "Prestazione", posizione: "Posizione" })[x.tipo] || (x.dati.tbTipo === "inizio" ? "Inizio" : "Fine")} delle ${esc(oraLocale(x.quando))} non accettata</b><p>${esc(x.errore)}</p><p class="nota">Avvisa il tuo caposquadra o l'ufficio.</p><button class="btn chiaro piccolo" data-togli="${x.uuid}">Ho capito</button></div>`).join("");
  h += `<div class="card"><h1>${ap ? "Sei al lavoro" : esc(t("Ciao {nome}", { nome: d.nomeBreve || d.nome }))}</h1>`;
  h += ap ? `<p>${esc(t("Dalle {ora}", { ora: ap.ora }))}${ap.cantiere ? ` · ${esc(t("cantiere"))} <b>${esc(ap.cantiere)}</b>` : ""}${ap.locale ? ` <span class="pill avv">da inviare</span>` : ""}</p>`
    : `<p class="nota">${esc(st.oggi ? dataTesto(st.oggi) : "")}${sq.length ? ` · ${esc(t("sei in squadra su"))} <b>${esc(sq[0].cantiere)}</b>${sq[0].orario ? " · " + esc(sq[0].orario) : ""}` : ""}</p>`;
  h += ap ? `<button class="big rosso" id="fine">■ Fine lavoro</button>` : `<button class="big verde" id="ini">▶ Inizio lavoro</button>`;
  h += `</div><div class="griglia">
    <button class="big chiaro" id="squ"><span class="ic">📅</span>La mia programmazione</button>
    <button class="big chiaro" id="ano"><span class="ic">🔧</span>Problema a un mezzo</button>
    <button class="big chiaro" id="sto"><span class="ic">🕘</span>Le mie timbrature</button>
    <button class="big chiaro" id="imp"><span class="ic">⚙️</span>Telefono e aiuto</button></div>`;
  if (st.profilo === "caposquadra") h += `<p class="nota centro" style="margin-top:12px">Sei caposquadra: all'inizio compili i «3 minuti per la sicurezza» e la checklist.</p>`;
  vista(h, "home");
  const on = (id, f) => { const b = $(id); if (b) b.onclick = f };
  on("ini", inizioFlusso); on("fine", fineFlusso); on("squ", () => progVista(oggiIso())); on("ano", anomaliaFlusso); on("sto", storicoVista); on("imp", impostazioniVista);
  document.querySelectorAll("[data-togli]").forEach(b => b.onclick = async () => { await DB.del("coda", b.dataset.togli); S.coda = await DB.tutti("coda"); home() });
}
const indietro = (f = home, t = "◀ Indietro") => `<button class="indietro" data-ind>${t}</button>`;
function legaIndietro(f = home) { document.querySelectorAll("[data-ind]").forEach(b => b.onclick = f) }

/* ---------------- timbratura: inizio ---------------- */
function inizioFlusso() { S.flusso = { tipo: "inizio", passo: 0 }; cantiereVista() }
function cantiereVista(cercati) {
  const st = S.stato, d = st.dipendente, F = S.flusso; const L = cercati || st.cantieri || [];
  let h = `<div class="card">${indietro()}<h1>Dove lavori?</h1>${st.programmati ? `<p class="nota">Cantieri della tua squadra di oggi:</p>` : `<p class="nota">Scegli il cantiere.</p>`}`;
  if (d.fisso) h += `<button class="scelta" data-k="0"><b>📍 ${esc(d.luogo || "Sede")}</b><span class="nota">luogo fisso di timbratura</span></button>`;
  h += L.map(k => `<button class="scelta" data-k="${k.id}"><b>${esc(k.codice)}</b><span class="nota">${esc(k.descrizione)}</span></button>`).join("") || (cercati ? `<p class="nota">Nessun cantiere trovato.</p>` : "");
  if (!st.programmati) h += `<label>Cerca un altro cantiere</label><input id="q" placeholder="codice o descrizione" value="${esc(F.q || "")}">`;
  vista(h + `</div>`); legaIndietro();
  const q = $("q"); let tq; if (q) q.oninput = () => { F.q = q.value; clearTimeout(tq); tq = setTimeout(() => cerca(q.value), 400) };
  document.querySelectorAll("[data-k]").forEach(b => b.onclick = () => {
    const id = +b.dataset.k; const k = [...L, ...(st.recenti || []), ...(st.cantieri || [])].find(x => x.id === id);
    F.cantiereId = id; F.cantiere = k ? k.codice : (d.luogo || ""); dopoCantiere();
  });
}
async function cerca(t) {
  if (t.length < 2) return cantiereVista();
  let r;
  if (S.online) try { r = (await api("app_cantieri", { q: "&q=" + encodeURIComponent(t) })).cantieri } catch (x) { }
  if (!r) { const l = t.toLowerCase(); r = [...(S.stato.cantieri || []), ...(S.stato.recenti || [])].filter((k, i, a) => a.findIndex(y => y.id === k.id) === i && (k.codice + " " + k.descrizione).toLowerCase().includes(l)) }
  cantiereVista(r); const q = $("q"); if (q) { q.focus(); q.setSelectionRange(q.value.length, q.value.length) }
}
function dopoCantiere() {
  const F = S.flusso;
  if (S.stato.profilo === "caposquadra" && S.stato.moduli) { F.passi = passiSchede(["3minuti", "checklist"]); F.i = 0; F.schede = {}; return schedaPasso() }
  confermaTimbra();
}

/* ---------------- schede di sicurezza del caposquadra, una domanda per schermata ---------------- */
function passiSchede(mods) {
  const P = [];
  for (const m of mods) {
    const M = S.stato.moduli[m];
    if (M.intestazione && Object.keys(M.intestazione).length) P.push({ m, tipo: "intestazione" });
    M.sezioni.forEach((s, si) => Object.keys(s.domande).forEach(c => P.push({ m, tipo: "domanda", si, c })));
    if (M.testi && Object.keys(M.testi).length) P.push({ m, tipo: "testi" });
  }
  return P;
}
function schedaDi(m) { const F = S.flusso; return F.schede[m] = F.schede[m] || { intestazione: { ...((S.stato.precompila || {})[m] || {}) }, risposte: {}, note: {}, testi: {} } }
function schedaPasso() {
  const F = S.flusso, P = F.passi, p = P[F.i];
  if (!p) return F.tipo === "inizio" ? firmaVista() : confermaTimbra();
  const M = S.stato.moduli[p.m], R = schedaDi(p.m), n = P.filter(x => x.tipo === "domanda").length, k = P.slice(0, F.i + 1).filter(x => x.tipo === "domanda").length;
  let h = `<div class="card">${indietro()}<p class="nota"><b>${esc(M.titolo)}</b>${p.tipo === "domanda" ? " · " + esc(t("domanda {k} di {n}", { k, n })) : ""}</p><div class="barra"><i style="width:${Math.round(100 * F.i / P.length)}%"></i></div>`;
  if (p.tipo === "intestazione") h += `<h2>Dati della scheda</h2>${Object.entries(M.intestazione).map(([c, l]) => `<label>${esc(l)}</label><input data-i="${c}" value="${esc(R.intestazione[c] || "")}">`).join("")}<button class="big" id="avanti">Avanti ▶</button>`;
  else if (p.tipo === "testi") h += `<h2>Note</h2>${Object.entries(M.testi).map(([c, l]) => `<label>${esc(l)}</label><textarea data-t="${c}" rows="3">${esc(R.testi[c] || "")}</textarea>`).join("")}<button class="big" id="avanti">Avanti ▶</button>`;
  else {
    const s = M.sezioni[p.si];
    h += `<p class="nota">${esc(s.titolo)}</p><div class="domanda">${esc(t(s.domande[p.c]))}</div>${L.cod !== "it" && t(s.domande[p.c]) !== s.domande[p.c] ? `<p class="nota no-tr" dir="ltr" lang="it">🇮🇹 ${esc(s.domande[p.c])}</p>` : ""}${s.note ? `<input id="nota" placeholder="note (facoltative)" value="${esc(R.note[p.c] || "")}">` : ""}
      <div class="risposte">${Object.entries(s.risposte).map(([v, l]) => `<button class="big ${v === "si" ? "verde" : v === "no" ? "rosso" : "chiaro"}" data-r="${esc(v)}" style="${R.risposte[p.c] === v ? "outline:5px solid #f2b705" : ""}">${esc(({ SI: "Sì", NO: "No", NA: "Non applicabile" })[l] || l)}</button>`).join("")}</div>`;
  }
  if (F.tipo === "fine" && F.i === 0) h += `<button class="btn chiaro" id="salta">Salta la scheda e timbra la fine</button>`;
  vista(h + `</div>`);
  legaIndietro(() => { if (F.i > 0) { F.i--; schedaPasso() } else if (F.tipo === "inizio") cantiereVista(); else home() });
  const salva = () => { document.querySelectorAll("[data-i]").forEach(x => R.intestazione[x.dataset.i] = x.value); document.querySelectorAll("[data-t]").forEach(x => R.testi[x.dataset.t] = x.value); const nt = $("nota"); if (nt) R.note[p.c] = nt.value };
  const av = $("avanti"); if (av) av.onclick = () => { salva(); F.i++; schedaPasso() };
  document.querySelectorAll("[data-r]").forEach(b => b.onclick = () => { salva(); R.risposte[p.c] = b.dataset.r; F.i++; schedaPasso() });
  const sk = $("salta"); if (sk) sk.onclick = () => { F.fase3 = { salta: 1 }; F.passi = []; confermaTimbra() };
}
function firmaVista() {
  const F = S.flusso, no = Object.values((F.schede.checklist || {}).risposte || {}).filter(v => v === "no").length;
  vista(`<div class="card">${indietro()}<h1>Firma</h1>${no ? `<p class="ko" style="font-size:19px"><b>${esc(t("Attenzione: nella checklist ci sono {n} risposte NO. Non contattare la sala radio finché non sono risolte.", { n: no }))}</b></p>` : `<p class="ok">Schede compilate.</p>`}
    <label>Nome e cognome</label><input id="firma" value="${esc(F.firma || S.stato.dipendente.nome)}"><button class="big verde" id="avanti">Avanti ▶</button></div>`);
  legaIndietro(() => { F.i = F.passi.length - 1; schedaPasso() });
  $("avanti").onclick = () => { F.firma = $("firma").value.trim(); if (!F.firma) return; confermaTimbra() };
}

/* ---------------- timbratura: fine ---------------- */
function fineFlusso() {
  const ap = aperta(); S.flusso = { tipo: "fine", cantiereId: ap ? ap.cantiereId : 0, cantiere: ap ? ap.cantiere : "" };
  if (S.stato.profilo === "caposquadra" && S.stato.moduli && S.stato.moduli.checklist3) { const F = S.flusso; F.passi = passiSchede(["checklist3"]); F.i = 0; F.schede = {}; return schedaPasso() }
  confermaTimbra();
}

/* ---------------- conferma, posizione e registrazione ---------------- */
function confermaTimbra() {
  const F = S.flusso, ini = F.tipo === "inizio";
  vista(`<div class="card centro">${indietro()}<h1>${ini ? "Inizio lavoro" : "Fine lavoro"}</h1>${F.cantiere ? `<p>Cantiere <b>${esc(F.cantiere)}</b></p>` : ""}
    <button class="big ${ini ? "verde" : "rosso"}" id="ora" style="min-height:120px;font-size:28px">${ini ? "▶ Timbra l'inizio" : "■ Timbra la fine"}<small>adesso</small></button>
    <p class="nota">${esc(S.stato.gps && S.stato.gps.periodico ? t("Il telefono registra la tua posizione adesso e, mentre lavori, ogni {ore} ore (per gli avvisi sul caldo e sul freddo).", { ore: ore(S.stato.gps.ore) }) : t("Il telefono registra la tua posizione solo in questo momento."))}</p></div>`);
  legaIndietro(() => { if (F.passi && F.passi.length) { F.i = F.passi.length - 1; schedaPasso() } else home() });
  $("ora").onclick = () => timbra();
}
async function posizione(tempo = 20000) {
  const G = NATIVO ? PLUG("Geolocation") : null;
  try {
    if (G && G.getCurrentPosition) { const p = await G.getCurrentPosition({ enableHighAccuracy: true, timeout: tempo, maximumAge: 30000 }); return { lat: p.coords.latitude, lon: p.coords.longitude, prec: Math.round(p.coords.accuracy) } }
  } catch (x) { }
  return new Promise(ok => { if (!navigator.geolocation) return ok(null); navigator.geolocation.getCurrentPosition(p => ok({ lat: p.coords.latitude, lon: p.coords.longitude, prec: Math.round(p.coords.accuracy) }), () => ok(null), { enableHighAccuracy: true, timeout: tempo, maximumAge: 30000 }) });
}
async function timbra() {
  const F = S.flusso; const quando = new Date().toISOString(); S.inCorso = true;
  vista(`<div class="card centro"><h2>Rilevo la posizione…</h2><div class="giro"></div><p class="nota">Pochi secondi. Tieni il telefono all'aperto se puoi.</p></div>`);
  const p = await posizione();
  const dati = { tbTipo: F.tipo, cantiereId: F.cantiereId || 0, lat: p && p.lat, lon: p && p.lon, prec: p && p.prec };
  if (F.tipo === "inizio" && F.schede && F.schede["3minuti"]) dati.schede = { "3minuti": F.schede["3minuti"], checklist: F.schede.checklist, firma: F.firma || "" };
  if (F.tipo === "fine") dati.fase3 = F.fase3 || (F.schede && F.schede.checklist3) || null;
  const ev = await accoda({ tipo: "timbratura", quando, dati, cantiere: F.cantiere || "" });
  await kv("ultimaPos", Date.now());
  vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`);
  await sincronizza(); S.inCorso = false;
  const e = S.esiti[ev.uuid], ini = F.tipo === "inizio", ora = oraLocale(quando);
  let h;
  if (e && e.ok) h = `<div class="fatto ok">✔</div><h1>${ini ? "Inizio registrato" : "Fine registrata"}</h1><p style="font-size:22px">${esc(t("alle {ora}", { ora: e.ora || ora }))}</p>${e.messaggio ? `<p class="avv">${esc(t(e.messaggio))}</p>` : ""}`;
  else if (e && !e.ok) h = `<div class="fatto ko">✖</div><h1>Non registrato</h1><p class="ko">${esc(t(e.errore))}</p>`;
  else h = `<div class="fatto avv">✔</div><h1>${ini ? "Inizio salvato sul telefono" : "Fine salvata sul telefono"}</h1><p style="font-size:22px">${esc(t("alle {ora}", { ora }))}</p><p class="avv">Adesso non c'è rete: la timbratura verrà inviata da sola appena il telefono si collega. Vale l'ora di adesso.</p>`;
  if (!p) h += `<p class="avv">Posizione non disponibile: attiva la localizzazione del telefono.</p>`;
  vista(`<div class="card centro">${h}<button class="big" id="ok">OK</button></div>`); $("ok").onclick = home;
  if (e && e.ok && S.online) aggiorna(); gpsControlla();
}

/* ---------------- la mia programmazione: giorno, squadre, documenti, presa in carico, prestazione ---------------- */
const oggiIso = () => (S.stato && S.stato.oggi) || new Date().toISOString().slice(0, 10);
const spostaGiorno = (d, n) => { const x = new Date(d + "T12:00:00"); x.setDate(x.getDate() + n); return x.toISOString().slice(0, 10) };
const chiaveDoc = (sid, x) => x.tipo === "foglio" ? `foglio-${sid}` : x.tipo === "schema" ? `schema-${sid}-${x.id}` : `allegato-${x.id}`;
/* programmazioni del giorno: oggi e domani sono già nel telefono; gli altri giorni si scaricano (e restano salvati) */
async function progDati(data, rete = true) {
  const st = S.stato || {}; let L = (st.programmazione || {})[data];
  if (rete && S.online) try { L = (await api("app_prog", { q: "&data=" + data })).squadre; await kv("prog:" + data, L); if (st.programmazione && data in st.programmazione) { st.programmazione[data] = L; await kv("stato", st) } } catch (x) { }
  if (!L) L = await kv("prog:" + data);
  return L || null;
}
function inCoda(tipo, sid) { return S.coda.filter(x => x.tipo === tipo && x.stato !== "errore" && +x.dati.sid === +sid) }
async function apertiLocali() { return new Set((await kv("aperti")) || []) }
async function progVista(data) {
  S.progData = data = data || S.progData || oggiIso(); S.progSq = null;
  const disegna = (L, carica) => {
    const oggi = oggiIso(), gg = data === oggi ? "Oggi" : data === spostaGiorno(oggi, 1) ? "Domani" : data === spostaGiorno(oggi, -1) ? "Ieri" : "";
    let h = `<div class="card">${indietro()}<h1>La mia programmazione</h1>
      <div dir="ltr" style="display:grid;grid-template-columns:72px 1fr 72px;gap:8px;align-items:center"><button class="big chiaro" data-g="-1" style="min-height:64px;margin:0">◀</button>
      <label class="big chiaro" style="min-height:64px;margin:0;font-size:19px;flex-direction:column;gap:0;position:relative">${gg ? `<small style="font-weight:800">${gg}</small>` : ""}${esc(dataTesto(data))}<input type="date" id="pd" value="${data}" style="position:absolute;inset:0;opacity:0;margin:0"></label>
      <button class="big chiaro" data-g="1" style="min-height:64px;margin:0">▶</button></div>${data !== oggi ? `<button class="btn chiaro piccolo" data-g="0">Torna a oggi</button>` : ""}${carica ? `<p class="nota">Aggiorno…</p>` : ""}</div>`;
    if (L && !L.length) h += `<div class="card"><p>Nessuna programmazione validata per te in questo giorno.</p><p class="nota">Le programmazioni compaiono quando l'ufficio le valida.</p></div>`;
    else if (!L) h += carica ? "" : `<div class="card"><p class="nota">Senza rete si vedono solo le programmazioni di oggi e di domani o quelle già aperte.</p></div>`;
    else h += L.map(s => { const ap = s.documenti.filter(x => x.aperto).length;
      return `<button class="scelta" data-sq="${s.id}" style="border-left:8px solid ${s.stato === "presa" ? "#1d6b3f" : "#e0a100"}"><b>${s.cantiere ? esc(s.cantiere.codice) : esc(t("Squadra {n}", { n: s.numero }))}</b><span class="nota">${s.cantiere ? esc(s.cantiere.descrizione) : ""}</span>
        <span class="nota">${esc(t(s.turno))}${s.orario ? " · " + esc(s.orario) : ""}${s.inizio ? " · " + esc(t("Dalle {ora}", { ora: s.inizio })) : ""}</span>
        <span style="display:block;margin-top:6px">${s.stato === "presa" ? `<span class="pill">✔ presa in carico</span>` : `<span class="pill avv">da prendere in carico</span>`} ${s.documenti.length ? `<span class="pill">📄 ${esc(t("{a} di {n} aperti", { a: ap, n: s.documenti.length }))}</span>` : ""} ${s.prestazione ? `<span class="pill">📝 ${esc(s.prestazione.numero)}</span>` : ""}</span></button>` }).join("");
    vista(h, "prog"); legaIndietro();
    document.querySelectorAll("[data-g]").forEach(b => b.onclick = () => progVista(+b.dataset.g ? spostaGiorno(data, +b.dataset.g) : oggiIso()));
    $("pd").onchange = () => { if ($("pd").value) progVista($("pd").value) };
    document.querySelectorAll("[data-sq]").forEach(b => b.onclick = () => sqVista(+b.dataset.sq));
  };
  S.progL = await progDati(data, false); disegna(S.progL, S.online);
  if (S.online) { S.progL = await progDati(data, true); if (S.schermata === "prog" && S.progData === data) disegna(S.progL, false) }
}
async function sqCorrente(sid) { const L = S.progL || []; const s = L.find(x => x.id === sid); if (!s) return null;
  const A = await apertiLocali(); s.documenti.forEach(x => { if (A.has(`${sid}:${x.tipo}:${x.id}`)) x.aperto = true }); return s }
async function sqVista(sid) {
  S.progSq = sid; const s = await sqCorrente(sid); if (!s) return progVista();
  const ap = s.documenti.filter(x => x.aperto).length, tutti = ap === s.documenti.length, presaInv = inCoda("presa", sid).length, prestInv = inCoda("prestazione", sid).length;
  let h = `<div class="card">${indietro(() => progVista(), "◀ Programmazione")}<p class="nota">${esc(dataTesto(s.data))} · ${esc(t("squadra {n}", { n: s.numero }))}</p><h1>${s.cantiere ? esc(s.cantiere.codice) : esc(t("Squadra {n}", { n: s.numero }))}</h1>
    ${s.cantiere ? `<p>${esc(s.cantiere.descrizione)}${s.cantiere.odl ? `<br><span class="nota">ODL ${esc(s.cantiere.odl)}</span>` : ""}</p>` : ""}
    <p><b>${esc(t(s.turno))}</b>${s.orario ? " · " + esc(s.orario) : ""}${s.inizio ? `<br>${esc(t("Inizio {ora}", { ora: s.inizio }))}` : ""}${s.fine ? ` · ${esc(t("fine {ora}", { ora: s.fine }))}` : ""}</p>
    ${s.luogo ? `<p>🛣️ ${esc(s.luogo)}</p>` : ""}${s.lat != null ? `<a class="btn chiaro piccolo" href="https://www.google.com/maps/search/?api=1&query=${s.lat},${s.lon}" target="_blank" rel="noopener">📍 Apri la mappa</a>` : ""}
    ${s.siv ? `<p><b>SIV ${esc(s.siv)}</b></p>` : ""}${s.descrizione ? `<p style="white-space:pre-wrap">${esc(s.descrizione)}</p>` : ""}${s.note ? `<p class="nota" style="white-space:pre-wrap">${esc(s.note)}</p>` : ""}</div>
    <button class="big ${tutti ? "chiaro" : ""}" id="doc">📄 Documenti<small>${esc(s.documenti.length ? t("{a} di {n} aperti", { a: ap, n: s.documenti.length }) : t("nessun documento"))}</small></button>
    <button class="big chiaro" id="mem">👷 Squadra e mezzi<small>${esc(t("{p} persone · {m} mezzi", { p: s.membri.length, m: s.risorse.length }))}</small></button>`;
  if (s.sonoPreposto) h += s.stato === "presa" ? `<button class="big verde" disabled>✔ Presa in carico<small>${esc(s.presaIl)}</small></button>`
    : presaInv ? `<button class="big verde" disabled>✔ Presa in carico<small>in attesa di rete</small></button>`
    : `<button class="big verde" id="presa">✅ Prendo in carico<small>${tutti ? "hai aperto tutti i documenti" : "prima apri tutti i documenti"}</small></button>`;
  if (s.puoPrestazione) h += s.prestazione ? `<button class="big chiaro" id="pvedi">📝 Prestazione ${esc(s.prestazione.numero)}<small>vedi le ore</small></button>`
    : prestInv ? `<button class="big chiaro" disabled>📝 Prestazione<small>in attesa di rete</small></button>` : `<button class="big" id="pnuova">📝 Genera la prestazione</button>`;
  vista(h, "sq"); legaIndietro(() => progVista());
  const on = (id, f) => { const b = $(id); if (b) b.onclick = f };
  on("doc", () => docVista(sid)); on("mem", () => membriVista(sid)); on("pnuova", () => prestFlusso(sid)); on("pvedi", () => prestVedi(sid));
  on("presa", async () => {
    if (!tutti) return docVista(sid, "Per prendere in carico apri prima tutti i documenti.");
    if (!(await conferma("Prendi in carico la programmazione? Confermi di aver letto i documenti e di averli condivisi con la squadra.", "Prendo in carico", "Annulla"))) return;
    const ev = await accoda({ tipo: "presa", quando: new Date().toISOString(), dati: { sid } }); await sincronizza(); const e = S.esiti[ev.uuid];
    if (e && !e.ok && !e.riprova) alert(e.errore); else if (e && e.ok) { s.stato = "presa"; s.presaIl = new Date().toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }) }
    sqVista(sid);
  });
}
async function docVista(sid, msg) {
  const s = await sqCorrente(sid); if (!s) return progVista(); const salvati = new Set((await DB.chiavi("file")).map(String));
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>Documenti</h1>${msg ? `<p class="avv"><b>${esc(msg)}</b></p>` : ""}<p class="nota">Apri ogni documento: l'apertura viene registrata (serve per la presa in carico).</p>
    ${s.documenti.map((x, i) => `<button class="scelta" data-d="${i}" style="${x.aperto ? "border-color:#1d6b3f" : ""}"><b>${x.aperto ? "✔" : x.tipo !== "allegato" ? "🚧" : "📄"} ${esc(x.tipo === "foglio" ? t(x.nome) : x.nome)}</b><span class="nota">${x.aperto ? "aperto" : "da aprire"}${salvati.has(chiaveDoc(sid, x)) ? " · salvato sul telefono" : ""}${!x.file ? " · immagine non disponibile" : ""}</span></button>`).join("") || `<p class="nota">Nessun documento per questa squadra.</p>`}</div>`, "doc");
  legaIndietro(() => sqVista(sid));
  document.querySelectorAll("[data-d]").forEach(b => b.onclick = () => apriDocumento(s, s.documenti[+b.dataset.d]));
}
async function segnaAperto(s, x) {
  if (x.aperto) return; const A = await apertiLocali(); A.add(`${s.id}:${x.tipo}:${x.id}`); await kv("aperti", [...A]); x.aperto = true;
  await accoda({ tipo: "apertura", quando: new Date().toISOString(), dati: { sid: s.id, docTipo: x.tipo, docId: x.id } }); sincronizza();
}
async function scaricaFile(sid, x) {
  const r = await api("app_allegato", { q: `&tipo=${x.tipo}&sid=${sid}&id=${x.id}`, tempo: 90000 });
  const f = { nome: x.nome, mime: r.headers.get("Content-Type") || "", blob: await r.blob() }; await DB.put("file", f, chiaveDoc(sid, x)); return f;
}
async function scaricaDocumenti() {
  if (!S.stato || S.scaricando || !S.online) return; S.scaricando = true;
  try {
    const voluti = new Map(); for (const L of Object.values(S.stato.programmazione || {})) for (const s of L) for (const x of s.documenti) if (x.file) voluti.set(chiaveDoc(s.id, x), [s.id, x]);
    const ci = new Set((await DB.chiavi("file")).map(String));
    for (const k of ci) if (!voluti.has(k)) await DB.del("file", k);   // i documenti dei giorni passati si tolgono dal telefono
    for (const [k, [sid, x]] of voluti) if (!ci.has(k)) await scaricaFile(sid, x);
  } catch (x) { } finally { S.scaricando = false }
}
async function apriDocumento(s, x) {
  if (!x.file) { await segnaAperto(s, x); alert("L'immagine di questo schema non è nel programma: consulta il documento del cliente."); return docVista(s.id) }
  let f = await DB.get("file", chiaveDoc(s.id, x));
  if (!f) { try { vista(`<div class="card centro"><h2>Scarico il documento…</h2><div class="giro"></div></div>`); f = await scaricaFile(s.id, x) } catch (e) { alert(e instanceof ErrRete ? "Senza rete questo documento non si può scaricare." : e.message); return docVista(s.id) } }
  await segnaAperto(s, x);
  if (f.mime.includes("html")) {   // foglio della segnaletica: si legge dentro l'app (anche senza rete)
    vista(`<div class="card viewer" style="padding:8px">${indietro(() => docVista(s.id))}<iframe id="fg" class="no-tr" style="width:100%;border:0;min-height:70vh" title=""></iframe></div>`, "foglio");
    legaIndietro(() => docVista(s.id)); const fr = $("fg"); fr.onload = () => { try { fr.style.height = (fr.contentDocument.documentElement.scrollHeight + 20) + "px" } catch (e) { } }; fr.srcdoc = await f.blob.text(); return
  }
  const FS = NATIVO ? PLUG("Filesystem") : null, FO = NATIVO ? PLUG("FileOpener") : null;
  if (FS && FO && !f.mime.startsWith("image/") && !f.mime.includes("html")) {   // app installata: il documento si apre con l'app del telefono (lettore PDF)
    try {
      const b64 = await new Promise(ok => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(",")[1]); r.readAsDataURL(f.blob) });
      const w = await FS.writeFile({ path: "doc-" + chiaveDoc(s.id, x) + "-" + f.nome.replace(/[^\w.\-]/g, "_"), data: b64, directory: "CACHE" });
      await FO.openFile({ path: w.uri, mimeType: f.mime }); return docVista(s.id);
    } catch (e) { }
  }
  const u = URL.createObjectURL(f.blob);
  if (f.mime.startsWith("image/")) { vista(`<div class="card viewer">${indietro(() => docVista(s.id))}<h2>${esc(x.nome)}</h2><img src="${u}" alt=""></div>`); legaIndietro(() => docVista(s.id)); return }
  const a = document.createElement("a"); a.href = u; a.target = "_blank"; a.rel = "noopener"; if (!f.mime.includes("pdf")) a.download = f.nome; document.body.appendChild(a); a.click(); a.remove();
  docVista(s.id);
}
const RUOLI = { preposto: "preposto", primo_soccorso: "primo soccorso", antincendio: "antincendio" };
async function membriVista(sid) {
  const s = await sqCorrente(sid); if (!s) return progVista(); const nome = id => (s.membri.find(m => m.dipendenteId === id) || {}).nome || "";
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>Squadra</h1>${s.membri.map(m => `<div class="riga"><span><b>${esc(m.nome)}</b>${m.ruoli.length ? `<br><span class="nota">${m.ruoli.map(r => esc(t(RUOLI[r] || r.replace(/_/g, " ")))).join(", ")}</span>` : ""}</span>${m.telefono ? `<a class="btn chiaro piccolo" style="width:auto;margin:0" href="tel:${esc(m.telefono)}">📞</a>` : ""}</div>`).join("")}</div>
    <div class="card"><h2>Mezzi e attrezzature</h2>${s.risorse.map(r => `<div class="riga"><span><b>${esc(r.targa || r.codice)}</b> ${esc(r.tipo || r.descrizione || "")}</span><span class="nota">${r.dipendenteId ? "guida " + esc(nome(r.dipendenteId)) : ""}</span></div>`).join("") || `<p class="nota">Nessun mezzo.</p>`}</div>`, "mem");
  legaIndietro(() => sqVista(sid));
}
async function prestVedi(sid) {
  const s = await sqCorrente(sid), p = s.prestazione;
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>Prestazione ${esc(p.numero)}</h1>${p.descrizione ? `<p>${esc(p.descrizione)}</p>` : ""}${p.righe.map(r => `<div class="riga"><span>${r.tipo === "personale" ? "👷" : "🚚"} ${esc(r.nome)}</span><b>${ore(r.ore)} h</b></div>`).join("")}
    <p class="nota">Per modificarla usa il gestionale.</p></div>`, "pv"); legaIndietro(() => sqVista(sid));
}
/* prestazione guidata: persone, mezzi, lavori eseguiti, riepilogo */
async function prestFlusso(sid) {
  const s = await sqCorrente(sid); const P = s.oreProposte || {};
  S.flusso = { tipo: "prestazione", sid, persone: s.membri.map(m => ({ id: m.dipendenteId, nome: m.nome, ore: +(P[m.dipendenteId] ?? 8) })),
    mezzi: s.risorse.map(r => ({ genere: r.genere, refId: r.refId, nome: (r.targa || r.codice) + " " + (r.tipo || ""), op: r.dipendenteId, opNome: (s.membri.find(m => m.dipendenteId === r.dipendenteId) || {}).nome || "", daDip: !!r.dipendenteId, ore: 8 })),
    descrizione: s.descrizione || "", note: "" };
  prestPersone();
}
const oreCtrl = (k, v) => `<div style="display:grid;grid-template-columns:64px 1fr 64px;gap:8px;align-items:center;margin-top:6px"><button class="big chiaro" data-meno="${k}" style="min-height:56px;margin:0">−</button><div class="centro" style="font-size:26px;font-weight:800">${ore(v)} h</div><button class="big chiaro" data-piu="${k}" style="min-height:56px;margin:0">+</button></div>`;
function legaOre(L, ridisegna) {
  document.querySelectorAll("[data-meno]").forEach(b => b.onclick = () => { const x = L[+b.dataset.meno]; x.ore = Math.max(0, Math.round((x.ore - 0.5) * 2) / 2); ridisegna() });
  document.querySelectorAll("[data-piu]").forEach(b => b.onclick = () => { const x = L[+b.dataset.piu]; x.ore = Math.min(24, Math.round((x.ore + 0.5) * 2) / 2); ridisegna() });
}
function prestPersone() {
  const F = S.flusso, y = scrollY;
  vista(`<div class="card">${indietro(() => sqVista(F.sid))}<p class="nota">${esc(t("Prestazione · passo {p} di 4", { p: 1 }))}</p><h1>Ore delle persone</h1><p class="nota">Proposte dalle timbrature o dall'orario della squadra. 0 = non ha lavorato.</p></div>
    ${F.persone.map((p, i) => `<div class="card" style="${p.ore ? "" : "opacity:.55"}"><b>${esc(p.nome)}</b>${oreCtrl(i, p.ore)}</div>`).join("")}<button class="big" id="avanti">Avanti ▶</button>`, "prest");
  scrollTo(0, y); legaIndietro(() => sqVista(F.sid)); legaOre(F.persone, prestPersone);
  $("avanti").onclick = () => { if (!F.persone.some(p => p.ore > 0)) { alert("Indica le ore di almeno una persona."); return } F.mezzi.length ? prestMezzi() : prestLavori() };
}
function prestMezzi() {
  const F = S.flusso, y = scrollY, oreDi = id => (F.persone.find(p => p.id === id) || { ore: 0 }).ore;
  vista(`<div class="card">${indietro(prestPersone)}<p class="nota">${esc(t("Prestazione · passo {p} di 4", { p: 2 }))}</p><h1>Ore dei mezzi</h1></div>
    ${F.mezzi.map((m, i) => `<div class="card"><b>🚚 ${esc(m.nome)}</b>${m.op ? `<button class="scelta ${m.daDip ? "sel" : ""}" data-dd="${i}" style="margin-top:8px">${m.daDip ? "✔" : "○"} ${esc(t("Stesse ore di {nome}", { nome: m.opNome }))} (${ore(oreDi(m.op))} h)</button>` : ""}${m.daDip ? "" : oreCtrl(i, m.ore)}</div>`).join("")}<button class="big" id="avanti">Avanti ▶</button>`, "prest");
  scrollTo(0, y); legaIndietro(prestPersone); legaOre(F.mezzi, prestMezzi);
  document.querySelectorAll("[data-dd]").forEach(b => b.onclick = () => { const m = F.mezzi[+b.dataset.dd]; m.daDip = !m.daDip; if (!m.daDip) m.ore = oreDi(m.op) || 8; prestMezzi() });
  $("avanti").onclick = prestLavori;
}
function prestLavori() {
  const F = S.flusso;
  vista(`<div class="card">${indietro(() => F.mezzi.length ? prestMezzi() : prestPersone())}<p class="nota">${esc(t("Prestazione · passo {p} di 4", { p: 3 }))}</p><h1>Lavori eseguiti</h1>
    <label>Descrizione</label><textarea id="ds" rows="4">${esc(F.descrizione)}</textarea><label>Note (facoltative)</label><textarea id="nt" rows="3">${esc(F.note)}</textarea><button class="big" id="avanti">Avanti ▶</button></div>`, "prest");
  const salva = () => { F.descrizione = $("ds").value.trim(); F.note = $("nt").value.trim() };
  legaIndietro(() => { salva(); F.mezzi.length ? prestMezzi() : prestPersone() }); $("avanti").onclick = () => { salva(); prestRiepilogo() };
}
function prestRiepilogo() {
  const F = S.flusso, oreDi = id => (F.persone.find(p => p.id === id) || { ore: 0 }).ore;
  vista(`<div class="card">${indietro(prestLavori)}<p class="nota">${esc(t("Prestazione · passo {p} di 4", { p: 4 }))}</p><h1>Controlla e crea</h1>
    ${F.persone.filter(p => p.ore > 0).map(p => `<div class="riga"><span>👷 ${esc(p.nome)}</span><b>${ore(p.ore)} h</b></div>`).join("")}
    ${F.mezzi.map(m => `<div class="riga"><span>🚚 ${esc(m.nome)}</span><b>${ore(m.daDip ? oreDi(m.op) : m.ore)} h</b></div>`).join("")}
    ${F.descrizione ? `<p><span class="nota">Lavori</span><br>${esc(F.descrizione)}</p>` : ""}<button class="big verde" id="crea">📝 Crea la prestazione</button></div>`, "prest");
  legaIndietro(prestLavori);
  $("crea").onclick = async () => {
    $("crea").disabled = true;
    const righe = [...F.persone.filter(p => p.ore > 0).map(p => ({ tipo: "personale", dipendenteId: p.id, quantita: p.ore })),
      ...F.mezzi.map(m => ({ tipo: m.genere, refId: m.refId, oreDaDip: m.daDip ? 1 : 0, quantita: m.daDip ? oreDi(m.op) : m.ore })).filter(r => r.quantita > 0)];
    const ev = await accoda({ tipo: "prestazione", quando: new Date().toISOString(), dati: { sid: F.sid, righe, descrizione: F.descrizione, note: F.note } });
    vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`); await sincronizza(); const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>Prestazione ${esc(e.numero || "")} creata</h1>${(e.avvisi || []).length ? `<p class="avv">${e.avvisi.map(esc).join("<br>")}</p>` : ""}`
      : e && !e.riprova ? `<div class="fatto ko">✖</div><h1>Non creata</h1><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>Salvata sul telefono</h1><p class="avv">La prestazione verrà creata appena c'è rete.</p>`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = async () => { await progDati(S.progData, true).then(L => S.progL = L); sqVista(F.sid) };
  };
}

/* ---------------- anomalia di un mezzo ---------------- */
function anomaliaFlusso() { S.flusso = { tipo: "anomalia", foto: [], fermo: null }; anomaliaTarga() }
function anomaliaTarga() {
  const F = S.flusso, tg = [...new Set([...(S.stato.squadre || [])].flatMap(s => s.mezzi.map(m => m.targa)))];
  vista(`<div class="card">${indietro()}<h1>Quale mezzo?</h1>${tg.map(t => `<button class="scelta" data-t="${esc(t)}"><b>🚚 ${esc(t)}</b></button>`).join("")}
    <label>${tg.length ? "Un altro mezzo: scrivi la targa" : "Scrivi la targa"}</label><input id="tg" style="text-transform:uppercase" value="${esc(F.targa && !tg.includes(F.targa) ? F.targa : "")}"><button class="big" id="avanti">Avanti ▶</button></div>`);
  legaIndietro();
  document.querySelectorAll("[data-t]").forEach(b => b.onclick = () => { F.targa = b.dataset.t; anomaliaDescr() });
  $("avanti").onclick = () => { const v = $("tg").value.trim().toUpperCase(); if (!v) { $("tg").focus(); return } F.targa = v; anomaliaDescr() };
}
function anomaliaDescr() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>Cosa non va?</h1><p>Mezzo <b>${esc(F.targa)}</b></p><textarea id="ds" rows="5" placeholder="Descrivi il problema">${esc(F.descrizione || "")}</textarea>
    <h3>Il mezzo si può usare?</h3><div class="risposte"><button class="big verde" data-f="0" style="${F.fermo === 0 ? "outline:5px solid #f2b705" : ""}">Sì, si può usare</button><button class="big rosso" data-f="1" style="${F.fermo === 1 ? "outline:5px solid #f2b705" : ""}">No, è fermo</button></div></div>`);
  legaIndietro(anomaliaTarga);
  document.querySelectorAll("[data-f]").forEach(b => b.onclick = () => { F.descrizione = $("ds").value.trim(); if (!F.descrizione) { $("ds").focus(); $("ds").placeholder = "Scrivi prima cosa non va"; return } F.fermo = +b.dataset.f; anomaliaFoto() });
}
function anomaliaFoto() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>Foto</h1><p class="nota">Facoltative, al massimo 6.</p><div class="foto">${F.foto.map(f => `<img src="${URL.createObjectURL(f)}" alt="">`).join("")}</div>
    ${F.foto.length < 6 ? `<label class="big chiaro" style="color:#0f4c5c">📷 Scatta una foto<input type="file" id="ff" accept="image/*" capture="environment" style="display:none"></label>` : ""}
    <button class="big" id="avanti">${F.foto.length ? "Avanti ▶" : "Avanti senza foto ▶"}</button></div>`);
  legaIndietro(anomaliaDescr);
  const ff = $("ff"); if (ff) ff.onchange = async () => { const f = ff.files[0]; if (f) { S.inCorso = true; F.foto.push(await riduci(f)); S.inCorso = false } anomaliaFoto() };
  $("avanti").onclick = anomaliaRiepilogo;
}
/* foto ridotte (lato lungo 1600 px) per inviarle anche con poca rete */
function riduci(f) {
  return new Promise(ok => {
    const u = URL.createObjectURL(f), im = new Image();
    im.onload = () => { const r = Math.min(1, 1600 / Math.max(im.width, im.height)), c = document.createElement("canvas"); c.width = Math.round(im.width * r); c.height = Math.round(im.height * r); c.getContext("2d").drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u); c.toBlob(b => ok(b || f), "image/jpeg", 0.8) };
    im.onerror = () => ok(f); im.src = u;
  });
}
function anomaliaRiepilogo() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>Controlla e invia</h1><p><span class="nota">Mezzo</span><br><b>${esc(F.targa)}</b></p><p><span class="nota">Problema</span><br>${esc(F.descrizione)}</p>
    <p><span class="nota">Si può usare?</span><br><b class="${F.fermo ? "ko" : "ok"}">${F.fermo ? "No, è fermo" : "Sì"}</b></p><p><span class="nota">Foto</span><br>${F.foto.length || "nessuna"}</p><button class="big verde" id="invia">Invia la segnalazione</button></div>`);
  legaIndietro(anomaliaFoto);
  $("invia").onclick = async () => {
    $("invia").disabled = true; const s0 = (S.stato.squadre || [])[0];
    const ev = await accoda({ tipo: "anomalia", quando: new Date().toISOString(), dati: { targa: F.targa, descrizione: F.descrizione, fermo: F.fermo ? "1" : "", cantiereId: s0 ? String(s0.cantiereId) : "" }, foto: F.foto });
    vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`); await sincronizza();
    const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>Segnalazione inviata</h1><p>Grazie!</p>` : e ? `<div class="fatto ko">✖</div><h1>Non inviata</h1><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>Salvata sul telefono</h1><p class="avv">Verrà inviata da sola appena c'è rete.</p>`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = home;
  };
}

/* ---------------- storico delle timbrature ---------------- */
async function storicoVista() {
  let D = await kv("storico");
  const disegna = (D, carica) => {
    const da = S.coda.filter(x => x.tipo === "timbratura").sort((a, b) => b.quando.localeCompare(a.quando));
    let h = `<div class="card">${indietro()}<h1>Le mie timbrature</h1>${D ? `<p class="nota">${esc(t("Ore notturne: dalle {da} alle {a}.", { da: D.notte.da, a: D.notte.a }))}</p>` : ""}${carica ? `<p class="nota">Aggiorno…</p>` : ""}</div>`;
    if (da.length) h += `<div class="card"><h2>Da inviare</h2>${da.map(x => `<div class="riga"><span>${x.dati.tbTipo === "inizio" ? "▶ inizio" : "■ fine"} ${esc(new Date(x.quando).toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }))}</span><span class="pill ${x.stato === "errore" ? "ko" : "avv"}">${x.stato === "errore" ? "non accettata" : "in attesa di rete"}</span></div>`).join("")}</div>`;
    if (D) h += D.giorni.map(g => `<div class="card"><h2>${esc(dataTesto(g.data))}</h2>${g.righe.map(r => `<div class="riga"><span><b>${esc(r.cantiere || "sede")}</b><br>${esc(r.inizio || "?")}–${esc(r.fine || (r.aperta ? "in corso" : "?"))}${r.fineGiornoDopo ? " (giorno dopo)" : ""}${r.segnalate ? ` <span class="pill avv">posizione da verificare</span>` : ""}</span>
      <span style="text-align:right"><b>${ore(r.nette)} h</b>${r.pausa ? `<br><span class="nota">pausa ${ore(r.pausa)}</span>` : ""}${r.notturne ? `<br><span class="nota">🌙 ${ore(r.notturne)} notturne</span>` : ""}</span></div>`).join("")}
      ${g.confermate.length ? `<p class="nota ok">✔ Confermate dall'ufficio: ${g.confermate.map(c => `${ore(c.ore)} h${c.notturne ? ` (🌙 ${ore(c.notturne)})` : ""}${c.cantiere ? " " + esc(c.cantiere) : ""}`).join(", ")}</p>` : ""}</div>`).join("") || `<div class="card"><p class="nota">Nessuna timbratura negli ultimi giorni.</p></div>`;
    else if (!carica) h += `<div class="card"><p class="nota">Serve la rete per vedere lo storico la prima volta.</p></div>`;
    vista(h, "storico"); legaIndietro();
  };
  disegna(D, true);
  try { D = await api("app_storico", { q: "&giorni=45" }); await kv("storico", D) } catch (x) { }
  if (S.schermata === "storico") disegna(D, false);
}

/* ---------------- telefono e aiuto ---------------- */
async function impostazioniVista() {
  const st = S.stato;
  vista(`<div class="card">${indietro()}<h1>Telefono e aiuto</h1><p><span class="nota">Utente</span><br><b>${esc(st.dipendente.nome)}</b> · ${esc(st.profilo)}</p><p><span class="nota">Azienda</span><br>${esc(st.dipendente.azienda)}</p>
    <p><span class="nota">App</span><br>versione ${VERSIONE}${NATIVO ? " · " + esc(CAP.getPlatform()) : " · dal browser"}</p>
    <p><span class="nota">Posizione</span><br>${st.gps && st.gps.periodico ? esc(t("alla timbratura di inizio e di fine e, mentre lavori, ogni {ore} ore. Fuori dal lavoro mai.", { ore: ore(st.gps.ore) })) : "solo alla timbratura di inizio e di fine."}</p>
    <button class="btn" id="agg">Aggiorna i dati adesso</button>${(st.lingue || []).length > 1 ? `<button class="btn chiaro" id="lng">${esc(t("🌐 Lingua"))} · <span class="no-tr">${esc(((st.lingue || []).find(x => x.codice === L.cod) || {}).nativo || "Italiano")}</span></button>` : ""}<button class="btn chiaro" id="pin">Cambia il PIN</button><button class="btn rosso" id="esci">Disattiva l'app su questo telefono</button></div>`);
  legaIndietro();
  $("agg").onclick = async () => { $("agg").textContent = t("Aggiorno…"); await aggiorna(); if (S.token && S.stato) impostazioniVista() };
  $("pin").onclick = () => pinVista("nuovo");
  if ($("lng")) $("lng").onclick = () => linguaVista(impostazioniVista);
  $("esci").onclick = async () => {
    const n = S.coda.filter(x => x.stato !== "errore").length;
    if (!(await conferma(n ? t("Ci sono {n} azioni non ancora inviate che andranno perse. Disattivare comunque?", { n }) : "Disattivare l'app su questo telefono? Per riattivarla servirà un nuovo codice.", "Disattiva", "Annulla"))) return;
    try { await api("app_esci", { body: {} }) } catch (x) { }
    disattivato("App disattivata su questo telefono.");
  };
}

/* ---------------- posizione periodica (solo con la timbratura aperta) ---------------- */
async function gpsControlla() {
  const st = S.stato, ap = aperta();
  if (!S.token || !st || !st.gps || !st.gps.periodico || !ap) return gpsFerma();
  const ogni = st.gps.ore * 3600000;
  const BG = NATIVO ? PLUG("BackgroundGeolocation") : null;
  if (BG && !S.watcher) {   // app installata: la posizione arriva anche con il telefono in tasca
    try {
      S.watcher = await BG.addWatcher({ backgroundTitle: t("IGSA · al lavoro"), backgroundMessage: t("Posizione ogni {ore} ore mentre la timbratura è aperta", { ore: ore(st.gps.ore) }), requestPermissions: true, stale: false, distanceFilter: 100 },
        (loc, err) => { if (!err && loc) gpsRegistra({ lat: loc.latitude, lon: loc.longitude, prec: Math.round(loc.accuracy || 0) }, ogni) });
    } catch (x) { S.watcher = null }
  }
  const ult = (await kv("ultimaPos")) || 0;
  if (Date.now() - ult >= ogni - 60000) { const p = await posizione(15000); if (p) gpsRegistra(p, ogni) }
}
async function gpsRegistra(p, ogni) {
  const ult = (await kv("ultimaPos")) || 0; if (Date.now() - ult < ogni - 60000 || !aperta()) return;
  await kv("ultimaPos", Date.now()); await accoda({ tipo: "posizione", quando: new Date().toISOString(), dati: { lat: p.lat, lon: p.lon, prec: p.prec } }); sincronizza();
}
function gpsFerma() { const BG = NATIVO ? PLUG("BackgroundGeolocation") : null; if (BG && S.watcher) { BG.removeWatcher({ id: S.watcher }).catch(() => { }); } S.watcher = null }

avvio();
