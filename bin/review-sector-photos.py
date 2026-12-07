#!/usr/bin/env python3
"""Prepare exact source and responsive preview evidence; never publish a header."""
import argparse
import importlib.util
import json
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)
EXPECTED={
    "kenya-laboratory-team-2015":"undp-timbuktoo-healthtech-launchpad",
    "nigeria-language-workshop-2025":"undp-timbuktoo-creativetech-launchpad",
    "lagos-developer-meetup-2019":"nigeria-uspf-changemaker-challenge-2026",
}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output",type=Path,required=True)
    args=parser.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    data=json.loads((ROOT/"app/content/sector-photo-preview-20261207.json").read_text())
    if data["revision"]!="20261207-sector-preview-v1" or data["status"]!="source_review_pending_not_published":
        raise ValueError("Unexpected review scope")
    rows=data["candidates"]
    if len(rows)!=len(EXPECTED) or {c["id"]:c["candidate_opportunity"] for c in rows}!=EXPECTED:
        raise ValueError("Unexpected candidate inventory")
    report={"public_assignment":False,"visual_review":"pending","records":[],"failures":[]}
    for c in rows:
        try:
            if c["articles"] or c["opportunities"]:
                raise ValueError("Source preview cannot create a public assignment")
            r=review.prepare(c,args.output)
            if not r["source_uploaded"].startswith(c["upload_minute"]+":") or r["sha1"]!=c["sha1"]:
                raise ValueError("Original source revision changed")
            author=r["credit"].removeprefix("User:").strip()
            if author.casefold()!=c["credit_expected"].casefold():
                raise ValueError("Source author differs from reviewed page")
            if any(r[k].casefold()!=c[k].casefold() for k in ("source","license","license_url")):
                raise ValueError("Source or reuse rights changed")
            r["visual_review"]="pending"
            r["publication_status"]="not_published"
            report["records"].append(r)
        except Exception as exc:
            report["failures"].append({"id":c["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
    (args.output/"source-review.json").write_text(json.dumps(report,ensure_ascii=True,indent=2)+"\n")
    print(json.dumps(report,ensure_ascii=True,indent=2))
    if report["failures"]:
        raise SystemExit("Source/preview review incomplete")
if __name__=="__main__":
    main()
