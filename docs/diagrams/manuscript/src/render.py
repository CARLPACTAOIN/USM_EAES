"""SVG -> PNG at 300 dpi through headless Chrome."""
import pathlib
import re
import subprocess
import sys
import tempfile
from concurrent.futures import ThreadPoolExecutor
from PIL import Image

ROOT = pathlib.Path(__file__).resolve().parent.parent
CH = r"C:\Program Files\Google\Chrome\Application\chrome.exe"


def go(f):
    t = f.read_text(encoding="utf-8")
    w, h = map(int, re.search(r'width="(\d+)pt" height="(\d+)pt"', t).groups())
    cw, ch = -(-w * 4 // 3), -(-h * 4 // 3)
    out = ROOT / "png" / (f.stem + ".png")
    with tempfile.TemporaryDirectory(ignore_cleanup_errors=True) as d:
        p = pathlib.Path(d) / "a.html"
        p.write_text("<meta charset=utf-8><style>*{margin:0}svg{display:block}body{overflow:hidden}</style>" + t, encoding="utf-8")
        subprocess.run([CH, "--headless=new", "--disable-gpu", "--hide-scrollbars", f"--user-data-dir={d}\\u", "--force-device-scale-factor=3.125", f"--window-size={max(cw, 600)},{ch + 200}", f"--screenshot={out}", p.as_uri()], capture_output=True, timeout=90)
    im = Image.open(out).convert("RGB").crop((0, 0, int(w / 72 * 300), int(h / 72 * 300)))
    im.convert("P", palette=Image.Palette.ADAPTIVE, colors=64).save(out, dpi=(300, 300), optimize=True)


pat = sys.argv[1] if len(sys.argv) > 1 else "*"
fs = sorted((ROOT / "svg").glob(pat + ".svg"))
with ThreadPoolExecutor(5) as e:
    list(e.map(go, fs))
print(len(fs), "rendered")
