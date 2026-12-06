#!/usr/bin/env python3
"""Offline integrity check for reviewed AIT and E-JUST responsive photographs."""
import hashlib,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=json.loads(r'''{"revision":"20261206-campus-v1","checked_on":"2026-12-06","photos":[{"id":"ait-library-2018","file":"Asian Institute of Technology - Library backyard view.jpg","width":3264,"height":2448,"sha1":"799927903dcfb3ba42e882a6a8ac575105f71297","source":"https://commons.wikimedia.org/wiki/File:Asian_Institute_of_Technology_-_Library_backyard_view.jpg","credit":"gorlapraveen","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","alt":"Library building at the Asian Institute of Technology.","caption":"Asian Institute of Technology library, photographed on 29 July 2018. Campus context only, not an image of scholarship recipients.","opportunities":["ait-scholarships-january-2027"],"articles":[]},{"id":"ejust-campus-entrance-2020","file":"E-JUST 1.jpg","width":1280,"height":721,"sha1":"237cd56f2c5d694c6d091394d3078fd699031e69","source":"https://commons.wikimedia.org/wiki/File:E-JUST_1.jpg","credit":"Abdelrhman 1990","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","alt":"Entrance of Egypt–Japan University of Science and Technology in New Borg El Arab.","caption":"E-JUST campus entrance, January 2020. The current source file was adjusted in August 2022. Campus context, not a photograph of TICAD9 scholarship recipients.","opportunities":["ejust-ticad9-african-scholarships-fall-2027"],"articles":[]}]}''')
PROOF=json.loads(r'''{"revision":"20261206-campus-v1","visual_review":"The selected AIT library and E-JUST entrance previews were visually reviewed. They show the institutions, not the 2027 scholarship cohort. Exact source credit, licence, and both responsive derivative identities were confirmed in workflow run 47644224496. The alternative AIT campus image remains a private preview and is not imported.","photos":[{"id":"ait-library-2018","source":"https://commons.wikimedia.org/wiki/File:Asian_Institute_of_Technology_-_Library_backyard_view.jpg","credit":"gorlapraveen","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","source_sha1":"799927903dcfb3ba42e882a6a8ac575105f71297","files":[{"name":"ait-library-2018-20261206-campus-v1.jpg","bytes":148993,"sha256":"b2225e84638e0d3fecd47a3955e7d2f99f83de05bba8c1813f83cfc0dd62d718"},{"name":"ait-library-2018-20261206-campus-v1-small.jpg","bytes":46643,"sha256":"0ccb244c004d06565c27731cbeae5de4b62fa9f3f4d51f500749f05012efd583"}]},{"id":"ejust-campus-entrance-2020","source":"https://commons.wikimedia.org/wiki/File:E-JUST_1.jpg","credit":"Abdelrhman 1990","license":"CC BY-SA 4.0","license_url":"https://creativecommons.org/licenses/by-sa/4.0/","source_sha1":"237cd56f2c5d694c6d091394d3078fd699031e69","files":[{"name":"ejust-campus-entrance-2020-20261206-campus-v1.jpg","bytes":145283,"sha256":"05c45ed64aa3bff6a9f8fc4dd53cb04b49f799c5f91137a898b9cf655a802701"},{"name":"ejust-campus-entrance-2020-20261206-campus-v1-small.jpg","bytes":52753,"sha256":"1046ea9635ee4f0936b4cf4664ba28ac5f47e19eb3e47d75ffadadf80949259c"}]}]}''')
def main():
    root=ROOT/"assets/images/editorial-photos-asia-egypt"
    if json.loads((ROOT/"app/content/editorial-photo-asia-egypt-20261206.json").read_text())!=CAT or json.loads((root/"provenance.json").read_text())!=PROOF:
        raise ValueError("Reviewed campus source metadata changed")
    expected={"provenance.json"}
    for photo in PROOF["photos"]:
        for f in photo["files"]:
            path=root/f["name"]
            if path.is_symlink() or not path.is_file() or f["name"] in expected:raise ValueError("Missing or duplicate derivative")
            data=path.read_bytes()
            if len(data)!=f["bytes"] or data[:2]!=b"\xff\xd8" or data[-2:]!=b"\xff\xd9" or hashlib.sha256(data).hexdigest()!=f["sha256"]:raise ValueError("Campus image changed")
            expected.add(f["name"])
    if len(expected)!=5 or {p.name for p in root.iterdir()}!=expected:raise ValueError("Incorrect campus asset inventory")
    print("PASS: two campus photographs, four immutable derivatives and full attribution.")
if __name__=="__main__":main()
