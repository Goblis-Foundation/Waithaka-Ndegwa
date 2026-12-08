#!/usr/bin/env python3
"""Verify exact source provenance and responsive JPEGs for two contextual opportunity photos."""
import hashlib,json,subprocess
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-journalism-innovation-20261208.json"
ASSETS=ROOT/"assets/images/editorial-photos-journalism-innovation"
REVISION="20261208-journalism-innovation-v1"
EXPECTED={
 "tanzania-photographers-at-work-2016":("e51a720632c2208718d6c0b0ffc79ef53a748ca9","pulitzer-africa-reporting"),
 "bida-poly-building-tech-lab-2021":("f53f6b4e2cbf8531e3bae626fa05f80527f8e902","young-africa-innovates-nigeria-cohort-2-2026"),
}
def size(path):
 r=subprocess.run(["php","-r",'$s=getimagesize($argv[1]);if(!$s||$s["mime"]!=="image/jpeg")exit(2);echo $s[0]."x".$s[1];',str(path)],capture_output=True,text=True,check=True)
 return tuple(map(int,r.stdout.split("x")))
def main():
 c=json.loads(CAT.read_text());p=json.loads((ASSETS/"provenance.json").read_text())
 if c.get("revision")!=REVISION or p.get("revision")!=REVISION or len(c.get("photos",[]))!=2:raise ValueError("Unexpected catalogue/provenance revision")
 by={x["id"]:x for x in c["photos"]};proof={x["id"]:x for x in p["photos"]}
 if set(by)!=set(EXPECTED) or set(proof)!=set(EXPECTED):raise ValueError("Unexpected image inventory")
 required={"provenance.json"}
 for photo_id,(source_sha,slug) in EXPECTED.items():
  item=by[photo_id];record=proof[photo_id]
  if item["sha1"]!=source_sha or record["source_sha1"]!=source_sha or item["opportunities"]!=[slug] or item["articles"]:raise ValueError("Source or assignment changed: "+photo_id)
  if item["license"]!="CC BY-SA 4.0" or record["license"]!=item["license"] or record["source"]!=item["source"] or record["credit"]!=item["credit"]:raise ValueError("Source rights/attribution changed: "+photo_id)
  if len(record["files"])!=2:raise ValueError("Responsive variants missing")
  for f,dims in zip(sorted(record["files"],key=lambda x:x["name"]),[(640,336),(1200,630)]):
   path=ASSETS/f["name"];data=path.read_bytes()
   if path.is_symlink() or hashlib.sha256(data).hexdigest()!=f["sha256"] or len(data)!=f["bytes"] or size(path)!=dims or len(data)>500000:raise ValueError("Reviewed asset bytes/dimensions changed: "+f["name"])
   required.add(f["name"])
 if {x.name for x in ASSETS.iterdir()}!=required:raise ValueError("Unexpected asset directory contents")
 print("PASS: two source-verified contextual photos and four exact responsive variants.")
if __name__=="__main__":main()
