#!/usr/bin/env python3
"""Read-only public release acceptance. Never submits a real enquiry or payment."""
from html.parser import HTMLParser
from urllib.request import Request, build_opener, HTTPRedirectHandler
from urllib.error import HTTPError
from urllib.parse import urlparse
from pathlib import Path
import hashlib
import xml.etree.ElementTree as ET
BASE='https://www.waithakandegwa.com'
class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl): return None
opener=build_opener(NoRedirect())
def read(path, expected=200, extra_headers=None):
    headers={'User-Agent':'Waithaka-Experience-Acceptance/1.0','Cache-Control':'no-cache'}
    headers.update(extra_headers or {})
    try: response=opener.open(Request(BASE+path,headers=headers),timeout=25)
    except HTTPError as error: response=error
    with response:
        if response.code!=expected: raise RuntimeError('Unexpected response '+path+': '+str(response.code))
        return response.read(2*1024*1024).decode('utf-8'),response.headers
class Page(HTMLParser):
    def __init__(self):
        super().__init__();self.canonicals=[];self.h1=0;self.robots='';self.country=False;self.phone=False;self.fields=set();self.breadcrumb=False;self.scripts=[];self.links=[];self.heading_text=[];self.in_heading=False
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='h1': self.h1+=1;self.in_heading=True
        if tag=='a' and a.get('href'):self.links.append(a['href'])
        if tag=='link' and a.get('rel')=='canonical':self.canonicals.append(a.get('href'))
        if tag=='meta' and a.get('name')=='robots':self.robots=a.get('content','')
        if tag=='option' and a.get('value')=='Kenya' and 'selected' in a:self.country=True
        if tag=='input' and a.get('name')=='phone_code' and a.get('value')=='+254':self.phone=True
        if tag in ['input','select','textarea']:self.fields.add(a.get('name',''))
        if tag=='nav' and a.get('aria-label')=='Breadcrumb':self.breadcrumb=True
        if tag=='script' and a.get('src'):self.scripts.append(a['src'])
    def handle_endtag(self,tag):
        if tag=='h1':self.in_heading=False
    def handle_data(self,data):
        if self.in_heading:self.heading_text.append(data)

# Keep the production check independent of the PHP catalogue and its data.
OPPORTUNITY_LABELS = (
    ('', 'All categories'), ('scholarship', 'Scholarships'),
    ('fellowship', 'Fellowships'), ('research', 'Research opportunities'),
    ('grant', 'Individual grants'), ('training', 'Courses and training'),
    ('competition', 'Competitions and awards'), ('accelerator', 'Founder programmes'),
    ('startup-capital', 'Founder funding'), ('conference', 'Conferences and events'),
    ('call', 'Other calls'),
)
REFERRALS = (
    ('/opportunities/jobs', 'Jobs & volunteering'),
    ('https://www.ubunifuinstitute.com/', 'Visit Ubunifu Institute'),
    ('https://www.goblisfoundation.org/join-jikimu/', 'Jikimu supported learning'),
)


class OpportunityNavigation(HTMLParser):
    def __init__(self):
        super().__init__()
        self.groups = {}
        self.group = self.link = None

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        if tag == 'nav' and attrs.get('aria-label') in ('Opportunity categories', 'Employment and official referrals'):
            self.group = attrs['aria-label']
            if self.group in self.groups:
                raise RuntimeError('Duplicate opportunity navigation group')
            self.groups[self.group] = []
        if tag == 'a' and self.group:
            self.link = (attrs.get('href'), attrs.get('aria-current'), [])

    def handle_data(self, data):
        if self.link:
            self.link[2].append(data)

    def handle_endtag(self, tag):
        if tag == 'a' and self.link:
            href, current, text = self.link
            self.groups[self.group].append((href, current, ' '.join(''.join(text).split())))
            self.link = None
        if tag == 'nav':
            self.group = self.link = None


def verify_opportunity_navigation(html, path, selected=''):
    page = OpportunityNavigation()
    page.feed(html)
    page.close()
    categories = page.groups.get('Opportunity categories', [])
    referrals = page.groups.get('Employment and official referrals', [])
    if len(categories) != len(OPPORTUNITY_LABELS) or len(referrals) != len(REFERRALS):
        raise RuntimeError('Missing or extra opportunity categories or referrals on ' + path)
    for (href, current, label), (key, expected) in zip(categories, OPPORTUNITY_LABELS):
        target = path + ('?type=' + key if key else '')
        if href not in (target, BASE + target) or label != expected:
            raise RuntimeError('Incorrect label or destination for ' + expected + ' on ' + path)
        if current != ('page' if key == selected else None):
            raise RuntimeError('Incorrect selected category on ' + path)
    for (href, _, label), (target, expected) in zip(referrals, REFERRALS):
        allowed = (target, BASE + target) if target.startswith('/') else (target,)
        if href not in allowed or label != expected:
            raise RuntimeError('Incorrect official referral for ' + expected + ' on ' + path)


def verify_shared_asset(html):
    page=Page();page.feed(html)
    candidates=[u for u in page.scripts if urlparse(u).path=='/assets/js/unified-experience.js']
    if len(candidates)!=1:raise RuntimeError('Expected exactly one shared interaction script')
    parsed=urlparse(candidates[0]);base=urlparse(BASE)
    if parsed.netloc and (parsed.scheme!=base.scheme or parsed.netloc!=base.netloc):raise RuntimeError('Unexpected shared interaction origin')
    body,_=read(parsed.path+('?' + parsed.query if parsed.query else ''))
    expected=Path(__file__).resolve().parents[2]/'assets/js/unified-experience.js'
    if hashlib.sha256(body.encode('utf-8')).digest()!=hashlib.sha256(expected.read_bytes()).digest():
        raise RuntimeError('Live shared interaction script differs from the validated release')
    print('PASS: exact deployed shared-journey script hash, including complete optional-field review and edit controls.')

def verify_public_page(path,html,marker):
    p=Page();p.feed(html);p.close()
    failures=[]
    if marker not in html:failures.append('missing approved content marker')
    if p.h1!=1:failures.append('expected one main heading')
    if p.canonicals!=[BASE+path]:failures.append('incorrect canonical')
    if 'noindex' in p.robots.lower():failures.append('public page excluded from indexing')
    if not p.breadcrumb or 'BreadcrumbList' not in html:failures.append('missing visible or structured breadcrumb')
    if path=='/explore':
        heading=' '.join(''.join(p.heading_text).split())
        if heading!='All sections':failures.append('unexpected directory heading')
        links=set()
        for link in p.links:
            u=urlparse(link)
            if (not u.scheme and not u.netloc and u.path.startswith('/')) or (u.scheme=='https' and u.netloc==urlparse(BASE).netloc):
                links.add(u.path)
        if not {'/opportunities','/my-thoughts','/founders/submit','/startup-journeys','/promote','/contact'}<=links:
            failures.append('missing directory destinations')
        if '/contribute' in links:failures.append('unexpected global Support link')
    if 'unified-experience.css' not in html or 'unified-experience.js' not in html:failures.append('shared experience assets missing')
    if failures:raise RuntimeError('Public page/SEO acceptance failed: '+path+': '+', '.join(failures))

def verify_opportunity_pages():
    for path, selected in [('/opportunities', ''), ('/opportunities', 'scholarship'), ('/opportunities/country/kenya', '')]:
        html, _ = read(path + ('?type=' + selected if selected else ''))
        verify_opportunity_navigation(html, path, selected)
    print('PASS: individual categories, selected filters, country destinations and official referrals.')

def verify():
    verify_opportunity_pages()
    for path,marker in [('/explore','All sections'),('/advertise','Suitability comes before payment.'),('/advertising-policy','Advertising with care.')]:
        html,_=read(path)
        verify_public_page(path,html,marker)
    html,headers=read('/promote');p=Page();p.feed(html)
    if not p.country or not p.phone or not {'county','sub_county','city','phone','advertising_category','suitability_ack'}<=p.fields or 'Town / Area' not in html:
        raise RuntimeError('Kenya-first intake or suitability controls missing')
    if 'no-store' not in headers.get('Cache-Control','') or 'noindex' not in p.robots:raise RuntimeError('Private intake boundary changed')
    home,_=read('/');about,_=read('/about');verify_shared_asset(home)
    for marker in ['A meaningful life,','shared with others.']:
        if marker not in home or marker not in about:raise RuntimeError('Personal-purpose enrichment missing')
    for marker in ['My faith in God','People and nature in harmony','Areas of focus','Social Entrepreneurship','Goal 2030','Why I write']:
        if marker not in about:raise RuntimeError('Required personal story/purpose marker missing')
    media,_=read('/professional-information');intro,_=read('/my-thoughts/impact-driven-inspiration')
    for marker in ['Bosco Boys','Salesians of Don Bosco','Riara University','Gakanga Primary School','Morrisson Primary School','Muhuri Muchiri High School','Christ the King High School','St. Pius X Seminary','Mjengo University','full high school education','entire high school education','early-learning.webp','early-learning-480w.webp']:
        if marker.lower() in (home+about+media+intro).lower():raise RuntimeError('Retired public schooling material remains')
    for path,html in [('/',home),('/about',about),('/professional-information',media),('/my-thoughts/impact-driven-inspiration',intro)]:
        parsed=Page();parsed.feed(html)
        if any(urlparse(link).path.split('/')[1:2]==['resources'] and urlparse(link).netloc in ('','www.waithakandegwa.com','waithakandegwa.com','www.waithakandegwa.co.ke','waithakandegwa.co.ke') for link in parsed.links):raise RuntimeError('Retired resource link on '+path)
    for asset in ['early-learning.webp','early-learning-480w.webp']:
        read('/assets/images/journey/'+asset,410)
    xml,_=read('/publishing-sitemap.xml');root=ET.fromstring(xml);urls=[n.text for n in root.findall('.//{http://www.sitemaps.org/schemas/sitemap/0.9}loc')]
    if not {BASE+'/explore',BASE+'/advertise',BASE+'/advertising-policy',BASE+'/monthly-roundup'}<=set(urls):raise RuntimeError('Public discovery routes absent from sitemap')
    if any(urlparse(u).path.startswith(('/promote','/client','/write','/portal')) or '?' in u for u in urls):raise RuntimeError('Private or parameterised URL in public sitemap')
    for prefix in ['/write','/portal']:
        for suffix in ['/control-centre','/seo-checks']:
            _,h=read(prefix+suffix,302)
            if urlparse(h.get('Location','')).path!=prefix+'/login' or 'no-store' not in h.get('Cache-Control','') or 'noindex' not in h.get('X-Robots-Tag',''):raise RuntimeError('Owner workspace boundary failed: '+prefix+suffix)
    _,h=read('/write/login',308,{'Sec-Fetch-Mode':'navigate','Sec-Fetch-Dest':'document'})
    if h.get('Location')!=BASE+'/portal/login' or 'no-store' not in h.get('Cache-Control',''):raise RuntimeError('Legacy browser bookmark migration failed')
    login,h=read('/portal/login')
    if 'data-workspace-prefix="/portal"' not in login or 'no-store' not in h.get('Cache-Control','') or 'noindex' not in h.get('X-Robots-Tag',''):raise RuntimeError('Canonical Portal sign-in is not private or current')
    robots,_=read('/robots.txt')
    if 'Disallow: /portal' not in robots or 'Disallow: /write' not in robots:raise RuntimeError('Both private namespaces must be excluded from crawling')
    print('PASS: Kenya-default contact controls, suitability policy, public journeys, consistent assets, personal purpose, canonical/breadcrumb SEO, public-only sitemap and protected owner routes. No mutation performed.')
if __name__=='__main__':verify()
