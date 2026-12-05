#!/usr/bin/env python3
"""Reconcile two historic public brand aliases against the exact deployed ZIP."""
import argparse
import hashlib
import json
import re
import struct
import subprocess
import time
import urllib.request
import zipfile
from pathlib import Path

ROOT="https://www.waithakandegwa.com"
ACCOUNT="466401734428"
REGION="af-south-1"
ASSETS={"social-default.png":(1200,630),"icon-source.png":(512,512)}
OLD={"social-default.png":"7c6dc18ea4b0ee262f83dede919b273d05cc3e1b","icon-source.png":"60c6a14b1cdc255007c6a3d7e52518d82e373221"}

# Independent audit #47538886935 found all three retired aliases even
# though deployment #306 saw fresh bytes. This is a known global edge incident,
# not evidence that a subsequent runner's local cache is stale.
INCIDENT_REFERENCE="wn-brand-cache-audit-47538886935"
INCIDENT_EXPECTED={
    "social-default.png":"aaa361a6fc5719ed02e5624977e6caae1a92135b6db41ed9c0626df1af64a170",
    "icon-source.png":"7bd08818ac94a783625ac0c0b40a62673e8639b6903ea56410a079f120c42022",
}

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self,*args):return None

def sha(data):return hashlib.sha256(data).hexdigest()
def blob(data):return hashlib.sha1(b"blob "+str(len(data)).encode()+b"\0"+data).hexdigest()

def approved_bundle(path,revision):
    if not re.fullmatch(r"[a-f0-9]{40}",revision):raise ValueError("Invalid revision")
    result={}
    with zipfile.ZipFile(path) as z:
        if z.namelist().count("app/release-identity.json")!=1 or json.loads(z.read("app/release-identity.json"))!={"schema":1,"revision":revision}:raise ValueError("Bundle identity differs")
        for name,dimensions in ASSETS.items():
            member="assets/images/"+name
            if z.namelist().count(member)!=1:raise ValueError("Missing or duplicate approved asset")
            if z.getinfo(member).file_size>2_000_000:raise ValueError("Unexpected asset size")
            data=z.read(member)
            if len(data)<24 or data[:8]!=b"\x89PNG\r\n\x1a\n" or struct.unpack(">II",data[16:24])!=dimensions or blob(data)==OLD[name]:raise ValueError("Retired or malformed artwork in release bundle")
            result[name]=sha(data)
    return result

def get(path):
    if not any(path=="/assets/images/"+n or path.startswith("/assets/images/"+n+"?v=") for n in ASSETS):raise ValueError("Unexpected asset request")
    req=urllib.request.Request(ROOT+path,headers={"User-Agent":"Waithaka-Brand-Reconciliation/1.0","Cache-Control":"no-cache"})
    with urllib.request.build_opener(NoRedirect()).open(req,timeout=20) as r:
        data=r.read(2_000_001)
        if r.status!=200 or r.headers.get_content_type()!="image/png" or len(data)>2_000_000:raise ValueError("Invalid public image response")
        return sha(data)

def aws(*args):
    return json.loads(subprocess.check_output(["aws",*args,"--region",REGION,"--output","json","--no-cli-pager"],text=True))

def invalidate(paths,caller_reference=None,pause=time.sleep):
    allowed={"/assets/images/"+name+"*" for name in ASSETS}
    if not paths or len(paths)!=len(set(paths)) or not set(paths)<=allowed:raise ValueError("Unexpected invalidation scope")
    if aws("sts","get-caller-identity").get("Account")!=ACCOUNT:raise ValueError("Wrong AWS account")
    stacks=aws("cloudformation","describe-stacks","--stack-name","waithaka-edge").get("Stacks",[])
    if len(stacks)!=1 or stacks[0].get("StackStatus") not in {"CREATE_COMPLETE","UPDATE_COMPLETE"}:raise ValueError("Edge stack not stable")
    values={v["OutputKey"]:v["OutputValue"] for v in stacks[0]["Outputs"]}
    dist=values.get("DistributionId","")
    if not re.fullmatch(r"[A-Z0-9]{8,24}",dist) or values.get("DistributionArn")!="arn:aws:cloudfront::"+ACCOUNT+":distribution/"+dist:raise ValueError("Wrong distribution identity")
    current=aws("cloudfront","get-distribution","--id",dist)["Distribution"]
    if current.get("ARN")!=values["DistributionArn"] or "www.waithakandegwa.com" not in current.get("DistributionConfig",{}).get("Aliases",{}).get("Items",[]):raise ValueError("Wrong site distribution")
    if caller_reference is not None and (caller_reference!=INCIDENT_REFERENCE or sorted(paths)!=sorted(allowed)):
        raise ValueError("Unexpected reviewed incident scope")
    # One identical caller reference + batch returns the previously created
    # invalidation, rather than creating a new one. Poll its returned status
    # without adding GetInvalidation permission to the deployment role.
    if caller_reference is None:
        import uuid
        caller_reference="wn-brand-stale-"+uuid.uuid4().hex
    batch={"Paths":{"Quantity":len(paths),"Items":sorted(paths)},"CallerReference":caller_reference}
    identity=None
    for attempt in range(24):
        r=aws("cloudfront","create-invalidation","--distribution-id",dist,"--invalidation-batch",json.dumps(batch,separators=(",",":")))["Invalidation"]
        if r.get("InvalidationBatch")!=batch or not r.get("Id") or identity is not None and r["Id"]!=identity:
            raise RuntimeError("CloudFront returned unexpected invalidation identity or paths")
        identity=r["Id"]
        if r.get("Status")=="Completed":return identity
        if r.get("Status")!="InProgress":raise RuntimeError("Unexpected CloudFront invalidation status")
        if attempt<23:pause(10)
    raise RuntimeError("CloudFront invalidation did not reach Completed within bounded verification")

def aliases(name):
    path="/assets/images/"+name
    return [path,path+"?v=20261205wn"] if name=="social-default.png" else [path]

def reconcile(expected,fetch=get,purge=invalidate,pause=time.sleep,reviewed_incident=False):
    checks=[];stale=[]
    # Fresh content-derived key must match the approved ZIP before invalidation.
    for name,digest in expected.items():
        fresh="/assets/images/"+name+"?v="+digest[:16]
        if fetch(fresh)!=digest:raise RuntimeError("Fresh asset differs from immutable bundle: "+name)
        wrong=[]
        for path in aliases(name):
            observed=fetch(path)
            checks.append({"path":path,"expected":digest,"before":observed})
            if observed!=digest:wrong.append(path)
        if wrong:stale.append("/assets/images/"+name+"*")
    if reviewed_incident:
        if expected!=INCIDENT_EXPECTED:raise ValueError("Reviewed incident applies only to the exact approved bundle bytes")
        # Use the independent stale-response evidence, even if this runner
        # now receives fresh bytes. The fixed request is globally scoped
        # to these two paths and is idempotent across release reruns.
        stale=sorted("/assets/images/"+name+"*" for name in ASSETS)
        invalidation=purge(stale,caller_reference=INCIDENT_REFERENCE)
    else:
        invalidation=purge(stale) if stale else None
    for attempt in range(18 if stale else 1):
        for row in checks:row["after"]=fetch(row["path"])
        if all(row["after"]==row["expected"] for row in checks):
            return {"verified":True,"invalidation":invalidation,"paths_invalidated":stale,"reviewed_incident":INCIDENT_REFERENCE if reviewed_incident else None,"checks":checks}
        if attempt<17:pause(10)
    return {"verified":False,"invalidation":invalidation,"paths_invalidated":stale,"reviewed_incident":INCIDENT_REFERENCE if reviewed_incident else None,"checks":checks}

def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--bundle",required=True);parser.add_argument("--expected-revision",required=True);parser.add_argument("--report",required=True)
    args=parser.parse_args()
    out=Path(args.report);out.parent.mkdir(parents=True,exist_ok=True)
    report={"revision":args.expected_revision,"verified":False}
    try:
        from verify_release_identity import verify
        if not verify(args.expected_revision):raise RuntimeError("Live release changed before cache reconciliation")
        expected=approved_bundle(args.bundle,args.expected_revision)
        report.update(reconcile(expected,reviewed_incident=expected==INCIDENT_EXPECTED))
    except Exception as exc:report["error"]=type(exc).__name__+": "+str(exc)[:300]
    out.write_text(json.dumps(report,indent=2)+"\n")
    print(json.dumps(report,indent=2))
    if not report["verified"]:raise SystemExit("Brand cache acceptance did not pass")
if __name__=="__main__":main()
