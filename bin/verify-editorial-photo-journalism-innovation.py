#!/usr/bin/env python3
"""Verify exact source provenance and responsive JPEGs for two contextual opportunity photos."""
import hashlib,json,subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-journalism-innovation-20261208.json"
ASSETS=ROOT/"assets/images/editorial-photos-journalism-innovation"
REVISION="20261208-journalism-innovation-v1"
EXPECTED={
 "tanzania-photographers-at-work-2016":{
  "sha1":"e51a720632c2208718d6c0b0ffc79ef53a748ca9","slug":"pulitzer-africa-reporting",
  "file":"Photographers at work.jpg","width":5472,"height":3648,
  "source":"https://commons.wikimedia.org/wiki/File:Photographers_at_work.jpg","credit":"Fredynjeje",
  "caption":"Journalists and photographers covering the announcement of East African Award nominees in Tanzania on 11 November 2016. Regional reporting context only; no Pulitzer Center grant or assignment is implied.",
  "alt":"Journalists and photographers covering an event in Tanzania."
 },
 "bida-poly-building-tech-lab-2021":{
  "sha1":"f53f6b4e2cbf8531e3bae626fa05f80527f8e902","slug":"young-africa-innovates-nigeria-cohort-2-2026",
  "file":"Bida.Poly Building Tech Lab 205.jpg","width":6000,"height":4000,
  "source":"https://commons.wikimedia.org/wiki/File:Bida.Poly_Building_Tech_Lab_205.jpg","credit":"OtuNwachinemere",
  "caption":"Students carrying out practical work in the building technology laboratory at Federal Polytechnic Bida, Niger State, photographed on 6 September 2021. Applied technical-learning context; not a Young Africa Innovates participant, venue or programme activity.",
  "alt":"Students carrying out practical work in a building technology laboratory at Federal Polytechnic Bida, Nigeria."
 }
}
SOURCE_REVIEW={"run_id":47998129815,"artifact_id":16139942102,"artifact_sha256":"99f538b9ef3b65d4869334ddf36edec15834c37bea70f4fb251e15c0352ef5f8","head_sha":"f39bc5a16d011b0aca5826111dbc1b2455fcc61b"}
def size(path):
 r=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(path)],capture_output=True,text=True,check=True)
 return tuple(map(int,r.stdout.split("x")))
def main():
 c=json.loads(CAT.read_text());p=json.loads((ASSETS/"provenance.json").read_text())
 if c.get("revision")!=REVISION or p.get("revision")!=REVISION or len(c.get("photos",[]))!=2:raise ValueError("Unexpected catalogue/provenance revision")
 if p.get("source_review")!=SOURCE_REVIEW or p.get("visual_review_revision")!="20261208-journalism-innovation-visual-v1":raise ValueError("Exact source/visual review receipt changed")
 by={x["id"]:x for x in c["photos"]};proof={x["id"]:x for x in p["photos"]}
 if set(by)!=set(EXPECTED) or set(proof)!=set(EXPECTED):raise ValueError("Unexpected image inventory")
 required={"provenance.json"}
 for photo_id,expected in EXPECTED.items():
  item=by[photo_id];record=proof[photo_id]
  for key in ("sha1","file","width","height","source","credit","caption","alt"):
   if item.get(key)!=expected[key]:raise ValueError("Catalogue metadata changed: "+photo_id+" "+key)
  if record.get("source_sha1")!=expected["sha1"] or record.get("source")!=expected["source"] or record.get("credit")!=expected["credit"]:raise ValueError("Original source provenance changed: "+photo_id)
  if item.get("license")!="CC BY-SA 4.0" or item.get("license_url")!="https://creativecommons.org/licenses/by-sa/4.0/" or record.get("license")!=item["license"] or record.get("license_url")!=item["license_url"]:raise ValueError("Source reuse rights changed: "+photo_id)
  if item.get("opportunities")!=[expected["slug"]] or item.get("articles") or len(record.get("files",[]))!=2:raise ValueError("Contextual page assignment changed: "+photo_id)
  for f,dims in zip(sorted(record["files"],key=lambda x:x["name"]),[(640,336),(1200,630)]):
   path=ASSETS/f["name"];data=path.read_bytes()
   if path.is_symlink() or hashlib.sha256(data).hexdigest()!=f["sha256"] or len(data)!=f["bytes"] or size(path)!=dims or len(data)>500000:raise ValueError("Reviewed asset bytes/dimensions changed: "+f["name"])
   required.add(f["name"])
 if {x.name for x in ASSETS.iterdir()}!=required:raise ValueError("Unexpected asset directory contents")
 print("PASS: two source-verified contextual photos, exact visual review receipt and four responsive variants.")
if __name__=="__main__":main()
