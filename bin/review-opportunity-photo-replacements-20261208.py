#!/usr/bin/env python3
"""Review two replacement photo candidates. Never assign public images."""
import argparse, importlib.util, json, re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location("review", ROOT / "bin/review-aurora-each-photos.py")
review = importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)

EXPECTED = {
    "nairobi-kicc-skyline-december-2025": "undp-ieee-genai-for-good-cities-2026",
    "nairobi-civil-society-wiki-human-rights-2024": "au-ecosocc-civil-society-democratic-resilience-book-2026",
}

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, required=True)
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    manifest = json.loads((ROOT / "app/content/opportunity-photo-replacement-preview-20261208.json").read_text())
    if manifest["revision"] != "20261208-opportunity-photo-replacement-preview-v1" or manifest["status"] != "source_review_pending_not_published":
        raise ValueError("Unexpected manifest scope")
    candidates = manifest["candidates"]
    if len(candidates) != len(EXPECTED) or {c["id"]: c["candidate_opportunity"] for c in candidates} != EXPECTED:
        raise ValueError("Candidate inventory changed")
    report = {"public_assignment": False, "visual_review": "pending", "records": [], "failures": []}
    for c in candidates:
        try:
            if c["opportunities"] or c["articles"]:
                raise ValueError("Preview cannot assign a public photo")
            p = review.prepare(c, args.output)
            if not p["source_uploaded"].startswith(c["upload_minute"] + ":"):
                raise ValueError("Original upload revision changed")
            if not re.fullmatch(r"[0-9a-f]{40}", p["sha1"]):
                raise ValueError("Missing verified source digest")
            if c["sha1"] and p["sha1"] != c["sha1"]:
                raise ValueError("Pinned source digest changed")
            if p["credit"].removeprefix("User:").strip().casefold() != c["credit_expected"].casefold():
                raise ValueError("Source creator changed")
            if any(p[k].casefold() != c[k].casefold() for k in ("source", "license", "license_url")):
                raise ValueError("Source identity or reuse rights changed")
            p["visual_review"] = "pending"
            p["publication_status"] = "not_published"
            report["records"].append(p)
        except Exception as exc:
            report["failures"].append({"id": c["id"], "reason": type(exc).__name__ + ": " + str(exc)[:500]})
    (args.output / "source-review.json").write_text(json.dumps(report, indent=2, ensure_ascii=True) + "\n")
    print(json.dumps(report, indent=2, ensure_ascii=True))
    if report["failures"]:
        raise SystemExit("One or more source checks failed")

if __name__ == "__main__":
    main()
