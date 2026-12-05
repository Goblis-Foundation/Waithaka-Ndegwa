#!/usr/bin/env python3
"""Anonymous, read-only cross-site catalogue reconciliation. No login or form action."""
import concurrent.futures
import datetime as dt
import json
import re
import urllib.request
import urllib.error
import urllib.parse
from html.parser import HTMLParser
from pathlib import Path
import os

UBI="https://www.ubunifuinstitute.com"
WN="https://www.waithakandegwa.com"
SLUG=re.compile(r"^[a-z0-9][a-z0-9-]{0,149}$")
MAX_BYTES=2_000_000
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args): return None

def get(origin,path):
    if origin not in (UBI,WN) or not path.startswith("/") or path.startswith("//"):
        raise ValueError("Unexpected public route")
    req=urllib.request.Request(origin+path,headers={"User-Agent":"Waithaka-Public-Catalogue-Reconciliation/1.0","Accept":"text/html","Cache-Control":"no-cache"})
    try:
        with urllib.request.build_opener(NoRedirect()).open(req,timeout=25) as response:
            raw=response.read(MAX_BYTES+1)
            if len(raw)>MAX_BYTES: raise ValueError("Response too large")
            return response.status,raw.decode("utf-8","replace")
    except urllib.error.HTTPError as e:
        return e.code,""

class Page(HTMLParser):
    def __init__(self,html):
        super().__init__(convert_charrefs=True)
        self.records=set(); self.detail_links=set(); self.next_pages=set()
        self.title="";self.h1=False;self.version=False;self.text=[]
        self.feed(html)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if a.get("data-opportunities-version"): self.version=True
        slug=a.get("data-opportunity","")
        if SLUG.fullmatch(slug): self.records.add(slug)
        if tag=="h1": self.h1=True
        if tag=="a":
            href=a.get("href","");u=urllib.parse.urlsplit(href)
            if u.netloc not in ("","www.ubunifuinstitute.com","www.waithakandegwa.com"): return
            q=urllib.parse.parse_qs(u.query)
            slug=(q.get("opportunity") or [""])[0]
            if u.path.startswith("/opportunities/"):
                slug=u.path[len("/opportunities/"):].strip("/")
            if SLUG.fullmatch(slug) and slug not in {"countries","jobs","suggest","submit"}: self.detail_links.add(slug)
            if u.path in ("","/opportunities","/opportunities/") and "page" in q:
                n=q["page"][0]
                if n.isdecimal() and 1<=int(n)<=40: self.next_pages.add(int(n))
    def handle_endtag(self,tag):
        if tag=="h1": self.h1=False
    def handle_data(self,data):
        if self.h1: self.title+=" "+data.strip()
        if data.strip(): self.text.append(data.strip())

def catalog(origin):
    pages=[1]; seen=set(); slugs=set(); evidence=[]
    while pages and len(seen)<40:
        n=pages.pop(0)
        if n in seen: continue
        seen.add(n)
        path="/opportunities"+(("?browse=all" if origin==WN else "")+("&" if origin==WN else "?")+"page="+str(n) if n>1 else ("?browse=all" if origin==WN else ""))
        status,html=get(origin,path)
        if status!=200: raise RuntimeError(f"Catalogue HTTP {status}: {origin} page {n}")
        p=Page(html)
        found=p.records if origin==UBI and p.records else p.detail_links
        evidence.append({"page":n,"records":len(found)})
        slugs.update(found)
        for nxt in sorted(p.next_pages):
            if nxt not in seen and nxt not in pages:pages.append(nxt)
        if origin==UBI and len(found)>0 and n<40 and not p.next_pages and n==1:
            pages.append(2)
    if not slugs:raise RuntimeError("No public opportunity records found")
    return {"pages":evidence,"slugs":sorted(slugs)}

def inspect(slug):
    code,html=get(UBI,"/opportunities/"+slug)
    if code!=200:
        code,html=get(UBI,"/opportunities?opportunity="+slug)
    p=Page(html)
    # Public title and status only; no full body, personal records or source content.
    return {"slug":slug,"http_status":code,"title":p.title.strip()[:220] if code==200 else ""}

def main():
    source=catalog(UBI);dest=catalog(WN)
    with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
        rows=list(pool.map(inspect,source["slugs"]))
    report={"checked_at":dt.datetime.now(dt.timezone.utc).isoformat(),"scope":"public_read_only","ubunifu":source,"waithaka":dest,
            "source_records":rows,"possible_missing":[r for r in rows if r["slug"] not in set(dest["slugs"])],
            "note":"Slug overlap is not programme-round deduplication. Confirm exact official eligibility and freshness before publication. No transfers or writes performed."}
    path=Path(os.environ["CATALOGUE_AUDIT_OUT"]);path.parent.mkdir(parents=True,exist_ok=True);path.write_text(json.dumps(report,indent=2)+"\n")
    print(json.dumps(report,indent=2))
if __name__=="__main__":main()
