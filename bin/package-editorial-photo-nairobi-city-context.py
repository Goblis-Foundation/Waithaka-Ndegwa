#!/usr/bin/env python3
"""Package only the exact independently reviewed Nairobi city photo; never publish."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
ID="nairobi-kicc-skyline-december-2025"
SLUG="undp-ieee-genai-for-good-cities-2026"
REV="20261209-nairobi-city-context-v1"
DIRECTORY="editorial-photos-nairobi-city-context"
SOURCE={"run_id":48098158283,"head_sha":"e61600d670458ee65c79b86438dc76a1ab668c8e","artifact_id":16184831746,"artifact_sha256":"205e25734f9e48a350f58618eff31d99f42ea4c5d7f62ba64a8887c6de6bf3a6","artifact_name":"opportunity-photo-replacements"}
SOURCE_SHA1="185c9afadf755f1878440c2fe1e91388b21de9df"
URL="https://commons.wikimedia.org/wiki/File:Nairobi_city_skyline_at_dawn_2025.jpg"
CREDIT="Clinton Nyabuto"
LICENSE="CC BY-SA 4.0"
LICENSE_URL="https://creativecommons.org/licenses/by-sa/4.0/"
FILES={ID+".jpg":(1200,630,"3b508dc36de81fce4271d23b5729e229e34c575fd14731a391fce836e92e2d61"),ID+"-small.jpg":(640,336,"59592964e25888e9eb4d9d4bb16e06fa7d2cc41f0e09784482f48b30f971a27d")}
CAPTION="Nairobi skyline viewed from the KICC building on 12 December 2025. Contextual urban photograph, not an image of an UNDP–IEEE GenAI for Good project or deployment."
ALT="Nairobi skyline viewed from the KICC building at dawn."

def need(ok,why):
    if not ok: raise ValueError(why)
def size(path):
    s=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(path)],capture_output=True,text=True,check=True)
    return tuple(map(int,s.stdout.split("x")))
def digest(data):return hashlib.sha256(data).hexdigest()
def read(p):return json.loads(p.read_text())
def write(p,obj):
    p.parent.mkdir(parents=True,exist_ok=True)
    p.write_text(json.dumps(obj,indent=2,ensure_ascii=True)+"\n")
def change(path,old,new):
    text=path.read_text();need(text.count(old)==1,"Unexpected exact patch anchor: "+str(path))
    path.write_text(text.replace(old,new))

def main():
    ap=argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--artifact-dir",type=Path,required=True)
    ap.add_argument("--output-dir",type=Path,required=True)
    args=ap.parse_args()
    manifest=read(ROOT/"app/content/opportunity-photo-replacement-preview-20261208.json")
    visual=read(ROOT/"app/content/opportunity-photo-replacement-visual-review-20261209.json")
    report=read(args.artifact_dir/"source-review.json")
    need(manifest["revision"]=="20261208-opportunity-photo-replacement-preview-v1" and manifest["status"]=="source_review_pending_not_published","Manifest revision changed")
    need(visual["revision"]=="20261209-opportunity-photo-replacement-visual-review-v1" and visual["source_review"]==SOURCE and visual["public_assignment"] is False,"Visual evidence changed")
    need(report["public_assignment"] is False and not report["failures"],"Incomplete source review")
    candidates={x["id"]:x for x in manifest["candidates"]}
    decisions={x["id"]:x for x in visual["decisions"]}
    reviewed={x["id"]:x for x in report["records"]}
    need(len(candidates)==len(decisions)==len(reviewed)==2 and set(candidates)==set(decisions)==set(reviewed)=={ID,"nairobi-civil-society-wiki-human-rights-2024"},"Unexpected source inventory")
    need(decisions["nairobi-civil-society-wiki-human-rights-2024"]["visual_review"]=="rejected","Reject record changed")
    c,d,r=candidates[ID],decisions[ID],reviewed[ID]
    need(d["visual_review"]=="accepted_contextual_pending_asset_release" and d["scope"]=="opportunities" and d["slug"]==c["candidate_opportunity"]==SLUG,"Wrong visual decision")
    need(d["source_sha1"]==r["sha1"]==SOURCE_SHA1 and r["source_uploaded"].startswith("2026-02-03T09:16:") and (r["width"],r["height"])==(4096,3072),"Original bytes or upload revision changed")
    need(c["file"]=="Nairobi city skyline at dawn 2025.jpg" and c["credit_expected"]==CREDIT and r["credit"].removeprefix("User:").strip().casefold()==CREDIT.casefold(),"Source attribution changed")
    need(c["source"]==r["source"]==URL and c["license"]==r["license"]==LICENSE and c["license_url"]==r["license_url"]==LICENSE_URL,"Source rights changed")
    need(c["caption"]==d["caption"]==CAPTION and c["alt"]==d["alt"]==ALT,"Reviewed caption changed")
    need(not c["articles"] and not c["opportunities"] and not r["articles"] and not r["opportunities"] and r["publication_status"]=="not_published","Candidate already assigned")
    vf={x["name"]:x for x in d["files"]};rf={x["name"]:x for x in r["files"]}
    need(set(vf)==set(rf)==set(FILES),"Responsive file inventory changed")
    out=args.output_dir
    asset=out/"assets/images"/DIRECTORY
    asset.mkdir(parents=True,exist_ok=True)
    files=[]
    for name,(w,h,expected) in FILES.items():
        p=args.artifact_dir/name
        need(p.is_file() and not p.is_symlink(),"Invalid source derivative")
        data=p.read_bytes()
        need(0<len(data)<=500000 and len(data)==rf[name]["bytes"] and digest(data)==rf[name]["sha256"]==vf[name]["sha256"]==expected and size(p)==(w,h),"Reviewed image bytes or dimensions changed")
        dest=ID+"-"+REV+("-small.jpg" if name.endswith("-small.jpg") else ".jpg")
        (asset/dest).write_bytes(data);files.append({"name":dest,"bytes":len(data),"sha256":expected})
    meta={"id":ID,"file":c["file"],"width":4096,"height":3072,"sha1":SOURCE_SHA1,"source":URL,"credit":CREDIT,"license":LICENSE,"license_url":LICENSE_URL,"caption":CAPTION,"alt":ALT,"opportunities":[SLUG],"articles":[]}
    write(out/"app/content/editorial-photo-nairobi-city-context-20261209.json",{"revision":REV,"photos":[meta]})
    write(asset/"provenance.json",{"revision":REV,"source_review":SOURCE,"visual_review_revision":visual["revision"],"photos":[{"id":ID,"source":URL,"source_sha1":SOURCE_SHA1,"credit":CREDIT,"license":LICENSE,"license_url":LICENSE_URL,"files":files}]})
    for rel in ["app/editorial_photos.php","tests/editorial_photos_test.php","deploy/aws/audit_live_editorial_catalogue.py","tests/live_editorial_catalogue_test.py"]:
        dest=out/rel;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(ROOT/rel,dest)
    runtime=out/"app/editorial_photos.php"
    anchor="        'editorial-photos-malawi-sorghum'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-malawi-sorghum-20261208.json'),true,64,JSON_THROW_ON_ERROR),"
    change(runtime,anchor,anchor+"\n        'editorial-photos-nairobi-city-context'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-nairobi-city-context-20261209.json'),true,64,JSON_THROW_ON_ERROR),")
    test=out/"tests/editorial_photos_test.php"
    change(test,"ensure($photoCount===48,'All sixteen immutable photo catalogues must be verified');","ensure($photoCount===49,'All seventeen immutable photo catalogues must be verified');\n$nairobi=ep_photo('undp-ieee-genai-for-good-cities-2026','opportunities');\nensure($nairobi!==null&&$nairobi['photo_id']==='nairobi-kicc-skyline-december-2025'&&$nairobi['license']==='CC BY-SA 4.0'&&str_contains($nairobi['caption'],'not an image of an UNDP'), 'Contextual city photograph only');\nensure(str_contains(ep_credit($nairobi),'/photo-credits#photo-nairobi-kicc-skyline-december-2025'),'Original attribution retained in local index');\nensure(ep_photo('au-ecosocc-civil-society-democratic-resilience-book-2026','opportunities')===null,'Rejected unrelated branded photo remains unassigned');")
    audit=out/"deploy/aws/audit_live_editorial_catalogue.py"
    change(audit,'("editorial-photo-malawi-sorghum-20261208.json","editorial-photos-malawi-sorghum")):', '("editorial-photo-malawi-sorghum-20261208.json","editorial-photos-malawi-sorghum"),("editorial-photo-nairobi-city-context-20261209.json","editorial-photos-nairobi-city-context")):')
    audit_test=out/"tests/live_editorial_catalogue_test.py"
    anchor='"/opportunities/malawi-drsh-flexible-seed-grants":("malawi-local-sorghum-variety-2010","b08ad1686993d50bc210aa869942c74a8f18f998bf94963233e26b91b709fcca","37dc3a8eeefe8dfa20fe1e3669a953d72a8fd29a305affc3f35132ee82102edb","editorial-photos-malawi-sorghum")'
    change(audit_test,anchor,anchor+',\n            "/opportunities/undp-ieee-genai-for-good-cities-2026":("nairobi-kicc-skyline-december-2025","3b508dc36de81fce4271d23b5729e229e34c575fd14731a391fce836e92e2d61","59592964e25888e9eb4d9d4bb16e06fa7d2cc41f0e09784482f48b30f971a27d","editorial-photos-nairobi-city-context")')
    print("PASS: exact source/visual evidence and two reviewed Nairobi JPEGs; separate asset PR and live verification required.")

if __name__=="__main__":main()
