$ErrorActionPreference='Stop'
$base='C:\Users\cjcar\Documents\Capstone_3rd_Year\System'
$app=New-Object -ComObject PowerPoint.Application
$deck=$app.Presentations.Open((Join-Path $base 'docs\outline-defense\Eventia_Outline_Defense.pptx'),0,0,0)
$slide=$deck.Slides.Item(2)
for($i=1;$i -le 2;$i++){
    $box=$slide.Shapes.Item("Insert attendance queue photo $i")
    $box.TextFrame.AutoSize=0
    $box.TextFrame2.AutoSize=0
    $box.Height=270
    $box.Top=140
    $box.TextFrame.VerticalAnchor=3
}
$deck.Save()
$slide.Export((Join-Path $base 'tmp\outline-defense-build\slides\Slide2.PNG'),'PNG',1600,900)
$deck.Close()
$app.Quit()
