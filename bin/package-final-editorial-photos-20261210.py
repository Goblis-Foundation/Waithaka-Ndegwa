#!/usr/bin/env python3
"""Package only the two exact inspected, source-reviewed photographs."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
SOURCE=json.loads(r'''{"run_id":48533872426,"head_sha":"1b535188ff6bf24e61e849dc4d7e9d5dc6c2c73a","artifact_id":16401010137,"artifact_sha256":"a05ce161a4b53c7183c41e726352e048087896a67b98f4a5cc5411700287447c"}''')
RECORDS=json.loads(r'''[{"id":"un-addis-ababa-plenary-hall-2009","slug":"mo-ibrahim-leadership-fellowship-uneca-2027","file":"Plenary Hall, 12th AU Summit, 090202-N-0506A-291.jpg","width":4256,"height":2832,"sha1":"d5896f856e1bb70bd5606e46145b7837345084d5","source":"https://commons.wikimedia.org/wiki/File:Plenary_Hall%2C_12th_AU_Summit%2C_090202-N-0506A-291.jpg","credit":"U.S. Navy photo by Mass Communication Specialist 2nd Class Jesse B. Awalt/Released","license":"Public domain","license_url":"https://creativecommons.org/publicdomain/mark/1.0/","caption":"The plenary hall of the United Nations building in Addis Ababa during the 12th African Union Summit on 2 February 2009. Historical institutional context only; the photograph does not show the 2027 Mo Ibrahim Leadership Fellowship or its participants.","alt":"African leaders and foreign diplomats seated in the United Nations building plenary hall in Addis Ababa.","source_uploaded":"2009-02-28T02:38:28Z","full_hash":"63205da2c5e320640bf78a67ab211ce84fc3b6729a3f85c969440a056a3a0a99","small_hash":"e30c41c1dfeb7e189daa8fa725b26077f7082dc2c4c4ff522c91798f54b90a57","full_bytes":120866,"small_bytes":43914},{"id":"stripe-san-francisco-office-2019","slug":"thrive-fellowship-summer-2027","file":"Stripe headquarters (San Francisco, 2019) -1.jpg","width":3437,"height":1827,"sha1":"bf051d8349790619a719131cf110e4c273430a6b","source":"https://commons.wikimedia.org/wiki/File:Stripe_headquarters_%28San_Francisco%2C_2019%29_-1.jpg","credit":"HaeB","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"Stripe's San Francisco headquarters as photographed on 31 December 2019. Thrive's official Summer Fellowship page names Stripe among its technology-company partnerships and San Francisco among the programme locations. Historical portfolio-company context only; this is not a Thrive office, fellowship venue, fellow or participant photograph.","alt":"The former Stripe headquarters office in San Francisco photographed in 2019.","source_uploaded":"2020-03-16T06:33:48Z","full_hash":"1bf0d6a9d1a46492d6146b585ca65f31b1f8701d4607c967fa3e3739ed6e4cb6","small_hash":"a9661814735d8c04b5106b8f123ce752aeed8ba9382dd1dbcc3a384ab95f774e","full_bytes":184000,"small_bytes":61425}]''')
REV="20261210-opportunity-context-v1"
DIR="editorial-photos-final-context"
CAT="editorial-photo-final-context-20261210.json"
ASSIGN="editorial-photo-context-assignments-20261210.json"
def need(ok,why):
    if not ok: raise ValueError(why)
def read(path): return json.loads(path.read_text(encoding="utf-8"))
def write(path,value):
    path.parent.mkdir(parents=True,exist_ok=True)
    path.write_text(json.dumps(value,indent=2,ensure_ascii=False)+"\n",encoding="utf-8")
def sha(raw): return hashlib.sha256(raw).hexdigest()
def replace_once(path,old,new):
    p=ROOT/path; s=p.read_text(encoding="utf-8")
    need(s.count(old)==1,"Exact patch anchor changed: "+path)
    p.write_text(s.replace(old,new),encoding="utf-8")
def size(path):
    r=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(path)],capture_output=True,text=True,check=True)
    return tuple(map(int,r.stdout.strip().split("x")))
def main():
    ap=argparse.ArgumentParser();ap.add_argument("--artifact-dir",type=Path,required=True);ap.add_argument("--artifact-zip",type=Path,required=True);a=ap.parse_args()
    need(sha(a.artifact_zip.read_bytes())==SOURCE["artifact_sha256"],"Artifact digest changed")
    manifest=read(ROOT/"app/content/opportunity-photo-context-preview-20261210.json")
    visual=read(ROOT/"app/content/opportunity-photo-context-visual-review-20261210.json")
    report=read(a.artifact_dir/"source-review.json")
    need(manifest["revision"]=="20261210-opportunity-photo-context-preview-v1" and manifest["status"]=="source_review_pending_not_published","Unexpected candidate state")
    need(visual["revision"]=="20261210-opportunity-photo-context-visual-review-v1" and visual["source_review"]==SOURCE and visual["public_assignment"] is False,"Visual review not bound to exact artifact")
    need(report["revision"]==manifest["revision"] and report["public_assignment"] is False and not report["failures"],"Source review incomplete")
    candidates={x["id"]:x for x in manifest["candidates"]}; decisions={x["id"]:x for x in visual["decisions"]}; reviewed={x["id"]:x for x in report["records"]}
    ids={x["id"] for x in RECORDS}
    need(set(candidates)==set(decisions)==set(reviewed)==ids and len(ids)==2,"Exact review inventory changed")
    old=read(ROOT/"app/content/opportunity-photo-context-visual-review-20261209b.json")
    rejected={x["id"] for x in old["decisions"] if x["visual_review"].startswith("rejected_")}
    need({"puck-building-new-york-2010","africa-hall-uneca-workshop-2006"}.issubset(rejected),"Historic rejections lost")
    photos=[]; proof=[]; assignments=[]
    asset=ROOT/"assets/images"/DIR;asset.mkdir(parents=True,exist_ok=True)
    for r in RECORDS:
        ident=r["id"];c=candidates[ident];d=decisions[ident];s=reviewed[ident]
        need(c["candidate_opportunity"]==d["candidate_opportunity"]==r["slug"] and d["visual_review"]=="accepted_contextual_pending_asset_release","Missing scoped visual decision")
        for k in ("id","file","width","height","sha1","source","license","license_url","caption","alt"):
            need(c[k]==r[k]==s[k],"Reviewed source field changed: "+ident+" "+k)
        need(c["credit_expected"]==s["credit"]==d["credit"]==r["credit"] and s["source_uploaded"]==r["source_uploaded"],"Source creator or upload changed")
        need(d["caption"]==r["caption"] and d["source"]==r["source"] and d["license"]==r["license"],"Visual decision metadata changed")
        need(d["desktop_sha256"]==r["full_hash"] and d["mobile_sha256"]==r["small_hash"],"Visual review derivative pin changed")
        need(not c["opportunities"] and not c["articles"] and not s["opportunities"] and not s["articles"] and s["publication_status"]=="not_published","Unexpected prior public assignment")
        if r["license"]=="Public domain":
            need(ident=="un-addis-ababa-plenary-hall-2009" and set(s["rights_categories"])=={"Category:PD US Navy","Category:CC-PD-Mark"} and s["rights_basis"]=="U.S. Navy official-duty federal work; Commons Public Domain Mark","Navy rights basis changed")
        files={x["name"]:x for x in s["files"]}; packaged=[]
        need(set(files)=={ident+".jpg",ident+"-small.jpg"},"Unexpected derivative inventory")
        for suffix,h,n,dimensions in ((".jpg",r["full_hash"],r["full_bytes"],(1200,630)),("-small.jpg",r["small_hash"],r["small_bytes"],(640,336))):
            src=a.artifact_dir/(ident+suffix);need(src.is_file() and not src.is_symlink(),"Missing exact derivative")
            raw=src.read_bytes();need(sha(raw)==h and len(raw)==n and files[src.name]["sha256"]==h and files[src.name]["bytes"]==n and size(src)==dimensions,"Reviewed derivative changed")
            filename=ident+"-"+REV+suffix;shutil.copyfile(src,asset/filename);packaged.append({"name":filename,"bytes":n,"sha256":h})
        photo={k:r[k] for k in ("id","file","width","height","sha1","source","credit","license","license_url","caption","alt")}
        photo.update(articles=[],opportunities=[]);photos.append(photo)
        p={"id":ident,"source":r["source"],"source_sha1":r["sha1"],"source_uploaded":r["source_uploaded"],"credit":r["credit"],"license":r["license"],"license_url":r["license_url"],"original_dimensions":[r["width"],r["height"]],"files":packaged}
        if r["license"]=="Public domain":p.update(rights_categories=s["rights_categories"],rights_basis=s["rights_basis"],raw_license_url=s["raw_license_url"])
        proof.append(p);assignments.append({"scope":"opportunities","slug":r["slug"],"photo_id":ident,"caption":r["caption"]})
    write(ROOT/"app/content"/CAT,{"revision":REV,"photos":photos})
    write(asset/"provenance.json",{"revision":REV,"source_review":SOURCE,"visual_review_revision":visual["revision"],"photos":proof})
    write(ROOT/"app/content"/ASSIGN,{"revision":"20261210-context-v1","policy":"Two reviewed historical context photographs; neither depicts the fellowship, venue for the fellowship or its participants. Previous rejected assets remain unassigned.","assignments":assignments})
    anchor="        'editorial-photos-au-ecosocc'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-au-ecosocc-20261209.json'),true,64,JSON_THROW_ON_ERROR),"
    replace_once("app/editorial_photos.php",anchor,anchor+"\n        '"+DIR+"'=>json_decode((string)file_get_contents(__DIR__.'/content/"+CAT+"'),true,64,JSON_THROW_ON_ERROR),")
    anchor="        ['editorial-photo-context-assignments-20261209b.json','20261209-context-v1'],"
    replace_once("app/editorial_photos.php",anchor,anchor+"\n        ['"+ASSIGN+"','20261210-context-v1'],")
    unit="tests/editorial_photos_test.php"
    replace_once(unit,"ensure($photoCount===54,'All twenty-two immutable photo catalogues must be verified');","ensure($photoCount===56,'All twenty-three immutable photo catalogues must be verified');")
    replace_once(unit,"ensure($contextCount===22,'All twenty-two reviewed contextual assignments are retained.');","ensure($contextCount===24,'All twenty-four reviewed contextual assignments are retained.');")
    replace_once(unit,"ensure(ep_photo('thrive-fellowship-summer-2027','opportunities')===null,'Rejected Puck Building image remains unassigned.');","$thrive=ep_photo('thrive-fellowship-summer-2027','opportunities');ensure($thrive!==null&&$thrive['photo_id']==='stripe-san-francisco-office-2019'&&$thrive['license']==='CC BY-SA 4.0'&&str_contains($thrive['caption'],'not a Thrive office'),'Reviewed historical portfolio context replaces rejected Puck Building, not a fellowship venue.');")
    replace_once(unit,"ensure(ep_photo('mo-ibrahim-leadership-fellowship-uneca-2027','opportunities')===null,'Rejected low-resolution UNECA photo remains unassigned.');","$uneca=ep_photo('mo-ibrahim-leadership-fellowship-uneca-2027','opportunities');ensure($uneca!==null&&$uneca['photo_id']==='un-addis-ababa-plenary-hall-2009'&&$uneca['license']==='Public domain'&&str_contains($uneca['caption'],'does not show the 2027'),'Reviewed historic plenary context replaces rejected low-resolution UNECA photo.');")
    audit="deploy/aws/audit_live_editorial_catalogue.py"
    replace_once(audit,'("editorial-photo-au-ecosocc-20261209.json","editorial-photos-au-ecosocc")):', '("editorial-photo-au-ecosocc-20261209.json","editorial-photos-au-ecosocc"),("'+CAT+'","'+DIR+'")):')
    anchor='        ("editorial-photo-context-assignments-20261209b.json","20261209-context-v1"),'
    replace_once(audit,anchor,anchor+'\n        ("'+ASSIGN+'","20261210-context-v1"),')
    live="tests/live_editorial_catalogue_test.py"
    oldassert='        self.assertNotIn("/opportunities/thrive-fellowship-summer-2027",expected)\n        self.assertNotIn("/opportunities/mo-ibrahim-leadership-fellowship-uneca-2027",expected)'
    newassert='''        # The old candidates are still excluded; the new assignments have exact pins.
        final=json.loads((root/"app/content/editorial-photo-context-assignments-20261210.json").read_text())
        self.assertEqual(final["revision"],"20261210-context-v1")
        self.assertEqual(len(final["assignments"]),2)
        pinned_final={
            "/opportunities/mo-ibrahim-leadership-fellowship-uneca-2027":("un-addis-ababa-plenary-hall-2009","63205da2c5e320640bf78a67ab211ce84fc3b6729a3f85c969440a056a3a0a99","e30c41c1dfeb7e189daa8fa725b26077f7082dc2c4c4ff522c91798f54b90a57"),
            "/opportunities/thrive-fellowship-summer-2027":("stripe-san-francisco-office-2019","1bf0d6a9d1a46492d6146b585ca65f31b1f8701d4607c967fa3e3739ed6e4cb6","a9661814735d8c04b5106b8f123ce752aeed8ba9382dd1dbcc3a384ab95f774e"),
        }
        for route,(ident,full_hash,small_hash) in pinned_final.items():
            entry=expected[route]
            self.assertIn(ident+"-",entry["url"])
            self.assertEqual(entry["sha256"],full_hash)
            self.assertEqual(entry["small_sha256"],small_hash)
            for key,digest in (("url",full_hash),("small_url",small_hash)):
                p=root/"assets/images/editorial-photos-final-context"/entry[key].rsplit("/",1)[-1]
                self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),digest)
        self.assertNotIn("puck-building-new-york-2010",str(expected))
        self.assertNotIn("africa-hall-uneca-workshop-2006",str(expected))'''
    replace_once(live,oldassert,newassert)
    print("PASS: exact visual-review artifact, two local responsive pairs, preserved rejected sources and strict live pins. No production coverage asserted.")
if __name__=="__main__": main()
