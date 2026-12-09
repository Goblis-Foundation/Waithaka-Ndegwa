#!/usr/bin/env python3
"""Package only the exact visually accepted contextual photo; no production publishing."""
import argparse, hashlib, json, shutil, subprocess
from pathlib import Path

ROOT=Path(__file__).resolve().parents[1]
SOURCE={"run_id":48359832986,"head_sha":"b1d2660970eb537faa421970f0828f1bc460d8b5","artifact_id":16312337322,"artifact_sha256":"bdea7e9c25fb9006d10d8452562498f0cf0c45b95611a0f62e055117821c5453"}
REV="20261209-opportunity-context-v1"
RECORDS=[
 {"id":"adef-meeting-african-union-2016","slug":"au-ecosocc-civil-society-democratic-resilience-book-2026","directory":"editorial-photos-au-ecosocc","catalogue":"editorial-photo-au-ecosocc-20261209.json","file":"ADEF at the African Union Addis.jpg","width":3574,"height":2801,"sha1":"4ba3c74c5f6ce1e5cacacee76eb686ac20c917fc","source_uploaded":"2024-02-08T14:43:28Z","source":"https://commons.wikimedia.org/wiki/File:ADEF_at_the_African_Union_Addis.jpg","credit":"Blommetjie1","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"An ADEF meeting at the African Union headquarters in Addis Ababa on 24 June 2016. Civil-society and institutional context only; not an AU ECOSOCC book-call event, contributor meeting or participant photograph.","alt":"A meeting of ADEF at the African Union headquarters in Addis Ababa, Ethiopia.","full_name":"adef-meeting-african-union-2016.jpg","small_name":"adef-meeting-african-union-2016-small.jpg","full_hash":"834e2695ee6de5dea367fb61d4372fa12413e946bfc8e72d1bdf619d681525f9","small_hash":"118d0c73f1b187df7212c45cbce420404f1f2b1565203092d81dc1b146235633","full_bytes":131929,"small_bytes":46561},
]

def need(ok,why):
    if not ok: raise ValueError(why)
def read(path): return json.loads(path.read_text(encoding="utf-8"))
def digest(data): return hashlib.sha256(data).hexdigest()
def write(path,value):
    path.parent.mkdir(parents=True,exist_ok=True)
    path.write_text(json.dumps(value,indent=2,ensure_ascii=False)+"\n",encoding="utf-8")
def replace_once(path,old,new):
    value=path.read_text(encoding="utf-8")
    need(value.count(old)==1,"Unexpected exact patch anchor: "+str(path))
    path.write_text(value.replace(old,new),encoding="utf-8")
def image_size(path):
    result=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(path)],capture_output=True,text=True,check=True)
    return tuple(map(int,result.stdout.strip().split("x")))

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--artifact-dir",type=Path,required=True)
    parser.add_argument("--artifact-zip",type=Path,required=True)
    args=parser.parse_args()
    need(digest(args.artifact_zip.read_bytes())==SOURCE["artifact_sha256"],"Source-review artifact ZIP digest changed")
    manifest=read(ROOT/"app/content/opportunity-photo-context-preview-20261209b.json")
    visual=read(ROOT/"app/content/opportunity-photo-context-visual-review-20261209b.json")
    report=read(args.artifact_dir/"source-review.json")
    need(manifest["revision"]=="20261209-opportunity-photo-context-preview-v2" and manifest["status"]=="source_review_pending_not_published","Candidate manifest changed")
    need(visual["revision"]=="20261209-opportunity-photo-context-visual-review-v2" and visual["source_review"]==SOURCE and visual["public_assignment"] is False,"Visual review does not point to exact source-review artifact")
    need(report["revision"]==manifest["revision"] and report["public_assignment"] is False and not report["failures"],"Source review incomplete or publicly assigned")
    candidates={x["id"]:x for x in manifest["candidates"]}
    decisions={x["id"]:x for x in visual["decisions"]}
    reviewed={x["id"]:x for x in report["records"]}
    expected={x["id"] for x in RECORDS}
    all_candidates={"puck-building-new-york-2010","adef-meeting-african-union-2016","africa-hall-uneca-workshop-2006"}
    need(set(candidates)==set(decisions)==set(reviewed)==all_candidates and expected=={"adef-meeting-african-union-2016"},"Candidate, visual-decision or source-review inventory changed")
    rejected={
        "puck-building-new-york-2010":("rejected_context_not_currently_associated","thrive-fellowship-summer-2027"),
        "africa-hall-uneca-workshop-2006":("rejected_low_resolution_dark_historical","mo-ibrahim-leadership-fellowship-uneca-2027"),
    }
    for ident,(status,slug) in rejected.items():
        need(decisions[ident]["visual_review"]==status and decisions[ident]["candidate_opportunity"]==slug,"Rejected contextual image status changed: "+ident)
        need(not reviewed[ident]["opportunities"] and not reviewed[ident]["articles"] and reviewed[ident]["publication_status"]=="not_published","Rejected image has been assigned or published: "+ident)
    for record in RECORDS:
        ident=record["id"];candidate=candidates[ident];decision=decisions[ident];source=reviewed[ident]
        need(decision["visual_review"]=="accepted_contextual_pending_asset_release" and decision["candidate_opportunity"]==record["slug"],"Visual acceptance changed for "+ident)
        need(source["sha1"]==record["sha1"],"Original source SHA-1 changed for "+ident)
        need((source["width"],source["height"])==(record["width"],record["height"]),"Original source dimensions changed for "+ident)
        need(candidate["file"]==record["file"]==source["file"] and candidate["source"]==record["source"]==source["source"],"Original source identity changed for "+ident)
        need(candidate["credit_expected"]==record["credit"] and source["credit"].removeprefix("User:").strip().casefold()==record["credit"].casefold(),"Original creator attribution changed for "+ident)
        need(candidate["license"]==record["license"]==source["license"] and candidate["license_url"]==record["license_url"]==source["license_url"],"Original reuse licence changed for "+ident)
        need(candidate["caption"]==decision["caption"]==record["caption"] and candidate["alt"]==record["alt"],"Reviewed caption or alt text changed for "+ident)
        need(decision["source"]==record["source"] and decision["credit"]==record["credit"] and decision["license"]==record["license"],"Visual decision source attribution changed for "+ident)
        need(source["source_uploaded"]==record["source_uploaded"],"Original Commons upload revision changed for "+ident)
        need(not candidate["opportunities"] and not candidate["articles"] and not source["opportunities"] and not source["articles"] and source["publication_status"]=="not_published","Candidate was assigned or published before this protected release")
        source_files={x["name"]:x for x in source["files"]}
        need(set(source_files)=={record["full_name"],record["small_name"]},"Responsive derivative inventory changed for "+ident)
        asset=ROOT/"assets/images"/record["directory"]
        asset.mkdir(parents=True,exist_ok=True)
        packaged=[]
        for name,expected_hash,expected_bytes,dimensions in ((record["full_name"],record["full_hash"],record["full_bytes"],(1200,630)),(record["small_name"],record["small_hash"],record["small_bytes"],(640,336))):
            src=args.artifact_dir/name
            need(src.is_file() and not src.is_symlink(),"Missing reviewed derivative "+name)
            raw=src.read_bytes()
            need(len(raw)==expected_bytes and digest(raw)==expected_hash and source_files[name]["sha256"]==expected_hash,"Reviewed derivative bytes changed for "+name)
            need(image_size(src)==dimensions,"Reviewed responsive geometry changed for "+name)
            suffix="-small.jpg" if name.endswith("-small.jpg") else ".jpg"
            filename=ident+"-"+REV+suffix
            shutil.copyfile(src,asset/filename)
            packaged.append({"name":filename,"bytes":len(raw),"sha256":expected_hash})
        metadata={"id":ident,"file":record["file"],"width":record["width"],"height":record["height"],"sha1":record["sha1"],"source":record["source"],"credit":record["credit"],"license":record["license"],"license_url":record["license_url"],"caption":record["caption"],"alt":record["alt"],"opportunities":[],"articles":[]}
        write(ROOT/"app/content"/record["catalogue"],{"revision":REV,"photos":[metadata]})
        write(asset/"provenance.json",{"revision":REV,"source_review":SOURCE,"visual_review_revision":visual["revision"],"photos":[{"id":ident,"source":record["source"],"source_sha1":record["sha1"],"source_uploaded":record["source_uploaded"],"credit":record["credit"],"license":record["license"],"license_url":record["license_url"],"original_dimensions":[record["width"],record["height"]],"files":packaged}]})

    write(ROOT/"app/content/editorial-photo-context-assignments-20261209b.json",{
        "revision":"20261209-context-v1",
        "policy":"One exact source- and visually reviewed contextual opportunity photograph. The Puck Building candidate was rejected because current association with the named fellowship could not be verified; Africa Hall at UNECA was rejected for low resolution and softness. Both remain unassigned.",
        "assignments":[
            {"scope":"opportunities","slug":"au-ecosocc-civil-society-democratic-resilience-book-2026","photo_id":"adef-meeting-african-union-2016","caption":RECORDS[0]["caption"]},
        ],
    })
    runtime=ROOT/"app/editorial_photos.php"
    catalogue_anchor="        'editorial-photos-usip-youth'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-usip-youth-20261209.json'),true,64,JSON_THROW_ON_ERROR),"
    replace_once(runtime,catalogue_anchor,catalogue_anchor+"\n        'editorial-photos-au-ecosocc'=>json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-au-ecosocc-20261209.json'),true,64,JSON_THROW_ON_ERROR),")
    old_context="""function ep_context_assignments(): array {
    static $assignments=null;
    if($assignments!==null)return $assignments;
    $data=json_decode((string)file_get_contents(__DIR__.'/content/editorial-photo-context-assignments-20261206.json'),true,32,JSON_THROW_ON_ERROR);
    if(($data['revision']??'')!=='20261206-context-v1')throw new RuntimeException('Unexpected contextual photo revision');
    $assignments=[];
    foreach($data['assignments']as$row){
        $scope=$row['scope'];$slug=$row['slug'];$id=$row['photo_id'];
        if(!in_array($scope,['articles','opportunities'],true)||!preg_match('/^[a-z0-9-]+$/D',$slug)||!preg_match('/^[a-z0-9-]+$/D',$id)||$slug==='opportunities-directory'||isset($assignments[$scope][$slug])||trim($row['caption'])==='')throw new RuntimeException('Invalid contextual photo assignment');
        $assignments[$scope][$slug]=$row;
    }
    return $assignments;
}"""
    new_context="""function ep_context_assignments(): array {
    static $assignments=null;
    if($assignments!==null)return $assignments;
    $assignments=[];
    $sources=[
        ['editorial-photo-context-assignments-20261206.json','20261206-context-v1'],
        ['editorial-photo-context-assignments-20261209b.json','20261209-context-v1'],
    ];
    foreach($sources as[$filename,$revision]){
        $data=json_decode((string)file_get_contents(__DIR__.'/content/'.$filename),true,32,JSON_THROW_ON_ERROR);
        if(($data['revision']??'')!==$revision)throw new RuntimeException('Unexpected contextual photo revision');
        foreach($data['assignments']as$row){
            $scope=$row['scope']??'';$slug=$row['slug']??'';$id=$row['photo_id']??'';$caption=$row['caption']??'';
            if(!in_array($scope,['articles','opportunities'],true)||!is_string($slug)||!preg_match('/^[a-z0-9-]+$/D',$slug)||!is_string($id)||!preg_match('/^[a-z0-9-]+$/D',$id)||$slug==='opportunities-directory'||isset($assignments[$scope][$slug])||!is_string($caption)||trim($caption)==='')throw new RuntimeException('Invalid contextual photo assignment');
            $assignments[$scope][$slug]=$row;
        }
    }
    return $assignments;
}"""
    replace_once(runtime,old_context,new_context)

    unit=ROOT/"tests/editorial_photos_test.php"
    replace_once(unit,"ensure($photoCount===53,'All twenty-one immutable photo catalogues must be verified');","ensure($photoCount===54,'All twenty-two immutable photo catalogues must be verified');")
    replace_once(unit,"ensure(ep_photo('au-ecosocc-civil-society-democratic-resilience-book-2026','opportunities')===null,'Rejected unrelated branded photo remains unassigned');",
        """$au=ep_photo('au-ecosocc-civil-society-democratic-resilience-book-2026','opportunities');
ensure($au!==null&&$au['photo_id']==='adef-meeting-african-union-2016'&&$au['license']==='CC BY-SA 4.0'&&str_contains($au['caption'],'not an AU ECOSOCC book-call event'),'ADEF is institutional context, not an ECOSOCC event or participant photo.');
ensure(str_contains(ep_credit($au),'/photo-credits#photo-adef-meeting-african-union-2016'),'ADEF attribution retained in local index.');
ensure(ep_photo('thrive-fellowship-summer-2027','opportunities')===null,'Rejected Puck Building image remains unassigned.');
ensure(ep_photo('mo-ibrahim-leadership-fellowship-uneca-2027','opportunities')===null,'Rejected low-resolution UNECA photo remains unassigned.');""")
    replace_once(unit,"ensure($contextCount===21,'All twenty-one reviewed contextual assignments are retained.');","ensure($contextCount===22,'All twenty-two reviewed contextual assignments are retained.');")

    audit=ROOT/"deploy/aws/audit_live_editorial_catalogue.py"
    replace_once(audit,'("editorial-photo-usip-youth-20261209.json","editorial-photos-usip-youth")):',
        '("editorial-photo-usip-youth-20261209.json","editorial-photos-usip-youth"),("editorial-photo-au-ecosocc-20261209.json","editorial-photos-au-ecosocc")):')
    old_context_audit="""    context=root/"app/content/editorial-photo-context-assignments-20261206.json"
    if context.is_file():
        data=json.loads(context.read_text())
        if data["revision"]!="20261206-context-v1":raise ValueError("Invalid contextual photo revision")
        for row in data["assignments"]:
            prefix={"articles":"/my-thoughts/","opportunities":"/opportunities/"}.get(row["scope"])
            if not prefix or not re.fullmatch(r"[a-z0-9-]+",row["slug"]) or row["slug"]=="opportunities-directory" or not row["caption"].strip() or row["photo_id"] not in by_id:raise ValueError("Invalid contextual photo assignment")
            route=prefix+row["slug"]
            if route in expected:raise ValueError("Duplicate contextual photo assignment")
            expected[route]=by_id[row["photo_id"]]"""
    new_context_audit="""    contexts=[
        ("editorial-photo-context-assignments-20261206.json","20261206-context-v1"),
        ("editorial-photo-context-assignments-20261209b.json","20261209-context-v1"),
    ]
    for filename,revision in contexts:
        context=root/"app/content"/filename
        if not context.is_file():
            if filename=="editorial-photo-context-assignments-20261206.json":raise ValueError("Base contextual photo assignments missing")
            continue
        data=json.loads(context.read_text())
        if data["revision"]!=revision:raise ValueError("Invalid contextual photo revision")
        for row in data["assignments"]:
            prefix={"articles":"/my-thoughts/","opportunities":"/opportunities/"}.get(row["scope"])
            if not prefix or not re.fullmatch(r"[a-z0-9-]+",row["slug"]) or row["slug"]=="opportunities-directory" or not row["caption"].strip() or row["photo_id"] not in by_id:raise ValueError("Invalid contextual photo assignment")
            route=prefix+row["slug"]
            if route in expected:raise ValueError("Duplicate contextual photo assignment")
            expected[route]=by_id[row["photo_id"]]"""
    replace_once(audit,old_context_audit,new_context_audit)

    live=ROOT/"tests/live_editorial_catalogue_test.py"
    anchor="""        self.assertEqual(len(manifest["assignments"]),21)
        self.assertEqual(expected["/opportunities/beit-trust-postgraduate-scholarships-2027-2028"],expected["/opportunities/mastercard-cambridge-scholars-2027-2028"])"""
    extra=anchor+"""
    def test_9_december_contextual_photo_assignments(self):
        root=Path(__file__).resolve().parents[1]
        expected=audit.photo_assignments(root)
        manifest=json.loads((root/"app/content/editorial-photo-context-assignments-20261209b.json").read_text())
        self.assertEqual(manifest["revision"],"20261209-context-v1")
        self.assertEqual(len(manifest["assignments"]),1)
        pinned={
            "/opportunities/au-ecosocc-civil-society-democratic-resilience-book-2026":("adef-meeting-african-union-2016","834e2695ee6de5dea367fb61d4372fa12413e946bfc8e72d1bdf619d681525f9","118d0c73f1b187df7212c45cbce420404f1f2b1565203092d81dc1b146235633","editorial-photos-au-ecosocc"),
        }
        for route,(photo_id,full_hash,small_hash,directory) in pinned.items():
            entry=expected[route]
            self.assertIn(photo_id+"-",entry["url"])
            self.assertEqual(entry["sha256"],full_hash)
            self.assertEqual(entry["small_sha256"],small_hash)
            self.assertIn(directory+"/",entry["url"])
            self.assertIn(photo_id+"-",entry["small_url"])
            full=root/"assets/images"/directory/entry["url"].rsplit("/",1)[-1]
            small=root/"assets/images"/directory/entry["small_url"].rsplit("/",1)[-1]
            self.assertEqual(hashlib.sha256(full.read_bytes()).hexdigest(),full_hash)
            self.assertEqual(hashlib.sha256(small.read_bytes()).hexdigest(),small_hash)
        self.assertNotIn("/opportunities/thrive-fellowship-summer-2027",expected)
        self.assertNotIn("/opportunities/mo-ibrahim-leadership-fellowship-uneca-2027",expected)
"""
    replace_once(live,anchor,extra)

    register=ROOT/"app/reconciliation_register.php"
    old_phrase="This supersedes the earlier projection as an observation, not completion. Production #342 consolidated repeated visible credits into the existing local image source index; original reuse rights and exact identity remain preserved."
    new_phrase=old_phrase+" The 9 December source/visual review (run 48359832986; artifact 16312337322) accepted one contextual asset: the ADEF meeting at the African Union for the AU ECOSOCC book-call listing. The exact desktop/mobile derivatives are pinned by SHA-256 and are packaged in a protected candidate release. The Puck Building image was rejected because the current association with Thrive Capital could not be verified; Africa Hall at UNECA was rejected for low resolution and softness. Thrive and Mo Ibrahim/UNECA remain photo-review-required. The exact live baseline is 74 source-reviewed and two owner-approved photographs across 79 pages, with three photo-review-required routes. No coverage increase is claimed until the exact production catalogue readback verifies the ADEF route, both responsive files, dimensions and attribution."
    replace_once(register,old_phrase,new_phrase)
    old_gate="Individually match subject, original source, reuse rights, truthful caption, image variants and exact asset digest. Preserve owner-approved personal photographs. Resolve every current missing or unclassified header and independently verify mobile/desktop presentation; text-only fallback is an explicit unresolved state, not completed coverage."
    new_gate=old_gate+" The single 9 December accepted ADEF contextual photograph is not counted as live coverage until post-deployment exact-route and responsive-hash verification passes; the rejected Puck Building and UNECA images must remain unassigned."
    replace_once(register,old_gate,new_gate)

    doc=ROOT/"docs/FULL-PENDING-TASK-RECONCILIATION-20261208.md"
    with doc.open("a",encoding="utf-8") as stream:
        stream.write("\n\n## 9 December 2026 follow-on — additional contextual photography\n\nThe exact source review run 48359832986 and visual-review artifact 16312337322 accepted one contextual photograph: an ADEF meeting at the African Union headquarters, Addis Ababa, 24 June 2016, for the AU ECOSOCC civil-society / democratic-resilience book-call listing. It is historical institutional context only, not the book call, an ECOSOCC event or its contributors. The original Commons source, creator, CC BY-SA 4.0 licence, truthful caption, and exact 1200x630 / 640x336 responsive JPEG hashes are pinned.\n\nThe Puck Building candidate for Thrive Capital was rejected because the source and SEC filing do not establish a current visual association with the named fellowship; it remains unassigned. Africa Hall at UNECA was rejected because the original 800x600 source is dark and visibly soft after resizing; do not upscale it or use it for the Mo Ibrahim Leadership Fellowship. Both routes remain unresolved and photo-review-required.\n\nThe exact live baseline is 74 source-reviewed photographs plus two owner-approved photographs across 79 pages, with three outstanding routes: AU ECOSOCC, Thrive Capital and Mo Ibrahim/UNECA. The ADEF asset is candidate code only until merged and deployed. Do not claim a coverage increase until the strict live catalogue audit verifies the AU ECOSOCC route, both responsive image hashes and dimensions, and local attribution after deployment.\n")

    note=ROOT/"docs/EDITORIAL-IMAGE-GAP-CONTINUATION-20261209B.md"
    note.write_text("""# Editorial image-gap continuation — 9 December 2026

The reviewed Commons batch is tied to source-review run 48359832986, commit b1d2660970eb537faa421970f0828f1bc460d8b5, artifact 16312337322, and ZIP SHA-256 bdea7e9c25fb9006d10d8452562498f0cf0c45b95611a0f62e055117821c5453.

## Accepted contextual photo

- **AU ECOSOCC civil-society / democratic-resilience book call** — ADEF meeting at the African Union headquarters, Addis Ababa, 24 June 2016. It is historical institutional context only, not the book call, an ECOSOCC event or its contributors. The original Commons source, creator, CC BY-SA 4.0 licence, truthful caption, and exact 1200x630 / 640x336 responsive JPEG hashes are pinned.

## Rejections retained

- **Thrive Capital Summer Fellowship 2027** — Puck Building candidate rejected because the source and SEC filing do not establish a current visual association with the named fellowship. Keep it unassigned; do not infer the fellowship is pictured at that building.
- **Mo Ibrahim Leadership Fellowship / UNECA** — Africa Hall candidate rejected because the original 800x600 source is dark and visibly soft after resizing. Do not upscale or publish it.

## Release boundary

The ADEF asset is private candidate code until merged and deployed. The exact live baseline is 74 source-reviewed photographs plus two owner-approved photographs across 79 pages, with three gaps: AU ECOSOCC, Thrive Capital and Mo Ibrahim/UNECA. Do not claim a coverage increase until the strict live catalogue audit verifies the AU ECOSOCC route, both desktop/mobile files, hashes, dimensions and local attribution after deployment.

""",encoding="utf-8")
    print("PASS: one exact source- and visually reviewed contextual photo packaged; Puck Building and UNECA rejections preserved; no production coverage count asserted.")

if __name__=="__main__":
    main()
