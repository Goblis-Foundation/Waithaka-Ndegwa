#!/usr/bin/env python3
"""Verify the exact immutable photographic asset archive accepted in run 47520600174."""
from pathlib import Path
import argparse, hashlib, json, re, zipfile

ROOT=Path(__file__).resolve().parents[1]
CAT=ROOT/"app/content/editorial-photo-catalogue-20261205.json"
DEST=ROOT/"assets/images/editorial-photos"
PROVENANCE_SHA256="0f38f64e089909bd11dd2e0f4775ba66af792abfdd3b943101ebf529b4c31e43"
ARCHIVE_SHA256="63cfc65c0dd3dfa75fe851787a9b50123038f13f4fa9ee34d8643668b26c84c1"
def digest(raw):return hashlib.sha256(raw).hexdigest()
def expected_assets():
    c=json.loads(CAT.read_text())
    if c["revision"]!="20261205-photo-v1" or len(c["photos"])!=15:raise ValueError("Unexpected photographic release")
    photos={}
    for p in c["photos"]:
        key=p["id"]
        if not re.fullmatch("[a-z0-9-]+",key) or key in photos or not re.fullmatch("[0-9a-f]{40}",p["sha1"]):raise ValueError("Missing pinned source or duplicate image")
        photos[key]=p
    names={"provenance.json"}
    for key in photos:
        stem=key+"-"+c["revision"]
        names.update((stem+".jpg",stem+"-small.jpg"))
    return photos,names,c["revision"]
def check(read,names):
    photos,required,revision=expected_assets()
    if names!=required:raise ValueError("Unexpected photographic asset inventory")
    raw=read("provenance.json")
    if digest(raw)!=PROVENANCE_SHA256:raise ValueError("Photo provenance changed")
    proof=json.loads(raw)
    if proof["revision"]!=revision or len(proof["photos"])!=len(photos):raise ValueError("Wrong asset revision")
    seen=set()
    for r in proof["photos"]:
        key=r["id"]
        if key in seen or key not in photos:raise ValueError("Unreviewed photo")
        seen.add(key); p=photos[key]
        if r["source_sha1"]!=p["sha1"] or any(r[x]!=p[x] for x in ("source","credit","license","license_url")):raise ValueError("Reviewed source provenance mismatch: "+key)
        stem=key+"-"+revision
        if {f["name"] for f in r["files"]}!={stem+".jpg",stem+"-small.jpg"} or len(r["files"])!=2:raise ValueError("Unexpected photo variants")
        for f in r["files"]:
            b=read(f["name"])
            if not b.startswith(b"\xff\xd8") or len(b)!=f["bytes"] or len(b)>500000 or digest(b)!=f["sha256"]:raise ValueError("Compiled photo bytes changed: "+f["name"])
    return required
def verify_local():
    if not DEST.is_dir() or DEST.is_symlink():raise ValueError("Photo assets not installed")
    for p in DEST.iterdir():
        if p.is_symlink() or not p.is_file():raise ValueError("Invalid asset file")
    return check(lambda name:(DEST/name).read_bytes(),{p.name for p in DEST.iterdir()})
def import_archive(archive):
    if digest(archive.read_bytes())!=ARCHIVE_SHA256:raise ValueError("Unrecognised archive")
    with zipfile.ZipFile(archive) as z:
        names=z.namelist()
        if len(names)!=len(set(names)):raise ValueError("Duplicate archive entries")
        required=check(z.read,set(names))
        if DEST.exists() and any(DEST.iterdir()):raise ValueError("Refusing to overwrite existing photographic assets")
        DEST.mkdir(parents=True,exist_ok=True)
        for name in sorted(required):(DEST/name).write_bytes(z.read(name))
    verify_local()
if __name__=="__main__":
    parser=argparse.ArgumentParser();parser.add_argument("--import-archive",type=Path);args=parser.parse_args()
    if args.import_archive:import_archive(args.import_archive)
    files=verify_local()
    print("PASS:",len(files)-1,"immutable photo variants; exact provenance and original source digests verified.")
