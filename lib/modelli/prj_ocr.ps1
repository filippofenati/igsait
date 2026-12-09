# Riconoscimento del testo (OCR) con il motore già presente in Windows 10/11 (Windows.Media.Ocr): nessun programma da installare, nessun dato che esce dal PC.
# Lo usa l'agente della cartella 150 (prj_agente.py 1.7) per le scansioni senza testo: PDF (pagine trasformate in immagine con Windows.Data.Pdf) o immagini.
# Uso: powershell -NoProfile -ExecutionPolicy Bypass -File prj_ocr.ps1 -File C:\...\copia.pdf -MaxPagine 20   -> testo su stdout (UTF-8)
param([Parameter(Mandatory = $true)][string]$File, [int]$MaxPagine = 20)
$ErrorActionPreference = "Stop"
[Console]::OutputEncoding = [Text.Encoding]::UTF8
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$metodi = [System.WindowsRuntimeSystemExtensions].GetMethods()
$asTaskOp = ($metodi | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
$asTaskAz = ($metodi | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' })[0]
function Attendi($op, [Type]$tipo) { $t = $asTaskOp.MakeGenericMethod($tipo).Invoke($null, @($op)); $t.Wait(-1) | Out-Null; $t.Result }
function AttendiAzione($op) { $t = $asTaskAz.Invoke($null, @($op)); $t.Wait(-1) | Out-Null }
[Windows.Storage.StorageFile, Windows.Storage, ContentType = WindowsRuntime] | Out-Null
[Windows.Storage.FileAccessMode, Windows.Storage, ContentType = WindowsRuntime] | Out-Null
[Windows.Storage.Streams.IRandomAccessStream, Windows.Storage.Streams, ContentType = WindowsRuntime] | Out-Null
[Windows.Storage.Streams.InMemoryRandomAccessStream, Windows.Storage.Streams, ContentType = WindowsRuntime] | Out-Null
[Windows.Data.Pdf.PdfDocument, Windows.Data.Pdf, ContentType = WindowsRuntime] | Out-Null
[Windows.Data.Pdf.PdfPageRenderOptions, Windows.Data.Pdf, ContentType = WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapDecoder, Windows.Graphics, ContentType = WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.SoftwareBitmap, Windows.Graphics, ContentType = WindowsRuntime] | Out-Null
[Windows.Media.Ocr.OcrEngine, Windows.Foundation, ContentType = WindowsRuntime] | Out-Null
[Windows.Media.Ocr.OcrResult, Windows.Foundation, ContentType = WindowsRuntime] | Out-Null
[Windows.Globalization.Language, Windows.Globalization, ContentType = WindowsRuntime] | Out-Null

$it = [Windows.Globalization.Language]::new("it")
$motore = if ([Windows.Media.Ocr.OcrEngine]::IsLanguageSupported($it)) { [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage($it) } else { [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages() }
if (-not $motore) { [Console]::Error.WriteLine("OCR di Windows non disponibile su questo PC (manca la lingua per il riconoscimento del testo)"); exit 3 }
if (-not [Windows.Media.Ocr.OcrEngine]::IsLanguageSupported($it)) { [Console]::Error.WriteLine("Attenzione: lingua italiana per l'OCR non installata, uso " + $motore.RecognizerLanguage.LanguageTag) }

function Riconosci($stream) {
  $dec = Attendi ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
  $bmp = Attendi ($dec.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
  $ris = Attendi ($motore.RecognizeAsync($bmp)) ([Windows.Media.Ocr.OcrResult])
  ($ris.Lines | ForEach-Object { $_.Text }) -join "`n"
}

$f = Attendi ([Windows.Storage.StorageFile]::GetFileFromPathAsync($File)) ([Windows.Storage.StorageFile])
if ($File -match '\.pdf$') {
  $pdf = Attendi ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($f)) ([Windows.Data.Pdf.PdfDocument])
  $n = [Math]::Min([int]$pdf.PageCount, $MaxPagine)
  Write-Output ("#PAGINE " + $pdf.PageCount)
  for ($i = 0; $i -lt $n; $i++) {
    $pag = $pdf.GetPage([uint32]$i)
    $s = [Windows.Storage.Streams.InMemoryRandomAccessStream]::new()
    $o = [Windows.Data.Pdf.PdfPageRenderOptions]::new()
    $larg = [Math]::Min(3000, [Math]::Max(1600, [double]$pag.Size.Width * 2.8))   # circa 200 dpi: abbastanza per leggere, sotto il limite del motore
    $o.DestinationWidth = [uint32]$larg
    AttendiAzione ($pag.RenderToStreamAsync($s, $o))
    Write-Output ("=== pagina " + ($i + 1) + " ===")
    Write-Output (Riconosci $s)
    $s.Dispose(); $pag.Dispose()
  }
} else {
  $s = Attendi ($f.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
  Write-Output "#PAGINE 1"
  Write-Output (Riconosci $s)
  $s.Dispose()
}
