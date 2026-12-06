#!/usr/bin/env python3
"""Prepare source-pinned, non-public preview artifacts for institutional photographs."""
from __future__ import annotations
import argparse
import hashlib
import importlib.util
import json
import re
import subprocess
import tempfile
import urllib.parse
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
MANIFEST = ROOT / "app/content/editorial-photo-source-candidates-20261206.json"
spec = importlib.util.spec_from_file_location("photo_review", ROOT / "bin/review-aurora-each-photos.py")
review = importlib.util.module_from_spec(spec)
spec.loader.exec_module(review)

def load_candidates():
    data = json.loads(MANIFEST.read_text())
    if data["revision"] != "20261206-institutional-review-v1" or data["status"] != "source_metadata_reviewed_not_public":
        raise ValueError("Unexpected candidate scope")
    rows = data["candidates"]
    if len(rows) != 3 or len({p["id"] for p in rows}) != len(rows):
        raise ValueError("Candidate count or identity differs")
    opportunities = [slug for p in rows for slug in p["opportunities"]]
    if len(opportunities) != 4 or len(set(opportunities)) != 4:
        raise ValueError("Unexpected opportunity targets")
    for p in rows:
        if not re.fullmatch(r"[a-z0-9-]+", p["id"]) or not re.fullmatch(r"[0-9a-f]{40}", p["sha1"]):
            raise ValueError("Invalid source identity")
        if p["license_url"] != review.ALLOWED.get(p["license"]) or not p["caption"] or not p["credit"]:
            raise ValueError("Missing reviewed rights or contextual caption")
        expected = "https://commons.wikimedia.org/wiki/File:" + urllib.parse.quote(p["file"].replace(" ", "_"))
        if p["source"] != expected or not all(re.fullmatch(r"[a-z0-9-]+", slug) for slug in p["opportunities"]):
            raise ValueError("Unexpected source page or opportunity")
    return rows

def prepare(candidate, output):
    p = dict(candidate)
    params = urllib.parse.urlencode(dict(
        action="query", format="json", formatversion="2", prop="imageinfo",
        iiprop="timestamp|size|sha1|mime|extmetadata",
        iiextmetadatafilter="Artist|Credit|LicenseShortName|LicenseUrl|ImageDescription|AttributionRequired|Copyrighted",
        titles="File:" + p["file"], iilimit="1"))
    raw = review.compiler.get("https://commons.wikimedia.org/w/api.php?" + params, "commons.wikimedia.org", 200000)
    pages = json.loads(raw)["query"]["pages"]
    if len(pages) != 1 or pages[0].get("title") != "File:" + p["file"]:
        raise ValueError("Exact Commons source title changed")
    info = pages[0]["imageinfo"][0]
    if (info["width"], info["height"], info["size"], info["mime"]) != (p["width"], p["height"], p["bytes"], "image/jpeg"):
        raise ValueError("Reviewed source geometry, size or MIME differs")
    if review.compiler.sha1_hex(info["sha1"]) != p["sha1"] or not info["timestamp"].startswith(p["upload_minute"] + ":"):
        raise ValueError("Original source revision changed")
    meta = info["extmetadata"]
    credit = review.field(meta, "Artist") or review.field(meta, "Credit")
    license = review.field(meta, "LicenseShortName")
    license_url = review.field(meta, "LicenseUrl")
    if credit.casefold() != p["credit"].casefold() or license != p["license"] or license_url.replace("http://", "https://").rstrip("/") != p["license_url"].rstrip("/"):
        raise ValueError("Source attribution or reuse license differs")
    original, digest = review.compiler.resolve(p)
    if digest != p["sha1"] or len(original) != p["bytes"]:
        raise ValueError("Pinned source bytes differ")
    with tempfile.TemporaryDirectory(prefix="institutional-photo-preview-") as td:
        src = Path(td) / "source.jpg"
        src.write_bytes(original)
        subprocess.run(["php", str(ROOT / "bin/render-editorial-photo.php"), str(src), str(output / p["id"]), str(p["width"]), str(p["height"])], check=True)
    p["source_metadata_rechecked"] = True
    p["visual_review"] = "pending"
    p["publication_status"] = "not_published"
    p["files"] = []
    for suffix in (".jpg", "-small.jpg"):
        name = p["id"] + suffix
        content = (output / name).read_bytes()
        if not content.startswith(b"\xff\xd8") or len(content) > 500000:
            raise ValueError("Invalid preview derivative")
        p["files"].append({"name": name, "bytes": len(content), "sha256": hashlib.sha256(content).hexdigest()})
    return p

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", required=True, type=Path)
    args = parser.parse_args()
    args.output.mkdir(parents=True, exist_ok=True)
    report = {"mode": "source_and_preview_review_only", "public_assignment": False, "records": [], "failures": []}
    for p in load_candidates():
        try:
            report["records"].append(prepare(p, args.output))
        except Exception as exc:
            report["failures"].append({"id": p["id"], "reason": type(exc).__name__ + ": " + str(exc)[:500]})
    (args.output / "source-review.json").write_text(json.dumps(report, ensure_ascii=True, indent=2) + "\n")
    print(json.dumps(report, ensure_ascii=True, indent=2))
    if report["failures"]:
        raise SystemExit("Institutional photo source verification incomplete")

if __name__ == "__main__":
    main()
