'use strict';
const {measureBooking} = require('./public_brand_navigation_booking.cjs');

/**
 * Read-only synthetic acceptance for the public Waithaka Ndegwa site.
 * No credentials, login attempts, content submission, payment or posting.
 * Lab timings and axe findings are signals, not physical-device or field-CWV proof.
 */
const fs = require('node:fs');
const path = require('node:path');
const { chromium, firefox, webkit } = require('playwright');
const engines = { chromium, firefox, webkit };
const engine = process.env.SENTINEL_BROWSER || 'chromium';
const scope = process.env.SENTINEL_SCOPE || 'daily';
const expectedRelease = process.env.SENTINEL_EXPECTED_RELEASE || '';
if (!Object.hasOwn(engines, engine) || !['daily','cross-browser'].includes(scope) || (expectedRelease && !/^[a-f0-9]{40}$/.test(expectedRelease))) throw new Error('Invalid bounded browser, scope or expected release');
const axeSource = require('axe-core').source;

const ORIGIN = 'https://www.waithakandegwa.com';
const output = process.env.SENTINEL_EVIDENCE_DIR || path.join(process.cwd(), 'live-sentinel-evidence');
const dailyTargets = [
  { slug: 'home', path: '/', public: true },
  { slug: 'start-here', path: '/start-here', public: true },
  { slug: 'explore', path: '/explore', public: true },
  { slug: 'search', path: '/search', public: true },
  { slug: 'contact', path: '/contact', public: true },
  { slug: 'book', path: '/book', public: true },
  { slug: 'contribute', path: '/contribute', public: true },
  { slug: 'newsletter', path: '/newsletter', public: true },
  { slug: 'founder-submit', path: '/founders/submit', public: true },
  { slug: 'opportunities', path: '/opportunities', public: true, exactPath: true,
    links: ['/opportunities/countries', '/opportunities/jobs', '/opportunities/suggest', '/opportunities/submit'] },
  { slug: 'opportunity-countries', path: '/opportunities/countries', public: true, exactPath: true,
    links: ['/opportunities', '/opportunities/country/kenya'] },
  { slug: 'opportunity-kenya', path: '/opportunities/country/kenya', public: true, exactPath: true,
    links: ['/opportunities'] },
  { slug: 'opportunity-jobs', path: '/opportunities/jobs', public: true, exactPath: true,
    links: ['/opportunities', '/opportunities/submit'] },
  { slug: 'opportunity-suggest', path: '/opportunities/suggest', public: true, exactPath: true, noindex: true,
    fields: ['contact_name', 'contact_email', 'title', 'organisation', 'source_url', 'summary', 'person_eligible_ack', 'privacy_ack'] },
  { slug: 'opportunity-submit', path: '/opportunities/submit', public: true, exactPath: true, noindex: true,
    fields: ['contact_name', 'contact_email', 'organisation', 'title', 'privacy_ack', 'no_fee_ack'] },
  { slug: 'login', path: '/write/login', public: false }
];
const dailyScreens = [
  { name: 'small-mobile', width: 320, height: 700 },
  { name: 'mobile', width: 390, height: 844 },
  { name: 'tablet', width: 768, height: 1024 },
  { name: 'desktop', width: 1366, height: 768 }
];

// Preserve the existing 64-probe daily Chromium contract. Supplemental engines
// cover the same journeys plus the key editorial and country routes, at two
// representative viewport widths. Neither mode claims physical-device results.
const targets = scope === 'daily' ? dailyTargets : [...dailyTargets,
  { slug: 'my-thoughts', path: '/my-thoughts', public: true, exactPath: true },
  { slug: 'opportunity-malawi', path: '/opportunities/country/malawi', public: true, exactPath: true, links: ['/opportunities'] },
  { slug: 'monthly-roundup', path: '/monthly-roundup', public: true, exactPath: true },
  { slug: 'article-fintech', path: '/my-thoughts/africas-fintechs-are-becoming-banks', public: true, exactPath: true }
];
const screens = scope === 'daily' ? dailyScreens : dailyScreens.filter(screen => ['mobile','desktop'].includes(screen.name));

function limited(message) {
  return String(message || '').replace(/[\r\n]+/g, ' ').slice(0, 220);
}

async function inspect(browser, target, screen) {
  const label = target.slug + '-' + screen.name;
  const result = {
    path: target.path, viewport: screen.name, width: screen.width, engine,
    status: null, finalPath: null, title: '', metrics: {}, release: null, keyboard: [],
    accessibility: { violations: [], incomplete: 0 },
    pageErrors: [], failures: [], warnings: []
  };
  const context = await browser.newContext({
    viewport: { width: screen.width, height: screen.height },
    deviceScaleFactor: 1, reducedMotion: 'reduce',
    serviceWorkers: 'block', locale: 'en-KE'
  });
  try {
    // No external analytics/provider requests, cross-origin navigation or write methods.
    await context.route('**/*', route => {
      const req = route.request();
      let sameOrigin = false;
      try { sameOrigin = new URL(req.url()).origin === ORIGIN; } catch (_) {}
      if (sameOrigin && ['GET','HEAD'].includes(req.method())) return route.continue();
      return route.abort('blockedbyclient');
    });
    await context.addInitScript(() => {
      window.__wnSynthetic = { lcp: null, cls: 0 };
      try {
        new PerformanceObserver(list => {
          for (const entry of list.getEntries()) window.__wnSynthetic.lcp = entry.startTime;
        }).observe({ type: 'largest-contentful-paint', buffered: true });
      } catch (_) { /* unsupported browser entry type */ }
      try {
        new PerformanceObserver(list => {
          for (const entry of list.getEntries()) {
            if (!entry.hadRecentInput) window.__wnSynthetic.cls += entry.value;
          }
        }).observe({ type: 'layout-shift', buffered: true });
      } catch (_) { /* unsupported browser entry type */ }
    });
    const page = await context.newPage();
    page.on('pageerror', error => {
      if (result.pageErrors.length < 5) result.pageErrors.push(limited(error.message));
    });
    const navigate = () => page.goto(ORIGIN + target.path, {
      waitUntil: 'domcontentloaded', timeout: 30000
    });
    const response = target.path === '/book' ? await measureBooking(page, result, navigate) : await navigate();
    result.status = response ? response.status() : null;
    const release = response ? (response.headers()['x-waithaka-release'] || '') : '';
    result.release = /^[a-f0-9]{40}$/.test(release) ? release : null;
    if (expectedRelease && result.release !== expectedRelease) result.failures.push('Expected exact live revision not served.');
    await page.waitForTimeout(800);
    const final = new URL(page.url());
    result.finalPath = final.pathname;
    if (final.origin !== ORIGIN) result.failures.push('Navigation left the canonical HTTPS origin.');
    if (target.exactPath && (final.pathname !== target.path || final.search || final.hash)) {
      result.failures.push('Restored opportunity route redirected instead of rendering its exact path.');
    }
    if (result.status !== 200) result.failures.push('Expected HTTP 200; received ' + result.status + '.');

    const observed = await page.evaluate(expectedWidth => {
      const nav = performance.getEntriesByType('navigation')[0];
      const fcp = performance.getEntriesByName('first-contentful-paint')[0];
      const main = document.querySelectorAll('main');
      const headings = document.querySelectorAll('h1');
      const canonical = document.querySelector('link[rel="canonical"]');
      const robots = document.querySelector('meta[name="robots"]');
      const width = Math.max(document.documentElement.scrollWidth, document.body ? document.body.scrollWidth : 0);
      return {
        title: document.title || '',
        mainCount: main.length,
        h1Count: headings.length,
        formCount: document.querySelectorAll('form').length,
        fieldNames: [...document.querySelectorAll('main input[name], main select[name], main textarea[name]')].map(el => el.name),
        mainTextLength: main[0] ? (main[0].innerText || '').trim().length : 0,
        visibleLinks: main[0] ? [...main[0].querySelectorAll('a[href]')].filter(a => a.getClientRects().length > 0).map(a => { try { return new URL(a.href).pathname; } catch (_) { return ''; } }) : [],
        scrollWidth: width,
        overflowElements: width > expectedWidth + 2 ? [...document.querySelectorAll('body *')].map(el=>({tag:el.tagName,id:el.id||'',className:typeof el.className==='string'?el.className.slice(0,140):'',rect:el.getBoundingClientRect()})).filter(r=>r.rect.width>0&&r.rect.right>expectedWidth+2&&r.rect.left>=0).sort((a,b)=>b.rect.right-a.rect.right).slice(0,12).map(r=>({tag:r.tag,id:r.id,className:r.className,right:Math.round(r.rect.right),width:Math.round(r.rect.width)})) : [],
        canonical: canonical ? canonical.href : '',
        robots: robots ? robots.content : '',
        ttfbMs: nav ? Math.round(nav.responseStart) : null,
        domContentLoadedMs: nav ? Math.round(nav.domContentLoadedEventEnd) : null,
        fcpMs: fcp ? Math.round(fcp.startTime) : null,
        lcpMs: window.__wnSynthetic ? window.__wnSynthetic.lcp : null,
        cls: window.__wnSynthetic ? window.__wnSynthetic.cls : null
      };
    },screen.width);
    result.title = observed.title;
    result.metrics = {
      ttfbMs: observed.ttfbMs,
      domContentLoadedMs: observed.domContentLoadedMs,
      fcpMs: observed.fcpMs,
      lcpMs: observed.lcpMs === null ? null : Math.round(observed.lcpMs),
      cls: observed.cls === null ? null : Math.round(observed.cls * 10000) / 10000
    };
    result.formCount = observed.formCount;
    result.mainTextLength = observed.mainTextLength;
    if (observed.mainCount !== 1) result.failures.push('Expected exactly one main landmark.');
    if (observed.h1Count !== 1) result.failures.push('Expected exactly one H1.');
    if (target.slug === 'start-here') {
      if (observed.mainTextLength < 600) result.failures.push('Start Here is empty or missing its substantive public content.');
      for (const path of ['/my-thoughts', '/startup-journeys', '/watch', '/founders', '/contact']) {
        if (!observed.visibleLinks.includes(path)) result.failures.push('Start Here is missing the visible journey link ' + path + '.');
      }
    }
    for (const required of target.links || []) {
      if (!observed.visibleLinks.includes(required)) result.failures.push('Required opportunity navigation missing: ' + required + '.');
    }
    for (const field of target.fields || []) {
      if (!observed.fieldNames.includes(field)) result.failures.push('Required intake field missing: ' + field + '.');
    }
    if (target.fields && !observed.fieldNames.some(name => /csrf/i.test(name))) {
      result.failures.push('Required intake form is missing a CSRF field.');
    }
    if (target.noindex) {
      const headers = response ? response.headers() : {};
      if (!(observed.robots + ',' + (headers['x-robots-tag'] || '')).toLowerCase().includes('noindex')) {
        result.failures.push('Intake form should not be indexed.');
      }
    }
    if (observed.scrollWidth > screen.width + 2) {
      result.failures.push('Horizontal overflow: ' + observed.scrollWidth + 'px in ' + screen.width + 'px viewport. Elements: ' + JSON.stringify(observed.overflowElements));
    }
    if (target.public && observed.canonical) {
      try {
        if (new URL(observed.canonical).origin !== ORIGIN) {
          result.failures.push('Canonical link points outside the approved origin.');
        }
      } catch (_) { result.failures.push('Canonical link is malformed.'); }
    }
    if (!target.public) {
      const headers = response ? response.headers() : {};
      const robots = (observed.robots + ',' + (headers['x-robots-tag'] || '')).toLowerCase();
      if (!robots.includes('noindex')) result.failures.push('Private login page must be noindex.');
      if (!/private|no-store/i.test(headers['cache-control'] || '')) {
        result.failures.push('Private login page must disallow shared caching.');
      }
    }

    try {
      await page.addScriptTag({ content: axeSource });
      const audit = await page.evaluate(async () => {
        return window.axe.run(document, {
          runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }
        });
      });
      result.accessibility = {
        violations: audit.violations.map(v => ({ rule: v.id, impact: v.impact, elements: v.nodes.length,
          nodes: v.nodes.slice(0, 20).map(n => ({ target: n.target, summary: (n.failureSummary || '').slice(0, 800),
            contrast: [...n.any, ...n.all, ...n.none].map(c => c.data).filter(d => d && typeof d === 'object' && ('contrastRatio' in d || 'fgColor' in d)).map(d => ({ foreground: d.fgColor, background: d.bgColor, ratio: d.contrastRatio, expected: d.expectedContrastRatio })) })) })),
        incomplete: audit.incomplete.length
      };
      for (const violation of result.accessibility.violations) {
        result.failures.push('Automated WCAG A/AA rule violation: ' + violation.rule +
          ' (' + violation.elements + ' elements; ' + (violation.impact || 'impact not returned') + ').');
      }
    } catch (error) {
      result.failures.push('Accessibility scan did not complete: ' + limited(error.message));
    }
    if (scope === 'cross-browser') {
      // A real Tab sequence without clicking links or submitting forms. Record
      // visible focus and focus order observations, not an accessibility certificate.
      for (let step = 0; step < 8; step++) {
        try {
          await page.keyboard.press('Tab');
          const focus = await page.evaluate(() => {
            const el = document.activeElement;
            if (!el || el === document.body || el === document.documentElement) return null;
            const r = el.getBoundingClientRect(), css = getComputedStyle(el);
            return { tag: el.tagName, role: el.getAttribute('role') || '',
              label: (el.getAttribute('aria-label') || el.innerText || el.getAttribute('name') || '').trim().slice(0,100),
              visible: r.width > 0 && r.height > 0 && r.bottom > 0 && r.right > 0 && r.top < innerHeight && r.left < innerWidth,
              focusVisible: el.matches(':focus-visible'), outline: css.outlineStyle, outlineWidth: css.outlineWidth,
              boxShadow: css.boxShadow !== 'none' };
          });
          result.keyboard.push(focus);
          if (focus && !focus.visible) result.warnings.push('Keyboard focus visibility requires review at Tab step '+(step+1)+'.');
        } catch (error) { result.warnings.push('Keyboard probe incomplete: '+limited(error.message)); break; }
      }
      if (!result.keyboard.some(Boolean)) result.failures.push('No keyboard focusable element observed.');
      await page.evaluate(() => window.scrollTo(0, 0)).catch(() => {});
    }
    try {
      await page.screenshot({ path: path.join(output, label + '.png'), animations: 'disabled' });
    } catch (error) {
      result.warnings.push('Screenshot unavailable: ' + limited(error.message));
    }
  } catch (error) {
    result.failures.push('Read-only probe failed: ' + limited(error.message));
  } finally {
    await context.close();
  }
  console.log((result.failures.length ? 'FAIL ' : 'PASS ') + label +
    ' · HTTP ' + result.status + ' · ' + result.failures.length + ' acceptance failures · ' +
    result.accessibility.violations.length + ' axe rules for review');
  // Print bounded diagnostics as well as retaining the complete private run artifact.
  for (const failure of result.failures) console.log('  ' + label + ': ' + limited(failure));
  for (const rule of result.accessibility.violations) for (const node of rule.nodes || []) console.log('  axe evidence ' + label + ': ' + JSON.stringify({rule: rule.rule, target: node.target, summary: node.summary, contrast: node.contrast}).slice(0, 1400));
  return result;
}

async function main() {
  fs.mkdirSync(output, { recursive: true });
  const report = {
    purpose: 'Public read-only synthetic monitoring, not delivery/provider acceptance',
    timestampUtc: new Date().toISOString(),
    origin: ORIGIN,
    auditCodeRevision: process.env.GITHUB_SHA || '',
    browserEngine: engine, scope, expectedRelease: expectedRelease || null,
    note: 'Synthetic Playwright browser-engine and viewport probes, not Safari/iOS/Android hardware certification. Browser lab timings are not CrUX field Core Web Vitals. No form was submitted. Axe and keyboard observations require manual review. Without an expected release and matching response identities, results are an observational baseline, not release acceptance.',
    checks: [], summary: {}
  };
  let browser;
  try {
    browser = await engines[engine].launch({ headless: true });
    for (const screen of screens) {
      for (const target of targets) {
        report.checks.push(await inspect(browser, target, screen));
      }
    }
  } catch (error) {
    report.fatal = limited(error.message);
  } finally {
    if (browser) await browser.close();
    const liveRevisions = [...new Set(report.checks.map(x => x.release).filter(Boolean))];
    report.summary = {
      liveRevisions, unidentifiedProbes: report.checks.filter(x => !x.release).length,
      exactReleaseVerified: !!expectedRelease && report.checks.length === targets.length * screens.length && report.checks.every(x => x.release === expectedRelease),
      checks: report.checks.length,
      failedChecks: report.checks.filter(x => x.failures.length > 0).length,
      axeRulesForReview: report.checks.reduce((sum, x) => sum + x.accessibility.violations.length, 0)
    };
    fs.writeFileSync(path.join(output, 'report.json'), JSON.stringify(report, null, 2) + '\n');
  }
  if (report.fatal || report.summary.checks !== targets.length * screens.length ||
      report.summary.failedChecks > 0 || (expectedRelease && !report.summary.exactReleaseVerified)) {
    process.exitCode = 1;
  }
}

main().catch(error => {
  console.error('Sentinel could not complete: ' + limited(error.message));
  process.exitCode = 1;
});
