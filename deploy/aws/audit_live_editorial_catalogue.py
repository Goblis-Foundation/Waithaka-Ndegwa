#!/usr/bin/env python3
"""Read-only live editorial catalogue acceptance; no login, application or publishing action."""
from __future__ import annotations
import concurrent.futures, datetime, hashlib, http.client, json, os, re, time, urllib.parse, urllib.request, urllib.error
from html.parser import HTMLParser
from pathlib import Path
import xml.etree.ElementTree as ET

BASE="https://www.waithakandegwa.com"
CODE_ROOT=Path(__file__).resolve().parents[2]
def evidence_root(environ=None):
    env=os.environ if environ is None else environ
    root=Path(env.get("EDITORIAL_RELEASE_ROOT") or CODE_ROOT).resolve()
    if not (root/"app/opportunity_countries.php").is_file() or not (root/"app/content").is_dir():
        raise ValueError("Invalid deployed release evidence root")
    return root
ROOT=evidence_root()
POST=re.compile(r"/my-thoughts/[a-z0-9]+(?:-[a-z0-9]+)*$")
OPP=re.compile(r"/opportunities/[a-z0-9]+(?:-[a-z0-9]+)*$")
EXCLUDED={"/opportunities/jobs","/opportunities/countries","/opportunities/suggest","/opportunities/submit"}
PRIOR=re.compile(r"\b(?:my earlier|in an earlier|in a previous|in my previous|earlier note|previous note|earlier article|previous article|previously wrote|earlier piece|previous piece)\b",re.I)
OLD=re.compile(r"logo|monogram|lockup|favicon|social-default",re.I)
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args):return None

def transient_read_failure(error):
    # URLError wraps transport failures; do not retry certificate, DNS,
    # HTTP status, validation or policy failures as if they were transient.
    cause=error.reason if isinstance(error,urllib.error.URLError) else error
    return isinstance(cause,(ConnectionResetError,ConnectionAbortedError,TimeoutError,http.client.RemoteDisconnected,http.client.IncompleteRead))

def get(path,limit=2_000_000):
    u=urllib.parse.urlsplit(urllib.parse.urljoin(BASE,path))
    if (u.scheme,u.netloc)!=("https","www.waithakandegwa.com") or u.fragment:
        raise ValueError("Non-canonical public URL")
    for attempt in range(3):
        try:
            req=urllib.request.Request(u.geturl(),headers={"User-Agent":"Waithaka-Editorial-Acceptance/1.0","Accept":"*/*","Cache-Control":"no-cache"})
            with urllib.request.build_opener(NoRedirect()).open(req,timeout=30) as response:
                raw=response.read(limit+1)
                if len(raw)>limit:raise ValueError("Response exceeds reviewed limit")
                return response.status,raw,response.headers.get("Content-Type","")
        except urllib.error.HTTPError as error:
            return error.code,b"",""
        except (urllib.error.URLError,ConnectionResetError,ConnectionAbortedError,TimeoutError,http.client.RemoteDisconnected,http.client.IncompleteRead) as error:
            if not transient_read_failure(error) or attempt==2:
                raise
            # Discard partial response bytes and repeat the exact canonical
            # GET; a persistent failure remains a failed acceptance.
            time.sleep(0.5*(2**attempt))

def local(value):
    u=urllib.parse.urlsplit(urllib.parse.urljoin(BASE,value))
    return u.path if (u.scheme,u.netloc)==("https","www.waithakandegwa.com") else ""

def detail(path):
    return bool(POST.fullmatch(path) and path!="/my-thoughts/group" or OPP.fullmatch(path) and path not in EXCLUDED)

class Page(HTMLParser):
    def __init__(self,html):
        super().__init__(convert_charrefs=True);self.stack=[];self.canonical="";self.meta={};self.images=[];self.links=set();self.pages=set();self.paragraphs=[];self.p=None;self.title="";self.cards={};self.card=None;self.caption=False;self.text_parts=[];self.opportunity_statuses=[];self.primary_cta=[];self.official_links=[];self.photo_review_required=False;self.credit_links=[];self.credit_ids=set();self.credit_external=[];self.source_links=[];self.photo_ids=[];self.reviewed_photo_count=0
        self.feed(html)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs);classes=set(a.get("class","").split());parent=self.stack[-1] if self.stack else {}
        if tag=="article" and "data-photo-review-required" in a:self.photo_review_required=True
        credit=parent.get("credit",False) or "editorial-photo-credit" in classes
        credit_entry=parent.get("credit_entry",False) or "photo-credit-entry" in classes
        if tag=="section" and "photo-credit-entry" in classes and a.get("id"):
            self.credit_ids.add(a["id"])
        if tag=="a" and credit:self.credit_links.append(a.get("href",""))
        if tag=="a" and "data-editorial-photo-sources" in a:self.source_links.append(a.get("href",""))
        if tag=="a" and credit_entry:self.credit_external.append(a.get("href",""))
        cta=parent.get("cta",False) or "desk-cta" in classes
        if "data-opportunity-status" in a:self.opportunity_statuses.append(a["data-opportunity-status"])
        if cta and tag=="a":
            if {"desk-button","primary"}<=classes:self.primary_cta.append(a.get("href",""))
            else:self.official_links.append(a.get("href",""))
        body=parent.get("body",False) or "article-body" in classes or "desk-prose" in classes
        banner=parent.get("banner",False) or tag=="figure" and bool(classes&{"article-featured","editorial-banner"} or "data-article-banner" in a)
        card=parent.get("card",False) or tag=="article" and bool(classes&{"post-card","desk-feature-card"})
        if tag=="article" and card and not parent.get("card"):self.card={"image":"","target":""}
        if tag=="link" and a.get("rel")=="canonical":self.canonical=a.get("href","")
        if tag=="meta" and (key:=a.get("property") or a.get("name")):self.meta[key]=a.get("content","")
        if tag=="img":
            if "data-editorial-photo" in a:
                self.reviewed_photo_count+=1
                self.photo_ids.append(a.get("data-editorial-photo-id",""))
            if banner:self.images.append({"src":a.get("src",""),"alt":a.get("alt",""),"photo":"data-editorial-photo" in a,"srcset":a.get("srcset","")})
            if card and self.card is not None and not self.card["image"]:self.card["image"]=a.get("src","")
        if tag=="a":
            href=a.get("href","");path=local(href)
            if detail(path):self.links.add(path)
            if card and self.card is not None and detail(path) and not self.card["target"]:self.card["target"]=path
            if self.p is not None and POST.fullmatch(path):self.p["linked"]=True
            u=urllib.parse.urlsplit(urllib.parse.urljoin(BASE+"/",href))
            if u.netloc=="www.waithakandegwa.com":
                for v in urllib.parse.parse_qs(u.query).get("page",[]):
                    if v.isdecimal() and 1<=int(v)<=50:self.pages.add(int(v))
        if tag=="p" and body:self.p={"text":"","linked":False}
        if tag not in {"area","base","br","col","embed","hr","img","input","link","meta","param","source","track","wbr"}:self.stack.append({"tag":tag,"body":body,"banner":banner,"card":card,"cta":cta,"credit":credit,"credit_entry":credit_entry})
    def handle_endtag(self,tag):
        if tag=="p" and self.p is not None:self.paragraphs.append(self.p);self.p=None
        if tag=="article" and self.card is not None:
            if self.card["target"] and self.card["image"]:self.cards[self.card["target"]]=self.card["image"]
            self.card=None
        for i in range(len(self.stack)-1,-1,-1):
            if self.stack[i]["tag"]==tag:del self.stack[i:];break
    def handle_data(self,data):
        self.text_parts.append(data)
        if any(x["tag"]=="h1" for x in self.stack):self.title+=data.strip()+" "
        if self.p is not None:self.p["text"]+=data

def credit_policy_enabled(root):
    return "function ep_credit_page(" in (root/"app/editorial_photos.php").read_text() if (root/"app/editorial_photos.php").is_file() else False

def credit_checks(page,anchors,require_credit=False):
    failures=[]
    # Historical releases used one visible credit link per image. New releases
    # use a single accessible footer source index and exact IDs on each image.
    # Both modes retain original author, source and licence entries.
    if page.source_links:
        if len(page.source_links)!=1 or page.credit_links:
            failures.append("Photo attribution must use the single consolidated source index")
        for link in page.source_links:
            u=urllib.parse.urlsplit(urllib.parse.urljoin(BASE+"/",link))
            if (u.scheme,u.netloc,u.path)!=("https","www.waithakandegwa.com","/photo-credits") or u.query or u.fragment:
                failures.append("Image source index is not the approved local destination")
        if any(not re.fullmatch(r"[a-z0-9-]+",i) or "photo-"+i not in anchors for i in page.photo_ids):
            failures.append("A reviewed image has no exact attribution entry")
        if require_credit and not page.reviewed_photo_count:
            failures.append("Reviewed photograph missing attribution identity")
    elif (require_credit or page.reviewed_photo_count) and not page.credit_links:
        failures.append("Reviewed photograph missing public attribution")
    for link in page.credit_links:
        u=urllib.parse.urlsplit(urllib.parse.urljoin(BASE+"/",link))
        if (u.scheme,u.netloc,u.path)!=( "https","www.waithakandegwa.com","/photo-credits") or u.query or u.fragment not in anchors:
            failures.append("Editorial photo credit is external, invalid or has no local attribution destination")
    return failures

def credit_inventory():
    code,raw,_=get("/photo-credits")
    if code!=200:raise RuntimeError("Photo credits page unavailable")
    page=Page(raw.decode("utf-8","replace"))
    if page.canonical!=BASE+"/photo-credits" or not page.credit_ids or not page.credit_external:
        raise RuntimeError("Photo credits page has missing canonical or attribution")
    if any(re.search(r"https?://(?:www\.)?(?:creativecommons\.org|commons\.wikimedia\.org)",s,re.I) for s in page.text_parts):
        raise RuntimeError("Raw photograph source or licence URL is visible on attribution page")
    return page.credit_ids

def archive(path,query,credit_anchors=None):
    pending=[1];seen=set();links=set();cards={}
    while pending:
        n=pending.pop(0)
        if n in seen:continue
        if len(seen)>=50:raise ValueError("Public archive page limit exceeded")
        seen.add(n);q=dict(query)
        if n>1:q["page"]=n
        address=path+("?" + urllib.parse.urlencode(q) if q else "")
        code,raw,_=get(address)
        if code!=200:raise RuntimeError("Archive unavailable: "+address)
        p=Page(raw.decode("utf-8","replace"))
        if credit_anchors is not None:
            findings=credit_checks(p,credit_anchors)
            if findings:raise RuntimeError(address+": "+findings[0])
        links.update(x for x in p.links if x.startswith(path+"/") and detail(x))
        cards.update(p.cards)
        pending.extend(sorted(p.pages-seen-set(pending)))
    return links,cards,sorted(seen)

def scholarship_state(entry,now):
    """Match the reviewed public lifecycle without inventing a time for date-only deadlines."""
    if now.tzinfo is None:raise ValueError("Timezone-aware audit clock required")
    if entry.get("deadline_mode")=="rolling":
        if entry.get("deadline_iso") or entry.get("deadline_date"):raise ValueError("Rolling deadline contradicts reviewed dates")
        if entry.get("opens_iso") and now<datetime.datetime.fromisoformat(entry["opens_iso"]):return "upcoming"
        return "current"
    if entry.get("deadline_mode")=="unknown" and not entry.get("deadline_iso") and not entry.get("deadline_date"):
        if entry.get("opens_iso") and now<datetime.datetime.fromisoformat(entry["opens_iso"]):return "upcoming"
        return "current"
    if entry.get("deadline_iso"):
        closing=datetime.datetime.fromisoformat(entry["deadline_iso"])
    else:
        closing=datetime.datetime.fromisoformat(entry["deadline_date"]).replace(tzinfo=datetime.timezone.utc)+datetime.timedelta(days=1,hours=12)
    if now>=closing+datetime.timedelta(days=90):return "archived"
    if now>=closing:return "closed"
    if entry.get("opens_iso") and now<datetime.datetime.fromisoformat(entry["opens_iso"]):return "upcoming"
    return "current"

def normalize_text(value):
    return " ".join(value.split())

def scholarship_checks(page,entry,now):
    failures=[];state=scholarship_state(entry,now)
    if page.opportunity_statuses!=[state]:failures.append("Reviewed opportunity public lifecycle status differs from reviewed dates")
    expected_cta=[entry["apply_url"]] if state=="current" else []
    if page.primary_cta!=expected_cta:failures.append("Reviewed opportunity application CTA unavailable, premature, expired or incorrect")
    source=entry["sources"][0][1]
    if source not in page.official_links:failures.append("Reviewed official source link missing")
    if normalize_text(entry["deadline_label"]) not in normalize_text(" ".join(page.text_parts)):failures.append("Reviewed opportunity deadline wording missing")
    return state,failures

REVIEWED_MANIFESTS=(
    ("europe-scholarship-publication-20261205.json","europe-scholarship-publication-20261205"),
    ("unaoc-individual-publication-20261205.json","unaoc-individual-peacebuilders-20261205"),
    ("malawi-individual-publication-20261205.json","malawi-individual-opportunities-20261205"),
    ("aurora-individual-publication-20261205.json","aurora-individual-research-20261205"),
    ("each-individual-publication-20261205.json","each-estonia-individual-scholarship-20261205"),
    ("choreomundus-individual-publication-20261206.json","choreomundus-lithuania-individual-scholarship-20261206"),
    ("north-america-individual-publication-20261206.json","north-america-individual-scholarships-20261206"),
    ("asia-egypt-individual-publication-20261206.json","asia-egypt-individual-scholarships-20261206"),
    ("humboldt-individual-publication-20261210.json","humboldt-individual-residency-20261210"),
)

def reviewed_inventory(root,discovered,manifests=REVIEWED_MANIFESTS):
    """Use only explicit manifests from the deployed evidence tree, including older releases."""
    entries={};findings=[];seen=set();identities=set()
    for filename,release in manifests:
        manifest=root/"app/content"/filename
        if not manifest.is_file():continue
        data=json.loads(manifest.read_text())
        if data.get("release")!=release:raise ValueError("Unexpected individual publication release: "+filename)
        if not isinstance(data.get("entries"),list) or not data["entries"]:raise ValueError("Missing reviewed entries: "+filename)
        for entry in data["entries"]:
            if entry.get("routing")!="personal_only":raise ValueError("Unexpected individual publication routing")
            identity=entry.get("source_key")
            if not isinstance(identity,str) or not identity or identity in identities:raise ValueError("Missing or duplicate reviewed source identity")
            identities.add(identity)
            alias_list=entry["aliases"]
            aliases={"/opportunities/"+alias for alias in alias_list}
            canonical="/opportunities/"+entry["slug"]
            if len(aliases)!=len(alias_list) or canonical not in aliases or any(not OPP.fullmatch(x) or x in EXCLUDED for x in aliases) or aliases&seen:raise ValueError("Malformed or overlapping reviewed opportunity aliases")
            seen.update(aliases)
            matches=sorted(aliases&discovered)
            if len(matches)>1:findings.append({"path":canonical,"failures":["Duplicate reviewed opportunity aliases are publicly discoverable: "+", ".join(matches)]})
            path=matches[0] if len(matches)==1 else canonical
            entries[path]=dict(entry,audit_release=release)
    return entries,findings

def scholarship_inventory(root,discovered):
    # Keep existing scholarship-only caller and historical acceptance tests stable.
    return reviewed_inventory(root,discovered,REVIEWED_MANIFESTS[:1])

def inspect(path,scholarship=None,credit_anchors=None):
    code,raw,_=get(path);row={"path":path,"http":code,"failures":[]}
    if code!=200:row["failures"].append("Detail route unavailable");return row
    p=Page(raw.decode("utf-8","replace"));row.update(title=p.title.strip(),canonical=p.canonical,header=p.images[0] if p.images else {},og=p.meta.get("og:image",""),twitter=p.meta.get("twitter:image",""))
    if p.canonical!=BASE+path:row["failures"].append("Canonical differs")
    if not p.title.strip():row["failures"].append("Missing title")
    if not p.images:
        if p.photo_review_required:
            row["photo_kind"]="photo_review_required"
            if not row["og"] or row["og"]!=row["twitter"] or not local(row["og"]):
                row["failures"].append("Missing or inconsistent text-only sharing identity")
        else:row["failures"].append("Missing editorial header without explicit photo-review state")
    else:
        img=p.images[0]
        if p.photo_review_required:row["failures"].append("Photo-review marker conflicts with displayed image")
        if not img["alt"].strip():row["failures"].append("Missing alternative text")
        if OLD.search(urllib.parse.urlsplit(img["src"]).path):row["failures"].append("Logo-only or legacy image")
        if img["src"]!=row["og"] or img["src"]!=row["twitter"]:row["failures"].append("Header/sharing preview mismatch")
        if not local(img["src"]):row["failures"].append("Nonlocal header image")
        else:
            try:
                status,body,mime=get(img["src"])
                row["image_http"]=status;row["image_mime"]=mime;row["image_sha256"]=hashlib.sha256(body).hexdigest() if status==200 and body else ""
                row["image_dimensions"]=jpeg_dimensions(body) if status==200 and body else None
                if status!=200 or not mime.startswith("image/") or not body:row["failures"].append("Header image unavailable")
            except Exception as e:row["failures"].append("Image retrieval: "+str(e)[:180])
        row["photo_kind"]="verified_photo" if img["photo"] else ("generated_illustration" if re.search(r"/assets/(?:article|editorial)-banner\.php",img["src"]) else "custom_unclassified")
    if credit_anchors is not None:
        row["failures"].extend(credit_checks(p,credit_anchors,row.get("photo_kind")=="verified_photo"))
    if scholarship is not None:
        state,failures=scholarship_checks(p,scholarship,datetime.datetime.now(datetime.timezone.utc))
        row["scholarship_expected_status"]=state;row["scholarship_actual_status"]=p.opportunity_statuses
        row["scholarship_identity"]=scholarship["source_key"]
        row["failures"].extend(failures)
    if POST.fullmatch(path):
        row["unlinked_prior_references"]=[x["text"][:200] for x in p.paragraphs if PRIOR.search(x["text"]) and not x["linked"]]
        if row["unlinked_prior_references"]:row["failures"].append("Unlinked earlier-publication reference")
    return row

def scope_hold_paths():
    """Inspect the deployed exact-round ledger; fail closed if its format changes."""
    policy=(ROOT/"app/opportunity_countries.php").read_text()
    marker="function opportunity_person_legacy_scope_holds(): array"
    if marker not in policy:
        return set()
    matches=re.findall(r"function opportunity_person_legacy_scope_holds\(\): array\s*\{\s*return\s*\[(.*?)\];\s*\}",policy,re.S)
    if len(matches)!=1:
        raise RuntimeError("Could not read exact-round scope ledger")
    # The ledger consists of single-quoted, literal slug => reason rows.
    lines=[line.strip() for line in matches[0].splitlines() if line.strip()]
    slugs=[]
    for line in lines:
        row=re.fullmatch(r"'([a-z0-9]+(?:-[a-z0-9]+)+)'\s*=>\s*'[^']+',",line)
        if row is None:
            raise RuntimeError("Unexpected reviewed scope ledger row")
        slugs.append(row.group(1))
    if not slugs or len(set(slugs))!=len(slugs):
        raise RuntimeError("Empty or duplicate reviewed scope ledger")
    return {"/opportunities/"+slug for slug in slugs}

def inspect_scope_hold(path,discovered):
    code,_,_=get(path)
    failures=[]
    if path in discovered:
        failures.append("Held exact round still appears in public catalogue or sitemap")
    if code not in (404,410):
        failures.append("Held exact round remains accessible or has unexpected HTTP status")
    return {"path":path,"http":code,"publicly_discovered":path in discovered,"failures":failures}

def photo_assignments(root):
    expected={};by_id={}
    for filename,directory in (("editorial-photo-catalogue-20261205.json","editorial-photos"),("editorial-photo-supplement-20261205.json","editorial-photos-supplement"),("editorial-photo-aurora-each-20261205.json","editorial-photos-aurora-each"),("editorial-photo-choreomundus-20261206.json","editorial-photos-choreomundus"),("editorial-photo-institutional-20261206.json","editorial-photos-institutional"),("editorial-photo-ev-20261206.json","editorial-photos-ev"),("editorial-photo-north-america-20261206.json","editorial-photos-north-america"),("editorial-photo-maritime-20261206.json","editorial-photos-maritime"),("editorial-photo-asia-egypt-20261206.json","editorial-photos-asia-egypt"),("editorial-photo-berkeley-20261206.json","editorial-photos-berkeley"),("editorial-photo-sector-20261207.json","editorial-photos-sector"),("editorial-photo-uwc-20261207.json","editorial-photos-uwc"),("editorial-photo-campus-20261207.json","editorial-photos-campus"),("editorial-photo-policy-20261207.json","editorial-photos-policy"),("editorial-photo-journalism-innovation-20261208.json","editorial-photos-journalism-innovation"),("editorial-photo-malawi-sorghum-20261208.json","editorial-photos-malawi-sorghum"),("editorial-photo-nairobi-city-context-20261209.json","editorial-photos-nairobi-city-context"),("editorial-photo-limassol-20261209.json","editorial-photos-limassol"),("editorial-photo-frontline-20261209.json","editorial-photos-frontline"),("editorial-photo-saspol-20261209.json","editorial-photos-saspol"),("editorial-photo-usip-youth-20261209.json","editorial-photos-usip-youth"),("editorial-photo-au-ecosocc-20261209.json","editorial-photos-au-ecosocc"),("editorial-photo-final-context-20261210.json","editorial-photos-final-context"),("editorial-photo-delivery-article-20261210.json","editorial-photos-delivery-article")):
        path=root/"app/content"/filename
        if not path.is_file():
            if directory=="editorial-photos":raise ValueError("Base photo catalogue missing")
            continue
        catalogue=json.loads(path.read_text())
        proof=json.loads((root/"assets/images"/directory/"provenance.json").read_text())
        if proof["revision"]!=catalogue["revision"]:raise ValueError("Photo proof revision mismatch")
        records={p["id"]:p for p in proof["photos"]}
        for p in catalogue["photos"]:
            basename=p["id"]+"-"+catalogue["revision"]+".jpg"
            variant=[x for x in records[p["id"]]["files"] if x["name"]==basename]
            smallname=p["id"]+"-"+catalogue["revision"]+"-small.jpg"
            small=[x for x in records[p["id"]]["files"] if x["name"]==smallname]
            if len(variant)!=1 or len(small)!=1 or not re.fullmatch(r"[a-f0-9]{64}",variant[0]["sha256"]) or not re.fullmatch(r"[a-f0-9]{64}",small[0]["sha256"]):
                raise ValueError("Missing immutable desktop/mobile photo proof")
            entry={"url":BASE+"/assets/images/"+directory+"/"+basename,"sha256":variant[0]["sha256"],
                   "small_url":BASE+"/assets/images/"+directory+"/"+smallname,"small_sha256":small[0]["sha256"]}
            if p["id"] in by_id:raise ValueError("Duplicate photo identity")
            by_id[p["id"]]=entry
            for key,prefix in (("articles","/my-thoughts/"),("opportunities","/opportunities/")):
                for slug in p[key]:
                    if slug=="opportunities-directory":continue
                    route=prefix+slug
                    if route in expected:raise ValueError("Duplicate photo assignment")
                    expected[route]=entry
    contexts=[
        ("editorial-photo-context-assignments-20261206.json","20261206-context-v1"),
        ("editorial-photo-context-assignments-20261209b.json","20261209-context-v1"),
        ("editorial-photo-context-assignments-20261210.json","20261210-context-v1"),
        ("editorial-photo-delivery-article-assignment-20261210.json","20261210-delivery-article-context-v1"),
        ("editorial-photo-humboldt-context-20261210.json","20261210-humboldt-context-v1"),
    ]
    for filename,revision in contexts:
        context=root/"app/content"/filename
        if not context.is_file():
            if filename=="editorial-photo-context-assignments-20261206.json":raise ValueError("Base contextual photo assignments missing")
            continue
        data=json.loads(context.read_text())
        if data["revision"]!=revision:raise ValueError("Invalid contextual photo revision")
        for row in data["assignments"]:
            prefix={"articles":"/my-thoughts/","opportunities":"/opportunities/"}.get(row["scope"])
            if not prefix or not re.fullmatch(r"[a-z0-9-]+",row["slug"]) or row["slug"]=="opportunities-directory" or not row["caption"].strip() or row["photo_id"] not in by_id:raise ValueError("Invalid contextual photo assignment")
            route=prefix+row["slug"]
            if route in expected:raise ValueError("Duplicate contextual photo assignment")
            expected[route]=by_id[row["photo_id"]]
    return expected

def intro_photo_selected(root, publisher, asset):
    """Verify the exact publisher to profile selection chain without executing PHP."""
    profile = root / "app/professional_profile.php"
    if profile.is_symlink() or not profile.is_file():
        return False
    if not re.search(r"(?m)^require_once\s+dirname\(__DIR__\)\s*\.\s*'/app/professional_profile\.php'\s*;", publisher):
        return False
    if not re.search(r"\$fields\s*=\s*professional_intro_fields\(\$body\)\s*;", publisher):
        return False
    fields = re.search(r"function\s+professional_intro_fields\(string\s+\$body\)\s*:\s*array\s*\{\s*return\s*\[(.*?)\]\s*;\s*\}", profile.read_text(), re.S)
    return bool(fields and re.findall(r"(?m)^\s*'featured_image'\s*=>\s*'([^']+)'\s*,", fields[1]) == ["/" + asset])

def retained_owner_photos(root):
    """Only documented, exact repository-owned journey photos, not arbitrary uploads."""
    manifest=root/"app/content/editorial-owner-photographs-20261206.json"
    if not manifest.is_file():return {}
    data=json.loads(manifest.read_text())
    if data.get("schema")!="waithaka-retained-owner-photographs/v1" or not isinstance(data.get("photos"),list):
        raise ValueError("Invalid owner photo provenance")
    expected={}
    for record in data["photos"]:
        slug=record["slug"];asset=record["asset"];blob=record["git_blob"]
        if not POST.fullmatch("/my-thoughts/"+slug) or not re.fullmatch(r"assets/images/journey/[a-z0-9-]+\.webp",asset) or not re.fullmatch(r"[a-f0-9]{40}",blob):
            raise ValueError("Invalid retained owner photo identity")
        route="/my-thoughts/"+slug
        if route in expected:raise ValueError("Duplicate retained owner photo")
        for field,prefix in (("provenance","docs/"),("selection","bin/")):
            path=record[field]
            if not path.startswith(prefix) or not re.fullmatch(r"[a-zA-Z0-9_./-]+",path) or ".." in Path(path).parts or not (root/path).is_file():
                raise ValueError("Missing owner photo source documentation")
            if (root/path).is_symlink():
                raise ValueError("Unexpected owner photo source link")
            source=(root/path).read_text()
            if field=="selection" and slug=="impact-driven-inspiration":
                if path!="bin/publish-inaugural-article.php" or not intro_photo_selected(root,source,asset):
                    raise ValueError("Professional introduction photo selection differs from reviewed original")
            elif Path(asset).name not in source:
                raise ValueError("Source documentation does not identify owner photo")
        file=root/asset
        if file.is_symlink() or not file.is_file() or file.stat().st_size>2_000_000:
            raise ValueError("Missing or oversized owner photo")
        raw=file.read_bytes()
        if not raw or hashlib.sha1(b"blob "+str(len(raw)).encode("ascii")+b"\0"+raw).hexdigest()!=blob:
            raise ValueError("Owner photo differs from reviewed repository blob")
        expected[route]={"asset":"/"+asset,"sha256":hashlib.sha256(raw).hexdigest()}
    return expected

def classify_owner_photo(row,expected):
    if row.get("photo_kind")!="custom_unclassified" or local(row.get("header",{}).get("src",""))!=expected["asset"]:
        return
    if row.get("image_http")!=200 or row.get("image_mime","").split(";")[0].strip().lower()!="image/webp" or row.get("image_sha256")!=expected["sha256"]:
        row["failures"].append("Retained owner photo bytes or media type differ from documented original")
        return
    row["photo_kind"]="verified_owner_photo"

def jpeg_dimensions(raw):
    """Read JPEG SOF dimensions without third-party imaging dependencies."""
    if not isinstance(raw,(bytes,bytearray)) or not raw.startswith(b"\xff\xd8"):
        return None
    i=2
    sof={0xC0,0xC1,0xC2,0xC3,0xC5,0xC6,0xC7,0xC9,0xCA,0xCB,0xCD,0xCE,0xCF}
    while i<len(raw):
        if raw[i]!=0xFF:
            i+=1
            continue
        while i<len(raw) and raw[i]==0xFF:
            i+=1
        if i>=len(raw):return None
        marker=raw[i];i+=1
        if marker in (0xD8,0xD9,0x01) or 0xD0<=marker<=0xD7:
            continue
        if i+2>len(raw):return None
        length=int.from_bytes(raw[i:i+2],"big")
        if length<2 or i+length>len(raw):return None
        if marker in sof:
            if length<7:return None
            height=int.from_bytes(raw[i+3:i+5],"big")
            width=int.from_bytes(raw[i+5:i+7],"big")
            return (width,height)
        i+=length
    return None

def photo_assignment_failures(row,expected):
    if row.get("header",{}).get("src")!=expected["url"]:
        # Keep an explicitly retained custom article image pending independent provenance review.
        return [] if row["path"].startswith("/my-thoughts/") and row.get("photo_kind") in ("custom_unclassified","verified_owner_photo") else ["Reviewed photo assignment missing after deployment"]
    failures=[]
    if row.get("photo_kind")!="verified_photo":failures.append("Reviewed photo marker missing")
    if row.get("image_sha256")!=expected["sha256"]:failures.append("Served photo bytes differ from the accepted immutable asset")
    if row.get("image_dimensions")!=(1200,630):failures.append("Served desktop photo dimensions differ from the reviewed 1200x630 asset")
    variants={}
    for candidate in row.get("header",{}).get("srcset","").split(","):
        parts=candidate.strip().split()
        if len(parts)==2:variants[parts[0]]=parts[1]
    if variants.get(expected.get("small_url",""))!="640w" or variants.get(expected["url"])!="1200w":
        failures.append("Responsive source set does not use the exact reviewed 640w and 1200w assets")
        return failures
    try:
        status,body,mime=get(expected["small_url"])
        row["small_image_http"]=status
        row["small_image_mime"]=mime
        row["small_image_sha256"]=hashlib.sha256(body).hexdigest() if status==200 and body else ""
        row["small_image_dimensions"]=jpeg_dimensions(body) if status==200 and body else None
        if status!=200 or not mime.startswith("image/jpeg"):failures.append("Reviewed mobile photo unavailable or wrong media type")
        if row["small_image_sha256"]!=expected.get("small_sha256"):failures.append("Served mobile photo bytes differ from the accepted immutable asset")
        if row["small_image_dimensions"]!=(640,336):failures.append("Served mobile photo dimensions differ from the reviewed 640x336 asset")
    except Exception as exc:
        failures.append("Mobile photo retrieval: "+str(exc)[:160])
    return failures

def photographic_coverage(rows):
    """Unclassified custom imagery must not be treated as verified photography."""
    kinds=("verified_photo","verified_owner_photo","generated_illustration","custom_unclassified","photo_review_required")
    counts={kind:sum(r.get("photo_kind")==kind for r in rows) for kind in kinds}
    return {"photo_coverage":counts,
            "photographs_still_required":[r["path"] for r in rows if r.get("photo_kind")=="photo_review_required"],
            "custom_images_requiring_classification":[r["path"] for r in rows if r.get("photo_kind")=="custom_unclassified"],
            "photographic_coverage_complete":bool(rows) and all(r.get("photo_kind") in ("verified_photo","verified_owner_photo") and not r.get("failures") for r in rows)}

def main():
    strict=os.environ.get("VERIFY_DEPLOYED_PHOTOS")=="1"
    credit_anchors=credit_inventory() if strict and credit_policy_enabled(ROOT) else None
    article,ac,ap=archive("/my-thoughts",{},credit_anchors)
    opp,oc,op=archive("/opportunities",{"browse":"all","status":"all"},credit_anchors)
    for sitemap in ("/sitemap.xml","/publishing-sitemap.xml"):
        code,raw,_=get(sitemap)
        if code!=200:raise RuntimeError("Sitemap unavailable")
        for loc in ET.fromstring(raw).iter():
            if loc.tag.rsplit("}",1)[-1]!="loc":continue
            path=local(loc.text or "")
            if detail(path):
                (article if POST.fullmatch(path) else opp).add(path)
    # Preserve public discovery evidence before adding source-declared transfer targets.
    discovered=set(opp)
    reviewed,reviewed_findings=reviewed_inventory(ROOT,discovered)
    scholarships={path:entry for path,entry in reviewed.items() if entry["audit_release"]==REVIEWED_MANIFESTS[0][1]}
    now=datetime.datetime.now(datetime.timezone.utc)
    for path,entry in reviewed.items():
        if scholarship_state(entry,now) in {"current","upcoming"} and path not in discovered:
            reviewed_findings.append({"path":path,"failures":["Active or upcoming reviewed opportunity absent from public catalogue and sitemaps"]})
    upcoming={path for path,entry in reviewed.items() if scholarship_state(entry,now)=="upcoming"}
    if upcoming:
        current_links,_,_=archive("/opportunities",{"browse":"all"})
        upcoming_links,_,_=archive("/opportunities",{"browse":"all","status":"upcoming"})
        for path in sorted(upcoming):
            if path in current_links or path not in upcoming_links:
                reviewed_findings.append({"path":path,"failures":["Upcoming reviewed opportunity is incorrectly classified in public filters"]})
    opp.update(reviewed)
    held_paths=scope_hold_paths()
    held_rows=[inspect_scope_hold(path,discovered) for path in sorted(held_paths)]
    known={"/my-thoughts/"+p.stem for p in (ROOT/"app/content").glob("*.html")}
    article.update(known)
    release=json.loads((ROOT/"app/content/ubunifu-personal-opportunities-20261205.json").read_text())
    transfer={"/opportunities/"+r["target"] for r in release["classifications"] if r.get("target")}
    opp.update(transfer)
    # Jobs use separate approved role snapshots, not the article banner template.
    opp={p for p in opp if not re.fullmatch(r"/opportunities/[a-f0-9]{32}",p)}
    if not article or not opp or len(article)+len(opp)>400:raise RuntimeError("Unexpected public catalogue inventory")
    cards={**ac,**oc}
    with concurrent.futures.ThreadPoolExecutor(max_workers=5) as pool:
        rows=list(pool.map(lambda path:inspect(path,reviewed.get(path),credit_anchors),sorted(article|opp)))
    expected=photo_assignments(ROOT)
    retained=retained_owner_photos(ROOT) if strict else {}
    for r in rows:
        path=r["path"];r["transfer"]=path in transfer
        if path in retained:classify_owner_photo(r,retained[path])
        if path in cards and r.get("header",{}).get("src")!=cards[path]:r["failures"].append("Archive card/header image differs")
        if strict and path in expected:r["failures"].extend(photo_assignment_failures(r,expected[path]))
        if strict and (ROOT/"app/content/editorial-photo-context-assignments-20261206.json").is_file() and r.get("photo_kind")=="generated_illustration":
            r["failures"].append("Retired generated illustration is still public")
    failures=[r for r in rows+held_rows+reviewed_findings if r["failures"]]
    failed_paths={r["path"] for r in failures}
    reviewed_verified=[r["path"] for r in rows if r["path"] in reviewed and r["path"] not in failed_paths]
    release_totals={release:{"targets":sum(e["audit_release"]==release for e in reviewed.values()),"verified":sum(reviewed[p]["audit_release"]==release for p in reviewed_verified)} for _,release in REVIEWED_MANIFESTS}
    report={"reviewed_individual_targets":len(reviewed),"reviewed_individual_verified":reviewed_verified,"reviewed_individual_releases":release_totals,"checked_at":datetime.datetime.now(datetime.timezone.utc).isoformat(),"articles":len(article),"opportunities":len(opp),
            "article_archive_pages":ap,"opportunity_archive_pages":op,"transfer_targets":len(transfer),
            "transfer_verified":[r["path"] for r in rows if r["transfer"] and not r["failures"]],
            **photographic_coverage(rows),
            "audit_revision":os.environ.get("EDITORIAL_AUDIT_SHA"),"evidence_release_revision":os.environ.get("EDITORIAL_RELEASE_SHA"),"strict_photo_acceptance":strict,"local_photo_credit_acceptance":credit_anchors is not None,"photo_credit_destinations":len(credit_anchors or []),"scholarship_targets":len(scholarships),"scholarship_verified":[r["path"] for r in rows if r["path"] in scholarships and not any(x["path"]==r["path"] for x in failures)],"scope_holds_checked":len(held_rows),"scope_hold_results":held_rows,"failures":[{"path":r["path"],"failures":r["failures"]} for r in failures],"records":rows}
    out=Path(os.environ["EDITORIAL_AUDIT_OUT"]);out.parent.mkdir(parents=True,exist_ok=True);out.write_text(json.dumps(report,indent=2)+"\n")
    print(json.dumps({k:v for k,v in report.items() if k!="records"},indent=2))
    for r in rows:print(r["path"],r["http"],r.get("photo_kind","unknown"),("PHOTO REVIEW REQUIRED" if r.get("photo_kind")=="photo_review_required" else "PASS") if not r["failures"] else "; ".join(r["failures"]))
    if failures:raise SystemExit("Live editorial acceptance has unresolved findings.")
if __name__=="__main__":main()
