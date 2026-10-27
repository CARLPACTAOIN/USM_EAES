$ErrorActionPreference = 'Stop'
$root = 'C:\Users\cjcar\Documents\Capstone_3rd_Year\System'
$build = Join-Path $root 'tmp\outline-defense-build'
$out = Join-Path $root 'docs\outline-defense'
$data = Get-Content (Join-Path $build 'content.json') -Raw | ConvertFrom-Json
function Color([string]$hex) {
    return [Convert]::ToInt32($hex.Substring(0,2),16) + 256*[Convert]::ToInt32($hex.Substring(2,2),16) + 65536*[Convert]::ToInt32($hex.Substring(4,2),16)
}
$green=Color '123F32'; $ink=Color '23372F'; $muted=Color '627168'; $gold=Color '947021'; $paper=Color 'FAFBF8'
function Text($s,[string]$value,[double]$x,[double]$y,[double]$width,[double]$height,[double]$size,$color,[bool]$bold=$false) {
    $t=$s.Shapes.AddTextbox(1,$x,$y,$width,$height)
    $t.TextFrame.MarginLeft=0; $t.TextFrame.MarginRight=0
    $t.TextFrame.MarginTop=0; $t.TextFrame.MarginBottom=0
    $t.TextFrame.WordWrap=-1
    $t.TextFrame.TextRange.Text=$value
    $t.TextFrame.TextRange.Font.Name='Aptos'
    $t.TextFrame.TextRange.Font.Size=$size
    $t.TextFrame.TextRange.Font.Color.RGB=$color
    $t.TextFrame.TextRange.Font.Bold=[int]$(if($bold){-1}else{0})
    $t.TextFrame.TextRange.ParagraphFormat.SpaceAfter=12
    return $t
}
function Photo($s,[string]$file,$x,$y,$maxWidth,$maxHeight) {
    $pic=$s.Shapes.AddPicture($file,0,-1,$x,$y,-1,-1)
    $pic.LockAspectRatio=-1
    $ratio=[Math]::Min($maxWidth/$pic.Width,$maxHeight/$pic.Height)
    $pic.Width=$pic.Width*$ratio
    $pic.Left=$x+($maxWidth-$pic.Width)/2
    $pic.Top=$y+($maxHeight-$pic.Height)/2
    return $pic
}
$ppt=New-Object -ComObject PowerPoint.Application
$deck=$ppt.Presentations.Add(0)
$deck.PageSetup.SlideWidth=960; $deck.PageSetup.SlideHeight=540
for($i=0;$i -lt $data.slides.Count;$i++){
    $d=$data.slides[$i]; $s=$deck.Slides.Add($i+1,12)
    $s.FollowMasterBackground=0; $s.Background.Fill.ForeColor.RGB=$paper
    if($i -eq 0){
        $null=Photo $s (Join-Path $build 'usm-logo.png') 55 34 74 76
        $null=Photo $s (Join-Path $root 'Web\public\images\eventia-logo.png') 815 26 100 100
        $null=Text $s 'OUTLINE DEFENSE' 58 143 700 26 16 $gold $true
        $null=Text $s $d.title 54 184 840 75 58 $green $true
        $null=Text $s $d.subtitle 58 268 820 104 34 $green
        $null=Text $s "Carl John H. Pactao-in`nBS Information Systems" 58 420 700 65 19 $ink
    } else {
        $null=Text $s $d.title 54 44 850 60 34 $green $true
        $null=Text $s ('{0:00}' -f ($i+1)) 868 499 42 23 13 $muted
        if($i -eq 1){
            for($j=0;$j -lt 2;$j++){
                $x=54+$j*440
                $box=Text $s ("PHOTO "+($j+1)+"`nInsert attendance-queue image") $x 140 412 270 20 $muted
                $box.Name="Insert attendance queue photo "+($j+1)
                $box.Fill.Visible=-1; $box.Fill.ForeColor.RGB=Color 'F0F3EE'
                $box.Line.Visible=-1; $box.Line.ForeColor.RGB=Color 'BAC7BD'; $box.Line.DashStyle=4
                $box.TextFrame.VerticalAnchor=3
                $box.TextFrame.TextRange.ParagraphFormat.Alignment=2
                $null=Text $s 'Event / venue / date' $x 426 412 28 16 $muted
            }
            $null=Text $s 'Attendance queues and the recording process at university events' 54 473 800 25 17 $ink
        } elseif($null -ne $d.left) {
            $null=Text $s $d.left[0] 54 150 402 40 25 $gold $true
            $null=Text $s $d.left[1] 54 210 402 204 22 $ink
            $null=Text $s $d.right[0] 505 150 400 40 25 $gold $true
            $null=Text $s $d.right[1] 505 210 400 204 22 $ink
        } elseif($null -ne $d.steps){
            for($j=0;$j -lt 3;$j++){
                $y=140+$j*103
                $null=Text $s $d.steps[$j][0] 54 $y 142 37 23 $gold $true
                $null=Text $s $d.steps[$j][1] 210 $y 660 36 25 $green $true
                $null=Text $s $d.steps[$j][2] 210 ($y+36) 680 60 20 $ink
            }
        } else {
            $start=154
            if($null -ne $d.lead){
                $null=Text $s $d.lead 54 129 850 87 27 $green
                $start=249
            }
            $gap=52
            if($i -eq 9){$gap=70}
            for($j=0;$j -lt $d.items.Count;$j++){
                $null=Text $s ('{0:00}' -f ($j+1)) 54 ($start+$j*$gap) 48 35 19 $gold $true
                $null=Text $s $d.items[$j] 112 ($start+$j*$gap) 792 44 22 $ink
            }
        }
        if($null -ne $d.bottom){
            $null=Text $s $d.bottom 54 462 810 42 18 $green $true
        }
    }
    $notes=$d.script+"`r`n`r`nPresenter cue: "+$d.cue+"`r`n`r`nSource: "+$d.source
    if($i -eq 0){$notes+="`r`nUSM seal: https://www.usm.edu.ph/about-usm/usm-seal/ and https://www.usm.edu.ph/wp-content/uploads/2024/09/usm_logo_Aug-2024.png. Eventia logo: Web/public/images/eventia-logo.png."}
    $s.NotesPage.Shapes.Placeholders.Item(2).TextFrame.TextRange.Text=$notes
}
$pptx=Join-Path $out 'Eventia_Outline_Defense.pptx'
$deck.SaveAs($pptx,24)
$preview=Join-Path $build 'slides'
$null=New-Item -ItemType Directory -Force -Path $preview
$deck.Export($preview,'PNG',1600,900)
$overflow=@()
foreach($s in $deck.Slides){
    foreach($shape in $s.Shapes){
        if($shape.HasTextFrame -eq -1 -and $shape.TextFrame.HasText -eq -1){
            if($shape.TextFrame2.TextRange.BoundHeight -gt ($shape.Height+3)){
                $overflow+="Slide $($s.SlideIndex): $($shape.TextFrame.TextRange.Text)"
            }
        }
    }
}
$deck.Close(); $ppt.Quit()
Write-Output "PPTX created. Text overflow findings: $($overflow.Count)"
$overflow | Write-Output

$word=New-Object -ComObject Word.Application
$word.Visible=$false
$doc=$word.Documents.Add()
$doc.PageSetup.TopMargin=50; $doc.PageSetup.BottomMargin=48
$doc.PageSetup.LeftMargin=58; $doc.PageSetup.RightMargin=58
$doc.PageSetup.PageWidth=595.3; $doc.PageSetup.PageHeight=841.9
$normal=$doc.Styles.Item(-1)
$normal.Font.Name='Aptos'; $normal.Font.Size=11; $normal.Font.Color=0
$normal.ParagraphFormat.SpaceAfter=7
$normal.ParagraphFormat.LineSpacingRule=0
foreach($sid in @(-2,-3,-63)){
    $doc.Styles.Item($sid).Font.Name='Aptos'
    $doc.Styles.Item($sid).Font.Color=0
}
$doc.Styles.Item(-2).Font.Size=17
$doc.Styles.Item(-2).ParagraphFormat.SpaceBefore=13
$doc.Styles.Item(-2).ParagraphFormat.SpaceAfter=7
$doc.Styles.Item(-3).Font.Size=12
$doc.Styles.Item(-3).ParagraphFormat.SpaceBefore=8
$doc.Styles.Item(-3).ParagraphFormat.SpaceAfter=5
$doc.Styles.Item(-63).Font.Size=27
function Para([string]$text,[int]$style=-1){
    $r=$doc.Range($doc.Content.End-1,$doc.Content.End-1)
    $r.Text=$text+"`r"
    $r.Style=$doc.Styles.Item($style)
}
function Page {
    $r=$doc.Range($doc.Content.End-1,$doc.Content.End-1)
    $r.InsertBreak(7)
}
Para 'Eventia outline defense guide' -63
Para 'Carl John H. Pactao-in'
Para 'Speaking script and panel question guide'
Para 'Use this guide to rehearse a concise presentation of Eventia and explain the proposed scope and testing method. The ten-slide script takes about 8 to 10 minutes at a steady pace. Speak naturally and use the slides as prompts rather than reading every sentence.'
Para 'Before presenting' -2
Para '1. Insert two actual attendance-queue photos on slide 2. Use Insert > Pictures, position each photo over its marked area, and remove the placeholder text. Preserve the image proportions. Add the event, venue, and date only when known.'
Para '2. Use photos you are authorized to present. Avoid exposing readable names, attendance sheets, QR codes, or other unnecessary identifying details.'
Para '3. Check your name and project title against the submitted outline. The proposed methodology follows your existing chapters: developmental research, Modified Waterfall, and requirements-based functional testing.'
Para '4. Rehearse once with a timer. Aim for roughly 45 to 60 seconds per slide, with additional time for the proposed workflow. If time is short, shorten examples rather than omitting scope or testing boundaries.'
Para '5. Open the PPTX on the presentation computer and check the two photos and fonts. The deck also includes the speaking script in PowerPoint Notes.'
Para 'During the defense' -2
Para 'Listen to the complete question, pause, and answer the main point first. Relate the answer to the requirements or testing procedure. If a suggestion changes scope, acknowledge it and explain what would need to change. If you do not know an answer, say what you will verify instead of guessing.'
Para 'Language to keep accurate' -2
Para 'Use “proposed,” “intended,” and “will be tested” when discussing plans. Use “implemented” or “verified” only for work you can demonstrate with evidence. Do not claim measured improvements in queue time, satisfaction, or event effectiveness from functional tests alone.'

foreach($group in @(@(0,1,2),@(3,4,5),@(6,7,8,9))){
    Page
    Para ('Presentation script   Slides '+($group[0]+1)+' to '+($group[-1]+1)) -2
    foreach($idx in $group){
        $d=$data.slides[$idx]
        Para (($idx+1).ToString()+'   '+$d.title) -3
        Para $d.script
        $r=$doc.Range($doc.Content.End-1,$doc.Content.End-1)
        $r.Text='Cue: '+$d.cue+"`r"
        $r.Font.Size=9; $r.Font.Italic=-1
    }
}
foreach($group in @(@(0,1,2,3,4,5),@(6,7,8,9,10,11))){
    Page
    Para 'Likely panel questions' -2
    foreach($idx in $group){
        Para $data.qa[$idx][0] -3
        Para $data.qa[$idx][1]
    }
}
$footer=$doc.Sections.Item(1).Footers.Item(1)
$footer.PageNumbers.Add(2) | Out-Null
$docx=Join-Path $out 'Eventia_Presentation_and_Defense_Guide.docx'
$doc.SaveAs2($docx,16)
$doc.ExportAsFixedFormat((Join-Path $build 'guide-review.pdf'),17)
Write-Output ('DOCX created. Pages: '+$doc.ComputeStatistics(2))
$doc.Close(0); $word.Quit()
