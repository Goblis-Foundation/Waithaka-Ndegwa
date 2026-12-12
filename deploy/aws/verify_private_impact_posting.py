#!/usr/bin/env python3
"""Read-only production acceptance: selected protected workspaces and private previews are not public."""
import urllib.request
import urllib.error
from urllib.parse import urlparse

BASE="https://www.waithakandegwa.com"
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,req,fp,code,msg,headers,newurl):
        return None
opener=urllib.request.build_opener(NoRedirect)

for path in ("/portal/jobs","/portal/jobs/output","/portal/speeches","/portal/speeches/output","/portal/speeches/rehearse","/portal/travel","/portal/live-studio","/portal/google/search-reviews","/portal/activity","/portal/activity/template","/write/activity/callback/google_health","/portal/impact","/portal/publishing/automation","/portal/google/youtube","/portal/google/youtube/new","/portal/google/youtube/"+"0"*32+"/image","/portal/google/meet"):
    req=urllib.request.Request(BASE+path,headers={"Accept":"text/html","Cache-Control":"no-cache","User-Agent":"Waithaka-ReadOnly-Private-Check/1.0"})
    try:
        response=opener.open(req,timeout=20)
    except urllib.error.HTTPError as err:
        response=err
    with response:
        status=response.status
        location=response.headers.get("Location","")
        response_body=response.read(64000).decode("utf-8","replace")
    if status in (301,302,303,307,308):
        dest=urlparse(location)
        if dest.scheme!="https" or dest.netloc!="www.waithakandegwa.com" or dest.path != ("/write/login" if path.startswith("/write/") else "/portal/login"):
            raise RuntimeError(f"{path}: unexpected authentication redirect")
    elif status not in (401,403,404):
        raise RuntimeError(f"{path}: protected workspace unexpectedly accessible: HTTP {status}")
    if "data-search-reviews" in response_body or "fitness-report-form" in response_body or "fitness-connections-title" in response_body or "Read-only bearer token" in response_body or "Posting automation · actual readiness" in response_body or "data-youtube-actions" in response_body or "data-google-meet" in response_body:
        raise RuntimeError(f"{path}: private workspace content leaked to anonymous request")
    print("PASS: anonymous access remains blocked on "+path)
print("PASS: no private data, payments, posts or provider actions.")
