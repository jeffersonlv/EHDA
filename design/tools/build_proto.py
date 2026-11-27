import json, re, sys, html
import pathlib
HERE = pathlib.Path(__file__).resolve().parent
DESIGN = HERE.parent
sys.path.insert(0, str(HERE))
import render

canvas = json.load(open(DESIGN / "canvas" / "canvas.json", encoding="utf-8"))
pages = {p["id"]: p["name"] for p in canvas["pages"]}
screens = [f for f in canvas["order"] if canvas["boards"][f].get("page") != "resp"]
screens.sort(key=lambda f: canvas["boards"][f]["title"])  # "01 · ..." ordering

def sid(f):
    return f[:-8].lower()

valid = {sid(f) for f in screens}
data = []
for f in screens:
    b = canvas["boards"][f]
    helmet, body = render.body_of(f, {})
    helmet = re.sub(r"<link\b[^>]*>", "", helmet)
    body = render.select_fix(body)
    def href(m):
        t = m.group(1).lower()
        return f'href="#{t}"' if t in valid else m.group(0)
    body = re.sub(r'href="([A-Za-z0-9]+)\.dc\.html(?:#[^"]*)?"', href, body)
    body = re.sub(r'\son[A-Z][a-zA-Z]*="[^"]*"', "", body)  # drop editor event bindings
    num, _, name = b["title"].partition(" · ")
    data.append({"id": sid(f), "n": num, "t": name, "g": pages.get(b.get("page"), ""), "css": helmet, "html": body})

shell = open(HERE / "shell.html", encoding="utf-8").read()
payload = json.dumps(data, ensure_ascii=False).replace("</", "<\\/")
out = shell.replace("/*__DATA__*/[]", payload)
open(DESIGN / "prototipo" / "EHDA-prototipo-navegavel.html", "w", encoding="utf-8").write(out)
print(len(data), "screens", round(len(out) / 1e6, 2), "MB")
