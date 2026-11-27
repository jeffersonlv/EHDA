import json, sys, os
import pathlib
HERE = pathlib.Path(__file__).resolve().parent
DESIGN = HERE.parent
sys.path.insert(0, str(HERE))
import render
from playwright.sync_api import sync_playwright
from pypdf import PdfWriter, PdfReader

canvas = json.load(open(DESIGN / "canvas" / "canvas.json", encoding="utf-8"))
order = [f for f in canvas["order"] if canvas["boards"][f].get("page") == "resp"]
out_dir = str(DESIGN / "build" / "pages")
os.makedirs(out_dir, exist_ok=True)
report = []
with sync_playwright() as p:
    b = p.chromium.launch(args=["--no-sandbox"])
    for i, f in enumerate(order):
        bd = canvas["boards"][f]
        w, h = bd["w"], bd["h"]
        path = render.build(f)
        pg = b.new_page(viewport={"width": w, "height": h})
        pg.goto("file://" + path, wait_until="load")
        pg.evaluate("document.fonts.ready")
        pg.wait_for_timeout(400)
        m = pg.evaluate("""() => { const r = document.body.firstElementChild; let maxB=0,maxR=0;
          for (const el of r.querySelectorAll('*')) { const q=el.getBoundingClientRect(); if(q.width&&q.height){maxB=Math.max(maxB,q.bottom);maxR=Math.max(maxR,q.right);} }
          return {bottom:Math.ceil(maxB), right:Math.ceil(maxR), fonts:[...document.fonts].filter(f=>f.status==='loaded').map(f=>f.family).slice(0,5)}; }""")
        pdf = os.path.join(out_dir, f"{i:02d}.pdf")
        pg.pdf(path=pdf, width=f"{w}px", height=f"{h}px", print_background=True,
               margin={"top": "0", "bottom": "0", "left": "0", "right": "0"}, page_ranges="1")
        pg.screenshot(path=os.path.join(out_dir, f"{i:02d}.png"), full_page=False)
        report.append((f, w, h, m["bottom"], m["right"]))
        pg.close()
    b.close()

wr = PdfWriter()
for i in range(len(order)):
    for pgp in PdfReader(os.path.join(out_dir, f"{i:02d}.pdf")).pages:
        wr.add_page(pgp)
wr.add_metadata({"/Title": "EHDA — Adaptação a dispositivos"})
wr.write(str(DESIGN / "exports" / "EHDA-Responsividade.pdf"))
for r in report:
    print("%-40s w=%d h=%d contentBottom=%d contentRight=%d %s" % (*r, "OK" if r[3] <= r[2] and r[4] <= r[1] else "OVERFLOW"))
print("pages:", len(PdfReader(str(DESIGN / "exports" / "EHDA-Responsividade.pdf")).pages))
