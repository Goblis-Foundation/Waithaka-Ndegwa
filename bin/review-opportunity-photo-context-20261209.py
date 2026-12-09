#!/usr/bin/env python3
"""Source-check and render four contextual opportunity-photo candidates; no public assignment."""
import argparse, importlib.util, json, re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("review", ROOT / "bin/review-aurora-each-photos.py")
review = importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)

EXPECTED = {
    "limassol-skyline-2024": "cyprusaid-university-limassol-scholarships-2026-2027",
    "drissa-traore-human-rights-conference-2021": "front-line-protection",
    "saspol-caves-ladakh-2021": "prince-claus-relief",
    "usip-youth-peacebuilders-dialogue-2016": "unaoc-generation-dialogue-young-peacebuilders-2027",
}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    manifest = json.loads((ROOT / "app/content/opportunity-photo-context-preview-20261209.json").read_text())
    if manifest["revision"] != "20261209-opportunity-photo-context-preview-v1" or manifest["status"] != "source_review_pending_not_published":
        raise ValueError("Unexpected manifest revision or status")
    candidates = manifest["candidates"]
    if len(candidates) != len(EXPECTED) or {c["id"]: c["candidate_opportunity"] for c in candidates} != EXPECTED:
        raise ValueError("Candidate inventory changed")
    report = {"revision": manifest["revision"], "public_assignment": False, "visual_review": "pending", "records": [], "failures": []}
    for candidate in candidates:
        try:
            if candidate["opportunities"] or candidate["articles"]:
                raise ValueError("Preview candidates cannot be assigned to public pages")
            result = review.prepare(candidate, args.output)
            if candidate.get("upload_minute") and not result["source_uploaded"].startswith(candidate["upload_minute"] + ":"):
                raise ValueError("Original upload revision changed")
            if not re.fullmatch(r"[0-9a-f]{40}", result["sha1"]):
                raise ValueError("Missing original source SHA-1")
            if candidate.get("sha1") and result["sha1"] != candidate["sha1"]:
                raise ValueError("Pinned original source SHA-1 changed")
            if candidate.get("credit_expected") and result["credit"].removeprefix("User:").strip().casefold() != candidate["credit_expected"].casefold():
                raise ValueError("Source author or credit changed")
            for key in ("source", "license", "license_url"):
                if result[key].casefold() != candidate[key].casefold():
                    raise ValueError("Source identity or reuse rights changed for " + key + ": " + repr(result[key]) + " != " + repr(candidate[key]))
            result["visual_review"] = "pending"
            result["publication_status"] = "not_published"
            report["records"].append(result)
        except Exception as exc:
            report["failures"].append({"id": candidate["id"], "reason": type(exc).__name__ + ": " + str(exc)[:500]})
    (args.output / "source-review.json").write_text(json.dumps(report, indent=2, ensure_ascii=True) + "\n")
    print(json.dumps(report, indent=2, ensure_ascii=True))
    if report["failures"]:
        raise SystemExit("One or more source checks failed")

if __name__ == "__main__":
    main()
