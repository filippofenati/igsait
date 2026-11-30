Attribute VB_Name = "ModPrevisto"
Option Explicit

' =====================================================================
'  GENERA PREVISTO
'  Trasforma il mese teorico (giorni 1-28, 1 = lunedi, 28 = domenica)
'  delle righe P (budget) e A (assunzioni) del foglio DB nel calendario
'  reale del mese/anno scelto nel foglio "Previsto", applicando le
'  regole di gestione dei festivi.
' =====================================================================

Private Const SH_DB As String = "DB"
Private Const SH_OUT As String = "Previsto"
Private Const SH_FEST As String = "Festivi"

Private Const DB_FIRST_ROW As Long = 3
Private Const DB_COL_DAY1 As Long = 10        ' colonna J = giorno teorico 1

Private Const COL_DAY1 As Long = 6            ' colonna F = giorno 1 del mese
Private Const ROW_HDR As Long = 5             ' riga intestazione (numero giorno)
Private Const ROW_WDAY As Long = 6            ' giorno della settimana
Private Const ROW_TEOR As Long = 7            ' giorno teorico corrispondente
Private Const ROW_TOTP As Long = 8            ' totale generale P
Private Const ROW_TOTA As Long = 9            ' totale generale A
Private Const ROW_DIFF As Long = 10           ' differenza generale
Private Const ROW_FIRST As Long = 12          ' prima riga dei cantieri

Private Const R_PREVISTO As Integer = 1
Private Const R_NO As Integer = 2
Private Const R_PREC As Integer = 3
Private Const R_SUCC As Integer = 4

Private Const MARGINE As Long = 12            ' giorni extra calcolati prima/dopo il mese

' festivita caricate
Private fDate() As Long
Private fKey() As String
Private fCount As Long

Public gSilent As Boolean                     ' solo per test automatici

' ---------------------------------------------------------------------
Public Sub GeneraPrevisto()
    Dim wsDB As Worksheet, ws As Worksheet
    Dim anno As Long, mese As Long, nDays As Long, lastCol As Long
    Dim dFirst As Date, dLast As Date
    Dim db As Variant, lastDB As Long
    Dim i As Long, j As Long, k As Long, r As Long
    Dim calcMode As Long
    Dim festiviA As Boolean

    On Error GoTo Errore

    Set wsDB = ThisWorkbook.Worksheets(SH_DB)
    Set ws = ThisWorkbook.Worksheets(SH_OUT)

    ' ---- parametri ----
    anno = 0
    If IsNumeric(ws.Range("B1").Value) Then anno = CLng(ws.Range("B1").Value)
    mese = ParseMese(ws.Range("B2").Value)
    If anno < 2000 Or anno > 2100 Then Messaggio "Indicare un anno valido nella cella B1.": Exit Sub
    If mese < 1 Or mese > 12 Then Messaggio "Indicare un mese valido nella cella B2 (es. gennaio).": Exit Sub
    festiviA = (InStr(1, LCase$(CStr(ws.Range("B3").Value)), "sempre") = 0)

    dFirst = DateSerial(anno, mese, 1)
    dLast = DateSerial(anno, mese + 1, 0)
    nDays = Day(dLast)
    lastCol = COL_DAY1 + nDays - 1

    calcMode = Application.Calculation
    Application.ScreenUpdating = False
    Application.Calculation = -4135   ' xlCalculationManual

    ' ---- festivita ----
    CaricaFestivi anno

    ' ---- lettura DB ----
    lastDB = wsDB.Cells(wsDB.Rows.Count, 4).End(-4162).Row   ' xlUp
    If lastDB < DB_FIRST_ROW Then Messaggio "Il foglio DB non contiene righe.": GoTo Fine
    db = wsDB.Range(wsDB.Cells(1, 1), wsDB.Cells(lastDB, DB_COL_DAY1 + 27)).Value

    ' ---- pulizia output ----
    ws.Range(ws.Rows(4), ws.Rows(ws.Rows.Count)).Delete
    ws.Cells.FormatConditions.Delete

    ' ---- buffer di output ----
    Dim maxRows As Long, nOut As Long
    maxRows = (lastDB - DB_FIRST_ROW + 1) * 4 + 20
    Dim outF() As Variant, kind() As String, warn() As Long
    ReDim outF(1 To maxRows, 1 To lastCol)
    ReDim kind(1 To maxRows)
    ReDim warn(1 To maxRows)
    Dim grpFrom() As Long, grpTo() As Long, nGrp As Long
    ReDim grpFrom(1 To maxRows): ReDim grpTo(1 To maxRows)

    Dim valsP As Variant, valsA As Variant, sumA() As Double
    Dim regola As Integer, regA As Integer, cant As String, cli As String, lbl As String
    Dim idP As String, rowP As Long, rowA1 As Long, rowAn As Long, rowH As Long, rowTot As Long
    Dim nOver As Long, nota As String, isPadre As Boolean
    Dim used() As Boolean
    ReDim used(1 To lastDB)

    For i = DB_FIRST_ROW To lastDB
        If UCase$(Trim$(CStr(db(i, 4)))) = "P" Then
            If Sovrapposto(db(i, 1), db(i, 2), dFirst, dLast) Then
                idP = Trim$(CStr(db(i, 3)))
                cli = Trim$(CStr(db(i, 6)))
                cant = Trim$(CStr(db(i, 7)))
                lbl = cli & "  -  " & cant
                regola = ParseRegola(db(i, 9))

                ' intestazione cantiere
                nOut = nOut + 1: rowH = nOut
                kind(nOut) = "H"
                outF(nOut, 1) = UCase$(lbl)

                ' riga P
                nOut = nOut + 1: rowP = nOut
                kind(nOut) = "P"
                valsP = CalcolaRiga(db, i, regola, cant, dFirst, nDays)
                outF(nOut, 1) = lbl
                outF(nOut, 2) = "P"
                outF(nOut, 3) = "Budget ore previsto"
                outF(nOut, 4) = NomeRegola(regola)
                ScriviGiorni outF, nOut, valsP, nDays

                ' righe A collegate
                ReDim sumA(1 To nDays)
                rowA1 = nOut + 1
                For j = DB_FIRST_ROW To lastDB
                    If UCase$(Trim$(CStr(db(j, 4)))) = "A" Then
                        If Trim$(CStr(db(j, 5))) = idP And idP <> "" Then
                            used(j) = True
                            If Sovrapposto(db(j, 1), db(j, 2), dFirst, dLast) Then
                                If festiviA Then regA = regola Else regA = R_PREVISTO
                                valsA = CalcolaRiga(db, j, regA, cant, dFirst, nDays)
                                nOut = nOut + 1
                                kind(nOut) = "A"
                                outF(nOut, 1) = lbl
                                outF(nOut, 2) = "A"
                                outF(nOut, 3) = Trim$(CStr(db(j, 8)))
                                outF(nOut, 4) = NotaRigaA(db, j, cant, dFirst, dLast)
                                ScriviGiorni outF, nOut, valsA, nDays
                                For k = 1 To nDays: sumA(k) = sumA(k) + valsA(k): Next k
                            End If
                        End If
                    End If
                Next j
                rowAn = nOut

                ' totale A
                nOut = nOut + 1: rowTot = nOut
                kind(nOut) = "T"
                outF(nOut, 1) = lbl
                outF(nOut, 2) = "Tot A"
                outF(nOut, 3) = "Totale ore assunzione"
                For k = 1 To nDays
                    If rowAn >= rowA1 Then
                        outF(nOut, COL_DAY1 + k - 1) = "=SUM(" & ColL(COL_DAY1 + k - 1) & (rowA1 + ROW_FIRST - 1) & ":" & _
                            ColL(COL_DAY1 + k - 1) & (rowAn + ROW_FIRST - 1) & ")"
                    Else
                        outF(nOut, COL_DAY1 + k - 1) = 0
                    End If
                Next k

                ' differenza P - A
                nOut = nOut + 1
                kind(nOut) = "D"
                outF(nOut, 1) = lbl
                outF(nOut, 2) = "P-A"
                outF(nOut, 3) = "Differenza P - A"
                nOver = 0
                For k = 1 To nDays
                    outF(nOut, COL_DAY1 + k - 1) = "=ROUND(" & ColL(COL_DAY1 + k - 1) & (rowP + ROW_FIRST - 1) & "-" & _
                        ColL(COL_DAY1 + k - 1) & (rowTot + ROW_FIRST - 1) & ",2)"
                    If sumA(k) - valsP(k) > 0.005 Then nOver = nOver + 1
                Next k
                If nOver > 0 Then
                    outF(rowH, 4) = "ATTENZIONE: A > P in " & nOver & IIf(nOver = 1, " giorno", " giorni")
                    warn(rowH) = 1
                Else
                    outF(rowH, 4) = "OK: A <= P"
                End If

                If rowAn >= rowA1 Then
                    nGrp = nGrp + 1: grpFrom(nGrp) = rowA1: grpTo(nGrp) = rowAn
                End If

                ' riga vuota di separazione
                nOut = nOut + 1
                kind(nOut) = "S"
            End If
        End If
    Next i

    ' righe A senza riga P collegata
    Dim orfaneStart As Long
    For j = DB_FIRST_ROW To lastDB
        If UCase$(Trim$(CStr(db(j, 4)))) = "A" And Not used(j) Then
            isPadre = False
            For i = DB_FIRST_ROW To lastDB
                If UCase$(Trim$(CStr(db(i, 4)))) = "P" And Trim$(CStr(db(i, 3))) = Trim$(CStr(db(j, 5))) Then isPadre = True: Exit For
            Next i
            If Not isPadre And Sovrapposto(db(j, 1), db(j, 2), dFirst, dLast) Then
                If orfaneStart = 0 Then
                    nOut = nOut + 1: orfaneStart = nOut
                    kind(nOut) = "H"
                    outF(nOut, 1) = "RIGHE A SENZA RIGA P COLLEGATA (verificare Id padre)"
                    warn(nOut) = 1
                End If
                cant = Trim$(CStr(db(j, 7)))
                valsA = CalcolaRiga(db, j, R_PREVISTO, cant, dFirst, nDays)
                nOut = nOut + 1
                kind(nOut) = "A"
                outF(nOut, 1) = Trim$(CStr(db(j, 6))) & "  -  " & cant
                outF(nOut, 2) = "A"
                outF(nOut, 3) = Trim$(CStr(db(j, 8)))
                outF(nOut, 4) = "Id padre " & CStr(db(j, 5)) & " non trovato"
                ScriviGiorni outF, nOut, valsA, nDays
            End If
        End If
    Next j

    If nOut = 0 Then
        Messaggio "Nessun cantiere attivo nel mese selezionato."
        GoTo Fine
    End If

    ' totali di riga (colonna E)
    For r = 1 To nOut
        If kind(r) = "P" Or kind(r) = "A" Or kind(r) = "T" Or kind(r) = "D" Then
            outF(r, 5) = "=SUM(" & ColL(COL_DAY1) & (r + ROW_FIRST - 1) & ":" & ColL(lastCol) & (r + ROW_FIRST - 1) & ")"
        End If
    Next r

    ' ---- scrittura ----
    Dim lastRow As Long
    lastRow = ROW_FIRST + nOut - 1
    ws.Range(ws.Cells(ROW_FIRST, 1), ws.Cells(lastRow, lastCol)).Formula = SubArray(outF, nOut, lastCol)

    ScriviIntestazioni ws, dFirst, nDays, lastCol, lastRow

    FormattaOutput ws, kind, warn, nOut, lastCol, lastRow, dFirst, nDays, grpFrom, grpTo, nGrp

    ws.Range("H1").Value = "Generato il " & Format(Now, "dd/mm/yyyy hh:nn") & " - " & NomeMese(mese) & " " & anno
    ws.Range("H1").Font.Italic = True
    ws.Range("H1").Font.Color = RGB(89, 89, 89)

    Application.Calculation = calcMode
    Application.ScreenUpdating = True

    On Error Resume Next
    ws.Activate
    ActiveWindow.FreezePanes = False
    ActiveWindow.ScrollRow = 1
    ActiveWindow.ScrollColumn = 1
    ws.Cells(ROW_DIFF + 1, COL_DAY1).Select
    ActiveWindow.FreezePanes = True
    ws.Range("B1").Select
    On Error GoTo 0
    Exit Sub

Fine:
    Application.Calculation = calcMode
    Application.ScreenUpdating = True
    Exit Sub

Errore:
    Application.Calculation = -4105   ' xlCalculationAutomatic
    Application.ScreenUpdating = True
    Messaggio "Errore durante la generazione: " & Err.Description
End Sub

' ---------------------------------------------------------------------
'  Calcolo di una riga: dal mese teorico al mese reale con i festivi
' ---------------------------------------------------------------------
Private Function CalcolaRiga(db As Variant, ByVal r As Long, ByVal regola As Integer, _
                             ByVal cant As String, ByVal dFirst As Date, ByVal nDays As Long) As Variant
    Dim res() As Double, outV() As Double
    Dim k As Long, d As Date, t As Date, h As Double, idx As Long
    ReDim res(1 - MARGINE To nDays + MARGINE)
    ReDim outV(1 To nDays)

    For k = 1 - MARGINE To nDays + MARGINE
        d = dFirst + k - 1
        If InValidita(db(r, 1), db(r, 2), d) Then
            h = Num(db(r, DB_COL_DAY1 + GiornoTeorico(d) - 1))
            If h <> 0 Then
                If regola = R_PREVISTO Or Not IsFestivo(d, cant) Then
                    res(k) = res(k) + h
                ElseIf regola = R_PREC Then
                    t = d - 1
                    Do While Not IsLavorativo(t, cant): t = t - 1: Loop
                    idx = k - CLng(d - t)
                    If idx >= LBound(res) Then res(idx) = res(idx) + h
                ElseIf regola = R_SUCC Then
                    t = d + 1
                    Do While Not IsLavorativo(t, cant): t = t + 1: Loop
                    idx = k + CLng(t - d)
                    If idx <= UBound(res) Then res(idx) = res(idx) + h
                End If
                ' R_NO: il festivo resta a zero
            End If
        End If
    Next k

    For k = 1 To nDays: outV(k) = res(k): Next k
    CalcolaRiga = outV
End Function

' giorno del mese teorico (1-28) corrispondente a una data reale:
' settimana del mese (lun-dom, la 1a e' quella che contiene il giorno 1)
' ciclica su 4 settimane + giorno della settimana
Public Function GiornoTeorico(ByVal d As Date) As Long
    Dim primo As Date, offs As Long, sett As Long
    primo = DateSerial(Year(d), Month(d), 1)
    offs = Weekday(primo, vbMonday) - 1
    sett = (Day(d) - 1 + offs) \ 7
    GiornoTeorico = (sett Mod 4) * 7 + Weekday(d, vbMonday)
End Function

Private Function IsLavorativo(ByVal d As Date, ByVal cant As String) As Boolean
    IsLavorativo = (Weekday(d, vbMonday) <> 7) And Not IsFestivo(d, cant)
End Function

Public Function IsFestivo(ByVal d As Date, Optional ByVal cant As String = "") As Boolean
    Dim i As Long, s As Long
    s = CLng(d)
    For i = 1 To fCount
        If fDate(i) = s Then
            If fKey(i) = "" Then
                IsFestivo = True: Exit Function
            ElseIf InStr(1, UCase$(cant), fKey(i)) > 0 Then
                IsFestivo = True: Exit Function
            End If
        End If
    Next i
End Function

Private Sub CaricaFestivi(ByVal anno As Long)
    Dim y As Long, p As Date
    fCount = 0
    ReDim fDate(1 To 200): ReDim fKey(1 To 200)
    For y = anno - 1 To anno + 1
        AddF DateSerial(y, 1, 1), ""
        AddF DateSerial(y, 1, 6), ""
        p = Pasqua(y)
        AddF p, ""
        AddF p + 1, ""
        AddF DateSerial(y, 4, 25), ""
        AddF DateSerial(y, 5, 1), ""
        AddF DateSerial(y, 6, 2), ""
        AddF DateSerial(y, 8, 15), ""
        If y >= 2026 Then AddF DateSerial(y, 10, 4), ""   ' San Francesco (L. 151/2025)
        AddF DateSerial(y, 11, 1), ""
        AddF DateSerial(y, 12, 8), ""
        AddF DateSerial(y, 12, 25), ""
        AddF DateSerial(y, 12, 26), ""
    Next y

    ' festivita aggiuntive (patroni, chiusure) dal foglio Festivi
    Dim wsF As Worksheet, r As Long, lastR As Long, v As Variant
    On Error Resume Next
    Set wsF = ThisWorkbook.Worksheets(SH_FEST)
    On Error GoTo 0
    If wsF Is Nothing Then Exit Sub
    lastR = wsF.Cells(wsF.Rows.Count, 1).End(-4162).Row
    For r = 5 To lastR
        v = wsF.Cells(r, 1).Value
        If IsDate(v) Then
            AddF CDate(v), UCase$(Trim$(CStr(wsF.Cells(r, 3).Value)))
        End If
    Next r
End Sub

Private Sub AddF(ByVal d As Date, ByVal key As String)
    fCount = fCount + 1
    If fCount > UBound(fDate) Then
        ReDim Preserve fDate(1 To fCount + 100)
        ReDim Preserve fKey(1 To fCount + 100)
    End If
    fDate(fCount) = CLng(d)
    fKey(fCount) = key
End Sub

Private Function Pasqua(ByVal y As Long) As Date
    Dim a As Long, b As Long, c As Long, d As Long, e As Long, f As Long
    Dim g As Long, h As Long, i As Long, k As Long, l As Long, m As Long
    a = y Mod 19: b = y \ 100: c = y Mod 100
    d = b \ 4: e = b Mod 4: f = (b + 8) \ 25
    g = (b - f + 1) \ 3
    h = (19 * a + b - d - g + 15) Mod 30
    i = c \ 4: k = c Mod 4
    l = (32 + 2 * e + 2 * i - h - k) Mod 7
    m = (a + 11 * h + 22 * l) \ 451
    Pasqua = DateSerial(y, (h + l - 7 * m + 114) \ 31, ((h + l - 7 * m + 114) Mod 31) + 1)
End Function

' ---------------------------------------------------------------------
'  Intestazioni e formattazione
' ---------------------------------------------------------------------
Private Sub ScriviIntestazioni(ws As Worksheet, ByVal dFirst As Date, ByVal nDays As Long, _
                               ByVal lastCol As Long, ByVal lastRow As Long)
    Dim gg As Variant, k As Long, d As Date, c As Long
    gg = Array("lun", "mar", "mer", "gio", "ven", "sab", "dom")

    ws.Range("A4").Value = "Legenda:"
    ws.Range("B4").Value = "festivo"
    ws.Range("B4").Interior.Color = RGB(255, 199, 206)
    ws.Range("C4").Value = "domenica"
    ws.Range("C4").Interior.Color = RGB(217, 217, 217)
    ws.Range("D4").Value = "A > P (ore assunzione oltre il budget)"
    ws.Range("D4").Interior.Color = RGB(255, 199, 206)
    ws.Range("D4").Font.Color = RGB(156, 0, 6)
    ws.Range("A4:D4").Font.Size = 8

    ws.Cells(ROW_HDR, 1).Value = "Cliente - Cantiere"
    ws.Cells(ROW_HDR, 2).Value = "Tipo"
    ws.Cells(ROW_HDR, 3).Value = "Dipendente / Descrizione"
    ws.Cells(ROW_HDR, 4).Value = "Gestione festivi / Note"
    ws.Cells(ROW_HDR, 5).Value = "Totale"
    ws.Cells(ROW_WDAY, 4).Value = "giorno settimana"
    ws.Cells(ROW_TEOR, 4).Value = "giorno teorico (1-28)"

    For k = 1 To nDays
        d = dFirst + k - 1
        c = COL_DAY1 + k - 1
        ws.Cells(ROW_HDR, c).Value = k
        ws.Cells(ROW_WDAY, c).Value = gg(Weekday(d, vbMonday) - 1)
        ws.Cells(ROW_TEOR, c).Value = GiornoTeorico(d)
    Next k

    ' totali generali
    Dim rng As String
    ws.Cells(ROW_TOTP, 1).Value = "TOTALE GENERALE"
    ws.Cells(ROW_TOTP, 2).Value = "P"
    ws.Cells(ROW_TOTP, 3).Value = "Totale budget previsto"
    ws.Cells(ROW_TOTA, 2).Value = "A"
    ws.Cells(ROW_TOTA, 3).Value = "Totale ore assunzione"
    ws.Cells(ROW_DIFF, 2).Value = "P-A"
    ws.Cells(ROW_DIFF, 3).Value = "Differenza P - A"
    For c = 5 To lastCol
        rng = ColL(c) & "$" & ROW_FIRST & ":" & ColL(c) & "$" & lastRow
        ws.Cells(ROW_TOTP, c).Formula = "=SUMIF($B$" & ROW_FIRST & ":$B$" & lastRow & ",""P""," & rng & ")"
        ws.Cells(ROW_TOTA, c).Formula = "=SUMIF($B$" & ROW_FIRST & ":$B$" & lastRow & ",""A""," & rng & ")"
        ws.Cells(ROW_DIFF, c).Formula = "=ROUND(" & ColL(c) & ROW_TOTP & "-" & ColL(c) & ROW_TOTA & ",2)"
    Next c
End Sub

Private Sub FormattaOutput(ws As Worksheet, kind() As String, warn() As Long, ByVal nOut As Long, _
                           ByVal lastCol As Long, ByVal lastRow As Long, ByVal dFirst As Date, ByVal nDays As Long, _
                           grpFrom() As Long, grpTo() As Long, ByVal nGrp As Long)
    Dim r As Long, rr As Long, k As Long, c As Long, d As Date
    Dim full As Range, rowR As Range
    Const NUMFMT As String = "#,##0.00;[Red]-#,##0.00;"

    ' colonne
    ws.Columns(1).ColumnWidth = 34
    ws.Columns(2).ColumnWidth = 14
    ws.Columns(3).ColumnWidth = 28
    ws.Columns(4).ColumnWidth = 26
    ws.Columns(5).ColumnWidth = 9
    ws.Range(ws.Columns(COL_DAY1), ws.Columns(COL_DAY1 + 30)).ColumnWidth = 6.3

    Set full = ws.Range(ws.Cells(ROW_HDR, 1), ws.Cells(lastRow, lastCol))
    full.Font.Name = "Calibri"
    full.Font.Size = 9
    full.VerticalAlignment = -4108   ' xlCenter
    ws.Range(ws.Cells(ROW_HDR, 2), ws.Cells(lastRow, 2)).HorizontalAlignment = -4108
    ws.Range(ws.Cells(ROW_TOTP, 5), ws.Cells(lastRow, lastCol)).NumberFormat = NUMFMT

    ' intestazione giorni
    With ws.Range(ws.Cells(ROW_HDR, 1), ws.Cells(ROW_TEOR, lastCol))
        .Interior.Color = RGB(242, 242, 242)
        .HorizontalAlignment = -4108
    End With
    With ws.Range(ws.Cells(ROW_HDR, 1), ws.Cells(ROW_HDR, lastCol))
        .Font.Bold = True
        .Interior.Color = RGB(31, 56, 100)
        .Font.Color = RGB(255, 255, 255)
    End With
    ws.Range(ws.Cells(ROW_TEOR, 1), ws.Cells(ROW_TEOR, lastCol)).Font.Color = RGB(128, 128, 128)
    ws.Range(ws.Cells(ROW_WDAY, 4), ws.Cells(ROW_TEOR, 4)).HorizontalAlignment = -4152 ' right

    For k = 1 To nDays
        d = dFirst + k - 1
        c = COL_DAY1 + k - 1
        If IsFestivo(d, "") Then
            ws.Range(ws.Cells(ROW_HDR, c), ws.Cells(ROW_TEOR, c)).Interior.Color = RGB(255, 199, 206)
            ws.Range(ws.Cells(ROW_HDR, c), ws.Cells(ROW_TEOR, c)).Font.Color = RGB(156, 0, 6)
        ElseIf Weekday(d, vbMonday) = 7 Then
            ws.Range(ws.Cells(ROW_HDR, c), ws.Cells(ROW_TEOR, c)).Interior.Color = RGB(191, 191, 191)
            ws.Range(ws.Cells(ROW_HDR, c), ws.Cells(ROW_TEOR, c)).Font.Color = RGB(0, 0, 0)
        End If
    Next k

    ' totali generali
    With ws.Range(ws.Cells(ROW_TOTP, 1), ws.Cells(ROW_DIFF, lastCol))
        .Font.Bold = True
        .Interior.Color = RGB(255, 242, 204)
    End With
    ws.Range(ws.Cells(ROW_TOTP, 1), ws.Cells(ROW_DIFF, 1)).Font.Size = 10
    ws.Range(ws.Cells(ROW_DIFF, 1), ws.Cells(ROW_DIFF, lastCol)).Borders(9).Weight = -4138  ' bottom medium

    ' righe cantieri
    For r = 1 To nOut
        rr = ROW_FIRST + r - 1
        Set rowR = ws.Range(ws.Cells(rr, 1), ws.Cells(rr, lastCol))
        Select Case kind(r)
            Case "H"
                rowR.Interior.Color = RGB(47, 84, 150)
                rowR.Font.Color = RGB(255, 255, 255)
                rowR.Font.Bold = True
                rowR.Font.Size = 10
                rowR.RowHeight = 18
                If warn(r) = 1 Then
                    ws.Cells(rr, 4).Interior.Color = RGB(255, 199, 206)
                    ws.Cells(rr, 4).Font.Color = RGB(156, 0, 6)
                Else
                    ws.Cells(rr, 4).Font.Color = RGB(198, 239, 206)
                End If
            Case "P"
                rowR.Interior.Color = RGB(221, 235, 247)
                rowR.Font.Bold = True
                ws.Cells(rr, 1).Font.Color = RGB(128, 128, 128)
                ws.Cells(rr, 1).Font.Bold = False
            Case "A"
                ws.Cells(rr, 1).Font.Color = RGB(166, 166, 166)
                ws.Cells(rr, 4).Font.Color = RGB(192, 0, 0)
            Case "T"
                rowR.Interior.Color = RGB(237, 237, 237)
                rowR.Font.Bold = True
                ws.Cells(rr, 1).Font.Color = RGB(128, 128, 128)
                ws.Cells(rr, 1).Font.Bold = False
                rowR.Borders(8).Weight = 2      ' top thin
            Case "D"
                rowR.Font.Bold = True
                ws.Cells(rr, 1).Font.Color = RGB(128, 128, 128)
                ws.Cells(rr, 1).Font.Bold = False
                rowR.Borders(9).Weight = -4138  ' bottom medium
            Case "S"
                rowR.RowHeight = 8
        End Select
    Next r

    ' separatore settimane (bordo a sinistra di ogni lunedi) e domeniche
    For k = 1 To nDays
        d = dFirst + k - 1
        c = COL_DAY1 + k - 1
        If Weekday(d, vbMonday) = 1 Then
            ws.Range(ws.Cells(ROW_HDR, c), ws.Cells(lastRow, c)).Borders(7).Weight = 2  ' left thin
            ws.Range(ws.Cells(ROW_HDR, c), ws.Cells(lastRow, c)).Borders(7).Color = RGB(128, 128, 128)
        End If
    Next k
    ws.Range(ws.Cells(ROW_HDR, COL_DAY1), ws.Cells(lastRow, COL_DAY1)).Borders(7).Weight = -4138
    ws.Range(ws.Cells(ROW_HDR, 5), ws.Cells(lastRow, 5)).Font.Bold = True

    ' evidenziazione A > P: formattazione condizionale sulle righe differenza
    Dim u As Range
    Set u = ws.Range(ws.Cells(ROW_DIFF, 5), ws.Cells(ROW_DIFF, lastCol))
    For r = 1 To nOut
        If kind(r) = "D" Then
            Set u = Union(u, ws.Range(ws.Cells(ROW_FIRST + r - 1, 5), ws.Cells(ROW_FIRST + r - 1, lastCol)))
        End If
    Next r
    AggiungiEvidenziazione u

    ' raggruppamento righe A (si possono comprimere con i pulsanti 1/2 a sinistra)
    On Error Resume Next
    ws.Outline.SummaryRow = 1    ' xlSummaryBelow
    For k = 1 To nGrp
        ws.Range(ws.Rows(ROW_FIRST + grpFrom(k) - 1), ws.Rows(ROW_FIRST + grpTo(k) - 1)).Group
    Next k
    On Error GoTo 0
End Sub

Private Sub AggiungiEvidenziazione(u As Range)
    ' cella rossa quando la differenza P - A e' negativa (ore A superiori a P)
    With u.FormatConditions.Add(Type:=1, Operator:=6, Formula1:="=0")   ' xlCellValue, xlLess
        .Interior.Color = RGB(255, 199, 206)
        .Font.Color = RGB(156, 0, 6)
        .Font.Bold = True
    End With
End Sub

' ---------------------------------------------------------------------
'  Utility
' ---------------------------------------------------------------------
Private Sub ScriviGiorni(outF() As Variant, ByVal r As Long, v As Variant, ByVal nDays As Long)
    Dim k As Long
    For k = 1 To nDays
        If v(k) <> 0 Then outF(r, COL_DAY1 + k - 1) = v(k)
    Next k
End Sub

Private Function SubArray(outF() As Variant, ByVal nR As Long, ByVal nC As Long) As Variant
    Dim a() As Variant, r As Long, c As Long
    ReDim a(1 To nR, 1 To nC)
    For r = 1 To nR
        For c = 1 To nC
            a(r, c) = outF(r, c)
        Next c
    Next r
    SubArray = a
End Function

Private Function NotaRigaA(db As Variant, ByVal j As Long, ByVal cantP As String, _
                           ByVal dFirst As Date, ByVal dLast As Date) As String
    Dim s As String, cA As String
    cA = Trim$(CStr(db(j, 7)))
    If cA <> "" And UCase$(cA) <> UCase$(cantP) Then s = "Cantiere in DB diverso: " & cA
    If IsDate(db(j, 1)) Then
        If CDate(db(j, 1)) > dFirst Then s = s & IIf(s = "", "", "; ") & "dal " & Format(CDate(db(j, 1)), "dd/mm")
    End If
    If IsDate(db(j, 2)) Then
        If CDate(db(j, 2)) < dLast Then s = s & IIf(s = "", "", "; ") & "fino al " & Format(CDate(db(j, 2)), "dd/mm")
    End If
    NotaRigaA = s
End Function

Private Function Sovrapposto(ByVal dIni As Variant, ByVal dFin As Variant, ByVal d1 As Date, ByVal d2 As Date) As Boolean
    Sovrapposto = True
    If IsDate(dIni) Then
        If CDate(dIni) > d2 Then Sovrapposto = False
    End If
    If IsDate(dFin) Then
        If CDate(dFin) < d1 Then Sovrapposto = False
    End If
End Function

Private Function InValidita(ByVal dIni As Variant, ByVal dFin As Variant, ByVal d As Date) As Boolean
    InValidita = True
    If IsDate(dIni) Then
        If d < CDate(dIni) Then InValidita = False
    End If
    If IsDate(dFin) Then
        If d > CDate(dFin) Then InValidita = False
    End If
End Function

Private Function Num(ByVal v As Variant) As Double
    If IsError(v) Then Exit Function
    If IsEmpty(v) Then Exit Function
    If IsNumeric(v) Then Num = CDbl(v)
End Function

Private Function ParseRegola(ByVal v As Variant) As Integer
    Dim s As String
    If IsError(v) Then ParseRegola = R_PREVISTO: Exit Function
    s = LCase$(Trim$(CStr(v)))
    If InStr(s, "preced") > 0 Then
        ParseRegola = R_PREC
    ElseIf InStr(s, "succes") > 0 Then
        ParseRegola = R_SUCC
    ElseIf Left$(s, 2) = "no" Then
        ParseRegola = R_NO
    Else
        ParseRegola = R_PREVISTO
    End If
End Function

Private Function NomeRegola(ByVal r As Integer) As String
    Select Case r
        Case R_NO: NomeRegola = "No previsto"
        Case R_PREC: NomeRegola = "Recupero giorno precedente"
        Case R_SUCC: NomeRegola = "Recupero giorno successivo"
        Case Else: NomeRegola = "Previsto"
    End Select
End Function

Private Function ParseMese(ByVal v As Variant) As Long
    Dim s As String, i As Long
    If IsError(v) Or IsEmpty(v) Then Exit Function
    If VarType(v) = vbDate Then ParseMese = Month(v): Exit Function
    If IsNumeric(v) Then ParseMese = CLng(v): Exit Function
    s = LCase$(Left$(Trim$(CStr(v)), 3))
    For i = 1 To 12
        If Left$(NomeMese(i), 3) = s Then ParseMese = i: Exit Function
    Next i
End Function

Private Function NomeMese(ByVal m As Long) As String
    NomeMese = Choose(m, "gennaio", "febbraio", "marzo", "aprile", "maggio", "giugno", _
                      "luglio", "agosto", "settembre", "ottobre", "novembre", "dicembre")
End Function

Private Function ColL(ByVal c As Long) As String
    Dim s As String, n As Long
    n = c
    Do While n > 0
        s = Chr$(65 + ((n - 1) Mod 26)) & s
        n = (n - 1) \ 26
    Loop
    ColL = s
End Function

Private Sub Messaggio(ByVal txt As String)
    If gSilent Then
        ThisWorkbook.Worksheets(SH_OUT).Range("H2").Value = txt
    Else
        MsgBox txt, vbExclamation, "Genera Previsto"
    End If
End Sub

Public Sub TestSilenzioso()
    gSilent = True
    GeneraPrevisto
    gSilent = False
End Sub
