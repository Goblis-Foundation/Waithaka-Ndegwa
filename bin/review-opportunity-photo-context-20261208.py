#!/usr/bin/env python3
"""Source-check and render four contextual opportunity-photo candidates; no public assignment."""
import argparse,importlib.util,json,re
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec);spec.loader.exec_module(review)
EXPECTED={
 "ghana-youth-association-meeting-2022":"au-ecosocc-civil-society-democratic-resilience-book-2026",
 "kaduna-interfaith-peace-dialogue-2022":"unaoc-generation-dialogue-young-peacebuilders-2027",
 "malawi-local-sorghum-variety-2010":"malawi-drsh-flexible-seed-grants",
 "nairobi-cbd-skyline-uhuru-park-2020":"undp-ieee-genai-for-good-cities-2026",
}
def main():
 ap=argparse.ArgumentParser(description=__doc__);ap.add_argument("--output",type=Path,required=True);args=ap.parse_args();args.output.mkdir(parents=True,exist_ok=True)
 manifest=json.loads((ROOT/"app/content/opportunity-photo-context-preview-20261208.json").read_text())
 if manifest["revision"]!="20261208-opportunity-photo-context-preview-v1" or manifest["status"]!="source_review_pending_not_published":raise ValueError("Unexpected review scope")
 candidates=manifest["candidates"]
 if len(candidates)!=len(EXPECTED) or {x["id"]:x["candidate_opportunity"] for x in candidates}!=EXPECTED:raise ValueError("Candidate inventory changed")
 report={"public_assignment":False,"visual_review":"pending","records":[],"failures":[]}
 for candidate in candidates:
  try:
   if candidate["opportunities"] or candidate["articles"]:raise ValueError("Preview cannot assign public images")
   result=review.prepare(candidate,args.output)
   if candidate.get("upload_minute") and not result["source_uploaded"].startswith(candidate["upload_minute"]+":"):raise ValueError("Original upload revision changed")
   if not re.fullmatch(r"[0-9a-f]{40}",result["sha1"]):raise ValueError("Original source digest missing")
   if candidate.get("sha1") and result["sha1"]!=candidate["sha1"]:raise ValueError("Pinned original digest changed")
   if candidate.get("credit_expected") and result["credit"].removeprefix("User:").strip().casefold()!=candidate["credit_expected"].casefold():raise ValueError("Source author differs")
   if any(result[k].casefold()!=candidate[k].casefold() for k in ("source","license","license_url")):raise ValueError("Source identity or reuse rights changed")
   result["visual_review"]="pending";result["publication_status"]="not_published";report["records"].append(result)
  except Exception as exc:report["failures"].append({"id":candidate["id"],"reason":type(exc).__name__+": "+str(exc)[:500]})
 (args.output/"source-review.json").write_text(json.dumps(report,indent=2,ensure_ascii=True)+"\n")
 print(json.dumps(report,indent=2,ensure_ascii=True))
 if report["failures"]:raise SystemExit("One or more source checks failed")
if __name__=="__main__":main()
