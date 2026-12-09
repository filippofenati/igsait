# Installazione dell'agente del collegamento Project -> programma IGSA
# Da lanciare UNA volta sul PC o server dell'ufficio che resta acceso e vede la cartella di Project (J:\Ditte\IGSA):
#   tasto destro sul file -> "Esegui con PowerShell"   oppure   powershell -ExecutionPolicy Bypass -File .\prj_installa.ps1
# Cosa fa: copia l'agente in C:\IGSA\AgenteProject, scarica Python (versione portatile ufficiale, python.org),
# fa una prima prova e crea l'operazione pianificata «IGSA Agente Project»: ogni 15 minuti l'agente chiede al programma se è ora del giro
# (orari stabiliti nella pagina, di base 2 volte al giorno, o richiesta «Allinea adesso») e, se no, esce subito.
# Sicurezza: meglio un utente Windows dedicato con il solo permesso di LETTURA sulla cartella di Project;
# la cartella dell'agente resta modificabile solo dagli amministratori.
param([int]$Minuti = 15, [string]$Destinazione = "C:\IGSA\AgenteProject", [string]$Nome = "IGSA Agente Project")
$ErrorActionPreference = "Stop"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$Qui = Split-Path -Parent $MyInvocation.MyCommand.Path
Write-Host "Installazione dell'agente Project in $Destinazione" -ForegroundColor Cyan
trap { Write-Host "ERRORE: $_" -ForegroundColor Red; Read-Host "Premi Invio per chiudere"; exit 1 }
Get-ChildItem -Path $Qui -Recurse | Unblock-File -ErrorAction SilentlyContinue   # file scaricati da internet
New-Item -ItemType Directory -Force -Path $Destinazione | Out-Null
Copy-Item -Path (Join-Path $Qui "*") -Destination $Destinazione -Recurse -Force

# cartella di Project: un'unità mappata (J:) non si vede dalle operazioni pianificate, quindi si usa il percorso di rete (\\server\...)
$ini = Join-Path $Destinazione "prj_agente.ini"
$testo = Get-Content -LiteralPath $ini -Raw -Encoding UTF8
if ($testo -match "cartella\s*=\s*([A-Za-z]):\\(.*)") {
  $lettera = $Matches[1]; $resto = $Matches[2].Trim()
  $unc = (Get-ItemProperty -Path "HKCU:\Network\$lettera" -ErrorAction SilentlyContinue).RemotePath   # unità mappata salvata (si vede anche da amministratore)
  if (-not $unc) { $unc = (Get-CimInstance Win32_MappedLogicalDisk -ErrorAction SilentlyContinue | Where-Object { $_.DeviceID -eq "$($lettera):" }).ProviderName }
  if (-not $unc) { $unc = Read-Host "Percorso di rete dell'unità $($lettera): (es. \\server\condivisione; lo vedi con il comando 'net use' in un PowerShell normale)" }
  if ($unc) { $nuova = Join-Path $unc $resto; $testo = $testo -replace "cartella\s*=.*", "cartella = $nuova"; Set-Content -LiteralPath $ini -Value $testo -Encoding UTF8; Write-Host "Cartella di Project: $nuova" }
  else { Write-Host "Attenzione: non trovo il percorso di rete di $($lettera): uso $($lettera):\$resto (funziona solo con l'utente collegato)" -ForegroundColor Yellow }
}

# Python portatile (solo se manca)
$py = Join-Path $Destinazione "python\python.exe"
if (-not (Test-Path $py)) {
  Write-Host "Scarico Python portatile da python.org..."
  $zip = Join-Path $env:TEMP "python-embed.zip"
  try { Invoke-WebRequest -Uri "https://www.python.org/ftp/python/3.12.8/python-3.12.8-embed-amd64.zip" -OutFile $zip -UseBasicParsing }
  catch { throw "Non riesco a scaricare Python da python.org (firewall o proxy?): $($_.Exception.Message)" }
  Expand-Archive -LiteralPath $zip -DestinationPath (Join-Path $Destinazione "python") -Force
  Remove-Item $zip
}

$soloArchivio = (Get-Content -LiteralPath $ini -Raw -Encoding UTF8) -match "(?m)^\s*project\s*=\s*no"   # agente della sola cartella 150_Cantieri
Write-Host "Prima prova (la prima volta può durare diversi minuti)..." -ForegroundColor Cyan
if ($soloArchivio) {
  $arc = ([regex]::Match((Get-Content -LiteralPath $ini -Raw -Encoding UTF8), "(?m)^\s*archivio\s*=\s*(.+)$")).Groups[1].Value.Trim()
  if (-not (Test-Path -LiteralPath $arc)) { throw "Da questo PC non vedo la cartella $arc (controlla rete e permessi, poi rilancia)." }
  Write-Host "Prima leggo l'elenco dei file della cartella (oltre 300.000): qualche minuto, ogni 25.000 file compare una riga. Poi chiedo utente e password." -ForegroundColor Cyan
  & $py (Join-Path $Destinazione "prj_agente.py") --archivio --ore 0.1
} else { & $py (Join-Path $Destinazione "prj_agente.py") --subito }
Write-Host "Esito della prova: $LASTEXITCODE (0 = tutto bene; vedi prj_agente.log)"

# operazione pianificata: anche senza utente collegato, con le credenziali dell'utente che vede la cartella di Project
$cosa = if ($soloArchivio) { "alla cartella 150_Cantieri" } else { "alla cartella di Project" }
Write-Host "Creo l'operazione pianificata. Inserisci l'utente Windows che vede $cosa (meglio un utente dedicato con sola lettura) e la sua password." -ForegroundColor Cyan
$cred = Get-Credential -UserName "$env:USERDOMAIN\$env:USERNAME" -Message "Utente con accesso in lettura $cosa"
# cartella dell'agente: modificabile solo da amministratori e sistema, l'utente dell'agente scrive solo stato e registro
icacls $Destinazione /inheritance:r /grant:r "*S-1-5-32-544:(OI)(CI)F" "*S-1-5-18:(OI)(CI)F" "$($cred.UserName):(OI)(CI)RX" | Out-Null
foreach ($sub in @("stato")) { New-Item -ItemType Directory -Force -Path (Join-Path $Destinazione $sub) | Out-Null; icacls (Join-Path $Destinazione $sub) /grant "$($cred.UserName):(OI)(CI)M" | Out-Null }
icacls $Destinazione /grant "$($cred.UserName):(M)" | Out-Null   # file di registro e blocco nella cartella principale (senza ereditarietà sui file del programma)
foreach ($f in @("prj_agente.log", "prj_agente.log.1")) { $p = Join-Path $Destinazione $f; if (Test-Path $p) { icacls $p /grant "$($cred.UserName):(M)" | Out-Null } }
$azione = New-ScheduledTaskAction -Execute $py -Argument "`"$(Join-Path $Destinazione 'prj_agente.py')`"" -WorkingDirectory $Destinazione
$quando = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(2) -RepetitionInterval (New-TimeSpan -Minutes $Minuti)
$opz = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Hours 3) -MultipleInstances IgnoreNew -StartWhenAvailable
Register-ScheduledTask -TaskName $Nome -Action $azione -Trigger $quando -Settings $opz -User $cred.UserName -Password $cred.GetNetworkCredential().Password -RunLevel Limited -Force | Out-Null
if ($soloArchivio) { Write-Host "Fatto. L'agente parte ogni $Minuti minuti e legge la cartella 150_Cantieri; lo stato si vede nel programma: Strade e autostrade -> Archivio cartella 150 -> Scansione." -ForegroundColor Green }
else { Write-Host "Fatto. L'agente parte ogni $Minuti minuti; lo stato si vede nel programma: Amministrazione -> Collegamento Project." -ForegroundColor Green }
Read-Host "Premi Invio per chiudere"
