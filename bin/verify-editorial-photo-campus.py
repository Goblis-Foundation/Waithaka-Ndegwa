#!/usr/bin/env python3
"""Offline exact-source acceptance for the two visually reviewed campus photographs."""
import hashlib
import json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=json.loads(r'''{"revision":"20261207-campus-v1","checked_on":"2026-12-07","photos":[{"id":"mbzuai-multiuse-hall-2023","file":"Multiuse Hall of MBZUAI.jpg","width":5024,"height":3350,"sha1":"293a0151ca747215f9681fc59fadd194a4f630d9","source":"https://commons.wikimedia.org/wiki/File:Multiuse_Hall_of_MBZUAI.jpg","credit":"NNegm","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"The multiuse hall of Mohamed bin Zayed University of Artificial Intelligence, photographed in February 2023. University context only; not a photograph of 2027 scholarship recipients.","alt":"Multiuse hall at Mohamed bin Zayed University of Artificial Intelligence.","opportunities":["mbzuai-graduate-scholarships-2027"],"articles":[]},{"id":"ku-leuven-library-reading-room-2017","file":"KU Leuven Library.jpg","width":5760,"height":3840,"sha1":"8ac5fac3fe78ef03fcddf91b86ef79d7ba994e04","source":"https://commons.wikimedia.org/wiki/File:KU_Leuven_Library.jpg","credit":"Wentao Jiang","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","caption":"The KU Leuven Central Library reading room, photographed on 23 April 2017. KU Leuven confirms a 2027–2028 ICP Connect scholarship route in Food Technology. Institutional context only; not a photograph of scholarship recipients or their teaching facilities.","alt":"Reading room of the KU Leuven University Library in Belgium.","opportunities":["vliruos-icp-connect-scholarships-2027-2028"],"articles":[]}]}''')
PROOF=json.loads(r'''{"revision":"20261207-campus-v1","visual_review":"All four exact 1200x630 and 640x336 JPEG derivatives from source-review run 47784209924, artifact 16042618451, were visually inspected and SHA-256 verified; committed Git blob hashes match the reviewed bytes. University context only; no scholarship recipients or placement are represented.","photos":[{"id":"mbzuai-multiuse-hall-2023","source":"https://commons.wikimedia.org/wiki/File:Multiuse_Hall_of_MBZUAI.jpg","credit":"NNegm","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","source_sha1":"293a0151ca747215f9681fc59fadd194a4f630d9","files":[{"name":"mbzuai-multiuse-hall-2023-20261207-campus-v1.jpg","bytes":134830,"sha256":"f4a1aed7988def53cc6534665c7fbf0d74e99f66b888f4759e970ed82a7aefca"},{"name":"mbzuai-multiuse-hall-2023-20261207-campus-v1-small.jpg","bytes":43379,"sha256":"51c70ff3054630623309d37c86af17c69e4ae709466d3a29fd071ef0ad49ad4d"}]},{"id":"ku-leuven-library-reading-room-2017","source":"https://commons.wikimedia.org/wiki/File:KU_Leuven_Library.jpg","credit":"Wentao Jiang","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","source_sha1":"8ac5fac3fe78ef03fcddf91b86ef79d7ba994e04","files":[{"name":"ku-leuven-library-reading-room-2017-20261207-campus-v1.jpg","bytes":196795,"sha256":"ee0d655ea498ffbb1c29a998ae209f11b5b0ba5581de3ac5157e04302922cfbe"},{"name":"ku-leuven-library-reading-room-2017-20261207-campus-v1-small.jpg","bytes":65872,"sha256":"ddac4a80df3ba1136df388f74d7ba0e98d0d1ba8e8fc51c9d0ca690013918358"}]}]}''')
def verify():
    root=ROOT/"assets/images/editorial-photos-campus"
    if json.loads((ROOT/"app/content/editorial-photo-campus-20261207.json").read_text())!=CAT or json.loads((root/"provenance.json").read_text())!=PROOF:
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
    if len(expected)!=5 or {p.name for p in root.iterdir()}!=expected:
        raise ValueError("Unexpected photographic asset inventory")
    print("PASS: two contextual campus photographs and four exact reviewed responsive JPEGs.")
if __name__=="__main__":
    verify()
