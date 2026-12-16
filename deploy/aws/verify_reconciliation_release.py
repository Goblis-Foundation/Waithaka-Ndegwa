#!/usr/bin/env python3
"""Read-only acceptance of monthly archive, contact rules and uniform footer."""
from __future__ import annotations
import re
from pathlib import Path
import urllib.error
import urllib.parse
import urllib.request
from verify_promotion_release import verify as verify_promotion
from verify_experience_release import verify as verify_experience
from monthly_archive_contract import monthly_archive_visible

BASE = 'https://www.waithakandegwa.com'
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None
OPENER = urllib.request.build_opener(NoRedirect())

def read(path: str, expected: int = 200):
    request = urllib.request.Request(BASE + path, headers={'User-Agent':'Waithaka-Reconciliation-Acceptance/1.0','Cache-Control':'no-cache'})
    try:
        response = OPENER.open(request, timeout=25)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        if response.code != expected:
            raise RuntimeError('Unexpected response for ' + path + ': ' + str(response.code))
        return response.read(2 * 1024 * 1024).decode('utf-8'), response.headers

def home_brand_styles(home: str, fetch=read) -> str:
    """Check the exact inline bytes or a single versioned first-party fallback."""
    inline = re.findall(r'<style data-source="brand-refresh\.css">(.*?)</style>', home, re.S)
    links = re.findall(r'<link\b[^>]*\brel="stylesheet"[^>]*\bhref="([^"]*assets/css/brand-refresh\.css[^"]*)"', home, re.I)
    if len(inline) + len(links) != 1:
        raise RuntimeError('Expected one active brand stylesheet')
    if inline:
        css = inline[0]
    else:
        url = urllib.parse.urlsplit(links[0])
        if (url.scheme != 'https' or url.netloc != urllib.parse.urlsplit(BASE).netloc
                or url.path != '/assets/css/brand-refresh.css' or url.fragment
                or not re.fullmatch(r'v=[0-9]{1,16}', url.query)):
            raise RuntimeError('Unexpected brand stylesheet URL')
        css, _ = fetch(url.path + '?' + url.query)
    if css.encode('utf-8') != (Path(__file__).resolve().parents[2] / 'assets/css/brand-refresh.css').read_bytes():
        raise RuntimeError('Brand styles differ from the reviewed release')
    return css

def verify() -> None:
    home, _ = read('/')
    archive, _ = read('/monthly-roundup')
    if not monthly_archive_visible(archive, BASE):
        raise RuntimeError('Monthly archive release is not visible')
    for path in ['/contact','/professional-information','/start-here']:
        text, _ = read(path)
        if re.search(r'Invite me to speak|Speaking / event invitation|speaking invitation|Speaking &amp; media background', text, re.I):
            raise RuntimeError('Retired invitation remains visible: ' + path)
        if 'Personal views.' not in text or 'brand-refresh.css' not in text:
            raise RuntimeError('Shared footer is not applied: ' + path)
    contact, _ = read('/contact?type=speaking')
    if 'value="speaking"' in contact or 'data-location-fields' not in contact or 'name="county"' not in contact or 'name="region"' not in contact:
        raise RuntimeError('Current contact purposes or shared location fields differ')
    if contact.count('<option value="Nyeri"') != 1 or 'name="phone_code"' not in contact:
        raise RuntimeError('County/phone controls are missing')
    css = home_brand_styles(home)
    if 'grid-template-columns:repeat(3,minmax(0,1fr))' not in css or 'body .site-footer .footer-note' not in css or 'font-variant-numeric:tabular-nums' not in css:
        raise RuntimeError('Uniform views/counter styles are not deployed')
    for path in ['/portal/monthly-roundup','/portal/correspondence','/portal/reconciliation']:
        _, headers = read(path, 302)
        location = urllib.parse.urlparse(headers.get('Location','')).path
        if location != '/portal/login' or 'no-store' not in headers.get('Cache-Control','') or 'noindex' not in headers.get('X-Robots-Tag',''):
            raise RuntimeError('Protected workspace requires owner access: ' + path)
    _, headers = read('/client/client-contact/' + '0' * 32, 403)
    if 'no-store' not in headers.get('Cache-Control',''):
        raise RuntimeError('Client location route is not private')
    verify_promotion()
    verify_experience()
    print('PASS: monthly archive, retired speaking invitations, shared country/county controls, uniform views/counter footer and private workspace boundaries. No form, email or newsletter was submitted.')

if __name__ == '__main__':
    verify()
