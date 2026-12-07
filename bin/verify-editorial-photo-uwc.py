#!/usr/bin/env python3
"""Offline exact-source acceptance for the visually reviewed UWC campus photograph."""
import hashlib
import json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=json.loads(r'''{"revision":"20261207-uwc-v1","checked_on":"2026-12-07","photos":[{"id":"uwc-east-africa-rafiki-hall-2018","file":"Rafiki Hall.jpg","width":4594,"height":3142,"sha1":"65b14f85df1f90cab5843cbc27bdb400890af584","source":"https://commons.wikimedia.org/wiki/File:Rafiki_Hall.jpg","credit":"Mwegelo","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"Rafiki Hall at the Moshi campus, photographed in 2018, now part of UWC East Africa. Context for the international school network; not a Malawi selection event or confirmation of any scholarship placement.","alt":"Rafiki Hall on the Moshi campus in Tanzania.","opportunities":["uwc-malawi-scholarships-2027"],"articles":[]}]}''')
PROOF=json.loads(r'''{"revision":"20261207-uwc-v1","visual_review":"The 1200x630 and 640x336 exact JPEG derivatives from source-review run 47767766991, artifact 16037076757, were inspected at both sizes and SHA-256 verified. Both Git blob hashes match reviewed bytes. Campus context only; no Malawi selection or placement is represented.","photos":[{"id":"uwc-east-africa-rafiki-hall-2018","source":"https://commons.wikimedia.org/wiki/File:Rafiki_Hall.jpg","credit":"Mwegelo","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","source_sha1":"65b14f85df1f90cab5843cbc27bdb400890af584","files":[{"name":"uwc-east-africa-rafiki-hall-2018-20261207-uwc-v1.jpg","bytes":223342,"sha256":"593cda013bcb6fd706df6250f5211de0faf3f84648e9c8ed9a50c50a451f3ef3"},{"name":"uwc-east-africa-rafiki-hall-2018-20261207-uwc-v1-small.jpg","bytes":69912,"sha256":"8709eccc761e83c4f70ba856d4aaa1c8e76a9f9fad9e7fd287df282a68803858"}]}]}''')
def verify():
    root=ROOT/"assets/images/editorial-photos-uwc"
    if json.loads((ROOT/"app/content/editorial-photo-uwc-20261207.json").read_text())!=CAT or json.loads((root/"provenance.json").read_text())!=PROOF:
        raise ValueError("Reviewed source identity, assignment, caption, rights or evidence changed")
    expected={"provenance.json"}
    for record in PROOF["photos"]:
        for f in record["files"]:
            name=f["name"];asset=root/name
            if name in expected or asset.is_symlink() or not asset.is_file():
                raise ValueError("Missing or duplicate reviewed JPEG")
            data=asset.read_bytes()
            if len(data)!=f["bytes"] or data[:2]!=b"\xff\xd8" or data[-2:]!=b"\xff\xd9" or hashlib.sha256(data).hexdigest()!=f["sha256"]:
                raise ValueError("Exact visually accepted photograph bytes changed: "+name)
            expected.add(name)
    if len(expected)!=3 or {p.name for p in root.iterdir()}!=expected:
        raise ValueError("Unexpected photographic asset inventory")
    print("PASS: one contextual UWC campus photograph and two exact reviewed responsive JPEGs.")
if __name__=="__main__":
    verify()
