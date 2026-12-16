#!/usr/bin/env python3
"""Anonymous, read-only audit of discoverable public website presentation."""
from __future__ import annotations
import concurrent.futures, datetime, hashlib, json, os, re, struct, urllib.error, urllib.parse, urllib.request
from html.parser import HTMLParser
from pathlib import Path
import xml.etree.ElementTree as ET

BASE="https://www.waithakandegwa.com"
ROOT=urllib.parse.urlsplit(BASE)
MAX_PAGES=650
MAX_IMAGES=1400
FIXED={
    "/", "/start-here", "/about", "/contact", "/book", "/contribute", "/search",
    "/my-thoughts", "/opportunities", "/opportunities/countries", "/opportunities/jobs",
    "/opportunities/suggest", "/opportunities/submit", "/opportunities/country/kenya",
    "/opportunities/country/malawi", "/partner-stories", "/promote", "/advertise",
    "/explore", "/watch", "/professional-information", "/founders",
    "/startup-journeys", "/enterprises", "/newsletter", "/monthly-roundup",
    "/privacy", "/legal", "/cookies", "/editorial-independence", "/links", "/advertising-policy", "/newsletter/preferences/request",
}
SEEDS=FIXED|{"/opportunities?browse=all&status=all","/opportunities?status=upcoming","/opportunities?type=scholarship"}
SLUG=r"[a-z0-9]+(?:-[a-z0-9]+)*"
DETAIL=re.compile(r"^/(?:my-thoughts|topic|opportunities|partner-stories|watch|founders|startup-journeys|enterprises|monthly-roundup)/"+SLUG+r"(?:/"+SLUG+r")?$")
SLOGAN=re.compile(r"\bpeople\s*[·•|.]\s*ideas\s*[·•|.]\s*impact\b|\bpractical ideas\.\s*honest learning\.\s*lasting value\.|\bmy thoughts\s*[·•|.]\s*ideas into impact\b",re.I)
LEGACY_IMAGE=re.compile(r"(?:^|/)(?:logo\.png|old[-_]?logo|legacy[-_]?lockup|icon-source\.png|waithaka-wn-logo-proposal)(?:$|[?._-])",re.I)
HEADER_LOGO=re.compile(r"logo|monogram|lockup|favicon|social-default",re.I)
OLD_BLOBS={"social-default.png":"7c6dc18ea4b0ee262f83dede919b273d05cc3e1b","icon-source.png":"60c6a14b1cdc255007c6a3d7e52518d82e373221"}
APPROVED_WORDMARK="f674df8d4a9f30df3ce663b7f001af8fd1b18984d251ff5924c9ff01bac77c0b"
RETIRED_GOAL=re.compile(r"\bmy enterprises\s*&\s*progress toward 30\b|\b(?:goal|target|ambition|progress toward|establish or be directly involved in)\b[^.!?]{0,100}\b30\s+(?:successful\s+)?(?:startups|start-ups|ventures)\b|\b30\s+(?:successful\s+)?(?:startups|start-ups|ventures)\b[^.!?]{0,100}\b(?:by June 2030|Goal\s*2030|Goblis Group)\b|\bGoblis Group\b[^.!?]{0,120}\b(?:2,?030\s+permanent staff|30\s+successful startups)\b|\b2,?030\s+permanent staff\b[^.!?]{0,100}\b(?:Goblis Group|qualifying ventures|by June 2030)\b|\b(?:Goblis Group|Goblis Foundation)(?:[’\x27]s) source-approved report for\b",re.I)
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args):return None

def local_url(value,base=BASE+"/"):
    try:
        u=urllib.parse.urlsplit(urllib.parse.urljoin(base,value))
        allowed_hosts={ROOT.netloc,"waithakandegwa.com","www.waithakandegwa.com","waithakandegwa.co.ke","www.waithakandegwa.co.ke"}
        if u.scheme!="https" or u.netloc not in allowed_hosts or u.username or u.password or "%" in u.path or "\\" in u.path:
            return None
        return u._replace(netloc=ROOT.netloc)
    except ValueError:return None

def retired_public_route(value,base=BASE+"/"):
    """Recognize exact obsolete public URLs without probing them or echoing queries."""
    # Recognition only: also flag old HTTP addresses, without relaxing the
    # HTTPS-only network fetch allowlist in local_url/get.
    try:
        raw=urllib.parse.urlsplit(urllib.parse.urljoin(base,value))
        if raw.scheme=="http":raw=raw._replace(scheme="https")
        u=local_url(raw.geturl())
    except ValueError:return None
    if not u:return None
    if u.path=="/resources" or u.path.startswith("/resources/"):return u.path
    if u.query or u.fragment:return None
    if u.path=="/media-centre" or re.fullmatch(r"/writing(?:/[a-z0-9-]+)?",u.path):
        return u.path
    return None

def sitemap_inventory(raw):
    """Retired sitemap entries must be reported, not silently discarded."""
    routes=set();retired=set()
    for e in ET.fromstring(raw).iter():
        if e.tag.rsplit("}",1)[-1]!="loc" or not e.text:continue
        value=e.text.strip()
        if old:=retired_public_route(value):retired.add(old)
        elif route:=public_route(value):routes.add(route)
    return routes,sorted(retired)

def feed_findings(raw):
    """Inspect published RSS metadata and permalink fields without fetching URLs."""
    findings=[];retired=set()
    for field in ET.fromstring(raw).iter():
        if not field.text:continue
        name=field.tag.rsplit("}",1)[-1]
        value=" ".join(field.text.split())
        if name in {"link","guid"}:
            if name=="guid" and field.get("isPermaLink","true").lower()=="false":continue
            if old:=retired_public_route(value):retired.add(old)
        elif name in {"title","description","encoded","summary","subtitle"}:
            if RETIRED_GOAL.search(value):findings.append("Retired personal Goal 2030 venture commitment")
            if SLOGAN.search(value):findings.append("Retired slogan in public feed")
    return list(dict.fromkeys(findings))+["Retired public route in feed: "+path for path in sorted(retired)]

def public_route(value,base=BASE+"/"):
    u=local_url(value,base)
    if not u:return None
    path=u.path or "/"
    if path not in FIXED and not DETAIL.fullmatch(path):return None
    # Never fetch tokenized actions, private paths, user-supplied queries or arbitrary filters.
    if path.startswith(("/portal","/write","/client","/consent","/payments","/webhooks","/api")):return None
    if path.startswith("/opportunities/") and any(x in path.split("/") for x in ("apply","edit","delete","confirm","withdraw","review")):return None
    q=urllib.parse.parse_qsl(u.query,keep_blank_values=True)
    q=[(k,v) for k,v in q if v]
    if len({k for k,_ in q})!=len(q):return None
    for k,v in q:
        if k=="page" and path in {"/my-thoughts","/opportunities","/opportunities/jobs"} and v.isdecimal() and 1<=int(v)<=50:continue
        if path=="/opportunities" and (k,v) in {("browse","all"),("status","all"),("status","upcoming"),("status","closed"),("status","archived"),("type","scholarship")}:continue
        return None
    return path+("?"+urllib.parse.urlencode(sorted(q)) if q else "")

def image_route(value,base=BASE+"/"):
    u=local_url(value,base)
    if not u:return None
    if not (re.fullmatch(r"/assets/(?:images|uploads)/[a-zA-Z0-9_./-]+\.(?:png|webp|jpe?g|svg|gif|avif|ico)",u.path,re.I) or u.path in {"/assets/article-banner.php","/assets/editorial-banner.php"}):return None
    if ".." in u.path.split("/"):return None
    if any(k not in {"v","key","token"} for k,_ in urllib.parse.parse_qsl(u.query)):return None
    return u.path+("?"+u.query if u.query else "")

def get(path,method="GET",limit=3_000_000):
    u=local_url(path)
    if not u:raise ValueError("Nonlocal audit request")
    req=urllib.request.Request(u.geturl(),method=method,headers={"User-Agent":"Waithaka-Public-Presentation-Audit/1.0","Accept":"*/*","Cache-Control":"no-cache"})
    try:
        with urllib.request.build_opener(NoRedirect()).open(req,timeout=22) as response:
            raw=response.read(limit+1) if method=="GET" else b""
            if len(raw)>limit:raise ValueError("Response exceeds bounded audit size")
            return response.status,raw,response.headers.get("Content-Type",""),response.headers.get("Location","")
    except urllib.error.HTTPError as error:
        return error.code,b"",error.headers.get("Content-Type",""),error.headers.get("Location","")

class Document(HTMLParser):
    VOID={"area","base","br","col","embed","hr","img","input","link","meta","param","source","track","wbr"}
    def __init__(self,html):
        super().__init__(convert_charrefs=True)
        self.reader_paths=[];self.saved_list=False;self.stack=[];self.links=[];self.images=[];self.targets=[];self.navigation=[];self.labels=[];self.words=[];self.meta={};self.title=[];self.headings=[];self.canonical="";self.directory=[];self.directory_blocks=0;self.hero=[];self.feed(html)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs);parent=self.stack[-1] if self.stack else {}
        hidden=parent.get("hidden",False) or tag in {"script","style","template","textarea"} or "hidden" in a
        classes=set(a.get("class","").split());main=parent.get("main",False) or tag=="main"
        directory=parent.get("directory",False) or "data-directory-banner" in a or "desk-hero" in classes
        if "data-directory-banner" in a or "editorial-directory-figure" in classes:self.directory_blocks+=1
        editorial=parent.get("editorial",False) or "data-article-banner" in a or "data-editorial-banner" in a or "article-featured" in classes or "editorial-banner" in classes
        in_anchor=parent.get("anchor",False) or tag=="a"
        if tag in {"a","base","area"}:
            self.navigation.append({"tag":tag,"href":a.get("href",""),"target":a.get("target"),"rel":a.get("rel","")})
            if "target" in a and a["target"] not in ("","_self",None):
                self.targets.append({"tag":tag,"href":a.get("href",""),"target":a.get("target")})
        if tag=="button" and "data-reader-save" in a:self.reader_paths.append(a.get("data-reader-save"))
        if tag=="details" and "data-reader-list" in a:self.saved_list=True
        if tag=="a" and a.get("href"):self.links.append(a["href"])
        if tag=="link" and a.get("rel")=="canonical":self.canonical=a.get("href","")
        if tag=="meta":
            key=a.get("property") or a.get("name")
            if key:self.meta[key]=a.get("content","")
        if not hidden:
            for key in ("aria-label","title","alt"):
                if a.get(key):self.labels.append(a[key])
        if tag=="img":
            record={"src":a.get("src",""),"srcset":a.get("srcset",""),"alt":a.get("alt"),"main":main,"photo":"data-editorial-photo" in a,"anchor":in_anchor,"class":a.get("class","")}
            self.images.append(record)
            if directory or "editorial-directory-art" in classes:self.directory.append(record)
            if editorial:self.hero.append(record)
        if tag not in self.VOID:self.stack.append({"tag":tag,"hidden":hidden,"main":main,"directory":directory,"editorial":editorial,"anchor":in_anchor})
    def handle_endtag(self,tag):
        for i in range(len(self.stack)-1,-1,-1):
            if self.stack[i]["tag"]==tag:del self.stack[i:];break
    def handle_data(self,data):
        if any(x["tag"]=="title" for x in self.stack):self.title.append(data)
        if any(x["tag"]=="h1" for x in self.stack):self.headings.append(data)
        if not any(x["hidden"] for x in self.stack):self.words.append(data)

def document_findings(path,p):
    findings=[]
    if not " ".join(p.title).strip():findings.append("Missing page title")
    if not " ".join(p.headings).strip():findings.append("Missing primary heading")
    canonical=public_route(p.canonical) if p.canonical else None
    if canonical is None:findings.append("Missing or invalid public canonical")
    for key,value in [("canonical",p.canonical),("og:url",p.meta.get("og:url",""))]:
        if value and (old:=retired_public_route(value)):
            findings.append("Retired public route in "+key+": "+old)
    if p.meta.get("og:site_name")!="Waithaka Ndegwa":findings.append("Incorrect social site identity")
    for link in p.navigation:
        tag=link["tag"];target=(link.get("target") or "").strip().lower()
        if tag=="base":
            if target:findings.append("Base target must not force a browser context")
            continue
        href=link.get("href","")
        parsed=urllib.parse.urlsplit(urllib.parse.urljoin(BASE+"/",href))
        host=(parsed.hostname or "").lower().removeprefix("www.")
        internal_hosts={"waithakandegwa.com","waithakandegwa.co.ke",(ROOT.hostname or "").lower().removeprefix("www.")}
        external=parsed.scheme.lower() in {"http","https"} and bool(host) and host not in internal_hosts
        if not external and (old:=retired_public_route(href,BASE+path)):
            if old=="/resources" or old.startswith("/resources/"):
                findings.append("Retired public resource link: "+old)
            elif old=="/media-centre":
                findings.append("Retired public link should point to Contact: "+old)
            else:
                findings.append("Retired public writing link should point to My Thoughts: "+old)
        if external:
            rel={token.lower() for token in (link.get("rel") or "").split()}
            if target!="_blank":findings.append("External link does not open in a new tab: "+href[:180])
            if not {"noopener","noreferrer"}<=rel:findings.append("External new-tab link lacks noopener/noreferrer: "+href[:180])
            if "opener" in rel:findings.append("External new-tab link retains unsafe opener relationship: "+href[:180])
        elif target not in {"","_self"}:
            findings.append("Internal link unexpectedly opens another context: "+href[:180])
    visible=" ".join(" ".join(p.words+p.labels).split())
    public_metadata=[" ".join(p.title)]+[str(p.meta.get(k,"")) for k in ("description","og:description","og:title","twitter:description","twitter:title")]
    if SLOGAN.search(visible) or any(SLOGAN.search(value) for value in public_metadata):findings.append("Retired slogan in public presentation")
    if RETIRED_GOAL.search(visible) or any(RETIRED_GOAL.search(str(p.meta.get(k,""))) for k in ("description","og:description","og:title","twitter:description","twitter:title")):
        findings.append("Retired personal Goal 2030 venture commitment")
    if re.search(r"\b(?:opens?|opening|view)\b.{0,90}\b(?:in a new tab|in a new window)\b|\(new tab\)",visible,re.I):findings.append("Unnecessary new-tab instructions")
    for i in p.images:
        if i["alt"] is None:findings.append("Image missing alt attribute: "+i["src"][:180])
        if LEGACY_IMAGE.search(urllib.parse.urlsplit(i["src"]).path):findings.append("Legacy logo path in public image: "+i["src"][:180])
    og=p.meta.get("og:image","");twitter=p.meta.get("twitter:image","")
    if not og or not twitter or og!=twitter:findings.append("Missing or inconsistent social image metadata")
    plain_path=urllib.parse.urlsplit(path).path
    is_directory=plain_path=="/opportunities" or plain_path.startswith("/opportunities/country/")
    if is_directory:
        if p.directory or p.directory_blocks:findings.append("Unnecessary decorative directory artwork or empty photo block")
        if "no programme, provider or award affiliation is implied" in visible or "Practical learning in Kenya, Kisumu, 2013" in visible:findings.append("Retired directory photo caption")
        allowed_preview={"/assets/images/social-default.png","/assets/images/brand-lockup.webp"}
        if not local_url(og) or urllib.parse.urlsplit(og).path not in allowed_preview:findings.append("Directory social preview is not approved site artwork")
    for h in p.hero:
        if HEADER_LOGO.search(urllib.parse.urlsplit(h["src"]).path):findings.append("Editorial header uses a logo-only image")
        if not h["alt"]:findings.append("Editorial header lacks descriptive alternative text")
    return list(dict.fromkeys(findings))

def download_route(path):
    return re.fullmatch(r"/resources/"+SLUG+r"/download",path) is not None

BOOKING_ALIASES = {
    "/book/ubunifu-institute": "Ubunifu Institute",
    "/book/goblis-foundation": "Goblis Foundation",
    "/book/goblis-group": "Goblis Group",
    "/book/labl-group": "Labl Group",
}


def booking_alias_observations(mode):
    """Observe public identity pages once per production audit, outside the crawl.

    A past date rules out every slot locally before a calendar lookup. Never
    follow a redirect, load a booking form action or retain any returned text,
    query, mailbox identifier or provider error.
    """
    if mode != "production" or os.getenv("PUBLIC_AUDIT_BOOKING_ALIASES", "1") != "1":
        return []
    observations = []
    for path, label in BOOKING_ALIASES.items():
        item = {"path": path, "http": None, "state": "page_error"}
        observations.append(item)
        try:
            code, raw, mime, _ = get(path + "?date=2000-01-01")
            item["http"] = code
            if code != 200 or not mime.startswith("text/html"):
                continue
            page = Document(raw.decode("utf-8", "replace"))
            heading = " ".join(" ".join(page.headings).split())
            words = " ".join(" ".join(page.words).split())
            if heading == "Organisation booking unavailable":
                item["state"] = "setup_required"
            elif heading != "Book a meeting · " + label or page.canonical != BASE + path:
                item["state"] = "unexpected_page"
            elif "Availability temporarily closed" in words:
                item["state"] = "linked_paused"
            elif "Scheduling is temporarily unavailable" in words:
                item["state"] = "linked_unavailable"
            else:
                item["state"] = "linked"
        except Exception:
            # Optional setup evidence cannot change the public presentation gate.
            # In particular, never print an error that might contain a private URL.
            pass
    return observations


def reader_observation(path,doc):
    """Read the published controls without recording or submitting any visitor input."""
    data={"list":doc.saved_list,"save":doc.reader_paths==[path],"correction":False,"discussion":False,"calendar":False}
    for href in doc.links:
        target=local_url(href,BASE+path)
        if not target:continue
        query=urllib.parse.parse_qs(target.query)
        if target.path=="/contact" and target.fragment=="contact-message" and query.get("from")==[path]:
            if query.get("type")==["correction"]:data["correction"]=True
            if query.get("type")==["reader_question"]:data["discussion"]=True
        if target.path==path and query=={"download":["deadline"]}:data["calendar"]=True
    return data


def check_reader_publication(rows):
    pages=[r for r in rows if r.get("reader",{}).get("save")]
    articles=[r for r in pages if r["path"].startswith("/my-thoughts/")]
    opportunities=[r for r in pages if r["path"].startswith("/opportunities/")]
    downloads=[r for r in opportunities if r["reader"]["calendar"]]
    summary={"articles":len(articles),"opportunities":len(opportunities),"calendar_links":len(downloads),
             "corrections":sum(r["reader"]["correction"] for r in pages),
             "discussions":sum(r["reader"]["discussion"] for r in articles)}
    # Use only a known public path discovered on this very release. Never follow
    # an arbitrary query string, submit a form or import an event.
    if downloads:
        chosen=min(downloads,key=lambda row:row["path"])
        path=chosen["path"]
        if public_route(path)!=path or not re.fullmatch(r"/opportunities/"+SLUG,path):
            raise ValueError("Unexpected public listing")
        code,raw,mime,_=get(path+"?download=deadline",limit=32000)
        lines=raw.split(b"\r\n")
        valid=(code==200 and mime.startswith("text/calendar") and raw.startswith(b"BEGIN:VCALENDAR\r\n")
               and raw.endswith(b"END:VCALENDAR\r\n") and lines.count(b"BEGIN:VEVENT")==1
               and sum(line.startswith((b"DTSTART:",b"DTSTART;VALUE=DATE:")) for line in lines)==1
               and all(len(line)<=75 for line in lines)
               and not any(line.startswith((b"METHOD:",b"ATTENDEE",b"BEGIN:VALARM")) for line in lines))
        summary["calendar_sample"]={"path":path,"http":code,"valid":valid}
        if not valid:chosen["findings"].append("Public deadline download failed")
    for r in pages:
        if not (r["reader"]["list"] and r["reader"]["correction"] and (r not in articles or r["reader"]["discussion"])):
            r["findings"].append("Missing reader action on published detail page")
    return summary


def inspect(path):
    try:
        code,raw,mime,redirect=get(path)
        row={"path":path,"http":code,"mime":mime,"findings":[],"targets":[],"links":[],"images":[]}
        if download_route(path):
            row["kind"]="download"
            if code!=410:row["findings"].append("Retired worksheet download must return HTTP 410")
            return row
        if code!=200 or not mime.startswith("text/html"):
            row["findings"].append("Public page unavailable or unexpectedly redirected (HTTP "+str(code)+", "+mime[:80]+")")
            if redirect:row["redirect"]=public_route(redirect,BASE+path) or "non-public redirect"
            return row
        p=Document(raw.decode("utf-8","replace"));row["findings"]=document_findings(path,p);row["targets"]=p.targets
        if p.saved_list or p.reader_paths:row["reader"]=reader_observation(path,p)
        row["links"]=sorted({r for href in p.links if (r:=public_route(href,BASE+path)) is not None})
        img=set()
        for image in p.images:
            candidates=[image["src"]]+[v.strip().split()[0] for v in image["srcset"].split(",") if v.strip()]
            for value in candidates:
                if value and (r:=image_route(value,BASE+path)):img.add(r)
        for key in ("og:image","twitter:image"):
            if (r:=image_route(p.meta.get(key,""),BASE+path)):img.add(r)
        row["images"]=sorted(img);row["title"]=" ".join(p.title).strip();return row
    except Exception as exc:return {"path":path,"http":None,"findings":["Public fetch failed: "+type(exc).__name__+": "+str(exc)[:180]],"links":[],"images":[],"targets":[]}

def git_blob_hash(raw):return hashlib.sha1(b"blob "+str(len(raw)).encode()+b"\0"+raw).hexdigest()
def inspect_image(path):
    try:
        name=urllib.parse.urlsplit(path).path.rsplit("/",1)[-1]
        special=name in OLD_BLOBS or name=="brand-lockup.webp"
        code,raw,mime,_=get(path,"GET" if special else "HEAD",limit=5_000_000)
        if code in (405,501) and not special:code,raw,mime,_=get(path,limit=5_000_000)
        findings=[]
        if code!=200 or not mime.startswith("image/"):findings.append("Local image unavailable or wrong MIME type")
        if code==200 and name in OLD_BLOBS:
            if git_blob_hash(raw)==OLD_BLOBS[name]:findings.append("Retired logo bytes still served")
            expected=(1200,630) if name=="social-default.png" else (512,512)
            if len(raw)<24 or raw[:8]!=b"\x89PNG\r\n\x1a\n" or struct.unpack(">II",raw[16:24])!=expected:findings.append("Approved replacement dimensions not served")
        if code==200 and name=="brand-lockup.webp" and hashlib.sha256(raw).hexdigest()!=APPROVED_WORDMARK:findings.append("Approved wordmark byte identity differs")
        return {"path":path,"http":code,"mime":mime,"findings":findings}
    except Exception as exc:return {"path":path,"http":None,"findings":["Image fetch failed: "+type(exc).__name__+": "+str(exc)[:180]]}

def main():
    pending=set(SEEDS);seen=set();rows=[];sitemap_findings=[];sitemap_urls=set()
    for sitemap in ("/sitemap.xml","/publishing-sitemap.xml"):
        try:
            code,raw,_,_=get(sitemap)
            if code!=200:raise ValueError("HTTP "+str(code))
            routes,retired=sitemap_inventory(raw);sitemap_urls.update(routes)
            if retired:sitemap_findings.append({"path":sitemap,"findings":["Retired public route in sitemap: "+path for path in retired]})
        except Exception as exc:sitemap_findings.append({"path":sitemap,"findings":["Sitemap read failed: "+str(exc)[:180]]})
    # Feed history can outlive a shared page template. Inspect the published
    # RSS independently without contacting any third-party URLs.
    try:
        code,raw,_,_=get("/feed.xml")
        if code!=200:raise ValueError("HTTP "+str(code))
        feed_issues=feed_findings(raw)
        if feed_issues:sitemap_findings.append({"path":"/feed.xml","findings":feed_issues})
    except Exception as exc:sitemap_findings.append({"path":"/feed.xml","findings":["Public feed history check failed: "+str(exc)[:180]]})
    pending.update(sitemap_urls)
    with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
        while pending and len(seen)<MAX_PAGES:
            batch=sorted(pending)[:min(25,MAX_PAGES-len(seen))]
            seen.update(batch);pending.difference_update(batch)
            results=list(pool.map(inspect,batch));rows.extend(results)
            for row in results:pending.update(set(row["links"])-seen)
        if pending:sitemap_findings.append({"path":"/","findings":["Bounded public inventory exceeded; "+str(len(pending))+" discovered routes not audited"]})
        images={src for row in rows for src in row["images"]}
        images.update({"/assets/images/social-default.png?v=20261205wn","/assets/images/social-default.png","/assets/images/icon-source.png","/assets/images/brand-lockup.webp"})
        if len(images)>MAX_IMAGES:sitemap_findings.append({"path":"/assets/images","findings":["Image audit cap exceeded; incomplete inventory"]})
        image_rows=list(pool.map(inspect_image,sorted(images)[:MAX_IMAGES]))
    reader=check_reader_publication(rows) if os.getenv("PUBLIC_AUDIT_MODE")=="production" else {}
    incoming={}
    for row in rows:
        for link in row.get("links",[]):incoming.setdefault(link,[]).append(row["path"])
    findings=[{"path":r["path"],"findings":r["findings"],"http":r.get("http"),"linked_from":sorted(set(incoming.get(r["path"],[]))),"in_sitemap":r["path"] in sitemap_urls} for r in rows+image_rows+sitemap_findings if r["findings"]]
    summary={"checked_at":datetime.datetime.now(datetime.timezone.utc).isoformat(),"mode":os.getenv("PUBLIC_AUDIT_MODE","manual"),"candidate_or_deployed_revision":os.getenv("PUBLIC_AUDIT_REVISION"),"pages":len(rows),"worksheet_downloads":sum(r.get("kind")=="download" for r in rows),"sitemap_pages":len(sitemap_urls),"images":len(image_rows),"uninspected_discovered_pages":len(pending),"findings":findings}
    summary["reader_tools"] = reader
    summary["booking_aliases"] = booking_alias_observations(summary["mode"])
    out=Path(os.environ["PUBLIC_AUDIT_OUT"]);out.parent.mkdir(parents=True,exist_ok=True)
    out.write_text(json.dumps({**summary,"page_records":rows,"image_records":image_rows},indent=2)+"\n")
    print(json.dumps(summary,indent=2))
    if findings:raise SystemExit("Public presentation audit found unresolved issues; inspect retained evidence.")
if __name__=="__main__":main()
