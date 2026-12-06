#!/usr/bin/env python3
"""Verify and render three exact non-public campus source candidates, without publishing."""
import argparse, importlib.util, json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)
def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--output",type=Path,required=True)
    args=parser.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    data=json.loads((ROOT/"app/content/asia-egypt-campus-photo-preview-20261206.json").read_text())
    if data["revision"]!="20261206-asia-egypt-campus-preview-v1" or data["status"]!="source_review_pending_not_published":
        raise ValueError("Unexpected review scope")
    if [p["id"] for p in data["candidates"]]!=["ait-library-2018","ait-campus-building-2011","ejust-campus-entrance-2020"]:
        raise ValueError("Unexpected source inventory")
    report={"public_assignment":False,"visual_review":"pending","records":[],"failures":[]}
    for c in data["candidates"]:
        try:
            r=review.prepare(c,args.output)
            if (c.get("upload_minute") and not r["source_uploaded"].startswith(c["upload_minute"]+":")) or (c.get("sha1") and r["sha1"]!=c["sha1"]):
                raise ValueError("Reviewed source revision changed")
            if not r["credit"].casefold().startswith(c["credit_prefix"].casefold()) or any(r[k].casefold()!=c[k].casefold() for k in ("license","license_url","source")):
                raise ValueError("Reviewed source identity or license changed")
            r["visual_review"]="pending"
            r["publication_status"]="not_published"
            report["records"].append(r)
        except Exception as exc:
            report["failures"].append({"id":c["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
    (args.output/"source-review.json").write_text(json.dumps(report,ensure_ascii=True,indent=2)+"\n")
    print(json.dumps(report,ensure_ascii=True,indent=2))
    if report["failures"]:
        raise SystemExit("Photo source review incomplete")
if __name__=="__main__":
    main()
