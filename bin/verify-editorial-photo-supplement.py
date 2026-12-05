#!/usr/bin/env python3
"""Compile only the three separately reviewed original photographs; preserve the first release."""
import hashlib, importlib.util, json, subprocess, tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-supplement-20261205.json"
DEST=ROOT/"assets/images/editorial-photos-supplement"
EXPECTED={"aalto-otaniemi-campus","dcu-oreilly-library","ihe-delft-water-education"}
def digest(raw):return hashlib.sha256(raw).hexdigest()
def catalogue():
    c=json.loads(CAT.read_text())
    if c["revision"]!="20261205-photo-v2" or len(c["photos"])!=3 or {p["id"] for p in c["photos"]}!=EXPECTED:raise ValueError("Unexpected supplemental catalogue")
    return c
def verify():
    c=catalogue();proof=json.loads((DEST/"provenance.json").read_text());pmap={p["id"]:p for p in c["photos"]}
    if proof["revision"]!=c["revision"] or len(proof["photos"])!=3 or {x["id"] for x in proof["photos"]}!=EXPECTED:raise ValueError("Unexpected provenance")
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
            if not raw.startswith(b"\xff\xd8") or len(raw)!=f["bytes"] or len(raw)>500000 or digest(raw)!=f["sha256"]:raise ValueError("Asset mismatch")
    if {p.name for p in DEST.iterdir()}!=names:raise ValueError("Unexpected asset inventory")
    print("PASS: three reviewed source hashes and six immutable responsive files.")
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
