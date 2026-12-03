# Caricamento dei documenti dei mezzi (e dei manuali per modello) nel programma IGSA (igsait.com)
# Legge elenco_mezzi_file.csv (nella stessa cartella dello script) e manda al programma i file non ancora caricati.
# Si può interrompere e rilanciare: riparte da dove era arrivato. Il codice vale 10 giorni.
$ErrorActionPreference = "Stop"
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$Url   = "https://igsait.com/api.php?a=dip_doc_upload"
$Token = "(codice temporaneo)"
$Pezzo = 8MB
$Cartella = Split-Path -Parent $MyInvocation.MyCommand.Path
$Log = Join-Path $Cartella "caricamento_mezzi_log.txt"
$Elenco = @{}
Import-Csv -LiteralPath (Join-Path $Cartella "elenco_mezzi_file.csv") -Delimiter ";" -Encoding UTF8 | ForEach-Object { $Elenco[$_.k] = $_ }
Write-Host "File nell'elenco: $($Elenco.Count)"
$h = @{ "X-Token" = $Token }
$daFare = @((Invoke-RestMethod -Uri $Url -Headers $h -Method Get).file | Where-Object { $Elenco.ContainsKey($_[0]) })   # solo i file dei mezzi
Write-Host "Da caricare: $($daFare.Count)"
$n = 0; $errori = 0; $inizio = Get-Date
foreach ($x in $daFare) {
  $k = $x[0]; $off = [int64]$x[1]; $n++
  $r = $Elenco[$k]
  if (-not $r) { continue }
  $p = $r.percorso
  if (-not (Test-Path -LiteralPath $p)) { Add-Content -LiteralPath $Log "NON TROVATO`t$p"; $errori++; continue }
  $tent = 0
  while ($true) {
    try {
      $fs = [System.IO.File]::OpenRead($p)
      try {
        $tot = $fs.Length
        if ($off -gt $tot) { $off = 0 }
        if ($tot -eq 0) {
          $hh = @{ "X-Token" = $Token; "X-File" = $k; "X-Offset" = "0"; "X-Totale" = "0" }
          $null = Invoke-RestMethod -Uri $Url -Method Post -Headers $hh -Body ([byte[]]@()) -ContentType "application/octet-stream"
        }
        while ($off -lt $tot) {
          $len = [int][Math]::Min($Pezzo, $tot - $off)
          $buf = New-Object byte[] $len
          $null = $fs.Seek($off, 'Begin'); $letti = 0
          while ($letti -lt $len) { $letti += $fs.Read($buf, $letti, $len - $letti) }
          $hh = @{ "X-Token" = $Token; "X-File" = $k; "X-Offset" = "$off"; "X-Totale" = "$tot" }
          $res = Invoke-RestMethod -Uri $Url -Method Post -Headers $hh -Body $buf -ContentType "application/octet-stream"
          if ($res.ok -eq $false -and $res.ricevuti -ne $null) { $off = [int64]$res.ricevuti } else { $off += $len }
        }
      } finally { $fs.Close() }
      break
    } catch {
      $tent++
      if ($tent -ge 3) { Add-Content -LiteralPath $Log "ERRORE`t$p`t$($_.Exception.Message)"; $errori++; break }
      Start-Sleep -Seconds 5; $off = 0
    }
  }
  if ($n % 25 -eq 0) {
    $min = ((Get-Date) - $inizio).TotalMinutes
    Write-Host ("{0} di {1} file ({2:N1} minuti, errori {3})" -f $n, $daFare.Count, $min, $errori)
  }
}
Write-Host "Finito: $n file elaborati, $errori errori (vedi caricamento_mezzi_log.txt)."
