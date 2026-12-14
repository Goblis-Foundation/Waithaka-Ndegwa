#!/usr/bin/env python3
"""Read-only public release acceptance. Never submits a real enquiry or payment."""
from html.parser import HTMLParser
from urllib.request import Request, build_opener, HTTPRedirectHandler
from urllib.error import HTTPError
from urllib.parse import urlparse, parse_qs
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
        if not {'/opportunities','/my-thoughts','/founders/submit','/promote','/contact'}<=links:
            failures.append('missing directory destinations')
        if '/contribute' in links:failures.append('unexpected global Support link')
        if any(p=='/resources' or p.startswith('/resources/') for p in links):failures.append('retired learning resource destination')
    if 'unified-experience.css' not in html or 'unified-experience.js' not in html:failures.append('shared experience assets missing')
    if failures:raise RuntimeError('Public page/SEO acceptance failed: '+path+': '+', '.join(failures))

# Independently pin the approved public category contract, not the database.
CATEGORY_LABELS=[
    ('','All categories'),('scholarship','Scholarships'),('fellowship','Fellowships'),
    ('research','Research opportunities'),('grant','Individual grants'),
    ('training','Courses and training'),('competition','Competitions and awards'),
    ('accelerator','Founder programmes'),('startup-capital','Founder funding'),
    ('conference','Conferences and events'),('call','Other calls')]
RESOURCE_LINKS=[('/opportunities/jobs',''),('/events',''),('/ubunifu',''),('/ubunifu','jikimu-access')]

class CategoryNavigation(HTMLParser):
    def __init__(self):
        super().__init__();self.groups={};self.nav=None;self.link=None
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='nav':
            self.nav=a.get('aria-label')
            if self.nav in ('Opportunity categories','Employment and institutional resources','Article topics'):
                if self.nav in self.groups:raise RuntimeError('Duplicate category navigation')
                self.groups[self.nav]=[]
        if tag=='a' and self.nav in self.groups:
            self.link=[a.get('href',''),a.get('aria-current',''),[]]
    def handle_data(self,data):
        if self.link is not None:self.link[2].append(data)
    def handle_endtag(self,tag):
        if tag=='a' and self.link is not None:
            href,current,parts=self.link
            self.groups[self.nav].append((href,current,' '.join(''.join(parts).split())))
            self.link=None
        if tag=='nav':self.nav=None

def same_origin_link(href):
    p=urlparse(href);base=urlparse(BASE)
    if p.scheme or p.netloc:
        if p.scheme!=base.scheme or p.netloc!=base.netloc:raise RuntimeError('External category destination')
    if not p.path.startswith('/') or p.path.startswith('//'):raise RuntimeError('Invalid category destination')
    return p

def verify_category_navigation(html,path='/opportunities',selected=''):
    p=CategoryNavigation();p.feed(html);p.close()
    cats=p.groups.get('Opportunity categories',[]);resources=p.groups.get('Employment and institutional resources',[])
    if len(cats)!=len(CATEGORY_LABELS):raise RuntimeError('Unexpected opportunity category count')
    for (href,current,label),(key,expected) in zip(cats,CATEGORY_LABELS):
        u=same_origin_link(href)
        if label!=expected or u.path!=path or u.fragment or parse_qs(u.query)!=({'type':[key]} if key else {}):
            raise RuntimeError('Opportunity category label or destination changed')
        if (current=='page')!=(key==selected):raise RuntimeError('Incorrect selected opportunity category')
    if len(resources)!=len(RESOURCE_LINKS):raise RuntimeError('Institutional resource count changed')
    for (href,_,label),(expected_path,fragment) in zip(resources,RESOURCE_LINKS):
        u=same_origin_link(href)
        if not label or u.path!=expected_path or u.fragment!=fragment or u.query:
            raise RuntimeError('Institutional resource destination changed')

def verify():
    for path,marker in [('/explore','All sections'),('/advertise','Suitability comes before payment.'),('/advertising-policy','Advertising with care.')]:
        html,_=read(path)
        verify_public_page(path,html,marker)
    for path,query,selected in [('/opportunities','',''),('/opportunities','?type=scholarship','scholarship'),('/opportunities/country/kenya','','')]:
        html,_=read(path+query)
        verify_category_navigation(html,path,selected)
    print('PASS: live personal opportunity category labels, selected filters, country destinations and separate institutional resources.')
    html,headers=read('/promote');p=Page();p.feed(html)
    if not p.country or not p.phone or not {'county','sub_county','city','phone','advertising_category','suitability_ack'}<=p.fields or 'Town / Area' not in html:
        raise RuntimeError('Kenya-first intake or suitability controls missing')
    if 'no-store' not in headers.get('Cache-Control','') or 'noindex' not in p.robots:raise RuntimeError('Private intake boundary changed')
    home,_=read('/');about,_=read('/about');verify_shared_asset(home)
    for marker in ['Building with purpose.','Areas of focus','Energy &amp; Environmental Sustainability','Innovation &amp; Technology']:
        if marker not in home or marker not in about:raise RuntimeError('Professional focus missing: '+marker)
    for marker in ['Integrity and accountability','People and nature in harmony','Goal 2030','Why I write']:
        if marker not in about:raise RuntimeError('Required professional purpose marker missing')
    media,_=read('/professional-information');story,_=read('/my-thoughts/impact-driven-inspiration')
    for path,html in [('/',home),('/about',about),('/professional-information',media),('/my-thoughts/impact-driven-inspiration',story)]:
        lowered=html.lower()
        for retired in ['bosco boys','salesians of don bosco','riara university','gakanga primary school','morrisson primary school','muhuri muchiri high school','mjengo university','early-learning','"alumniof"','full high school education','my educational journey']:
            if retired in lowered:raise RuntimeError('Superseded personal material on '+path)
    if 'My Work, Passions and Purpose' not in story:raise RuntimeError('Professional introduction was not refreshed')
    for social_asset in ['linkedin','facebook','x','instagram','threads','youtube','tiktok']:
        if '/assets/images/social/'+social_asset+'.png' not in home:raise RuntimeError('Public social icon missing: '+social_asset)
    if 'https://www.threads.com/@iwaithakaw' not in home or 'https://www.threads.com/@iwaithakaw' not in about:raise RuntimeError('Owner-declared Threads link missing')
    for retired_resource in ['/resources','/resources/problem-interview-worksheet','/resources/problem-interview-worksheet/download']:
        retired_html,_=read(retired_resource,410)
        if 'www.ubunifuinstitute.com' not in retired_html:raise RuntimeError('Retired resource missing Ubunifu direction')
    for retired_asset in ['/assets/images/journey/early-learning.webp','/assets/images/journey/early-learning-480w.webp']:
        read(retired_asset,410)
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
