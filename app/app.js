/* IGSA lavoro — app degli operai e dei capisquadra (funziona anche senza rete).
   Schermate guidate a pulsanti grandi. Tutto quello che si fa senza rete resta in coda nel telefono e si invia appena c'è rete (una volta sola: uuid). */
"use strict";
const VERSIONE = "1.37.0";
// 1.34.0: ambiente di prova (formazione): l'app parla con la prova e usa un archivio sul telefono separato (token, coda e documenti non si mescolano)
const PROVA = (() => { try { return localStorage.getItem("igsaProva") || "" } catch (x) { return "" } })();
const BASE = (PROVA || window.IGSA_SERVER || new URL("../", location.href).href).replace(/\/?$/, "/");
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

/* ---------------- archivio nel telefono (IndexedDB), cifrato con il PIN (dalla 1.8.0) ----------------
   I dati (token, programmazione, coda degli invii, foto, documenti) sono cifrati con AES-GCM con una chiave casuale dell'app;
   quella chiave è salvata cifrata con una chiave ricavata dal PIN (PBKDF2). Restano in chiaro solo PIN (sale e chiave cifrata), lingua e traduzioni. */
const KV_CHIARO = k => k === "pin" || k === "lingua" || k === "lingue" || String(k).startsWith("diz:");
const CIFRA = { dk: null, raw: null };   // chiave dei dati, solo in memoria dopo il PIN
async function impacchetta(v) {
  const blobs = []; const j = new TextEncoder().encode(JSON.stringify(v, (k, x) => x instanceof Blob ? { __b: blobs.push(x) - 1, t: x.type } : x));
  const parti = [j, ...await Promise.all(blobs.map(async b => new Uint8Array(await b.arrayBuffer())))];
  const out = new Uint8Array(parti.reduce((n, x) => n + 4 + x.length, 0)); const dv = new DataView(out.buffer); let o = 0;
  for (const x of parti) { dv.setUint32(o, x.length); out.set(x, o + 4); o += 4 + x.length }
  return out;
}
function spacchetta(buf) {
  const u = new Uint8Array(buf), dv = new DataView(u.buffer, u.byteOffset, u.byteLength), parti = []; let o = 0;
  while (o < u.length) { const n = dv.getUint32(o); parti.push(u.subarray(o + 4, o + 4 + n)); o += 4 + n }
  return JSON.parse(new TextDecoder().decode(parti[0]), (k, x) => x && typeof x === "object" && x.__b !== undefined && typeof x.t === "string" ? new Blob([parti[x.__b + 1]], { type: x.t }) : x);
}
async function cifra(v) { const iv = crypto.getRandomValues(new Uint8Array(12)); return { __c: 1, iv, d: await crypto.subtle.encrypt({ name: "AES-GCM", iv }, CIFRA.dk, await impacchetta(v)) } }
async function decifra(x) { return spacchetta(await crypto.subtle.decrypt({ name: "AES-GCM", iv: x.iv }, CIFRA.dk, x.d)) }
const cifrato = x => !!(x && typeof x === "object" && x.__c === 1 && x.d);
const DB = {
  db: null,
  apri() { return new Promise((ok, ko) => { const r = indexedDB.open(PROVA ? "igsa-app-prova" : "igsa-app", 1); r.onupgradeneeded = () => { const d = r.result; d.createObjectStore("kv"); d.createObjectStore("coda", { keyPath: "uuid" }); d.createObjectStore("file") }; r.onsuccess = () => { this.db = r.result; ok() }; r.onerror = () => ko(r.error) }) },
  _t(st, modo, f) { return new Promise((ok, ko) => { const t = this.db.transaction(st, modo); const r = f(t.objectStore(st)); t.oncomplete = () => ok(r && r.result); t.onerror = () => ko(t.error) }) },
  rget(st, k) { return this._t(st, "readonly", s => s.get(k)) },
  rput(st, v, k) { return this._t(st, "readwrite", s => k === undefined ? s.put(v) : s.put(v, k)) },
  rtutti(st) { return this._t(st, "readonly", s => s.getAll()) },
  async _da(st, k, x) {   // valore letto → valore in chiaro (undefined se cifrato e l'app è bloccata o la chiave non è quella giusta)
    if (!cifrato(x)) return x;   // dati in chiaro della 1.7 (prima del passaggio) e voci in chiaro
    if (!CIFRA.dk) return undefined;
    try { return await decifra(x) } catch (e) { return undefined }
  },
  async _a(st, v, k) {   // valore da scrivere → cifrato (tranne PIN, lingua e traduzioni)
    if (st === "kv" && KV_CHIARO(k)) return v;
    if (!CIFRA.dk) throw new Error("App bloccata: scrivi il PIN.");
    const c = await cifra(v); if (st === "coda") c.uuid = v.uuid; return c;
  },
  async get(st, k) { return this._da(st, k, await this.rget(st, k)) },
  async put(st, v, k) { return this.rput(st, await this._a(st, v, k), k) },
  del(st, k) { return this._t(st, "readwrite", s => s.delete(k)) },
  async tutti(st) { return (await Promise.all((await this.rtutti(st)).map(x => this._da(st, null, x)))).filter(x => x !== undefined) },
  chiavi(st) { return this._t(st, "readonly", s => s.getAllKeys()) },
  svuota(st) { return this._t(st, "readwrite", s => s.clear()) }
};
const kv = (k, v) => v === undefined ? DB.get("kv", k) : DB.put("kv", v, k);
/* chiave dei dati: nuova (al primo accesso o passando dal vecchio PIN), protetta dal PIN, sbloccata con il PIN */
async function chiaveNuova() { CIFRA.raw = crypto.getRandomValues(new Uint8Array(32)); CIFRA.dk = await crypto.subtle.importKey("raw", CIFRA.raw, "AES-GCM", false, ["encrypt", "decrypt"]) }
async function chiaveDaPin(pin, sale, giri) {
  const base = await crypto.subtle.importKey("raw", new TextEncoder().encode(pin), "PBKDF2", false, ["deriveKey"]);
  return crypto.subtle.deriveKey({ name: "PBKDF2", salt: sale, iterations: giri, hash: "SHA-256" }, base, { name: "AES-GCM", length: 256 }, false, ["encrypt", "decrypt"]);
}
async function pinSalva(pin) {   // PIN nuovo o cambiato: la chiave dei dati resta la stessa, cambia solo come è protetta
  const sale = crypto.getRandomValues(new Uint8Array(16)), giri = 200000, iv = crypto.getRandomValues(new Uint8Array(12));
  const k = await chiaveDaPin(pin, sale, giri);
  await kv("pin", { v: 2, sale, giri, iv, dk: await crypto.subtle.encrypt({ name: "AES-GCM", iv }, k, CIFRA.raw), errori: 0 });
}
async function pinApri(pin, P) {   // true se il PIN è giusto (la chiave dei dati si decifra)
  try { const k = await chiaveDaPin(pin, P.sale, P.giri); CIFRA.raw = new Uint8Array(await crypto.subtle.decrypt({ name: "AES-GCM", iv: P.iv }, k, P.dk));
    CIFRA.dk = await crypto.subtle.importKey("raw", CIFRA.raw, "AES-GCM", false, ["encrypt", "decrypt"]); return true } catch (e) { return false }
}
async function cifraTutto() {   // passaggio dalla 1.7: i dati salvati in chiaro si cifrano con la chiave nuova
  for (const k of await DB.chiavi("kv")) { if (KV_CHIARO(k)) continue; const x = await DB.rget("kv", k); if (x !== undefined && !cifrato(x)) await DB.put("kv", x, k) }
  for (const x of await DB.rtutti("coda")) if (!cifrato(x)) await DB.put("coda", x);
  for (const k of await DB.chiavi("file")) { const x = await DB.rget("file", k); if (x !== undefined && !cifrato(x)) await DB.put("file", x, k) }
}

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
  if (r.status === 401 && a !== "app_accedi") { let d = {}; try { d = await r.json() } catch (x) { } await disattivato(d.errore); throw new Error(d.errore || "Telefono non attivo") }
  if (a === "app_allegato" || a === "app_ns_foto" || a === "app_pec_allegato") { if (!r.ok) { let d = {}; try { d = await r.json() } catch (x) { } throw new Error(d.errore || "Documento non disponibile") } return r }
  let d = {}; try { d = await r.json() } catch (x) { if (r.status >= 500 || r.status === 0) throw new ErrRete("Server non raggiungibile") }
  if (r.status === 503 && d.manutenzione !== undefined) { S.manut = d.manutenzione || { inCorso: true }; manApp(); throw new ErrRete(d.errore || "Programma in manutenzione") }   // 1.35.0: si lavora senza rete, i dati restano in coda
  if (r.ok && S.manut && S.manut.inCorso) { S.manut = null; manApp() }
  if (!r.ok) { if (r.status >= 500) throw new ErrRete(d.errore || "Server non raggiungibile"); throw Object.assign(new Error(d.errore || "Errore"), { status: r.status }) }
  return d;
}
function reteStato(on) { S.online = on; testa() }
function testa() {
  const n = S.coda.filter(x => x.stato !== "errore").length; const r = $("rete"); if (!r) return;
  r.className = "rete" + (S.online ? "" : " off"); r.textContent = t(S.online ? "● in linea" : "○ senza rete") + (n ? " · " + t("{n} da inviare", { n }) : "");
  $("chi").textContent = S.stato ? S.stato.dipendente.nome : "";
  const sg = $("segna"); if (sg) { sg.hidden = !(S.token && S.sbloccato); sg.onclick = () => segnalaVista() }
  manApp();
}
/* 1.35.0: manutenzione del programma: avviso prima del blocco e durante (l'app continua senza rete, i dati partono alla riapertura) */
function manApp() {
  const P = (S.manut && S.manut.inCorso) ? S.manut : (S.stato && S.stato.manutenzione) || null; let b = $("manApp");
  if (!P) { if (b) b.remove(); return }
  if (!b) { b = document.createElement("div"); b.id = "manApp"; b.style.cssText = "position:sticky;top:0;z-index:50;background:#b3261e;color:#fff;padding:10px 12px;font-size:15px;line-height:1.35;text-align:center;border-bottom:4px solid #ffd54f"; document.body.prepend(b) }
  const ore = P.inizio ? new Date(P.inizio).toLocaleTimeString(L.cod || "it", { hour: "2-digit", minute: "2-digit" }) : "";
  b.textContent = P.inCorso ? "🛠 " + t("Programma in manutenzione: continua a lavorare, i dati restano sul telefono e partono da soli alla riapertura.")
    : "⚠️ " + t("Alle {ore} il programma va in manutenzione: puoi continuare a lavorare, i dati restano sul telefono e partono dopo.", { ore });
}

/* ---------------- avvio, accesso con utente e password, PIN ---------------- */
async function avvio() {
  try { await DB.apri() } catch (x) { vista(`<div class="card ko">Il telefono non permette di salvare i dati dell'app (${esc(x.message)}).</div>`); return }
  if ("serviceWorker" in navigator && !NATIVO && location.protocol.startsWith("http")) navigator.serviceWorker.register("sw.js").catch(() => { });
  S.coda = []; await linguaImposta(await kv("lingua"));
  window.addEventListener("online", () => { reteStato(true); aggiorna() }); window.addEventListener("offline", () => reteStato(false));
  document.addEventListener("visibilitychange", () => {
    if (document.hidden) { S.nascosta = Date.now(); return }
    if (S.token && S.sbloccato && S.nascosta && Date.now() - S.nascosta > 10 * 60000 && !S.inCorso) { S.sbloccato = false; pinVista("sblocca") } else if (S.sbloccato) aggiorna();
  });
  setInterval(() => { if (!document.hidden && S.sbloccato) aggiorna() }, 120000);
  setInterval(() => { if (S.sbloccato) gpsControlla() }, 60000);
  testa();
  if (LU) { LU.ready().catch(() => { }); setTimeout(() => aggControlla(), 4000); setInterval(() => aggControlla(), 6 * 3600000) }   // 1.28.0: le pagine si confermano buone; poi si cercano gli aggiornamenti
  const comeB = new URLSearchParams(location.search).get("come");   // ambiente di prova: app aperta dall'amministratore «come» un dipendente
  if (comeB) {
    history.replaceState(null, "", location.pathname);
    for (const st of ["kv", "coda", "file"]) try { await DB.svuota(st) } catch (x) { }
    try {
      const r = await api("app_accedi", { body: { come: comeB, nome: "prova: app come dipendente", piattaforma: "web", versione: VERSIONE } });
      await chiaveNuova(); S.token = r.token; await kv("token", r.token); await kv("nome", r.nome); await kv("lingue", r.lingue || null);
      return pinVista("nuovo", r.nome);
    } catch (x) { return attivaVista(x.message) }
  }
  const P = await kv("pin");
  if (P && P.v === 2) return pinVista("sblocca");
  if (P && P.h && await DB.rget("kv", "token")) return pinVista("vecchio");   // app 1.7: PIN di 4 cifre e dati in chiaro
  for (const st of ["kv", "coda", "file"]) try { await DB.svuota(st) } catch (x) { }   // attivazione non finita (PIN mai scelto): si riparte da capo
  attivaVista();
}
function vista(h, nome) { S.schermata = nome || null; $("m").innerHTML = h; traduci($("m")); scrollTo(0, 0); testa() }
function attivaVista(msg) {
  vista(`<div class="card centro"><h1>Benvenuto</h1><p>Entra con il tuo utente e la password che ti ha dato l'ufficio.</p>
    <label>Utente</label><input id="usr" class="no-tr" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" placeholder="es. rossi.mario">
    <label>Password</label><div style="position:relative"><input id="pwd" type="password" autocomplete="current-password" autocapitalize="none"><button class="btn chiaro piccolo" id="occhio" type="button" style="position:absolute;right:6px;top:6px;width:auto;margin:0;padding:6px 10px">👁</button></div>
    <button class="big verde" id="vai">Entra</button><p class="ko" id="err">${esc(t(msg || ""))}</p><p class="nota">Se non hai utente e password chiedili al tuo caposquadra o all'ufficio.</p></div>`, "accesso");
  $("occhio").onclick = () => { const p = $("pwd"); p.type = p.type === "password" ? "text" : "password" };
  $("pwd").onkeydown = e => { if (e.key === "Enter") $("vai").click() };
  $("vai").onclick = async () => {
    const b = $("vai"), u = $("usr").value.trim(), pw = $("pwd").value; if (!u || !pw) { $("err").textContent = t("Scrivi utente e password."); return }
    b.disabled = true; $("err").textContent = "";
    try {
      const r = await api("app_accedi", { body: { username: u, password: pw, nome: navigator.userAgent.match(/\(([^)]+)\)/)?.[1]?.slice(0, 100) || "", piattaforma: NATIVO ? CAP.getPlatform() : "web", versione: VERSIONE } });
      for (const st of ["kv", "coda", "file"]) try { await DB.svuota(st) } catch (x) { }
      await chiaveNuova(); S.token = r.token; await kv("token", r.token); await kv("nome", r.nome); await kv("lingue", r.lingue || null);   // il token resta leggibile solo dopo la scelta del PIN
      const dopo = () => r.cambioPassword ? passwordVista(pw, () => pinVista("nuovo", r.nome)) : pinVista("nuovo", r.nome);
      if ((r.lingue || []).length > 1) return linguaVista(dopo, r.nome);
      dopo();
    } catch (x) { $("err").textContent = t(x instanceof ErrRete ? "Serve la rete per entrare la prima volta: riprova quando c'è campo." : x.message); b.disabled = false }
  };
}
/* nuova password: obbligatoria al primo accesso (password provvisoria dell'ufficio) o da «Telefono e aiuto» */
function passwordVista(attuale, poi, indietroF) {
  vista(`<div class="card">${indietroF ? indietro(indietroF) : ""}<h1>Scegli la tua password</h1><p class="nota">${attuale ? `<span>La password che ti ha dato l'ufficio è provvisoria: scegline una tua.</span> ` : ""}<span>Almeno 10 caratteri, con lettere e numeri. Tienila per te.</span></p>
    ${attuale ? "" : `<label>Password attuale</label><input id="pw0" type="password" autocomplete="current-password">`}
    <label>Nuova password</label><input id="pw1" type="password" autocomplete="new-password"><label>Scrivila di nuovo</label><input id="pw2" type="password" autocomplete="new-password">
    <button class="big verde" id="ok">Salva la password</button><p class="ko" id="err"></p></div>`, "password");
  if (indietroF) legaIndietro(indietroF);
  $("ok").onclick = async () => {
    const a = attuale || $("pw0").value, n = $("pw1").value; $("err").textContent = "";
    if (n !== $("pw2").value) { $("err").textContent = t("Le due password non coincidono."); return }
    if (n.length < 10 || !/[A-Za-z]/.test(n) || !/\d/.test(n)) { $("err").textContent = t("Almeno 10 caratteri, con lettere e numeri."); return }
    $("ok").disabled = true;
    try { await api("app_password", { body: { attuale: a, nuova: n } }); if (S.stato) S.stato.cambioPassword = 0; alert("Password salvata."); poi() }
    catch (x) { $("err").textContent = t(x instanceof ErrRete ? "Serve la rete per cambiare la password." : x.message); $("ok").disabled = false }
  };
}
async function hashPin(pin, sale) { const b = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(sale + ":" + pin)); return [...new Uint8Array(b)].map(x => x.toString(16).padStart(2, "0")).join("") }
function pinVista(modo, nome, primo) {
  let p = ""; const N = modo === "vecchio" ? 4 : 6;
  const tit = { nuovo: "Scegli un PIN di 6 cifre", conferma: "Scrivi di nuovo il PIN", sblocca: "Scrivi il tuo PIN", vecchio: "Scrivi il tuo PIN" }[modo];
  const nota = modo === "nuovo" ? (S.daVecchio ? "Per sicurezza il PIN ora è di 6 cifre: scegline uno nuovo." : "Il PIN protegge l'app se qualcun altro usa il tuo telefono.") : "";
  vista(`<div class="card centro"><div id="lsw"></div>${nome ? `<p>${esc(t("Ciao {nome}, il telefono è attivato.", { nome }))}</p>` : ""}<h1>${tit}</h1>${nota ? `<p class="nota">${nota}</p>` : ""}
    <div class="pin">${"<span></span>".repeat(N)}</div><p class="ko" id="err"></p>
    <div class="tast">${[1, 2, 3, 4, 5, 6, 7, 8, 9].map(n => `<button data-n="${n}">${n}</button>`).join("")}<button data-n="c">⌫</button><button data-n="0">0</button><button data-n=""></button></div>
    ${modo === "sblocca" || modo === "vecchio" ? `<button class="btn chiaro piccolo" id="dim" style="margin-top:18px">Ho dimenticato il PIN</button>` : ""}</div>`);
  linguaInterruttore($("lsw"), () => pinVista(modo, nome, primo));
  const pallini = () => document.querySelectorAll(".pin span").forEach((s, i) => s.className = i < p.length ? "si" : "");
  const sbagliato = async P => {
    P.errori = (P.errori || 0) + 1; await kv("pin", P); p = ""; pallini();
    if (P.errori >= 5) { await disattivato("PIN sbagliato 5 volte: per sicurezza l'app è stata azzerata. Entra di nuovo con utente e password."); return }
    $("err").textContent = t("PIN sbagliato (ancora {n} tentativi).", { n: 5 - P.errori });
  };
  let occupato = false;
  document.querySelectorAll(".tast button").forEach(b => b.onclick = async () => {
    const n = b.dataset.n; if (n === "" || occupato) return; if (n === "c") { p = p.slice(0, -1); pallini(); return }
    if (p.length >= N) return; p += n; pallini(); if (p.length < N) return;
    if (modo === "nuovo") return pinVista("conferma", null, p);
    occupato = true;
    try {
      if (modo === "conferma") {
        if (p !== primo) { pinVista("nuovo"); setTimeout(() => $("err").textContent = t("I due PIN non coincidono: riprova."), 0); return }
        if (!CIFRA.raw) { await chiaveNuova(); await cifraTutto() }   // dalla 1.7: i dati si cifrano adesso
        await pinSalva(p); S.daVecchio = false; return sbloccato();
      }
      const P = await kv("pin");
      if (modo === "vecchio") { if (await hashPin(p, P.sale) === P.h) { S.daVecchio = true; return pinVista("nuovo") } return sbagliato(P) }
      if (await pinApri(p, P)) { if (P.errori) { P.errori = 0; await kv("pin", P) } return sbloccato() }
      return sbagliato(P);
    } finally { occupato = false }
  });
  const d = $("dim"); if (d) d.onclick = async () => { if (await conferma("Per un nuovo PIN entra di nuovo con utente e password. Le azioni non ancora inviate verranno perse. Continuare?")) disattivato("Entra con utente e password, poi scegli un nuovo PIN.") };
}
async function sbloccato() { S.sbloccato = true; S.token = await kv("token"); await compagniPulisci(); S.stato = await kv("stato") || null; S.coda = await DB.tutti("coda"); if (!S.token) return disattivato(); home(); aggiorna(); if (await kv("assistenza")) assInizia(true) }
async function disattivato(msg) {
  S.token = null; S.stato = null; S.coda = []; S.sbloccato = false; S.daVecchio = false; CIFRA.dk = null; CIFRA.raw = null; gpsFerma();
  for (const st of ["kv", "coda", "file"]) try { await DB.svuota(st) } catch (x) { }
  attivaVista(msg || "Sei uscito dall'app su questo telefono.");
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
  anagrafiche();
  try { const st = await api("app_stato"); S.stato = st; await kv("stato", st); await kv("lingue", st.lingue || null); if (!(st.lingue || []).some(x => x.codice === L.cod)) await linguaImposta("it"); testa(); if (S.schermata === "home") home(); scaricaDocumenti() } catch (x) { }
  gpsControlla();
}
async function accoda(ev) { ev.uuid = uuid(); ev.creato = new Date().toISOString(); ev.stato = "attesa"; await DB.put("coda", ev); S.coda = await DB.tutti("coda"); testa(); return ev }
async function sincronizza() {
  if (S.sync || !S.token) return; S.sync = true;
  try {
    S.coda = await DB.tutti("coda");
    const da = S.coda.filter(x => x.stato !== "errore").sort((a, b) => a.quando.localeCompare(b.quando));
    const ev = da.filter(x => x.tipo !== "magazzino" && x.tipo !== "inventario" && x.tipo !== "ddt" && x.tipo !== "anomalia" && x.tipo !== "foto" && x.tipo !== "spesa" && x.tipo !== "solcontrollo" && x.tipo !== "visita" && x.tipo !== "indizio" && x.tipo !== "intervento" && x.tipo !== "offpass");
    if (ev.length) {
      const r = await api("app_sync", { body: { eventi: ev.map(x => ({ uuid: x.uuid, tipo: x.tipo, quando: x.quando, ...x.dati })) } });
      for (const e of r.esiti) {
        const x = ev.find(c => c.uuid === e.uuid); if (!x) continue; S.esiti[x.uuid] = e;
        if (e.ok) { await DB.del("coda", x.uuid); applica(x, e) } else if (!e.riprova) { x.stato = "errore"; x.errore = e.errore; await DB.put("coda", x) }
        if (x.tipo === "prestazione" && (e.ok || !e.riprova)) { const B = await kv(bozzaKey(x.dati.sid)); if (B && B.uuid === x.uuid) { B.stato = e.ok ? "inviata" : "provvisoria"; if (e.ok) B.numero = e.numero; await kv(bozzaKey(x.dati.sid), B) }
          if (!e.ok) for (const f of S.coda.filter(c => c.tipo === "foto" && c.dati.prestazione === x.uuid)) await DB.del("coda", f.uuid) }
      }
      if (S.stato) await kv("stato", S.stato);
    }
    for (const x of da.filter(c => c.tipo === "spesa")) {   // 1.12.0: note spese con foto del documento e del pagamento
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("dati", JSON.stringify(x.dati));
      (x.fotoDoc || []).forEach((f, i) => fd.append("doc[]", f, `documento${i + 1}.jpg`)); (x.fotoPag || []).forEach((f, i) => fd.append("pag[]", f, `pagamento${i + 1}.jpg`));
      try { const r = await api("app_ns_spesa", { form: fd, tempo: 120000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "solcontrollo")) {   // 1.15.0: controlli degli accessori di sollevamento con le foto
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("dati", JSON.stringify(x.dati)); (x.foto || []).forEach((f, i) => fd.append("foto[]", f, `foto${i + 1}.jpg`));
      try { const r = await api("app_sol_controllo", { form: fd, tempo: 120000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "visita")) {   // 1.16.0: visite di sicurezza con foto e firme
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("dati", JSON.stringify(x.dati)); (x.foto || []).forEach((f, i) => fd.append("foto[]", f, `foto${i + 1}.jpg`));
      if (x.firmaP) fd.append("firmaP", x.firmaP, "firma_preposto.png"); if (x.firmaI) fd.append("firmaI", x.firmaI, "firma_ispettore.png");
      try { const r = await api("app_vs_salva", { form: fd, tempo: 180000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "magazzino")) {   // 1.27.0: carico e rientro del furgone
      try { const r = await api("app_mag_evadi", { body: { uuid: x.uuid, ...x.dati }, tempo: 60000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "indizio")) {   // 1.31.0: articolo segnalato (foto, descrizione, codice) o pezzo da riconoscere dell'inventario
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("dati", JSON.stringify(x.dati));
      (x.pezzo || []).forEach((f, i) => fd.append("pezzo[]", f, `pezzo${i + 1}.jpg`)); (x.etichetta || []).forEach((f, i) => fd.append("etichetta[]", f, `etichetta${i + 1}.jpg`));
      try { const r = await api("app_art_indizio", { form: fd, tempo: 120000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "inventario")) {   // 1.26.0: conteggi d'inventario
      try { const r = await api("app_inv_conta", { body: { uuid: x.uuid, ...x.dati } }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "ddt")) {   // 1.25.0: DDT ricevuto con le foto
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("dati", JSON.stringify(x.dati)); (x.foto || []).forEach((f, i) => fd.append("foto[]", f, `ddt${i + 1}.jpg`));
      try { const r = await api("app_ddt", { form: fd, tempo: 120000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "anomalia")) {
      const fd = new FormData(); fd.append("uuid", x.uuid); for (const [k, v] of Object.entries(x.dati)) fd.append(k, v);
      (x.foto || []).forEach((f, i) => fd.append("file[]", f, `foto${i + 1}.jpg`));
      try { const r = await api("app_anomalia", { form: fd, tempo: 90000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "offpass")) {   // 1.37.0: consegna o ritiro del mezzo all'officina esterna (foto guidate, firma)
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("dati", JSON.stringify(x.dati));
      (x.foto || []).forEach((f, i) => fd.append("foto[]", f, `foto${i + 1}.jpg`)); if (x.firma) fd.append("firma", x.firma, "firma.png");
      try { const r = await api("app_off_pass", { form: fd, tempo: 180000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message } }
    }
    for (const x of da.filter(c => c.tipo === "intervento")) {   // 1.36.0: intervento d'officina (le sue foto partono dopo, con l'uuid)
      try { const r = await api("app_off_int", { body: { uuid: x.uuid, ...x.dati }, tempo: 60000 }); S.esiti[x.uuid] = { ok: true, ...r }; await DB.del("coda", x.uuid) }
      catch (e) { if (e instanceof ErrRete) throw e; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x); S.esiti[x.uuid] = { ok: false, errore: e.message }
        for (const f of S.coda.filter(c => c.tipo === "foto" && c.dati.prestazione === x.uuid)) { await DB.del("coda", f.uuid); await DB.del("kv", f.dati.fotoKey) } }
    }
    for (const x of (await DB.tutti("coda")).filter(c => c.tipo === "foto" && c.stato !== "errore").sort((a, b) => a.quando.localeCompare(b.quando))) {
      const f = await kv(x.dati.fotoKey); if (!f) { await DB.del("coda", x.uuid); continue }
      const fd = new FormData(); fd.append("uuid", x.uuid); fd.append("quando", x.quando); fd.append("contesto", x.dati.contesto);
      if (x.dati.sid) fd.append("sid", x.dati.sid); if (x.dati.prestazione) fd.append("prestazione", x.dati.prestazione); fd.append("file", f.blob, "foto.jpg");
      try { await api("app_foto", { form: fd, tempo: 90000 }); await DB.del("coda", x.uuid); await DB.del("kv", x.dati.fotoKey) }
      catch (e) { if (e instanceof ErrRete) throw e; if (e.status === 409) continue; x.stato = "errore"; x.errore = e.message; await DB.put("coda", x) }   // 409: la prestazione non è ancora arrivata, si riprova
    }
  } catch (x) { if (!(x instanceof ErrRete)) console.warn(x) }
  finally { S.coda = await DB.tutti("coda"); S.sync = false; testa() }
}
/* evento accettato dal gestionale: aggiorna i dati salvati, così sono giusti anche se poi manca la rete */
function applica(x, e) {
  if (x.tipo === "lettura" && S.stato) { const d = (S.stato.importanti || []).find(y => y.id === +x.dati.allegatoId); if (d && !d.letto) d.letto = new Date(x.quando).toLocaleString("it-IT", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" }); return }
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
const ha = f => !!(S.stato && (S.stato.funzioni || []).includes(f));
/* documenti importanti non ancora confermati (né sul server né in coda sul telefono) */
function docNuovi() { if (!ha("documenti")) return []; const inv = new Set(S.coda.filter(x => x.tipo === "lettura" && x.stato !== "errore").map(x => +x.dati.allegatoId)); return (S.stato.importanti || []).filter(d => !d.letto && !inv.has(d.id)) }
function home() {
  S.flusso = null;
  const st = S.stato, ap = aperta(), errati = S.coda.filter(x => x.stato === "errore");
  if (!st) { vista(`<div class="card centro"><h2>Primo collegamento</h2><p>Serve la rete per scaricare i tuoi dati la prima volta.</p><div class="giro"></div><button class="btn" id="rip">Riprova</button></div>`, "home"); $("rip").onclick = aggiorna; return }
  const d = st.dipendente, sq = st.squadre || [];
  let h = errati.map(x => `<div class="card" style="border:2px solid #b3261e"><b class="ko">⚠ ${({ magazzino: "Carico o rientro del furgone", intervento: "Intervento d'officina", inventario: "Conteggio d'inventario", ddt: "DDT ricevuto", anomalia: "Segnalazione", solcontrollo: "Controllo accessorio", visita: "Visita di sicurezza", foto: "Foto", lettura: "Conferma di lettura", apertura: "Apertura documento", presa: "Presa in carico", prestazione: "Prestazione", posizione: "Posizione" })[x.tipo] || (x.dati.tbTipo === "inizio" ? "Inizio" : "Fine")} delle ${esc(oraLocale(x.quando))} non accettata</b><p>${esc(x.errore)}</p><p class="nota">Avvisa il tuo caposquadra o l'ufficio.</p><button class="btn chiaro piccolo" data-togli="${x.uuid}">Ho capito</button></div>`).join("");
  h += `<div class="card"><h1>${ap ? "Sei al lavoro" : esc(t("Ciao {nome}", { nome: d.nomeBreve || d.nome }))}</h1>`;
  h += ap ? `<p>${esc(t("Dalle {ora}", { ora: ap.ora }))}${ap.cantiere ? ` · ${esc(t("cantiere"))} <b>${esc(ap.cantiere)}</b>` : ""}${ap.locale ? ` <span class="pill avv">da inviare</span>` : ""}</p>`
    : `<p class="nota">${esc(st.oggi ? dataTesto(st.oggi) : "")}${sq.length ? ` · ${esc(t("sei in squadra su"))} <b>${esc(sq[0].cantiere)}</b>${sq[0].orario ? " · " + esc(sq[0].orario) : ""}` : ""}</p>`;
  const nuovi = docNuovi();
  if (nuovi.length) h += `<button class="big rosso" id="impN">📢 ${esc(t(nuovi.length === 1 ? "C'è un documento nuovo da leggere" : "Ci sono {n} documenti nuovi da leggere", { n: nuovi.length }))}<small>${esc(t("Leggili e conferma: prima non puoi fare altro"))}</small></button>`;
  const fe = st.ferie || null;
  if (fe && fe.blocco && !ap) h += `<p class="ko"><b>⛔ ${esc(t("Non hai chiesto le ferie entro la scadenza: chiedile per poter timbrare."))}</b></p>`;
  if (ha("timbratura")) h += ap ? `<button class="big rosso" id="fine">■ Fine lavoro</button>` : `<button class="big verde" id="ini" ${fe && fe.blocco ? `style="opacity:.5"` : ""}>▶ Inizio lavoro</button>`;
  if (st.notificheNuove) h += `<button class="big chiaro" id="ntf" style="border:3px solid #0f4c5c">🔔 ${esc(t(st.notificheNuove === 1 ? "1 notifica nuova" : "{n} notifiche nuove", { n: st.notificheNuove }))}</button>`;
  h += `</div><div class="griglia">
    ${ha("programmazione") ? `<button class="big chiaro" id="squ"><span class="ic">📅</span>La mia programmazione</button>` : ""}
    ${ha("documenti") ? `<button class="big chiaro" id="dimp" style="${nuovi.length ? "border:3px solid #b3261e" : ""}"><span class="ic">📚</span>Documenti importanti${nuovi.length ? `<small class="ko">📢 ${nuovi.length}</small>` : ""}</button>` : ""}
    ${ha("ferie") ? `<button class="big chiaro" id="fer" style="${fe && (fe.blocco || fe.daAutorizzare || (fe.scadenze || []).some(x => !x.fatto)) ? "border:3px solid " + (fe.blocco ? "#b3261e" : "#9a5b00") : ""}"><span class="ic">🏖️</span>Ferie e permessi${fe && fe.daAutorizzare ? `<small class="ko">${esc(t("{n} da autorizzare", { n: fe.daAutorizzare }))}</small>` : fe && fe.blocco ? `<small class="ko">${esc(t("da chiedere"))}</small>` : fe && (fe.scadenze || []).some(x => !x.fatto) ? `<small class="avv">${esc(t("da chiedere"))}</small>` : ""}</button>` : ""}
    ${ha("mezzi") ? `<button class="big chiaro" id="mzm"><span class="ic">🚚</span>Mezzi</button><button class="big chiaro" id="mza"><span class="ic">🧰</span>Attrezzature</button>` : ""}
    ${ha("off_consegne") ? `<button class="big chiaro" id="ocb"><span class="ic">🚚</span>${esc(t("Consegna e ritiro in officina"))}${(S.coda || []).some(x => x.tipo === "offpass") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "offpass").length} ${esc(t("da inviare"))}</small>` : ""}</button>` : ""}
    ${ha("officina") ? `<button class="big chiaro" id="offb"><span class="ic">🔧</span>${esc(t("Officina"))}${(S.coda || []).some(x => x.tipo === "intervento") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "intervento").length} ${esc(t("da inviare"))}</small>` : ""}</button>` : ""}
    ${ha("rda") ? `<button class="big chiaro" id="rdab"><span class="ic">🛒</span>Richieste d'acquisto</button>` : ""}
    ${ha("magazzino") ? `<button class="big chiaro" id="magb"><span class="ic">🏭</span>${esc(t("Magazzino"))}${(S.coda || []).some(x => x.tipo === "magazzino") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "magazzino").length} ${esc(t("da inviare"))}</small>` : ""}</button>` : ""}
    ${(st.inventari || []).length ? `<button class="big chiaro" id="invb"><span class="ic">📋</span>${esc(t("Inventario"))}${(S.coda || []).some(x => x.tipo === "inventario") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "inventario").length} ${esc(t("da inviare"))}</small>` : ""}</button>` : ""}
    ${st.ddtMagazzini ? `<button class="big chiaro" id="ddtb"><span class="ic">📦</span>${esc(t("DDT ricevuto"))}${(S.coda || []).some(x => x.tipo === "ddt") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "ddt").length} ${esc(t("da inviare"))}</small>` : ""}</button>` : ""}
    ${ha("articoli") ? `<button class="big chiaro" id="indb"><span class="ic">📷</span>${esc(t("Segnala un articolo"))}${(S.coda || []).some(x => x.tipo === "indizio") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "indizio").length} ${esc(t("da inviare"))}</small>` : ""}</button>` : ""}
    ${ha("anomalie") ? `<button class="big chiaro" id="ano"><span class="ic">🔧</span>Problema a un mezzo o attrezzatura</button>` : ""}
    ${ha("visite") ? `<button class="big chiaro" id="vsb"><span class="ic">🦺</span>Visite in cantiere${(S.coda || []).some(x => x.tipo === "visita") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "visita").length} da inviare</small>` : ""}</button>` : ""}
    ${ha("sollevamento") ? `<button class="big chiaro" id="sol"><span class="ic">⛓️</span>Accessori di sollevamento${(S.coda || []).some(x => x.tipo === "solcontrollo") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "solcontrollo").length} da inviare</small>` : ""}</button>` : ""}
    ${ha("note_spese") ? `<button class="big chiaro" id="nsp"><span class="ic">🧾</span>Note spese${(S.coda || []).some(x => x.tipo === "spesa") ? `<small class="avv">${(S.coda || []).filter(x => x.tipo === "spesa").length} da inviare</small>` : ""}</button>` : ""}
    ${st.pecTotale ? `<button class="big chiaro" id="pecb" style="${st.pecDaLeggere ? "border:3px solid #0f4c5c" : ""}"><span class="ic">📨</span>PEC${st.pecDaLeggere ? `<small class="ko">${esc(t("{n} da leggere", { n: st.pecDaLeggere }))}</small>` : ""}</button>` : ""}
    ${ha("pernotti") ? `<button class="big chiaro" id="per"><span class="ic">🛏️</span>Pernotti${st.pernottiDa ? `<small class="ko">${esc(t("{n} da autorizzare", { n: st.pernottiDa }))}</small>` : ""}</button>` : ""}
    ${ha("timbratura") ? `<button class="big chiaro" id="sto"><span class="ic">🕘</span>Le mie timbrature</button>` : ""}
    ${ha("organigramma") ? `<button class="big chiaro" id="org"><span class="ic">🏢</span>Organigramma</button>` : ""}
    ${ha("formazione") && st.formazione ? `<button class="big chiaro" id="fit" style="${st.formazione.test && ["da_fare", "in_corso"].includes(st.formazione.test.stato) ? "border:3px solid #9a5b00" : ""}"><span class="ic">🦺</span>Formazione sicurezza${st.formazione.test && ["da_fare", "in_corso"].includes(st.formazione.test.stato) ? `<small class="avv">${esc(t("Test del mese da fare"))}</small>` : ""}</button>` : ""}
    ${ha("formazione_docente") && st.formazione && (st.formazione.refresh || []).length ? `<button class="big chiaro" id="fir"><span class="ic">🎓</span>Refresh formativi<small>${(st.formazione.refresh || []).filter(r => r.stato === "programmato").length}</small></button>` : ""}
    <button class="big chiaro" id="imp"><span class="ic">⚙️</span>Telefono e aiuto</button></div>`;
  if (ha("sicurezza") && ha("timbratura")) h += `<p class="nota centro" style="margin-top:12px">All'inizio del lavoro compili i «3 minuti per la sicurezza» e la checklist.</p>`;
  vista(h, "home"); aggBanner();
  const on = (id, f) => { const b = $(id); if (b) b.onclick = f };
  // documenti importanti nuovi non confermati: ogni altra operazione è bloccata (avviso e si va ai documenti)
  const bl = f => () => { if (docNuovi().length) { alert(t("Prima di fare qualsiasi altra cosa leggi i documenti nuovi e conferma di averli letti.")); return docImpVista() } f() };
  on("ini", bl(() => { if (fe && fe.blocco) { alert(fe.blocco); return ferieVista() } inizioFlusso() })); on("fer", bl(ferieVista)); on("ntf", notificheVista); on("fine", bl(fineFlusso)); on("squ", bl(() => progVista(oggiIso()))); on("ano", bl(anomaliaFlusso)); on("ddtb", bl(ddtFlusso)); on("invb", bl(invFlusso)); on("indb", bl(() => indFlusso())); on("magb", bl(() => magHome())); on("sol", bl(() => solVista())); on("nsp", bl(nsVista)); on("per", bl(perVista)); on("pecb", bl(pecVista)); on("mzm", bl(() => mezziVista("m"))); on("mza", bl(() => mezziVista("a"))); on("sto", bl(storicoVista)); on("imp", impostazioniVista);
  on("dimp", () => docImpVista()); on("vsb", bl(() => visiteVista())); on("rdab", bl(() => rdaVista())); on("offb", bl(() => offVista())); on("ocb", bl(() => ocVista())); on("org", bl(() => orgVista())); on("fit", bl(() => fiVista())); on("fir", bl(() => fiRefElenco())); on("impN", () => docImpVista());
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
  if (S.stato.moduli) { F.passi = passiSchede(["3minuti", "checklist"]); F.i = 0; F.schede = {}; return schedaPasso() }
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
  if (S.stato.moduli && S.stato.moduli.checklist3) { const F = S.flusso; F.passi = passiSchede(["checklist3"]); F.i = 0; F.schede = {}; return schedaPasso() }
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
const chiaveDoc = (sid, x) => x.tipo === "importante" ? `imp-${x.id}` : x.tipo === "formazione" ? `fi-${x.id}` : x.tipo === "foglio" ? `foglio-${sid}` : x.tipo === "schema" ? `schema-${sid}-${x.id}` : `allegato-${x.id}`;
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
  const ap = s.documenti.filter(x => x.aperto).length, tutti = ap === s.documenti.length, presaInv = inCoda("presa", sid).length, B = await kv(bozzaKey(sid)), nFotoPre = (s.fotoPre || []).length + inCoda("foto", sid).length;
  let h = `<div class="card">${indietro(() => progVista(), "◀ Programmazione")}<p class="nota">${esc(dataTesto(s.data))} · ${esc(t("squadra {n}", { n: s.numero }))}</p><h1>${s.cantiere ? esc(s.cantiere.codice) : esc(t("Squadra {n}", { n: s.numero }))}</h1>${s.documento ? `<p class="nota no-tr">${esc(s.documento)}</p>` : ""}
    ${s.cambiata ? `<div style="border:2px solid #b3261e;border-radius:12px;padding:10px;margin:8px 0"><b class="ko">⚠ ${esc(t("L'ufficio ha cambiato la programmazione dopo la presa in carico del {quando}.", { quando: s.cambiata.presaIl }))}</b>${s.cambiata.sezioni.length ? `<p>${esc(t("Cambiato"))}: <b>${s.cambiata.sezioni.map(x => esc(t(x))).join(", ")}</b></p>` : ""}<p class="nota">${esc(t("Rileggi i documenti e prendi di nuovo in carico."))}</p></div>` : ""}
    ${s.cantiere ? `<p>${esc(s.cantiere.descrizione)}${s.cantiere.odl ? `<br><span class="nota">ODL ${esc(s.cantiere.odl)}</span>` : ""}</p>` : ""}
    <p><b>${esc(t(s.turno))}</b>${s.orario ? " · " + esc(s.orario) : ""}${s.inizio ? `<br>${esc(t("Inizio {ora}", { ora: s.inizio }))}` : ""}${s.fine ? ` · ${esc(t("fine {ora}", { ora: s.fine }))}` : ""}</p>
    ${s.luogo ? `<p>🛣️ ${esc(s.luogo)}</p>` : ""}${s.lat != null ? `<a class="btn chiaro piccolo" href="https://www.google.com/maps/search/?api=1&query=${s.lat},${s.lon}" target="_blank" rel="noopener">📍 Apri la mappa</a>` : ""}
    ${s.siv ? `<p><b>SIV ${esc(s.siv)}</b></p>` : ""}${s.descrizione ? `<p style="white-space:pre-wrap">${esc(s.descrizione)}</p>` : ""}${s.note ? `<p class="nota" style="white-space:pre-wrap">${esc(s.note)}</p>` : ""}</div>
    <button class="big ${tutti ? "chiaro" : ""}" id="doc">📄 Documenti<small>${esc(s.documenti.length ? t("{a} di {n} aperti", { a: ap, n: s.documenti.length }) : t("nessun documento"))}</small></button>
    <button class="big chiaro" id="mem">👷 Squadra e mezzi<small>${esc(t("{p} persone · {m} mezzi", { p: s.membri.length, m: s.risorse.length }))}${compagniOk(s) ? " · 🩺 " + esc(t("idoneità dei compagni")) + (s.compagni.some(c => c.limitazioni) ? " ⚕" : "") : ""}</small></button>
    <button class="big chiaro" id="fpre">📷 ${esc(t("Foto prima dei lavori"))}<small>${nFotoPre}</small></button>
    ${(s.obiettivi && (s.obiettivi.voci.length || s.obiettivi.motivo)) ? `<button class="big ${s.obiettivi.voci.length && !s.obiettivi.okIl && !inCoda("obiettivo", sid).length && s.sonoPreposto ? "" : "chiaro"}" id="obv">🎯 ${esc(t("Produzioni attese"))}<small>${s.obiettivi.voci.length ? (s.obiettivi.okIl || inCoda("obiettivo", sid).length ? "✔ " + esc(t("compreso")) : esc(t("da confermare"))) : esc(t("nessuna a misura"))}</small></button>` : ""}`;
  if (s.portale) h += `<button class="big chiaro" id="portale">🛣️ ${esc(t("Dal portale Autostrade"))}<small>${esc(t("barriere, opere, interferenze e altro sul tratto"))}</small></button>`;
  if (s.sonoPreposto) h += s.stato === "presa" ? `<button class="big verde" disabled>✔ Presa in carico<small>${esc(s.presaIl)}</small></button>`
    : presaInv ? `<button class="big verde" disabled>✔ Presa in carico<small>in attesa di rete</small></button>`
    : `<button class="big verde" id="presa">✅ Prendo in carico<small>${tutti ? "hai aperto tutti i documenti" : "prima apri tutti i documenti"}</small></button>`;
  if (s.puoPrestazione) h += s.prestazione ? `<button class="big chiaro" id="pvedi">📝 Prestazione ${esc(s.prestazione.numero)}<small>vedi le ore</small></button>`
    : B ? `<button class="big ${B.stato === "provvisoria" ? "" : "chiaro"}" id="pnuova">📝 ${esc(t("Prestazione"))}<small>${esc(t(B.stato === "provvisoria" ? "provvisoria · continua" : B.stato === "inviata" ? "inviata" : "in attesa di rete"))}</small></button>` : `<button class="big" id="pnuova">📝 Genera la prestazione</button>`;
  vista(h, "sq"); legaIndietro(() => progVista());
  const on = (id, f) => { const b = $(id); if (b) b.onclick = f };
  on("doc", () => docVista(sid)); on("mem", () => membriVista(sid)); on("fpre", () => fotoPreVista(sid)); on("pnuova", () => prestFlusso(sid)); on("pvedi", () => prestVedi(sid)); on("obv", () => obiettiviVista(sid)); on("portale", () => portaleVista(sid));
  on("presa", async () => {
    if (!tutti) return docVista(sid, "Per prendere in carico apri prima tutti i documenti.");
    if (s.obiettivi && s.obiettivi.voci.length && !s.obiettivi.okIl && !inCoda("obiettivo", sid).length) { alert(t("Prima conferma di aver compreso le produzioni attese.")); return obiettiviVista(sid) }
    if (!(await conferma("Prendi in carico la programmazione? Confermi di aver letto i documenti e di averli condivisi con la squadra.", "Prendo in carico", "Annulla"))) return;
    const ev = await accoda({ tipo: "presa", quando: new Date().toISOString(), dati: { sid } }); await sincronizza(); const e = S.esiti[ev.uuid];
    if (e && !e.ok && !e.riprova) alert(e.errore); else if (e && e.ok) { s.stato = "presa"; s.presaIl = new Date().toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }) }
    sqVista(sid);
  });
}
async function docVista(sid, msg) {
  const s = await sqCorrente(sid); if (!s) return progVista(); const salvati = new Set((await DB.chiavi("file")).map(String));
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>Documenti</h1>${msg ? `<p class="avv"><b>${esc(msg)}</b></p>` : ""}<p class="nota">Apri ogni documento: l'apertura viene registrata (serve per la presa in carico).</p>
    ${s.documenti.map((x, i) => `<button class="scelta" data-d="${i}" style="${x.aperto ? "border-color:#1d6b3f" : ""}"><b>${x.aperto ? "✔" : x.tipo !== "allegato" ? "🚧" : "📄"} ${esc(x.tipo === "foglio" ? t(x.nome) : x.nome)}</b><span class="nota">${x.origine ? esc(t(x.origine)) + " · " : ""}${x.aperto ? "aperto" : "da aprire"}${salvati.has(chiaveDoc(sid, x)) ? " · salvato sul telefono" : ""}${!x.file ? " · immagine non disponibile" : ""}</span></button>`).join("") || `<p class="nota">Nessun documento per questa squadra.</p>`}</div>`, "doc");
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
    for (const d of (S.stato.importanti || [])) { const x = { tipo: "importante", id: d.id, nome: d.nome }; voluti.set(chiaveDoc(0, x), [0, x]) }
    for (const m of fiMieiMateriali()) { const x = { tipo: "formazione", id: m.id, nome: m.nome }; voluti.set(chiaveDoc(0, x), [0, x]) }   // materiale di formazione nella propria lingua: anche senza rete   // documenti importanti: sempre sul telefono (anche senza rete)
    const ci = new Set((await DB.chiavi("file")).map(String));
    for (const k of ci) if (!voluti.has(k) && !k.startsWith("mzf-")) await DB.del("file", k);   // i manuali dei mezzi aperti restano sul telefono   // i documenti dei giorni passati si tolgono dal telefono
    for (const [k, [sid, x]] of voluti) if (!ci.has(k)) await scaricaFile(sid, x);
  } catch (x) { } finally { S.scaricando = false }
}
async function apriDocumento(s, x) {
  if (!x.file) { await segnaAperto(s, x); alert("L'immagine di questo schema non è nel programma: consulta il documento del cliente."); return docVista(s.id) }
  let f = await DB.get("file", chiaveDoc(s.id, x));
  if (!f) { try { vista(`<div class="card centro"><h2>Scarico il documento…</h2><div class="giro"></div></div>`); f = await scaricaFile(s.id, x) } catch (e) { alert(e instanceof ErrRete ? "Senza rete questo documento non si può scaricare." : e.message); return docVista(s.id) } }
  await segnaAperto(s, x);
  return apriFile(f, x, chiaveDoc(s.id, x), () => docVista(s.id));
}
/* v1.21.0: dati del portale Autostrade sul tratto della squadra (letti dall'ufficio o da qui), con i documenti dei tipologici delle barriere */
const AGE_DOC_APP = { scheda: "🖼️ Scheda", manuale: "📘 Manuale di installazione", disegno: "📐 Disegno" };
async function portaleVista(sid, leggi) {
  const k = "portale-" + sid; let D = await kv(k);
  vista(`<div class="card centro"><h2>${esc(t(leggi ? "Leggo dal portale Autostrade (fino a un minuto)…" : "Carico…"))}</h2><div class="giro"></div></div>`);
  try { D = await api("app_portale", leggi ? { q: `&sid=${sid}`, body: {}, tempo: 180000 } : { q: `&sid=${sid}`, tempo: 30000 }); await kv(k, D) }
  catch (e) { if (!D || leggi) { alert(e instanceof ErrRete ? t("Senza rete: i dati del portale non sono sul telefono.") : e.message); if (!D) return sqVista(sid) } }
  const kmT = x => x == null ? "" : `${Math.floor(x + 1e-9)}+${String(Math.round((x - Math.floor(x + 1e-9)) * 1000)).padStart(3, "0")}`;
  let h = `<div class="card">${indietro(() => sqVista(sid))}<h1>🛣️ ${esc(t("Dal portale Autostrade"))}</h1>`;
  const msg = !D.portale ? "Per questo committente il portale Autostrade non si usa." : !D.tipoId ? "Il cantiere non ha il tipo di lavorazione: chiedi all'ufficio." : !D.livelli.length ? "Per questo tipo di lavorazione non sono scelti dati del portale." : !D.posizione ? "Manca la posizione del cantiere: chiedi all'ufficio." : "";
  if (msg) { vista(h + `<p>${esc(t(msg))}</p></div>`, "portale"); legaIndietro(() => sqVista(sid)); return }
  const C = D.copia, Q = C && C.dati;
  h += `<p><b>${esc(D.tipo)}</b></p><p class="nota">${esc(t("Dati del portale Autostrade sul tratto del cantiere: solo quello che il portale ha, nulla di dedotto. Se un elemento non c'è qui, non vuol dire che sul posto non ci sia."))}</p>`;
  if (!Q) { vista(h + `<button class="big" id="pleggi">🛣️ ${esc(t("Leggi dal portale"))}<small>${esc(t("fino a un minuto"))}</small></button></div>`, "portale"); legaIndietro(() => sqVista(sid)); $("pleggi").onclick = () => portaleVista(sid, true); return }
  const tr = Q.tratto;
  h += `<p class="nota">${esc(t("Letto il {quando}", { quando: new Date(C.quando.replace(" ", "T") + "Z").toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }) }))}${C.superata ? " · " + esc(t("da rileggere: la posizione o le scelte sono cambiate")) : ""}</p>
    <p class="nota">${esc(tr.autostrada || "")} ${tr.da != null ? `km ${kmT(tr.da)} – ${kmT(tr.a)}` : ""}${tr.verso ? " · " + esc(tr.verso) : ""}</p><button class="btn chiaro piccolo" id="prileggi">⟳ ${esc(t("Rileggi dal portale"))}</button></div>`;
  for (const l of D.livelli) {
    const L = (Q.livelli || {})[l.codice] || [];
    h += `<div class="card"><h2>${esc(t(l.nome))} <span class="nota">(${L.length})</span></h2>`;
    if (!L.length) h += `<p class="nota">${esc(t("Nessun elemento nel tratto secondo il portale."))}</p>`;
    for (const x of L) {
      const c = x.campi || {};
      if (l.codice === "barriere") {
        const sb = c["Tipologico"] === "tratto senza barriera", dc = ((Q.documenti || {})[x.cat] || {}).doc || [];
        h += `<div style="border-left:5px solid ${sb ? "#b3261e" : "#7a8590"};padding:6px 10px;margin:8px 0;background:${sb ? "#fdeeee" : "#f6f7f8"};border-radius:8px">
          <b>km ${esc(c["km (da / a)"] || "")}</b><br>${esc(c["Funzione"] || "")} · <b>${esc(c["Tipologico"] || "")}</b> ${esc(c["Tipo"] || "")}
          <div class="nota">${["Classe", "Materiale", "Tipologia", "Continuità", "Posata su", "Norma o catalogo", "Produttore", "Lunghezza (m)", "Ultima ispezione"].filter(z => c[z]).map(z => `${esc(t(z))}: <b>${esc(c[z])}</b>`).join(" · ")}</div>
          ${c["Note del catalogo"] ? `<div class="nota">${esc(c["Note del catalogo"])}</div>` : ""}
          ${dc.map(d => `<button class="btn chiaro piccolo" style="margin:4px 4px 0 0" data-pd="${esc(x.cat)}|${d}">${AGE_DOC_APP[d]}</button>`).join("")}</div>`;
      } else {
        const tit = c["Denominazione"] || c["Nome"] || c["Descrizione"] || c["Lavori"] || c["Andamento"] || "";
        const resto = Object.entries(c).filter(([a, v]) => v !== tit);
        h += `<p style="margin:8px 0"><span class="nota">${esc(t(x.nome || ""))}</span><br><b>${esc(tit)}</b>${x.km != null ? `<br><span class="nota">${esc(t("vicino al km {km}, a {m} m", { km: kmT(x.km), m: x.distanza }))}</span>` : ""}${resto.length ? `<br><span class="nota">${resto.map(([a, v]) => `${esc(t(a))}: ${esc(v)}`).join(" · ")}</span>` : ""}</p>`;
      }
    }
    h += `</div>`;
  }
  vista(h, "portale"); legaIndietro(() => sqVista(sid));
  $("prileggi").onclick = () => portaleVista(sid, true);
  document.querySelectorAll("[data-pd]").forEach(b => b.onclick = async () => {
    const [cat, doc] = b.dataset.pd.split("|"), key = `portale-${sid}-${cat}-${doc}`; let f = await DB.get("file", key);
    if (!f) { try { vista(`<div class="card centro"><h2>${esc(t("Scarico il documento dal portale…"))}</h2><div class="giro"></div></div>`); const r = await api("app_allegato", { q: `&tipo=portale&sid=${sid}&cat=${encodeURIComponent(cat)}&doc=${doc}`, tempo: 180000 });
        const mime = r.headers.get("Content-Type") || ""; f = { nome: `${doc} ${cat}${mime.includes("png") ? ".png" : ".pdf"}`, mime, blob: await r.blob() }; await DB.put("file", f, key) }
      catch (e) { alert(e instanceof ErrRete ? t("Senza rete questo documento non si può scaricare.") : e.message); return portaleVista(sid) } }
    return apriFile(f, { nome: AGE_DOC_APP[doc] + " " + cat }, key, () => portaleVista(sid));
  });
}
/* mostra un file salvato sul telefono: foglio HTML e immagini dentro l'app, PDF e altri con l'app del telefono */
async function apriFile(f, x, chiave, torna) {
  if (f.mime.includes("html")) {   // foglio della segnaletica: si legge dentro l'app (anche senza rete)
    vista(`<div class="card viewer" style="padding:8px">${indietro(torna)}<iframe id="fg" class="no-tr" style="width:100%;border:0;min-height:70vh" title=""></iframe></div>`, "foglio");
    legaIndietro(torna); const fr = $("fg"); fr.onload = () => { try { fr.style.height = (fr.contentDocument.documentElement.scrollHeight + 20) + "px" } catch (e) { } }; fr.srcdoc = await f.blob.text(); return
  }
  const FS = NATIVO ? PLUG("Filesystem") : null, FO = NATIVO ? PLUG("FileOpener") : null;
  if (FS && FO && !f.mime.startsWith("image/")) {   // app installata: il documento si apre con l'app del telefono (lettore PDF)
    try {
      const b64 = await new Promise(ok => { const r = new FileReader(); r.onload = () => ok(String(r.result).split(",")[1]); r.readAsDataURL(f.blob) });
      const w = await FS.writeFile({ path: "doc-" + chiave + "-" + f.nome.replace(/[^\w.\-]/g, "_"), data: b64, directory: "CACHE" });
      await FO.openFile({ path: w.uri, mimeType: f.mime }); return torna();
    } catch (e) { }
  }
  const u = URL.createObjectURL(f.blob);
  if (f.mime.startsWith("image/")) { vista(`<div class="card viewer">${indietro(torna)}<h2>${esc(x.nome)}</h2><div class="foto" style="grid-template-columns:1fr"><img src="${u}" alt=""></div></div>`); legaIndietro(torna); return }
  const a = document.createElement("a"); a.href = u; a.target = "_blank"; a.rel = "noopener"; if (!f.mime.includes("pdf")) a.download = f.nome; document.body.appendChild(a); a.click(); a.remove();
  torna();
}

/* ---------------- documenti importanti: sezioni (manuali, ordini di servizio, circolari…), lettura e conferma ---------------- */
async function impAperti() { return new Set((await kv("impAperti")) || []) }
function docImpVista() {
  const st = S.stato, D = st.importanti || [], N = docNuovi(), Z = st.sezioni || [];
  let h = `<div class="card">${indietro()}<h1>Documenti importanti</h1>${N.length ? `<p class="ko"><b>${esc(t("Leggi i documenti nuovi e conferma di averli letti: prima non puoi usare le altre funzioni dell'app."))}</b></p>` : `<p class="nota">Manuali, ordini di servizio, circolari e comunicazioni dell'azienda.</p>`}</div>`;
  if (N.length) h += `<div class="card" style="border:2px solid #b3261e"><h2>📢 <span>Da leggere</span></h2>${N.map(d => `<button class="scelta" data-imp="${d.id}"><b>${esc(d.nome)}</b><span class="nota">${esc(((Z.find(z => z.id === d.sezioneId) || {}).nome) || "")} · ${esc(dataTesto(d.condiviso))}</span></button>`).join("")}</div>`;
  h += Z.map(z => { const L = D.filter(d => d.sezioneId === z.id), n = L.filter(d => N.includes(d)).length;
    return `<button class="big chiaro" data-sez="${z.id}"><span>📁 <span>${esc(t(z.nome))}</span></span><small>${esc(t(L.length === 1 ? "1 documento" : "{n} documenti", { n: L.length }))}${n ? " · 📢 " + n : ""}</small></button>` }).join("");
  h += fiPulsantiCommittenti();
  if (!D.length && !fiMieiMateriali().length) h += `<div class="card"><p class="nota">Nessun documento per ora.</p></div>`;
  vista(h, "imp"); legaIndietro(); fiLegaCommittenti(docImpVista);
  document.querySelectorAll("[data-sez]").forEach(b => b.onclick = () => docImpSez(+b.dataset.sez));
  document.querySelectorAll("[data-imp]").forEach(b => b.onclick = () => docImpDoc(+b.dataset.imp, docImpVista));
}
function docImpSez(z) {
  const st = S.stato, N = docNuovi(), L = (st.importanti || []).filter(d => d.sezioneId === z), nome = ((st.sezioni || []).find(x => x.id === z) || {}).nome || "";
  vista(`<div class="card">${indietro(docImpVista)}<h1 class="no-tr">${esc(t(nome))}</h1>${L.map(d => `<button class="scelta" data-imp="${d.id}" style="${N.includes(d) ? "border:2px solid #b3261e" : ""}"><b>${N.includes(d) ? "📢 " : d.letto ? "✔ " : ""}${esc(d.nome)}</b><span class="nota">${esc(dataTesto(d.condiviso))}${N.includes(d) ? " · " + esc(t("nuovo, da leggere")) : d.letto ? " · " + esc(t("letto il {quando}", { quando: d.letto })) : ""}</span></button>`).join("") || `<p class="nota">Nessun documento.</p>`}</div>`, "impsez");
  legaIndietro(docImpVista);
  document.querySelectorAll("[data-imp]").forEach(b => b.onclick = () => docImpDoc(+b.dataset.imp, () => docImpSez(z)));
}
async function docImpDoc(id, torna) {
  const d = (S.stato.importanti || []).find(x => x.id === id); if (!d) return docImpVista();
  const nuovo = docNuovi().includes(d), aperto = (await impAperti()).has(id), x = { tipo: "importante", id, nome: d.nome }, salvato = !!(await DB.get("file", chiaveDoc(0, x)));
  vista(`<div class="card">${indietro(torna)}<h1>${esc(d.nome)}</h1>${d.descrizione ? `<p>${esc(d.descrizione)}</p>` : ""}<p class="nota">${esc(t("Pubblicato il {data}", { data: dataTesto(d.condiviso) }))}${salvato ? " · " + esc(t("salvato sul telefono")) : ""}</p>
    <button class="big" id="apri">📄 Apri il documento</button>
    ${nuovo ? `<button class="big verde" id="letto" ${aperto ? "" : `style="opacity:.6"`}>✅ Ho letto e compreso<small>${esc(t(aperto ? "conferma la lettura" : "prima apri il documento"))}</small></button>` : d.letto ? `<p class="ok">✔ ${esc(t("Hai confermato la lettura il {quando}.", { quando: d.letto }))}</p>` : `<p class="ok">✔ ${esc(t("Lettura confermata: in attesa di rete per inviarla."))}</p>`}</div>`, "impdoc");
  legaIndietro(torna);
  $("apri").onclick = async () => {
    let f = await DB.get("file", chiaveDoc(0, x));
    if (!f) { try { vista(`<div class="card centro"><h2>Scarico il documento…</h2><div class="giro"></div></div>`); f = await scaricaFile(0, x) } catch (e) { alert(e instanceof ErrRete ? "Senza rete questo documento non si può scaricare." : e.message); return docImpDoc(id, torna) } }
    const A = await impAperti(); A.add(id); await kv("impAperti", [...A]);
    apriFile(f, x, chiaveDoc(0, x), () => docImpDoc(id, torna));
  };
  const l = $("letto"); if (l) l.onclick = async () => {
    if (!(await impAperti()).has(id)) { alert("Prima apri il documento e leggilo."); return }
    if (!(await conferma("Confermi di aver letto e compreso il documento?", "Sì, confermo", "No"))) return;
    await accoda({ tipo: "lettura", quando: new Date().toISOString(), dati: { allegatoId: id } }); sincronizza();
    if (docNuovi().length) return docImpVista();
    alert("Grazie: hai letto tutti i documenti nuovi."); home();
  };
}
/* ---------------- formazione sicurezza (v205): materiale per committente nella propria lingua, test mensile da 15 minuti, refresh del docente ---------------- */
function fiLinguaScelta() { const F = (S.stato && S.stato.formazione) || {}; return S.fiLingua || F.lingua || "it" }
/* materiale del dipendente: nella lingua scelta o senza lingua; se in quella lingua non c'è, in italiano */
function fiMieiMateriali(cid) {
  const F = (S.stato && S.stato.formazione) || {}, M = F.materiali || [], l = fiLinguaScelta();
  const sel = M.filter(m => cid === undefined || (cid === 0 ? !m.committenti.length : m.committenti.includes(cid)));
  const tit = m => m.titolo.replace(/\s*\(.*\)$/, ""), chiave = m => (m.titolo.match(/^[A-Z][A-Z0-9-]+(?= · )/) || [m.titolo])[0] + "|" + m.committenti.join(",");
  const per = new Map(); for (const m of sel) { const k = chiave(m), p = per.get(k), voto = m.lingua === l ? 3 : !m.lingua ? 2 : m.lingua === "it" ? 1 : 0; if (voto && (!p || voto > p[0])) per.set(k, [voto, m]) }
  return [...per.values()].map(x => x[1]).sort((a, b) => tit(a).localeCompare(tit(b)));
}
function fiPulsantiCommittenti() {
  const F = S.stato && S.stato.formazione; if (!F || !(F.materiali || []).length) return "";
  const C = (F.committenti || []).filter(c => fiMieiMateriali(c.id).length), g = fiMieiMateriali(0).length;
  return C.map(c => `<button class="big chiaro" data-ficli="${c.id}" style="border:3px solid #f39200"><span>🦺 <span>Formazione sicurezza</span></span><small class="no-tr">${esc(c.nome)} · ${fiMieiMateriali(c.id).length}</small></button>`).join("")
    + (g ? `<button class="big chiaro" data-ficli="0" style="border:3px solid #f39200"><span>🦺 <span>Formazione sicurezza</span></span><small>${esc(t("generale"))} · ${g}</small></button>` : "");
}
function fiLegaCommittenti(torna) { document.querySelectorAll("[data-ficli]").forEach(b => b.onclick = () => fiMatVista(+b.dataset.ficli, torna)) }
function fiLingueSel(rid) {
  const F = S.stato.formazione || {}, l = fiLinguaScelta(), presenti = new Set((F.materiali || []).map(m => m.lingua).filter(Boolean));
  const Lg = (F.lingue || []).filter(x => presenti.has(x.codice) || x.codice === l || x.codice === F.lingua);
  return Lg.length > 1 ? `<div class="no-tr" style="display:flex;flex-wrap:wrap;gap:6px;margin:6px 0">${Lg.map(x => `<button class="btn ${x.codice === l ? "" : "chiaro"} piccolo" style="width:auto;margin:0;padding:6px 12px" data-fil="${x.codice}">${esc(x.nome)}</button>`).join("")}</div>` : "";
}
function fiLegaLingue(rid) { document.querySelectorAll("[data-fil]").forEach(b => b.onclick = () => { S.fiLingua = b.dataset.fil; rid() }) }
function fiMatVista(cid, torna) {
  const F = S.stato.formazione || {}, L = fiMieiMateriali(cid), nome = cid ? ((F.committenti || []).find(c => c.id === cid) || {}).nome || "" : t("generale");
  vista(`<div class="card">${indietro(torna)}<h1>🦺 <span>Formazione sicurezza</span></h1><p class="no-tr"><b>${esc(nome)}</b></p>${fiLingueSel()}
    <p class="nota">Schede brevi con le regole da seguire. Si aprono anche senza rete.</p>
    ${L.map(m => `<button class="scelta" data-fim="${m.id}"><b class="no-tr">📄 ${esc(m.titolo)}</b><span class="nota no-tr">${esc(m.lingua ? ((F.lingue || []).find(x => x.codice === m.lingua) || {}).nome || m.lingua : "")}</span></button>`).join("") || `<p class="nota">Nessun documento per ora.</p>`}</div>`, "fim");
  legaIndietro(torna); fiLegaLingue(() => fiMatVista(cid, torna));
  document.querySelectorAll("[data-fim]").forEach(b => b.onclick = () => { const m = (F.materiali || []).find(x => x.id === +b.dataset.fim); if (m) fiApriMateriale(m, () => fiMatVista(cid, torna)) });
}
async function fiApriMateriale(m, torna) {
  const x = { tipo: "formazione", id: m.id, nome: m.nome }; let f = await DB.get("file", chiaveDoc(0, x));
  if (!f) { try { vista(`<div class="card centro"><h2>Scarico il documento…</h2><div class="giro"></div></div>`); f = await scaricaFile(0, x) } catch (e) { alert(e instanceof ErrRete ? "Senza rete questo documento non si può scaricare." : e.message); return torna() } }
  apriFile(f, x, chiaveDoc(0, x), torna);
}
/* pagina della formazione: test del mese e materiale per committente */
function fiVista() {
  const F = S.stato.formazione || {}, T = F.test;
  let h = `<div class="card">${indietro()}<h1>🦺 <span>Formazione sicurezza</span></h1>`;
  if (T) {
    const da = ["da_fare", "in_corso"].includes(T.stato);
    h += da ? `<div class="card" style="border:3px solid #9a5b00"><h2>Test del mese</h2><p>${esc(t("{n} domande · {m} minuti", { n: T.domande, m: T.minuti }))}</p><p class="nota">Rispondi da solo, con calma: alla fine vedi il risultato e le risposte giuste. Serve la rete.</p>
        <button class="big verde" id="fiIni">▶ <span>${esc(t(T.stato === "in_corso" ? "Riprendi il test" : "Inizia il test"))}</span></button></div>`
      : T.stato === "fatto" ? `<div class="card"><h2>Test del mese</h2><p class="${T.esito === "insufficiente" ? "ko" : "ok"}"><b style="font-size:26px">${T.punteggio}%</b></p><button class="btn chiaro" id="fiRis">${esc(t("Rivedi le risposte"))}</button></div>`
      : `<p class="ko">${esc(t("Il test di questo mese è scaduto."))}</p>`;
  }
  h += `</div>` + fiPulsantiCommittenti();
  vista(h, "fi"); legaIndietro(); fiLegaCommittenti(fiVista);
  const i = $("fiIni"); if (i) i.onclick = () => fiTestInizio(); const r = $("fiRis"); if (r) r.onclick = () => fiTestInizio();
}
async function fiTestInizio() {
  const F = S.stato.formazione || {}, T = F.test; if (!T) return fiVista();
  if (T.stato === "da_fare") {
    const Lg = F.lingue || [], l = S.fiLingua || T.lingua || F.lingua || "it";
    vista(`<div class="card">${indietro(fiVista)}<h1>Test del mese</h1><p>${esc(t("{n} domande · {m} minuti", { n: T.domande, m: T.minuti }))}</p>
      <p class="nota">In che lingua vuoi fare il test?</p><div class="no-tr">${Lg.map(x => `<button class="scelta" data-tl="${x.codice}" style="${x.codice === l ? "border:3px solid #1d6b3f" : ""}" dir="${x.rtl ? "rtl" : "ltr"}"><b>${esc(x.nome)}</b></button>`).join("")}</div>
      <p class="nota">Quando inizi parte il tempo: non chiudere l'app.</p></div>`, "fit"); legaIndietro(fiVista);
    document.querySelectorAll("[data-tl]").forEach(b => b.onclick = async () => { if (!(await conferma("Iniziare il test? Il tempo parte subito.", "Inizia", "Non ora"))) return; S.fiLingua = b.dataset.tl; fiTestCarica(b.dataset.tl) });
    return;
  }
  fiTestCarica(S.fiLingua || T.lingua);
}
async function fiTestCarica(l) {
  const T = S.stato.formazione.test;
  vista(`<div class="card centro"><h2>Preparo il test…</h2><div class="giro"></div></div>`);
  let x; try { x = await api("app_fi_test", { q: `&id=${T.id}&lingua=${l || ""}` }) } catch (e) { alert(e instanceof ErrRete ? "Serve la rete per fare il test." : e.message); return fiVista() }
  if (x.fatto) return fiRisultato(x);
  T.stato = "in_corso"; const R = (await kv("fiRisp:" + x.id)) || {};
  S.fiT = { ...x, risposte: R, i: Math.min(+R._i || 0, x.domande.length - 1), fineMs: Date.now() + x.restano * 1000 }; S.inCorso = true;
  fiDomanda();
}
function fiTempo() { const r = Math.max(0, Math.round((S.fiT.fineMs - Date.now()) / 1000)); return `${Math.floor(r / 60)}:${String(r % 60).padStart(2, "0")}` }
function fiDomanda() {
  const X = S.fiT; if (!X) return home(); const d = X.domande[X.i], u = X.ui || {}, r = X.risposte[X.i], n = X.domande.filter((q, k) => X.risposte[k] !== undefined).length;
  vista(`<div class="card no-tr" dir="${X.rtl ? "rtl" : "ltr"}"><div class="riga"><b>${esc(u.domanda || "Domanda")} ${d.n} ${esc(u.di || "/")} ${X.domande.length}</b><b id="fiTm" style="font-size:20px">⏱ ${fiTempo()}</b></div>
    <div style="height:8px;background:#eee;border-radius:4px;margin:6px 0"><div style="height:8px;width:${Math.round(n * 100 / X.domande.length)}%;background:#1d6b3f;border-radius:4px"></div></div>
    <h2 style="line-height:1.35">${esc(d.testo)}</h2>${d.img ? `<img src="${d.img}" alt="" data-fizoom style="display:block;width:100%;max-height:46vh;object-fit:contain;background:#fff;border:1px solid #ddd;border-radius:10px;margin:4px 0 10px">` : ""}
    ${d.opzioni.map((o, k) => `<button class="scelta" data-fo="${k}" style="${r === k ? "border:3px solid #1d6b3f;background:#e8f5e9" : ""}"><b>${r === k ? "✔ " : ""}${esc(o)}</b></button>`).join("")}
    <div style="display:flex;gap:8px;margin-top:10px">${X.i > 0 ? `<button class="btn chiaro" id="fiPrev">◀</button>` : ""}${X.i < X.domande.length - 1 ? `<button class="btn" id="fiNext" ${r === undefined ? "" : ""}>▶</button>` : ""}</div>
    <button class="big ${n === X.domande.length ? "verde" : "chiaro"}" id="fiCons" style="margin-top:12px">✅ ${esc(u.consegna || "Consegna il test")} <small>${n}/${X.domande.length}</small></button></div>`, "fiq"); fiZoom();
  document.querySelectorAll("[data-fo]").forEach(b => b.onclick = async () => { X.risposte[X.i] = +b.dataset.fo; X.risposte._i = X.i; await kv("fiRisp:" + X.id, X.risposte); if (X.i < X.domande.length - 1) X.i++; fiDomanda() });
  const p = $("fiPrev"); if (p) p.onclick = () => { X.i--; fiDomanda() }; const nx = $("fiNext"); if (nx) nx.onclick = () => { X.i++; fiDomanda() };
  $("fiCons").onclick = async () => { const manca = X.domande.length - n; if (manca && !(await conferma(t("Mancano {n} risposte. Consegnare lo stesso?", { n: manca }), "Consegna", "Continua"))) return; fiConsegna() };
  clearInterval(S.fiTimer); S.fiTimer = setInterval(() => { const e = $("fiTm"); if (!S.fiT) return clearInterval(S.fiTimer); if (e) e.textContent = "⏱ " + fiTempo(); if (Date.now() >= S.fiT.fineMs) { clearInterval(S.fiTimer); alert("Tempo finito: il test viene consegnato."); fiConsegna() } }, 1000);
}
async function fiConsegna() {
  const X = S.fiT; if (!X || X.inviando) return; X.inviando = true; clearInterval(S.fiTimer);
  vista(`<div class="card centro"><h2>Correggo…</h2><div class="giro"></div></div>`);
  const risposte = X.domande.map((q, k) => X.risposte[k] === undefined ? -1 : X.risposte[k]);
  for (let tent = 0; tent < 3; tent++) {
    try { const r = await api("app_fi_consegna", { body: { id: X.id, risposte }, tempo: 30000 }); await kv("fiRisp:" + X.id, null); S.fiT = null; S.inCorso = false; Object.assign(S.stato.formazione.test, { stato: "fatto", punteggio: r.punteggio, esito: r.esito }); return fiRisultato(r) }
    catch (e) { if (!(e instanceof ErrRete)) { alert(e.message); break } await new Promise(ok => setTimeout(ok, 3000)) }
  }
  X.inviando = false; S.inCorso = false;
  vista(`<div class="card centro"><h2>Senza rete</h2><p>Le risposte sono salvate sul telefono: riprova quando c'è rete.</p><button class="big verde" id="rip">Riprova a consegnare</button></div>`); $("rip").onclick = fiConsegna;
}
function fiZoom() { document.querySelectorAll("[data-fizoom]").forEach(i => i.onclick = () => { const b = document.createElement("div"); b.style.cssText = "position:fixed;inset:0;background:#000;z-index:30;overflow:auto;touch-action:pinch-zoom"; b.innerHTML = `<img src="${i.src}" style="min-width:100%;height:100vh;object-fit:contain;background:#fff"><button class="big chiaro" style="position:fixed;bottom:12px;left:12px;right:12px;width:auto">✖</button>`; b.querySelector("button").onclick = () => b.remove(); document.body.appendChild(b) }) }
function fiRisultato(r) {
  const u = r.ui || {}, col = r.esito === "ottimo" ? "#1d6b3f" : r.esito === "sufficiente" ? "#9a5b00" : "#b3261e", ic = r.esito === "ottimo" ? "🏆" : r.esito === "sufficiente" ? "👍" : "⚠️";
  vista(`${indietro(fiVista)}<div class="no-tr" dir="${r.rtl ? "rtl" : "ltr"}"><div class="card centro" style="border:4px solid ${col}"><div style="font-size:52px">${ic}</div><div style="font-size:44px;font-weight:800;color:${col}">${r.punteggio}%</div>
    <p><b>${r.corrette} / ${r.totale}</b></p><p style="font-size:18px;color:${col}"><b>${esc(r.messaggio)}</b></p></div>
    ${r.errori.length ? `<div class="card"><h2>❌ ${esc(r.errori.length)}</h2>${r.errori.map(e => `<div style="border-inline-start:6px solid #b3261e;padding:6px 10px;margin:10px 0;background:#fff5f5;border-radius:6px"><b>${e.n}. ${esc(e.testo)}</b>${e.img ? `<img src="${e.img}" alt="" data-fizoom style="display:block;width:100%;max-height:40vh;object-fit:contain;background:#fff;border-radius:8px;margin:6px 0">` : ""}
      ${e.risposta >= 0 ? `<p style="margin:6px 0;color:#b3261e">✖ ${esc(u.tua || "")}: ${esc(e.opzioni[e.risposta])}</p>` : `<p style="margin:6px 0;color:#b3261e">✖ ${esc(u.nonRisposta || "")}</p>`}
      <p style="margin:6px 0;color:#1d6b3f"><b>✔ ${esc(u.giusta || "")}: ${esc(e.opzioni[e.giusta])}</b></p><p class="nota" style="margin:0">💡 ${esc(e.spiegazione)}</p></div>`).join("")}</div>` : ""}</div>
    <button class="big chiaro" id="fiMat">🦺 <span>Formazione sicurezza</span></button>`, "fir"); legaIndietro(fiVista); fiZoom();
  $("fiMat").onclick = fiVista;
}
/* docente: refresh formativi da documentare (verbale, foto, esito di ciascuno) con il materiale sempre a portata */
function fiRefElenco() {
  const R = (S.stato.formazione || {}).refresh || [];
  vista(`<div class="card">${indietro()}<h1>🎓 <span>Refresh formativi</span></h1><p class="nota">Sei il docente: compila il verbale, scatta le foto e indica l'esito di ciascuno.</p>
    ${R.map(r => `<button class="scelta" data-frf="${r.id}"><b class="no-tr">${esc(dataTesto(r.data))}${r.oraInizio ? " " + esc(r.oraInizio) : ""} · ${esc(r.titolo)}</b><span class="nota">${esc(t("{n} partecipanti", { n: r.partecipanti.length }))} · ${esc(t(r.stato === "svolto" ? "chiuso" : r.compilato ? "report in corso" : "da compilare"))}</span></button>`).join("") || `<p class="nota">Nessun refresh.</p>`}</div>`, "frf");
  legaIndietro(); document.querySelectorAll("[data-frf]").forEach(b => b.onclick = () => fiRefDoc(+b.dataset.frf));
}
async function fiRefDoc(id, msg) {
  vista(`<div class="card centro"><h2>Carico…</h2><div class="giro"></div></div>`);
  let r; try { r = await api("app_fi_refresh", { q: `&id=${id}` }) } catch (e) { alert(e instanceof ErrRete ? "Serve la rete per il report del refresh." : e.message); return fiRefElenco() }
  S.fiRef = r; const ro = r.stato !== "programmato", E = S.fiRefE = S.fiRefE && S.fiRefE.id === id ? S.fiRefE : { id, verbale: r.verbale, esiti: Object.fromEntries(r.partecipanti.map(p => [p.id, { esito: p.esito, note: p.note }])), foto: [] };
  const ES = [["superato", "✔ Superato", "#1d6b3f"], ["da_ripetere", "↻ Da ripetere", "#9a5b00"], ["assente", "✖ Assente", "#b3261e"]];
  vista(`<div class="card">${indietro(fiRefElenco)}<h1 class="no-tr">${esc(r.titolo)}</h1><p class="nota no-tr">${esc(dataTesto(r.data))}${r.oraInizio ? " " + esc(r.oraInizio) : ""}${r.luogo ? " · " + esc(r.luogo) : ""}</p>${msg ? `<p class="ok"><b>${esc(t(msg))}</b></p>` : ""}${ro ? `<p class="ok"><b>${esc(t("Refresh chiuso"))}</b></p>` : ""}
    <button class="big chiaro" id="frMat">📚 <span>Materiale formativo</span></button></div>
    <div class="card"><h2>Partecipanti</h2>${r.partecipanti.map(p => `<div style="border-bottom:1px solid #eee;padding:8px 0"><b class="no-tr">${esc(p.nome)}</b> <span class="nota no-tr">${esc(p.lingua)}</span>
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px">${ES.map(([k, v, c]) => `<button class="btn ${E.esiti[p.id].esito === k ? "" : "chiaro"} piccolo" style="width:auto;margin:0;${E.esiti[p.id].esito === k ? "background:" + c + ";border-color:" + c : ""}" data-fre="${p.id}:${k}" ${ro ? "disabled" : ""}>${esc(t(v))}</button>`).join("")}</div>
      <input data-frn="${p.id}" value="${esc(E.esiti[p.id].note || "")}" placeholder="note" ${ro ? "disabled" : ""} style="margin-top:6px"></div>`).join("")}</div>
    <div class="card"><h2>Verbale</h2><p class="nota">Argomenti trattati, prove pratiche, osservazioni (puoi dettare con il microfono della tastiera).</p><textarea id="frV" rows="6" ${ro ? "disabled" : ""}>${esc(E.verbale || "")}</textarea>
      <h2>Foto</h2><p class="nota">${esc(t("{n} sul gestionale", { n: r.foto.length }))}${E.foto.length ? " · " + esc(t("{n} da inviare", { n: E.foto.length })) : ""}</p>${!ro ? `<label class="btn chiaro" style="display:block;text-align:center">📷 <span>Scatta o scegli foto</span><input type="file" id="frF" accept="image/*" capture="environment" multiple style="display:none"></label>` : ""}</div>
    ${!ro ? `<button class="big" id="frSalva">💾 <span>Salva il report</span></button><button class="big verde" id="frChiudi">✅ <span>Chiudi il refresh</span><small>${esc(t("serve l'esito di tutti"))}</small></button>` : ""}`, "frd");
  legaIndietro(fiRefElenco);
  const leggi = () => { E.verbale = ($("frV") || {}).value || ""; document.querySelectorAll("[data-frn]").forEach(i => E.esiti[i.dataset.frn].note = i.value) };
  document.querySelectorAll("[data-fre]").forEach(b => b.onclick = () => { leggi(); const [d, k] = b.dataset.fre.split(":"); E.esiti[d].esito = k; fiRefDoc(id) });
  $("frMat").onclick = () => { leggi(); fiRefMateriale(r, () => fiRefDoc(id)) };
  const f = $("frF"); if (f) f.onchange = () => { leggi(); E.foto.push(...f.files); fiRefDoc(id) };
  const invia = async chiudi => {
    leggi(); if (chiudi && r.partecipanti.some(p => !E.esiti[p.id].esito)) { alert("Indica l'esito di tutti i partecipanti."); return }
    if (chiudi && !(await conferma("Chiudere il refresh? Dopo non si modifica più.", "Chiudi", "Annulla"))) return;
    const fd = new FormData(); fd.append("id", id); fd.append("verbale", E.verbale); fd.append("esiti", JSON.stringify(E.esiti)); if (chiudi) fd.append("chiudi", 1); for (const x of E.foto) fd.append("file[]", x);
    vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`);
    try { await api("app_fi_refresh_salva", { form: fd, tempo: 120000 }); S.fiRefE = null; if (chiudi) { const x = (S.stato.formazione.refresh || []).find(y => y.id === id); if (x) x.stato = "svolto" } fiRefDoc(id, chiudi ? "Refresh chiuso" : "Report salvato") }
    catch (e) { alert(e instanceof ErrRete ? "Senza rete: il report resta qui finché non chiudi l'app, riprova quando c'è rete." : e.message); fiRefDoc(id) }
  };
  const sv = $("frSalva"); if (sv) sv.onclick = () => invia(false); const ch = $("frChiudi"); if (ch) ch.onclick = () => invia(true);
}
function fiRefMateriale(r, torna) {
  const N = r.nomiArgomenti || {}, l = S.fiLingua || "it", L = (r.materiali || []).filter(m => !m.lingua || m.lingua === l), lingue = [...new Set((r.materiali || []).map(m => m.lingua).filter(Boolean))];
  vista(`<div class="card">${indietro(torna)}<h1>📚 <span>Materiale formativo</span></h1><p class="nota no-tr">${r.argomenti.map(a => esc(N[a] || a)).join(" · ")}</p>
    <div class="no-tr" style="display:flex;flex-wrap:wrap;gap:6px;margin:6px 0">${lingue.map(x => `<button class="btn ${x === l ? "" : "chiaro"} piccolo" style="width:auto;margin:0;padding:6px 12px" data-frl="${x}">${esc(x)}</button>`).join("")}</div>
    ${L.map(m => `<button class="scelta" data-frm="${m.id}"><b class="no-tr">📄 ${esc(m.titolo)}</b><span class="nota no-tr">${esc(m.lingua || "")}</span></button>`).join("") || `<p class="nota">Nessun documento per ora.</p>`}</div>`, "frm");
  legaIndietro(torna);
  document.querySelectorAll("[data-frl]").forEach(b => b.onclick = () => { S.fiLingua = b.dataset.frl; fiRefMateriale(r, torna) });
  document.querySelectorAll("[data-frm]").forEach(b => b.onclick = () => { const m = r.materiali.find(x => x.id === +b.dataset.frm); if (m) fiApriMateriale(m, () => fiRefMateriale(r, torna)) });
}
const RUOLI = { preposto: "preposto", primo_soccorso: "primo soccorso", antincendio: "antincendio", preposto_segnaletica: "preposto segnaletica" };
/* 1.24.0: per il preposto, idoneità, limitazioni e formazione dei compagni di squadra: solo nei giorni della lavorazione e finché la prestazione non è inviata, poi si cancellano dal telefono */
const compagniOk = s => !!(s && s.compagni && oggiIso() >= s.compagniDal && oggiIso() <= s.compagniFino);
function compagniHtml(s) {
  if (!compagniOk(s)) return "";
  const dt = d => d ? new Date(d + "T12:00:00").toLocaleDateString("it-IT") : "";
  return `<div class="card"><h2>🩺 Idoneità e formazione dei compagni</h2><p class="nota">${esc(t("Solo per oggi, per il tuo ruolo di preposto: dopo la lavorazione queste informazioni spariscono dal telefono."))}</p>
    ${s.compagni.map(c => `<div style="border-top:1px solid #e3e8ec;padding:8px 0"><b>${esc(c.nome)}</b>${c.ruoli.length ? ` <span class="nota">${c.ruoli.map(r => esc(t(RUOLI[r] || r.replace(/_/g, " ")))).join(", ")}</span>` : ""}
      <div>${c.visita ? (c.visita.inVigore ? `✅ ${esc(t("Visita medica in vigore"))}${c.visita.scadenza ? " " + esc(t("fino al")) + " " + dt(c.visita.scadenza) : ""}` : `<b class="ko">⛔ ${esc(t("Visita medica scaduta il"))} ${dt(c.visita.scadenza)}</b>`) : `<b class="ko">⛔ ${esc(t("Visita medica non registrata"))}</b>`}</div>
      ${c.limitazioni ? `<div class="avv" style="margin:4px 0;padding:6px 8px;border-radius:8px;background:#fde7f3;color:#8a1458"><b>⚕ ${esc(t("Limitazioni"))}:</b> ${esc(c.limitazioni)} <span class="nota">(${esc(c.fonti.join(", "))})</span></div>` : ""}
      ${c.documenti.length ? `<div class="nota">${c.documenti.map(d => `${d.inVigore ? "✅" : "⛔"} ${esc(d.nome)}${d.scadenza ? " (" + (d.inVigore ? esc(t("fino al")) + " " : esc(t("scaduto il")) + " ") + dt(d.scadenza) + ")" : ""}`).join("<br>")}</div>` : `<div class="nota">${esc(t("Nessuna formazione o abilitazione registrata"))}</div>`}</div>`).join("") || `<p class="nota">${esc(t("Nessun compagno in squadra."))}</p>`}</div>`;
}
/* toglie dal telefono i riepiloghi dei compagni scaduti (programmazioni salvate e stato) */
async function compagniPulisci() {
  const o = oggiIso(), pulisci = L => { let n = 0; (L || []).forEach(x => { if (x && x.compagni && !(o >= x.compagniDal && o <= x.compagniFino)) { delete x.compagni; n++ } }); return n };
  try {
    for (const k of (await DB.chiavi("kv")).filter(k => String(k).startsWith("prog:"))) { const L = await kv(k); if (pulisci(L)) await kv(k, L) }
    const st = await kv("stato"); if (st && st.programmazione) { let n = 0; Object.values(st.programmazione).forEach(L => n += pulisci(L)); if (n) await kv("stato", st) }
    if (S.stato && S.stato.programmazione) Object.values(S.stato.programmazione).forEach(pulisci);
  } catch (e) { }
}
async function membriVista(sid) {
  const s = await sqCorrente(sid); if (!s) return progVista(); const nome = id => (s.membri.find(m => m.dipendenteId === id) || {}).nome || "";
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>Squadra</h1>${s.membri.map(m => `<div class="riga"><span><b>${esc(m.nome)}</b>${m.ruoli.length ? `<br><span class="nota">${m.ruoli.map(r => esc(t(RUOLI[r] || r.replace(/_/g, " ")))).join(", ")}</span>` : ""}</span>${m.telefono ? `<a class="btn chiaro piccolo" style="width:auto;margin:0" href="tel:${esc(m.telefono)}">📞</a>` : ""}</div>`).join("")}</div>
    ${compagniHtml(s)}
    <div class="card"><h2>Mezzi e attrezzature</h2>${s.risorse.map(r => `<div class="riga"><span><b>${esc(r.targa || r.codice)}</b> ${esc(r.tipo || r.descrizione || "")}</span><span class="nota">${r.dipendenteId ? "guida " + esc(nome(r.dipendenteId)) : ""}</span></div>`).join("") || `<p class="nota">Nessun mezzo.</p>`}</div>`, "mem");
  legaIndietro(() => sqVista(sid));
}
async function prestVedi(sid) {
  const s = await sqCorrente(sid), p = s.prestazione;
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>Prestazione ${esc(p.numero)}</h1>${p.descrizione ? `<p>${esc(p.descrizione)}</p>` : ""}${p.righe.map(r => `<div class="riga"><span>${r.tipo === "personale" ? "👷" : "🚚"} ${esc(r.nome)}</span><b>${ore(r.ore)} h</b></div>`).join("")}
    <p class="nota">Per modificarla usa il gestionale.</p></div>`, "pv"); legaIndietro(() => sqVista(sid));
}
/* ---------------- prestazione dalla programmazione: bozza sul telefono (provvisoria) e invio (definitiva) ----------------
   La bozza resta solo sul telefono e si può modificare; «definitiva» la invia al gestionale e non si modifica più dall'app. */
const qta = n => (Math.round((+n || 0) * 1000) / 1000).toLocaleString("it-IT", { maximumFractionDigits: 3 });
async function anagrafiche(forza) {
  let A = await kv("anag");
  if (S.online && (forza || !A || Date.now() - (A.preso || 0) > 12 * 3600000)) try { A = await api("app_anagrafiche", { tempo: 60000 }); A.preso = Date.now(); await kv("anag", A) } catch (x) { }
  return A || { persone: [], mezzi: [], attrezzature: [], articoli: [] };
}
const bozzaKey = sid => "bozza:" + sid;
async function bozzaSalva(B) { B.aggiornata = new Date().toISOString(); await kv(bozzaKey(B.sid), B) }
async function prestFlusso(sid) {
  const s = await sqCorrente(sid); let B = await kv(bozzaKey(sid));
  if (!B) {
    const P = s.oreProposte || {}, M = s.materiali || { righe: [] }, nome = id => (s.membri.find(m => m.dipendenteId === id) || {}).nome || "";
    B = { sid, stato: "provvisoria", creata: new Date().toISOString(), descrizione: s.descrizione || "", note: "", fotoPost: [], fotoAltre: [],
      persone: s.membri.map(m => ({ id: m.dipendenteId, nome: m.nome, ore: +(P[m.dipendenteId] ?? 8) })),
      mezzi: s.risorse.filter(r => r.genere === "mezzo").map(r => ({ refId: r.refId, nome: ((r.targa || r.codice) + " " + (r.tipo || "")).trim(), op: r.dipendenteId || 0, daDip: !!r.dipendenteId, ore: 8 })),
      attrezzature: s.risorse.filter(r => r.genere === "attrezzatura").map(r => ({ refId: r.refId, nome: ((r.codice || "") + " " + (r.tipo || r.descrizione || "")).trim(), op: r.dipendenteId || 0, daDip: !!r.dipendenteId, ore: 8 })),
      fonteMat: M.fonte || "", furgone: M.furgone ? M.furgone.targa : "",
      materiali: (M.righe || []).map(r => ({ articoloId: r.articoloId, descrizione: r.descrizione + (r.lottoCodice ? " · " + r.lottoCodice : ""), lottoCodice: r.lottoCodice || "", um: r.um, caricati: r.caricati, usati: r.caricati, fonte: M.fonte === "furgone" ? "furgone" : "prog" })),
      lavorazioni: ((s.obiettivi || {}).voci || []).map(v => ({ voceId: v.voceId, descrizione: v.descrizione, um: v.um, obiettivo: v.quantita, eseguita: null, motivo: "", nota: "" })) };
    await bozzaSalva(B);
  }
  if (!B.lavorazioni) { B.lavorazioni = ((s.obiettivi || {}).voci || []).map(v => ({ voceId: v.voceId, descrizione: v.descrizione, um: v.um, obiettivo: v.quantita, eseguita: null, motivo: "", nota: "" })); await bozzaSalva(B) }
  S.bozza = B; prestHub();
}
function prestHub() {
  const B = S.bozza, inv = B.stato !== "provvisoria", s = (S.progL || []).find(x => x.id === B.sid) || {};
  const oreP = B.persone.reduce((a, p) => a + (+p.ore || 0), 0), np = B.persone.filter(p => p.ore > 0).length;
  vista(`<div class="card">${indietro(() => sqVista(B.sid))}<p class="nota">${esc(s.cantiere ? s.cantiere.codice : "")} · ${esc(dataTesto(s.data || oggiIso()))}</p><h1>Prestazione</h1>
    <p>${inv ? `<span class="pill ok">${esc(t("✔ Definitiva: inviata al gestionale"))}</span>` : `<span class="pill avv">${esc(t("Provvisoria: solo sul telefono, modificabile"))}</span>`}</p></div>
    <div class="griglia">
     <button class="big chiaro" data-v="persone"><span class="ic">👷</span>${esc(t("Persone"))}<small>${np} · ${ore(oreP)} h</small></button>
     <button class="big chiaro" data-v="mezzi"><span class="ic">🚚</span>${esc(t("Mezzi"))}<small>${B.mezzi.length}</small></button>
     <button class="big chiaro" data-v="attrezzature"><span class="ic">🛠️</span>${esc(t("Attrezzature"))}<small>${B.attrezzature.length}</small></button>
     <button class="big chiaro" data-v="materiali"><span class="ic">📦</span>${esc(t("Materiali"))}<small>${B.materiali.filter(m => m.usati > 0).length}</small></button>
     <button class="big ${lavorazioniMancanti(B) && !inv ? "" : "chiaro"}" data-v="lavorazioni"><span class="ic">🎯</span>${esc(t("Lavorazioni eseguite"))}<small>${(B.lavorazioni || []).length ? (lavorazioniMancanti(B) ? esc(t("da completare")) : "✔") : esc(t("nessuna"))}</small></button>
     <button class="big chiaro" data-v="lavori"><span class="ic">📝</span>${esc(t("Descrizione dei lavori"))}</button>
     <button class="big chiaro" data-v="post"><span class="ic">📷</span>${esc(t("Foto dopo i lavori"))}<small>${B.fotoPost.length}</small></button>
     <button class="big chiaro" data-v="altre"><span class="ic">🖼️</span>${esc(t("Altre foto"))}<small>${B.fotoAltre.length}</small></button></div>
    ${inv ? `<p class="nota centro">${esc(t(B.stato === "inviata" ? "Inviata: per modificarla usa il gestionale." : "In attesa di rete: verrà inviata da sola."))}</p>` : `<button class="big" id="salva">💾 ${esc(t("Salva provvisoria"))}</button><button class="big verde" id="def">✅ ${esc(t("Rendi definitiva e invia"))}</button>`}`, "prest");
  legaIndietro(() => sqVista(B.sid));
  const vai = { persone: prestPersone, mezzi: () => prestRisorse("mezzi"), attrezzature: () => prestRisorse("attrezzature"), materiali: prestMateriali, lavorazioni: prestLavorazioni, lavori: prestLavori, post: () => prestFoto("post"), altre: () => prestFoto("altre") };
  document.querySelectorAll("[data-v]").forEach(b => b.onclick = vai[b.dataset.v]);
  if ($("salva")) $("salva").onclick = async () => { await bozzaSalva(B); alert("Salvata sul telefono."); sqVista(B.sid) };
  if ($("def")) $("def").onclick = prestDefinitiva;
}
const sola = () => S.bozza.stato !== "provvisoria";
const oreCtrl = (k, v, um) => `<div style="display:grid;grid-template-columns:64px 1fr 64px;gap:8px;align-items:center;margin-top:6px"><button class="big chiaro" data-meno="${k}" style="min-height:56px;margin:0" ${sola() ? "disabled" : ""}>−</button><div class="centro" style="font-size:24px;font-weight:800">${um ? qta(v) + " " + esc(um) : ore(v) + " h"}</div><button class="big chiaro" data-piu="${k}" style="min-height:56px;margin:0" ${sola() ? "disabled" : ""}>+</button></div>`;
function legaOre(L, campo, passo, ridisegna) {
  const cambia = async (i, d) => { const x = L[+i]; x[campo] = Math.max(0, Math.round((x[campo] + d) * 1000) / 1000); if (campo === "ore") x[campo] = Math.min(24, x[campo]); await bozzaSalva(S.bozza); ridisegna() };
  document.querySelectorAll("[data-meno]").forEach(b => b.onclick = () => cambia(b.dataset.meno, -passo));
  document.querySelectorAll("[data-piu]").forEach(b => b.onclick = () => cambia(b.dataset.piu, passo));
}
function prestPersone() {
  const B = S.bozza, y = scrollY;
  vista(`<div class="card">${indietro(prestHub)}<h1>${esc(t("Ore delle persone"))}</h1><p class="nota">${esc(t("Proposte dalle timbrature o dall'orario della squadra. 0 = non ha lavorato."))}</p></div>
    ${B.persone.map((p, i) => `<div class="card" style="${p.ore ? "" : "opacity:.55"}"><b class="no-tr">${esc(p.nome)}</b>${oreCtrl(i, p.ore)}</div>`).join("")}
    ${sola() ? "" : `<button class="big chiaro" id="agg">➕ ${esc(t("Aggiungi una persona"))}</button>`}<button class="big" id="ok">${esc(t("Fatto"))} ✔</button>`, "prest");
  scrollTo(0, y); legaIndietro(prestHub); legaOre(B.persone, "ore", 0.5, prestPersone); $("ok").onclick = prestHub;
  if ($("agg")) $("agg").onclick = () => cerca1("persone", async x => { if (!B.persone.some(p => p.id === x[0])) B.persone.push({ id: x[0], nome: x[1], ore: 8 }); await bozzaSalva(B); prestPersone() }, prestPersone);
}
/* mezzi o attrezzature: ore proprie o «stesse ore di chi guida»; chi guida è una persona della prestazione */
function prestRisorse(k) {
  const B = S.bozza, L = B[k], y = scrollY, nomeP = id => (B.persone.find(p => p.id === id) || {}).nome || "", oreDi = id => (B.persone.find(p => p.id === id) || { ore: 0 }).ore;
  vista(`<div class="card">${indietro(prestHub)}<h1>${esc(t(k === "mezzi" ? "Mezzi" : "Attrezzature"))}</h1></div>
    ${L.map((m, i) => `<div class="card"><b class="no-tr">${k === "mezzi" ? "🚚" : "🛠️"} ${esc(m.nome)}</b>
      <button class="scelta" data-op="${i}" ${sola() ? "disabled" : ""}>${esc(t("Chi lo usa"))}: <b class="no-tr">${esc(m.op ? nomeP(m.op) : "—")}</b></button>
      ${m.op ? `<button class="scelta ${m.daDip ? "sel" : ""}" data-dd="${i}" ${sola() ? "disabled" : ""}>${m.daDip ? "✔" : "○"} ${esc(t("Stesse ore di {nome}", { nome: nomeP(m.op) }))} (${ore(oreDi(m.op))} h)</button>` : ""}
      ${m.daDip && m.op ? "" : oreCtrl(i, m.ore)}${sola() ? "" : `<button class="btn chiaro piccolo" data-tg="${i}">✕ ${esc(t("Togli"))}</button>`}</div>`).join("") || `<div class="card"><p class="nota">${esc(t("Nessuno."))}</p></div>`}
    ${sola() ? "" : `<button class="big chiaro" id="agg">➕ ${esc(t(k === "mezzi" ? "Aggiungi un mezzo" : "Aggiungi un'attrezzatura"))}</button>`}<button class="big" id="ok">${esc(t("Fatto"))} ✔</button>`, "prest");
  scrollTo(0, y); legaIndietro(prestHub); legaOre(L, "ore", 0.5, () => prestRisorse(k)); $("ok").onclick = prestHub;
  document.querySelectorAll("[data-dd]").forEach(b => b.onclick = async () => { const m = L[+b.dataset.dd]; m.daDip = !m.daDip; if (!m.daDip) m.ore = oreDi(m.op) || 8; await bozzaSalva(B); prestRisorse(k) });
  document.querySelectorAll("[data-tg]").forEach(b => b.onclick = async () => { L.splice(+b.dataset.tg, 1); await bozzaSalva(B); prestRisorse(k) });
  document.querySelectorAll("[data-op]").forEach(b => b.onclick = () => sceltaGuida(L[+b.dataset.op], () => prestRisorse(k)));
  if ($("agg")) $("agg").onclick = () => cerca1(k, x => { if (L.some(m => m.refId === x[0])) return prestRisorse(k); const m = { refId: x[0], nome: (x[1] + " " + (x[2] || "")).trim(), op: 0, daDip: false, ore: 8 }; L.push(m); sceltaGuida(m, () => prestRisorse(k)) }, () => prestRisorse(k));
}
/* chi usa il mezzo: una delle persone della prestazione, nessuno, o un'altra persona dall'anagrafica (che entra anche nella prestazione) */
function sceltaGuida(m, poi) {
  const B = S.bozza;
  vista(`<div class="card">${indietro(poi)}<p class="nota no-tr">${esc(m.nome)}</p><h1>${esc(t("Chi lo usa?"))}</h1>
    ${B.persone.map(p => `<button class="scelta ${m.op === p.id ? "sel" : ""}" data-p="${p.id}"><b class="no-tr">👷 ${esc(p.nome)}</b></button>`).join("")}
    <button class="scelta" data-p="0"><b>— ${esc(t("Nessuno"))}</b></button><button class="big chiaro" id="altra">➕ ${esc(t("Un'altra persona"))}</button></div>`, "prest");
  legaIndietro(poi);
  const fine = async op => { m.op = op; m.daDip = !!op; await bozzaSalva(B); poi() };
  document.querySelectorAll("[data-p]").forEach(b => b.onclick = () => fine(+b.dataset.p));
  $("altra").onclick = () => cerca1("persone", x => { if (!B.persone.some(p => p.id === x[0])) B.persone.push({ id: x[0], nome: x[1], ore: 8 }); fine(x[0]) }, () => sceltaGuida(m, poi));
}
/* ricerca in un'anagrafica (anche senza rete, dall'elenco salvato sul telefono) */
async function cerca1(k, scelto, indietroF) {
  const A = await anagrafiche(), L = A[k] || [], tit = { persone: "Aggiungi una persona", mezzi: "Aggiungi un mezzo", attrezzature: "Aggiungi un'attrezzatura", articoli: "Aggiungi un materiale" }[k];
  vista(`<div class="card">${indietro(indietroF)}<h1>${esc(t(tit))}</h1><input id="q" placeholder="${esc(t("Cerca"))}" autocomplete="off"><div id="ris"></div>
    ${L.length ? "" : `<p class="nota">${esc(t("Elenco non ancora scaricato: serve la rete la prima volta."))}</p>`}</div>`, "cerca");
  legaIndietro(indietroF);
  const q = $("q"), ris = $("ris");
  const mostra = () => { const v = q.value.trim().toLowerCase(); const R = v.length < 2 ? [] : L.filter(x => (x[1] + " " + x[2]).toLowerCase().includes(v)).slice(0, 30);
    ris.innerHTML = R.map((x, i) => `<button class="scelta" data-i="${i}"><b>${esc(x[1])}</b>${x[2] ? `<span class="nota">${esc(x[2])}</span>` : ""}</button>`).join("") || (v.length >= 2 ? `<p class="nota">${esc(t("Nessun risultato."))}</p>` : "");
    ris.querySelectorAll("[data-i]").forEach(b => b.onclick = () => scelto(R[+b.dataset.i])); traduci(ris) };
  q.oninput = mostra; q.focus();
}
function prestMateriali() {
  const B = S.bozza, y = scrollY, F = B.materiali.filter(m => m.fonte === "furgone"), P = B.materiali.filter(m => m.fonte === "prog"), X = B.materiali.filter(m => m.fonte === "aggiunto");
  const riga = m => { const i = B.materiali.indexOf(m), rest = Math.max(0, (m.caricati || 0) - m.usati);
    return `<div class="card"><b class="no-tr">📦 ${esc(m.descrizione)}</b>${m.caricati != null && m.fonte !== "aggiunto" ? `<p class="nota">${esc(t(m.fonte === "furgone" ? "Caricati sul furgone" : "Previsti"))}: ${qta(m.caricati)} ${esc(m.um)}</p>` : ""}
      <p class="nota">${esc(t("Usati"))}</p>${oreCtrl(i, m.usati, m.um || " ")}${m.fonte === "furgone" ? `<p class="${rest ? "avv" : "nota"}">↩ ${esc(t("Rientro al magazzino"))}: <b>${qta(rest)} ${esc(m.um)}</b></p>` : ""}
      ${m.fonte === "aggiunto" && !sola() ? `<button class="btn chiaro piccolo" data-tg="${i}">✕ ${esc(t("Togli"))}</button>` : ""}</div>` };
  vista(`<div class="card">${indietro(prestHub)}<h1>${esc(t("Materiali"))}</h1>
    ${F.length ? `<p>${esc(t("Caricati dal magazzino sul furgone"))} <b class="no-tr">${esc(B.furgone)}</b>. ${esc(t("Indica quanto hai usato: il resto va nella lista di rientro al magazzino."))}</p>` : P.length ? `<p class="avv">${esc(t("Nessun carico del furgone registrato dal magazzino: ti propongo i materiali previsti nella programmazione. Si registra solo quanto hai usato."))}</p>` : `<p class="nota">${esc(t("Nessun materiale caricato o previsto."))}</p>`}</div>
    ${[...F, ...P, ...X].map(riga).join("")}${sola() ? "" : `<button class="big chiaro" id="agg">➕ ${esc(t("Aggiungi un materiale"))}</button>`}<button class="big" id="ok">${esc(t("Fatto"))} ✔</button>`, "prest");
  scrollTo(0, y); legaIndietro(prestHub); legaOre(B.materiali, "usati", 1, prestMateriali); $("ok").onclick = prestHub;
  document.querySelectorAll("[data-tg]").forEach(b => b.onclick = async () => { B.materiali.splice(+b.dataset.tg, 1); await bozzaSalva(B); prestMateriali() });
  if ($("agg")) $("agg").onclick = () => cerca1("articoli", async x => { B.materiali.push({ articoloId: x[0], descrizione: x[1], um: x[2], caricati: null, usati: 1, fonte: "aggiunto" }); await bozzaSalva(B); prestMateriali() }, prestMateriali);
}
function prestLavori() {
  const B = S.bozza;
  vista(`<div class="card">${indietro(prestHub)}<h1>${esc(t("Lavori eseguiti"))}</h1><label>${esc(t("Descrizione"))}</label><textarea id="ds" rows="5" ${sola() ? "disabled" : ""}>${esc(B.descrizione)}</textarea>
    <label>${esc(t("Note (facoltative)"))}</label><textarea id="nt" rows="3" ${sola() ? "disabled" : ""}>${esc(B.note)}</textarea><button class="big" id="ok">${esc(t("Fatto"))} ✔</button></div>`, "prest");
  const salva = async () => { if (sola()) return; B.descrizione = $("ds").value.trim(); B.note = $("nt").value.trim(); await bozzaSalva(B) };
  legaIndietro(async () => { await salva(); prestHub() }); $("ok").onclick = async () => { await salva(); prestHub() };
}
/* foto: «dopo i lavori» (tipo già scelto) e «altre foto»; restano sul telefono finché la prestazione non è definitiva */
async function prestFoto(k) {
  const B = S.bozza, L = k === "post" ? B.fotoPost : B.fotoAltre, U = [];
  for (const id of L) { const f = await kv("foto:" + id); if (f) U.push([id, URL.createObjectURL(f.blob)]) }
  vista(`<div class="card">${indietro(prestHub)}<h1>${esc(t(k === "post" ? "Foto dopo i lavori" : "Altre foto"))}</h1>${k === "post" ? `<p class="nota">${esc(t("Il lavoro finito: queste foto vanno nella prestazione come «foto dopo i lavori»."))}</p>` : ""}
    <div class="foto">${U.map(([id, u]) => `<div style="position:relative"><img src="${u}" alt="">${sola() ? "" : `<button data-del="${id}" style="position:absolute;top:2px;right:2px;border:0;border-radius:50%;width:28px;height:28px;background:#b3261e;color:#fff">✕</button>`}</div>`).join("")}</div>
    ${sola() ? "" : `<label class="big chiaro" style="color:#0f4c5c">📷 ${esc(t("Scatta una foto"))}<input type="file" id="ff" accept="image/*" capture="environment" style="display:none"></label>
    <label class="big chiaro" style="color:#0f4c5c">🖼️ ${esc(t("Scegli dalla galleria"))}<input type="file" id="fg" accept="image/*" multiple style="display:none"></label>`}
    <button class="big" id="ok">${esc(t(k === "post" ? "Avanti: altre foto ▶" : "Fatto"))}${k === "post" ? "" : " ✔"}</button></div>`, "prest");
  legaIndietro(prestHub); $("ok").onclick = () => k === "post" ? prestFoto("altre") : prestHub();
  const aggiungi = async files => { S.inCorso = true; for (const f of files) { const id = uuid(); await kv("foto:" + id, { blob: await riduci(f), quando: new Date().toISOString() }); L.push(id) } S.inCorso = false; await bozzaSalva(B); prestFoto(k) };
  if ($("ff")) $("ff").onchange = e => aggiungi([...e.target.files]); if ($("fg")) $("fg").onchange = e => aggiungi([...e.target.files]);
  document.querySelectorAll("[data-del]").forEach(b => b.onclick = async () => { L.splice(L.indexOf(b.dataset.del), 1); await DB.del("kv", "foto:" + b.dataset.del); await bozzaSalva(B); prestFoto(k) });
}
async function prestDefinitiva() {
  const B = S.bozza, oreDi = id => (B.persone.find(p => p.id === id) || { ore: 0 }).ore;
  if (!B.persone.some(p => p.ore > 0)) { alert("Indica le ore di almeno una persona."); return prestPersone() }
  const lm = lavorazioniMancanti(B); if (lm) { alert(lm); return prestLavorazioni() }
  if (!(await conferma("Rendere definitiva la prestazione e inviarla al gestionale? Dopo non si potrà più modificare dall'app.", "Rendi definitiva", "Annulla"))) return;
  const ris = (L, g) => L.map(m => ({ tipo: g, refId: m.refId, operatoreId: m.op || 0, oreDaDip: m.op && m.daDip ? 1 : 0, quantita: m.op && m.daDip ? oreDi(m.op) : m.ore }));
  const righe = [...B.persone.filter(p => p.ore > 0).map(p => ({ tipo: "personale", dipendenteId: p.id, quantita: p.ore })), ...ris(B.mezzi, "mezzo"), ...ris(B.attrezzature, "attrezzatura"),
    ...B.materiali.filter(m => m.usati > 0).map(m => ({ tipo: "materiale", articoloId: m.articoloId || 0, descrizione: m.descrizione, um: m.um, quantita: m.usati, lottoCodice: m.lottoCodice || "", origine: m.fonte === "furgone" ? "mezzo" : "magazzino" }))].filter(r => r.quantita > 0);
  const ev = await accoda({ tipo: "prestazione", quando: new Date().toISOString(), dati: { sid: B.sid, righe, descrizione: B.descrizione, note: B.note, lavorazioni: (B.lavorazioni || []).map(x => ({ voceId: x.voceId, quantita: x.eseguita, motivo: x.motivo, nota: x.nota })) } });
  for (const [k, L] of [["post", B.fotoPost], ["altre", B.fotoAltre]]) for (const id of L) await accoda({ tipo: "foto", quando: new Date().toISOString(), dati: { contesto: k, prestazione: ev.uuid, fotoKey: "foto:" + id } });
  B.stato = "in_invio"; B.uuid = ev.uuid; await bozzaSalva(B);
  vista(`<div class="card centro"><h2>${esc(t("Invio…"))}</h2><div class="giro"></div></div>`); await sincronizza(); const e = S.esiti[ev.uuid];
  if (e && !e.ok && !e.riprova) { B.stato = "provvisoria"; await bozzaSalva(B); S.coda.filter(x => x.tipo === "foto" && x.dati.prestazione === ev.uuid).forEach(x => DB.del("coda", x.uuid)); }
  else if (e && e.ok) { B.stato = "inviata"; B.numero = e.numero; await bozzaSalva(B) }
  vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>${esc(t("Prestazione {n} creata", { n: e.numero || "" }))}</h1>${(e.avvisi || []).length ? `<p class="avv">${e.avvisi.map(esc).join("<br>")}</p>` : ""}`
    : e && !e.riprova ? `<div class="fatto ko">✖</div><h1>Non creata</h1><p class="ko">${esc(t(e.errore))}</p><p class="nota">${esc(t("La prestazione è tornata provvisoria: correggi e riprova."))}</p>` : `<div class="fatto avv">✔</div><h1>Salvata sul telefono</h1><p class="avv">La prestazione verrà creata appena c'è rete.</p>`}<button class="big" id="ok">OK</button></div>`);
  $("ok").onclick = async () => { S.progL = await progDati(S.progData, true); sqVista(B.sid) };
}
/* foto prima dei lavori, nella programmazione */
async function fotoPreVista(sid) {
  const s = await sqCorrente(sid), loc = S.coda.filter(x => x.tipo === "foto" && x.dati.contesto === "pre" && +x.dati.sid === sid), U = [];
  for (const x of loc) { const f = await kv(x.dati.fotoKey); if (f) U.push(URL.createObjectURL(f.blob)) }
  vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>${esc(t("Foto prima dei lavori"))}</h1><p class="nota">${esc(t("Lo stato dei luoghi prima di iniziare: vanno nella programmazione."))}</p>
    <div class="foto" id="srv"></div>${U.length ? `<p class="nota">${esc(t("Da inviare"))}: ${U.length}</p><div class="foto">${U.map(u => `<img src="${u}" alt="">`).join("")}</div>` : ""}
    <label class="big chiaro" style="color:#0f4c5c">📷 ${esc(t("Scatta una foto"))}<input type="file" id="ff" accept="image/*" capture="environment" style="display:none"></label>
    <label class="big chiaro" style="color:#0f4c5c">🖼️ ${esc(t("Scegli dalla galleria"))}<input type="file" id="fg" accept="image/*" multiple style="display:none"></label><button class="big" id="ok">${esc(t("Fatto"))} ✔</button></div>`, "fotopre");
  legaIndietro(() => sqVista(sid)); $("ok").onclick = () => sqVista(sid);
  const aggiungi = async files => { S.inCorso = true; for (const f of files) { const id = uuid(); await kv("foto:" + id, { blob: await riduci(f), quando: new Date().toISOString() });
    await accoda({ tipo: "foto", quando: new Date().toISOString(), dati: { contesto: "pre", sid, fotoKey: "foto:" + id } }) } S.inCorso = false; sincronizza().then(() => { if (S.schermata === "fotopre") fotoPreVista(sid) }); fotoPreVista(sid) };
  $("ff").onchange = e => aggiungi([...e.target.files]); $("fg").onchange = e => aggiungi([...e.target.files]);
  const box = $("srv"); for (const a of (s.fotoPre || [])) { try { let f = await DB.get("file", "foto-pre-" + a.id); if (!f && S.online) { const r = await api("app_allegato", { q: `&tipo=allegato&id=${a.id}` }); f = { blob: await r.blob() }; await DB.put("file", f, "foto-pre-" + a.id) }
    if (f && $("srv") === box) box.insertAdjacentHTML("beforeend", `<img src="${URL.createObjectURL(f.blob)}" alt="">`) } catch (x) { } }
}

/* ---------------- mezzi e attrezzature: si cerca, si apre la scheda con i manuali d'uso e manutenzione e i documenti ---------------- */
async function mezziDati(og, forza) {
  let D = await kv("mz:" + og);
  if (S.online && (forza || !D || Date.now() - (D.preso || 0) > 12 * 3600000)) try { D = await api("app_mezzi", { q: "&ogg=" + og, tempo: 60000 }); D.preso = Date.now(); await kv("mz:" + og, D) } catch (x) { }
  return D;
}
async function mezziVista(og, q) {
  const tit = og === "a" ? "Attrezzature" : "Mezzi";
  vista(`<div class="card">${indietro()}<h1>${tit}</h1><input id="mzq" placeholder="${esc(t(og === "a" ? "cerca codice, matricola, descrizione, modello" : "cerca codice, targa, descrizione, modello"))}" value="${esc(q || (S.mzQ || {})[og] || "")}" autocomplete="off"><div id="mzl"><div class="giro"></div></div></div>`, "mezzi");
  legaIndietro();
  const D = await mezziDati(og); if (S.schermata !== "mezzi") return;
  const disegna = () => {
    const v = $("mzq").value.trim().toLowerCase(); S.mzQ = { ...(S.mzQ || {}), [og]: $("mzq").value }; const box = $("mzl"); if (!box) return;
    if (!D) { box.innerHTML = `<p class="nota">${esc(t("Serve la rete per scaricare l'elenco la prima volta."))}</p>`; return }
    const L = D.elenco.filter(x => !v || `${x.codice} ${x.sigla} ${x.descrizione} ${x.tipo} ${x.modello}`.toLowerCase().includes(v));
    box.innerHTML = (L.slice(0, 60).map(x => `<button class="scelta" data-mz="${x.id}"><b class="no-tr">${esc(x.codice)}${x.sigla ? " · " + esc(x.sigla) : ""}</b><span class="nota no-tr">${esc(x.descrizione)}${x.modello ? " · " + esc(x.modello) : ""}</span>
      <span style="display:block;margin-top:4px">${x.nManuali ? `<span class="pill">📘 ${x.nManuali}</span> ` : ""}${x.nDoc ? `<span class="pill">📄 ${x.nDoc}</span>` : ""}</span></button>`).join("") || `<p class="nota">${esc(t("Nessun risultato."))}</p>`)
      + (L.length > 60 ? `<p class="nota">${esc(t("Altri {n}: scrivi per restringere la ricerca.", { n: L.length - 60 }))}</p>` : "");
    traduci(box); box.querySelectorAll("[data-mz]").forEach(b => b.onclick = () => mezzoVista(og, +b.dataset.mz));
  };
  $("mzq").oninput = disegna; disegna();
}
async function mezzoVista(og, id) {
  const torna = () => mezziVista(og);
  let M = await kv(`mzs:${og}:${id}`);
  if (S.online) try { M = await api("app_mezzo", { q: `&ogg=${og}&id=${id}` }); await kv(`mzs:${og}:${id}`, M) } catch (x) { if (!M) { alert(x instanceof ErrRete ? "Senza rete questa scheda non si può aprire." : x.message); return torna() } }
  if (!M) { alert("Senza rete questa scheda non si può aprire."); return torna() }
  const salvati = new Set((await DB.chiavi("file")).map(String)), sv = x => salvati.has("mzf-" + x.id) ? " · " + t("salvato sul telefono") : "";
  vista(`<div class="card">${indietro(torna)}<h1 class="no-tr">${esc(M.codice)}${M.sigla ? " · " + esc(M.sigla) : ""}</h1><p class="no-tr">${esc(M.descrizione)}</p>${M.marca || M.modello ? `<p class="nota no-tr">${esc([M.marca, M.modello].filter(Boolean).join(" · "))}</p>` : ""}</div>
    <div class="card" style="border:2px solid #0f4c5c"><h2>📘 Manuali d'uso e manutenzione</h2>${M.manuali.length ? M.manuali.map((x, i) => `<button class="big" data-mf="m${i}" style="text-align:left">📘 <span class="no-tr">${esc(x.nome)}</span><small>${esc(t(x.tipo || "Manuale"))}${esc(sv(x))}</small></button>`).join("") : `<p class="nota">${esc(t("Nessun manuale caricato per questo modello: chiedilo all'ufficio."))}</p>`}</div>
    <div class="card"><h2>📄 Documenti</h2>${M.documenti.map((x, i) => `<button class="scelta" data-mf="d${i}"><b>${esc(t(x.tipo))}</b><span class="nota"><span class="no-tr">${esc(x.nome)}</span>${x.scadenza ? " · " + esc(t("scade il {data}", { data: x.scadenza.split("-").reverse().join("/") })) : ""}${esc(sv(x))}</span></button>`).join("") || `<p class="nota">${esc(t("Nessun documento."))}</p>`}</div>`, "mezzo");
  legaIndietro(torna);
  document.querySelectorAll("[data-mf]").forEach(b => b.onclick = async () => {
    const x = (b.dataset.mf[0] === "m" ? M.manuali : M.documenti)[+b.dataset.mf.slice(1)], k = "mzf-" + x.id;
    let f = await DB.get("file", k);
    if (!f) { try { vista(`<div class="card centro"><h2>Scarico il documento…</h2><div class="giro"></div></div>`); const r = await api("app_allegato", { q: `&tipo=mezzo&ogg=${og}&sid=${id}&id=${x.id}`, tempo: 120000 }); f = { nome: x.nome, mime: r.headers.get("Content-Type") || x.mime || "", blob: await r.blob() }; await DB.put("file", f, k) }
      catch (e) { alert(e instanceof ErrRete ? "Senza rete questo documento non si può scaricare." : e.message); return mezzoVista(og, id) } }
    apriFile(f, x, k, () => mezzoVista(og, id));
  });
}

/* ---------------- lettura dei codici (1.27.0): QR e codici a barre con la fotocamera; Android: BarcodeDetector, altrimenti ZXing ---------------- */
function zxingLib() { return new Promise(ok => { if (window.ZXing) return ok(true); const s = document.createElement("script"); s.src = "zxing.js"; s.onload = () => ok(true); s.onerror = () => ok(false); document.head.appendChild(s) }) }
async function leggiCodice(opz = {}) {   // 1.32.0: «📷 Inquadra»: i codici si leggono da soli; con opz.riconosci c'è «🤖 Riconosci» che prende il fotogramma
  return new Promise(async fine => {
    const v = document.createElement("div"); v.id = "scanner"; v.style.cssText = "position:fixed;inset:0;background:#000;z-index:9999;display:flex;flex-direction:column";
    // 1.32.1: pulsanti in alto (in basso si toccavano i tasti del telefono). 1.33.0: «📷 Scatta» unico; il codice a mano si apre con «⌨»
    v.innerHTML = `<div style="padding-top:env(safe-area-inset-top);background:#111"><div style="padding:12px 12px 8px;display:flex;gap:8px;align-items:center">
        <button class="btn chiaro" id="scX" style="flex:0 0 auto;width:auto;padding:0 16px">✕ ${esc(t("Chiudi"))}</button><span style="flex:1;color:#ddd;font-size:15px">${esc(t("Inquadra il codice: si legge da solo"))}</span>
        <button class="btn chiaro" id="scK" style="flex:0 0 auto;width:auto;padding:0 14px" title="${esc(t("Scrivi il codice"))}">⌨</button></div>
      <div id="scMan" style="display:none;padding:0 12px 8px;gap:8px"><input id="scM" placeholder="${esc(t("scrivi il codice"))}" style="flex:1;min-width:0"><button class="btn" id="scOk" style="flex:0 0 auto;width:auto;padding:0 18px">${esc(t("Usa"))}</button></div>
      ${opz.riconosci ? `<div style="padding:0 12px 12px"><button class="big verde" id="scR" style="margin:0">📷 ${esc(t("Scatta"))}</button><p class="nota" style="color:#ccc;margin:4px 0 0">${esc(opz.foto ? t("Se il codice non c'è o non si legge: inquadra il pezzo o l'etichetta e scatta.") : t("Se il codice non c'è o non si legge: inquadra il pezzo o l'etichetta e scatta. Provo a riconoscerlo; se non ci riesco, la foto va all'ufficio tecnico."))}</p></div>` : ""}</div>
      <div style="position:relative;flex:1;min-height:0"><video playsinline muted style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover"></video><div style="position:absolute;left:12%;right:12%;top:35%;height:22%;border:3px solid #f2b705;border-radius:12px"></div></div>`;
    document.body.appendChild(v); const vid = v.querySelector("video"); let st = null, fermo = false, zx = null;
    const chiudi = r => { if (fermo) return; fermo = true; try { zx && zx.reset() } catch (e) { } if (st) st.getTracks().forEach(x => x.stop()); v.remove(); fine(r) };
    v.querySelector("#scX").onclick = () => chiudi(null);
    const R = v.querySelector("#scR"); if (R) R.onclick = () => { if (!vid.videoWidth) return; const c = document.createElement("canvas"), k = Math.min(1, 1600 / Math.max(vid.videoWidth, vid.videoHeight)); c.width = Math.round(vid.videoWidth * k); c.height = Math.round(vid.videoHeight * k);
      c.getContext("2d").drawImage(vid, 0, 0, c.width, c.height); c.toBlob(b => { if (b) chiudi({ foto: b }) }, "image/jpeg", 0.85) }; v.querySelector("#scK").onclick = () => { const m = v.querySelector("#scMan"); m.style.display = m.style.display === "none" ? "flex" : "none"; if (m.style.display === "flex") v.querySelector("#scM").focus() };
      v.querySelector("#scOk").onclick = () => { const x = v.querySelector("#scM").value.trim(); if (x) chiudi({ testo: x, formato: "a mano" }); else v.querySelector("#scM").focus() };
    try {
      if ("BarcodeDetector" in window) {
        const fm = await BarcodeDetector.getSupportedFormats().catch(() => []), bd = new BarcodeDetector({ formats: fm.length ? fm : ["qr_code", "ean_13", "ean_8", "code_128", "code_39"] });
        st = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "environment", width: { ideal: 1280 } } }); vid.srcObject = st; await vid.play();
        const giro = async () => { if (fermo) return; try { const c = await bd.detect(vid); if (c.length) { if (navigator.vibrate) navigator.vibrate(80); return chiudi({ testo: c[0].rawValue, formato: c[0].format }) } } catch (e) { } setTimeout(giro, 180) }; giro();
      } else if (await zxingLib()) {
        zx = new ZXing.BrowserMultiFormatReader();
        zx.decodeFromConstraints({ video: { facingMode: "environment" } }, vid, (r) => { if (r && !fermo) { if (navigator.vibrate) navigator.vibrate(80); chiudi({ testo: r.getText(), formato: String(ZXing.BarcodeFormat[r.getBarcodeFormat()] || "").toLowerCase() }) } }).catch(e => alert(t("Fotocamera non disponibile: scrivi il codice.") + " (" + e.message + ")"));
      } else alert(t("Lettura dei codici non disponibile: scrivi il codice."));
    } catch (e) { alert(t("Fotocamera non disponibile: scrivi il codice.") + " (" + e.message + ")") }
  });
}
/* codice letto → articolo (o furgone); se sconosciuto si sceglie l'articolo e il codice resta associato */
async function codiceArticolo(dopo, indietroF, opz = {}) {
  const c = await leggiCodice(opz); if (!c) return indietroF();
  if (c.foto) return S.online ? riconosciVista(c.foto, dopo, indietroF, opz) : (opz.nonTrovato ? opz.nonTrovato(c.foto, "") : indietroF());
  let r; try { r = await api("app_cod_leggi", { q: "&codice=" + encodeURIComponent(c.testo) }) } catch (e) { alert(e.message); return indietroF() }
  if (r.tipo === "articolo") return dopo(r);
  if (r.tipo === "mezzo") { alert(t("È il codice del furgone") + " " + r.nome); return indietroF() }
  vista(`<div class="card">${indietro(indietroF)}<h1>${esc(t("Codice nuovo"))}</h1><p><b class="no-tr">${esc(c.testo)}</b> <span class="nota">${esc(c.formato || "")}</span></p><p class="nota">${esc(t("Cerca l'articolo: il codice resterà associato e la prossima volta lo riconosco."))}</p>
    <input id="cq" placeholder="${esc(t("codice o descrizione dell'articolo"))}"><div class="risposte" id="cr"></div></div>`);
  legaIndietro(indietroF);
  const q = $("cq"); q.focus(); q.oninput = () => { clearTimeout(S.tCq); S.tCq = setTimeout(async () => { if (q.value.trim().length < 2) return; let L = []; try { L = (await api("app_inv_cerca", { q: "&q=" + encodeURIComponent(q.value.trim()) })).articoli } catch (e) { try { L = (await api("app_art_cerca", { q: "&q=" + encodeURIComponent(q.value.trim()) })).articoli } catch (e2) { } }
    $("cr").innerHTML = L.map(a => `<button class="big chiaro" data-ca="${a.id}"><b>${esc(a.codice)}</b> ${esc(a.descrizione)}</button>`).join("");
    document.querySelectorAll("[data-ca]").forEach(b => b.onclick = async () => { const a = L.find(x => x.id === +b.dataset.ca); try { await api("app_cod_impara", { body: { articoloId: a.id, codice: c.testo, formato: c.formato || "" } }) } catch (e) { alert(e.message) } dopo({ ...a, tipo: "articolo" }) }) }, 400) };
}
/* ---------------- magazzino (1.27.0): liste di prelievo → carico del furgone; liste di rientro → scarico del furgone ---------------- */
async function magHome() {
  let D; try { D = await api("app_mag_liste") } catch (e) { return vista(`<div class="card">${indietro()}<p class="ko">${esc(t(e.message))}</p></div>`) }
  S.mag = { D };
  vista(`<div class="card">${indietro()}<h1>🏭 ${esc(t("Magazzino"))}</h1>
    ${(S.stato.inventari || []).length ? `<button class="big chiaro" id="mInv">📋 ${esc(t("Inventario"))}</button>` : ""}
    <h3>${esc(t("Da preparare e da caricare"))}</h3><div class="risposte">${D.liste.filter(l => l.tipo === "LP").map(l => `<button class="big chiaro" data-l="${l.id}"><b>${esc(l.numero)}</b> ${esc(l.cantiere)}<br><small>${esc(l.furgone ? "🚚 " + l.furgone : "")} ${esc(l.caposquadra)}</small></button>`).join("") || `<p class="nota">${esc(t("Nessuna lista di prelievo da evadere."))}</p>`}</div>
    <h3>${esc(t("Rientri dai furgoni"))}</h3><div class="risposte">${D.liste.filter(l => l.tipo === "LR").map(l => `<button class="big chiaro" data-l="${l.id}"><b>${esc(l.numero)}</b> ${esc(l.cantiere)}<br><small>🚚 ${esc(l.furgone)} ${esc(l.caposquadra)}</small></button>`).join("") || `<p class="nota">${esc(t("Nessun rientro da registrare."))}</p>`}</div></div>`);
  legaIndietro(home); if ($("mInv")) $("mInv").onclick = invFlusso;
  document.querySelectorAll("[data-l]").forEach(b => b.onclick = () => magLista(+b.dataset.l));
}
async function magLista(id, tenere) {
  if (!tenere) { try { const L = (await api("app_mag_lista", { q: "&id=" + id })).lista; S.mag.L = L; S.mag.Q = {}; S.mag.mezzo = L.tipo === "LP" ? (L.destTipo === "mezzo" ? L.destId : 0) : L.origId } catch (e) { return alert(e.message) } }
  const L = S.mag.L, Q = S.mag.Q, lp = L.tipo === "LP", F = S.mag.D.furgoni, qn = v => String(Math.round(v * 1000) / 1000).replace(".", ",");
  const manca = L.righe.some(r => lp && r.giacenza < r.residuo - 0.0005);
  vista(`<div class="card">${indietro(magHome)}<h1>${esc(L.numero)}</h1><p class="nota">${esc(L.cantiere)} ${esc(L.caposquadra)}<br>${lp ? esc(t("Da")) + " " + esc(L.orig) : "🚚 " + esc(L.orig) + " → " + esc(L.dest)}</p>
    ${lp ? `<label>${esc(t("Furgone"))}</label><div style="display:flex;gap:6px"><select id="mz" style="flex:1 1 auto;min-width:0;width:auto"><option value="0">—</option>${F.map(f => `<option value="${f[0]}" ${f[0] === S.mag.mezzo ? "selected" : ""}>${esc(f[1])}</option>`).join("")}</select><button class="btn chiaro" id="mzq" style="flex:0 0 auto;width:auto">📷 QR</button></div>` : ""}
    <button class="big chiaro" id="scan" style="margin-top:10px">📷 ${esc(t("Leggi il codice dell'articolo"))}</button>
    ${L.righe.map(r => { const q = Q[r.id] || {}; return `<div class="card" id="r${r.id}" style="${q.quantita > 0 ? "border:2px solid #1e7a3c" : ""}"><b class="no-tr">${esc(r.articolo)}</b>${r.segnaletica ? " 🚧" : ""}
      <p class="nota">${esc(t(lp ? "Da prelevare" : "Rientrano"))}: <b>${qn(r.residuo)} ${esc(r.um)}</b>${lp ? ` · ${esc(t("in magazzino"))}: <span class="${r.giacenza < r.residuo ? "ko" : ""}">${qn(r.giacenza)}</span>` : ""}${r.riserva ? `<br><span class="avv">⚠ ${esc(r.riserva)}</span>` : ""}</p>
      <div style="display:flex;gap:6px"><input data-q="${r.id}" inputmode="decimal" value="${q.quantita != null ? qn(q.quantita) : ""}" placeholder="0" style="flex:1 1 auto;min-width:0;width:auto;font-size:22px;text-align:center"><button class="btn chiaro" data-tutto="${r.id}" style="flex:0 0 auto;width:auto">${esc(t("Tutto"))}</button></div>
      ${r.tracciato ? `<input data-lt="${r.id}" list="dl${r.id}" value="${esc(q.lotto || r.lotto || "")}" placeholder="${esc(t("codice punzonato"))}" style="margin-top:6px"><datalist id="dl${r.id}">${r.lotti.map(l => `<option value="${esc(l.codice)}">${qn(l.q)}</option>`).join("")}</datalist>` : ""}</div>` }).join("")}
    ${lp && manca ? `<button class="big chiaro" id="manc">🛒 ${esc(t("Chiedi l'acquisto delle mancanze"))}</button>` : ""}
    <button class="big verde" id="ok">${esc(t(lp ? "Carica il furgone" : "Scarica il furgone"))}</button></div>`);
  legaIndietro(magHome);
  const leggi = () => { document.querySelectorAll("[data-q]").forEach(i => { const v = i.value.trim().replace(",", "."); Q[i.dataset.q] = { ...(Q[i.dataset.q] || {}), quantita: v === "" ? null : +v } });
    document.querySelectorAll("[data-lt]").forEach(i => { Q[i.dataset.lt] = { ...(Q[i.dataset.lt] || {}), lotto: i.value.trim() } }); if ($("mz")) S.mag.mezzo = +$("mz").value };
  document.querySelectorAll("[data-tutto]").forEach(b => b.onclick = () => { leggi(); const r = L.righe.find(x => x.id === +b.dataset.tutto); Q[r.id] = { ...(Q[r.id] || {}), quantita: lp ? Math.min(r.residuo, Math.max(0, r.giacenza)) : r.residuo }; magLista(id, true) });
  if ($("mzq")) $("mzq").onclick = async () => { leggi(); const c = await leggiCodice(); if (c) { try { const r = await api("app_cod_leggi", { q: "&codice=" + encodeURIComponent(c.testo) }); if (r.tipo === "mezzo") S.mag.mezzo = r.id; else alert(t("Non è il QR di un furgone.")) } catch (e) { alert(e.message) } } magLista(id, true) };
  $("scan").onclick = () => { leggi(); codiceArticolo(a => { const r = L.righe.find(x => x.articoloId === a.id); if (!r) { alert(`${a.codice}: ${t("non è in questa lista.")}`); return magLista(id, true) } magLista(id, true); setTimeout(() => { const i = document.querySelector(`[data-q="${r.id}"]`); if (i) { i.scrollIntoView({ block: "center" }); i.focus() } }, 50) }, () => magLista(id, true)) };
  if ($("manc")) $("manc").onclick = async () => { if (!confirm(t("Chiedere l'acquisto delle quantità che mancano in magazzino? I capi cantiere dell'area ricevono l'avviso."))) return; try { const r = await api("app_mag_mancanze", { body: { id } }); alert(`${t("Richiesta d'acquisto")} ${r.rda}: ${r.righe} ${t("articoli")}`) } catch (e) { alert(e.message) } };
  $("ok").onclick = async () => { leggi(); const R = {}; for (const r of L.righe) { const q = Q[r.id]; if (q && q.quantita > 0) { if (q.quantita > r.residuo + 0.0005) return alert(`${r.articolo}: ${t("più del residuo")}`); if (r.tracciato && !(q.lotto || r.lotto)) return alert(`${r.articolo}: ${t("indica il codice punzonato")}`); R[r.id] = { quantita: q.quantita, lotto: q.lotto || "" } } }
    if (!Object.keys(R).length) return alert(t("Indica le quantità.")); if (lp && !S.mag.mezzo) return alert(t("Scegli il furgone (o leggi il suo QR)."));
    $("ok").disabled = true; const ev = await accoda({ tipo: "magazzino", quando: new Date().toISOString(), dati: { id, mezzoId: S.mag.mezzo || 0, righe: R } });
    vista(`<div class="card centro"><h2>${esc(t("Invio…"))}</h2><div class="giro"></div></div>`); await sincronizza(); const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>${esc(e.numero || "")}</h1><p>${esc(t(lp ? "Furgone caricato." : "Rientro registrato."))}</p>` : e ? `<div class="fatto ko">✖</div><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>${esc(t("Salvato sul telefono"))}</h1><p class="avv">${esc(t("Verrà inviato da solo appena c'è rete."))}</p>`}<button class="big" id="fine">OK</button></div>`);
    $("fine").onclick = magHome };
}
/* ---------------- inventario (1.26.0): inventario aperto, ricerca dell'articolo, quantità contata (codice punzonato, costo per l'iniziale); anche senza rete ---------------- */
function invFlusso() { const L = S.stato.inventari || []; S.flusso = { tipo: "inventario", fatti: [] }; if (L.length === 1) { S.flusso.inv = L[0]; return invCerca() } invScegli() }
function invScegli() {
  vista(`<div class="card">${indietro()}<h1>${esc(t("Quale inventario?"))}</h1><div class="risposte">${(S.stato.inventari || []).map(i => `<button class="big chiaro" data-inv="${i.id}">${esc(i.nome)}</button>`).join("")}</div></div>`);
  legaIndietro(home); document.querySelectorAll("[data-inv]").forEach(b => b.onclick = () => { S.flusso.inv = S.stato.inventari.find(i => i.id === +b.dataset.inv); invCerca() });
}
async function invCerca(q) {
  const F = S.flusso; let L = []; if (q && q.length >= 2 && S.online) try { L = (await api("app_inv_cerca", { q: "&q=" + encodeURIComponent(q) })).articoli } catch (e) { }
  vista(`<div class="card">${indietro()}<h1>📋 ${esc(F.inv.nome)}</h1><button class="big verde" id="scan">📷 ${esc(t("Inquadra"))}</button><p class="nota">${esc(t("Il codice si legge da solo; se non c'è, scatta: provo a riconoscerlo e, se non ci riesco, lo conti lo stesso e lo abbina l'ufficio tecnico."))}</p><input id="aq" placeholder="${esc(t("codice o descrizione dell'articolo"))}" value="${esc(q || "")}">
    ${!S.online ? `<p class="avv">${esc(t("Senza rete la ricerca non funziona: i conteggi già fatti partono quando torna la rete."))}</p>` : ""}
    <div class="risposte">${L.map(a => `<button class="big chiaro" data-a="${a.id}"><b>${esc(a.codice)}</b> ${esc(a.descrizione)}</button>`).join("")}</div>
    ${F.fatti.length ? `<h3>${esc(t("Contati adesso"))}</h3><p class="nota">${F.fatti.map(x => `${esc(x)}`).join("<br>")}</p>` : ""}</div>`);
  legaIndietro((S.stato.inventari || []).length > 1 ? invScegli : home);
  document.querySelectorAll("[data-a]").forEach(b => b.onclick = () => { F.art = L.find(a => a.id === +b.dataset.a); invQta() });
  $("scan").onclick = () => codiceArticolo(a => { if (a.inventario === 0) { alert(`${a.codice}: ${t("non è nell'inventario.")}`); return invCerca() } F.art = a; invQta() }, () => invCerca(),
    { riconosci: true, nonTrovato: (foto, letto) => indFlusso({ inv: F.inv, testo: letto, foto }) });

  const i = $("aq"); i.focus(); i.setSelectionRange(i.value.length, i.value.length); i.oninput = () => { clearTimeout(S.tAq); S.tAq = setTimeout(() => invCerca(i.value), 450) };
}
function invQta() {
  const F = S.flusso, A = F.art, ini = F.inv.iniziale;
  vista(`<div class="card">${indietro()}<h1>${esc(A.codice)}</h1><p>${esc(A.descrizione)}</p>
    <h3>${esc(t("Quantità contata"))} (${esc(A.um)})</h3><input id="qt" inputmode="decimal" style="font-size:28px;text-align:center">
    ${A.tracciato ? `<h3>${esc(t("Codice punzonato"))}</h3><input id="lt" placeholder="// ${esc(t("se manca"))}">` : ""}
    ${ini ? `<h3>${esc(t("Costo unitario (€)"))}</h3><input id="ct" inputmode="decimal">` : ""}
    <h3>${esc(t("Nota"))}</h3><input id="nt" placeholder="${esc(t("es. scaffale B"))}"><button class="big verde" id="salva">${esc(t("Salva il conteggio"))}</button></div>`);
  legaIndietro(() => invCerca()); $("qt").focus();
  $("salva").onclick = async () => {
    const q = $("qt").value.trim().replace(",", "."); if (q === "" || isNaN(+q) || +q < 0) { $("qt").focus(); return }
    $("salva").disabled = true;
    await accoda({ tipo: "inventario", quando: new Date().toISOString(), dati: { inventarioId: F.inv.id, articoloId: A.id, quantita: +q, lotto: $("lt") ? $("lt").value.trim() : "", costo: $("ct") && $("ct").value.trim() !== "" ? +$("ct").value.replace(",", ".") : null, nota: $("nt").value.trim() } });
    F.fatti.unshift(`${A.codice}: ${q.replace(".", ",")} ${A.um}${$("lt") && $("lt").value ? " (" + $("lt").value + ")" : ""}`); sincronizza(); invCerca();
  };
}
/* ---------------- DDT ricevuto (1.25.0): dove, foto del DDT, controlli di chi riceve; lo registra il magazziniere ---------------- */
function ddtFlusso() { S.flusso = { tipo: "ddt", foto: [], luogo: "", magazzinoId: 0, cantiereId: 0, cantiere: "", ctrQta: "", ctrNat: "", note: "" }; ddtDove() }
async function ddtDove(q) {
  const F = S.flusso, st = S.stato, M = st.ddtMagazzini || [], prog = (st.squadre || []).filter(x => x.cantiereId);
  let L = []; if (q && q.length >= 2) try { L = (await api("app_cantieri", { q: "&q=" + encodeURIComponent(q) })).cantieri } catch (e) { }
  vista(`<div class="card">${indietro()}<h1>${esc(t("Dove è arrivata la merce?"))}</h1>
    <h3>${esc(t("In magazzino"))}</h3><div class="risposte">${M.map(m => `<button class="big chiaro" data-mg="${m[0]}">🏭 ${esc(m[1])}</button>`).join("")}</div>
    <h3>${esc(t("In cantiere"))}</h3><div class="risposte">${prog.map(x => `<button class="big chiaro" data-k="${x.cantiereId}" data-kn="${esc(x.cantiere || x.codice || "")}">🚧 ${esc(x.cantiere || x.codice || "")}</button>`).join("")}</div>
    <input id="kq" placeholder="${esc(t("cerca un altro cantiere"))}" value="${esc(q || "")}">${L.map(k => `<button class="big chiaro" data-k="${k.id}" data-kn="${esc(k.codice)}">${esc(k.codice)} · ${esc(k.descrizione)}</button>`).join("")}</div>`);
  legaIndietro(home);
  document.querySelectorAll("[data-mg]").forEach(b => b.onclick = () => { F.luogo = "magazzino"; F.magazzinoId = +b.dataset.mg; F.dove = b.textContent.trim(); ddtFoto() });
  document.querySelectorAll("[data-k]").forEach(b => b.onclick = () => { F.luogo = "cantiere"; F.cantiereId = +b.dataset.k; F.dove = "🚧 " + b.dataset.kn; ddtFoto() });
  const i = $("kq"); i.oninput = () => { clearTimeout(S.tKq); S.tKq = setTimeout(() => { ddtDove(i.value); const n = $("kq"); n.focus(); n.setSelectionRange(n.value.length, n.value.length) }, 450) };
}
function ddtFoto() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>${esc(t("Foto del DDT"))}</h1><p class="nota">${esc(t("Fotografa tutte le pagine del DDT, bene a fuoco e dritte (al massimo 8)."))}</p><div class="foto">${F.foto.map(f => `<img src="${URL.createObjectURL(f)}" alt="">`).join("")}</div>
    ${F.foto.length < 8 ? `<label class="big chiaro" style="color:#0f4c5c">📷 ${esc(t(F.foto.length ? "Un'altra pagina" : "Scatta la foto del DDT"))}<input type="file" id="ff" accept="image/*" capture="environment" style="display:none"></label>` : ""}
    ${F.foto.length ? `<button class="big" id="avanti">${esc(t("Avanti"))} ▶</button>` : ""}</div>`);
  legaIndietro(() => ddtDove());
  const ff = $("ff"); if (ff) ff.onchange = async () => { const f = ff.files[0]; if (f) { S.inCorso = true; F.foto.push(await riduci(f)); S.inCorso = false } ddtFoto() };
  const av = $("avanti"); if (av) av.onclick = ddtControlli;
}
function ddtControlli() {
  const F = S.flusso, sn = (k, d) => `<div class="risposte"><button class="big verde" data-c="${k}" data-v="ok" style="${F[k] === "ok" ? "outline:5px solid #f2b705" : ""}">${esc(t("Sì"))}</button><button class="big rosso" data-c="${k}" data-v="no" style="${F[k] === "no" ? "outline:5px solid #f2b705" : ""}">${esc(t("No"))}</button></div>`;
  vista(`<div class="card">${indietro()}<h1>${esc(t("Controllo della merce"))}</h1>
    <h3>${esc(t("Le quantità corrispondono al DDT?"))}</h3>${sn("ctrQta")}<h3>${esc(t("La merce è quella del DDT, integra e senza danni?"))}</h3>${sn("ctrNat")}
    <h3>${esc(t("Note"))}</h3><textarea id="nt" rows="3" placeholder="${esc(t("cosa manca o cosa non va"))}">${esc(F.note)}</textarea><button class="big" id="avanti">${esc(t("Avanti"))} ▶</button></div>`);
  legaIndietro(ddtFoto);
  document.querySelectorAll("[data-c]").forEach(b => b.onclick = () => { F.note = $("nt").value; F[b.dataset.c] = b.dataset.v; ddtControlli() });
  $("avanti").onclick = () => { F.note = $("nt").value.trim(); if (!F.ctrQta || !F.ctrNat) { alert(t("Rispondi alle due domande.")); return } if ((F.ctrQta === "no" || F.ctrNat === "no") && !F.note) { $("nt").focus(); $("nt").placeholder = t("Scrivi cosa non va"); return } ddtRiepilogo() };
}
function ddtRiepilogo() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>${esc(t("Controlla e invia"))}</h1><p><span class="nota">${esc(t("Dove"))}</span><br><b>${esc(F.dove)}</b></p><p><span class="nota">${esc(t("Foto"))}</span><br>${F.foto.length}</p>
    <p><span class="nota">${esc(t("Quantità giuste"))}</span><br><b class="${F.ctrQta === "ok" ? "ok" : "ko"}">${esc(t(F.ctrQta === "ok" ? "Sì" : "No"))}</b> · <span class="nota">${esc(t("Merce integra"))}</span> <b class="${F.ctrNat === "ok" ? "ok" : "ko"}">${esc(t(F.ctrNat === "ok" ? "Sì" : "No"))}</b></p>
    ${F.note ? `<p><span class="nota">${esc(t("Note"))}</span><br>${esc(F.note)}</p>` : ""}<button class="big verde" id="invia">${esc(t("Invia al magazzino"))}</button></div>`);
  legaIndietro(ddtControlli);
  $("invia").onclick = async () => {
    $("invia").disabled = true;
    const ev = await accoda({ tipo: "ddt", quando: new Date().toISOString(), dati: { luogoTipo: F.luogo, magazzinoId: F.magazzinoId, cantiereId: F.cantiereId, note: F.note, ctrQta: F.ctrQta, ctrNat: F.ctrNat }, foto: F.foto });
    vista(`<div class="card centro"><h2>${esc(t("Invio…"))}</h2><div class="giro"></div></div>`); await sincronizza();
    const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>${esc(t("DDT inviato"))}</h1><p>${esc(t("Il magazziniere lo controlla e lo registra."))}</p>` : e ? `<div class="fatto ko">✖</div><h1>${esc(t("Non inviato"))}</h1><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>${esc(t("Salvato sul telefono"))}</h1><p class="avv">${esc(t("Verrà inviato da solo appena c'è rete."))}</p>`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = home;
  };
}
/* ---------------- anomalia di un mezzo o di un'attrezzatura (1.15.0: scelti dall'anagrafica) ---------------- */
function anomaliaFlusso() { S.flusso = { tipo: "anomalia", foto: [], fermo: null, genere: "mezzo" }; anomaliaTarga() }
async function anomaliaTarga(q) {
  if (typeof q !== "string") q = "";
  const F = S.flusso, A = await anagrafiche(), mz = F.genere === "mezzo", L = mz ? A.mezzi : A.attrezzature, qq = (q || "").toLowerCase().replace(/\s+/g, "");
  const tg = mz ? [...new Set([...(S.stato.squadre || [])].flatMap(s => s.mezzi.map(m => m.targa)))] : [];
  const trova = x => x[1].toLowerCase().replace(/\s+/g, "").includes(qq) || (x[2] || "").toLowerCase().includes((q || "").toLowerCase());
  const R = qq.length >= 2 ? L.filter(trova).slice(0, 40) : [];
  vista(`<div class="card">${indietro()}<h1>Che cosa ha il problema?</h1>
    <div class="risposte" style="grid-template-columns:1fr 1fr"><button class="big ${mz ? "" : "chiaro"}" data-gen="mezzo">🚚 Mezzo</button><button class="big ${mz ? "chiaro" : ""}" data-gen="attrezzatura">🧰 Attrezzatura</button></div>
    ${tg.length ? `<h3>Mezzi della tua squadra</h3>${tg.map(t => `<button class="scelta" data-t="${esc(t)}"><b>🚚 ${esc(t)}</b></button>`).join("")}` : ""}
    <label>${mz ? "Cerca targa o codice" : "Cerca codice o descrizione"}</label><input id="tg" value="${esc(q || "")}" autocomplete="off" ${mz ? 'style="text-transform:uppercase"' : ""}>
    <div id="ris">${R.map(x => `<button class="scelta" data-id="${x[0]}"><b>${mz ? "🚚" : "🧰"} ${esc(x[1])}</b><span class="nota">${esc(x[2])}</span></button>`).join("") || (qq.length >= 2 ? `<p class="nota">${L.length ? "Nessun risultato." : "L'elenco non è ancora sul telefono: serve la rete."}</p>` : `<p class="nota">Scrivi almeno 2 lettere.</p>`)}</div></div>`);
  legaIndietro();
  document.querySelectorAll("[data-gen]").forEach(b => b.onclick = () => { F.genere = b.dataset.gen; anomaliaTarga() });
  document.querySelectorAll("[data-t]").forEach(b => b.onclick = () => { const x = A.mezzi.find(m => m[1].replace(/\s+/g, "") === b.dataset.t.replace(/\s+/g, "")); F.genere = "mezzo"; F.refId = x ? x[0] : 0; F.targa = b.dataset.t; anomaliaDescr() });
  document.querySelectorAll("[data-id]").forEach(b => b.onclick = () => { const x = L.find(m => m[0] === +b.dataset.id); F.refId = x[0]; F.targa = x[1] + (mz ? "" : " · " + x[2]); anomaliaDescr() });
  const i = $("tg"); i.oninput = () => { clearTimeout(S.tTg); S.tTg = setTimeout(() => { anomaliaTarga(i.value); const n = $("tg"); n.focus(); n.setSelectionRange(n.value.length, n.value.length) }, 300) };
}
function anomaliaDescr() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>Cosa non va?</h1><p>${F.genere === "attrezzatura" ? "Attrezzatura" : "Mezzo"} <b>${esc(F.targa)}</b></p><textarea id="ds" rows="5" placeholder="Descrivi il problema">${esc(F.descrizione || "")}</textarea>
    <h3>${F.genere === "attrezzatura" ? "L'attrezzatura si può usare?" : "Il mezzo si può usare?"}</h3><div class="risposte"><button class="big verde" data-f="0" style="${F.fermo === 0 ? "outline:5px solid #f2b705" : ""}">Sì, si può usare</button><button class="big rosso" data-f="1" style="${F.fermo === 1 ? "outline:5px solid #f2b705" : ""}">No, è fermo</button></div></div>`);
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
/* ---------------- 1.36.0: officina — ordini di lavoro della sede e interventi (ore, lavorazioni, ricambi, km, foto); senza rete restano in coda ---------------- */
async function offDati(forza) {
  if (!forza && S.off && S.off.t > Date.now() - 60000) return S.off.d;
  try { const d = await api("app_off_dati"); await kv("off", d); S.off = { d, t: Date.now() } } catch (e) { if (!(e instanceof ErrRete)) alert(e.message); const d = await kv("off"); S.off = { d, t: 0 } }
  return S.off.d;
}
const offNumApp = v => v == null || v === "" ? "" : String(Math.round(v * 10) / 10).replace(".", ",");
async function offVista() {
  const D = await offDati(); if (!D) { vista(`<div class="card">${indietro()}<h1>Officina</h1><p>Serve la rete per scaricare gli ordini la prima volta.</p></div>`); legaIndietro(); return }
  const inCoda = (S.coda || []).filter(x => x.tipo === "intervento");
  vista(`<div class="card">${indietro()}<h1>🔧 Officina</h1><p class="nota">Ordini di lavoro aperti della tua sede. Tocca un ordine per vederlo e registrare l'intervento.</p>
    ${inCoda.length ? `<p class="avv">${inCoda.length} interventi da inviare (partono da soli quando c'è rete)</p>` : ""}</div>
    ${D.odl.map(o => `<button class="big chiaro" data-odl="${o.id}" style="text-align:left"><b>${esc(o.mezzo)}</b> · ${esc(o.numero)}${o.fermo ? ` <span class="pill ko">fermo</span>` : ""}
      <small>${esc((o.oggetto || "").slice(0, 80))}</small><small>${o.fase === "pronto" ? "Pronto per il ritiro" : o.fase === "in_lavorazione" ? "In lavorazione" : "Aperto"}${o.ritiro ? " · ritiro " + esc(dataBreve(o.ritiro)) : ""}${o.oreBudget ? ` · ore ${offNumApp(o.oreFatte)} su ${offNumApp(o.oreBudget)}` : ""}</small></button>`).join("") || `<div class="card"><p>Nessun ordine aperto.</p></div>`}`, "off");
  legaIndietro(); document.querySelectorAll("[data-odl]").forEach(b => b.onclick = () => offOdl(+b.dataset.odl));
}
const dataBreve = s => { const [y, m, d] = String(s).split("-"); return `${d}/${m}` };
function offOdl(id) {
  const D = S.off.d, o = D.odl.find(x => x.id === id); if (!o) return offVista();
  const lav = l => D.lavorazioni.find(x => x.id === l) || { codice: "?", nome: "" };
  vista(`<div class="card">${indietro(offVista)}<h1>${esc(o.mezzo)}</h1><p class="nota">${esc(o.numero)} · ${esc(o.mezzoDesc || "")}</p>
    <p><b>Lavoro richiesto</b><br>${esc(o.oggetto)}</p>${o.anomalie.length ? `<p><b>Segnalazioni</b><br>${o.anomalie.map(a => (a.fermo ? "⛔ " : "") + esc(a.descrizione)).join("<br>")}</p>` : ""}
    ${o.budget.length ? `<p><b>Lavorazioni previste</b></p>${o.budget.map(b => `<p class="nota">${esc(lav(b.lavorazioneId).codice)} ${esc(lav(b.lavorazioneId).nome)}: ${b.budget ? `${offNumApp(b.consumo)} su ${offNumApp(b.budget)} ore` : `${offNumApp(b.consumo)} ore (non prevista)`}</p>`).join("")}` : ""}
    ${o.interventiFatti.length ? `<p><b>Interventi registrati</b><br>${o.interventiFatti.map(i => `${esc(i.numero)} · ${esc(dataBreve(i.data))} · ${offNumApp(i.ore)} ore`).join("<br>")}</p>` : ""}
    <button class="big verde" id="nuovoInt">➕ Registra intervento</button></div>`, "off");
  legaIndietro(offVista); $("nuovoInt").onclick = () => offInt(o);
}
function offInt(o) {
  const D = S.off.d, F = S.flusso = S.flusso && S.flusso.tipo === "intervento" && S.flusso.odlId === o.id ? S.flusso
    : { tipo: "intervento", odlId: o.id, data: oggiIso(), persone: [{ dipendenteId: D.io, ore: "" }], lavorazioni: o.budget.filter(b => b.budget).map(b => ({ lavorazioneId: b.lavorazioneId, ore: "" })), ricambi: [], km: "", oreMotore: "", note: "", foto: [] };
  if (!F.lavorazioni.length) F.lavorazioni.push({ lavorazioneId: 0, ore: "" });
  const ric = D.ricambi[o.magazzinoId] || [];
  const sel = (L, v, attr, i, testo) => `<select data-${attr}="${i}" style="width:100%"><option value="">— scegli —</option>${L.map(x => `<option value="${x.id}" ${x.id === v ? "selected" : ""}>${esc(testo(x))}</option>`).join("")}</select>`;
  const persone = [...D.colleghi]; if (!persone.some(x => x.id === D.io)) persone.unshift({ id: D.io, nome: "Io" });
  vista(`<div class="card">${indietro(() => offOdl(o.id))}<h1>Intervento</h1><p class="nota">${esc(o.mezzo)} · ${esc(o.numero)}</p>
    <label>Data<input type="date" id="oiD" value="${F.data}"></label>
    <h3>Chi ha lavorato e quante ore</h3>${F.persone.map((p, i) => `<div class="riga">${sel(persone, p.dipendenteId, "oip", i, x => x.nome)}<input data-oipo="${i}" inputmode="decimal" placeholder="ore" value="${esc(p.ore)}" style="width:80px"></div>`).join("")}
    <button class="btn chiaro" id="oiPA">+ Un altro meccanico</button>
    <h3>Lavorazioni</h3><p class="nota">${o.budget.length ? "Con le ore di ciascuna (l'ordine ha il budget)." : "Le ore, se le scrivi, devono fare il totale delle ore lavorate."}</p>
    ${F.lavorazioni.map((l, i) => `<div class="riga">${sel(D.lavorazioni, l.lavorazioneId, "oil", i, x => x.codice + " " + x.nome)}<input data-oilo="${i}" inputmode="decimal" placeholder="ore" value="${esc(l.ore)}" style="width:80px"></div>`).join("")}
    <button class="btn chiaro" id="oiLA">+ Un'altra lavorazione</button>
    <h3>Ricambi montati</h3><p class="nota">Dal magazzino dell'officina (è indicata la disponibilità).</p>
    ${F.ricambi.map((r, i) => `<div class="riga">${sel(ric, r.articoloId, "oir", i, x => x.nome + " · disp. " + offNumApp(x.giacenza) + " " + (x.um || ""))}<input data-oirq="${i}" inputmode="decimal" placeholder="q.tà" value="${esc(r.quantita)}" style="width:80px"></div>`).join("")}
    ${ric.length ? `<button class="btn chiaro" id="oiRA">+ Ricambio</button>` : `<p class="nota">Nessun ricambio disponibile nel magazzino dell'officina.</p>`}
    <h3>Mezzo</h3><div class="riga"><input id="oiK" inputmode="decimal" placeholder="km" value="${esc(F.km)}"><input id="oiO" inputmode="decimal" placeholder="ore motore" value="${esc(F.oreMotore)}"></div>
    <label>Note<textarea id="oiN" rows="2">${esc(F.note)}</textarea></label>
    <h3>Foto</h3><div class="foto">${F.foto.map(f => `<img src="${URL.createObjectURL(f)}" alt="">`).join("")}</div>
    ${F.foto.length < 8 ? `<label class="big chiaro" style="color:#0f4c5c">📷 Scatta una foto<input type="file" id="oiF" accept="image/*" capture="environment" style="display:none"></label>` : ""}
    <button class="big verde" id="oiInvia">✔ Registra l'intervento</button></div>`, "offint");
  const leggi = () => { F.data = $("oiD").value; F.km = $("oiK").value; F.oreMotore = $("oiO").value; F.note = $("oiN").value;
    document.querySelectorAll("[data-oip]").forEach(x => F.persone[+x.dataset.oip].dipendenteId = +x.value || 0); document.querySelectorAll("[data-oipo]").forEach(x => F.persone[+x.dataset.oipo].ore = x.value);
    document.querySelectorAll("[data-oil]").forEach(x => F.lavorazioni[+x.dataset.oil].lavorazioneId = +x.value || 0); document.querySelectorAll("[data-oilo]").forEach(x => F.lavorazioni[+x.dataset.oilo].ore = x.value);
    document.querySelectorAll("[data-oir]").forEach(x => F.ricambi[+x.dataset.oir].articoloId = +x.value || 0); document.querySelectorAll("[data-oirq]").forEach(x => F.ricambi[+x.dataset.oirq].quantita = x.value) };
  legaIndietro(() => { leggi(); offOdl(o.id) });
  $("oiPA").onclick = () => { leggi(); F.persone.push({ dipendenteId: 0, ore: "" }); offInt(o) };
  $("oiLA").onclick = () => { leggi(); F.lavorazioni.push({ lavorazioneId: 0, ore: "" }); offInt(o) };
  if ($("oiRA")) $("oiRA").onclick = () => { leggi(); F.ricambi.push({ articoloId: 0, quantita: "" }); offInt(o) };
  if ($("oiF")) $("oiF").onchange = async e => { leggi(); const f = e.target.files[0]; if (f) { S.inCorso = true; F.foto.push(await riduci(f)); S.inCorso = false } offInt(o) };
  $("oiInvia").onclick = async () => {
    leggi(); const P = F.persone.filter(p => p.dipendenteId), Lv = F.lavorazioni.filter(l => l.lavorazioneId), R = F.ricambi.filter(r => r.articoloId);
    if (!P.length || P.some(p => !(parseFloat(String(p.ore).replace(",", ".")) > 0))) return alert(t("Indica chi ha lavorato e le ore di ciascuno."));
    if (!Lv.length) return alert(t("Indica almeno una lavorazione."));
    if (R.some(r => !(parseFloat(String(r.quantita).replace(",", ".")) > 0))) return alert(t("Indica la quantità di ogni ricambio."));
    for (const r of R) { const a = ric.find(x => x.id === r.articoloId); if (a && parseFloat(String(r.quantita).replace(",", ".")) > a.giacenza + 0.0005) return alert(t("Ricambio non disponibile in questa quantità: ") + a.nome) }
    if (!(await conferma(t("Registrare l'intervento? Le ore vanno in rilevazione e i ricambi escono dal magazzino.")))) return;
    const ev = await accoda({ tipo: "intervento", quando: new Date().toISOString(), dati: { odlId: o.id, data: F.data, persone: P, lavorazioni: Lv, ricambi: R.map(r => ({ articoloId: r.articoloId, quantita: r.quantita })), km: F.km, oreMotore: F.oreMotore, note: F.note } });
    for (const f of F.foto) { const id = uuid(); await kv("foto:" + id, { blob: f, quando: new Date().toISOString() }); await accoda({ tipo: "foto", quando: new Date().toISOString(), dati: { contesto: "altre", prestazione: ev.uuid, fotoKey: "foto:" + id } }) }
    S.flusso = null; await sincronizza(); const e = S.esiti[ev.uuid];
    if (e && e.ok) { alert(t("Intervento registrato: ") + (e.numero || "")); await offDati(true) } else if (e && !e.ok) alert(e.errore); else alert(t("Senza rete: l'intervento parte da solo appena c'è rete."));
    offVista();
  };
}
/* ---------- 1.37.0: consegna e ritiro del mezzo all'officina esterna (autista) ---------- */
async function ocVista() {
  const D = await offDati(true); if (!D) { vista(`<div class="card">${indietro()}<h1>${esc(t("Consegna e ritiro in officina"))}</h1><p>${esc(t("Serve la rete per scaricare i mezzi la prima volta."))}</p></div>`); legaIndietro(); return }
  const L = D.consegne || [], inCoda = (S.coda || []).filter(x => x.tipo === "offpass");
  vista(`<div class="card">${indietro()}<h1>🚚 ${esc(t("Consegna e ritiro in officina"))}</h1><p class="nota">${esc(t("Mezzi della tua sede da portare a un'officina esterna o da ritirare. Foto, dotazioni, km e firma: il documento si registra anche senza rete."))}</p>
    ${inCoda.length ? `<p class="avv">${inCoda.length} ${esc(t("documenti da inviare (partono da soli quando c'è rete)"))}</p>` : ""}</div>
    ${L.map(o => `<button class="big chiaro" data-oc="${o.odlId}" style="text-align:left"><b>${o.azione === "consegna" ? "➡️ " + esc(t("Da consegnare")) : "⬅️ " + esc(t("Da ritirare"))}: ${esc(o.mezzo)}</b>
      <small>${esc(o.officina)}${o.indirizzo ? " · " + esc(o.indirizzo) : ""}</small><small>${esc((o.oggetto || "").slice(0, 70))}${o.ritiro ? " · " + esc(t("ritiro previsto")) + " " + esc(dataBreve(o.ritiro)) : ""}</small></button>`).join("") || `<div class="card"><p>${esc(t("Nessun mezzo da consegnare o ritirare."))}</p></div>`}`, "oc");
  legaIndietro(); document.querySelectorAll("[data-oc]").forEach(b => b.onclick = () => ocForm(L.find(x => x.odlId === +b.dataset.oc)));
}
function ocForm(o) {
  const D = S.off.d, C = D.controlli || [], F = S.flusso = S.flusso && S.flusso.tipo === "offpass" && S.flusso.odlId === o.odlId ? S.flusso
    : { tipo: "offpass", odlId: o.odlId, km: o.kmRecord != null ? String(Math.round(o.kmRecord)) : "", ore: o.oreRecord != null ? String(o.oreRecord).replace(".", ",") : "", carburante: "", personaOfficina: "", note: "", dot: {}, foto: {}, firma: null, pos: null };
  const FT = C.filter(c => c.tipo === "foto"), DT = C.filter(c => c.tipo === "dotazione");
  vista(`<div class="card">${indietro(ocVista)}<h1>${o.azione === "consegna" ? esc(t("Consegna all'officina")) : esc(t("Ritiro dall'officina"))}</h1><p class="nota"><b>${esc(o.mezzo)}</b> · ${esc(o.mezzoDesc || "")}<br>${esc(o.officina)} · ${esc(o.numero)}</p>
    <h3>${esc(t("Foto"))}</h3><p class="nota">${esc(t("Quelle con * sono obbligatorie."))}</p>
    ${FT.concat([{ id: 0, nome: t("Altre foto") }]).map(c => `<div class="riga" style="align-items:center"><span style="flex:1">${esc(c.nome)}${c.obbligatorio ? " *" : ""} ${(F.foto[c.id] || []).length ? `<b class="ok">✓ ${(F.foto[c.id] || []).length}</b>` : ""}</span>
      <label class="btn chiaro piccolo">📷<input type="file" data-ocf="${c.id}" accept="image/*" capture="environment" style="display:none"></label></div>`).join("")}
    <h3>${esc(t("Dotazioni a bordo"))}</h3>${DT.map(c => `<div class="riga" style="align-items:center"><span style="flex:1">${esc(c.nome)}</span><button class="btn ${F.dot[c.id] === 1 ? "verde" : "chiaro"} piccolo" data-ocd="${c.id}" data-v="1">${esc(t("Sì"))}</button><button class="btn ${F.dot[c.id] === 0 ? "rosso" : "chiaro"} piccolo" data-ocd="${c.id}" data-v="0">${esc(t("No"))}</button></div>`).join("")}
    <h3>${esc(t("Mezzo"))}</h3><p class="nota">${esc(t("Km e ore proposti dal localizzatore: correggili se il quadro dice altro (e fai la foto del quadro)."))}</p>
    <div class="riga"><input id="ocK" inputmode="decimal" placeholder="km" value="${esc(F.km)}"><input id="ocO" inputmode="decimal" placeholder="${esc(t("ore motore"))}" value="${esc(F.ore)}"></div>
    <label>${esc(t("Carburante (%)"))}<input id="ocC" inputmode="numeric" placeholder="0–100" value="${esc(F.carburante)}"></label>
    <label>${esc(t("Persona dell'officina"))}<input id="ocP" value="${esc(F.personaOfficina)}"></label>
    <label>${esc(t("Note"))}<textarea id="ocN" rows="2">${esc(F.note)}</textarea></label>
    <h3>${esc(t("La tua firma"))}</h3><canvas id="ocFi" class="vsfirma"></canvas><button class="btn chiaro piccolo" id="ocFx">${esc(t("Cancella"))}</button>
    <button class="big verde" id="ocInvia">✔ ${esc(t("Registra"))}</button></div>`, "ocf");
  const leggi = () => { F.km = $("ocK").value; F.ore = $("ocO").value; F.carburante = $("ocC").value; F.personaOfficina = $("ocP").value; F.note = $("ocN").value };
  legaIndietro(() => { leggi(); ocVista() });
  const c = $("ocFi"); vsPadApp(c, () => c.toBlob(b => { F.firma = b }, "image/png"));
  if (F.firma) { const im = new Image(); im.onload = () => c.getContext("2d").drawImage(im, 0, 0, c.width, c.height); im.src = URL.createObjectURL(F.firma); c.dataset.firmato = "1" }
  $("ocFx").onclick = () => { c.getContext("2d").clearRect(0, 0, c.width, c.height); delete c.dataset.firmato; F.firma = null };
  document.querySelectorAll("[data-ocd]").forEach(b => b.onclick = () => { leggi(); F.dot[b.dataset.ocd] = +b.dataset.v; ocForm(o) });
  document.querySelectorAll("[data-ocf]").forEach(i => i.onchange = async e => { leggi(); const f = e.target.files[0]; if (f) { S.inCorso = true; (F.foto[i.dataset.ocf] = F.foto[i.dataset.ocf] || []).push(await riduci(f)); S.inCorso = false } ocForm(o) });
  if (!F.pos && navigator.geolocation) navigator.geolocation.getCurrentPosition(p => { F.pos = { lat: p.coords.latitude, lon: p.coords.longitude, precisione: Math.round(p.coords.accuracy) } }, () => {}, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
  $("ocInvia").onclick = async () => {
    leggi();
    const manca = FT.filter(x => x.obbligatorio && !(F.foto[x.id] || []).length); if (manca.length) return alert(t("Mancano le foto: ") + manca.map(x => x.nome).join(", "));
    const md = DT.filter(x => F.dot[x.id] === undefined); if (md.length) return alert(t("Indica le dotazioni: ") + md.map(x => x.nome).join(", "));
    if (!F.firma) return alert(t("Manca la tua firma."));
    if (!(await conferma(o.azione === "consegna" ? t("Registrare la consegna del mezzo all'officina?") : t("Registrare il ritiro del mezzo dall'officina?")))) return;
    const n = new Date(), foto = [], voci = []; for (const [k, L] of Object.entries(F.foto)) for (const f of L) { foto.push(f); voci.push(+k) }
    const dati = { odlId: o.odlId, tipo: o.azione, data: `${n.getFullYear()}-${String(n.getMonth() + 1).padStart(2, "0")}-${String(n.getDate()).padStart(2, "0")}`, ora: `${String(n.getHours()).padStart(2, "0")}:${String(n.getMinutes()).padStart(2, "0")}`,
      km: F.km, ore: F.ore, carburante: F.carburante, personaOfficina: F.personaOfficina, note: F.note, dotazioni: F.dot, fotoVoci: voci, ...(F.pos ? { lat: F.pos.lat, lon: F.pos.lon, precisione: F.pos.precisione } : {}) };
    const ev = await accoda({ tipo: "offpass", quando: n.toISOString(), dati, foto, firma: F.firma });
    S.flusso = null; await sincronizza(); const e = S.esiti[ev.uuid];
    if (e && e.ok) alert(t("Registrato: ") + (e.numero || "")); else if (e && !e.ok) alert(e.errore); else alert(t("Senza rete: il documento parte da solo appena c'è rete."));
    await offDati(true).catch(() => {}); ocVista();
  };
}
/* foto ridotte (lato lungo 1600 px) per inviarle anche con poca rete */
/* ---------------- visore delle foto: tocca una foto per vederla a schermo intero; due dita o doppio tocco per ingrandire ---------------- */
document.addEventListener("click", e => { const im = e.target.closest(".foto img"); if (!im || e.target.closest("button")) return; const L = [...document.querySelectorAll("#app .foto img, .foto img")].filter((x, i, a) => a.indexOf(x) === i); visore(L.map(x => x.src), L.indexOf(im)) });
function visore(U, i) {
  let v = document.getElementById("visore"); if (v) v.remove();
  v = document.createElement("div"); v.id = "visore"; v.className = "no-tr";
  v.innerHTML = `<img alt=""><button class="vx" aria-label="chiudi">✕</button>${U.length > 1 ? `<button class="vp" aria-label="precedente">‹</button><button class="vn" aria-label="successiva">›</button><div class="vc"></div>` : ""}`;
  document.body.appendChild(v); const img = v.querySelector("img"); let z = { s: 1, x: 0, y: 0 }, P = new Map(), g = null, tap = 0;
  const applica = () => { img.style.transform = `translate(${z.x}px,${z.y}px) scale(${z.s})` };
  const mostra = k => { i = (k + U.length) % U.length; img.src = U[i]; z = { s: 1, x: 0, y: 0 }; applica(); const c = v.querySelector(".vc"); if (c) c.textContent = `${i + 1} / ${U.length}` };
  const chiudi = () => { v.remove(); document.removeEventListener("keydown", tasti) };
  const tasti = e => { if (e.key === "Escape") chiudi(); if (e.key === "ArrowLeft") mostra(i - 1); if (e.key === "ArrowRight") mostra(i + 1) };
  document.addEventListener("keydown", tasti);
  v.querySelector(".vx").onclick = chiudi; if (U.length > 1) { v.querySelector(".vp").onclick = () => mostra(i - 1); v.querySelector(".vn").onclick = () => mostra(i + 1) }
  // zoom attorno a un punto dello schermo (px,py) portando la scala a s
  const zoomA = (s, px, py) => { const r = img.getBoundingClientRect(), b = img.offsetLeft, c = img.offsetTop; s = Math.max(1, Math.min(6, s));
    const ix = (px - r.left) / z.s, iy = (py - r.top) / z.s; z.x = px - b - ix * s; z.y = py - c - iy * s; z.s = s; if (s === 1) { z.x = 0; z.y = 0 } applica() };
  img.addEventListener("pointerdown", e => { img.setPointerCapture(e.pointerId); P.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (P.size === 2) { const [a, b] = [...P.values()]; g = { d: Math.hypot(a.x - b.x, a.y - b.y), s: z.s } } else g = { px: e.clientX, py: e.clientY, x: z.x, y: z.y, t: Date.now(), mosso: false } });
  img.addEventListener("pointermove", e => { if (!P.has(e.pointerId)) return; P.set(e.pointerId, { x: e.clientX, y: e.clientY });
    if (P.size === 2 && g && g.d) { const [a, b] = [...P.values()]; zoomA(g.s * Math.hypot(a.x - b.x, a.y - b.y) / g.d, (a.x + b.x) / 2, (a.y + b.y) / 2) }
    else if (P.size === 1 && g && !g.d) { const dx = e.clientX - g.px, dy = e.clientY - g.py; if (Math.abs(dx) + Math.abs(dy) > 8) g.mosso = true; if (z.s > 1) { z.x = g.x + dx; z.y = g.y + dy; applica() } } });
  const fine = e => { if (!P.has(e.pointerId)) return; P.delete(e.pointerId);
    if (P.size === 0 && g && !g.d) { const dx = e.clientX - g.px;
      if (z.s === 1 && g.mosso && Math.abs(dx) > 60 && U.length > 1) mostra(i + (dx < 0 ? 1 : -1));   // scorri per cambiare foto
      else if (!g.mosso) { const ora = Date.now(); if (ora - tap < 320) { zoomA(z.s > 1 ? 1 : 2.5, e.clientX, e.clientY); tap = 0 } else tap = ora } }
    if (P.size < 2 && g && g.d) g = null };
  img.addEventListener("pointerup", fine); img.addEventListener("pointercancel", fine);
  v.addEventListener("click", e => { if (e.target === v) chiudi() });
  mostra(i);
}
function riduci(f) {
  return new Promise(ok => {
    const u = URL.createObjectURL(f), im = new Image();
    im.onload = () => { const r = Math.min(1, 1600 / Math.max(im.width, im.height)), c = document.createElement("canvas"); c.width = Math.round(im.width * r); c.height = Math.round(im.height * r); c.getContext("2d").drawImage(im, 0, 0, c.width, c.height); URL.revokeObjectURL(u); c.toBlob(b => ok(b || f), "image/jpeg", 0.8) };
    im.onerror = () => ok(f); im.src = u;
  });
}
function anomaliaRiepilogo() {
  const F = S.flusso;
  vista(`<div class="card">${indietro()}<h1>Controlla e invia</h1><p><span class="nota">${F.genere === "attrezzatura" ? "Attrezzatura" : "Mezzo"}</span><br><b>${esc(F.targa)}</b></p><p><span class="nota">Problema</span><br>${esc(F.descrizione)}</p>
    <p><span class="nota">Si può usare?</span><br><b class="${F.fermo ? "ko" : "ok"}">${F.fermo ? "No, è fermo" : "Sì"}</b></p><p><span class="nota">Foto</span><br>${F.foto.length || "nessuna"}</p><button class="big verde" id="invia">Invia la segnalazione</button></div>`);
  legaIndietro(anomaliaFoto);
  $("invia").onclick = async () => {
    $("invia").disabled = true; const s0 = (S.stato.squadre || [])[0];
    const ev = await accoda({ tipo: "anomalia", quando: new Date().toISOString(), dati: { targa: F.genere === "mezzo" ? F.targa : "", [F.genere === "mezzo" ? "mezzoId" : "attrezzaturaId"]: F.refId ? String(F.refId) : "", descrizione: F.descrizione, fermo: F.fermo ? "1" : "", cantiereId: s0 ? String(s0.cantiereId) : "" }, foto: F.foto });
    vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`); await sincronizza();
    const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>Segnalazione inviata</h1><p>Grazie!</p>` : e ? `<div class="fatto ko">✖</div><h1>Non inviata</h1><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>Salvata sul telefono</h1><p class="avv">Verrà inviata da sola appena c'è rete.</p>`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = home;
  };
}

/* ---------------- accessori di sollevamento: controllo con QR o codice, checklist con le misure, foto (1.15.0) ---------------- */
const SOL_ES = { idoneo: "Idoneo", sotto_controllo: "Idoneo da tenere sotto controllo", non_idoneo: "Non idoneo (fuori servizio)" }, SOL_CL = { idoneo: "ok", sotto_controllo: "avv", non_idoneo: "ko" };
async function solDati(forza) {
  let D = await kv("sol");
  if (S.online && (forza || !D || Date.now() - (D.preso || 0) > 30 * 60000)) try { D = await api("app_sol", { tempo: 60000 }); D.preso = Date.now(); await kv("sol", D) } catch (x) { if (!D) throw x }
  return D;
}
const solData = iso => iso ? iso.slice(8, 10) + "/" + iso.slice(5, 7) + "/" + iso.slice(0, 4) : "";
async function solVista(q) {
  if (typeof q !== "string") q = "";
  let D; try { vista(`<div class="card centro"><div class="giro"></div></div>`); D = await solDati() } catch (e) { vista(`<div class="card">${indietro()}<p class="ko">${esc(e.message)}</p></div>`); legaIndietro(); return }
  const oggi = new Date().toISOString().slice(0, 10), qq = q.toLowerCase().replace(/\s+/g, "");
  const L = qq.length >= 2 ? D.accessori.filter(a => (a.codice + a.matricola + a.descrizione + (a.mezzo || "")).toLowerCase().replace(/\s+/g, "").includes(qq)).slice(0, 40)
    : D.accessori.filter(a => a.stato === "in_servizio" && (!a.prossimo || a.prossimo <= new Date(Date.now() + 15 * 864e5).toISOString().slice(0, 10))).sort((a, b) => (a.prossimo || "").localeCompare(b.prossimo || "")).slice(0, 40);
  vista(`<div class="card">${indietro()}<h1>Accessori di sollevamento</h1><p class="nota">Colore del trimestre: <b>${esc(D.colore || "")}</b></p>
    <label class="big" style="color:#fff">📷 Leggi il QR della targhetta<input type="file" id="qrf" accept="image/*" capture="environment" style="display:none"></label>
    <label>Oppure scrivi il codice (es. AS-0012) o la matricola</label><input id="solq" value="${esc(q)}" autocomplete="off" style="text-transform:uppercase">
    <h3>${qq.length >= 2 ? "Risultati" : "Da controllare (scaduti o entro 15 giorni)"}</h3>
    ${L.map(a => `<button class="scelta" data-acc="${a.id}"><b>${esc(a.codice)}</b> ${a.stato === "fuori_servizio" ? '<span class="pill ko">fuori servizio</span>' : a.prossimo && a.prossimo < oggi ? '<span class="pill ko">scaduto</span>' : !a.ultimo ? '<span class="pill avv">mai controllato</span>' : ""}<span class="nota">${esc(a.descrizione)}${a.mezzo ? " · 🚚 " + esc(a.mezzo) : ""}${a.prossimo ? " · entro il " + solData(a.prossimo) : ""}</span></button>`).join("") || `<p class="nota">Nessuno.</p>`}</div>`);
  legaIndietro();
  document.querySelectorAll("[data-acc]").forEach(b => b.onclick = () => solScheda(+b.dataset.acc));
  const i = $("solq"); i.oninput = () => { clearTimeout(S.tSol); S.tSol = setTimeout(() => { solVista(i.value); const n = $("solq"); n.focus(); n.setSelectionRange(n.value.length, n.value.length) }, 300) };
  $("qrf").onchange = async () => { const f = $("qrf").files[0]; if (!f) return; vista(`<div class="card centro"><h2>Leggo il QR…</h2><div class="giro"></div></div>`);
    const c = await solQr(f); const a = c && D.accessori.find(x => x.codice.toUpperCase() === c.toUpperCase());
    if (a) return solScheda(a.id); alert(c ? `Codice letto: ${c}. Non è tra gli accessori in uso.` : "QR non letto: avvicinati, con più luce, oppure scrivi il codice."); solVista(c || "") };
}
function solQrLib() { return new Promise(ok => { if (window.jsQR) return ok(true); const s = document.createElement("script"); s.src = "jsqr.js"; s.onload = () => ok(true); s.onerror = () => ok(false); document.head.appendChild(s) }) }
/* QR da una foto: si prova a più dimensioni (le foto del telefono sono grandi, il QR piccolo) */
async function solQr(f) {
  if (!(await solQrLib())) return null;
  const im = await new Promise(ok => { const u = URL.createObjectURL(f), x = new Image(); x.onload = () => ok(x); x.onerror = () => ok(null); x.src = u }); if (!im) return null;
  for (const lato of [1200, 1800, 800, 2600]) {
    const r = Math.min(1, lato / Math.max(im.width, im.height)), c = document.createElement("canvas"); c.width = Math.round(im.width * r); c.height = Math.round(im.height * r);
    const g = c.getContext("2d"); g.drawImage(im, 0, 0, c.width, c.height); const d = g.getImageData(0, 0, c.width, c.height);
    const q = window.jsQR(d.data, c.width, c.height, { inversionAttempts: "attemptBoth" });
    if (q && q.data) { const m = q.data.match(/AS-\d+/i); return (m ? m[0] : q.data).trim().toUpperCase() }
  }
  return null;
}
async function solScheda(id) {
  const D = await solDati(), a = D.accessori.find(x => x.id === id); if (!a) return solVista();
  vista(`<div class="card">${indietro()}<h1>${esc(a.codice)}</h1><p><b>${esc(a.descrizione)}</b>${a.matricola ? `<br><span class="nota">matricola ${esc(a.matricola)}</span>` : ""}</p>
    <p>${[a.magazzino, a.mezzo ? "🚚 " + a.mezzo : ""].filter(Boolean).map(esc).join(" · ")}</p>
    <p>Ultimo controllo: ${a.ultimo ? `<b>${solData(a.ultimo)}</b> <span class="pill ${SOL_CL[a.ultimoEsito] || ""}">${esc(SOL_ES[a.ultimoEsito] || "")}</span>` : "<b>mai</b>"}${a.prossimo ? `<br>Prossimo entro il <b>${solData(a.prossimo)}</b>` : ""}</p>
    ${a.stato === "fuori_servizio" ? `<p class="ko"><b>⛔ Fuori servizio: non usarlo.</b></p>` : ""}
    <button class="big verde" id="ctrl">Inizia il controllo ▶</button></div>`);
  legaIndietro(() => solVista());
  $("ctrl").onclick = () => { const t = D.tipi.find(x => x.id === a.tipoId); if (!t) { alert("Tipo di accessorio non attivo: chiedi all'ufficio."); return } S.flusso = { tipo: "solcontrollo", acc: a, t, risp: {}, foto: [], esito: null, note: "" }; solChecklist() };
}
function solValuta(dom, acc, risp) {
  const ord = { idoneo: 0, sotto_controllo: 1, non_idoneo: 2 }, V = {}; let es = "idoneo", manca = 0; const R = [];
  dom.forEach((d, i) => { if (d.g === "mis") { const v = String(risp[i] ?? "").replace(",", "."); V[d.k || "m" + i] = v !== "" && !isNaN(+v) ? +v : null } });
  dom.forEach((d, i) => { let e = "idoneo", info = "";
    if (d.g !== "mis") { const v = risp[i]; if (v !== "si" && v !== "no") manca++; if (v === "si") e = d.e === "sc" ? "sotto_controllo" : "non_idoneo" }
    else { const x = V[d.k || "m" + i]; if (x != null && d.rif) { const val = d.con && V[d.con] != null ? (x + V[d.con]) / 2 : x, nom = acc[d.rif];
      if (nom) { const p = Math.round(val / nom * 1000) / 10; info = p.toLocaleString("it-IT") + "% del nominale"; if ((d.min != null && p < d.min) || (d.max != null && p > d.max)) e = "non_idoneo" } } }
    if (ord[e] > ord[es]) es = e; R.push({ e, info }) });
  return { es, R, manca };
}
function solChecklist() {
  const F = S.flusso, dom = F.t.domande, v = solValuta(dom, F.acc, F.risp);
  vista(`<div class="card">${indietro()}<h1>${esc(F.acc.codice)} · controllo</h1><p class="nota">${esc(F.t.nome)}. «Sì» = c'è il difetto.</p>
    ${dom.map((d, i) => `<div style="border-bottom:1px solid #e3e8ec;padding:10px 0"><p style="margin:0 0 6px"><b>${esc(d.t)}</b></p>${d.g === "mis"
      ? `<input type="number" inputmode="decimal" step="0.01" data-m="${i}" value="${esc(F.risp[i] ?? "")}" placeholder="mm" style="max-width:160px"> mm ${v.R[i].info ? `<span class="pill ${v.R[i].e === "idoneo" ? "ok" : "ko"}">${esc(v.R[i].info)}</span>` : ""}`
      : `<div class="risposte" style="grid-template-columns:1fr 1fr;margin:0"><button class="big ${F.risp[i] === "si" ? "rosso" : "chiaro"}" data-r="${i}" data-v="si" style="min-height:56px;font-size:20px">Sì</button><button class="big ${F.risp[i] === "no" ? "verde" : "chiaro"}" data-r="${i}" data-v="no" style="min-height:56px;font-size:20px">No</button></div>`}</div>`).join("")}
    <button class="btn chiaro piccolo" id="tuttino" style="margin-top:10px">Nessun difetto: tutti «No»</button>
    <p>Esito dai criteri: <span class="pill ${SOL_CL[v.es]}">${esc(SOL_ES[v.es])}</span>${v.manca ? ` <span class="nota">(${v.manca} domande senza risposta)</span>` : ""}</p>
    <button class="big" id="avanti">Avanti ▶</button></div>`);
  legaIndietro(() => solScheda(F.acc.id));
  document.querySelectorAll("[data-r]").forEach(b => b.onclick = () => { F.risp[+b.dataset.r] = b.dataset.v; const y = scrollY; solChecklist(); scrollTo(0, y) });
  document.querySelectorAll("[data-m]").forEach(x => x.onchange = () => { F.risp[+x.dataset.m] = x.value; const y = scrollY; solChecklist(); scrollTo(0, y) });
  $("tuttino").onclick = () => { dom.forEach((d, i) => { if (d.g !== "mis") F.risp[i] = "no" }); const y = scrollY; solChecklist(); scrollTo(0, y) };
  $("avanti").onclick = () => { document.querySelectorAll("[data-m]").forEach(x => F.risp[+x.dataset.m] = x.value); const w = solValuta(dom, F.acc, F.risp); if (w.manca) { alert("Rispondi a tutte le domande."); return } F.calc = w.es; if (!F.esito || ({ idoneo: 0, sotto_controllo: 1, non_idoneo: 2 })[F.esito] < ({ idoneo: 0, sotto_controllo: 1, non_idoneo: 2 })[w.es]) F.esito = w.es; solEsitoVista() };
}
function solEsitoVista() {
  const F = S.flusso, ord = { idoneo: 0, sotto_controllo: 1, non_idoneo: 2 };
  vista(`<div class="card">${indietro()}<h1>Esito</h1>${Object.entries(SOL_ES).map(([k, v]) => `<button class="scelta ${F.esito === k ? "sel" : ""}" data-e="${k}" ${ord[k] < ord[F.calc] ? "disabled style='opacity:.4'" : ""}><b>${esc(v)}</b></button>`).join("")}
    <label>Note ${F.esito !== "idoneo" ? "(obbligatorie: difetti e cosa fare)" : "(facoltative)"}</label><textarea id="nt" rows="3">${esc(F.note)}</textarea>
    <h3>Foto</h3><div class="foto">${F.foto.map(f => `<img src="${URL.createObjectURL(f)}" alt="">`).join("")}</div>
    ${F.foto.length < 8 ? `<label class="big chiaro" style="color:#0f4c5c">📷 Scatta una foto<input type="file" id="ff" accept="image/*" capture="environment" style="display:none"></label>` : ""}
    <button class="big verde" id="invia">Registra il controllo</button></div>`);
  legaIndietro(solChecklist);
  document.querySelectorAll("[data-e]").forEach(b => b.onclick = () => { F.note = $("nt").value; F.esito = b.dataset.e; solEsitoVista() });
  const ff = $("ff"); if (ff) ff.onchange = async () => { F.note = $("nt").value; const f = ff.files[0]; if (f) { S.inCorso = true; F.foto.push(await riduci(f)); S.inCorso = false } solEsitoVista() };
  $("invia").onclick = async () => {
    F.note = $("nt").value.trim(); if (F.esito !== "idoneo" && !F.note) { alert("Scrivi nelle note i difetti trovati e cosa fare."); $("nt").focus(); return }
    $("invia").disabled = true; const s0 = (S.stato.squadre || [])[0];
    const ev = await accoda({ tipo: "solcontrollo", quando: new Date().toISOString(), dati: { accessorioId: F.acc.id, data: new Date().toLocaleDateString("sv-SE"), tipo: F.acc.ultimo ? "periodico" : "messa_servizio", risposte: F.risp, esito: F.esito, note: F.note, luogo: F.acc.magazzino || (s0 ? s0.cantiere : ""), mezzoId: F.acc.mezzoId || 0 }, foto: F.foto });
    vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`); await sincronizza();
    const e = S.esiti[ev.uuid];
    if (e && e.ok) { const D = await kv("sol"); if (D) { const a = D.accessori.find(x => x.id === F.acc.id); if (a) { a.ultimo = ev.dati.data; a.ultimoEsito = e.esito; a.stato = e.esito === "non_idoneo" ? "fuori_servizio" : "in_servizio"; a.prossimo = null } await kv("sol", D) } }
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ${e.esito === "idoneo" ? "ok" : e.esito === "non_idoneo" ? "ko" : "avv"}">${e.esito === "non_idoneo" ? "⛔" : "✔"}</div><h1>Controllo registrato</h1><p><b>${esc(SOL_ES[e.esito])}</b></p>${e.esito === "non_idoneo" ? `<p class="ko"><b>Metti subito l'accessorio fuori servizio: separalo e segnalo.</b></p>` : ""}`
      : e ? `<div class="fatto ko">✖</div><h1>Non registrato</h1><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>Salvato sul telefono</h1><p class="avv">Verrà inviato da solo appena c'è rete.</p>${F.esito === "non_idoneo" ? `<p class="ko"><b>Metti subito l'accessorio fuori servizio.</b></p>` : ""}`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = () => solVista();
  };
}


/* ---------------- visite di sicurezza in cantiere (1.16.0): squadre del giorno, checklist del cantiere e dei mezzi, foto per voce, firme ----------------
   La visita in corso resta sul telefono (anche se l'app si chiude) finché non si invia; senza rete va in coda e parte da sola. */
const VS_C = { nv: "#8a96a3", c: "#1d6b3f", cs: "#9a6a00", nc: "#b3261e", sospesa: "#b3261e" };
async function vsDati(data, forza) {
  const k = "vs:" + data; let D = await kv(k);
  if (S.online && (forza || !D || Date.now() - (D.preso || 0) > 10 * 60000)) try { D = await api("app_vs", { q: "&data=" + data, tempo: 60000 }); D.preso = Date.now(); await kv(k, D) } catch (x) { if (!D) throw x }
  return D;
}
/* 1.23.0: più visite in corso sul telefono, una per chiave «vsBozza:<id>» (la vecchia bozza unica «vsBozza» diventa una di queste) */
const vsBozzaSalva = () => S.vsF ? kv("vsBozza:" + S.vsF.bid, S.vsF) : null;
async function vsBozze() {
  const vecchia = await kv("vsBozza"); if (vecchia) { vecchia.bid = vecchia.bid || uuid(); await kv("vsBozza:" + vecchia.bid, vecchia); await DB.del("kv", "vsBozza") }
  const L = []; for (const k of (await DB.chiavi("kv")).filter(k => String(k).startsWith("vsBozza:"))) { const B = await kv(k); if (B) L.push(B) }
  return L.sort((a, b) => String(b.aggiornata || "").localeCompare(String(a.aggiornata || "")));
}
async function visiteVista(data) {
  data = data || oggiIso(); const BB = await vsBozze();
  let D; try { vista(`<div class="card centro"><div class="giro"></div></div>`); D = await vsDati(data) } catch (e) { vista(`<div class="card">${indietro()}<p class="ko">${esc(e.message)}</p></div>`); legaIndietro(); return }
  const g = n => { const d = new Date(data + "T12:00:00"); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10) }, inCoda = (S.coda || []).filter(x => x.tipo === "visita");
  vista(`<div class="card">${indietro()}<h1>🦺 Visite in cantiere</h1>
    ${BB.length ? `<h3>Visite in corso sul telefono</h3>${BB.map(B => `<div style="display:flex;gap:6px;align-items:stretch"><button class="big" data-vsrip="${B.bid}" style="background:#9a5b00;flex:1 1 auto">▶ ${esc(B.titolo)}<small>${esc(solData(B.data))} ${esc(B.ora || "")}${B.aggiornata ? " · modificata " + esc(new Date(B.aggiornata).toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" })) : ""}</small></button><button class="btn chiaro" data-vsdel="${B.bid}" title="Elimina dal telefono">✕</button></div>`).join("")}` : ""}
    ${inCoda.length ? `<p class="avv"><b>${inCoda.length} visite da inviare</b>: partono appena c'è rete.</p>` : ""}
    <div class="fnav"><button class="btn chiaro" id="vsP">◀</button><b>${esc(dataTesto(data))}</b><button class="btn chiaro" id="vsN">▶</button></div>
    <h3>Squadre programmate</h3>
    ${D.squadre.map(s => `<button class="scelta" data-vssq="${s.id}" style="border-left:8px solid ${s.visite ? "#1d6b3f" : "#e0a100"}"><b>${esc(s.cantiere || "Squadra " + s.numero)}</b>
      <span class="nota">${esc(s.luogo)}</span><span class="nota">👷 ${esc(s.preposto ? s.preposto.nome : "preposto non indicato")} · ${s.persone.length} persone · ${s.mezzi.length} mezzi${s.area ? " · " + esc(s.area) : ""}</span>
      ${s.visite ? `<span class="pill">🦺 già ${s.visite} ${s.visite === 1 ? "visita" : "visite"}</span>` : ""}</button>`).join("") || `<p class="nota">Nessuna squadra validata in questo giorno.</p>`}
    <button class="big chiaro" id="vsLib">➕ Visita senza programmazione</button>
    ${D.recenti.length ? `<h3>Le mie ultime visite</h3>${D.recenti.map(v => `<div class="riga"><span><b>${esc(v.rif)}</b> ${esc(solData(v.data))}<br><span class="nota">${esc(v.preposto || v.luogo || "")}</span></span><span class="pill" style="background:${VS_C[v.esito]};color:#fff">${esc(v.esito === "sospesa" ? "sospesa" : D.cfg.esiti[v.esito][1])}</span></div>`).join("")}` : ""}</div>`);
  legaIndietro();
  $("vsP").onclick = () => visiteVista(g(-1)); $("vsN").onclick = () => visiteVista(g(1));
  document.querySelectorAll("[data-vsrip]").forEach(b => b.onclick = async () => { const B = BB.find(x => x.bid === b.dataset.vsrip); S.vsF = B; S.vsD = await vsDati(B.dataDati); vsHub() });
  document.querySelectorAll("[data-vsdel]").forEach(b => b.onclick = async () => { const B = BB.find(x => x.bid === b.dataset.vsdel); if (!confirm(`Eliminare dal telefono la visita in corso «${B.titolo}»? Quello che hai compilato si perde.`)) return; await DB.del("kv", "vsBozza:" + B.bid); visiteVista(data) });
  const nuova = async sq => {
    S.vsD = D; S.vsF = { bid: uuid(), uuid: null, dataDati: data, data: new Date().toLocaleDateString("sv-SE"), ora: new Date().toTimeString().slice(0, 5), tipo: Object.keys(D.cfg.tipiVisita)[0], squadraId: sq ? sq.id : 0,
      titolo: sq ? (sq.cantiere || "Squadra " + sq.numero) : "Visita senza programmazione", luogo: "", sq, persone: sq ? sq.persone.map(p => ({ ...p, presente: 1 })) : [], prepostoId: sq && sq.preposto ? sq.preposto.id : 0, preposto: "",
      altri: "", mezzi: sq ? sq.mezzi.map(m => ({ ...m })) : [], R: {}, foto: {}, note: "", sosp: 0, firmaP: null, firmaI: null, senzaFirma: "" };
    await vsBozzaSalva(); vsHub();
    posizione(15000).then(p => { if (p && S.vsF) { S.vsF.lat = p.lat; S.vsF.lon = p.lon; vsBozzaSalva() } }).catch(() => { }) };
  document.querySelectorAll("[data-vssq]").forEach(b => b.onclick = () => nuova(D.squadre.find(s => s.id === +b.dataset.vssq)));
  $("vsLib").onclick = () => nuova(null);
}
function vsVociApp(amb) { return S.vsD.voci.filter(v => v.ambito === amb) }
function vsSezioni() {
  const F = S.vsF, G = []; vsVociApp("cantiere").forEach(v => { let g = G.find(x => x.n === v.gruppo); if (!g) G.push(g = { k: "g" + G.length, n: v.gruppo, chiavi: [] }); g.chiavi.push("v" + v.id) });
  F.mezzi.forEach(m => G.push({ k: "m" + m.id, n: "🚚 " + m.nome, chiavi: vsVociApp("mezzo").map(v => `m${m.id}_${v.id}`), mezzo: m }));
  return G;
}
function vsConta(chiavi) { const F = S.vsF, n = { c: 0, cs: 0, nc: 0, nv: 0 }; chiavi.forEach(k => n[(F.R[k] || {}).e || "nv"]++); return n }
function vsHub() {
  const F = S.vsF, D = S.vsD, Z = vsSezioni(), tot = vsConta(Z.flatMap(z => z.chiavi));
  vista(`<div class="card">${indietro(() => visiteVista(F.dataDati), "◀ Visite")}<h1>${esc(F.titolo)}</h1>${F.sq ? `<p class="nota">${esc(F.sq.luogo)}</p>` : ""}
    <p><span class="pill" style="background:${VS_C.c};color:#fff">${tot.c} ${esc(D.cfg.esiti.c[1])}</span> <span class="pill" style="background:${VS_C.cs};color:#fff">${tot.cs} ${esc(D.cfg.esiti.cs[1])}</span> <span class="pill" style="background:${VS_C.nc};color:#fff">${tot.nc} ${esc(D.cfg.esiti.nc[1])}</span> <span class="pill">${tot.nv} da verificare</span></p>
    <button class="scelta" id="vsDati"><b>📋 Dati della visita</b><span class="nota">${esc(D.cfg.tipiVisita[F.tipo] || "")} · ${F.persone.filter(p => p.presente).length} persone presenti${F.luogo ? " · " + esc(F.luogo) : ""}</span></button>
    ${Z.map(z => { const n = vsConta(z.chiavi); return `<button class="scelta" data-vsz="${z.k}" style="border-left:8px solid ${n.nc ? VS_C.nc : n.nv === z.chiavi.length ? "#d9e0e4" : n.nv ? "#e0a100" : VS_C.c}"><b>${esc(z.n)}</b><span class="nota">${n.nv === z.chiavi.length ? "da fare" : `${n.c + n.cs} ok${n.nc ? ` · <b class="ko">${n.nc} NC</b>` : ""}${n.nv ? ` · ${n.nv} da verificare` : ""}`}</span></button>` }).join("")}
    <button class="btn chiaro piccolo" id="vsMz">➕ Aggiungi un mezzo da controllare</button>
    <button class="scelta" id="vsNote"><b>📝 Note e foto generali</b><span class="nota">${F.sosp ? '<b class="ko">⛔ lavori sospesi</b> · ' : ""}${(F.foto.gen || []).length} foto</span></button>
    <button class="big verde" id="vsFirme">✍ Firme e invio</button>
    <button class="btn chiaro piccolo" id="vsAnn">✕ Annulla la visita</button></div>`);
  legaIndietro(() => visiteVista(F.dataDati));
  $("vsDati").onclick = vsDatiVista; $("vsNote").onclick = vsNoteVista; $("vsFirme").onclick = vsFirmeVista;
  document.querySelectorAll("[data-vsz]").forEach(b => b.onclick = () => vsSezione(b.dataset.vsz));
  $("vsMz").onclick = vsMezzoAggiungi;
  $("vsAnn").onclick = async () => { if (!confirm("Annullare la visita? Quello che hai compilato si perde.")) return; await DB.del("kv", "vsBozza:" + F.bid); S.vsF = null; visiteVista(F.dataDati) };
}
function vsDatiVista() {
  const F = S.vsF, D = S.vsD;
  vista(`<div class="card">${indietro(vsHub)}<h1>Dati della visita</h1>
    <label>Tipo di visita</label><select id="vt">${Object.entries(D.cfg.tipiVisita).map(([k, v]) => `<option value="${k}" ${F.tipo === k ? "selected" : ""}>${esc(v)}</option>`).join("")}</select>
    <label>Luogo preciso (km, carreggiata, piazzola…)</label><input id="vl" value="${esc(F.luogo)}" maxlength="200">
    ${F.sq ? `<h3>Preposto</h3><p><b>${esc(F.sq.preposto ? F.sq.preposto.nome : "non indicato nella programmazione")}</b></p>` : `<h3>Preposto</h3>${F.prepostoId ? `<button class="scelta sel" id="vppx"><b>👷 ${esc(((D.dipendenti || []).find(x => x.id === F.prepostoId) || {}).nome || "")}</b><span class="nota">${esc(t("tocca per cambiarlo"))}</span></button>` : `<button class="btn chiaro" id="vppsc">🔍 ${esc(t("Scegli il preposto dall'anagrafica"))}</button><label>${esc(t("oppure scrivi nome e cognome (se non è in anagrafica)"))}</label><input id="vpp" value="${esc(F.preposto)}" maxlength="120">`}`}
    <h3>Chi c'è in cantiere?</h3>${F.persone.length ? `<p class="nota">Tocca chi non c'è.</p>${F.persone.map(p => `<div style="display:flex;gap:6px;align-items:stretch"><button class="scelta ${p.presente ? "sel" : ""}" style="flex:1 1 auto;min-width:0;width:auto" data-vpe="${p.id}">${p.presente ? "✔" : "✕ <s>"} ${esc(p.nome)}${p.presente ? "" : "</s> <span class='ko'>assente</span>"}</button>${p.aggiunta ? `<button class="btn chiaro piccolo" style="flex:0 0 auto;width:auto;margin:6px 0;padding:0 14px" data-vpx="${p.id}" title="togli">✕</button>` : ""}</div>`).join("")}` : `<p class="nota">${esc(t("Nessuna persona: aggiungile dall'anagrafica."))}</p>`}
    <button class="btn chiaro" id="vpadd">➕ ${esc(t("Aggiungi persone dall'anagrafica"))}</button>
    <label>Altre persone presenti non in anagrafica (altre imprese, committente…)</label><input id="va" value="${esc(F.altri)}" maxlength="400">
    <button class="big" id="ok">Fatto ✔</button></div>`);
  const leggi = () => { F.tipo = $("vt").value; F.luogo = $("vl").value.trim(); F.altri = $("va").value.trim(); if ($("vpp")) F.preposto = $("vpp").value.trim(); vsBozzaSalva() };
  legaIndietro(() => { leggi(); vsHub() });
  document.querySelectorAll("[data-vpe]").forEach(b => b.onclick = () => { leggi(); const p = F.persone.find(x => x.id === +b.dataset.vpe); p.presente = p.presente ? 0 : 1; vsDatiVista() });
  document.querySelectorAll("[data-vpx]").forEach(b => b.onclick = async () => { leggi(); F.persone = F.persone.filter(x => x.id !== +b.dataset.vpx); await vsBozzaSalva(); vsDatiVista() });
  $("vpadd").onclick = () => { leggi(); vsPersonaScegli(false) };
  if ($("vppsc")) $("vppsc").onclick = () => { leggi(); vsPersonaScegli(true) };
  if ($("vppx")) $("vppx").onclick = async () => { leggi(); F.prepostoId = 0; await vsBozzaSalva(); vsDatiVista() };
  $("ok").onclick = () => { leggi(); vsHub() };
}
/* v1.22.0: persone della visita (e preposto della visita libera) dall'anagrafica, anche più di una */
function vsPersonaScegli(preposto) {
  const F = S.vsF, D = S.vsD, L = (D.dipendenti || []).filter(d => preposto || !F.persone.some(p => p.id === d.id)); let n = 0;
  vista(`<div class="card">${indietro(vsDatiVista)}<h1>${esc(t(preposto ? "Scegli il preposto" : "Aggiungi persone"))}</h1><p class="nota">${esc(t(preposto ? "Cerca per cognome o nome." : "Cerca per cognome o nome e tocca le persone presenti: puoi aggiungerne più di una."))}</p>
    <p id="pagg" class="ok"></p><input id="pq" placeholder="${esc(t("cognome o nome"))}" autocomplete="off"><div id="pl"></div>${preposto ? "" : `<button class="big" id="pfatto">Fatto ✔</button>`}</div>`);
  legaIndietro(vsDatiVista);
  const dis = () => { const q = $("pq").value.toLowerCase().trim(); $("pl").innerHTML = L.filter(d => q.length >= 2 && d.nome.toLowerCase().includes(q) && (preposto || !F.persone.some(p => p.id === d.id))).slice(0, 30).map(d => `<button class="scelta" data-pp="${d.id}"><b>${esc(d.nome)}</b></button>`).join("") || `<p class="nota">${esc(t("Scrivi almeno 2 lettere."))}</p>`;
    document.querySelectorAll("[data-pp]").forEach(b => b.onclick = async () => { const d = L.find(x => x.id === +b.dataset.pp);
      if (preposto) { F.prepostoId = d.id; F.preposto = ""; if (!F.persone.some(p => p.id === d.id)) F.persone.push({ id: d.id, nome: d.nome, presente: 1, aggiunta: 1 }); await vsBozzaSalva(); return vsDatiVista() }
      F.persone.push({ id: d.id, nome: d.nome, presente: 1, aggiunta: 1 }); n++; await vsBozzaSalva(); $("pagg").innerHTML = `✔ ${esc(t("Aggiunti"))}: ${F.persone.filter(p => p.aggiunta).map(p => esc(p.nome)).join(", ")}`; $("pq").value = ""; $("pq").focus(); dis() }) };
  $("pq").oninput = dis; dis(); $("pq").focus(); if ($("pfatto")) $("pfatto").onclick = vsDatiVista;
}
function vsMezzoAggiungi() {
  const F = S.vsF, D = S.vsD, L = D.mezzi.filter(m => !F.mezzi.some(x => x.id === m.id));
  vista(`<div class="card">${indietro(vsHub)}<h1>Aggiungi un mezzo</h1><input id="mq" placeholder="targa o descrizione" autocomplete="off"><div id="ml"></div></div>`);
  legaIndietro(vsHub);
  const dis = () => { const q = $("mq").value.toLowerCase().replace(/\s+/g, ""); $("ml").innerHTML = L.filter(m => q.length >= 2 && m.nome.toLowerCase().replace(/\s+/g, "").includes(q)).slice(0, 30).map(m => `<button class="scelta" data-m="${m.id}"><b>${esc(m.nome)}</b></button>`).join("") || `<p class="nota">Scrivi almeno 2 lettere della targa.</p>`;
    document.querySelectorAll("[data-m]").forEach(b => b.onclick = async () => { const m = L.find(x => x.id === +b.dataset.m); F.mezzi.push({ id: m.id, nome: m.nome, avvisi: [] }); await vsBozzaSalva(); vsSezione("m" + m.id) }) };
  $("mq").oninput = dis; dis(); $("mq").focus();
}
function vsSezione(k) {
  const F = S.vsF, D = S.vsD, Z = vsSezioni(), z = Z.find(x => x.k === k); if (!z) return vsHub();
  const i = Z.indexOf(z), H = (F.sq && F.sq.suggerimenti) || {}, V = Object.fromEntries(D.voci.map(v => [v.id, v]));
  const riga = key => { const v = V[+key.split(/[v_]/).pop()], r = F.R[key] || { e: "nv" }, nf = (F.foto[key] || []).length, hint = v.auto === "mezzo" ? (z.mezzo && z.mezzo.avvisi) : v.auto ? H[v.auto] : null;
    return `<div class="vsr" data-k="${key}"><p style="margin:0"><b>${esc(v.testo)}</b></p>${v.guida ? `<p class="nota" style="margin:2px 0">${esc(v.guida)}</p>` : ""}
      ${hint && hint.length ? `<div class="vsh">ℹ ${hint.map(esc).join("<br>")}</div>` : ""}
      <div class="vse">${["nv", "c", "cs", "nc"].map(e => `<button data-e="${e}" style="${r.e === e ? `background:${VS_C[e]};color:#fff;border-color:${VS_C[e]}` : ""}">${esc(D.cfg.esiti[e][1])}</button>`).join("")}</div>
      ${r.e === "nc" ? `<div class="vse vsg">${Object.entries(D.cfg.gravita).map(([g, x]) => `<button data-g="${g}" style="${(r.g || v.gravita) === g ? "background:#14313b;color:#fff" : ""}">${esc(x[0])}</button>`).join("")}</div>` : ""}
      ${r.e !== "nv" ? `<textarea data-n rows="2" placeholder="${r.e === "nc" ? "Cosa hai trovato (obbligatorio)" : "Nota o suggerimento (facoltativa)"}">${esc(r.nota || "")}</textarea>
        <div class="foto">${(F.foto[key] || []).map((f, j) => `<div class="fwrap"><img src="${URL.createObjectURL(f)}" alt=""><button class="btn rosso piccolo" data-fx="${j}" style="width:auto;margin:0">✕</button></div>`).join("")}</div>
        <label class="btn chiaro piccolo" style="text-align:center">📷 ${nf ? "Un'altra foto" : "Foto"}${r.e === "nc" && D.cfg.fotoNc && !nf ? ' <b class="ko">(obbligatoria)</b>' : ""}<input type="file" accept="image/*" capture="environment" data-f style="display:none"></label>` : ""}</div>` };
  vista(`<div class="card">${indietro(vsHub)}<h1>${esc(z.n)}</h1>${z.mezzo && z.mezzo.avvisi && z.mezzo.avvisi.length ? "" : ""}
    <button class="btn chiaro piccolo" id="tutti">Tutto ${esc(D.cfg.esiti.c[1])} (le voci ancora da verificare)</button>
    ${z.chiavi.map(riga).join("")}
    ${z.mezzo ? `<button class="btn chiaro piccolo" id="mzx">✕ Togli questo mezzo dalla visita</button>` : ""}
    <button class="big" id="av">${i < Z.length - 1 ? "Avanti: " + esc(Z[i + 1].n) + " ▶" : "Fatto ✔"}</button></div>`);
  const note = () => document.querySelectorAll(".vsr").forEach(d => { const t = d.querySelector("[data-n]"); if (t && F.R[d.dataset.k]) F.R[d.dataset.k].nota = t.value.trim() });
  const ridisegna = async () => { note(); await vsBozzaSalva(); const y = scrollY; vsSezione(k); scrollTo(0, y) };
  legaIndietro(() => { note(); vsBozzaSalva(); vsHub() });
  document.querySelectorAll(".vsr").forEach(d => { const key = d.dataset.k, v = V[+key.split(/[v_]/).pop()];
    d.querySelectorAll("[data-e]").forEach(b => b.onclick = () => { note(); const r = F.R[key] || (F.R[key] = { g: v.gravita, nota: "" }); r.e = b.dataset.e; if (r.e === "nv") { delete F.R[key]; delete F.foto[key] } ridisegna() });
    d.querySelectorAll("[data-g]").forEach(b => b.onclick = () => { F.R[key].g = b.dataset.g; ridisegna() });
    d.querySelectorAll("[data-fx]").forEach(b => b.onclick = () => { F.foto[key].splice(+b.dataset.fx, 1); ridisegna() });
    const f = d.querySelector("[data-f]"); if (f) f.onchange = async () => { const x = f.files[0]; if (!x) return; S.inCorso = true; (F.foto[key] = F.foto[key] || []).push(await riduci(x)); S.inCorso = false; ridisegna() } });
  $("tutti").onclick = () => { note(); z.chiavi.forEach(key => { if (!F.R[key]) F.R[key] = { e: "c", g: V[+key.split(/[v_]/).pop()].gravita, nota: "" } }); ridisegna() };
  if ($("mzx")) $("mzx").onclick = async () => { if (!confirm("Togliere il mezzo dalla visita?")) return; F.mezzi = F.mezzi.filter(m => "m" + m.id !== k); z.chiavi.forEach(key => { delete F.R[key]; delete F.foto[key] }); await vsBozzaSalva(); vsHub() };
  $("av").onclick = async () => { note(); const e = vsControlla(z.chiavi); if (e) { alert(e); return } await vsBozzaSalva(); i < Z.length - 1 ? vsSezione(Z[i + 1].k) : vsHub() };
}
/* errori delle voci: NC senza nota o senza foto (se obbligatoria) */
function vsControlla(chiavi) {
  const F = S.vsF, D = S.vsD, V = Object.fromEntries(D.voci.map(v => [v.id, v]));
  for (const k of chiavi) { const r = F.R[k]; if (!r || r.e !== "nc") continue; const v = V[+k.split(/[v_]/).pop()];
    if (!r.nota) return `Scrivi cosa hai trovato: «${v.testo}».`; if (D.cfg.fotoNc && !(F.foto[k] || []).length) return `Fai la foto della non conformità: «${v.testo}».` }
  return "";
}
function vsNoteVista() {
  const F = S.vsF;
  vista(`<div class="card">${indietro(vsHub)}<h1>Note e foto generali</h1><label>Note, prescrizioni e osservazioni</label><textarea id="nt" rows="5">${esc(F.note)}</textarea>
    <button class="scelta ${F.sosp ? "sel" : ""}" id="sosp" style="${F.sosp ? "border-color:#b3261e;background:#fde4e2" : ""}"><b>${F.sosp ? "⛔ Lavori sospesi" : "○ Sospendi i lavori"}</b><span class="nota">Solo per un pericolo grave e immediato: scrivi il motivo nelle note.</span></button>
    <h3>Foto generali</h3><div class="foto">${(F.foto.gen || []).map((f, j) => `<div class="fwrap"><img src="${URL.createObjectURL(f)}" alt=""><button class="btn rosso piccolo" data-fx="${j}" style="width:auto;margin:0">✕</button></div>`).join("")}</div>
    <label class="big chiaro">📷 Scatta una foto<input type="file" id="ff" accept="image/*" capture="environment" style="display:none"></label><button class="big" id="ok">Fatto ✔</button></div>`);
  const leggi = () => { F.note = $("nt").value.trim(); vsBozzaSalva() };
  legaIndietro(() => { leggi(); vsHub() });
  $("sosp").onclick = () => { leggi(); F.sosp = F.sosp ? 0 : 1; vsNoteVista() };
  document.querySelectorAll("[data-fx]").forEach(b => b.onclick = () => { leggi(); F.foto.gen.splice(+b.dataset.fx, 1); vsNoteVista() });
  $("ff").onchange = async () => { leggi(); const x = $("ff").files[0]; if (!x) return; S.inCorso = true; (F.foto.gen = F.foto.gen || []).push(await riduci(x)); S.inCorso = false; await vsBozzaSalva(); vsNoteVista() };
  $("ok").onclick = () => { leggi(); vsHub() };
}
function vsPadApp(c, fatto) {
  const g = c.getContext("2d"), r0 = () => c.getBoundingClientRect(); c.width = c.clientWidth * 2; c.height = c.clientHeight * 2; g.lineWidth = 5; g.lineCap = "round"; g.strokeStyle = "#12324a"; let su = false;
  const p = e => { const r = r0(); return [(e.clientX - r.left) * c.width / r.width, (e.clientY - r.top) * c.height / r.height] };
  c.onpointerdown = e => { su = true; c.setPointerCapture(e.pointerId); const [x, y] = p(e); g.beginPath(); g.moveTo(x, y) };
  c.onpointermove = e => { if (!su) return; const [x, y] = p(e); g.lineTo(x, y); g.stroke(); c.dataset.firmato = "1" };
  c.onpointerup = () => { su = false; if (c.dataset.firmato) fatto() };
}
function vsFirmeVista() {
  const F = S.vsF, D = S.vsD, Z = vsSezioni(), tutte = Z.flatMap(z => z.chiavi), n = vsConta(tutte);
  const err = vsControlla(tutte) || (!n.c && !n.cs && !n.nc ? "Verifica almeno una voce." : "") || (F.sosp && !F.note ? "Con i lavori sospesi scrivi il motivo nelle note." : "");
  const pp = F.sq && F.sq.preposto ? F.sq.preposto.nome : F.preposto;
  vista(`<div class="card">${indietro(vsHub)}<h1>Firme e invio</h1>
    <p>${n.c} ${esc(D.cfg.esiti.c[1])} · ${n.cs} ${esc(D.cfg.esiti.cs[1])} · <b class="${n.nc ? "ko" : ""}">${n.nc} ${esc(D.cfg.esiti.nc[1])}</b> · ${n.nv} non verificate${F.sosp ? ' · <b class="ko">⛔ lavori sospesi</b>' : ""}</p>
    ${n.nc ? `<p class="nota">Le non conformità del cantiere diventano azioni correttive per il preposto; quelle dei mezzi diventano anomalie del mezzo.</p>` : ""}
    ${err ? `<p class="ko"><b>${esc(err)}</b></p>` : ""}
    <h3>Firma del preposto${pp ? ": " + esc(pp) : ""}</h3><p class="nota">Fai firmare con il dito: conferma di aver visto il verbale.</p>
    <canvas id="fP" class="vsfirma"></canvas><button class="btn chiaro piccolo" id="xP">Cancella</button>
    ${D.cfg.firmaPreposto ? `<label>Se il preposto non firma, scrivi perché</label><input id="sf" value="${esc(F.senzaFirma)}" maxlength="300">` : ""}
    <h3>Firma dell'ispettore: ${esc(D.ispettore)}</h3><canvas id="fI" class="vsfirma"></canvas><button class="btn chiaro piccolo" id="xI">Cancella</button>
    <button class="big verde" id="inv" ${err ? "disabled" : ""}>Invia la visita</button>
    <button class="big chiaro" id="invB">✎ Invia come bozza<small>da completare dal programma (niente numero, azioni o avvisi finché non diventa definitiva)</small></button></div>`);
  legaIndietro(vsHub);
  const img = (id, b) => { if (!b) return; const c = $(id), u = URL.createObjectURL(b), x = new Image(); x.onload = () => { c.getContext("2d").drawImage(x, 0, 0, c.width, c.height); c.dataset.firmato = "1" }; x.src = u };
  for (const [id, k] of [["fP", "firmaP"], ["fI", "firmaI"]]) { const c = $(id); vsPadApp(c, () => c.toBlob(b => { F[k] = b; vsBozzaSalva() }, "image/png")); img(id, F[k]);
    $("x" + id.slice(1)).onclick = () => { c.getContext("2d").clearRect(0, 0, c.width, c.height); delete c.dataset.firmato; F[k] = null; vsBozzaSalva() } }
  const invia = async bozza => {
    if ($("sf")) F.senzaFirma = $("sf").value.trim();
    if (!bozza && D.cfg.firmaPreposto && !F.firmaP && !F.senzaFirma) { alert("Fai firmare il preposto o scrivi perché non firma."); return }
    if (bozza && !confirm("Inviare la visita come bozza? La completi e la rendi definitiva dal programma; dal telefono non si riprende più.")) return;
    $("inv").disabled = true; $("invB").disabled = true;
    const righe = Object.entries(F.R).filter(([, r]) => r.e && r.e !== "nv").map(([k, r]) => { const m = k.match(/^m(\d+)_(\d+)$/); return { voceId: m ? +m[2] : +k.slice(1), mezzoId: m ? +m[1] : 0, e: r.e, g: r.g, nota: r.nota || "" } });
    const foto = []; for (const [k, L] of Object.entries(F.foto)) for (const b of L || []) foto.push({ k, b });
    const ev = await accoda({ tipo: "visita", quando: new Date().toISOString(), dati: { data: F.data, ora: F.ora, tipo: F.tipo, squadraId: F.squadraId, luogo: F.luogo, prepostoId: F.prepostoId, preposto: F.preposto,
      persone: F.persone.map(p => ({ id: p.id, presente: p.presente })), altriPresenti: F.altri, note: F.note, sospensione: F.sosp, senzaFirma: F.senzaFirma, lat: F.lat, lon: F.lon, righe, fotoChiavi: foto.map(x => x.k), bozza: bozza ? 1 : 0 },
      foto: foto.map(x => x.b), firmaP: F.firmaP, firmaI: F.firmaI, titolo: F.titolo });
    await DB.del("kv", "vsBozza:" + F.bid); S.vsF = null;
    vista(`<div class="card centro"><h2>Invio…</h2><div class="giro"></div></div>`); await sincronizza();
    const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok && e.bozza ? `<div class="fatto avv">✎</div><h1>Bozza inviata</h1><p>La trovi nel programma, in «Visite in cantiere», tra le bozze da completare.</p>` : e && e.ok ? `<div class="fatto ${e.esito === "c" ? "ok" : e.esito === "cs" ? "avv" : "ko"}">${e.esito === "sospesa" ? "⛔" : "✔"}</div><h1>Visita ${esc(e.rif)} inviata</h1>
        <p><b>${esc(e.esito === "sospesa" ? "Lavori sospesi" : D.cfg.esiti[e.esito][0])}</b></p>${e.azioni ? `<p>${e.azioni} azioni correttive aperte</p>` : ""}${e.anomalie ? `<p>${e.anomalie} anomalie dei mezzi aperte</p>` : ""}`
      : e ? `<div class="fatto ko">✖</div><h1>Non inviata</h1><p class="ko">${esc(e.errore)}</p><p class="nota">La trovi in home tra gli invii non riusciti.</p>` : `<div class="fatto avv">✔</div><h1>Salvata sul telefono</h1><p class="avv">Verrà inviata da sola appena c'è rete.</p>`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = () => { DB.del("kv", "vs:" + ev.dati.data); visiteVista() };
  };
  $("inv").onclick = () => invia(false); $("invB").onclick = () => invia(true);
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

/* ---------------- aggiornamenti dell'app (1.28.0) ----------------
   Pagine dell'app: pacchetto firmato da IGSA (il telefono controlla la firma con la chiave pubblica dentro l'app), scaricato in silenzio e
   applicato alla riapertura o con «Aggiorna ora». Se il pacchetto richiede un'app installata più recente (nativoMin) si propone l'APK.
   APK (solo Android): si scarica con il token e si apre l'installazione; Android lo accetta solo se firmato come l'app installata. */
const LU = NATIVO ? PLUG("LiveUpdate") : null;
const verNum = v => String(v || "0").split(".").reduce((s, x) => s * 100 + (+x || 0), 0);
async function aggControlla() {
  if (!LU || PROVA) return null;   // nella prova non si aggiornano le pagine dell'app
  let I; try { const r = await fetch(BASE + "api.php?a=appagg_info", { cache: "no-store" }); if (!r.ok) return null; I = await r.json() } catch (x) { return null }
  let vc = 0; try { vc = +((await LU.getVersionCode()).versionCode) || 0 } catch (x) { }
  const A = { vc, apk: I.apk && I.apk.versionCode > vc && CAP.getPlatform() === "android" ? I.apk : null, pronto: null, errore: "" }, B = I.bundle;
  if (B && verNum(B.versione) > verNum(VERSIONE)) {
    if (B.nativoMin && vc < B.nativoMin) A.serveApk = B.versione;   // le pagine nuove richiedono l'app installata più recente
    else try {
      const nx = (await LU.getNextBundle()).bundleId;
      if (nx !== B.versione) {
        const gia = ((await LU.getBundles()).bundleIds || []).includes(B.versione);
        if (!gia) await LU.downloadBundle({ url: BASE + B.url, bundleId: B.versione, signature: B.firma });
        await LU.setNextBundle({ bundleId: B.versione });
      }
      A.pronto = B.versione;
    } catch (x) { A.errore = x.message || String(x) }
  }
  S.agg = A; aggBanner(); return A;
}
function aggBanner() {
  const A = S.agg; if (!A || S.schermata !== "home" || !$("m")) return; const v = $("aggBox"); if (v) v.remove();
  if (!A.pronto && !A.apk) return;
  const d = document.createElement("div"); d.id = "aggBox"; d.className = "card"; d.style.border = "2px solid #0f4c5c";
  d.innerHTML = A.apk ? `<b>📲 ${esc(t("Nuova versione dell'app da installare"))}</b><p class="nota">${esc(A.apk.versione)}${A.apk.note ? " · " + esc(A.apk.note) : ""}</p><button class="btn" id="aggApk">${esc(t("Scarica e installa"))}</button>`
    : `<b>✨ ${esc(t("Aggiornamento dell'app pronto"))}</b><p class="nota">${esc(t("Versione {v}: si applica alla prossima apertura, oppure adesso.", { v: A.pronto }))}</p><button class="btn" id="aggOra">${esc(t("Aggiorna ora"))}</button>`;
  $("m").prepend(d); traduci(d);
  if ($("aggOra")) $("aggOra").onclick = () => aggApplica();
  if ($("aggApk")) $("aggApk").onclick = e => apkInstalla(e.currentTarget);
}
async function aggApplica() {
  const n = S.coda.filter(x => x.stato !== "errore").length;
  if (n && !(await conferma(t("Ci sono {n} azioni da inviare: restano nel telefono e partono dopo l'aggiornamento. Aggiornare adesso?", { n }), "Aggiorna", "Dopo"))) return;
  try { await LU.reload() } catch (x) { }
}
async function apkInstalla(b) {
  const FS = PLUG("Filesystem"), FO = PLUG("FileOpener"), A = S.agg && S.agg.apk; if (!FS || !FO || !A || !S.token) return;
  b.disabled = true; b.textContent = t("Scarico l'aggiornamento…");
  try {
    await FS.downloadFile({ url: BASE + A.url, path: "IGSA-lavoro.apk", directory: "CACHE", headers: { "X-App-Token": S.token, "X-App-Versione": VERSIONE } });
    const u = await FS.getUri({ path: "IGSA-lavoro.apk", directory: "CACHE" });
    await FO.openFile({ path: u.uri, mimeType: "application/vnd.android.package-archive" });
    b.disabled = false; b.textContent = t("Installa di nuovo");
  } catch (x) { b.disabled = false; b.textContent = t("Riprova"); alert(t("Aggiornamento non riuscito: {e}. Se Android lo chiede, consenti a «IGSA lavoro» di installare app.", { e: x.message || x })) }
}

/* ---------------- 🐞 segnala (1.29.0) ---------------- */
const ERR_APP = [];
window.addEventListener("error", e => { ERR_APP.push({ quando: new Date().toISOString(), testo: String(e.message || "").slice(0, 300) }); if (ERR_APP.length > 10) ERR_APP.shift() });
window.addEventListener("unhandledrejection", e => { ERR_APP.push({ quando: new Date().toISOString(), testo: String((e.reason && e.reason.message) || e.reason || "").slice(0, 300) }); if (ERR_APP.length > 10) ERR_APP.shift() });
function caricaJs(src) { return new Promise((ok, ko) => { if (window.html2canvas) return ok(); const s = document.createElement("script"); s.src = src; s.onload = ok; s.onerror = () => ko(new Error("non caricato")); document.head.appendChild(s) }) }
async function segnalaVista() {
  const da = S.schermata || "home", tit = ($("m").querySelector("h1") || {}).textContent || da; let foto = "";
  try { await caricaJs("html2canvas.js"); const c = await html2canvas($("m"), { scale: 1, logging: false, useCORS: true, height: Math.min($("m").scrollHeight, 2400) }); foto = c.toDataURL("image/jpeg", 0.6) } catch (x) { }
  vista(`<div class="card">${indietro()}<h1>🐞 ${esc(t("Segnala"))}</h1><p class="nota">${esc(t("Un problema, un errore o un'idea sull'app: arriva all'ufficio con l'immagine della schermata."))}</p>
    <label>${esc(t("Di cosa si tratta"))}</label><select id="sgT"><option value="errore">${esc(t("Non funziona"))}</option><option value="miglioria">${esc(t("Si potrebbe fare meglio"))}</option><option value="domanda">${esc(t("Non capisco come si fa"))}</option></select>
    <label>${esc(t("Cosa hai fatto e cosa è successo"))}</label><textarea id="sgX" rows="5"></textarea>
    ${foto ? `<label class="riga"><input type="checkbox" id="sgF" checked> ${esc(t("Allega l'immagine della schermata"))}</label><img src="${foto}" alt="" style="max-width:100%;max-height:220px;border:1px solid #ccc;border-radius:6px">` : ""}
    <button class="big verde" id="sgI">${esc(t("Invia"))}</button><p class="ko" id="sgE"></p></div>`, "segnala");
  legaIndietro();
  $("sgI").onclick = async () => {
    const tx = $("sgX").value.trim(); if (tx.length < 5) { $("sgE").textContent = t("Scrivi qualche parola su cosa non va."); return }
    $("sgI").disabled = true;
    try {
      await api("app_segnala", { body: { tipo: $("sgT").value, testo: tx, pagina: da, titolo: tit, versione: VERSIONE, foto: $("sgF") && $("sgF").checked ? foto : "",
        contesto: { schermo: innerWidth + "x" + innerHeight, coda: S.coda.filter(x => x.stato !== "errore").length, errori: ERR_APP.slice(), piattaforma: NATIVO ? CAP.getPlatform() : "browser", build: S.agg && S.agg.vc || 0 } }, tempo: 60000 });
      vista(`<div class="card centro"><h1>✅ ${esc(t("Segnalazione inviata"))}</h1><p>${esc(t("Grazie! L'ufficio ti risponderà."))}</p><button class="big chiaro" data-ind>${esc(t("Torna all'inizio"))}</button></div>`); legaIndietro();
    } catch (x) { $("sgI").disabled = false; $("sgE").textContent = x instanceof ErrRete ? t("Serve la rete per inviare la segnalazione: riprova quando c'è campo.") : x.message }
  };
}

/* ---------------- 🆘 assistenza da remoto (1.30.0) ----------------
   La avvia solo il dipendente; finché è attiva resta la fascia «Assistenza in corso – Termina». Si manda l'immagine della sola schermata
   dell'app (mai con PIN o password a video) e si eseguono i comandi dell'ufficio: messaggio, cerchio su un punto, invio dei dati, ricarica, diagnosi. */
async function assInizia(riprendi) {
  if (S.ass) return;
  if (!riprendi && !(await conferma(t("Chiedere assistenza all'ufficio? Vedranno la schermata dell'app (solo dell'app) finché non premi «Termina»."), "Chiedi assistenza", "Annulla"))) return;
  try { const r = await api("app_ass_inizia", { body: { motivo: "" } }); S.ass = { id: r.id, timer: null, inCorso: false }; await kv("assistenza", 1) } catch (x) { if (!riprendi) alert(x.message); return }
  let b = $("assBar"); if (!b) { b = document.createElement("div"); b.id = "assBar"; document.body.prepend(b) }
  b.innerHTML = `<span>🆘 ${esc(t("Assistenza in corso con l'ufficio"))}</span><button type="button" id="assFine">${esc(t("Termina"))}</button>`; traduci(b);
  $("assFine").onclick = () => assFine(); assGiro(); S.ass.timer = setInterval(assGiro, 3000);
}
async function assFine(dalServer) {
  if (!S.ass) return; clearInterval(S.ass.timer); S.ass = null; await kv("assistenza", 0); const b = $("assBar"); if (b) b.remove();
  if (!dalServer) try { await api("app_ass_fine", { body: {} }) } catch (x) { }
}
async function assGiro() {
  if (!S.ass || S.ass.inCorso || document.hidden) return; S.ass.inCorso = true;
  try {
    let img = "";
    const privata = !S.sbloccato || ["accesso", "pin", "password", "lingua"].includes(S.schermata) || document.querySelector("#m input[type=password]");
    if (!privata) try { await caricaJs("html2canvas.js"); const c = await html2canvas(document.body, { scale: Math.min(1, 480 / Math.max(1, innerWidth)), x: scrollX, y: scrollY, width: innerWidth, height: innerHeight, logging: false, useCORS: true, ignoreElements: x => x.id === "assBar" || x.id === "assMsg" }); img = c.toDataURL("image/jpeg", 0.55) } catch (x) { }
    const r = await api("app_ass_frame", { body: { img, schermata: privata ? "riservata" : (S.schermata || "home"), info: { versione: VERSIONE, build: S.agg && S.agg.vc || 0, coda: S.coda.filter(x => x.stato !== "errore").length, online: S.online, larghezza: innerWidth, altezza: innerHeight } }, tempo: 15000 });
    if (r.chiusa) return assFine(true);
    for (const c of r.comandi || []) assComando(c);
  } catch (x) { } finally { if (S.ass) S.ass.inCorso = false }
}
async function assComando(c) {
  const esito = v => api("app_ass_esito", { body: { id: c.id, esito: v } }).catch(() => { });
  if (c.tipo === "messaggio") { let m = $("assMsg"); if (!m) { m = document.createElement("div"); m.id = "assMsg"; document.body.appendChild(m) }
    m.innerHTML = `<b>💬 ${esc(t("Dall'ufficio"))}</b><p class="no-tr">${esc(String(c.dati))}</p><button type="button">OK</button>`; m.querySelector("button").onclick = () => m.remove(); return esito("mostrato") }
  if (c.tipo === "evidenzia") { const d = c.dati || {}, o = document.createElement("div"); o.className = "assCerchio"; o.style.left = (d.x * innerWidth / 100) + "px"; o.style.top = (d.y * innerHeight / 100) + "px";
    if (d.testo) o.innerHTML = `<span class="no-tr">${esc(d.testo)}</span>`; document.body.appendChild(o); setTimeout(() => o.remove(), 7000); return esito("mostrato") }
  if (c.tipo === "sincronizza") { await aggiorna(); return esito({ coda: S.coda.filter(x => x.stato !== "errore").length, errori: S.coda.filter(x => x.stato === "errore").map(x => ({ tipo: x.tipo, errore: x.errore })) }) }
  if (c.tipo === "apri_home") { if (S.sbloccato) home(); return esito("ok") }
  if (c.tipo === "ricarica") { await esito("ricarico"); if (LU) try { await LU.reload(); return } catch (x) { } location.reload(); return }
  if (c.tipo === "diagnosi") {
    const D = { versione: VERSIONE, build: S.agg && S.agg.vc || 0, piattaforma: NATIVO ? CAP.getPlatform() : "browser", online: S.online, lingua: L.cod, schermata: S.schermata,
      coda: S.coda.reduce((o, x) => { o[x.tipo + (x.stato === "errore" ? " (errore)" : "")] = (o[x.tipo + (x.stato === "errore" ? " (errore)" : "")] || 0) + 1; return o }, {}), errori: ERR_APP.slice(), aggiornamenti: S.agg || null };
    try { const e = await navigator.storage.estimate(); D.spazio = { usatoMB: Math.round(e.usage / 1048576), quotaMB: Math.round(e.quota / 1048576) } } catch (x) { }
    try { D.posizione = (await navigator.permissions.query({ name: "geolocation" })).state } catch (x) { }
    try { D.fotocamera = (await navigator.permissions.query({ name: "camera" })).state } catch (x) { }
    return esito(D);
  }
}

/* ---------------- telefono e aiuto ---------------- */
async function impostazioniVista() {
  const st = S.stato;
  vista(`<div class="card">${indietro()}<h1>Telefono e aiuto</h1><p><span class="nota">Utente</span><br><b>${esc(st.dipendente.nome)}</b>${st.profilo ? " · " + esc(t(st.profilo)) : ""}<br><span class="nota no-tr">${esc(st.utente || "")}</span></p><p><span class="nota">Azienda</span><br>${esc(st.dipendente.azienda)}</p>
    <p><span class="nota">App</span><br>versione ${VERSIONE}${NATIVO ? " · " + esc(CAP.getPlatform()) + (S.agg && S.agg.vc ? " · build " + S.agg.vc : "") : " · dal browser"}${LU ? `<br><button class="btn chiaro piccolo" id="aggCerca">${esc(t("Cerca aggiornamenti"))}</button> <span class="nota" id="aggEsito"></span>` : ""}</p>
    <p><span class="nota">Posizione</span><br>${st.gps && st.gps.periodico ? esc(t("alla timbratura di inizio e di fine e, mentre lavori, ogni {ore} ore. Fuori dal lavoro mai.", { ore: ore(st.gps.ore) })) : "solo alla timbratura di inizio e di fine."}</p>
    ${PROVA ? `<button class="big" id="provaEsci" style="background:#e8a200;color:#1b1b1b">↩ ${esc(t("Torna al programma vero"))}</button>` : st.provaApp ? `<button class="big" id="provaVai" style="background:#e8a200;color:#1b1b1b">🧪 ${esc(t("Passa alla prova (formazione)"))}</button>` : ""}
    <button class="btn" id="agg">Aggiorna i dati adesso</button><button class="btn chiaro" id="assB">🆘 ${esc(t("Chiedi assistenza all'ufficio"))}</button>${(st.lingue || []).length > 1 ? `<button class="btn chiaro" id="lng">${esc(t("🌐 Lingua"))} · <span class="no-tr">${esc(((st.lingue || []).find(x => x.codice === L.cod) || {}).nativo || "Italiano")}</span></button>` : ""}<button class="btn chiaro" id="pin">Cambia il PIN</button><button class="btn chiaro" id="pwd">Cambia la password</button><button class="btn rosso" id="esci">Esci dall'app su questo telefono</button></div>`);
  legaIndietro();
  $("agg").onclick = async () => { $("agg").textContent = t("Aggiorno…"); await aggiorna(); if (S.token && S.stato) impostazioniVista() };
  if ($("provaVai")) $("provaVai").onclick = () => { if (!confirm(t("Passare all'ambiente di prova? È per la formazione: quello che fai lì non tocca i dati veri. Entri con il tuo utente e la tua password."))) return;
    try { localStorage.setItem("igsaProva", st.provaApp.replace(/app\/?$/, "")) } catch (x) { return alert(t("Non riesco a passare alla prova su questo telefono.")) } location.reload() };
  if ($("provaEsci")) $("provaEsci").onclick = () => provaEsci();
  $("assB").onclick = () => assInizia();
  if ($("aggCerca")) $("aggCerca").onclick = async () => { $("aggEsito").textContent = t("Cerco…"); const A = await aggControlla();
    $("aggEsito").textContent = !A ? t("Server non raggiungibile.") : A.errore ? t("Aggiornamento non riuscito: {e}", { e: A.errore }) : A.apk ? t("C'è una nuova versione da installare: torna alla pagina iniziale.") : A.serveApk ? t("Per la versione {v} serve l'app aggiornata.", { v: A.serveApk }) : A.pronto ? t("Aggiornamento {v} pronto: torna alla pagina iniziale e premi «Aggiorna ora».", { v: A.pronto }) : t("L'app è aggiornata.") };
  $("pin").onclick = () => pinVista("nuovo"); $("pwd").onclick = () => passwordVista(null, impostazioniVista, impostazioniVista);
  if ($("lng")) $("lng").onclick = () => linguaVista(impostazioniVista);
  $("esci").onclick = async () => {
    const n = S.coda.filter(x => x.stato !== "errore").length;
    if (!(await conferma(n ? t("Ci sono {n} azioni non ancora inviate che andranno perse. Uscire comunque?", { n }) : "Uscire dall'app su questo telefono? Per rientrare serviranno utente e password.", "Esci", "Annulla"))) return;
    try { await api("app_esci", { body: {} }) } catch (x) { }
    disattivato("Sei uscito dall'app su questo telefono.");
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

/* ---------------- ferie e permessi (1.7.0): richiesta con il calendario, le mie richieste, rettifica, autorizzazione ---------------- */
const FER_STATO = { richiesta: "in autorizzazione", autorizzata: "autorizzata", rifiutata: "rifiutata", annullata: "annullata" };
const ferPill = s => `<span class="pill ${s === "autorizzata" ? "" : s === "richiesta" ? "avv" : "ko"}">${esc(t(FER_STATO[s] || s))}</span>`;
const ferIsoA = (y, m, d) => `${y}-${String(m).padStart(2, "0")}-${String(d).padStart(2, "0")}`;
const ferData = iso => `${+iso.slice(8, 10)} ${t(MESI[+iso.slice(5, 7) - 1])}`;
const ferOreT = v => String(v ?? "").replace(".", ",");
async function ferDati() { try { S.fer = await api("app_ferie"); return S.fer } catch (x) { alert(x instanceof ErrRete ? "Per le ferie serve la rete: riprova quando c'è campo." : x.message); return null } }
function ferScadHtml(D) {
  return (D.scadenze || []).filter(s => !s.fatto).map(s => s.bloccato
    ? `<div class="card" style="border:3px solid #b3261e"><b class="ko">⛔ ${esc(t("Non hai chiesto le ferie di {mese} entro il {data}: finché non le chiedi non puoi timbrare l'inizio del lavoro.", { mese: t(s.meseNome), data: ferData(s.entro) }))}</b></div>`
    : `<div class="card" style="border:3px solid #9a5b00"><b class="avv">⏰ ${esc(t("Chiedi le ferie di {mese} entro il {data}.", { mese: t(s.meseNome), data: ferData(s.entro) }))}</b><p class="nota">${esc(t("Dopo la scadenza non potrai più timbrare finché non le chiedi."))}</p></div>`).join("");
}
async function ferieVista() {
  vista(`<div class="card centro"><div class="giro"></div></div>`, "ferie");
  const D = await ferDati(); if (!D) return home();
  const nDa = (D.daAutorizzare || []).length, att = (D.miei || []).filter(r => r.stato === "richiesta").length;
  vista(`<div class="card">${indietro()}<h1>🏖️ <span>Ferie e permessi</span></h1></div>${ferScadHtml(D)}
    ${D.dipendente ? `<button class="big verde" id="frF"><span>🏖️</span> Chiedi ferie<small>${esc(t("tocca i giorni sul calendario"))}</small></button>
    <button class="big" id="frP"><span>⏱</span> Chiedi un permesso<small>${esc(t("a ore"))}</small></button>
    <button class="big chiaro" id="frM"><span>📄</span> Le mie richieste${att ? `<small>${esc(t("{n} in autorizzazione", { n: att }))}</small>` : ""}</button>` : ""}
    ${D.autorizza ? `<button class="big ${nDa ? "rosso" : "chiaro"}" id="frA"><span>✅</span> Da autorizzare<small>${esc(t(nDa === 1 ? "1 richiesta" : "{n} richieste", { n: nDa }))}</small></button>` : ""}`, "ferie");
  legaIndietro();
  const on = (id, f) => { const b = $(id); if (b) b.onclick = f };
  on("frF", () => ferCalVista({ modo: "ferie", sel: {}, mese: oggiIso().slice(0, 7) }));
  on("frP", () => ferCalVista({ modo: "permesso", sel: {}, ore: 2, mese: oggiIso().slice(0, 7) }));
  on("frM", ferMieVista); on("frA", ferDaVista);
}
/* calendario: un giorno si tocca per segnarlo (di nuovo per toglierlo); il permesso usa le ore scelte sopra */
function ferCalVista(E) {
  S.ferEd = E; const D = S.fer, oggi = oggiIso(), [a, m] = E.mese.split("-").map(Number), n = new Date(a, m, 0).getDate(), vuoti = (new Date(a, m - 1, 1).getDay() + 6) % 7;
  const miei = {}; (D.miei || []).filter(r => (r.stato === "richiesta" || r.stato === "autorizzata") && r.id !== E.id).forEach(r => r.giorni.forEach(g => miei[g.data] = r.stato));
  let cal = ["L", "M", "M", "G", "V", "S", "D"].map(g => `<div class="fch">${g}</div>`).join("") + `<div></div>`.repeat(vuoti);
  for (let d = 1; d <= n; d++) {
    const k = ferIsoA(a, m, d), s = E.sel[k], pass = k < oggi, wk = [0, 6].includes(new Date(a, m - 1, d).getDay()), gia = miei[k];
    cal += `<button class="fcg ${s ? "s-" + s.tipo : ""} ${gia ? "g-" + gia : ""} ${wk ? "wk" : ""} ${k === oggi ? "oggi" : ""}" data-g="${k}" ${pass || gia ? "disabled" : ""}><b>${d}</b>${s ? `<small>${s.tipo === "ferie" ? "🏖️" : ferOreT(s.ore) + "h"}</small>` : gia ? `<small>${gia === "autorizzata" ? "✔" : "…"}</small>` : ""}</button>`;
  }
  const sel = Object.keys(E.sel).sort(), nF = sel.filter(k => E.sel[k].tipo === "ferie").length, nP = sel.length - nF;
  const oreBtn = E.modo === "permesso" ? `<p class="nota">${esc(t("Ore di permesso per i giorni che tocchi:"))}</p><div class="fore">${[1, 2, 3, 4, 5, 6, 7, 8].map(o => `<button class="btn ${E.ore === o ? "" : "chiaro"}" data-o="${o}">${o}</button>`).join("")}</div>` : "";
  vista(`<div class="card">${indietro(ferieVista)}<h1>${E.id ? esc(t("Rettifica {n}", { n: E.numero })) : E.modo === "ferie" ? "Chiedi ferie" : "Chiedi un permesso"}</h1>
    ${E.id ? `<p class="nota">${esc(t("Cambia i giorni e invia: la richiesta torna in autorizzazione."))}</p>` : ""}
    <div class="fmodo"><button class="btn ${E.modo === "ferie" ? "" : "chiaro"}" data-modo="ferie">🏖️ <span>Ferie</span></button><button class="btn ${E.modo === "permesso" ? "" : "chiaro"}" data-modo="permesso">⏱ <span>Permesso</span></button></div>${oreBtn}
    <div class="fnav"><button class="btn chiaro" data-mm="-1">◀</button><b>${esc(t(MESI[m - 1]))} ${a}</b><button class="btn chiaro" data-mm="1">▶</button></div>
    <div class="fcal">${cal}</div>
    <p class="nota">${esc(t("Tocca i giorni per sceglierli. ✔ = già autorizzati, … = già chiesti."))}</p></div>
    <div class="card"><h2>${sel.length ? esc(t("{f} giorni di ferie, {p} permessi", { f: nF, p: nP })) : "Nessun giorno scelto"}</h2>
    ${sel.map(k => `<div class="riga"><span>${esc(dataTesto(k))}</span><b>${E.sel[k].tipo === "ferie" ? esc(t("ferie")) : esc(t("permesso {o} ore", { o: ferOreT(E.sel[k].ore) }))}</b></div>`).join("")}
    <label>Note (facoltative)</label><textarea id="frNote" rows="2">${esc(E.note || "")}</textarea>
    <button class="big verde" id="frInvia" ${sel.length ? "" : "disabled"}>${E.id ? "Invia la rettifica" : "Richiedi"}</button></div>`, "ferieCal");
  legaIndietro(ferieVista);
  $("frNote").oninput = e => E.note = e.target.value;
  document.querySelectorAll("[data-g]").forEach(b => b.onclick = () => { const k = b.dataset.g; if (E.sel[k] && E.sel[k].tipo === E.modo && (E.modo === "ferie" || E.sel[k].ore === E.ore)) delete E.sel[k]; else E.sel[k] = { tipo: E.modo, ore: E.modo === "permesso" ? E.ore : null }; const y = scrollY; ferCalVista(E); scrollTo(0, y) });
  document.querySelectorAll("[data-modo]").forEach(b => b.onclick = () => { E.modo = b.dataset.modo; E.ore = E.ore || 2; const y = scrollY; ferCalVista(E); scrollTo(0, y) });
  document.querySelectorAll("[data-o]").forEach(b => b.onclick = () => { E.ore = +b.dataset.o; const y = scrollY; ferCalVista(E); scrollTo(0, y) });
  document.querySelectorAll("[data-mm]").forEach(b => b.onclick = () => { const [y, mm] = E.mese.split("-").map(Number), d = new Date(y, mm - 1 + (+b.dataset.mm), 1); E.mese = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`; ferCalVista(E) });
  $("frInvia").onclick = async () => {
    if (!(await conferma(E.id ? "Inviare la rettifica? La richiesta torna in autorizzazione." : "Inviare la richiesta? Chi autorizza riceverà la notifica.", E.id ? "Invia la rettifica" : "Richiedi", "Annulla"))) return;
    const b = $("frInvia"); b.disabled = true;
    try { const r = await api("app_ferie_salva", { body: { id: E.id || 0, giorni: sel.map(k => ({ data: k, tipo: E.sel[k].tipo, ore: E.sel[k].ore })), note: E.note || "" } });
      S.ferEd = null; vista(`<div class="card centro"><div class="fatto">✅</div><h1>${esc(t("Richiesta {n} inviata", { n: r.numero }))}</h1><p>${esc(t("Riceverai una notifica quando sarà autorizzata."))}</p><button class="big" id="ok">OK</button></div>`, "ferieOk");
      $("ok").onclick = () => ferDocVista(r.id, ferieVista); aggiorna() }
    catch (x) { alert(x instanceof ErrRete ? "Per le ferie serve la rete: riprova quando c'è campo." : x.message); b.disabled = false }
  };
}
function ferRigaHtml(r, conNome) { return `<button class="scelta" data-fr="${r.id}"><b>${conNome ? esc(r.dipendente) + " · " : ""}${esc(r.numero)}</b> ${ferPill(r.stato)}<span class="nota no-tr">${esc(r.testo)}</span></button>` }
async function ferMieVista() {
  const D = S.fer || await ferDati(); if (!D) return home();
  vista(`<div class="card">${indietro(ferieVista)}<h1>Le mie richieste</h1>${(D.miei || []).map(r => ferRigaHtml(r)).join("") || `<p class="nota">Nessuna richiesta.</p>`}</div>`, "ferieMie");
  legaIndietro(ferieVista); document.querySelectorAll("[data-fr]").forEach(b => b.onclick = () => ferDocVista(+b.dataset.fr, ferMieVista));
}
async function ferDaVista() {
  const D = await ferDati(); if (!D) return home();
  vista(`<div class="card">${indietro(ferieVista)}<h1>Da autorizzare</h1>${(D.daAutorizzare || []).map(r => ferRigaHtml(r, true)).join("") || `<p class="nota">Nessuna richiesta da autorizzare.</p>`}</div>`, "ferieDa");
  legaIndietro(ferieVista); document.querySelectorAll("[data-fr]").forEach(b => b.onclick = () => ferDocVista(+b.dataset.fr, ferDaVista));
}
async function ferDocVista(id, torna) {
  torna = torna || ferieVista; let R;
  try { R = await api("app_ferie_doc", { q: "&id=" + id }) } catch (x) { alert(x instanceof ErrRete ? "Per le ferie serve la rete: riprova quando c'è campo." : x.message); return torna() }
  const sov = R.stessoRuolo.filter(x => x.sovrapposti);
  vista(`<div class="card">${indietro(torna)}<h1 class="no-tr">${esc(R.numero)}</h1><p><b class="no-tr">${esc(R.dipendente)}</b> ${ferPill(R.stato)}</p>
    <p class="nota">${esc(R.stato === "richiesta" ? t("In attesa: {p}", { p: R.flusso[R.passo - 1] ? R.flusso[R.passo - 1].nome : "" }) : "")}</p>
    ${R.giorni.map(g => `<div class="riga"><span>${esc(dataTesto(g.data))}</span><b>${g.tipo === "ferie" ? esc(t("ferie")) : esc(t("permesso {o} ore", { o: ferOreT(g.ore) }))}</b></div>`).join("")}
    ${R.note ? `<p class="nota no-tr">📝 ${esc(R.note)}</p>` : ""}</div>
    ${R.puoAutorizzare ? `<div class="card"><h2>${esc(t("Colleghi con lo stesso ruolo"))}${R.ruolo ? ` <span class="nota no-tr">(${esc(R.ruolo)})</span>` : ""}</h2>
      ${sov.length ? `<p class="avv"><b>${esc(t("Negli stessi giorni:"))}</b></p>` : `<p class="ok">${esc(t("Nessun collega con lo stesso ruolo è in ferie in quei giorni."))}</p>`}
      ${R.stessoRuolo.map(x => `<div class="riga"><span class="no-tr"><b>${esc(x.dipendente)}</b><br><span class="nota">${esc(x.testo)}</span></span>${x.sovrapposti ? `<b class="avv">${esc(t("{n} giorni in comune", { n: x.sovrapposti }))}</b>` : `<span class="nota">${esc(t(FER_STATO[x.stato]))}</span>`}</div>`).join("")}
      <label>Note (obbligatorie se rifiuti)</label><textarea id="frN" rows="2"></textarea>
      <button class="big verde" id="frOk">✔ <span>Autorizza</span></button><button class="big rosso" id="frNo">✖ <span>Rifiuta</span></button></div>` : ""}
    ${R.puoRettificare || R.puoAnnullare ? `<div class="card">${R.puoRettificare ? `<button class="big chiaro" id="frR">✏️ <span>Rettifica richiesta</span></button>` : ""}${R.puoAnnullare ? `<button class="btn rosso" id="frX">Annulla la richiesta</button>` : ""}</div>` : ""}
    <div class="card"><h2>Storico</h2>${R.eventi.map(e => `<div class="riga"><span class="nota">${esc(new Date(e.quando.replace(" ", "T") + "Z").toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }))}</span><span>${esc(t({ richiesta: "Richiesta", rettifica: "Rettifica", approva: "Autorizzata", rifiuta: "Rifiutata", annulla: "Annullata" }[e.azione]))}${e.note ? `<br><span class="nota no-tr">${esc(e.note)}</span>` : ""}</span></div>`).join("")}</div>`, "ferieDoc");
  legaIndietro(torna);
  const az = async (azione, msg, si) => {
    const note = ($("frN") || {}).value || ""; if (azione === "rifiuta" && !note.trim()) { alert("Scrivi il motivo del rifiuto nelle note."); $("frN").focus(); return }
    if (!(await conferma(msg, si, "Annulla"))) return;
    try { const r = await api("app_ferie_azione", { body: { id, azione, note } }); alert(azione === "approva" && r.stato === "richiesta" ? t("Autorizzata per il tuo passo: ora tocca al passo successivo.") : { approva: "Richiesta autorizzata.", rifiuta: "Richiesta rifiutata.", annulla: "Richiesta annullata." }[azione]); S.fer = null; aggiorna(); torna() }   // 1.13.1: si torna all'elenco (senza riaprire la richiesta già decisa)
    catch (x) { alert(x instanceof ErrRete ? "Per le ferie serve la rete: riprova quando c'è campo." : x.message) }
  };
  const on = (k, f) => { const b = $(k); if (b) b.onclick = f };
  on("frOk", () => az("approva", "Autorizzare la richiesta?", "Autorizza")); on("frNo", () => az("rifiuta", "Rifiutare la richiesta?", "Rifiuta")); on("frX", () => az("annulla", "Annullare la richiesta? I giorni tornano liberi.", "Annulla la richiesta"));
  on("frR", async () => { if (!S.fer) await ferDati(); const sel = {}; R.giorni.forEach(g => sel[g.data] = { tipo: g.tipo, ore: g.ore }); ferCalVista({ id: R.id, numero: R.numero, modo: R.giorni.some(g => g.tipo === "ferie") ? "ferie" : "permesso", ore: 2, sel, note: R.note, mese: (R.giorni[0] || { data: oggiIso() }).data.slice(0, 7) }) });
}
/* notifiche (ferie autorizzate, richieste da autorizzare…) */
async function notificheVista() {
  let N; try { N = (await api("app_notifiche")).notifiche } catch (x) { alert(x instanceof ErrRete ? "Serve la rete." : x.message); return home() }
  vista(`<div class="card">${indietro()}<h1>🔔 <span>Notifiche</span></h1>${N.map(n => `<button class="scelta" data-nt="${n.id}" style="${n.letta ? "" : "border-color:#0f4c5c;background:#e1eef1"}"><b class="no-tr">${esc(n.testo.split("\n")[0])}</b><span class="nota no-tr">${esc(n.testo.split("\n").slice(1).join(" "))}</span><span class="nota">${esc(new Date(n.ts.replace(" ", "T") + "Z").toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }))}</span></button>`).join("") || `<p class="nota">Nessuna notifica.</p>`}</div>`, "notifiche");
  legaIndietro();
  api("app_notifiche_lette", { body: { tutte: 1 } }).then(() => { if (S.stato) S.stato.notificheNuove = 0 }).catch(() => { });
  document.querySelectorAll("[data-nt]").forEach(b => b.onclick = () => { const n = N.find(x => x.id === +b.dataset.nt), m = n && (n.link || "").match(/^#ferie\/(\d+)$/); if (m && ha("ferie")) ferDocVista(+m[1], notificheVista) });
}

/* ---------------- organigramma (1.9.0): aziendale, della sicurezza delle proprie aree, nomine ---------------- */
async function orgVista(sel) {
  vista(`<div class="card">${indietro()}<h1>Organigramma</h1><div id="orgc"><div class="giro"></div></div></div>`, "organigramma"); legaIndietro();
  let D = await kv("org");
  if (S.online !== false) try { D = await api("app_organigramma"); await kv("org", D) } catch (x) { if (!D) { $("orgc").innerHTML = `<p class="nota">${esc(t(x instanceof ErrRete ? "Serve la rete per scaricare l'organigramma la prima volta." : x.message))}</p>`; return } }
  if (S.schermata !== "organigramma" || !D) return;
  const tabs = [...D.schemi.map(s => ({ k: "s" + s.id, nome: s.tipo === "aziendale" ? t("Aziendale") : "🦺 " + s.area, s })), { k: "nom", nome: t("Nomine") }];
  const cur = tabs.find(x => x.k === sel) || tabs[0];
  const pers = p => `<div class="org-p">${p.responsabile ? "★ " : ""}<span class="no-tr">${esc(p.nome)}</span>${p.mansione ? ` <span class="nota no-tr">· ${esc(p.mansione)}</span>` : ""}${p.esterno ? ` <span class="nota">(${esc(t("esterno"))})</span>` : ""}</div>`;
  const albero = (S2, pid, liv) => S2.nodi.filter(n => n.padreId === pid).sort((a, b) => a.ordine - b.ordine).map(n => `<div class="org-n" style="margin-left:${Math.min(liv, 6) * 14}px;border-left-color:${n.tipo === "ruolo" ? "#c46a00" : "#0f4c5c"}">
      <b class="no-tr">${n.tipo === "ruolo" ? "🦺 " : "🏢 "}${esc(n.nome)}</b>${n.persone.map(pers).join("")}${n.daNomine.map(p => `<div class="org-p"><i class="no-tr">${esc(p.nome)}</i>${p.esterno ? ` <span class="nota">(${esc(t("esterno"))})</span>` : ""}</div>`).join("")}</div>${albero(S2, n.id, liv + 1)}`).join("");
  let h = `<div class="tabs-org">${tabs.map(x => `<button class="btn ${x.k === cur.k ? "" : "chiaro"} piccolo" data-orgt="${x.k}">${esc(x.nome)}</button>`).join("")}</div>`;
  if (cur.k === "nom") h += D.nomine.length ? D.nomine.map(n => `<div class="org-n" style="border-left-color:#0f4c5c"><b class="no-tr">${esc(n.tipo)}</b><div class="org-p no-tr">${esc(n.persona)}${n.esterno ? ` <span class="nota">(${esc(t("esterno"))}${n.qualifica ? " · " + esc(n.qualifica) : ""})</span>` : ""}</div>
      <div class="nota">${n.ambito === "azienda" ? esc(t("tutta l'azienda")) : `<span class="no-tr">${n.aree.map(a => esc(a.nome)).join(", ")}</span>`}${n.scadenza ? " · " + esc(t("scade il {data}", { data: n.scadenza.split("-").reverse().join("/") })) : ""}</div></div>`).join("") : `<p class="nota">${esc(t("Nessuna nomina."))}</p>`;
  else h += cur.s.nodi.length ? albero(cur.s, 0, 0) : `<p class="nota">${esc(t("Organigramma ancora vuoto."))}</p>`;
  h += `<p class="nota" style="margin-top:10px">★ ${esc(t("responsabile"))} · <i>${esc(t("in corsivo: dalla nomina"))}</i></p>`;
  const box = $("orgc"); box.innerHTML = h; traduci(box);
  box.querySelectorAll("[data-orgt]").forEach(b => b.onclick = () => orgVista(b.dataset.orgt));
}

/* ---------------- note spese (1.12.0): spesa con foto del documento e della ricevuta del POS, posizione al salvataggio, invio del mese, chiarimenti ---------------- */
const NS_EUR = v => (Math.round((+v || 0) * 100) / 100).toLocaleString("it-IT", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + " €";
const NS_ES_CL = { da_verificare: "", ok: "ok", chiarimento: "avv", rifiutata: "ko" };
async function nsDati() { try { S.ns = await api("app_ns"); await kv("ns", S.ns) } catch (x) { if (!(x instanceof ErrRete)) { alert(x.message); return null } S.ns = S.ns || await kv("ns") } return S.ns }
/* v223: pernotti: il capo cantiere chiede dove far dormire la squadra (zona, persone, per quale lavoro o corso/visita); la direzione autorizza; si vede dove è stato prenotato */
const PER_STATI = { bozza: "In compilazione", in_autorizzazione: "Da autorizzare", confermato: "Autorizzata, da prenotare", parziale: "Prenotata in parte", evaso: "Prenotata", rifiutato: "Rifiutata", annullato: "Annullata" };
const perPill = st => `<span class="pill ${{ evaso: "ok", rifiutato: "ko", in_autorizzazione: "avv", confermato: "avv", parziale: "avv" }[st] || ""}">${esc(t(PER_STATI[st] || st))}</span>`;
const perGg = d => d ? `${d.slice(8, 10)}/${d.slice(5, 7)}` : "";
const perErr = x => alert(x instanceof ErrRete ? t("Per i pernotti serve la rete: riprova quando c'è campo.") : x.message);
async function perDati() { try { S.per = await api("app_pernotti"); return S.per } catch (x) { perErr(x); return null } }
async function perVista() {
  vista(`<div class="card centro"><div class="giro"></div></div>`, "pernotti");
  const D = await perDati(); if (!D) return home(); const nDa = D.daAutorizzare.length;
  vista(`<div class="card">${indietro()}<h1>🛏️ <span>Pernotti</span></h1></div>
    ${D.puoProporre ? `<button class="big verde" id="peN"><span>➕</span> Chiedi un pernotto<small>${esc(t("zona, persone, per quale lavoro"))}</small></button>` : ""}
    ${nDa ? `<div class="card"><h2>Da autorizzare</h2>${D.daAutorizzare.map(r => perRiga(r)).join("")}</div>` : ""}
    <div class="card"><h2>Le mie richieste</h2>${D.mie.map(r => perRiga(r)).join("") || `<p class="nota">Nessuna richiesta.</p>`}</div>`, "pernotti");
  legaIndietro(); const b = $("peN"); if (b) b.onclick = () => perNuovaVista({ zona: "", dal: oggiIso(), al: "", motivo: "odl", motivoId: 0, motivoNome: "", persone: [], note: "" });
  document.querySelectorAll("[data-pe]").forEach(x => x.onclick = () => perDocVista(+x.dataset.pe));
}
function perRiga(r) { return `<button class="scelta" data-pe="${r.id}"><b class="no-tr">${esc(r.zona)}</b> ${perPill(r.stato)}<span class="nota no-tr">${esc(r.numero)} · ${perGg(r.dal)} → ${perGg(r.al)} · ${r.persone.length} ${esc(t(r.persone.length === 1 ? "persona" : "persone"))}${r.motivo ? " · " + esc(r.motivo) : ""}</span></button>` }
function perNuovaVista(E) {
  S.perEd = E; const M = [["odl", "ODL"], ["att", "Attuativo"], ["aq", "Accordo quadro"], ["cantieri", "Cantiere"], ["eventi", "Corso o visita medica"]];
  vista(`<div class="card">${indietro(perVista)}<h1>${E.id ? "Modifica la richiesta" : "Chiedi un pernotto"}</h1>
    <label>Zona (dove serve dormire)</label><input id="peZ" value="${esc(E.zona)}" placeholder="${esc(t("es. Rimini sud, vicino al casello"))}">
    <label>Prima notte</label><input type="date" id="peDal" value="${E.dal}"><label>Partenza (giorno in cui si va via)</label><input type="date" id="peAl" value="${E.al}">
    <label>Per</label><select id="peM">${M.map(([k, l]) => `<option value="${k}" ${E.motivo === k ? "selected" : ""}>${esc(t(l))}</option>`).join("")}</select>
    ${E.motivoId ? `<div class="riga"><b class="no-tr">${esc(E.motivoNome)}</b><button class="btn chiaro" id="peMx" style="flex:0 0 auto;width:auto;padding:6px 14px">✕</button></div>` : `<input type="search" id="peMq" placeholder="${esc(t("cerca codice o descrizione"))}"><div id="peMr"></div>`}</div>
    <div class="card"><h2>Persone</h2>${E.persone.map((p, i) => `<div class="riga"><span class="no-tr">${esc(p.nome)}</span><button class="btn chiaro" data-px="${i}" style="flex:0 0 auto;width:auto;padding:6px 14px">✕</button></div>`).join("") || `<p class="nota">${esc(t("Aggiungi chi deve dormire fuori."))}</p>`}
    <input type="search" id="pePq" placeholder="${esc(t("cerca la persona"))}"><div id="pePr"></div>
    <label>Note (facoltative)</label><textarea id="peNo" rows="2">${esc(E.note)}</textarea>
    <button class="big verde" id="peInvia">Invia alla direzione</button></div>`, "pernottoNuovo");
  legaIndietro(perVista);
  const leggi = () => { E.zona = $("peZ").value; E.dal = $("peDal").value; E.al = $("peAl").value; E.note = $("peNo").value };
  $("peM").onchange = e => { leggi(); E.motivo = e.target.value; E.motivoId = 0; perNuovaVista(E) };
  const mx = $("peMx"); if (mx) mx.onclick = () => { leggi(); E.motivoId = 0; perNuovaVista(E) };
  document.querySelectorAll("[data-px]").forEach(b => b.onclick = () => { leggi(); E.persone.splice(+b.dataset.px, 1); perNuovaVista(E) });
  const cerca = (inp, box, cosa, scegli) => { let tm; inp.oninput = () => { clearTimeout(tm); const q = inp.value.trim(); tm = setTimeout(async () => { if (q.length < 2 && cosa !== "eventi") { box.innerHTML = ""; return }
    try { const L = (await api("app_al_cerca", { q: `&cosa=${cosa}&q=${encodeURIComponent(q)}` })).risultati; box.innerHTML = L.map(x => `<button class="scelta" data-x="${x.id}"><span class="no-tr">${esc(x.nome)}</span></button>`).join("") || `<p class="nota">${esc(t("Nessun risultato"))}</p>`;
      box.querySelectorAll("[data-x]").forEach(b => b.onclick = () => { leggi(); scegli(+b.dataset.x, b.textContent); perNuovaVista(E) }) } catch (x) { box.textContent = x.message } }, 350) } };
  if ($("peMq")) cerca($("peMq"), $("peMr"), E.motivo, (id, n) => { E.motivoId = id; E.motivoNome = n });
  cerca($("pePq"), $("pePr"), "persone", (id, n) => { if (!E.persone.some(p => p.dipendenteId === id)) E.persone.push({ dipendenteId: id, nome: n }) });
  $("peInvia").onclick = async () => { leggi(); const k = { aq: "aqId", att: "attId", odl: "odlId", cantieri: "cantiereId", eventi: "eventoId" }[E.motivo];
    if (!(await conferma("Inviare la richiesta alla direzione?", "Invia", "Annulla"))) return; const b = $("peInvia"); b.disabled = true;
    try { const r = await api("app_pernotto_salva", { body: { id: E.id || 0, zona: E.zona, dal: E.dal, al: E.al, note: E.note, [k]: E.motivoId, persone: E.persone.map(p => ({ dipendenteId: p.dipendenteId })) } });
      S.perEd = null; vista(`<div class="card centro"><div class="fatto">✅</div><h1>${esc(t(r.stato === "in_autorizzazione" ? "Richiesta inviata alla direzione" : "Richiesta autorizzata"))}</h1><p>${esc(t("La control room prenota e riceverai dove dormire."))}</p><button class="big" id="ok">OK</button></div>`, "pernottoOk");
      $("ok").onclick = () => perDocVista(r.id) } catch (x) { perErr(x); b.disabled = false } };
}
async function perDocVista(id) {
  if (!S.per) await perDati(); const R = [...(S.per?.mie || []), ...(S.per?.daAutorizzare || [])].find(r => r.id === id); if (!R) { await perDati(); return perVista() }
  vista(`<div class="card">${indietro(perVista)}<h1 class="no-tr">${esc(R.zona)}</h1><p>${perPill(R.stato)} <span class="nota no-tr">${esc(R.numero)}</span></p>
    <div class="riga"><span>Notti</span><b>${perGg(R.dal)} → ${perGg(R.al)}</b></div>${R.motivo ? `<div class="riga"><span>Per</span><b class="no-tr">${esc(R.motivo)}</b></div>` : ""}<div class="riga"><span>Chiesta da</span><b class="no-tr">${esc(R.propostaDa)}</b></div>
    ${R.note ? `<p class="nota no-tr">📝 ${esc(R.note)}</p>` : ""}</div>
    <div class="card"><h2>Persone</h2>${R.persone.map(p => `<div class="riga"><span class="no-tr">${esc(p.nome)}</span><b>${perGg(p.dal)} → ${perGg(p.al)}${p.prenotate >= p.notti ? " ✅" : ""}</b></div>`).join("")}</div>
    ${R.prenotazioni.map(p => `<div class="card"><h2>${p.aziendale ? "🏠" : "🏨"} <span class="no-tr">${esc(p.struttura)}</span></h2>${p.indirizzo ? `<p class="no-tr">${esc(p.indirizzo)}</p>` : ""}
      ${p.lat != null ? `<a class="btn chiaro" href="https://www.google.com/maps/search/?api=1&query=${p.lat},${p.lon}" target="_blank" rel="noopener">📍 ${esc(t("Mappa"))}</a>` : p.indirizzo ? `<a class="btn chiaro" href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(p.struttura + " " + p.indirizzo)}" target="_blank" rel="noopener">📍 ${esc(t("Mappa"))}</a>` : ""}
      ${p.telefono ? ` <a class="btn chiaro" href="tel:${esc(p.telefono.replace(/\s/g, ""))}">☎ ${esc(p.telefono)}</a>` : ""}${p.riferimento ? `<div class="riga"><span>Prenotazione</span><b class="no-tr">${esc(p.riferimento)}</b></div>` : ""}
      ${p.righe.map(r => `<div class="riga"><span class="no-tr">${esc(r.nome)}</span><b>${perGg(r.dal)} → ${perGg(r.al)}</b></div>`).join("")}</div>`).join("")}
    ${R.puoDecidere && R.stato === "in_autorizzazione" ? `<div class="card"><label>Note (obbligatorie se rifiuti)</label><textarea id="peDn" rows="2"></textarea><button class="big verde" id="peOk">✔ <span>Autorizza</span></button><button class="big rosso" id="peNo">✖ <span>Rifiuta</span></button></div>` : ""}
    ${["bozza", "in_autorizzazione", "rifiutato"].includes(R.stato) && S.per.puoProporre && S.per.mie.some(r => r.id === id) ? `<div class="card"><button class="big chiaro" id="peMod">✏️ <span>Modifica la richiesta</span></button></div>` : ""}
    <div class="card"><h2>Storico</h2>${R.storico.map(e => `<div class="riga"><span class="nota">${esc(new Date(e.quando.replace(" ", "T") + "Z").toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" }))}</span><span class="no-tr">${esc(e.utente)} · ${esc(t({ proponi: "richiesta", approva: "autorizzata", rifiuta: "rifiutata" }[e.azione] || e.azione))}${e.nota ? " · " + esc(e.nota) : ""}</span></div>`).join("")}</div>`, "pernotto");
  legaIndietro(perVista);
  const dec = async (azione, msg, si) => { const nota = $("peDn").value; if (azione === "rifiuta" && !nota.trim()) { alert(t("Scrivi il motivo del rifiuto nelle note.")); return }
    if (!(await conferma(msg, si, "Annulla"))) return;
    try { await api("app_pernotto_decidi", { body: { id, azione, nota } }); await perDati(); aggiorna(); perDocVista(id) } catch (x) { perErr(x) } };
  const on = (k, f) => { const b = $(k); if (b) b.onclick = f };
  on("peOk", () => dec("approva", "Autorizzare il pernotto? La control room riceve l'avviso e prenota.", "Autorizza")); on("peNo", () => dec("rifiuta", "Rifiutare la richiesta?", "Rifiuta"));
  on("peMod", () => { const mk = R.aqId ? ["aq", R.aqId] : R.attId ? ["att", R.attId] : R.odlId ? ["odl", R.odlId] : R.cantiereId ? ["cantieri", R.cantiereId] : ["eventi", R.eventoId];
    perNuovaVista({ id: R.id, zona: R.zona, dal: R.dal, al: R.al, note: R.note, motivo: mk[0], motivoId: mk[1], motivoNome: R.motivo, persone: R.persone.map(p => ({ dipendenteId: p.dipendenteId, nome: p.nome })) }) });
}
/* v230 (1.14.0): PEC assegnate dallo smistatore: elenco, lettura, allegati (letti dalla casella), riscontro, richiesta di risposta con la bozza */
const pecErr = x => alert(x instanceof ErrRete ? t("Per le PEC serve la rete: riprova quando c'è campo.") : x.message);
async function pecVista() {
  vista(`<div class="card centro"><div class="giro"></div></div>`, "pec");
  let D; try { D = await api("app_pec") } catch (x) { pecErr(x); return home() }
  vista(`<div class="card">${indietro()}<h1>📨 <span>PEC</span></h1><p class="nota">${esc(t("Le PEC che ti sono state assegnate."))}</p></div>
    <div class="card">${D.righe.map(r => `<button class="scelta" data-pe="${r.id}" style="${r.letta === 0 ? "border-color:#0f4c5c" : ""}"><b class="no-tr">${r.letta === 0 ? "● " : ""}${esc(r.oggetto || "(senza oggetto)")}</b>
      <span class="nota no-tr">${esc(r.verso === "E" ? "↓ " + (r.mittenteNome || r.mittente) : "↑ " + (r.destinatari || []).join(", "))} · ${esc(new Date(r.data.replace(" ", "T") + "Z").toLocaleDateString("it-IT"))} · ${esc(r.numero)}${r.nAllegati ? " · 📎 " + r.nAllegati : ""}</span></button>`).join("") || `<p class="nota">${esc(t("Nessuna PEC."))}</p>`}</div>`, "pec");
  legaIndietro(); document.querySelectorAll("[data-pe]").forEach(b => b.onclick = () => pecDocVista(+b.dataset.pe));
}
async function pecDocVista(id) {
  let x; try { x = (await api("app_pec_doc", { q: "&id=" + id })).pec } catch (e) { pecErr(e); return pecVista() }
  const m = x.mio || {};
  vista(`<div class="card">${indietro(pecVista)}<h1 class="no-tr">${esc(x.oggetto || "(senza oggetto)")}</h1>
    <div class="riga"><span>${x.verso === "E" ? "Da" : "A"}</span><b class="no-tr">${esc(x.verso === "E" ? (x.mittenteNome || x.mittente) : x.destinatari.join(", "))}</b></div>
    <div class="riga"><span>Data</span><b>${esc(new Date(x.data.replace(" ", "T") + "Z").toLocaleString("it-IT", { dateStyle: "short", timeStyle: "short" }))}</b></div>
    <div class="riga"><span>Numero</span><b class="no-tr">${esc(x.numero)}</b></div>
    ${m.riscontroEntro ? `<div class="riga"><span>Riscontro entro</span><b>${esc(dataTesto(m.riscontroEntro))}</b></div>` : ""}
    ${x.note ? `<p class="no-tr">📝 ${esc(x.note)}</p>` : ""}</div>
    <div class="card"><div class="no-tr" style="white-space:pre-wrap">${esc(x.testo || "")}</div></div>
    ${x.allegati.length ? `<div class="card"><h2>Allegati</h2>${x.allegati.map(a => `<button class="scelta" data-pa="${a.i}"><b class="no-tr">📎 ${esc(a.nome)}</b></button>`).join("")}</div>` : ""}
    <div class="card">${m.riscontroIl ? `<p class="ok">✅ ${esc(t("Riscontro dato"))}${m.riscontroNota ? ": " + esc(m.riscontroNota) : ""}</p>` : `<label>Nota del riscontro (facoltativa)</label><input id="peRn"><button class="big verde" id="peRisc">✔ <span>Riscontro dato</span></button>`}
      <button class="big chiaro" id="peChiedi">✍ <span>Chiedi di rispondere</span></button></div>`, "pecDoc");
  legaIndietro(pecVista);
  document.querySelectorAll("[data-pa]").forEach(b => b.onclick = async () => { const a = x.allegati.find(z => z.i === +b.dataset.pa);
    try { vista(`<div class="card centro"><h2>${esc(t("Scarico l'allegato…"))}</h2><div class="giro"></div></div>`); const r = await api("app_pec_allegato", { q: `&id=${id}&i=${a.i}`, tempo: 90000 });
      apriFile({ nome: a.nome, mime: r.headers.get("Content-Type") || a.mime, blob: await r.blob() }, a, "pec-" + id + "-" + a.i, () => pecDocVista(id)) } catch (e) { pecErr(e); pecDocVista(id) } });
  const on = (k, f) => { const b = $(k); if (b) b.onclick = f };
  on("peRisc", async () => { try { await api("app_pec_riscontro", { body: { id, nota: $("peRn").value } }); aggiorna(); pecDocVista(id) } catch (e) { pecErr(e) } });
  on("peChiedi", () => { vista(`<div class="card">${indietro(() => pecDocVista(id))}<h1>Chiedi di rispondere</h1><p class="nota">${esc(t("Scrivi la bozza: lo smistatore la controlla e invia la PEC."))}</p>
      <textarea id="peBz" rows="8"></textarea><button class="big verde" id="peInv">Invia allo smistatore</button></div>`, "pecChiedi"); legaIndietro(() => pecDocVista(id));
    $("peInv").onclick = async () => { const tx = $("peBz").value.trim(); if (!tx) { alert(t("Scrivi la bozza della risposta.")); return }
      try { await api("app_pec_chiedi", { body: { id, testo: tx } }); alert(t("Richiesta inviata allo smistatore.")); pecDocVista(id) } catch (e) { pecErr(e) } } });
}
async function nsVista() {
  vista(`<div class="card centro"><div class="giro"></div></div>`, "ns");
  const D = await nsDati(); if (!D) return home();
  const coda = (await DB.tutti("coda")).filter(x => x.tipo === "spesa");
  let h = `<div class="card">${indietro()}<h1>Note spese</h1><button class="big verde" id="nsN"><span>➕</span> Nuova spesa<small>${esc(t("foto dello scontrino e del pagamento"))}</small></button>
    <p class="nota">${esc(t("Solo pagamenti elettronici (carta personale o aziendale). Registra la spesa appena la fai: il telefono salva anche la posizione."))}</p></div>`;
  if (coda.length) h += `<div class="card"><h2>${esc(t("Da inviare"))}</h2>${coda.map(x => `<div class="riga"><span>${esc(x.cat || "")} · ${esc((x.dati.dataSpesa || "").replace("T", " "))}</span><b>${NS_EUR(x.dati.importo || 0)}</b></div>${x.stato === "errore" ? `<p class="ko">${esc(t(x.errore || ""))} <button class="btn chiaro" data-nsdel="${x.uuid}">${esc(t("Togli"))}</button></p>` : ""}`).join("")}
    <p class="nota">${S.online ? esc(t("Invio in corso…")) : esc(t("Partono da sole appena c'è rete."))}</p></div>`;
  for (const n of D.note || []) {
    const tot = n.righe.reduce((a, r) => a + r.importo, 0), ch = n.righe.filter(r => r.esito === "chiarimento");
    h += `<div class="card"><h2>${esc(t(n.meseTxt))} <small class="nota">${esc(n.numero)}</small></h2>
      <p><b>${esc(t({ bozza: "In compilazione", in_autorizzazione: "Inviata all'amministrazione", confermato: "Approvata", parziale: "Approvata", evaso: "Approvata" }[n.stato] || n.stato))}</b>${n.rimborsataIl ? ` · ${esc(t("rimborsata in busta"))}` : ""} · ${NS_EUR(tot)}</p>
      ${n.righe.map(r => `<div class="nsr ${NS_ES_CL[r.esito]}"><div class="riga"><span>${esc(r.icona)} ${esc(r.categoria)}<br><small class="nota">${esc(r.dataSpesa.slice(8, 10) + "/" + r.dataSpesa.slice(5, 7) + " " + r.dataSpesa.slice(11, 16))}${r.esercente ? " · " + esc(r.esercente) : ""}</small></span><b>${NS_EUR(r.importo)}</b></div>
        ${r.esito !== "da_verificare" ? `<p class="${NS_ES_CL[r.esito]}">${esc(t(D.esiti[r.esito]))}${r.esitoNota ? ": " + esc(r.esitoNota) : ""}</p>` : ""}${r.eccedenza > 0 ? `<p class="avv">${esc(t("Oltre il limite di {e}", { e: NS_EUR(r.eccedenza) }))}</p>` : ""}
        ${r.esito === "chiarimento" ? `<textarea data-nsrisp="${r.id}" rows="2" placeholder="${esc(t("Scrivi la risposta"))}"></textarea><button class="btn" data-nsinv="${r.id}">${esc(t("Invia la risposta"))}</button>` : ""}
        ${n.stato === "bozza" && r.esito === "da_verificare" ? `<button class="btn chiaro" data-nsel="${r.id}">🗑 ${esc(t("Elimina"))}</button>` : ""}</div>`).join("")}
      ${n.stato === "bozza" && n.righe.length ? `<button class="big" data-nsinvia="${n.id}">${esc(t("Invia all'amministrazione"))}</button><p class="nota">${esc(t("Invia la nota a fine mese (o prima). Consegna gli originali in ufficio."))}</p>` : ""}
      ${ch.length ? `<p class="avv">${esc(t(ch.length === 1 ? "1 spesa con un chiarimento da dare" : "{n} spese con un chiarimento da dare", { n: ch.length }))}</p>` : ""}</div>`;
  }
  if (!(D.note || []).length && !coda.length) h += `<div class="card"><p class="nota">${esc(t("Nessuna spesa negli ultimi mesi."))}</p></div>`;
  vista(h, "ns"); legaIndietro();
  $("nsN").onclick = () => { S.nsEd = { foto: [], pag: [], dati: { dataSpesa: nsOra(), metodo: "carta_personale", documento: "scontrino", commensali: 1 } }; nsCategoriaVista() };
  document.querySelectorAll("[data-nsdel]").forEach(b => b.onclick = async () => { if (!confirm(t("Togliere la spesa non inviata?"))) return; await DB.del("coda", b.dataset.nsdel); S.coda = await DB.tutti("coda"); nsVista() });
  const az = async (body, ok) => { try { await api("app_ns_azione", { body }); if (ok) alert(t(ok)); nsVista() } catch (x) { alert(x instanceof ErrRete ? t("Serve la rete: riprova quando c'è campo.") : x.message) } };
  document.querySelectorAll("[data-nsel]").forEach(b => b.onclick = () => { if (confirm(t("Eliminare la spesa?"))) az({ azione: "elimina", rigaId: +b.dataset.nsel }) });
  document.querySelectorAll("[data-nsinv]").forEach(b => b.onclick = () => { const v = document.querySelector(`[data-nsrisp="${b.dataset.nsinv}"]`).value.trim(); if (!v) return; az({ azione: "risposta", rigaId: +b.dataset.nsinv, risposta: v }, "Risposta inviata") });
  document.querySelectorAll("[data-nsinvia]").forEach(b => b.onclick = () => { if (confirm(t("Inviare la nota spese all'amministrazione? Dopo non potrai più aggiungere spese a questa nota."))) az({ azione: "invia", id: +b.dataset.nsinvia }, "Nota spese inviata") });
}
function nsOra() { const d = new Date(); d.setMinutes(d.getMinutes() - d.getTimezoneOffset()); return d.toISOString().slice(0, 16) }
function nsCategoriaVista() {
  const D = S.ns;
  vista(`<div class="card">${indietro(nsVista)}<h1>${esc(t("Che spesa è?"))}</h1><div class="griglia">${D.categorie.map(c => `<button class="big chiaro" data-nscat="${c.id}"><span class="ic">${esc(c.icona || "🧾")}</span>${esc(c.nome)}${c.limite ? `<small>${esc(t("max {l} {p}", { l: NS_EUR(c.limite), p: t(D.limitePer[c.limitePer]) }))}</small>` : ""}</button>`).join("")}</div></div>`, "nsCat");
  legaIndietro(nsVista);
  document.querySelectorAll("[data-nscat]").forEach(b => b.onclick = () => { S.nsEd.cat = D.categorie.find(c => c.id === +b.dataset.nscat); nsFormVista() });
}
function nsLeggi() { const E = S.nsEd, v = id => $(id) ? $(id).value : undefined; for (const [id, k] of [["nsD", "dataSpesa"], ["nsI", "importo"], ["nsE", "esercente"], ["nsP", "piva"], ["nsND", "numeroDoc"], ["nsC", "commensali"], ["nsO", "ospiti"], ["nsNo", "notti"], ["nsT", "targa"], ["nsL", "litri"], ["nsKm", "kmMezzo"], ["nsKp", "kmPercorsi"], ["nsK", "cantiereId"], ["nsDs", "descrizione"]]) if (v(id) !== undefined) E.dati[k] = v(id);
  document.querySelectorAll("[data-nsm]:checked").forEach(x => E.dati.metodo = x.value); document.querySelectorAll("[data-nsdoc]:checked").forEach(x => E.dati.documento = x.value) }
function nsFormVista() {
  const E = S.nsEd, D = S.ns, c = E.cat, X = E.dati, ha = k => c.campi.includes(k), km = c.tariffaKm != null;
  const fotoBox = (k, tit, nota) => `<h3>${esc(t(tit))}</h3>${nota ? `<p class="nota">${esc(t(nota))}</p>` : ""}<div class="foto">${E[k].map((f, i) => `<span class="fwrap"><img src="${URL.createObjectURL(f)}" alt=""><button class="btn chiaro" data-nsfx="${k}|${i}">✕</button></span>`).join("")}</div>
    ${E[k].length < 4 ? `<label class="big chiaro" style="color:#0f4c5c">📷 ${esc(t("Scatta una foto"))}<input type="file" data-nsf="${k}" accept="image/*" capture="environment" style="display:none"></label>` : ""}`;
  vista(`<div class="card">${indietro(nsCategoriaVista)}<h1>${esc(c.icona || "")} ${esc(c.nome)}</h1>${c.limite ? `<p class="nota">${esc(t("Limite: {l} {p}", { l: NS_EUR(c.limite), p: t(D.limitePer[c.limitePer]) }))}</p>` : ""}${c.note ? `<p class="nota">${esc(c.note)}</p>` : ""}
    <label>${esc(t("Data e ora della spesa"))}<input type="datetime-local" id="nsD" value="${esc(X.dataSpesa || "")}"></label>
    ${km ? `<label>${esc(t("Km percorsi"))}<input id="nsKp" inputmode="decimal" value="${esc(X.kmPercorsi || "")}"></label><p class="nota">${esc(t("Rimborso: {t} € al km", { t: String(c.tariffaKm).replace(".", ",") }))}</p>`
      : `<label>${esc(t("Importo pagato (€)"))}<input id="nsI" inputmode="decimal" value="${esc(X.importo || "")}" placeholder="0,00"></label>`}
    ${km ? "" : `<h3>${esc(t("Come hai pagato?"))}</h3>${Object.entries(D.metodi).map(([k, l]) => `<label class="opz"><input type="radio" name="nsm" data-nsm value="${k}" ${X.metodo === k ? "checked" : ""}> ${esc(t(l))}</label>`).join("")}
      <h3>${esc(t("Documento"))}</h3>${Object.entries(D.documenti).map(([k, l]) => `<label class="opz"><input type="radio" name="nsdoc" data-nsdoc value="${k}" ${X.documento === k ? "checked" : ""}> ${esc(t(l))}</label>`).join("")}`}
    <label>${esc(t(km ? "Percorso (da – a)" : "Esercente (ristorante, hotel, distributore…)"))}<input id="nsE" value="${esc(X.esercente || "")}" maxlength="120"></label>
    ${X.documento === "fattura" && !km ? `<label>${esc(t("Partita IVA del fornitore"))}<input id="nsP" inputmode="numeric" value="${esc(X.piva || "")}" maxlength="16"></label><label>${esc(t("Numero della fattura"))}<input id="nsND" value="${esc(X.numeroDoc || "")}" maxlength="40"></label>` : ""}
    ${ha("commensali") ? `<label>${esc(t("Quante persone (te compreso)"))}<input id="nsC" type="number" min="1" max="50" value="${esc(X.commensali || 1)}"></label>` : ""}
    ${ha("ospiti") ? `<label>${esc(t("Ospiti esterni (nomi e azienda), se ci sono"))}<input id="nsO" value="${esc(X.ospiti || "")}" maxlength="255"></label>` : ""}
    ${ha("notti") ? `<label>${esc(t("Notti"))}<input id="nsNo" type="number" min="1" max="60" value="${esc(X.notti || 1)}"></label>` : ""}
    ${ha("mezzo") ? `<label>${esc(t("Targa del mezzo"))}<input id="nsT" value="${esc(X.targa || "")}" style="text-transform:uppercase" maxlength="12"></label>` : ""}
    ${ha("litri") ? `<label>${esc(t("Litri"))}<input id="nsL" inputmode="decimal" value="${esc(X.litri || "")}"></label>` : ""}
    ${ha("km_mezzo") ? `<label>${esc(t("Km del contachilometri"))}<input id="nsKm" inputmode="numeric" value="${esc(X.kmMezzo || "")}"></label>` : ""}
    ${(D.cantieri || []).length ? `<label>${esc(t("Cantiere (se la spesa è per un cantiere)"))}<select id="nsK"><option value="">—</option>${D.cantieri.map(k => `<option value="${k.id}" ${+X.cantiereId === k.id ? "selected" : ""}>${esc(k.codice)} · ${esc(k.descrizione)}</option>`).join("")}</select></label>` : ""}
    <label>${esc(t("Note"))}<input id="nsDs" value="${esc(X.descrizione || "")}" maxlength="200"></label>
    ${km ? "" : fotoBox("foto", "Foto dello scontrino o della fattura", "")}${km || !c.fotoPagamento ? "" : fotoBox("pag", "Foto della ricevuta del pagamento (POS)", "Obbligatoria: la spesa è rimborsabile senza tasse solo se pagata con la carta.")}
    <button class="big verde" id="nsSalva">${esc(t("Salva la spesa"))}</button></div>`, "nsForm");
  legaIndietro(() => { nsLeggi(); nsCategoriaVista() });
  document.querySelectorAll("[data-nsdoc]").forEach(x => x.onchange = () => { nsLeggi(); nsFormVista() });
  document.querySelectorAll("[data-nsf]").forEach(x => x.onchange = async () => { const f = x.files[0]; if (!f) return; nsLeggi(); S.inCorso = true; E[x.dataset.nsf].push(await riduci(f)); S.inCorso = false; nsFormVista() });
  document.querySelectorAll("[data-nsfx]").forEach(b => b.onclick = () => { const [k, i] = b.dataset.nsfx.split("|"); nsLeggi(); E[k].splice(+i, 1); nsFormVista() });
  $("nsSalva").onclick = async () => {
    nsLeggi(); const X = E.dati, num = v => String(v || "").replace(",", ".");
    if (!X.dataSpesa) return alert(t("Indica data e ora della spesa."));
    if (km ? !(+num(X.kmPercorsi) > 0) : !(+num(X.importo) > 0)) return alert(t(km ? "Indica i km percorsi." : "Indica l'importo."));
    if (!km && !E.foto.length) return alert(t("Fotografa lo scontrino, la fattura o la ricevuta."));
    if (!km && c.fotoPagamento && X.documento !== "ricevuta" && !E.pag.length) return alert(t("Fotografa anche la ricevuta del pagamento con la carta (POS)."));
    if (ha("mezzo") && c.codice === "CAR" && !X.targa) return alert(t("Indica la targa del mezzo."));
    $("nsSalva").disabled = true; vista(`<div class="card centro"><h2>${esc(t("Salvo la spesa…"))}</h2><div class="giro"></div></div>`);
    const p = await posizione(15000);
    const dati = { ...X, categoriaId: c.id, importo: km ? "" : num(X.importo), kmPercorsi: num(X.kmPercorsi), litri: num(X.litri), registrataIl: new Date().toISOString(), dataSpesa: X.dataSpesa.replace("T", " "), ...(p ? { lat: p.lat, lon: p.lon, precisione: p.prec } : {}) };
    const ev = await accoda({ tipo: "spesa", quando: new Date().toISOString(), cat: c.nome, dati, fotoDoc: E.foto, fotoPag: E.pag }); S.nsEd = null;
    await sincronizza(); const e = S.esiti[ev.uuid];
    vista(`<div class="card centro">${e && e.ok ? `<div class="fatto ok">✔</div><h1>${esc(t("Spesa registrata"))}</h1>` : e ? `<div class="fatto ko">✖</div><h1>${esc(t("Non registrata"))}</h1><p class="ko">${esc(t(e.errore))}</p>` : `<div class="fatto avv">✔</div><h1>${esc(t("Salvata sul telefono"))}</h1><p class="avv">${esc(t("Verrà inviata da sola appena c'è rete."))}</p>`}
      ${p ? "" : `<p class="nota">${esc(t("Posizione non disponibile: l'amministrazione la verificherà."))}</p>`}<button class="big" id="ok">OK</button></div>`);
    $("ok").onclick = nsVista;
  };
}

/* ---------------- richieste d'acquisto con la ricerca degli articoli (1.17.0) ---------------- */
async function iaInfoApp() { if (S.iaInfo) return S.iaInfo; try { S.iaInfo = (await api("app_ia_info")).punti } catch (e) { S.iaInfo = {} } return S.iaInfo }
function iaBoxApp(p) {
  const x = (S.iaInfo || {})[p]; if (!x) return "";
  return `<details style="margin:8px 0;background:#eef6f8;border-radius:8px;padding:6px 10px"><summary><b>ⓘ Come funziona il pulsante 🤖</b></summary>
    <p><b>Cosa fa.</b> ${esc(x.cosa)}</p><p><b>Come funziona.</b> ${esc(x.come)}</p><p><b>Dati inviati.</b> ${esc(x.dati)}</p>
    <p class="nota">Parte solo se premi il pulsante · propone e non decide: scegli sempre tu · ${esc(x.modello)} · ogni uso è registrato.</p></details>`;
}
async function rdaVista(id) {
  vista(`<div class="card centro"><div class="giro"></div></div>`); let D;
  try { D = await api("app_rda", { q: id ? "&id=" + id : "" }); await iaInfoApp() } catch (e) { vista(`<div class="card">${indietro()}<p class="ko">${esc(e.message)}</p></div>`); legaIndietro(); return }
  S.rdaD = D;
  if (id && D.rda) {
    if (D.rda.modifica) return rdaForm(JSON.parse(JSON.stringify(D.rda)));
    const R = D.rda, q = v => esc(String(Math.round(v * 1000) / 1000).replace(".", ","));
    vista(`<div class="card">${indietro(() => rdaVista(), "◀ Richieste")}<h1>RdA ${esc(R.numero)}</h1><p><span class="pill ${rdaPill(R.stato)}">${esc(D.stati[R.stato] || R.stato)}</span></p><p><b>${esc(R.oggetto)}</b>${R.cantiere ? `<br><span class="nota">${esc(R.cantiere)}</span>` : ""}${R.dataEsecuzione ? `<br><span class="nota">per il ${esc(solData(R.dataEsecuzione))}</span>` : ""}</p>
      <p class="rdora">${rdaOra(R)}</p>${rdaTappeApp(R)}
      <h3>Articoli</h3>
      ${R.righe.map((x, i) => { const dp = (R.disponibili || [])[i]; return `<div class="riga"><span>${esc(x.descrizione)}${x.articolo ? `<br><span class="nota">${esc(x.articolo)}</span>` : ""}${dp != null ? `<br><span class="nota">${dp > 0 ? `pronta in magazzino ${q(dp)}` : "non in magazzino"}${x.qta - dp > 0.0005 ? ` · da acquistare ${q(x.qta - dp)}` : ""}</span>` : ""}</span><b>${q(x.qta)} ${esc(x.um || "")}</b></div>` }).join("")}
      ${R.modificaDopo ? `<button class="big chiaro" id="rdM">✏️ Modifica la richiesta</button><p class="nota">Puoi modificarla finché l'ufficio acquisti non chiede l'autorizzazione: l'ufficio viene avvisato di ogni modifica.</p>` : ""}
      ${(R.modifiche || []).length ? `<h3>Modifiche</h3>${R.modifiche.map(m => `<p class="nota">${esc(solData(String(m.ts).slice(0, 10)))} · <b>${esc({ aggiunta: "Riga aggiunta", modificata: "Riga modificata", tolta: "Riga tolta", testata: "Cambiato" }[m.tipo] || m.tipo)}:</b> ${esc(m.oggetto)}${m.dettaglio ? " (" + esc(m.dettaglio) + ")" : ""} · ${m.vista ? "vista dall'ufficio" : "<b>non ancora vista</b>"}</p>`).join("")}` : ""}
      ${(R.messaggi || []).length ? `<h3>Messaggi</h3>${R.messaggi.map(m => `<p><b>${esc(m.utente || "")}</b> ${esc(m.testo || "")}</p>`).join("")}` : ""}
      ${(R.eventi || []).length ? `<h3>Storico</h3>${R.eventi.slice().reverse().map(e => `<p class="nota"><b>${esc(rdaQuando(e.ts))}</b> · ${esc(RDA_EV_APP[e.azione] || e.azione)} · ${esc(e.utente)}${e.nota ? `<br>${esc(e.nota)}` : ""}</p>`).join("")}` : ""}</div>`);
    legaIndietro(() => rdaVista()); if ($("rdM")) $("rdM").onclick = () => rdaForm(JSON.parse(JSON.stringify(R))); return;
  }
  vista(`<div class="card">${indietro()}<h1>🛒 Richieste d'acquisto</h1>
    <button class="big" id="rdN">+ Nuova richiesta</button>
    ${D.richieste.map(r => `<button class="scelta" data-rd="${r.id}"><b>${esc(r.numero)} · ${esc(r.oggetto)}</b><span class="nota"><span class="pill ${rdaPill(r.stato)}">${esc(D.stati[r.stato] || r.stato)}${r.parziale && ["da_acquistare", "presa_in_carico", "in_autorizzazione", "autorizzata"].includes(r.stato) ? " · in parte pronta" : ""}</span> aggiornata il ${esc(rdaQuando(r.aggiornato))}</span><span class="nota">${r.righe} righe${r.cantiere ? " · " + esc(r.cantiere) : ""}</span></button>`).join("") || `<p class="nota">Non hai ancora fatto richieste dall'app o dal gestionale.</p>`}</div>`);
  legaIndietro(); $("rdN").onclick = () => rdaForm(null);
  document.querySelectorAll("[data-rd]").forEach(b => b.onclick = () => rdaVista(+b.dataset.rd));
}
/* avanzamento delle mie richieste d'acquisto (1.20.0) */
const RDA_EV_APP = { creata: "Creata", inserisci: "Inviata", modifica: "Modificata da te", vedi_modifiche: "Modifiche viste dall'ufficio", verifica: "Verificata dal magazzino", rimanda_richiedente: "Rimandata a te da correggere",
  annulla: "Annullata", conferma_ritiro: "Ritiro confermato", prendi_in_carico: "Presa in carico dall'ufficio acquisti", invia_autorizzazione: "Chiesta l'autorizzazione", approva: "Approvata",
  rimanda_acquisti: "Rimandata all'ufficio acquisti", rifiuta: "Rifiutata", documenti: "Documenti" };
const rdaPill = s => ["annullata", "rifiutata"].includes(s) ? "ko" : ["disponibile", "autorizzata", "chiusa"].includes(s) ? "" : "avv";
function rdaQuando(ts) { if (!ts) return ""; const d = new Date(String(ts).replace(" ", "T") + (String(ts).length > 10 ? "Z" : "")); if (isNaN(d)) return String(ts);
  return d.toLocaleDateString("it-IT", { day: "2-digit", month: "2-digit", year: "2-digit" }) + (String(ts).length > 10 ? " " + d.toLocaleTimeString("it-IT", { hour: "2-digit", minute: "2-digit" }) : "") }
function rdaOra(R) {
  const A = R.autorizzazione, pr = R.dataPronto ? ` dal ${solData(R.dataPronto)}` : "";
  const t = { bozza: "Bozza: non è ancora stata inviata.", inserita: "Il magazzino sta verificando se il materiale c'è.",
    disponibile: R.ritiratoIl ? "Materiale ritirato." : `Il materiale è pronto in magazzino${pr}: passa a ritirarlo.`,
    da_acquistare: "Va acquistato: l'ufficio acquisti deve prenderla in carico.", presa_in_carico: "L'ufficio acquisti sta chiedendo i prezzi ai fornitori.",
    in_autorizzazione: `In autorizzazione${A && A.passi > 1 ? ` (passo ${A.passo} di ${A.passi})` : ""}${A && A.daApprovare.length ? `: in attesa di ${A.daApprovare.join(", ")}` : ""}.`,
    autorizzata: (R.documenti || []).length ? "Autorizzata: ordine al fornitore fatto." : "Autorizzata: l'ufficio acquisti fa l'ordine al fornitore.",
    chiusa: "Chiusa.", annullata: "Annullata.", rifiutata: "Rifiutata." }[R.stato] || "";
  const parte = R.parziale && R.stato !== "disponibile" && !["annullata", "rifiutata"].includes(R.stato) ? ` Una parte è già pronta in magazzino${pr}${R.ritiratoIl ? " (ritirata)" : ""}.` : "";
  const ult = (R.eventi || []).filter(e => ["rimanda_richiedente", "annulla", "rifiuta", "rimanda_acquisti"].includes(e.azione) && e.nota).pop();
  return `<b>${esc(t)}</b>${esc(parte)}${ult && ["bozza", "annullata", "rifiutata", "presa_in_carico"].includes(R.stato) ? `<br><span class="nota">${esc(RDA_EV_APP[ult.azione])}: ${esc(ult.nota)}</span>` : ""}
    ${(R.documenti || []).length ? `<br><span class="nota">Documenti: ${R.documenti.map(d => esc(d.numero + " " + d.tipo + " (" + d.stato + ")")).join(" · ")}</span>` : ""}`;
}
function rdaTappeApp(R) {
  const ev = R.eventi || [], last = f => { for (let i = ev.length - 1; i >= 0; i--) if (f(ev[i])) return ev[i]; return null };
  const T = [["Inviata", last(e => e.azione === "inserisci")], ["Verificata dal magazzino", last(e => e.azione === "verifica")]];
  if (R.stato === "disponibile" || (R.stato === "chiusa" && !last(e => e.azione === "prendi_in_carico"))) T.push([`Pronta in magazzino${R.dataPronto ? " dal " + solData(R.dataPronto) : ""}`, last(e => e.a === "disponibile")], ["Ritirata", last(e => e.azione === "conferma_ritiro")]);
  else T.push(["Presa in carico dagli acquisti", last(e => e.azione === "prendi_in_carico")], ["Chiesta l'autorizzazione", last(e => e.azione === "invia_autorizzazione")], ["Autorizzata", last(e => e.a === "autorizzata")]);
  const fin = { annullata: last(e => e.a === "annullata"), rifiutata: last(e => e.a === "rifiutata") }[R.stato];
  if (fin) T.push([R.stato === "annullata" ? "Annullata" : "Rifiutata", fin]);
  let fatto = true;
  return `<div class="tappe">${T.map(([n, e], i) => { const ok = !!e, ora = !ok && fatto && !fin; if (!ok) fatto = false;
    return `<div class="tappa ${ok ? (fin && i === T.length - 1 ? "ko" : "ok") : ora ? "ora" : ""}"><span class="pal">${ok ? (fin && i === T.length - 1 ? "✕" : "✓") : ora ? "…" : ""}</span><span><b>${esc(n)}</b>${e ? `<br><span class="nota">${esc(rdaQuando(e.ts))} · ${esc(e.utente)}</span>` : ora ? `<br><span class="nota">adesso</span>` : ""}</span></div>` }).join("")}</div>`;
}
function rdaForm(R) {
  const D = S.rdaD, oggi = D.cantieri.filter(k => k.oggi);
  S.rdaF = R || S.rdaF && !S.rdaF.id && S.rdaF._nuova ? (R || S.rdaF) : { id: 0, _nuova: 1, oggetto: "", cantiereId: (oggi[0] || {}).id || 0, dataEsecuzione: oggiIso(), descrizione: "", righe: [] };
  const F = S.rdaF, dopo = !!F.modificaDopo, opt = k => `<option value="${k.id}" ${k.id === F.cantiereId ? "selected" : ""}>${k.oggi ? "⭐ " : ""}${esc(k.nome)}</option>`;
  vista(`<div class="card">${indietro(() => rdaVista(), "◀ Richieste")}<h1>${F.id ? "RdA " + esc(F.numero) : "Nuova richiesta d'acquisto"}</h1>
    <label>Cantiere</label><select id="rfK" ${dopo ? "disabled" : ""}><option value="0">—</option>${oggi.map(opt).join("")}${D.cantieri.filter(k => !k.oggi).map(opt).join("")}</select>
    <label>Cosa serve (in breve)</label><input id="rfO" value="${esc(F.oggetto)}" maxlength="200" placeholder="es. materiale per ripristino barriera">
    <label>Serve entro il</label><input id="rfD" type="date" value="${esc(F.dataEsecuzione || "")}">
    <h3>Articoli</h3>
    ${F.righe.map((x, i) => `<div class="riga" style="flex-wrap:wrap;gap:6px"><span style="flex:1 1 100%">${esc(x.descrizione)}${x.articoloId ? "" : ` <span class="pill">da creare</span>`}</span>
      <input data-rq="${i}" inputmode="decimal" value="${esc(String(x.qta ?? "").replace(".", ","))}" style="width:90px"> <span>${esc(x.um || "")}</span>
      ${x.bloccata ? `<span class="nota" style="flex:1 1 100%">Una parte è già pronta in magazzino: la quantità non scende sotto e la riga non si toglie.</span>` : `<button class="btn chiaro piccolo" data-rc="${i}">Cambia</button><button class="btn chiaro piccolo" data-rx="${i}">✕</button>`}</div>`).join("") || `<p class="nota">Nessun articolo: aggiungilo con il pulsante sotto.</p>`}
    <button class="big chiaro" id="rfA">+ Aggiungi articolo</button>
    <label>Note per l'ufficio acquisti</label><textarea id="rfN" rows="3">${esc(F.descrizione || "")}</textarea>
    ${dopo ? `<button class="btn" id="rfS" style="margin-top:12px">💾 Salva le modifiche</button><p class="nota">L'ufficio viene avvisato e vede riga per riga cosa hai cambiato.</p>`
      : `<button class="btn" id="rfI" style="margin-top:12px">📨 Invia agli acquisti</button><button class="btn chiaro" id="rfS" style="margin-top:8px">Salva come bozza</button>`}</div>`);
  const leggi = () => { F.cantiereId = +$("rfK").value; F.oggetto = $("rfO").value.trim(); F.dataEsecuzione = $("rfD").value; F.descrizione = $("rfN").value; document.querySelectorAll("[data-rq]").forEach(q => F.righe[+q.dataset.rq].qta = q.value.replace(",", ".")) };
  legaIndietro(() => rdaVista());
  $("rfA").onclick = () => { leggi(); rdaTrova(-1) };
  document.querySelectorAll("[data-rc]").forEach(b => b.onclick = () => { leggi(); rdaTrova(+b.dataset.rc) });
  document.querySelectorAll("[data-rx]").forEach(b => b.onclick = () => { leggi(); F.righe.splice(+b.dataset.rx, 1); rdaForm(F) });
  const salva = async invia => {
    leggi(); if (!F.oggetto) return alert("Scrivi in breve cosa serve."); if (invia && !F.righe.length) return alert("Aggiungi almeno un articolo."); if (invia && !F.dataEsecuzione) return alert("Indica entro quando serve.");
    if (invia && !confirm("Inviare la richiesta all'ufficio acquisti? Potrai modificarla finché l'ufficio non chiede l'autorizzazione.")) return;
    if (dopo && !confirm("Salvare le modifiche? L'ufficio viene avvisato.")) return;
    try { const r = await api("app_rda_salva", { body: { id: F.id, oggetto: F.oggetto, cantiereId: F.cantiereId, dataEsecuzione: F.dataEsecuzione, descrizione: F.descrizione, invia: invia ? 1 : 0,
      righe: F.righe.map(x => ({ id: x.id || 0, articoloId: x.articoloId || 0, descrizione: x.descrizione, um: x.um || "", qta: String(x.qta || "").replace(",", "."), note: x.note || "" })) } });
      S.rdaF = null; alert(invia ? "Richiesta inviata agli acquisti." : dopo ? "Modifiche salvate: l'ufficio è stato avvisato." : "Bozza salvata."); rdaVista(invia ? 0 : r.id) } catch (e) { alert(e.message) }
  };
  if ($("rfI")) $("rfI").onclick = () => salva(true); $("rfS").onclick = () => salva(false);
}
function rdaTrova(i) {
  const F = S.rdaF; S.tr = S.tr && S.tr.i === i ? S.tr : { i, testo: i >= 0 ? F.righe[i].descrizione : "", ris: null, ia: null, risposte: [], foto: null };
  const T = S.tr, on = !!(S.iaInfo && S.iaInfo.art_trova && S.iaInfo.art_trova.attivo), I = T.ia;
  const art = a => `<button class="scelta" data-sc="${a.id}">${a.foto ? `<img data-af="${a.foto}" alt="" style="float:right;height:54px;border-radius:6px;margin-left:6px">` : ""}<b>${esc(a.descrizione)}</b><span class="nota">${esc(a.codice)} · ${esc(a.um || "")}${a.motivo ? "<br>" + (a.probabilita === "alta" ? "✅ " : a.probabilita === "media" ? "🟡 " : "⚪ ") + esc(a.motivo) : ""}</span></button>`;
  vista(`<div class="card">${indietro(() => rdaForm(F), "◀ Richiesta")}<h1>Cosa ti serve?</h1>
    <p class="nota">Scrivilo come lo diresti in cantiere: misure, materiale, a cosa serve.</p>
    <textarea id="trT" rows="3">${esc(T.testo)}</textarea>
    <button class="btn chiaro" id="trC" style="margin-top:8px">🔎 Cerca</button> <button class="btn chiaro" id="trS" style="margin-top:8px">📷 Inquadra</button>
    ${on ? `${T.foto ? `<p class="nota">📷 Foto pronta ✔</p>` : ""}<button class="btn" id="trI" style="margin-top:8px">🤖 Aiutami a trovarlo</button>${iaBoxApp("art_trova")}` : ""}
    ${I ? `<h3>🤖 Proposte</h3><p class="nota">Scegli tu quella giusta: l'IA non salva niente.</p>${I.letto ? `<p class="nota">Dalla foto: ${esc(I.letto)}</p>` : ""}
      ${I.proposte.map(art).join("") || `<p>${esc(I.messaggio || "Nessun articolo sembra quello giusto.")}</p>`}
      ${I.domande.map((q, n) => `<p><b>${esc(q.testo)}</b></p>${q.opzioni.map(o => `<button class="btn chiaro piccolo" data-q="${n}" data-o="${esc(o)}" style="margin:2px">${esc(o)}</button>`).join("")}`).join("")}
      ${(I.altri || []).length ? `<details><summary class="nota">Altri articoli simili</summary>${I.altri.map(art).join("")}</details>` : ""}
      ${I.confronto && T.foto && !T.conf ? `<button class="btn chiaro" id="trConf" style="margin-top:8px">🤖 ${esc(t("Confronta le foto"))}</button><p class="nota">${esc(t("Le parole non bastano: l'IA confronta la tua foto con le foto degli articoli."))}</p>` : ""}
      ${T.conf ? `<h3>🤖 ${esc(t("Confronto delle foto"))}</h3>${T.conf.scelto ? art(T.conf.scelto) : `<p>${esc(T.conf.messaggio)}</p>`}${T.conf.altri.map(art).join("")}` : ""}`
      : T.ris ? `<h3>Trovati</h3>${T.ris.map(art).join("") || `<p class="nota">Niente con queste parole: prova con altre o chiedi aiuto all'IA.</p>`}` : ""}
    ${I || T.ris ? `<button class="btn chiaro" id="trNo" style="margin-top:10px">Nessuno va bene: tengo la mia descrizione</button>` : ""}</div>`);
  legaIndietro(() => rdaForm(F));
  const testo = () => ($("trT").value || "").trim();
  // 1.32.0: «📷 Inquadra»: codice conosciuto → articolo scritto subito; «🤖 Riconosci» → proposte da toccare; nessuno → resta la foto per «Aiutami a trovarlo»
  $("trS").onclick = () => { T.testo = testo(); codiceArticolo(a => metti({ articoloId: a.id, descrizione: a.descrizione, um: a.um || "" }), () => rdaTrova(i), { riconosci: true, testo: T.testo, nonTrovato: (foto, letto, iid) => rdaIgnoto(foto, letto, iid, T.testo, metti, () => rdaTrova(i)) }) };
  $("trC").onclick = async () => { T.testo = testo(); T.ia = null; try { T.ris = (await api("app_art_cerca", { q: "&q=" + encodeURIComponent(T.testo) })).articoli } catch (e) { alert(e.message) } rdaTrova(i) };
  const ia = async () => {
    T.testo = testo(); if (T.testo.length < 3 && !T.foto) return alert("Scrivi cosa ti serve o fai la foto.");
    const b = $("trI"); if (b) { b.disabled = true; b.textContent = "🤖 Sto cercando…" }
    try { const fd = new FormData(); fd.append("dati", JSON.stringify({ testo: T.testo, risposte: T.risposte })); if (T.foto) fd.append("foto", T.foto, "foto.jpg"); T.ia = await api("app_art_ia", { form: fd, tempo: 90000 }) }
    catch (e) { alert(e.message) } rdaTrova(i)
  };
  if ($("trI")) $("trI").onclick = () => { T.risposte = []; T.conf = null; ia() };
  if ($("trConf")) $("trConf").onclick = async () => { const b = $("trConf"); b.disabled = true; b.textContent = "🤖 …";
    try { const fd = new FormData(); fd.append("dati", JSON.stringify({ candidati: [...I.proposte, ...(I.altri || [])].map(z => z.id) })); fd.append("foto", T.foto, "foto.jpg"); T.conf = await api("app_art_confronta", { form: fd, tempo: 90000 }) } catch (e) { alert(e.message) } rdaTrova(i) };
  artFotoCarica();
  const f = $("trF"); if (f) f.onchange = async () => { if (f.files[0]) { T.testo = testo(); T.foto = await riduci(f.files[0]); rdaTrova(i) } };
  document.querySelectorAll("[data-q]").forEach(b => b.onclick = () => { T.risposte.push({ domanda: I.domande[+b.dataset.q].testo, risposta: b.dataset.o }); ia() });
  const metti = x => { if (i >= 0) F.righe[i] = { ...F.righe[i], ...x }; else F.righe.push({ qta: 1, note: "", ...x }); S.tr = null; rdaForm(F) };
  document.querySelectorAll("[data-sc]").forEach(b => b.onclick = async () => {
    const id = +b.dataset.sc, a = [...(I ? I.proposte : []), ...(I && I.altri || []), ...(T.conf && T.conf.scelto ? [T.conf.scelto] : []), ...(T.conf ? T.conf.altri : []), ...(T.ris || [])].find(z => z.id === id);
    try { await api("app_art_scelta", { body: { testo: testo(), articoloId: id, chiamataId: I ? I.chiamataId : 0, indizioId: I ? I.indizioId || 0 : 0 } }) } catch (e) { }
    metti({ articoloId: id, descrizione: a.descrizione, um: a.um || "" });
  });
  if ($("trNo")) $("trNo").onclick = async () => {
    if (I && I.chiamataId) try { await api("app_art_scelta", { body: { testo: testo(), articoloId: 0, chiamataId: I.chiamataId, indizioId: I.indizioId || 0 } }) } catch (e) { }
    const d = (I && I.descrizione) || testo(); if (!d) return alert("Scrivi la descrizione."); metti({ articoloId: 0, descrizione: d, um: "", note: "articolo da creare" });
  };
}

/* ---------------- produzioni attese e lavorazioni eseguite (1.18.0) ---------------- */
function obiettiviVista(sid) {
  sqCorrente(sid).then(s => {
    const O = s.obiettivi || { voci: [] }, inv = inCoda("obiettivo", sid).length;
    vista(`<div class="card">${indietro(() => sqVista(sid))}<h1>🎯 ${esc(t("Produzioni attese"))}</h1>
      <p class="nota">${esc(t("Quello che la squadra deve produrre oggi. A fine giornata, nella prestazione, scrivi quanto avete fatto davvero."))}</p>
      ${O.voci.map(v => `<div class="riga" style="flex-wrap:wrap"><span style="flex:1 1 100%"><b>${esc(v.descrizione)}</b><br><span class="nota">${esc(v.codice)}</span></span><b style="font-size:22px">${qta(v.quantita)} ${esc(v.um)}</b></div>`).join("") || `<p class="nota">${esc(O.motivo ? t("Nessuna produzione a misura") + ": " + O.motivo : t("Nessuna produzione indicata."))}</p>`}
      ${O.voci.length && s.sonoPreposto ? (O.okIl ? `<button class="big verde" disabled>✔ ${esc(t("Obiettivo compreso"))}<small>${esc(O.okIl)}</small></button>` : inv ? `<button class="big verde" disabled>✔ ${esc(t("Obiettivo compreso"))}<small>${esc(t("in attesa di rete"))}</small></button>`
        : `<button class="big verde" id="obok">✅ ${esc(t("Ho compreso l'obiettivo"))}</button>`) : ""}</div>`, "ob");
    legaIndietro(() => sqVista(sid));
    if ($("obok")) $("obok").onclick = async () => {
      if (!(await conferma("Confermi di aver compreso le produzioni attese e di averle spiegate alla squadra?", "Confermo", "Annulla"))) return;
      const ev = await accoda({ tipo: "obiettivo", quando: new Date().toISOString(), dati: { sid } }); await sincronizza(); const e = S.esiti[ev.uuid];
      if (e && !e.ok && !e.riprova) alert(e.errore); else if (e && e.ok) O.okIl = new Date().toLocaleString("it-IT", { day: "2-digit", month: "2-digit", hour: "2-digit", minute: "2-digit" });
      obiettiviVista(sid);
    };
  });
}
function prestLavorazioni() {
  const B = S.bozza, y = scrollY, s = (S.progL || []).find(x => x.id === B.sid) || {}, M = s.motivi || {};
  const riga = (x, i) => { const sotto = x.obiettivo != null && x.eseguita != null && x.eseguita < x.obiettivo;
    return `<div class="card" style="${x.eseguita == null ? "border:2px solid #b3261e" : ""}"><b class="no-tr">${esc(x.descrizione)}</b>${x.obiettivo != null ? `<p class="nota">${esc(t("Obiettivo"))}: <b>${qta(x.obiettivo)} ${esc(x.um)}</b></p>` : ""}
      <label>${esc(t("Fatto"))} (${esc(x.um || "")})${x.eseguita == null ? ` <b class="ko">${esc(t("da indicare"))}</b>` : ""}</label>
      <input data-q="${i}" type="text" inputmode="decimal" value="${x.eseguita == null ? "" : String(x.eseguita).replace(".", ",")}" style="font-size:24px;font-weight:800;text-align:center" ${sola() ? "disabled" : ""}>
      ${x.eseguita == null && !sola() ? `<button class="btn chiaro piccolo" data-zero="${i}">${esc(t("Non l'abbiamo fatta: 0"))}</button>` : ""}
      ${sotto ? `<label>${esc(t("Perché sotto l'obiettivo?"))}</label><select data-mot="${i}" ${sola() ? "disabled" : ""}><option value="">—</option>${Object.entries(M).map(([k, l]) => `<option value="${k}" ${x.motivo === k ? "selected" : ""}>${esc(t(l))}</option>`).join("")}</select>
        ${x.motivo === "altro" ? `<input data-nota="${i}" value="${esc(x.nota || "")}" placeholder="${esc(t("Cosa è successo"))}" ${sola() ? "disabled" : ""}>` : ""}` : ""}
      ${x.obiettivo == null && !sola() ? `<button class="btn chiaro piccolo" data-tg="${i}">✕ ${esc(t("Togli"))}</button>` : ""}</div>` };
  vista(`<div class="card">${indietro(prestHub)}<h1>🎯 ${esc(t("Lavorazioni eseguite"))}</h1><p class="nota">${esc(t("Per ogni produzione attesa scrivi quanto avete fatto (anche 0). Senza queste la prestazione non si chiude."))}</p></div>
    ${B.lavorazioni.map(riga).join("") || `<div class="card"><p class="nota">${esc(t("Nessuna produzione attesa per questa squadra."))}</p></div>`}
    ${sola() || !(s.vociListino || []).length ? "" : `<button class="big chiaro" id="agg">➕ ${esc(t("Aggiungi una lavorazione"))}</button>`}<button class="big" id="ok">${esc(t("Fatto"))} ✔</button>`, "prest");
  scrollTo(0, y); legaIndietro(prestHub); $("ok").onclick = prestHub;
  document.querySelectorAll("[data-q]").forEach(x => x.onchange = async () => { const v = x.value.trim().replace(",", "."); B.lavorazioni[+x.dataset.q].eseguita = v === "" || isNaN(+v) || +v < 0 ? null : Math.round(+v * 1000) / 1000; await bozzaSalva(B); prestLavorazioni() });
  document.querySelectorAll("[data-zero]").forEach(b => b.onclick = async () => { B.lavorazioni[+b.dataset.zero].eseguita = 0; await bozzaSalva(B); prestLavorazioni() });
  document.querySelectorAll("[data-mot]").forEach(x => x.onchange = async () => { B.lavorazioni[+x.dataset.mot].motivo = x.value; await bozzaSalva(B); prestLavorazioni() });
  document.querySelectorAll("[data-nota]").forEach(x => x.onchange = async () => { B.lavorazioni[+x.dataset.nota].nota = x.value.trim(); await bozzaSalva(B) });
  document.querySelectorAll("[data-tg]").forEach(b => b.onclick = async () => { B.lavorazioni.splice(+b.dataset.tg, 1); await bozzaSalva(B); prestLavorazioni() });
  if ($("agg")) $("agg").onclick = () => cercaVoce(s.vociListino, async x => { if (!B.lavorazioni.some(l => l.voceId === x[0])) B.lavorazioni.push({ voceId: x[0], descrizione: x[1], um: x[2], obiettivo: null, eseguita: null, motivo: "", nota: "" }); await bozzaSalva(B); prestLavorazioni() }, prestLavorazioni);
}
function cercaVoce(L, scelto, indietroF) {
  vista(`<div class="card">${indietro(indietroF)}<h1>${esc(t("Aggiungi una lavorazione"))}</h1><input id="q" placeholder="${esc(t("Cerca"))}" autocomplete="off"><div id="ris"></div></div>`, "cerca");
  legaIndietro(indietroF); const q = $("q"), ris = $("ris");
  const mostra = () => { const v = q.value.trim().toLowerCase(); const R = (v.length < 2 ? L : L.filter(x => x[1].toLowerCase().includes(v))).slice(0, 40);
    ris.innerHTML = R.map((x, i) => `<button class="scelta" data-i="${i}"><b class="no-tr">${esc(x[1])}</b><span class="nota">${esc(x[2])}</span></button>`).join(""); ris.querySelectorAll("[data-i]").forEach(b => b.onclick = () => scelto(R[+b.dataset.i])) };
  q.oninput = mostra; mostra(); q.focus();
}
/** Controllo prima di rendere definitiva: tutte le voci obiettivo con la quantità, motivo se sotto l'obiettivo. */
function lavorazioniMancanti(B) {
  for (const x of B.lavorazioni || []) {
    if (x.eseguita == null) return t("Lavorazioni eseguite: indica quanto hai fatto di «{v}» (anche 0).", { v: x.descrizione });
    if (x.obiettivo != null && x.eseguita < x.obiettivo && !x.motivo) return t("Lavorazioni eseguite: «{v}» è sotto l'obiettivo, scegli il motivo.", { v: x.descrizione });
    if (x.motivo === "altro" && !x.nota) return t("Lavorazioni eseguite: per «{v}» scrivi cosa è successo.", { v: x.descrizione });
  }
  return "";
}

/* ---------------- 1.31.0: «📷 Segnala un articolo» e pezzi da riconoscere dell'inventario: foto del pezzo e dell'etichetta, descrizione, codice letto; li valida l'ufficio tecnico ---------------- */
async function artFotoCarica() {   // foto di riferimento degli articoli (img data-af), scaricate con il token del telefono
  for (const im of document.querySelectorAll("img[data-af]")) { if (im.src) continue; const id = +im.dataset.af;
    try { S.artFoto = S.artFoto || {}; if (!S.artFoto[id]) { const r = await api("app_allegato", { q: `&tipo=artFoto&id=${id}` }); S.artFoto[id] = URL.createObjectURL(await r.blob()) } im.src = S.artFoto[id] } catch (e) { im.remove() } }
}
function indFlusso(o = {}) { S.flusso = { prev: o.inv ? S.flusso : null, tipo: "indizio", pezzo: o.foto ? [o.foto] : [], etichetta: [], testo: o.testo || "", codice: "", formato: "", art: null, inv: o.inv || null, quantita: "", nota: "", L: [] }; indVista() }
function indVista() {
  const F = S.flusso, inv = !!F.inv;
  const torna = () => { S.flusso = F.prev; invCerca() };
  vista(`<div class="card">${indietro(inv ? torna : home)}<h1>${inv ? "❓ " + esc(t("Pezzo da riconoscere")) : "📷 " + esc(t("Segnala un articolo"))}</h1>
    <p class="nota">${esc(inv ? t("Inquadra il pezzo (e, se c'è, l'etichetta), scrivi cos'è e quanti sono: l'ufficio tecnico lo abbina all'articolo giusto prima di chiudere l'inventario.") : t("Inquadra il pezzo o l'etichetta e scrivi due parole: servono a riconoscere l'articolo nelle ricerche. Le controlla l'ufficio tecnico."))}</p>
    <button class="big verde" id="iC">📷 ${esc(t("Inquadra"))}</button>
    <p class="nota">${esc(inv ? t("Legge il codice, se c'è; l'immagine resta come foto.") : t("Legge il codice o, con «🤖 Riconosci», trova l'articolo; l'immagine resta come foto."))}</p>
    ${F.pezzo.length + F.etichetta.length ? `<div style="display:flex;gap:6px;flex-wrap:wrap;margin:6px 0">${[...F.pezzo.map(f => [f, "📷"]), ...F.etichetta.map(f => [f, "🏷️"])].map(([f, k]) => `<span style="position:relative"><img src="${URL.createObjectURL(f)}" alt="" style="height:64px;border-radius:6px"><small style="position:absolute;left:3px;top:1px">${k}</small></span>`).join("")}</div>` : ""}
    <div style="display:flex;gap:6px"><label class="btn chiaro piccolo" style="flex:1;text-align:center">＋ ${esc(t("Foto del pezzo"))}<input type="file" accept="image/*" capture="environment" id="fP" hidden></label>
      <label class="btn chiaro piccolo" style="flex:1;text-align:center">＋ ${esc(t("Foto dell'etichetta"))}<input type="file" accept="image/*" capture="environment" id="fE" hidden></label></div>
    <h3>${esc(t("Cos'è"))}</h3><textarea id="iT" rows="2" placeholder="${esc(t("es. lampeggiante giallo a LED con staffa"))}">${esc(F.testo)}</textarea>
    ${F.codice ? `<p class="nota">${esc(t("Codice letto"))}: <b class="no-tr">${esc(F.codice)}</b></p>` : ""}
    ${inv ? `<h3>${esc(t("Quantità contata"))}</h3><input id="iQ" inputmode="decimal" style="font-size:26px;text-align:center" value="${esc(F.quantita)}">` : `
      <h3>${esc(t("Sai già qual è l'articolo? (facoltativo)"))}</h3>${F.art ? `<p><b>${esc(F.art.codice)}</b> ${esc(F.art.descrizione)} <button class="btn chiaro piccolo" id="iX">✕</button></p>` : `<input id="iA" placeholder="${esc(t("codice o descrizione"))}"><div class="risposte">${F.L.map(a => `<button class="scelta" data-ia="${a.id}">${a.foto ? `<img data-af="${a.foto}" alt="" style="float:right;height:48px;border-radius:6px">` : ""}<b>${esc(a.codice)}</b> ${esc(a.descrizione)}</button>`).join("")}</div>`}`}
    <h3>${esc(t("Nota"))}</h3><input id="iN" placeholder="${esc(t(inv ? "es. scaffale B" : "dove l'hai trovato, per cosa si usa"))}" value="${esc(F.nota)}">
    <button class="big verde" id="iS">${esc(t("Invia"))}</button></div>`);
  legaIndietro(inv ? torna : home); artFotoCarica();
  const leggi = () => { F.testo = $("iT").value.trim(); F.nota = $("iN").value.trim(); if ($("iQ")) F.quantita = $("iQ").value.trim() };
  const foto = (id, k) => { const f = $(id); f.onchange = async () => { if (f.files[0]) { leggi(); F[k].push(await riduci(f.files[0])); indVista() } } }; foto("fP", "pezzo"); foto("fE", "etichetta");
  $("iC").onclick = async () => { leggi(); const c = await leggiCodice({ riconosci: true, foto: inv });
    if (c && c.foto) { F.pezzo.push(c.foto); if (inv) return indVista(); return riconosciVista(c.foto, a => { F.art = a; indVista() }, indVista, { salva: false, testo: F.testo, nonTrovato: () => indVista() }) }
    if (c) { F.codice = c.testo; F.formato = c.formato || "";
    if (!inv && S.online) try { const r = await api("app_cod_leggi", { q: "&codice=" + encodeURIComponent(c.testo) }); if (r.tipo === "articolo") F.art = r } catch (e) { } } indVista() };
  if ($("iX")) $("iX").onclick = () => { leggi(); F.art = null; indVista() };
  if ($("iA")) { const q = $("iA"); q.oninput = () => { clearTimeout(S.tIa); S.tIa = setTimeout(async () => { if (q.value.trim().length < 2 || !S.online) return; leggi(); try { F.L = (await api("app_ind_cerca", { q: "&q=" + encodeURIComponent(q.value.trim()) })).articoli } catch (e) { } indVista(); const n = $("iA"); if (n) { n.value = q.value; n.focus() } }, 500) } }
  document.querySelectorAll("[data-ia]").forEach(b => b.onclick = () => { leggi(); F.art = F.L.find(a => a.id === +b.dataset.ia); indVista() });
  $("iS").onclick = async () => { leggi();
    if (!F.pezzo.length && !F.etichetta.length && !F.testo && !F.codice) return alert(t("Fai almeno una foto o scrivi due parole."));
    const q = F.quantita.replace(",", "."); if (inv && (q === "" || isNaN(+q) || +q < 0)) { $("iQ").focus(); return alert(t("Scrivi la quantità contata.")) }
    $("iS").disabled = true;
    await accoda({ tipo: "indizio", quando: new Date().toISOString(), pezzo: F.pezzo, etichetta: F.etichetta,
      dati: { testo: F.testo, codice: F.codice, formato: F.formato, articoloId: F.art ? F.art.id : 0, inventarioId: inv ? F.inv.id : 0, quantita: inv ? +q : 0, nota: F.nota } });
    sincronizza();
    if (inv) { F.prev.fatti.unshift(`❓ ${F.testo || t("pezzo da riconoscere")}: ${q.replace(".", ",")}`); torna() }
    else { alert(t("Grazie: la segnalazione parte appena c'è rete e la controlla l'ufficio tecnico.")); home() } };
}

/* 1.32.0: «🤖 Riconosci» — l'IA guarda il fotogramma e propone gli articoli (con le foto di riferimento); si sceglie con un tocco. Se nessuno va bene: opz.nonTrovato(foto, letto). */
async function riconosciVista(foto, dopo, indietroF, opz = {}) {
  vista(`<div class="card"><h1>🤖 ${esc(t("Sto riconoscendo…"))}</h1><img src="${URL.createObjectURL(foto)}" alt="" style="width:100%;border-radius:8px"></div>`);
  let I; try { const fd = new FormData(); fd.append("dati", JSON.stringify({ testo: opz.testo || "", salva: opz.salva === false ? 0 : 1 })); fd.append("foto", foto, "inquadra.jpg"); I = await api("app_ind_ia", { form: fd, tempo: 90000 }) }
  catch (e) { if (!opz.nonTrovato) alert(e.message); return opz.nonTrovato ? opz.nonTrovato(foto, "", 0) : indietroF() }   // IA spenta o non raggiungibile: si va all'ufficio tecnico
  const disegna = (C) => {
    const art = a => `<button class="scelta" data-sc="${a.id}">${a.foto ? `<img data-af="${a.foto}" alt="" style="float:right;height:54px;border-radius:6px;margin-left:6px">` : ""}<b>${esc(a.descrizione)}</b><span class="nota">${esc(a.codice)} · ${esc(a.um || "")}${a.motivo ? "<br>" + (a.probabilita === "alta" ? "✅ " : a.probabilita === "media" ? "🟡 " : "⚪ ") + esc(a.motivo) : ""}</span></button>`;
    vista(`<div class="card">${indietro(indietroF)}<h1>🤖 ${esc(t("Riconosciuto"))}</h1><img src="${URL.createObjectURL(foto)}" alt="" style="height:90px;border-radius:8px;float:right">${I.letto ? `<p class="nota">${esc(t("Dalla foto"))}: ${esc(I.letto)}</p>` : ""}
      <p class="nota" style="clear:both">${esc(t("Tocca l'articolo giusto."))}</p>${I.proposte.map(art).join("") || `<p>${esc(I.messaggio || t("Nessun articolo sembra quello giusto."))}</p>`}
      ${(I.altri || []).length ? `<details><summary class="nota">${esc(t("Altri articoli simili"))}</summary>${I.altri.map(art).join("")}</details>` : ""}
      ${I.confronto && !C ? `<button class="btn chiaro" id="rcC" style="margin-top:8px">🤖 ${esc(t("Confronta le foto"))}</button>` : ""}
      ${C ? `<h3>🤖 ${esc(t("Confronto delle foto"))}</h3>${C.scelto ? art(C.scelto) : `<p>${esc(C.messaggio)}</p>`}${C.altri.map(art).join("")}` : ""}
      <button class="big chiaro" id="rcNo" style="margin-top:10px">${esc(opz.nonTrovato ? t("Non è nessuno: lo mando all'ufficio tecnico") : t("Nessuno va bene"))}</button></div>`);
    legaIndietro(indietroF); artFotoCarica();
    document.querySelectorAll("[data-sc]").forEach(b => b.onclick = async () => { const id = +b.dataset.sc, a = [...I.proposte, ...(I.altri || []), ...(C && C.scelto ? [C.scelto] : []), ...(C ? C.altri : [])].find(z => z.id === id);
      if (opz.salva !== false) try { await api("app_ind_scelta", { body: { testo: opz.testo || "", articoloId: id, chiamataId: I.chiamataId || 0, indizioId: I.indizioId || 0 } }) } catch (e) { }
      dopo({ ...a, tipo: "articolo" }) });
    if ($("rcC")) $("rcC").onclick = async () => { $("rcC").disabled = true; try { const fd = new FormData(); fd.append("dati", JSON.stringify({ candidati: [...I.proposte, ...(I.altri || [])].map(z => z.id) })); fd.append("foto", foto, "inquadra.jpg"); disegna(await api("app_art_confronta", { form: fd, tempo: 90000 })) } catch (e) { alert(e.message); disegna(C) } };
    $("rcNo").onclick = async () => { if (I.chiamataId && opz.salva !== false) try { await api("app_ind_scelta", { body: { testo: opz.testo || "", articoloId: 0, chiamataId: I.chiamataId, indizioId: I.indizioId || 0 } }) } catch (e) { }
      opz.nonTrovato ? opz.nonTrovato(foto, I.letto || "", I.indizioId || 0) : indietroF() };
  };
  disegna(null);
}

/* 1.33.0: richiesta d'acquisto, articolo non riconosciuto: due parole, la riga resta «da creare» e la foto va all'ufficio tecnico */
function rdaIgnoto(foto, letto, iid, testo, metti, indietroF) {
  vista(`<div class="card">${indietro(indietroF)}<h1>📨 ${esc(t("All'ufficio tecnico"))}</h1><img src="${URL.createObjectURL(foto)}" alt="" style="height:110px;border-radius:8px">
    <p class="nota">${esc(t("Non l'ho riconosciuto: scrivi cos'è. La riga resta con la tua descrizione e la foto va all'ufficio tecnico, che trova o crea l'articolo."))}</p>
    <h3>${esc(t("Cos'è"))}</h3><textarea id="rgT" rows="3">${esc(testo || letto || "")}</textarea><button class="big verde" id="rgOk">${esc(t("Metti nella richiesta"))}</button></div>`);
  legaIndietro(indietroF);
  $("rgOk").onclick = async () => { const d = $("rgT").value.trim(); if (d.length < 3) return alert(t("Scrivi cos'è."));
    if (iid) { try { await api("app_ind_scelta", { body: { testo: d, articoloId: 0, indizioId: iid, invia: 1 } }) } catch (e) { } }
    else { await accoda({ tipo: "indizio", quando: new Date().toISOString(), pezzo: [foto], etichetta: [], dati: { testo: d, codice: "", formato: "", articoloId: 0, inventarioId: 0, quantita: 0, nota: t("dalla richiesta d'acquisto"), fonte: "ricerca" } }); sincronizza() }
    metti({ articoloId: 0, descrizione: d, um: "", note: "articolo da creare (foto all'ufficio tecnico)" }) };
}

/* 1.34.0: fascia dell'ambiente di prova e ritorno al programma vero */
function provaEsci() { if (!confirm(t("Tornare al programma vero?"))) return; try { localStorage.removeItem("igsaProva") } catch (x) { } location.reload() }
function provaFascia() { if ($("provaFascia")) return; const b = document.createElement("div"); b.id = "provaFascia";
  b.style.cssText = "position:sticky;top:0;z-index:9998;background:#e8a200;color:#1b1b1b;padding:calc(env(safe-area-inset-top) + 6px) 10px 6px;font-weight:700;display:flex;gap:8px;align-items:center;font-size:15px";
  b.innerHTML = `<span style="flex:1">🧪 ${esc(t("Ambiente di prova: non tocca i dati veri"))}</span><button type="button" style="background:#1b1b1b;color:#fff;border:0;border-radius:8px;padding:6px 10px;font-weight:700">↩ ${esc(t("Esci"))}</button>`;
  b.querySelector("button").onclick = provaEsci; document.body.prepend(b) }
if (PROVA) { if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", provaFascia); else provaFascia() }
