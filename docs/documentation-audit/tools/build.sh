[ "$1" = "--overwrite-manual-edits" ] || { echo "Stopped: this rebuild replaces the manuscript and removes manual formatting made after 2026-12-01."; exit 1; }
cd "$(dirname "$0")"; S='C:\Users\cjcar\AppData\Local\Temp\claude\8c21739e06f53f89\9c6a6961-46df-4156-acf5-f0ebaefcef2e\scratchpad'
D='C:\Users\cjcar\Documents\Capstone_3rd_Year\System\chapters\Official_Document\Outline_Softbound_Final.docx'
for i in 1 2; do python revise.py --overwrite-manual-edits; powershell -ExecutionPolicy Bypass -File render.ps1 "$D" "$S\n.pdf"; python -W ignore pages.py "$S\n.pdf" 2>/dev/null | cut -c1-80; done
