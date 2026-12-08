#!/usr/bin/env python3
"""Package only the exact independently reviewed Malawi sorghum photo; never publish."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
ID="malawi-local-sorghum-variety-2010"
SLUG="malawi-drsh-flexible-seed-grants"
REV="20261208-malawi-sorghum-v1"
DIRECTORY="editorial-photos-malawi-sorghum"
SOURCE={"run_id":48004337479,"head_sha":"af46e34f41a2d8992fad396e8d558267b8469083","artifact_id":16142262980,"artifact_sha256":"abc014e4daef05c070da039881e109046b901da10436d0e04675d11ce0ffe5d5","artifact_name":"opportunity-photo-context-review"}
SOURCE_SHA1="a3240331259c2b5d1c58473168131550bb2a94fd"
URL="https://commons.wikimedia.org/wiki/File:Local_Malawi_variety_of_sorghum.jpg"
CREDIT="Swathi Sridharan"
LICENSE="CC BY-SA 2.0"
LICENSE_URL="https://creativecommons.org/licenses/by-sa/2.0/"
FILES={ID+".jpg":(1200,630,"b08ad1686993d50bc210aa869942c74a8f18f998bf94963233e26b91b709fcca"),ID+"-small.jpg":(640,336,"37dc3a8eeefe8dfa20fe1e3669a953d72a8fd29a305affc3f35132ee82102edb")}
CAPTION="A local variety of sorghum grown in Malawi, photographed on 27 April 2010. Crop-diversity and seed-systems context; not a photograph of a DRSH grant recipient or funded trial."
ALT="A local variety of sorghum grown in Malawi."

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
    manifest=read(ROOT/"app/content/opportunity-photo-context-preview-20261208.json")
    visual=read(ROOT/"app/content/opportunity-photo-context-visual-review-20261208.json")
    report=read(args.artifact_dir/"source-review.json")
    need(manifest["revision"]=="20261208-opportunity-photo-context-preview-v2" and manifest["status"]=="source_review_pending_not_published","Manifest revision changed")
    need(visual["revision"]=="20261208-opportunity-photo-context-visual-review-v1" and visual["source_review"]==SOURCE and visual["public_assignment"] is False,"Visual evidence changed")
    need(report["public_assignment"] is False and not report["failures"],"Incomplete source review")
    candidates={x["id"]:x for x in manifest["candidates"]}
    decisions={x["id"]:x for x in visual["decisions"]}
    reviewed={x["id"]:x for x in report["records"]}
    need(len(candidates)==len(decisions)==len(reviewed)==2 and set(candidates)==set(decisions)==set(reviewed)=={ID,"nairobi-skyline-uhuru-park-2009"},"Unexpected source inventory")
    need(decisions["nairobi-skyline-uhuru-park-2009"]["visual_review"]=="rejected","Reject record changed")
    c,d,r=candidates[ID],decisions[ID],reviewed[ID]
    need(d["visual_review"]=="accepted_contextual_pending_asset_release" and d["scope"]=="opportunities" and d["slug"]==c["candidate_opportunity"]==SLUG,"Wrong visual decision")
    need(d["source_sha1"]==r["sha1"]==SOURCE_SHA1 and r["source_uploaded"].startswith("2010-11-30T10:05:") and (r["width"],r["height"])==(5184,3456),"Original bytes or upload revision changed")
    need(c["file"]=="Local Malawi variety of sorghum.jpg" and c["credit_expected"]==CREDIT and r["credit"].removeprefix("User:").strip().casefold()==CREDIT.casefold(),"Source attribution changed")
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
    meta={"id":ID,"file":c["file"],"width":5184,"height":3456,"sha1":SOURCE_SHA1,"source":URL,"credit":CREDIT,"license":LICENSE,"license_url":LICENSE_URL,"caption":CAPTION,"alt":ALT,"opportunities":[SLUG],"articles":[]}
    write(out/"app/content/editorial-photo-malawi-sorghum-20261208.json",{"revision":REV,"photos":[meta]})
    write(asset/"provenance.json",{"revision":REV,"source_review":SOURCE,"visual_review_revision":visual["revision"],"photos":[{"id":ID,"source":URL,"source_sha1":SOURCE_SHA1,"credit":CREDIT,"license":LICENSE,"license_url":LICENSE_URL,"files":files}]})
    for rel in ["app/editorial_photos.php","tests/editorial_photos_test.php"]:
        dest=out/rel;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(ROOT/rel,dest)
    runtime=out/"app/editorial_photos.php"
    anchor="        'editorial-photos-journalism-innovation'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-journalism-innovation-20261208.json'),true,64,JSON_THROW_ON_ERROR),"
    change(runtime,anchor,anchor+"\n        'editorial-photos-malawi-sorghum'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-malawi-sorghum-20261208.json'),true,64,JSON_THROW_ON_ERROR),")
    test=out/"tests/editorial_photos_test.php"
    change(test,"ensure($photoCount===47,'All fifteen immutable photo catalogues must be verified');","ensure($photoCount===48,'All sixteen immutable photo catalogues must be verified');\n$malawi=ep_photo('malawi-drsh-flexible-seed-grants','opportunities');\nensure($malawi!==null&&$malawi['photo_id']==='malawi-local-sorghum-variety-2010'&&$malawi['license']==='CC BY-SA 2.0'&&str_contains($malawi['caption'],'not a photograph of a DRSH grant recipient'),'Exact reviewed crop context only');\nensure(str_contains(ep_credit($malawi),'/photo-credits#photo-malawi-local-sorghum-variety-2010'),'Original attribution retained in local index');")
    print("PASS: exact source/visual evidence and two reviewed Malawi JPEGs; separate asset PR and live verification required.")

if __name__=="__main__":main()
