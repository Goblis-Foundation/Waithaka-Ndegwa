#!/usr/bin/env python3
"""Source-check and render two contextual opportunity-photo candidates; no public assignment."""
import argparse, hashlib, importlib.util, json, re, subprocess, tempfile, urllib.parse
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec);spec.loader.exec_module(review)
EXPECTED={
 "un-addis-ababa-plenary-hall-2009":"mo-ibrahim-leadership-fellowship-uneca-2027",
 "stripe-san-francisco-office-2019":"thrive-fellowship-summer-2027",
}
# One pinned U.S. Navy file has a Public Domain Mark on its source page,
# but the extmetadata LicenseUrl does not match that marker. Require both
# exact Commons rights categories, noncopyrighted status and reviewed
# original identity rather than weakening the general CC licence checks.
PD_ID="un-addis-ababa-plenary-hall-2009"
PD_FILE="Plenary Hall, 12th AU Summit, 090202-N-0506A-291.jpg"
PD_SHA="d5896f856e1bb70bd5606e46145b7837345084d5"
PD_MARK="https://creativecommons.org/publicdomain/mark/1.0/"
PD_CATEGORIES={"Category:PD US Navy","Category:CC-PD-Mark"}
def validate_navy_source(candidate,page):
    if candidate["id"]!=PD_ID or candidate["file"]!=PD_FILE or candidate["sha1"]!=PD_SHA:
        raise ValueError("Unexpected public-domain candidate identity")
    if page.get("title")!="File:"+PD_FILE:
        raise ValueError("Exact Navy source title changed")
    info=page["imageinfo"][0];meta=info["extmetadata"]
    if review.compiler.sha1_hex(info["sha1"])!=PD_SHA:
        raise ValueError("Pinned Navy original changed")
    if (info["width"],info["height"],info["mime"])!=(4256,2832,"image/jpeg"):
        raise ValueError("Pinned Navy original geometry or MIME changed")
    categories={row["title"] for row in page.get("categories",[])}
    if not PD_CATEGORIES.issubset(categories):
        raise ValueError("Missing exact Navy and public-domain-mark categories")
    if review.field(meta,"LicenseShortName")!="Public domain" or review.field(meta,"Copyrighted").casefold()!="false":
        raise ValueError("Missing noncopyrighted Navy rights evidence")
    credit=review.field(meta,"Artist") or review.field(meta,"Credit")
    description=review.field(meta,"ImageDescription")
    if credit!=candidate["credit_expected"] or not description or "Plenary Hall" not in description or "Addis Ababa" not in description:
        raise ValueError("Navy creator or description changed")
    if candidate["license"]!="Public domain" or candidate["license_url"]!=PD_MARK:
        raise ValueError("Unexpected reviewed Navy rights marker")
    return info,meta,credit,description,categories
def prepare_navy(candidate,out):
    params=urllib.parse.urlencode(dict(action="query",format="json",formatversion="2",prop="imageinfo|categories",iiprop="timestamp|size|sha1|mime|extmetadata",iiextmetadatafilter="Artist|Credit|LicenseShortName|LicenseUrl|ImageDescription|DateTimeOriginal|Copyrighted",titles="File:"+PD_FILE,iilimit="1",clcategories="|".join(sorted(PD_CATEGORIES)),cllimit="10"))
    doc=json.loads(review.compiler.get("https://commons.wikimedia.org/w/api.php?"+params,"commons.wikimedia.org",200_000))
    pages=doc.get("query",{}).get("pages",[])
    if len(pages)!=1: raise ValueError("Expected one exact Navy file")
    info,meta,credit,description,categories=validate_navy_source(candidate,pages[0])
    p=dict(candidate);p.update(credit=credit,description=description,source_uploaded=info["timestamp"],date=review.field(meta,"DateTimeOriginal"),rights_categories=sorted(categories),raw_license_url=review.field(meta,"LicenseUrl"),rights_basis="U.S. Navy official-duty federal work; Commons Public Domain Mark")
    p["source"]="https://commons.wikimedia.org/wiki/File:"+urllib.parse.quote(PD_FILE.replace(" ","_"))
    raw,_=review.compiler.resolve(p)
    with tempfile.TemporaryDirectory(prefix="navy-photo-review-") as td:
        src=Path(td)/"source.jpg";src.write_bytes(raw)
        subprocess.run(["php",str(ROOT/"bin/render-editorial-photo.php"),str(src),str(out/p["id"]),str(p["width"]),str(p["height"])],check=True)
    p["files"]=[]
    for name in (p["id"]+".jpg",p["id"]+"-small.jpg"):
        data=(out/name).read_bytes()
        if len(data)>500_000 or not data.startswith(b"\xff\xd8"): raise ValueError("Invalid Navy preview")
        p["files"].append({"name":name,"bytes":len(data),"sha256":hashlib.sha256(data).hexdigest()})
    return p
def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output",type=Path,required=True)
    args=parser.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    manifest=json.loads((ROOT/"app/content/opportunity-photo-context-preview-20261210.json").read_text())
    if manifest["revision"]!="20261210-opportunity-photo-context-preview-v1" or manifest["status"]!="source_review_pending_not_published":
        raise ValueError("Unexpected manifest revision or status")
    candidates=manifest["candidates"]
    if len(candidates)!=len(EXPECTED) or {x["id"]:x["candidate_opportunity"] for x in candidates}!=EXPECTED:
        raise ValueError("Candidate inventory changed")
    report={"revision":manifest["revision"],"public_assignment":False,"visual_review":"pending","records":[],"failures":[]}
    for candidate in candidates:
        try:
            if candidate["opportunities"] or candidate["articles"]:
                raise ValueError("Preview candidate cannot be assigned to a public page")
            result=prepare_navy(candidate,args.output) if candidate['id']==PD_ID else review.prepare(candidate,args.output)
            if candidate.get("upload_minute") and not result["source_uploaded"].startswith(candidate["upload_minute"]+":"):
                raise ValueError("Original upload revision changed")
            if not re.fullmatch(r"[0-9a-f]{40}",result["sha1"]):
                raise ValueError("Missing original source SHA-1")
            if candidate.get("sha1") and result["sha1"]!=candidate["sha1"]:
                raise ValueError("Pinned original source SHA-1 changed")
            if candidate.get("credit_expected") and result["credit"].removeprefix("User:").strip().casefold()!=candidate["credit_expected"].casefold():
                raise ValueError("Source creator or credit changed")
            for key in ("source","license","license_url"):
                if result[key].casefold()!=candidate[key].casefold():
                    raise ValueError("Source identity or reuse rights changed for "+key+": "+repr(result[key])+" != "+repr(candidate[key]))
            result["visual_review"]="pending";result["publication_status"]="not_published"
            report["records"].append(result)
        except Exception as exc:
            report["failures"].append({"id":candidate["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
    (args.output/"source-review.json").write_text(json.dumps(report,indent=2,ensure_ascii=True)+"\n")
    print(json.dumps(report,indent=2,ensure_ascii=True))
    if report["failures"]:raise SystemExit("One or more source checks failed")
if __name__=="__main__":
    main()
