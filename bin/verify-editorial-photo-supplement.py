#!/usr/bin/env python3
"""Verify the eight separately reviewed original photographs; preserve the first release."""
import hashlib, importlib.util, json, subprocess, tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-supplement-20261205.json"
DEST=ROOT/"assets/images/editorial-photos-supplement"
EXPECTED={"aalto-otaniemi-campus","dcu-oreilly-library","ihe-delft-water-education","urjc-campus-context","upjv-amiens-science-campus","belgrade-faculty-law","oviedo-gijon-engineering","urv-tarragona-rectorate"}
ACCEPTED_VARIANTS={
  "aalto-otaniemi-campus-20261205-photo-v2.jpg": "a383618f597b656968e0e986ff5e9bbcc072f2bf2bc3aeca8948439339b4d270",
  "aalto-otaniemi-campus-20261205-photo-v2-small.jpg": "cf307e872dc4a2143a7254830869125d90897995325e497e1c46cab63eb9d225",
  "dcu-oreilly-library-20261205-photo-v2.jpg": "ef561d86edcc30adfa0a4ca4198c8d6d3bbb5c53a02a324eb26226a768b5f6c9",
  "dcu-oreilly-library-20261205-photo-v2-small.jpg": "c53018f91df2e52745e48c6937471fc20ff23d014ad9c514ae895a37fb9994de",
  "ihe-delft-water-education-20261205-photo-v2.jpg": "8728dc75b413a38a0fa2c7878e9105ab885787f31dc2a4bfcc8bba595cdff23a",
  "ihe-delft-water-education-20261205-photo-v2-small.jpg": "533ca2e3b6e4a427880e742f2fd879ce70fed15fcf5d9bbfcff40754040ba451",
  "urjc-campus-context-20261205-photo-v2.jpg": "fe2e2d3e54a84f4549876c094dfefd18e7576529596c6644001227f613318624",
  "urjc-campus-context-20261205-photo-v2-small.jpg": "b110b72fd548012c0268ae0868b845df99f68eed7819254170afdb9c46d27e7e",
  "upjv-amiens-science-campus-20261205-photo-v2.jpg": "c878d29be19fdd447d452b5e897cc3712f4a0d3e532ab162dddd32348d81f8d5",
  "upjv-amiens-science-campus-20261205-photo-v2-small.jpg": "479bd0e3537f7b76d1763d02e58850068fbee66ecfe53c35ddc76178f690cab9",
  "belgrade-faculty-law-20261205-photo-v2.jpg": "04e0c18c414d46ff9d1594e367304ca0aaecb4a24878e1767d3ac4278a35afa0",
  "belgrade-faculty-law-20261205-photo-v2-small.jpg": "f79b338aa3e968214a2464ea69f66e44ed8bd20ace9df7a0dd3fc07447dfe55f",
  "oviedo-gijon-engineering-20261205-photo-v2.jpg": "a1ee85cd378b1491be22d2ab6f475b371601c8435e33d066da7252a24ed09dba",
  "oviedo-gijon-engineering-20261205-photo-v2-small.jpg": "fe6f05f7394be61a79c75587420499a53971630efd5e9dd64668403e91f60484",
  "urv-tarragona-rectorate-20261205-photo-v2.jpg": "a3fb862785c46e131f2c3ab343a7c7ed02191db4deb597e61b9d7d28babaa04e",
  "urv-tarragona-rectorate-20261205-photo-v2-small.jpg": "f795cd184485ea189b098a1b1d8e51c0be50073913a3ef2688d0681a700f9719"
}
def digest(raw):return hashlib.sha256(raw).hexdigest()
def catalogue():
    c=json.loads(CAT.read_text())
    if c["revision"]!="20261205-photo-v2" or len(c["photos"])!=8 or {p["id"] for p in c["photos"]}!=EXPECTED:raise ValueError("Unexpected supplemental catalogue")
    return c
def verify():
    c=catalogue();proof=json.loads((DEST/"provenance.json").read_text());pmap={p["id"]:p for p in c["photos"]}
    if proof["revision"]!=c["revision"] or len(proof["photos"])!=8 or {x["id"] for x in proof["photos"]}!=EXPECTED:raise ValueError("Unexpected provenance")
    names={"provenance.json"}
    for r in proof["photos"]:
        p=pmap[r["id"]]
        if r["source_sha1"]!=p["sha1"] or any(r[k]!=p[k] for k in ("source","credit","license","license_url")):raise ValueError("Source mismatch")
        prefix=p["id"]+"-"+c["revision"]
        if len(r["files"])!=2 or {x["name"] for x in r["files"]}!={prefix+".jpg",prefix+"-small.jpg"}:raise ValueError("Variant mismatch")
        for f in r["files"]:
            n=f["name"];names.add(n);path=DEST/n
            if path.is_symlink() or not path.is_file():raise ValueError("Invalid asset path")
            raw=path.read_bytes()
            if not raw.startswith(b"\xff\xd8") or len(raw)!=f["bytes"] or len(raw)>500000 or digest(raw)!=f["sha256"] or f["sha256"]!=ACCEPTED_VARIANTS.get(n):raise ValueError("Asset mismatch")
    if {p.name for p in DEST.iterdir()}!=names:raise ValueError("Unexpected asset inventory")
    print("PASS: eight reviewed source hashes and sixteen immutable responsive files.")
def compile_assets():
    c=catalogue()
    if DEST.exists() and any(DEST.iterdir()):raise ValueError("Do not replace existing compiled assets")
    DEST.mkdir(parents=True,exist_ok=True)
    spec=importlib.util.spec_from_file_location("base_compiler",ROOT/"bin/compile-editorial-photos.py")
    compiler=importlib.util.module_from_spec(spec);spec.loader.exec_module(compiler)
    evidence=[]
    with tempfile.TemporaryDirectory(prefix="photo-supplement-") as td:
        for p in c["photos"]:
            raw,source_hash=compiler.resolve(p)
            original=Path(td)/"source.jpg";original.write_bytes(raw)
            prefix=DEST/(p["id"]+"-"+c["revision"])
            subprocess.run(["php",str(ROOT/"bin/render-editorial-photo.php"),str(original),str(prefix),str(p["width"]),str(p["height"])],check=True)
            files=[]
            for suffix in (".jpg","-small.jpg"):
                dst=Path(str(prefix)+suffix);b=dst.read_bytes()
                files.append({"name":dst.name,"sha256":digest(b),"bytes":len(b)})
            evidence.append({"id":p["id"],"source":p["source"],"source_sha1":source_hash,"credit":p["credit"],"license":p["license"],"license_url":p["license_url"],"files":files})
            print("Verified source and compiled:",p["id"],source_hash,flush=True)
    (DEST/"provenance.json").write_text(json.dumps({"revision":c["revision"],"photos":evidence},indent=2)+"\n")
    verify()
if __name__=="__main__":
    import argparse
    ap=argparse.ArgumentParser();ap.add_argument("--compile",action="store_true")
    if ap.parse_args().compile:compile_assets()
    else:verify()
