#!/usr/bin/env python3
"""Offline, immutable source and asset verification for the two visually reviewed additions."""
import hashlib,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-aurora-each-20261205.json"
DEST=ROOT/"assets/images/editorial-photos-aurora-each"
REV="20261205-photo-v3"
RIGHTS=json.loads("{\"tartu-chemicum-laboratory\":{\"sha1\":\"4de82a5ccab7198cba95292cf0fa9c4820e631b5\",\"source\":\"https://commons.wikimedia.org/wiki/File:Chemicumi_labor.jpg\",\"credit\":\"PillePrix\",\"license\":\"CC BY 4.0\",\"license_url\":\"https://creativecommons.org/licenses/by/4.0/\",\"opportunity\":\"each-erasmus-mundus-analytical-chemistry-2027\"},\"aurora-prize-ceremony\":{\"sha1\":\"8588e260854af1d316cc27e05248fc9b696a9bcd\",\"source\":\"https://commons.wikimedia.org/wiki/File:Aurora_Prize_Ceremony.jpg\",\"credit\":\"Edbarseghyan\",\"license\":\"CC BY-SA 4.0\",\"license_url\":\"https://creativecommons.org/licenses/by-sa/4.0/\",\"opportunity\":\"aurora-humanitarian-research-grants\"}}")
HASHES=json.loads("{\"tartu-chemicum-laboratory-20261205-photo-v3.jpg\":\"bbc7f68b799f21e09433fd0b538aa4126dff885eab1c245d58bb2c3db2c668e7\",\"tartu-chemicum-laboratory-20261205-photo-v3-small.jpg\":\"90e22132f1d2c5bf865df0d29bd1df65566f04e2cf5ce23f35bcfde790bf72c1\",\"aurora-prize-ceremony-20261205-photo-v3.jpg\":\"c1b9cf1c8e74bc3134257768c1435ff609881844768dcca6f152ba48420cbd38\",\"aurora-prize-ceremony-20261205-photo-v3-small.jpg\":\"439ffdc57a2107ab920c23fe98d80f8c5b6b6f4a1b6d57cdc9c17de4bd1ed27d\"}")
def verify():
    cat=json.loads(CAT.read_text());proof=json.loads((DEST/"provenance.json").read_text())
    photos=cat["photos"];records=proof["photos"]
    if cat["revision"]!=REV or proof["revision"]!=REV or len(photos)!=2 or len(records)!=2 or {x["id"] for x in photos}!=set(RIGHTS) or {x["id"] for x in records}!=set(RIGHTS):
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
    print("PASS: two pinned original sources and four visually reviewed responsive assets, without runtime network.")
if __name__=="__main__":verify()
