# App «IGSA lavoro» per Android e iPhone

L'app è fatta con le stesse pagine della cartella `app/` del gestionale (che funzionano anche dal browser: https://igsait.com/app/),
racchiuse con [Capacitor](https://capacitorjs.com) in un'app vera da pubblicare negli store. In più, rispetto al browser, l'app installata:

- prende la posizione ogni 2 ore **anche con il telefono in tasca** (solo mentre la timbratura è aperta e se il parametro è attivo nella Control room);
- apre i documenti della squadra con le app del telefono (lettore PDF, foto);
- non dipende dal browser per le notifiche (fase successiva).

## Cosa serve

| | Android | iPhone |
|---|---|---|
| Computer | Windows, Mac o Linux con [Android Studio](https://developer.android.com/studio) | **Mac** con Xcode |
| Account | Google Play Console (25 $ una tantum, intestato a IGSA srl) | Apple Developer Program (99 $/anno, intestato a IGSA srl: serve il numero D-U-N-S) |
| Node.js | 20 o successivo | 20 o successivo |

## Preparare e compilare

```bash
cd mobile
npm install
npm run android      # copia app/ in www/, aggiorna il progetto e apre Android Studio
npm run ios          # (solo su Mac) la prima volta prima: npx cap add ios
```

In Android Studio: *Build → Generate Signed App Bundle* (file `.aab` da caricare su Google Play). Conservare la chiave di firma (keystore)
in un luogo sicuro: senza quella non si possono pubblicare gli aggiornamenti.

Per provare su un server diverso: `IGSA_SERVER=https://indirizzo/ npm run www`.

### iPhone: impostazioni da aggiungere in Xcode (`ios/App/App/Info.plist`)

- `NSLocationWhenInUseUsageDescription`: «La posizione si registra quando timbri l'inizio e la fine del lavoro.»
- `NSLocationAlwaysAndWhenInUseUsageDescription`: «Mentre la timbratura è aperta, la posizione si registra ogni 2 ore per gli avvisi sul rischio caldo e freddo.»
- `NSCameraUsageDescription`: «Per fotografare i problemi dei mezzi.»
- `UIBackgroundModes`: `location`

### Android

Le autorizzazioni (posizione anche in background, servizio in primo piano, fotocamera, notifiche) sono già nel file
`android/app/src/main/AndroidManifest.xml`. Google Play chiede, per la posizione in background, una dichiarazione con un breve video
che mostri a cosa serve: va spiegato che si usa solo con la timbratura aperta.

## Aggiornamenti

Quando cambiano i file di `app/` basta ripubblicare il sito: chi usa l'app dal browser li riceve subito. Per l'app degli store
si rifà `npm run android` / `npm run ios`, si aumenta il numero di versione (in `app/app.js`, `VERSIONE`, e nel progetto Android/iOS) e si ripubblica.

## Prima di attivare la posizione periodica

La posizione ogni 2 ore è spenta finché non si attiva in Control room → Parametri. Prima di attivarla servono:
l'informativa scritta ai lavoratori, l'accordo sindacale o l'autorizzazione dell'Ispettorato del lavoro (art. 4 dello Statuto dei lavoratori)
e la valutazione d'impatto (DPIA). Le posizioni periodiche si conservano per i giorni indicati nei parametri (90 di base) e poi si cancellano da sole.
