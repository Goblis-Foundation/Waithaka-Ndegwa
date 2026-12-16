#!/usr/bin/env python3
"""Anonymous, read-only observation; never certify private enrolment or finance."""
import argparse
import datetime as dt
import json
import re
import ssl
from html.parser import HTMLParser
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.request import Request, build_opener, HTTPRedirectHandler, HTTPSHandler

ENDPOINTS = {
    "source_capacity": "https://www.ubunifuinstitute.com/api/jikimu-foundation-access.php",
    "foundation_programme": "https://www.goblisfoundation.org/jikimu/",
    "foundation_entry": "https://www.goblisfoundation.org/join-jikimu/",
    "personal_handoff": "https://www.waithakandegwa.com/ubunifu",
}
LIMIT = 1048576
CAMPAIGN = "JIKIMU-FOUNDATION-1000"
TOP = {"ok", "resource", "access_provider", "delivery_provider", "capacity"}
CAP = {"campaign_code", "title", "capacity_mode", "accepting", "total", "reserved",
       "activated", "remaining", "waitlisted", "status", "reservation_hours"}
# Only the Foundation page can use its own root-relative link. The personal
# site must explicitly send the reader to the Foundation's public entry.
HANDOFF_LINKS = {
    "foundation_programme": {"/join-jikimu/", ENDPOINTS["foundation_entry"]},
    "personal_handoff": {ENDPOINTS["foundation_entry"]},
}


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def read(kind):
    # Fixed hosts, no query strings, authorization, cookies, redirects or POST.
    url = ENDPOINTS[kind]
    opener = build_opener(NoRedirect(), HTTPSHandler(context=ssl.create_default_context()))
    request = Request(url, method="GET", headers={
        "Accept": "application/json" if kind == "source_capacity" else "text/html",
        "Cache-Control": "no-cache",
        "User-Agent": "Waithaka-Jikimu-Public-Acceptance/1.0",
    })
    try:
        with opener.open(request, timeout=12) as response:
            body = response.read(LIMIT + 1)
            return response.status, response.headers.get_content_type(), body
    except HTTPError as exc:
        return exc.code, "", b""
    except (URLError, OSError, ValueError):
        return None, "", b""


def source_result(body):
    try:
        data = json.loads(body)
        if not isinstance(data, dict) or set(data) != TOP or data["ok"] is not True:
            return "contract_rejected"
        if data["resource"] != "jikimu_foundation_access" or data["access_provider"] != "Goblis Foundation · Jikimu" or data["delivery_provider"] != "Ubunifu Institute":
            return "contract_rejected"
        cap = data["capacity"]
        if not isinstance(cap, dict) or cap.get("campaign_code") != CAMPAIGN:
            return "contract_rejected"
        if set(cap) == CAP - {"capacity_mode", "accepting"} and type(cap.get("total")) is int:
            return "legacy_numeric_quota_observed"
        credit = set(cap) == (CAP - {"capacity_mode", "accepting"}) | {"unlimited"}
        if not credit and (set(cap) != CAP or type(cap["accepting"]) is not bool):
            return "contract_rejected"
        if not isinstance(cap["title"], str) or len(cap["title"]) > 150:
            return "contract_rejected"
        for key in ("reserved", "activated", "waitlisted", "reservation_hours"):
            if type(cap[key]) is not int or cap[key] < 0:
                return "contract_rejected"
        if cap["activated"] > cap["reserved"]:
            return "contract_rejected"
        if credit:
            if type(cap["unlimited"]) is not bool:
                return "contract_rejected"
            if cap["unlimited"] is True:
                return "open_policy_accepting" if cap["status"] == "active" and cap["total"] is None and cap["remaining"] is None else "contract_rejected"
            if type(cap["total"]) is not int or cap["total"] < 0 or type(cap["remaining"]) is not int or cap["remaining"] != max(0, cap["total"] - cap["reserved"]):
                return "contract_rejected"
            return "legacy_numeric_quota_observed" if cap["total"] > 0 else "open_policy_not_accepting"
        if cap["capacity_mode"] not in {"open", "unavailable"} or cap["total"] is not None or cap["remaining"] is not None:
            return "contract_rejected"
        if cap["capacity_mode"] != "open":
            return "source_scope_unavailable"
        if cap["status"] != "active" or cap["accepting"] is not True:
            return "open_policy_not_accepting"
        return "open_policy_accepting"
    except (ValueError, TypeError, KeyError, UnicodeError):
        return "contract_rejected"


class Handoff(HTMLParser):
    """Inspect the actual marked public section, not unrelated site text."""
    def __init__(self, kind):
        super().__init__(convert_charrefs=True)
        self.kind = kind
        self.depth = 0
        self.matches = 0
        self.text = []
        self.links = []

    def handle_starttag(self, tag, attrs):
        attributes = dict(attrs)
        marked = ((self.kind == "foundation_programme" and tag == "article" and
                   attributes.get("aria-labelledby") == "jikimu-approved-access") or
                  (self.kind == "personal_handoff" and tag == "section" and
                   "data-jikimu-access-handoff" in attributes))
        if marked:
            self.matches += 1
            self.depth = 1
            return
        if self.depth:
            if tag in {"section", "article"}:
                self.depth += 1
            if tag == "a":
                self.links.append(attributes.get("href", ""))

    def handle_endtag(self, tag):
        if self.depth and tag in {"section", "article"}:
            self.depth -= 1

    def handle_data(self, data):
        if self.depth:
            self.text.append(data)


def page_result(kind, body):
    try:
        text = body.decode("utf-8", errors="strict")
        if kind == "foundation_entry":
            # A reachable entry is not proof that a registration can be made.
            return "entry_reachable" if re.search(r"\bjikimu\b", text, re.I) else "entry_not_identified"
        parser = Handoff(kind)
        parser.feed(text)
        content = " ".join(" ".join(parser.text).split()).lower()
        if parser.matches != 1 or HANDOFF_LINKS[kind].isdisjoint(parser.links):
            return "handoff_not_verified"
        if re.search(r"\b1[,\s]?000\b", content):
            return "legacy_quota_copy_observed"
        if kind == "foundation_programme":
            expected = ("no fixed numerical limit", "verified actual eligible learning expenditure", "do not pay", "eligibility review", "admission")
        else:
            expected = ("no fixed numerical quota", "do not pay", "reviews eligibility", "admission", "confirm current participation")
        if not all(x in content for x in expected):
            return "policy_copy_not_verified"
        return "handoff_verified"
    except (ValueError, TypeError, UnicodeError):
        return "contract_rejected"


def classify(kind, response):
    http, mime, body = response
    if type(http) is not int:
        return {"http": None, "state": "unavailable"}
    if http != 200:
        return {"http": http, "state": "redirect_rejected" if http in {301,302,303,307,308} else "unexpected_http"}
    if len(body) > LIMIT:
        return {"http": http, "state": "response_too_large"}
    expected = "application/json" if kind == "source_capacity" else "text/html"
    if mime != expected:
        return {"http": http, "state": "unexpected_content_type"}
    result = source_result(body) if kind == "source_capacity" else page_result(kind, body)
    return {"http": http, "state": result}


def observe(reader=read):
    checks = {}
    for kind in ENDPOINTS:
        try:
            checks[kind] = classify(kind, reader(kind))
        except Exception:
            checks[kind] = {"http": None, "state": "unavailable"}
    expected = {"source_capacity": "open_policy_accepting", "foundation_programme": "handoff_verified",
                "foundation_entry": "entry_reachable", "personal_handoff": "handoff_verified"}
    return {"schema": "waithaka-jikimu-public-readback/v1",
            "observed_at": dt.datetime.now(dt.timezone.utc).isoformat(),
            "public_policy_handoff_verified": all(checks[k]["state"] == v for k,v in expected.items()),
            "checks": checks, "authenticated_partner_connection_verified": False,
            "learner_activation_verified": False, "actual_cost_settlement_verified": False,
            "private_data_retained": False, "mutations_performed": False}


if __name__ == "__main__":
    args = argparse.ArgumentParser()
    args.add_argument("--report", required=True, type=Path)
    a = args.parse_args()
    report = json.dumps(observe(), indent=2, sort_keys=True) + "\n"
    a.report.parent.mkdir(parents=True, exist_ok=True)
    a.report.write_text(report, encoding="utf-8")
    print(report, end="")
