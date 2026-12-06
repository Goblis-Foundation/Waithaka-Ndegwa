#!/usr/bin/env python3
"""Offline, immutable source and asset verification for the one visually reviewed Choreomundus photograph."""
import hashlib,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-choreomundus-20261206.json"
DEST=ROOT/"assets/images/editorial-photos-choreomundus"
REV="20261206-photo-v1"
RIGHTS=json.loads("{\"vmu-central-building\":{\"sha1\":\"c4e1b3fbb9641575efa93eefe0e9436a30add3e1\",\"source\":\"https://commons.wikimedia.org/wiki/File:VDU_centras.JPG\",\"credit\":\"Vilensija\",\"license\":\"CC BY-SA 3.0\",\"license_url\":\"https://creativecommons.org/licenses/by-sa/3.0/\",\"opportunity\":\"choreomundus-erasmus-mundus-scholarships-2027\"}}")
HASHES=json.loads("{\"vmu-central-building-20261206-photo-v1.jpg\":\"6e778bddeafdf133838f2301486ad6cef4ed97c88b65c8435d4f71371fa2dcb8\",\"vmu-central-building-20261206-photo-v1-small.jpg\":\"197d58f632b7685ed1038115ec2c93bd1e6ec53d2022c93a50257664b518c668\"}")
def verify():
    cat=json.loads(CAT.read_text());proof=json.loads((DEST/"provenance.json").read_text())
    photos=cat["photos"];records=proof["photos"]
    if cat["revision"]!=REV or proof["revision"]!=REV or len(photos)!=1 or len(records)!=1 or {x["id"] for x in photos}!=set(RIGHTS) or {x["id"] for x in records}!=set(RIGHTS):
        raise ValueError("Unexpected reviewed catalogue")
    pm={p["id"]:p for p in photos}
    found=set()
    for record in records:
        r=RIGHTS[record["id"]];p=pm[record["id"]]
        if p["sha1"]!=r["sha1"] or record["source_sha1"]!=r["sha1"] or p["opportunities"]!=[r["opportunity"]] or p["articles"]!=[]:
            raise ValueError("Source or scope differs from visual review")
        for k in ("source","credit","license","license_url"):
            if record[k]!=r[k] or p[k]!=r[k]:raise ValueError("Attribution or reuse license differs")
        prefix=p["id"]+"-"+REV
        if len(record["files"])!=2 or {x["name"] for x in record["files"]}!={prefix+".jpg",prefix+"-small.jpg"}:raise ValueError("Wrong responsive variants")
        for f in record["files"]:
            name=f["name"];path=DEST/name
            if name in found or name not in HASHES or path.is_symlink() or not path.is_file():raise ValueError("Unexpected asset")
            raw=path.read_bytes();sha=hashlib.sha256(raw).hexdigest()
            if len(raw)!=f["bytes"] or len(raw)>500000 or not raw.startswith(bytes.fromhex("ffd8")) or sha!=f["sha256"] or sha!=HASHES[name]:raise ValueError("Reviewed asset bytes changed")
            found.add(name)
    if found!=set(HASHES) or {x.name for x in DEST.iterdir()}!=found|{"provenance.json"}:raise ValueError("Unexpected image inventory")
    print("PASS: one pinned original source and two visually reviewed responsive assets, without runtime network.")
if __name__=="__main__":verify()
