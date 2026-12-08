#!/usr/bin/env python3
"""Package only the exact visually accepted, source-reviewed photo artifact into a review PR."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
EXPECTED_RUN=47998129815
EXPECTED_HEAD="f39bc5a16d011b0aca5826111dbc1b2455fcc61b"
EXPECTED_ARTIFACT=16139942102
EXPECTED_DIGEST="99f538b9ef3b65d4869334ddf36edec15834c37bea70f4fb251e15c0352ef5f8"
CATALOG_REVISION="20261208-journalism-innovation-v1"
MANIFEST_PATH=ROOT/"app/content/journalism-innovation-final-photo-preview-20261208.json"
VISUAL_PATH=ROOT/"app/content/journalism-innovation-final-photo-visual-review-20261208.json"
IDS=("tanzania-photographers-at-work-2016","bida-poly-building-tech-lab-2021")
def sha(data):return hashlib.sha256(data).hexdigest()
def jpeg_size(path):
    code='$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];'
    r=subprocess.run(["php","-r",code,str(path)],capture_output=True,text=True,check=True)
    return tuple(map(int,r.stdout.split("x")))
def replace_once(path,old,new):
    text=path.read_text()
    if text.count(old)!=1:raise ValueError("Unexpected patch anchor in "+str(path))
    path.write_text(text.replace(old,new))
def main():
    ap=argparse.ArgumentParser()
    ap.add_argument("--artifact-dir",type=Path,required=True)
    ap.add_argument("--output-dir",type=Path,required=True)
    ap.add_argument("--run-id",type=int,required=True)
    ap.add_argument("--artifact-id",type=int,required=True)
    ap.add_argument("--artifact-sha256",required=True)
    args=ap.parse_args()
    if (args.run_id,args.artifact_id,args.artifact_sha256)!=(EXPECTED_RUN,EXPECTED_ARTIFACT,EXPECTED_DIGEST):
        raise ValueError("Source review run or immutable artifact digest is not approved")
    manifest=json.loads(MANIFEST_PATH.read_text())
    visual=json.loads(VISUAL_PATH.read_text())
    review=json.loads((args.artifact_dir/"source-review.json").read_text())
    if manifest.get("revision")!="20261208-final-journalism-digital-skills-preview-v2" or manifest.get("status")!="source_review_pending_not_published":
        raise ValueError("Unexpected source manifest revision")
    if visual.get("revision")!="20261208-journalism-innovation-visual-v1" or visual.get("status")!="accepted_for_contextual_assignment_pending_asset_release" or visual.get("public_assignment") is not False:
        raise ValueError("Visual acceptance or publication gate changed")
    if visual.get("asset_release_requested") is not True or visual.get("asset_release_request_id")!="photo-context-20261208-01":
        raise ValueError("Exact owner-directed asset release request is missing")
    source=visual["source_review"]
    if source!={"run_id":EXPECTED_RUN,"head_sha":EXPECTED_HEAD,"artifact_id":EXPECTED_ARTIFACT,"artifact_sha256":EXPECTED_DIGEST,"artifact_name":"journalism-innovation-final-photo-preview-review"}:
        raise ValueError("Visual review is not bound to the exact source-review artifact")
    if review.get("public_assignment") is not False or review.get("failures") or len(review.get("records",[]))!=2:
        raise ValueError("Source review is incomplete or has a public assignment")
    by_id={r["id"]:r for r in review["records"]}
    candidates={r["id"]:r for r in manifest["candidates"]}
    decisions={r["id"]:r for r in visual["decisions"]}
    if set(by_id)!=set(IDS) or set(candidates)!=set(IDS) or set(decisions)!=set(IDS):
        raise ValueError("Candidate inventory changed")
    args.output_dir.mkdir(parents=True,exist_ok=True)
    asset_dir=args.output_dir/"assets/images/editorial-photos-journalism-innovation"
    asset_dir.mkdir(parents=True,exist_ok=True)
    catalog={"revision":CATALOG_REVISION,"photos":[]}
    proof={"revision":CATALOG_REVISION,"source_review":{"run_id":EXPECTED_RUN,"artifact_id":EXPECTED_ARTIFACT,"artifact_sha256":EXPECTED_DIGEST,"head_sha":EXPECTED_HEAD},"visual_review_revision":visual["revision"],"photos":[]}
    for photo_id in IDS:
        candidate=candidates[photo_id]
        record=by_id[photo_id]
        decision=decisions[photo_id]
        if decision.get("visual_review")!="accepted_contextual" or decision.get("scope")!="opportunities" or decision.get("slug")!=candidate.get("candidate_opportunity"):
            raise ValueError("Visual decision does not match exact candidate")
        if decision.get("caption")!=candidate.get("caption") or decision.get("alt")!=candidate.get("alt"):
            raise ValueError("Approved caption or alternative text changed")
        if record["sha1"]!=decision["source_sha1"] or (candidate.get("sha1") and record["sha1"]!=candidate["sha1"]) or not record["source_uploaded"].startswith(candidate["upload_minute"]+":"):
            raise ValueError("Original source identity or upload revision changed")
        if (record["width"],record["height"])!=(candidate["width"],candidate["height"]):
            raise ValueError("Original source geometry changed")
        for key in ("source","license","license_url"):
            if record.get(key)!=candidate.get(key):
                raise ValueError("Source attribution or rights changed: "+key)
        if record.get("credit")!=candidate.get("credit_expected"):
            raise ValueError("Source author differs from the reviewed manifest")
        if record["license"]!="CC BY-SA 4.0" or record["opportunities"] or record["articles"] or record["publication_status"]!="not_published":
            raise ValueError("Source-review artifact contains an unapproved licence or assignment")
        decision_files={f["name"]:f for f in decision["files"]}
        record_files={f["name"]:f for f in record["files"]}
        if set(decision_files)!=set(record_files) or len(record_files)!=2:
            raise ValueError("Responsive file inventory changed")
        packaged_files=[]
        for suffix,dimensions in ((".jpg",(1200,630)),("-small.jpg",(640,336))):
            name=photo_id+suffix
            if name not in decision_files or name not in record_files:
                raise ValueError("Missing reviewed responsive variant")
            source_file=args.artifact_dir/name
            if not source_file.is_file():
                raise ValueError("Missing artifact image "+name)
            data=source_file.read_bytes()
            expected=record_files[name]
            if sha(data)!=expected["sha256"] or sha(data)!=decision_files[name]["sha256"] or len(data)!=expected["bytes"] or jpeg_size(source_file)!=dimensions:
                raise ValueError("Exact visually reviewed image bytes or dimensions changed: "+name)
            destination_name=photo_id+"-"+CATALOG_REVISION+suffix
            shutil.copyfile(source_file,asset_dir/destination_name)
            packaged_files.append({"name":destination_name,"bytes":len(data),"sha256":sha(data)})
        catalog["photos"].append({"id":photo_id,"file":candidate["file"],"width":candidate["width"],"height":candidate["height"],"sha1":record["sha1"],"source":record["source"],"credit":record["credit"],"license":record["license"],"license_url":record["license_url"],"caption":decision["caption"],"alt":decision["alt"],"opportunities":[decision["slug"]],"articles":[]})
        proof["photos"].append({"id":photo_id,"source":record["source"],"source_sha1":record["sha1"],"credit":record["credit"],"license":record["license"],"license_url":record["license_url"],"files":packaged_files})
    catalog_path=args.output_dir/"app/content/editorial-photo-journalism-innovation-20261208.json"
    catalog_path.parent.mkdir(parents=True,exist_ok=True)
    catalog_path.write_text(json.dumps(catalog,indent=2,ensure_ascii=True)+"\n")
    (asset_dir/"provenance.json").write_text(json.dumps(proof,indent=2,ensure_ascii=True)+"\n")
    for source_path,destination in [(ROOT/"bin/verify-editorial-photo-journalism-innovation.py",args.output_dir/"bin/verify-editorial-photo-journalism-innovation.py"),(ROOT/"app/editorial_photos.php",args.output_dir/"app/editorial_photos.php"),(ROOT/"tests/editorial_photos_test.php",args.output_dir/"tests/editorial_photos_test.php")]:
        destination.parent.mkdir(parents=True,exist_ok=True)
        shutil.copyfile(source_path,destination)
    runtime=args.output_dir/"app/editorial_photos.php"
    anchor="        'editorial-photos-policy'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-policy-20261207.json'),true,64,JSON_THROW_ON_ERROR)"
    replace_once(runtime,anchor,anchor+",\n        'editorial-photos-journalism-innovation'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-journalism-innovation-20261208.json'),true,64,JSON_THROW_ON_ERROR),")
    tests=args.output_dir/"tests/editorial_photos_test.php"
    replace_once(tests,"ensure($photoCount===45,'All fourteen immutable photo catalogues must be verified');","ensure($photoCount===47,'All fifteen immutable photo catalogues must be verified');")
    replace_once(tests,"ensure(ep_photo('young-africa-innovates-nigeria-cohort-2-2026','opportunities')===null,'Withhold the separately branded workshop photograph.');","$yai=ep_photo('young-africa-innovates-nigeria-cohort-2-2026','opportunities');\nensure($yai!==null&&$yai['photo_id']==='bida-poly-building-tech-lab-2021'&&$yai['real_photo']&&!$yai['illustration']&&str_contains($yai['caption'],'not a Young Africa Innovates participant'),'YAI receives only the reviewed contextual Nigerian technical-lab photo.');\nensure(str_contains(ep_credit($yai),'/photo-credits#photo-bida-poly-building-tech-lab-2021'),'YAI image uses the local source-credit index.');\n$pulitzer=ep_photo('pulitzer-africa-reporting','opportunities');\nensure($pulitzer!==null&&$pulitzer['photo_id']==='tanzania-photographers-at-work-2016'&&$pulitzer['real_photo']&&!$pulitzer['illustration']&&str_contains($pulitzer['caption'],'no Pulitzer Center grant'),'Pulitzer listing receives only the reviewed contextual photojournalism image.');\nensure(str_contains(ep_credit($pulitzer),'/photo-credits#photo-tanzania-photographers-at-work-2016'),'Pulitzer image uses the local source-credit index.');")
    print(json.dumps({"catalogue_photos":len(catalog["photos"]),"asset_files":sum(len(x["files"]) for x in proof["photos"]),"source_review_run":EXPECTED_RUN,"visual_review":visual["revision"],"public_release":"requires separate PR and production acceptance"},indent=2))
if __name__=="__main__":
    main()
