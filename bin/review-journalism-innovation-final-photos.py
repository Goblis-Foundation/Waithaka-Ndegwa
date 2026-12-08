#!/usr/bin/env python3
"""Capture exact source-byte and responsive preview evidence, not public assignments."""
import argparse
import importlib.util
import json
import re
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)
# CC0 is an explicit public-domain dedication and is not interchangeable with
# CC BY or CC BY-SA. Keep its exact legal URI in the source evidence.
review.ALLOWED["CC0"]="https://creativecommons.org/publicdomain/zero/1.0/"
EXPECTED={
    "nigeria-cameraman-2024":"pulitzer-africa-reporting",
    "ghana-students-computer-2024":"young-africa-innovates-nigeria-cohort-2-2026",
}
def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output",type=Path,required=True)
    args=parser.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    manifest=json.loads((ROOT/"app/content/journalism-innovation-final-photo-preview-20261208.json").read_text())
    if manifest["revision"]!="20261208-final-journalism-digital-skills-preview-v1" or manifest["status"]!="source_review_pending_not_published":
        raise ValueError("Unexpected review scope")
    candidates=manifest["candidates"]
    if len(candidates)!=len(EXPECTED) or {c["id"]:c["candidate_opportunity"] for c in candidates}!=EXPECTED:
        raise ValueError("Unexpected candidate inventory")
    report={"public_assignment":False,"visual_review":"pending","records":[],"failures":[]}
    for candidate in candidates:
        try:
            if candidate["articles"] or candidate["opportunities"]:
                raise ValueError("Preview cannot assign public images")
            result=review.prepare(candidate,args.output)
            if not result["source_uploaded"].startswith(candidate["upload_minute"]+":"):
                raise ValueError("Original upload revision changed")
            if not re.fullmatch(r"[0-9a-f]{40}",result["sha1"]):
                raise ValueError("Original source digest missing")
            if candidate.get("sha1") and result["sha1"]!=candidate["sha1"]:
                raise ValueError("Independently reviewed source digest changed")
            if result["credit"].removeprefix("User:").strip().casefold()!=candidate["credit_expected"].casefold():
                raise ValueError("Source author differs")
            if any(result[k].casefold()!=candidate[k].casefold() for k in ("source","license","license_url")):
                raise ValueError("Source identity or rights changed")
            result["visual_review"]="pending"
            result["publication_status"]="not_published"
            report["records"].append(result)
        except Exception as exc:
            report["failures"].append({"id":candidate["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
    (args.output/"source-review.json").write_text(json.dumps(report,indent=2,ensure_ascii=True)+"\n")
    print(json.dumps(report,indent=2,ensure_ascii=True))
    if report["failures"]:
        raise SystemExit("Source/preview review incomplete")
if __name__=="__main__":main()
