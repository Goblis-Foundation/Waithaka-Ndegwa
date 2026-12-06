#!/usr/bin/env python3
"""Offline validation of the reviewed CEGA Berkeley image and attribution."""
import hashlib,json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=json.loads(r'''{"revision":"20261206-berkeley-v1","checked_on":"2026-12-06","photos":[{"id":"berkeley-memorial-glade-2022","file":"Memorial glade at UC Berkeley in the morning (cropped).jpg","width":4032,"height":2512,"sha1":"b1106819ae6dca629bd6b68024d1f4901df363e3","source":"https://commons.wikimedia.org/wiki/File:Memorial_glade_at_UC_Berkeley_in_the_morning_%28cropped%29.jpg","credit":"Gabriel Classon ( Flickr )","license":"CC BY 2.0","license_url":"https://creativecommons.org/licenses/by/2.0/","alt":"Memorial Glade, Sather Tower and the library at UC Berkeley.","caption":"UC Berkeley campus, photographed on 4 February 2022. The selected source was cropped by its uploader in March 2023; the website preview is fitted without further cropping. Institutional context, not a photograph of CEGA fellows.","opportunities":["cega-african-research-fellowship-2027-2028"],"articles":[]}]}''')
PROOF=json.loads(r'''{"revision":"20261206-berkeley-v1","visual_review":"The 1200×630 preview from artifact 15986122471 was visually inspected. It shows Memorial Glade, Sather Tower and surrounding UC Berkeley buildings in morning light. Source credit and licence verified; fitted without further cropping, not an image of fellowship recipients. Exact two derivative hashes and immutable Git blobs verified.","photos":[{"id":"berkeley-memorial-glade-2022","source":"https://commons.wikimedia.org/wiki/File:Memorial_glade_at_UC_Berkeley_in_the_morning_%28cropped%29.jpg","credit":"Gabriel Classon ( Flickr )","license":"CC BY 2.0","license_url":"https://creativecommons.org/licenses/by/2.0/","source_sha1":"b1106819ae6dca629bd6b68024d1f4901df363e3","files":[{"name":"berkeley-memorial-glade-2022-20261206-berkeley-v1.jpg","bytes":144409,"sha256":"ef73443d55d74306c53b6f924ec8344fae393863067cccca9799a99c59781e61"},{"name":"berkeley-memorial-glade-2022-20261206-berkeley-v1-small.jpg","bytes":42193,"sha256":"e20d96746a481ccd302dc34bceb7d0486e72bc4444c8980014884f4236def941"}]}]}''')
def main():
    root=ROOT/"assets/images/editorial-photos-berkeley"
    if json.loads((ROOT/"app/content/editorial-photo-berkeley-20261206.json").read_text())!=CAT or json.loads((root/"provenance.json").read_text())!=PROOF:
        raise ValueError("Reviewed Berkeley photo metadata changed")
    expected={"provenance.json"}
    for photo in PROOF["photos"]:
        for item in photo["files"]:
            name=item["name"];path=root/name
            if name in expected or path.is_symlink() or not path.is_file():raise ValueError("Missing or duplicate photo")
            data=path.read_bytes()
            if len(data)!=item["bytes"] or data[:2]!=b"\xff\xd8" or data[-2:]!=b"\xff\xd9" or hashlib.sha256(data).hexdigest()!=item["sha256"]:
                raise ValueError("Reviewed Berkeley derivative changed: "+name)
            expected.add(name)
    if len(expected)!=3 or {p.name for p in root.iterdir()}!=expected:raise ValueError("Incorrect Berkeley asset inventory")
    print("PASS: one reviewed Berkeley campus photo, two immutable derivatives and full source attribution.")
if __name__=="__main__":main()
