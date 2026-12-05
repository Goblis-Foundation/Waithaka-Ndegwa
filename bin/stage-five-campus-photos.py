#!/usr/bin/env python3
"""One-time branch-local compilation of five source-pinned photographs."""
import hashlib,importlib.util,json,subprocess,tempfile
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/staged-five-campus-photos-20261205.json"
DEST=ROOT/"assets/images/editorial-photos-staged-five"
def sha256(b):return hashlib.sha256(b).hexdigest()
def verify():
    c=json.loads(CAT.read_text());proof=json.loads((DEST/"provenance.json").read_text())
    assert c["revision"]==proof["revision"]=="20261205-photo-v2" and len(c["photos"])==len(proof["photos"])==5
    expected={p["id"]:p for p in c["photos"]};names={"provenance.json"}
    assert set(expected)=={p["id"] for p in proof["photos"]}
    for r in proof["photos"]:
        p=expected[r["id"]];assert r["source_sha1"]==p["sha1"]
        assert all(r[k]==p[k] for k in ("source","credit","license","license_url"))
        prefix=p["id"]+"-"+c["revision"];assert {f["name"] for f in r["files"]}=={prefix+".jpg",prefix+"-small.jpg"}
        for f in r["files"]:
            names.add(f["name"]);path=DEST/f["name"];assert not path.is_symlink() and path.is_file()
            raw=path.read_bytes();assert raw.startswith(b"\xff\xd8") and 0<len(raw)<=500000 and len(raw)==f["bytes"] and sha256(raw)==f["sha256"]
    assert {p.name for p in DEST.iterdir()}==names and len(names)==11
    print("PASS: five source-pinned originals, ten responsive variants, exact staged inventory.")
def compile_assets():
    c=json.loads(CAT.read_text())
    assert c["revision"]=="20261205-photo-v2" and len(c["photos"])==5
    assert not DEST.exists() or not any(DEST.iterdir())
    DEST.mkdir(parents=True,exist_ok=True)
    spec=importlib.util.spec_from_file_location("base_compiler",ROOT/"bin/compile-editorial-photos.py")
    mod=importlib.util.module_from_spec(spec);spec.loader.exec_module(mod)
    rows=[]
    with tempfile.TemporaryDirectory(prefix="five-campus-photo-originals-") as td:
        for p in c["photos"]:
            raw,source_hash=mod.resolve(p);assert source_hash==p["sha1"]
            original=Path(td)/"source.jpg";original.write_bytes(raw);prefix=DEST/(p["id"]+"-"+c["revision"])
            subprocess.run(["php",str(ROOT/"bin/render-editorial-photo.php"),str(original),str(prefix),str(p["width"]),str(p["height"])],check=True)
            files=[]
            for suffix in (".jpg","-small.jpg"):
                dst=Path(str(prefix)+suffix);raw=dst.read_bytes();files.append({"name":dst.name,"sha256":sha256(raw),"bytes":len(raw)})
            rows.append({"id":p["id"],"source":p["source"],"source_sha1":source_hash,"credit":p["credit"],"license":p["license"],"license_url":p["license_url"],"files":files})
            print("Verified and compiled:",p["id"],source_hash,flush=True)
    (DEST/"provenance.json").write_text(json.dumps({"revision":c["revision"],"photos":rows},indent=2)+"\n")
    verify()
if __name__=="__main__":
    import sys
    if sys.argv[1:]==["--compile"]:compile_assets()
    elif not sys.argv[1:]:verify()
    else:raise SystemExit("Unsupported option")
