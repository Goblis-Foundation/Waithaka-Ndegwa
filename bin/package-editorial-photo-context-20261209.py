#!/usr/bin/env python3
"""Package four exact visually reviewed contextual photos; never publish directly."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
SOURCE={"run_id":48278797193,"head_sha":"41eff266fb379254edbb401892570abd1aa40ed5","artifact_id":16270559098,"artifact_sha256":"574cc1f3b84840a79160210e2ded5d69918ec49363462d46da42358484625f5e","artifact_name":"opportunity-photo-context-review-20261209"}
REV="20261209-opportunity-context-v1"
RECORDS=[
 {"id":"limassol-skyline-2024","slug":"cyprusaid-university-limassol-scholarships-2026-2027","directory":"editorial-photos-limassol","catalogue":"editorial-photo-limassol-20261209.json","file":"Limassol Skyline.jpg","width":2803,"height":1715,"sha1":"edd2382e477aa6585404677c7635d11551f20280","source":"https://commons.wikimedia.org/wiki/File:Limassol_Skyline.jpg","credit":"Στέφανος Νικολάου","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"The skyline of Limassol, Cyprus, photographed on 29 September 2024. City context only; not a photograph of the University of Limassol campus, the scholarship programme or its recipients.","alt":"The skyline of Limassol, Cyprus, with modern high-rise buildings along the city waterfront.","full":"ada6e32f464f4ae54b2c36a7307647227fa9e38df48682a7d30ad43d831d581a","small":"8d1531f2eb9e29954195dca7e3ff6259e07d7702535ae603b3b7dd1229876bdd"},
 {"id":"drissa-traore-human-rights-conference-2021","slug":"front-line-protection","directory":"editorial-photos-frontline","catalogue":"editorial-photo-frontline-20261209.json","file":"Drissa Traoré - 2021 (51649641189).jpg","width":6048,"height":4024,"sha1":"80c36d73d06dc8702d623ac05f43fe158bd720fc","source":"https://commons.wikimedia.org/wiki/File:Drissa_Traor%C3%A9_-_2021_%2851649641189%29.jpg","credit":"Wayamo Foundation","license":"CC BY-SA 2.0","license_url":"https://creativecommons.org/licenses/by-sa/2.0/","caption":"Drissa Traoré, Secretary General of the International Federation for Human Rights, at a conference on international crimes in West Africa in Dakar, Senegal, on 26 October 2021. Human-rights advocacy context; not a Front Line Defenders grantee or protection recipient.","alt":"Drissa Traoré speaking at a human-rights conference in Dakar, Senegal.","full":"e37a4a4f59057838515729a5c729476c6a92664a8a59be749dca80a256a59c9f","small":"5f1fb62b1964179d2d1d46cd1d85562b32e913708879c428e09248ec2f087459"},
 {"id":"saspol-caves-ladakh-2021","slug":"prince-claus-relief","directory":"editorial-photos-saspol","catalogue":"editorial-photo-saspol-20261209.json","file":"Saspol Caves 03.jpg","width":4240,"height":2832,"sha1":"9d65e58d5c2069d1ec75dc31d80ac4cce4cde40f","source":"https://commons.wikimedia.org/wiki/File:Saspol_Caves_03.jpg","credit":"Deepank Ranka","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"The Saspol cave temples in Ladakh, India, photographed on 8 August 2021. Conservation work at the site received Prince Claus Fund support in 2015; this is historical cultural-heritage context, not a current relief-grant recipient.","alt":"Ancient painted cave temples at Saspol in Ladakh, India.","full":"c47047dd20160918c524fe03f6031901f6ec758a8d39bf1f9a445d1eebce3b29","small":"62525ee15f21126169405143026fe116e74d06baa64e76362ff11ecaecf5047e"},
 {"id":"usip-youth-peacebuilders-dialogue-2016","slug":"unaoc-generation-dialogue-young-peacebuilders-2027","directory":"editorial-photos-usip-youth","catalogue":"editorial-photo-usip-youth-20261209.json","file":"USIP Youth Exchange with His Holiness the Dalai Lama (27132050801).jpg","width":800,"height":534,"sha1":"041d91a7ed4e6b28c89698e573fb280728156dfc","source":"https://commons.wikimedia.org/wiki/File:USIP_Youth_Exchange_with_His_Holiness_the_Dalai_Lama_%2827132050801%29.jpg","credit":"U.S. Institute of Peace","license":"CC BY 2.0","license_url":"https://creativecommons.org/licenses/by/2.0/","caption":"A U.S. Institute of Peace youth exchange with His Holiness the Dalai Lama, photographed in India on 30 April 2016. This is contextual peacebuilding imagery; it is not a UNAOC Generation Dialogue event, participant cohort or grant recipient.","alt":"Young peacebuilders meet with the Dalai Lama during a U.S. Institute of Peace youth exchange in India in 2016.","full":"c7f5b2d6e5d548c7422405202e77b2451a701f84b28570d45141f8b73bfa7ab4","small":"51dfe52af17d9b43a8b90c4572ea2f11c60803c8257c713a569ebda4e56d477b"}
]
def need(ok,why):
    if not ok: raise ValueError(why)
def digest(data): return hashlib.sha256(data).hexdigest()
def read(path): return json.loads(path.read_text())
def write(path,obj):
    path.parent.mkdir(parents=True,exist_ok=True)
    path.write_text(json.dumps(obj,indent=2,ensure_ascii=True)+"\n")
def change(path,old,new):
    text=path.read_text()
    need(text.count(old)==1,"Unexpected exact patch anchor: "+str(path))
    path.write_text(text.replace(old,new))

def size(path):
    result=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(path)],capture_output=True,text=True,check=True)
    return tuple(map(int,result.stdout.split("x")))

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--artifact-dir",type=Path,required=True)
    parser.add_argument("--output-dir",type=Path,required=True)
    args=parser.parse_args()
    manifest=read(ROOT/"app/content/opportunity-photo-context-preview-20261209.json")
    visual=read(ROOT/"app/content/opportunity-photo-context-visual-review-20261209.json")
    report=read(args.artifact_dir/"source-review.json")
    need(manifest["revision"]=="20261209-opportunity-photo-context-preview-v1" and manifest["status"]=="source_review_pending_not_published","Manifest revision changed")
    need(visual["revision"]=="20261209-opportunity-photo-context-visual-review-v1" and visual["source_review"]==SOURCE and visual["public_assignment"] is False,"Visual evidence changed")
    need(report["revision"]==manifest["revision"] and report["public_assignment"] is False and not report["failures"],"Source review incomplete")
    candidates={x["id"]:x for x in manifest["candidates"]}
    decisions={x["id"]:x for x in visual["decisions"]}
    reviewed={x["id"]:x for x in report["records"]}
    expected={x["id"] for x in RECORDS}
    need(len(candidates)==len(decisions)==len(reviewed)==len(RECORDS) and set(candidates)==set(decisions)==set(reviewed)==expected,"Unexpected source inventory")
    out=args.output_dir
    for record in RECORDS:
        ident=record["id"];slug=record["slug"];c=candidates[ident];d=decisions[ident];r=reviewed[ident]
        need(d["visual_review"]=="accepted_contextual_pending_asset_release" and d["scope"]=="opportunities" and d["slug"]==slug,"Visual decision changed for "+ident)
        need(d["source_sha1"]==r["sha1"]==record["sha1"] and (r["width"],r["height"])==(record["width"],record["height"]),"Original source bytes or dimensions changed for "+ident)
        need(c["file"]==record["file"]==r["file"] and c["source"]==record["source"]==r["source"],"Source filename or URL changed for "+ident)
        need(c["credit_expected"]==record["credit"] and r["credit"].removeprefix("User:").strip().casefold()==record["credit"].casefold(),"Photographer/creator changed for "+ident)
        need(c["license"]==record["license"]==r["license"] and c["license_url"]==record["license_url"]==r["license_url"],"Reuse rights changed for "+ident)
        need(c["caption"]==d["caption"]==record["caption"] and c["alt"]==d["alt"]==record["alt"],"Reviewed caption/alt changed for "+ident)
        need(not c["opportunities"] and not c["articles"] and not r["opportunities"] and not r["articles"] and r["publication_status"]=="not_published","Candidate already assigned or published")
        need(d["source_sha1"]==record["sha1"] and r["source_uploaded"].startswith(c["upload_minute"]+":"),"Source upload revision changed for "+ident)
        vf={x["name"]:x for x in d["files"]};rf={x["name"]:x for x in r["files"]}
        full_name=ident+".jpg";small_name=ident+"-small.jpg"
        need(set(vf)==set(rf)=={full_name,small_name},"Responsive derivative inventory changed for "+ident)
        asset=out/"assets/images"/record["directory"]
        asset.mkdir(parents=True,exist_ok=True)
        packaged=[]
        for name,dimension,expected_hash in ((full_name,(1200,630),record["full"]),(small_name,(640,336),record["small"])):
            src=args.artifact_dir/name
            need(src.is_file() and not src.is_symlink(),"Missing reviewed derivative "+name)
            data=src.read_bytes()
            need(0<len(data)<=500000 and len(data)==rf[name]["bytes"] and digest(data)==rf[name]["sha256"]==vf[name]["sha256"]==expected_hash and size(src)==dimension,"Reviewed derivative bytes or geometry changed for "+name)
            suffix="-small.jpg" if name.endswith("-small.jpg") else ".jpg"
            destination=ident+"-"+REV+suffix
            (asset/destination).write_bytes(data)
            packaged.append({"name":destination,"bytes":len(data),"sha256":expected_hash})
        metadata={"id":ident,"file":record["file"],"width":record["width"],"height":record["height"],"sha1":record["sha1"],"source":record["source"],"credit":record["credit"],"license":record["license"],"license_url":record["license_url"],"caption":record["caption"],"alt":record["alt"],"opportunities":[slug],"articles":[]}
        write(out/"app/content"/record["catalogue"],{"revision":REV,"photos":[metadata]})
        write(asset/"provenance.json",{"revision":REV,"source_review":SOURCE,"visual_review_revision":visual["revision"],"photos":[{"id":ident,"source":record["source"],"source_sha1":record["sha1"],"credit":record["credit"],"license":record["license"],"license_url":record["license_url"],"files":packaged}]})
    for relative in ["app/editorial_photos.php","tests/editorial_photos_test.php","deploy/aws/audit_live_editorial_catalogue.py","tests/live_editorial_catalogue_test.py"]:
        target=out/relative;target.parent.mkdir(parents=True,exist_ok=True);shutil.copyfile(ROOT/relative,target)
    runtime=out/"app/editorial_photos.php"
    anchor="        'editorial-photos-nairobi-city-context'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-nairobi-city-context-20261209.json'),true,64,JSON_THROW_ON_ERROR),"
    additions=[]
    for r in RECORDS:
        key=r["directory"]
        additions.append("        '"+key+"'=>json_decode((string)file_get_contents(__DIR__.'/content/"+r["catalogue"]+"'),true,64,JSON_THROW_ON_ERROR),")
    change(runtime,anchor,anchor+"\n"+"\n".join(additions))
    test=out/"tests/editorial_photos_test.php"
    change(test,"ensure($photoCount===49,'All seventeen immutable photo catalogues must be verified');","ensure($photoCount===53,'All twenty-one immutable photo catalogues must be verified');")
    anchors="ensure(str_contains(ep_credit($nairobi),'/photo-credits#photo-nairobi-kicc-skyline-december-2025'),'Original attribution retained in local index');"
    tests=[]
    for r in RECORDS:
        ident=r["id"];slug=r["slug"];lic=r["license"];phrase={
          "limassol-skyline-2024":"not a photograph of the University of Limassol campus",
          "drissa-traore-human-rights-conference-2021":"not a Front Line Defenders grantee",
          "saspol-caves-ladakh-2021":"not a current relief-grant recipient",
          "usip-youth-peacebuilders-dialogue-2016":"not a UNAOC Generation Dialogue event"
        }[ident]
        variable={"limassol-skyline-2024":"$limassol","drissa-traore-human-rights-conference-2021":"$drissa","saspol-caves-ladakh-2021":"$saspol","usip-youth-peacebuilders-dialogue-2016":"$usip"}[ident]
        tests.append(variable+"=ep_photo("+repr(slug)+",'opportunities');")
        tests.append("ensure("+variable+"!==null&&"+variable+"['photo_id']==="+repr(ident)+"&&"+variable+"['license']==="+repr(lic)+"&&str_contains("+variable+"['caption'],"+repr(phrase)+"),'Exact reviewed contextual photo only: "+slug+"');")
        tests.append("ensure(str_contains(ep_credit("+variable+"),'/photo-credits#photo-"+ident+"'),'Original attribution retained in local index: "+ident+"');")
    change(test,anchors,anchors+"\n"+"\n".join(tests))
    audit=out/"deploy/aws/audit_live_editorial_catalogue.py"
    old='("editorial-photo-nairobi-city-context-20261209.json","editorial-photos-nairobi-city-context")):'
    new='("editorial-photo-nairobi-city-context-20261209.json","editorial-photos-nairobi-city-context"),'+",".join('("'+r["catalogue"]+'","'+r["directory"]+'")' for r in RECORDS)+'):'
    change(audit,old,new)
    live=out/"tests/live_editorial_catalogue_test.py"
    old='"/opportunities/undp-ieee-genai-for-good-cities-2026":("nairobi-kicc-skyline-december-2025","3b508dc36de81fce4271d23b5729e229e34c575fd14731a391fce836e92e2d61","59592964e25888e9eb4d9d4bb16e06fa7d2cc41f0e09784482f48b30f971a27d","editorial-photos-nairobi-city-context")'
    new=old+',\n'+",\n".join('            "/opportunities/'+r["slug"]+'":("'+r["id"]+'","'+r["full"]+'","'+r["small"]+'","'+r["directory"]+'")' for r in RECORDS)
    change(live,old,new)
    print("PASS: four exact source/visual decisions, eight immutable responsive JPEGs, local attribution and strict live audit pins; separate protected asset PR and production readback required.")

if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--artifact-dir",type=Path,required=True)
    parser.add_argument("--output-dir",type=Path,required=True)
    main()
