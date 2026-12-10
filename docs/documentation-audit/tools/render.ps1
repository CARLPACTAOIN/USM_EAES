param($docx,$pdf)
$w=New-Object -ComObject Word.Application; $w.Visible=$false; $w.DisplayAlerts=0
$d=$w.Documents.Open($docx,$false,$true); $d.ExportAsFixedFormat($pdf,17); $d.Close(0); $w.Quit()
