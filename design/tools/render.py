# Local preview of .dc.html files: evaluates renderVals() with node, expands
# sc-for / sc-if / {{holes}}, and writes plain HTML for headless Chrome.
import json, re, subprocess, sys, os

import pathlib
SRC = str(pathlib.Path(__file__).resolve().parents[1] / "canvas")
OUTD = str(pathlib.Path(__file__).resolve().parents[1] / "build" / "preview")
os.makedirs(OUTD, exist_ok=True)


def vals(html, props):
    js = re.search(r'data-dc-script[^>]*>(.*?)</script>', html, re.S).group(1)
    prog = ("class DCLogic{constructor(){this.props=%s;this.state=null}setState(x){this.state=Object.assign({},this.state,x)}}\n" % json.dumps(props)
            + js + "\nconst c=new Component();console.log(JSON.stringify(c.renderVals(),(k,v)=>typeof v==='function'?'__fn':v));")
    r = subprocess.run(["node", "-e", prog], capture_output=True, text=True)
    if r.returncode:
        raise RuntimeError(r.stderr)
    return json.loads(r.stdout)


def look(ctx, path):
    path = path.strip()
    if path in ("true", "false"):
        return path == "true"
    cur = ctx
    for part in path.split("."):
        if isinstance(cur, dict) and part in cur:
            cur = cur[part]
        else:
            return ""
    return cur


def holes(s, ctx):
    def rep(m):
        v = look(ctx, m.group(1))
        if v is True: return "true"
        if v is False or v is None or v == "__fn": return ""
        return str(v)
    return re.sub(r"\{\{\s*([^}]+?)\s*\}\}", rep, s)


def expand(s, ctx):
    # innermost-first processing of sc-for / sc-if
    pat = re.compile(r'<(sc-for|sc-if)\b([^>]*)>((?:(?!<sc-for\b|<sc-if\b).)*?)</\1>', re.S)
    while True:
        m = pat.search(s)
        if not m:
            break
        tag, attrs, inner = m.groups()
        if tag == "sc-if":
            v = look(ctx, re.search(r'value="\{\{\s*([^}]+?)\s*\}\}"', attrs).group(1))
            out = inner if v else ""
        else:
            lst = look(ctx, re.search(r'list="\{\{\s*([^}]+?)\s*\}\}"', attrs).group(1)) or []
            name = re.search(r'as="([^"]+)"', attrs).group(1)
            out = "".join(holes(inner, dict(ctx, **{name: it, "$index": i})) for i, it in enumerate(lst))
        s = s[:m.start()] + out + s[m.end():]
    return s


def select_fix(s):
    def rep(m):
        val=m.group(2); inner=m.group(3)
        if '<option value="%s"' % val in inner:
            inner=inner.replace('<option value="%s"' % val, '<option selected value="%s"' % val, 1)
        else:
            inner=inner.replace("<option>%s</option>"%val, "<option selected>%s</option>"%val, 1)
        return m.group(1)+inner+"</select>"
    return re.sub(r'(<select\b[^>]*\bvalue="([^"]*)"[^>]*>)(.*?)</select>', rep, s, flags=re.S)


def checked_fix(s):
    # checked="true"/"" -> boolean attribute presence
    s = re.sub(r'\schecked="true"', ' checked', s)
    s = re.sub(r'\schecked=""', '', s)
    return s


def body_of(fname, props):
    html = open(os.path.join(SRC, fname), encoding="utf-8").read()
    ctx = vals(html, props or {})
    helmet = re.search(r"<helmet>(.*?)</helmet>", html, re.S).group(1)
    body = re.search(r"</helmet>(.*?)</x-dc>", html, re.S).group(1)
    body = select_fix(checked_fix(holes(expand(body, ctx), ctx)))
    def imp(m):
        attrs = dict(re.findall(r'([a-z-]+)="([^"]*)"', m.group(1)))
        name = attrs.pop("name"); attrs.pop("hint-size", None)
        pr = {}
        for k, v in attrs.items():
            ck = re.sub(r"-([a-z])", lambda x: x.group(1).upper(), k)
            pr[ck] = True if v.strip() in ("{{ true }}", "true") else v
        return body_of(name + ".dc.html", pr)[1]
    body = re.sub(r"<dc-import\b([^>]*)></dc-import>", imp, body)
    return helmet, body


def build(fname, props=None, tag=""):
    helmet, body = body_of(fname, props)
    out = f'<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">{helmet}</head><body>{body}</body></html>'
    p = os.path.join(OUTD, fname.replace(".dc.html", tag + ".html"))
    open(p, "w", encoding="utf-8").write(out)
    return p


if __name__ == "__main__":
    for f in sys.argv[1:]:
        print(build(f))
