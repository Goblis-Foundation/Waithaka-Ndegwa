#!/usr/bin/env python3
"""Offline exact-source acceptance for the two visually reviewed archival policy photographs."""
import hashlib
import json
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
CAT=json.loads(r'''{"revision":"20261207-policy-v1","checked_on":"2026-12-07","photos":[{"id":"ilo-geneva-headquarters-2012","file":"ILO Geneva.JPG","width":4320,"height":3240,"sha1":"810dbd483c8fd8639f95d4adde58f515bcff7c19","source":"https://commons.wikimedia.org/wiki/File:ILO_Geneva.JPG","credit":"BiiJii","license":"CC BY-SA 3.0","license_url":"https://creativecommons.org/licenses/by-sa/3.0/","caption":"The International Labour Organization headquarters in Geneva, photographed on 6 March 2012. Institutional context only; not a photograph of the 2026 East and Horn of Africa labour migration competitions or their participants.","alt":"International Labour Organization headquarters in Geneva, Switzerland.","opportunities":["ilo-safe-labour-migration-writing-competitions-2026"],"articles":[]},{"id":"industrial-policy-research-panel-2013","file":"1.1- Industrialization experiences in Africa and Asia (I) Q&A (10037348063).jpg","width":5760,"height":3840,"sha1":"8a8dcbe48b29f0bd6a245f84cf862ce667287bc7","source":"https://commons.wikimedia.org/wiki/File:1.1-_Industrialization_experiences_in_Africa_and_Asia_%28I%29_Q%26A_%2810037348063%29.jpg","credit":"UNU-WIDER from Helsinki, Finland","license":"CC BY 2.0","license_url":"https://creativecommons.org/licenses/by/2.0/","caption":"A UNU-WIDER panel on African and Asian industrialisation, photographed on 24 June 2013, with African Economic Research Consortium representation. Historical research context only; not a photograph of the 2026 AERC grant recipients or programme launch.","alt":"Research panel discussing industrialisation experiences in Africa and Asia.","opportunities":["aerc-industrial-policy-growth-africa-research-2026"],"articles":[]}]}''')
PROOF=json.loads(r'''{"revision":"20261207-policy-v1","visual_review":"All four exact 1200x630 and 640x336 JPEG derivatives from source-review run 47888191826, artifact 16089952294, were inspected and SHA-256 verified. Committed Git blob hashes match the reviewed bytes. ILO headquarters and the 2013 industrialisation panel provide archival context only; neither represents the 2026 opportunities or recipients.","photos":[{"id":"ilo-geneva-headquarters-2012","source":"https://commons.wikimedia.org/wiki/File:ILO_Geneva.JPG","credit":"BiiJii","license":"CC BY-SA 3.0","license_url":"https://creativecommons.org/licenses/by-sa/3.0/","source_sha1":"810dbd483c8fd8639f95d4adde58f515bcff7c19","files":[{"name":"ilo-geneva-headquarters-2012-20261207-policy-v1.jpg","bytes":165025,"sha256":"3632263cc6dd7fce0a29ffbdd437d9495f9a51ac26f1b6a602776cb061b48929"},{"name":"ilo-geneva-headquarters-2012-20261207-policy-v1-small.jpg","bytes":46333,"sha256":"d00dc962e1ddd152d3f4b09fda060c2cd9476eedb96024a831e37682e3c6c0d7"}]},{"id":"industrial-policy-research-panel-2013","source":"https://commons.wikimedia.org/wiki/File:1.1-_Industrialization_experiences_in_Africa_and_Asia_%28I%29_Q%26A_%2810037348063%29.jpg","credit":"UNU-WIDER from Helsinki, Finland","license":"CC BY 2.0","license_url":"https://creativecommons.org/licenses/by/2.0/","source_sha1":"8a8dcbe48b29f0bd6a245f84cf862ce667287bc7","files":[{"name":"industrial-policy-research-panel-2013-20261207-policy-v1.jpg","bytes":91132,"sha256":"e548474aba54218acbf9bfd565095f9f983638c42a50bca42b4f889e3c0652df"},{"name":"industrial-policy-research-panel-2013-20261207-policy-v1-small.jpg","bytes":32943,"sha256":"aef068796f00baf79bc26c8d56b4d5a52f38d019495cadac6cf8eab6df3a6975"}]}]}''')
def verify():
    root=ROOT/"assets/images/editorial-photos-policy"
    if json.loads((ROOT/"app/content/editorial-photo-policy-20261207.json").read_text())!=CAT or json.loads((root/"provenance.json").read_text())!=PROOF:
        raise ValueError("Reviewed source identity, assignment, caption, rights or evidence changed")
    expected={"provenance.json"}
    for record in PROOF["photos"]:
        for f in record["files"]:
            name=f["name"];asset=root/name
            if name in expected or asset.is_symlink() or not asset.is_file():
                raise ValueError("Missing or duplicate reviewed JPEG")
            data=asset.read_bytes()
            if len(data)!=f["bytes"] or data[:2]!=b"\xff\xd8" or data[-2:]!=b"\xff\xd9" or hashlib.sha256(data).hexdigest()!=f["sha256"]:
                raise ValueError("Exact visually accepted photograph bytes changed: "+name)
            expected.add(name)
    if len(expected)!=5 or {p.name for p in root.iterdir()}!=expected:
        raise ValueError("Unexpected photographic asset inventory")
    print("PASS: two contextual archival policy photographs and four exact reviewed responsive JPEGs.")
if __name__=="__main__":
    verify()
