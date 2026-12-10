#!/usr/bin/env python3
"""Package the exact source- and visually reviewed December 10 article photograph."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
SOURCE=json.loads(r'''{"run_id":48541345066,"head_sha":"c02efd408c8b43cc5a048ca155743edabd009771","artifact_id":16402209434,"artifact_sha256":"1a38b79339df44b7fb2da5e3128393a1adfe39e80426a4472934a73a9048a9a5"}''')
RECORD=json.loads(r'''{"id":"lodwar-mothers-greenhouse-2011","slug":"social-enterprise-s-next-test-turning-commitments-into-delivery","file":"Mothers grow together to improve food security in Kenya (6220171204).jpg","width":5184,"height":3456,"sha1":"c5ceeed61f56fba3cadf53f58dba477f350f514c","source":"https://commons.wikimedia.org/wiki/File:Mothers_grow_together_to_improve_food_security_in_Kenya_%286220171204%29.jpg","credit":"Marisol Grandon/Department for International Development","license":"CC BY-SA 2.0","license_url":"https://creativecommons.org/licenses/by-sa/2.0/","caption":"A mothers’ support group greenhouse in Lodwar, Turkana, photographed on 30 September 2011. The original source reports that the group sold some crops and used others for household food security. Historical Kenyan agricultural-livelihood context, not a photograph of the 2026 award recipients, ventures or policy events discussed.","alt":"A mothers’ support group leader among tomato plants in a greenhouse in Lodwar, Turkana, Kenya.","source_uploaded":"2013-05-22T16:46:48Z","full_hash":"ecdce4b2c48b39ad6cec3e466ffe4b680147c3d8e350bbeaca5ada3d71f3aea4","small_hash":"e7fb9db346cded67e017e0080244de962889a267e823f0d0baeafc097a3a03fd","full_bytes":163751,"small_bytes":54153}''')
REV="20261210-delivery-article-v1"
DIR="editorial-photos-delivery-article"
CAT="editorial-photo-delivery-article-20261210.json"
ASSIGN="editorial-photo-delivery-article-assignment-20261210.json"
def need(ok,why):
    if not ok:raise ValueError(why)
def read(path):return json.loads(path.read_text(encoding="utf-8"))
def write(path,value):
    path.parent.mkdir(parents=True,exist_ok=True)
    path.write_text(json.dumps(value,ensure_ascii=False,indent=2)+"\n",encoding="utf-8")
def digest(raw):return hashlib.sha256(raw).hexdigest()
def replace_once(path,old,new):
    p=ROOT/path;s=p.read_text(encoding="utf-8")
    need(s.count(old)==1,"Exact patch anchor changed: "+path)
    p.write_text(s.replace(old,new),encoding="utf-8")
def size(p):
    r=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(p)],capture_output=True,text=True,check=True)
    return tuple(map(int,r.stdout.strip().split("x")))
def main():
    ap=argparse.ArgumentParser();ap.add_argument("--artifact-dir",type=Path,required=True);ap.add_argument("--artifact-zip",type=Path,required=True);a=ap.parse_args()
    need(digest(a.artifact_zip.read_bytes())==SOURCE["artifact_sha256"],"Reviewed ZIP digest changed")
    m=read(ROOT/"app/content/dec10-delivery-article-photo-preview.json");v=read(ROOT/"app/content/dec10-delivery-article-photo-visual-review.json");s=read(a.artifact_dir/"source-review.json")
    need(m["revision"]=="20261210-delivery-article-photo-preview-v1" and m["status"]=="source_review_pending_not_published" and len(m["candidates"])==1,"Unexpected candidate manifest")
    need(v["revision"]=="20261210-delivery-article-visual-review-v1" and v["source_review"]==SOURCE and v["public_assignment"] is False,"Visual review not bound to exact artifact")
    need(s["revision"]==m["revision"] and s["public_assignment"] is False and not s["failures"] and len(s["records"])==1,"Source review incomplete")
    need(m["article_readback"]==v["article_readback"]==s["article_readback"] and m["article_readback"]["body_sha256"]=="7ff52f8cc724f8fba71b97486a6d2b6e66156a4adc4b2fbd186b90cd03a71255","Exact public article context changed")
    r=RECORD;c=m["candidates"][0];d=v["decision"];p=s["records"][0];ident=r["id"]
    need(c["candidate_article"]==p["candidate_article"]==d["candidate_article"]==r["slug"] and d["id"]==ident and d["visual_review"]=="accepted_contextual_pending_asset_release","Visual decision scope changed")
    for k in ("id","file","width","height","sha1","source","license","license_url","caption","alt"):
        need(c[k]==p[k]==r[k],"Reviewed source field changed: "+k)
    need(c["credit_expected"]==p["credit"]==d["credit"]==r["credit"] and p["source_uploaded"]==r["source_uploaded"] and r["credit"] in p["description"] and "Lodwar" in p["description"],"Source credit or upload changed")
    need(d["source"]==r["source"] and d["caption"]==r["caption"] and d["license"]==r["license"] and d["desktop_sha256"]==r["full_hash"] and d["mobile_sha256"]==r["small_hash"],"Visual review pins changed")
    need(not c["articles"] and not c["opportunities"] and not p["articles"] and not p["opportunities"] and p["publication_status"]=="not_published","Candidate already assigned")
    asset=ROOT/"assets/images"/DIR;asset.mkdir(parents=True,exist_ok=True)
    files={x["name"]:x for x in p["files"]};packaged=[]
    need(set(files)=={ident+".jpg",ident+"-small.jpg"},"Unexpected derivative inventory")
    for suffix,h,n,dimensions in ((".jpg",r["full_hash"],r["full_bytes"],(1200,630)),("-small.jpg",r["small_hash"],r["small_bytes"],(640,336))):
        src=a.artifact_dir/(ident+suffix);need(src.is_file() and not src.is_symlink(),"Missing reviewed derivative")
        raw=src.read_bytes();need(digest(raw)==h and len(raw)==n and files[src.name]["sha256"]==h and files[src.name]["bytes"]==n and size(src)==dimensions,"Reviewed derivative changed")
        name=ident+"-"+REV+suffix;shutil.copyfile(src,asset/name);packaged.append({"name":name,"sha256":h,"bytes":n})
    photo={k:r[k] for k in ("id","file","width","height","sha1","source","credit","license","license_url","caption","alt")}
    photo.update(articles=[],opportunities=[])
    write(ROOT/"app/content"/CAT,{"revision":REV,"photos":[photo]})
    write(asset/"provenance.json",{"revision":REV,"source_review":SOURCE,"visual_review_revision":v["revision"],"article_readback":v["article_readback"],"photos":[{"id":ident,"source":r["source"],"source_sha1":r["sha1"],"source_uploaded":r["source_uploaded"],"credit":r["credit"],"license":r["license"],"license_url":r["license_url"],"original_dimensions":[r["width"],r["height"]],"source_creator_metadata":p["source_creator_metadata"],"files":packaged}]})
    write(ROOT/"app/content"/ASSIGN,{"revision":"20261210-delivery-article-context-v1","policy":"Historical Lodwar agricultural-livelihood context only. Exact article and source readback retained; no current award or venture association is claimed.","assignments":[{"scope":"articles","slug":r["slug"],"photo_id":ident,"caption":r["caption"]}]})
    anchor="        'editorial-photos-final-context'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-final-context-20261210.json'),true,64,JSON_THROW_ON_ERROR),"
    replace_once("app/editorial_photos.php",anchor,anchor+"\n        '"+DIR+"'=>json_decode((string)file_get_contents(__DIR__.'/content/"+CAT+"'),true,64,JSON_THROW_ON_ERROR),")
    anchor="        ['editorial-photo-context-assignments-20261210.json','20261210-context-v1'],"
    replace_once("app/editorial_photos.php",anchor,anchor+"\n        ['"+ASSIGN+"','20261210-delivery-article-context-v1'],")
    unit="tests/editorial_photos_test.php"
    replace_once(unit,"ensure($photoCount===56,'All twenty-three immutable photo catalogues must be verified');","ensure($photoCount===57,'All twenty-four immutable photo catalogues must be verified');")
    anchor="ensure($contextCount===24,'All twenty-four reviewed contextual assignments are retained.');"
    replace_once(unit,anchor,"ensure($contextCount===25,'All twenty-five reviewed contextual assignments are retained.');\n$delivery=ep_photo('"+r["slug"]+"','articles');\nensure($delivery!==null&&$delivery['photo_id']==='"+ident+"'&&$delivery['credit']==='Marisol Grandon/Department for International Development'&&$delivery['license']==='CC BY-SA 2.0'&&str_contains($delivery['caption'],'not a photograph of the 2026 award recipients'),'Exact historical article context, source credit and license retained.');\nensure(abp_post_image(['slug'=>'"+r["slug"]+"','featured_image'=>'/assets/images/logo.png'])['url']===$delivery['url'],'Article photo selected over any previous logo.');")
    audit="deploy/aws/audit_live_editorial_catalogue.py"
    replace_once(audit,'("editorial-photo-final-context-20261210.json","editorial-photos-final-context")):','("editorial-photo-final-context-20261210.json","editorial-photos-final-context"),("'+CAT+'","'+DIR+'")):')
    anchor='        ("editorial-photo-context-assignments-20261210.json","20261210-context-v1"),'
    replace_once(audit,anchor,anchor+'\n        ("'+ASSIGN+'","20261210-delivery-article-context-v1"),')
    live="tests/live_editorial_catalogue_test.py"
    anchor='        self.assertNotIn("africa-hall-uneca-workshop-2006",str(expected))'
    extra='''        assignment=json.loads((root/"app/content/editorial-photo-delivery-article-assignment-20261210.json").read_text())
        self.assertEqual(assignment["revision"],"20261210-delivery-article-context-v1")
        self.assertEqual(len(assignment["assignments"]),1)
        article=expected["/my-thoughts/social-enterprise-s-next-test-turning-commitments-into-delivery"]
        self.assertIn("lodwar-mothers-greenhouse-2011-",article["url"])
        self.assertEqual(article["sha256"],"ecdce4b2c48b39ad6cec3e466ffe4b680147c3d8e350bbeaca5ada3d71f3aea4")
        self.assertEqual(article["small_sha256"],"e7fb9db346cded67e017e0080244de962889a267e823f0d0baeafc097a3a03fd")
        for key,h in (("url",article["sha256"]),("small_url",article["small_sha256"])):
            image=root/"assets/images/editorial-photos-delivery-article"/article[key].rsplit("/",1)[-1]
            self.assertEqual(hashlib.sha256(image.read_bytes()).hexdigest(),h)'''
    replace_once(live,anchor,anchor+"\n"+extra)
    register="app/reconciliation_register.php"
    replace_once(register,"Partly implemented; 75 source-reviewed plus 2 owner-approved live across 79 pages; 2 photo-review gaps remain","Partly implemented; latest confirmed audit 77 of 80 live; three candidate assets require deployment readback")
    anchor="Keep the observed 77 of 79 production baseline until that receipt."
    replace_once(register,anchor,anchor+" Subsequent exact catalogue run 48536771346 on a04efa7 observed 15 articles and 65 opportunities, 75 source-reviewed plus 2 owner-approved photographs, and 3 remaining photo-review routes. This adds the 10 December delivery article to the historic two opportunity gaps. Its exact public body was retrieved in run 48541003403; source review run 48541345066 and artifact 16402209434 validate the Lodwar greenhouse photograph and both responsive derivatives. Separate visual acceptance and local packaging retain the full photographer credit and source-specific caption. The additional candidate would resolve the new article gap after exact production verification; do not claim 80 of 80 until the current catalogue inventory and every route pass.")
    print("PASS: one reviewed article photo, both responsive variants, exact local attribution and catalogue pins. No live coverage assertion.")
if __name__=="__main__":main()
