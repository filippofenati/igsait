// Copia i file dell'app (cartella app/ del gestionale) in www/ e imposta l'indirizzo del server.
const fs = require("fs"), path = require("path");
const da = path.join(__dirname, "..", "..", "app"), a = path.join(__dirname, "..", "www");
const server = process.env.IGSA_SERVER || "https://igsait.com/";
fs.rmSync(a, { recursive: true, force: true }); fs.mkdirSync(a, { recursive: true });
for (const f of fs.readdirSync(da)) if (f !== "sw.js") fs.copyFileSync(path.join(da, f), path.join(a, f));   // nell'app installata il service worker non serve
fs.writeFileSync(path.join(a, "config.js"), `window.IGSA_SERVER = ${JSON.stringify(server)};\n`);
console.log("www pronto, server:", server);
