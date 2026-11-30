@echo off
setlocal EnableDelayedExpansion
title Copia tabelle analitica Project Edilizia
echo ============================================================
echo   Copia delle tabelle di contabilita' analitica (Project)
echo   I file originali NON vengono modificati: viene fatta una copia.
echo ============================================================
echo.

rem --- cartella dei dati: argomento, oppure la cartella dove si trova questo file, oppure richiesta
set "SRC=%~1"
if "%SRC%"=="" if exist "%~dp0CANRIGHE.DBF" set "SRC=%~dp0"
if "%SRC%"=="" (
  echo Incolla il percorso della cartella che contiene i file .DBF
  echo  ^(es. \\SERVER\Project\Dati  oppure  C:\Project\Dati^) e premi Invio:
  set /p "SRC=> "
)
if not defined SRC (echo Nessun percorso indicato.& pause & exit /b 1)
set "SRC=%SRC:"=%"
if "%SRC:~-1%"=="\" set "SRC=%SRC:~0,-1%"
if not exist "%SRC%\CANRIGHE.DBF" (
  echo.
  echo ATTENZIONE: in "%SRC%" non trovo CANRIGHE.DBF.
  echo Controlla il percorso ^(deve essere la cartella con i file .DBF^) e riprova.
  pause
  exit /b 1
)

for /f %%d in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmm"') do set "STAMP=%%d"
set "DEST=%USERPROFILE%\Desktop\analitica_project_%STAMP%"
mkdir "%DEST%" >nul 2>&1

rem --- tabelle usate dalla query dell'analitica (CANTESTE/CANRIGHE sono le principali)
set "TABELLE=CANTESTE CANRIGHE CDCEDILI CANVDS CDCECLASSE TECNICI DIPENDENTI MANMOV MEZZI TIPIMEZ MEZMOV MAGART ANAGRAFE TESTE DOCTES DOCRIG"

set "MANCANTI="
set /a N=0
echo.
echo Copio da: %SRC%
echo Verso   : %DEST%
echo.
for %%t in (%TABELLE%) do (
  if exist "%SRC%\%%t.DBF" (
    copy /Y "%SRC%\%%t.DBF" "%DEST%\" >nul && (set /a N+=1 & echo   copiato %%t.DBF) || echo   ERRORE nella copia di %%t.DBF ^(file in uso?^)
    if exist "%SRC%\%%t.FPT" copy /Y "%SRC%\%%t.FPT" "%DEST%\" >nul && echo   copiato %%t.FPT
  ) else (
    set "MANCANTI=!MANCANTI! %%t"
  )
)

echo.
echo Creo lo zip...
powershell -NoProfile -Command "Compress-Archive -Path '%DEST%\*' -DestinationPath '%DEST%.zip' -Force"

echo.
echo ============================================================
echo  Tabelle copiate: %N%
if defined MANCANTI echo  Non trovate:%MANCANTI%
echo.
echo  File da inviare: %DEST%.zip
echo ============================================================
explorer /select,"%DEST%.zip"
pause
