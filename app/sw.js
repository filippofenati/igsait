/* IGSA app: copia locale dei file dell'app, per aprirla anche senza rete. I dati (timbrature, squadra, documenti) li tiene l'app nel telefono. */
const CACHE = "igsa-app-27";
const FILE = ["./", "index.html", "app.js?v=22", "jsqr.js", "app.css?v=9", "config.js", "manifest.json", "icona-192.png", "icona-512.png"];
self.addEventListener("install", e => { e.waitUntil(caches.open(CACHE).then(c => c.addAll(FILE)).then(() => self.skipWaiting())); });
self.addEventListener("activate", e => { e.waitUntil(caches.keys().then(k => Promise.all(k.filter(x => x !== CACHE).map(x => caches.delete(x)))).then(() => self.clients.claim())); });
self.addEventListener("fetch", e => {
  const u = new URL(e.request.url);
  if (e.request.method !== "GET" || u.origin !== location.origin || u.pathname.endsWith("/api.php") || !u.pathname.includes("/app/")) return;   // le chiamate al gestionale vanno sempre in rete
  if (e.request.mode === "navigate") { e.respondWith(fetch(e.request).catch(() => caches.match("index.html"))); return; }
  // prima la rete (versione aggiornata), senza rete la copia locale
  e.respondWith(fetch(e.request).then(r => { if (r.ok) { const c = r.clone(); caches.open(CACHE).then(x => x.put(e.request, c)); } return r; }).catch(() => caches.match(e.request)));
});
