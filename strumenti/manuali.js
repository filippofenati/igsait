// Genera i manuali illustrati dalle prove guidate del collaudo (copia locale del programma su 127.0.0.1:8090) e il manuale dell'app.
// Uso: NODE_PATH=$(npm root -g) node manuali.js  → /tmp/manuali/<slug>.html
const { chromium } = require('playwright'); const fs = require('fs');
const { login, sql } = require('/home/claude/lgx.js');
const OUT = '/tmp/manuali'; fs.mkdirSync(OUT, { recursive: true });
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const slug = s => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 50);
const oggi = new Date().toLocaleDateString('it-IT');
const pagina = (titolo, per, corpo) => `<!DOCTYPE html><html lang="it"><head><meta charset="utf-8"><title>${esc(titolo)}</title><style>
body{font-family:Arial,Helvetica,sans-serif;color:#1d2b33;max-width:980px;margin:0 auto;padding:24px;line-height:1.45}
.cop{border-bottom:6px solid #ffb703;padding-bottom:12px;margin-bottom:20px}.cop h1{margin:0;color:#14313b}.cop p{margin:4px 0;color:#555}
h2{color:#14313b;border-left:6px solid #0f4c5c;padding-left:10px;margin-top:34px;page-break-before:auto}
.box{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:8px 0 14px}.box div{background:#f3f6f7;border-radius:8px;padding:8px 10px}.box b{display:block;font-size:12px;color:#0f4c5c;text-transform:uppercase;margin-bottom:3px}
.passo{display:grid;grid-template-columns:44px 1fr;gap:10px;margin:14px 0;page-break-inside:avoid}.n{width:36px;height:36px;border-radius:50%;background:#ffb703;color:#14313b;font-weight:700;display:flex;align-items:center;justify-content:center;font-size:18px}
.passo img{width:100%;border:1px solid #ccd;border-radius:8px;margin-top:6px}.tel img{max-width:330px}
.nota{font-size:12px;color:#666}@media print{body{padding:0}h2{page-break-before:always}h2:first-of-type{page-break-before:avoid}}
</style></head><body><div class="cop"><h1>📘 ${esc(titolo)}</h1><p>${esc(per)}</p><p class="nota">Programma IGSA · manuale generato il ${oggi} dalle prove guidate: nel programma la stessa guida si avvia con «🎓 Guidami» in «📋 Il mio collaudo». Le immagini vengono dall'ambiente di prova.</p></div>${corpo}</body></html>`;

(async () => {
  const b = await chromium.launch();
  const p0 = await login(b, 'filippo.fenati', 'Admin12345x', 'IGSA', 'Strade');
  await p0.setViewportSize({ width: 1280, height: 760 });
  const voci = await p0.evaluate(async () => (await api('col_piano')).voci.filter(v => v.attiva && (v.guida || []).length));
  const mod = [...new Set(voci.map(v => v.modulo))].filter(m => !process.env.MOD || new RegExp(process.env.MOD).test(m));   // MOD: solo alcuni moduli
  let pF = null;   // le funzioni del Facility si vedono solo nella sua divisione
  for (const m of mod) {
    let corpo = '';
    let p = p0;
    if (/Facility/.test(m)) { if (!pF) { pF = await login(b, 'filippo.fenati', 'Admin12345x', 'IGSA', 'Facility'); await pF.setViewportSize({ width: 1280, height: 760 }); } p = pF; p.on('pageerror', e => console.log('STACK', (e.stack || '').slice(0, 400))); }
    // dati personali dei dipendenti (anche le ore nel Facility): nelle immagini dei moduli Personale e Facility gli elenchi sono sfocati (i manuali li vedono tutti)
    await p.evaluate(on => { let st = document.getElementById('manBlur'); if (!st) { st = document.createElement('style'); st.id = 'manBlur'; document.head.appendChild(st) } st.textContent = on ? '.view.active tbody td,.view.active .cal-body,.view.active [class*=cal] [class*=ev],.view.active .card ul li{filter:blur(5px)}' : '' }, /Personale|Facility/.test(m));
    for (const v of voci.filter(x => x.modulo === m)) {
      await p.evaluate(() => { location.hash = '#home' }); await p.waitForTimeout(900);
      await p.evaluate(v => guidaAvvia(v.titolo, v.guida, null), v);
      corpo += `<h2>${esc(v.titolo)}</h2><div class="box"><div><b>Cosa fare</b>${esc(v.passi)}</div><div><b>Cosa deve succedere</b>${esc(v.atteso)}</div></div>`;
      for (let i = 0; i < v.guida.length; i++) {
        await p.waitForTimeout(1300);
        const img = (await p.screenshot({ type: 'jpeg', quality: 62 })).toString('base64');
        corpo += `<div class="passo"><div class="n">${i + 1}</div><div>${esc(v.guida[i].t)}<img src="data:image/jpeg;base64,${img}" alt=""></div></div>`;
        if (i < v.guida.length - 1) await p.click('[data-gu=av]'); else await p.click('[data-gu=esci]');
      }
      console.log('  ', v.titolo);
    }
    const titolo = m.replace(/^\d+\.\s*/, '');
    fs.writeFileSync(`${OUT}/${slug(titolo)}.html`, pagina(titolo, 'Per chi: ' + [...new Set(voci.filter(x => x.modulo === m).flatMap(x => String(x.ruoli || '').split(',')).map(x => x.trim()).filter(Boolean))].join(', '), corpo));
    console.log('manuale', m);
  }
  if (process.env.MOD) { await b.close(); return; }
  // manuale dell'app (telefono)
  const ctx = await b.newContext({ viewport: { width: 390, height: 780 }, deviceScaleFactor: 1 }); const a = await ctx.newPage();
  await a.goto('http://127.0.0.1:8090/app/'); await a.waitForSelector('#usr');
  const passi = []; const foto = async (t) => { await a.waitForTimeout(900); passi.push([t, (await a.screenshot({ type: 'jpeg', quality: 65 })).toString('base64')]) };
  await foto("Al primo accesso: scrivi l'utente e la password che ti ha dato l'ufficio e premi «Entra».");
  await a.fill('#usr', 'adardi.antonio'); await a.fill('#pwd', 'Prova12345xy'); await a.click('#vai'); await a.waitForSelector('.tast button[data-n="1"]');
  await foto("Scegli un PIN di 6 cifre e scrivilo due volte: da qui in poi l'app si apre con il PIN.");
  for (let k = 0; k < 2; k++) { for (const n of '123456') await a.click(`.tast button[data-n="${n}"]`); await a.waitForTimeout(700) }
  await a.waitForSelector('#imp'); await foto("La pagina iniziale mostra solo le funzioni del tuo lavoro. In alto: il tuo nome, se sei in linea e quante azioni sono da inviare.");
  await foto("In alto a destra c'è 🐞: premilo quando qualcosa non va o hai un'idea.");
  await a.click('#segna'); await a.waitForSelector('#sgX'); await a.fill('#sgX', 'Esempio: il pulsante non risponde'); await foto("Scrivi cosa hai fatto e cosa è successo. L'immagine della schermata parte con la segnalazione; premi «Invia».");
  await a.click('[data-ind]'); await a.waitForSelector('#imp'); await a.click('#imp'); await a.waitForSelector('#assB');
  await foto("«Telefono e aiuto»: i tuoi dati, la versione dell'app con «Cerca aggiornamenti», «Aggiorna i dati adesso», cambio di PIN e password.");
  await a.click('#assB'); await a.waitForSelector('[data-r="1"]'); await foto("«🆘 Chiedi assistenza all'ufficio»: dopo la conferma l'ufficio vede la schermata dell'app (solo dell'app) e può indicarti dove premere.");
  await a.click('[data-r="1"]'); await a.waitForSelector('#assBar'); await foto("Finché l'assistenza è attiva c'è la fascia rossa: premi «Termina» quando hai finito.");
  await a.click('#assFine');
  let corpo = '<h2>Usare l\'app passo passo</h2>' + passi.map(([t, i], k) => `<div class="passo tel"><div class="n">${k + 1}</div><div>${esc(t)}<br><img src="data:image/jpeg;base64,${i}" alt=""></div></div>`).join('');
  corpo += `<h2>Aggiornamenti</h2><p>L'app si aggiorna da sola: quando c'è una versione nuova compare «✨ Aggiornamento dell'app pronto – Aggiorna ora». Se serve installare una versione nuova compare «📲 Scarica e installa»: la prima volta Android chiede di consentire a «IGSA lavoro» di installare app.</p>`;
  fs.writeFileSync(`${OUT}/app-igsa-lavoro.html`, pagina("L'app IGSA lavoro sul telefono", 'Per chi: tutti quelli che usano l\'app', corpo));
  console.log('manuale app');
  await b.close();
})();
