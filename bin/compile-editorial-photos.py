#!/usr/bin/env python3
"""Compile exact reviewed Wikimedia photographs to local release assets.
No runtime network or arbitrary URLs; byte validation before decoding.
"""
from __future__ import annotations
import argparse, hashlib, json, re, subprocess, tempfile, urllib.parse, urllib.request, time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
CAT = ROOT / "app/content/editorial-photo-catalogue-20261205.json"
LIMIT = 24_000_000
UA = "WaithakaNdegwaEditorialPhotoRelease/1.0 (https://www.waithakandegwa.com/contact)"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None

def get(url, host, limit):
    u = urllib.parse.urlsplit(url)
    if u.scheme != "https" or u.hostname != host or u.username or u.password or u.port is not None:
        raise ValueError("Unexpected photograph source")
    for attempt in range(3):
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA})
            with urllib.request.build_opener(NoRedirect()).open(req, timeout=45) as res:
                raw = res.read(limit + 1)
                if len(raw) > limit: raise ValueError("Photo response exceeds bound")
                return raw
        except (OSError, TimeoutError):
            if attempt == 2: raise
            time.sleep(2 ** attempt)

def sha1_hex(s):
    if re.fullmatch("[0-9a-f]{40}", s): return s
    if re.fullmatch("[0-9a-z]{1,31}", s): return format(int(s, 36), "040x")
    raise ValueError("Unexpected source SHA-1")

def resolve(p):
    name = p["file"].replace(" ", "_")
    if not re.fullmatch(r"[^/\\\x00-\x1f]{1,180}\.jpg", name, re.I):
        raise ValueError("Invalid reviewed filename")
    stem = hashlib.md5(name.encode()).hexdigest()
    url = "https://upload.wikimedia.org/wikipedia/commons/" + stem[0] + "/" + stem[:2] + "/" + urllib.parse.quote(name)
    expected = p["sha1"]
    if not expected:
        # For records where Commons did not expose a checksum in the reviewed
        # source page, bind the exact reviewed upload minute and dimensions.
        params = urllib.parse.urlencode(dict(action="query", format="json", formatversion="2", prop="imageinfo",
             iiprop="timestamp|url|size|sha1|mime", titles="File:" + p["file"], iilimit="1"))
        doc = json.loads(get("https://commons.wikimedia.org/w/api.php?" + params, "commons.wikimedia.org", 200_000))
        info = doc["query"]["pages"][0]["imageinfo"][0]
        if not info["timestamp"].startswith(p["upload_minute"] + ":") or (info["width"], info["height"]) != (p["width"], p["height"]) or info["mime"] != "image/jpeg":
            raise ValueError("Reviewed image revision or geometry changed: " + p["id"])
        # Commons returns its canonical original file URL. Its storage path
        # is not a public contract; validate the origin and exact reviewed
        # filename, then use the API's digest and exact revision binding.
        resolved = urllib.parse.urlsplit(info["url"])
        original_path = urllib.parse.unquote(resolved.path)
        if (resolved.scheme != "https" or resolved.netloc != "upload.wikimedia.org"
                or resolved.query or resolved.fragment
                or not re.fullmatch(r"/wikipedia/commons/[0-9a-f]/[0-9a-f]{2}/[^/]+", original_path)
                or original_path.rsplit("/", 1)[1].replace(" ", "_") != name):
            raise ValueError("Unexpected canonical original file address: " + p["id"] + " (" + original_path[:240] + ")")
        url = info["url"]
        expected = sha1_hex(info["sha1"])
    if not re.fullmatch("[0-9a-f]{40}", expected):
        raise ValueError("No exact source digest")
    raw = get(url, "upload.wikimedia.org", LIMIT)
    if hashlib.sha1(raw).hexdigest() != expected or not raw.startswith(b"\xff\xd8"):
        raise ValueError("Reviewed photograph bytes changed: " + p["id"])
    return raw, expected

def compile_photos(out):
    catalog=json.loads(CAT.read_text())
    revision=catalog["revision"]
    if revision!="20261205-photo-v1": raise ValueError("Unexpected photographic release")
    out.mkdir(parents=True,exist_ok=True)
    evidence=[];seen=set()
    with tempfile.TemporaryDirectory(prefix="editorial-photo-originals-") as td:
        for p in catalog["photos"]:
            key=p["id"]
            if not re.fullmatch("[a-z0-9-]+",key) or key in seen: raise ValueError("Duplicate/unsafe photo id")
            seen.add(key)
            raw, source_hash=resolve(p)
            original=Path(td)/"source.jpg"; original.write_bytes(raw)
            prefix=out/(key+"-"+revision)
            subprocess.run(["php",str(ROOT/"bin/render-editorial-photo.php"),str(original),str(prefix),str(p["width"]),str(p["height"])],check=True)
            files=[]
            for suffix in (".jpg","-small.jpg"):
                dst=Path(str(prefix)+suffix)
                if not dst.is_file() or dst.stat().st_size>500000: raise ValueError("Missing or oversized output")
                files.append({"name":dst.name,"sha256":hashlib.sha256(dst.read_bytes()).hexdigest(),"bytes":dst.stat().st_size})
            evidence.append({"id":key,"source":p["source"],"source_sha1":source_hash,"credit":p["credit"],"license":p["license"],"license_url":p["license_url"],"files":files})
            print("Verified photographic source and local assets:", key, flush=True)
    (out/"provenance.json").write_text(json.dumps({"revision":revision,"photos":evidence},indent=2)+"\n")
    return sorted(p.name for p in out.iterdir() if p.is_file())

if __name__=="__main__":
    parser=argparse.ArgumentParser();parser.add_argument("--output-dir",type=Path,required=True);args=parser.parse_args()
    compile_photos(args.output_dir)
