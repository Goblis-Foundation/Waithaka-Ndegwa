#!/usr/bin/env python3
"""Fail closed on stale, missing, or mixed live application revisions. No writes."""
import argparse
import json
import re
import sys
import time
import urllib.error
import urllib.request

ORIGIN = "https://www.waithakandegwa.com"
ROUTES = ("/healthz", "/", "/opportunities")
HEADER = "X-Waithaka-Release"
SHA = re.compile(r"[a-f0-9]{40}\Z")

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None

def request(path):
    if path not in ROUTES:
        raise ValueError("Unexpected revision probe path")
    req = urllib.request.Request(ORIGIN + path, method="GET", headers={
        "User-Agent": "Waithaka-Release-Identity/1.0",
        "Cache-Control": "no-cache, no-store", "Pragma": "no-cache",
        "Accept": "application/json" if path == "/healthz" else "text/html",
        "Connection": "close",
    })
    with urllib.request.build_opener(NoRedirect()).open(req, timeout=18) as response:
        return response.status, response.headers.get_all(HEADER, []), response.read(2_000_001)

def verdict(expected, path, result):
    status, identities, body = result
    if status != 200:
        return "Unexpected HTTP status"
    if identities != [expected]:
        return "Missing, stale, or ambiguous live revision"
    if len(body) > 2_000_000:
        return "Response exceeds verification limit"
    if path == "/healthz":
        try:
            if json.loads(body).get("ok") is not True:
                return "Application health is not ready"
        except (ValueError, AttributeError):
            return "Invalid health response"
    elif b"<main" not in body.lower() or b"<h1" not in body.lower():
        return "Missing public content landmarks"
    return None

def verify(expected, attempts=1, fetch=request, pause=time.sleep):
    if not SHA.fullmatch(expected) or not 1 <= attempts <= 12:
        raise ValueError("Invalid expected revision or bounded attempts")
    # Require every route to report the exact revision in two consecutive
    # complete passes. This detects stale/mixed instances during rolling deploys.
    consecutive = 0
    for _ in range(attempts + 1):
        errors = []
        for path in ROUTES:
            try:
                error = verdict(expected, path, fetch(path))
            except Exception as exc:
                error = type(exc).__name__
            if error:
                errors.append(path + ": " + error)
        if not errors:
            consecutive += 1
            if consecutive == 2:
                print("PASS: exact live revision " + expected + " on all three public routes in two consecutive passes.", flush=True)
                return True
        else:
            consecutive = 0
            print("Revision verification: " + "; ".join(errors), flush=True)
        pause(3)
    return False

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--expected", required=True)
    parser.add_argument("--attempts", type=int, default=1)
    args = parser.parse_args()
    if not verify(args.expected, args.attempts):
        sys.exit("Exact release not verified; do not attribute acceptance to this revision.")
if __name__ == "__main__":
    main()
