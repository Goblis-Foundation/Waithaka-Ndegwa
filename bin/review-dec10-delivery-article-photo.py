#!/usr/bin/env python3
"""Read-only, exact source and responsive preview for the 10 December article."""
import argparse, importlib.util, json, re
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
spec=importlib.util.spec_from_file_location("review",ROOT/"bin/review-aurora-each-photos.py")
review=importlib.util.module_from_spec(spec);spec.loader.exec_module(review)
def main():
    ap=argparse.ArgumentParser();ap.add_argument("--output",type=Path,required=True);args=ap.parse_args()
    args.output.mkdir(parents=True,exist_ok=True)
    manifest=json.loads((ROOT/"app/content/dec10-delivery-article-photo-preview.json").read_text())
    assert manifest["revision"]=="20261210-delivery-article-photo-preview-v1" and manifest["status"]=="source_review_pending_not_published"
    assert len(manifest["candidates"])==1 and manifest["article_readback"]["body_sha256"]=="7ff52f8cc724f8fba71b97486a6d2b6e66156a4adc4b2fbd186b90cd03a71255"
    c=manifest["candidates"][0]
    assert c["id"]=="lodwar-mothers-greenhouse-2011" and c["candidate_article"]=="social-enterprise-s-next-test-turning-commitments-into-delivery" and not c["articles"] and not c["opportunities"]
    result=review.prepare(c,args.output)
    for key in ("file","sha1","source","license","license_url","width","height"):
        if result[key]!=c[key]:raise ValueError("Reviewed source changed: "+key)
    if not result["source_uploaded"].startswith(c["upload_minute"]+":"):raise ValueError("Original upload changed")
    if c["credit_expected"] not in result["description"] or "Lodwar" not in result["description"]:
        raise ValueError("Required creator credit or exact location absent from source description")
    if not ("DFID" in result["credit"] or "Department for International Development" in result["credit"]):
        raise ValueError("Unexpected source creator metadata")
    result["source_creator_metadata"]=result["credit"]
    result["credit"]=c["credit_expected"]
    result["visual_review"]="pending";result["publication_status"]="not_published"
    report={"revision":manifest["revision"],"public_assignment":False,"article_readback":manifest["article_readback"],"records":[result],"failures":[]}
    (args.output/"source-review.json").write_text(json.dumps(report,ensure_ascii=False,indent=2)+"\n")
    print(json.dumps(report,ensure_ascii=False,indent=2))
if __name__=="__main__":main()
