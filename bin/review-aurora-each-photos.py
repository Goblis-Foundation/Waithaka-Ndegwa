#!/usr/bin/env python3
"""Prepare non-published preview evidence for two explicit opportunity photos."""
from __future__ import annotations
import argparse, hashlib, html, importlib.util, json, re, subprocess, tempfile, urllib.parse
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("compiler",ROOT/"bin/compile-editorial-photos.py")
compiler=importlib.util.module_from_spec(spec);spec.loader.exec_module(compiler)
CANDIDATES=[
 {"id":"tartu-chemicum-laboratory","file":"Chemicumi labor.jpg","opportunity":"each-erasmus-mundus-analytical-chemistry-2027","width":4624,"height":2604},
 {"id":"aurora-prize-ceremony","file":"Aurora Prize Ceremony.jpg","opportunity":"aurora-humanitarian-research-grants","width":3072,"height":2048},
]
ALLOWED={"CC BY 2.0":"https://creativecommons.org/licenses/by/2.0/","CC BY 2.5":"https://creativecommons.org/licenses/by/2.5/","CC BY 3.0":"https://creativecommons.org/licenses/by/3.0/","CC BY 4.0":"https://creativecommons.org/licenses/by/4.0/","CC BY-SA 3.0":"https://creativecommons.org/licenses/by-sa/3.0/","CC BY-SA 2.0":"https://creativecommons.org/licenses/by-sa/2.0/","CC BY-SA 4.0":"https://creativecommons.org/licenses/by-sa/4.0/"}
def plain(s):
    return " ".join(html.unescape(re.sub(r"<[^>]*>"," ",s)).split())[:1200]
def field(meta,key):
    return plain(str(meta.get(key,{}).get("value","")))
def prepare(candidate,out):
    p=dict(candidate)
    params=urllib.parse.urlencode(dict(action="query",format="json",formatversion="2",prop="imageinfo",iiprop="timestamp|size|sha1|mime|extmetadata",iiextmetadatafilter="Artist|Credit|LicenseShortName|LicenseUrl|ImageDescription|DateTimeOriginal|AttributionRequired|Copyrighted",titles="File:"+p["file"],iilimit="1"))
    doc=json.loads(compiler.get("https://commons.wikimedia.org/w/api.php?"+params,"commons.wikimedia.org",200_000))
    pages=doc.get("query",{}).get("pages",[])
    if len(pages)!=1 or pages[0].get("title")!="File:"+p["file"]:raise ValueError("Exact source title changed")
    info=pages[0]["imageinfo"][0];meta=info["extmetadata"]
    if (info["width"],info["height"])!=(p["width"],p["height"]) or info["mime"]!="image/jpeg":raise ValueError("Reviewed source geometry or type changed")
    license=field(meta,"LicenseShortName");license_url=field(meta,"LicenseUrl")
    if license not in ALLOWED or license_url.replace("http://","https://").rstrip("/")!=ALLOWED[license].rstrip("/"):raise ValueError("Source does not report an accepted reuse license: "+license)
    credit=field(meta,"Artist") or field(meta,"Credit");description=field(meta,"ImageDescription")
    if not credit or not description:raise ValueError("Missing source credit or description")
    p["sha1"]=compiler.sha1_hex(info["sha1"]);p["source"]="https://commons.wikimedia.org/wiki/File:"+urllib.parse.quote(p["file"].replace(" ","_"));p["credit"]=credit;p["license"]=license;p["license_url"]=ALLOWED[license]
    p["description"]=description;p["source_uploaded"]=info["timestamp"];p["date"]=field(meta,"DateTimeOriginal")
    raw,source_hash=compiler.resolve(p)
    with tempfile.TemporaryDirectory(prefix="source-photo-review-") as td:
        src=Path(td)/"source.jpg";src.write_bytes(raw)
        prefix=out/p["id"]
        subprocess.run(["php",str(ROOT/"bin/render-editorial-photo.php"),str(src),str(prefix),str(p["width"]),str(p["height"])],check=True)
    p["files"]=[]
    for name in (p["id"]+".jpg",p["id"]+"-small.jpg"):
        data=(out/name).read_bytes()
        if len(data)>500_000 or not data.startswith(b"\xff\xd8"):raise ValueError("Invalid rendered preview")
        p["files"].append({"name":name,"bytes":len(data),"sha256":hashlib.sha256(data).hexdigest()})
    return p
def main():
    ap=argparse.ArgumentParser(description=__doc__);ap.add_argument("--output",type=Path,required=True);args=ap.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    report={"mode":"source_and_preview_review_only","public_assignment":False,"records":[],"failures":[]}
    for c in CANDIDATES:
        try:report["records"].append(prepare(c,args.output))
        except Exception as exc:report["failures"].append({"id":c["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
    (args.output/"source-review.json").write_text(json.dumps(report,ensure_ascii=True,indent=2)+"\n")
    print(json.dumps(report,ensure_ascii=True,indent=2))
    if report["failures"]:raise SystemExit("One or more source/preview checks failed")
if __name__=="__main__":main()
