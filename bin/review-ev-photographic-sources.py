#!/usr/bin/env python3
"""Read-only source and preview review of the two EV/biofuel header alternatives."""
import argparse, importlib.util, json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
MANIFEST=ROOT/"app/content/ev-photographic-source-review-20261206.json"
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)
def main():
    parser=argparse.ArgumentParser()
    parser.add_argument("--output",type=Path,required=True)
    args=parser.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    data=json.loads(MANIFEST.read_text())
    if data["revision"]!="20261206-ev-source-review-v1" or data["status"]!="source_review_pending_not_published" or data["target"]!="electric-vehicles-biofuels-africa":
        raise ValueError("Unexpected preview scope")
    if {p["id"] for p in data["candidates"]}!={"nairobi-basigo-electric-bus","arlington-biofuel-pumps"} or len(data["candidates"])!=2:
        raise ValueError("Unexpected source inventory")
    report={"target":data["target"],"public_assignment":False,"visual_review":"pending","records":[],"failures":[]}
    for candidate in data["candidates"]:
        try:
            result=review.prepare(candidate,args.output)
            if not result["source_uploaded"].startswith(candidate["upload_minute"]+":"):
                raise ValueError("Source revision changed")
            if candidate.get("sha1") and result["sha1"]!=candidate["sha1"]:
                raise ValueError("Source digest changed")
            if any(result[key].casefold()!=candidate[key].casefold() for key in ("credit","license","license_url","source")):
                raise ValueError("Source identity or reuse license changed")
            result["visual_review"]="pending"
            result["publication_status"]="not_published"
            report["records"].append(result)
        except Exception as exc:
            report["failures"].append({"id":candidate["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
    (args.output/"source-review.json").write_text(json.dumps(report,ensure_ascii=True,indent=2)+"\n")
    print(json.dumps(report,ensure_ascii=True,indent=2))
    if report["failures"]:
        raise SystemExit("Photo source review incomplete")
if __name__=="__main__":
    main()
