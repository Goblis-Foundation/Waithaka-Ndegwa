'use strict';
const {performance} = require('node:perf_hooks');

// Run in the page. Return a classification only. Never collect a date, time,
// form value, mailbox identity, error message or booking-management link.
function bookingDisplay() {
  const shell = document.querySelector('main .booking-shell');
  if (!shell) return 'unknown';
  if (shell.querySelector('[role="alert"],.notice.error')) return 'unavailable';
  if (shell.querySelector('.booking-slots input[name="slot"]:not(:disabled)')) return 'shown';
  if (shell.querySelector('.comm-empty')) return 'empty';
  if (shell.querySelector('.comm-badge')) return 'paused';
  return 'unknown';
}

// Observe the existing anonymous navigation. A timeout before DOMContentLoaded
// may still have response headers, so retain those independently of page.goto.
async function measureBooking(page, record, navigate) {
  const m = record.booking = {
    status: null, headersMs: null, navigationMs: null, outcome: 'pending', availability: 'unknown'
  };
  const start = performance.now();
  const elapsed = () => Math.round(performance.now() - start);
  const headers = response => {
    if (response.url() !== 'https://www.waithakandegwa.com/book') return;
    const req = response.request();
    if (req.isNavigationRequest() && req.frame() === page.mainFrame()) {
      m.status = response.status();
      m.headersMs = elapsed();
    }
  };
  page.on('response', headers);
  try {
    const response = await navigate();
    m.navigationMs = elapsed();
    m.outcome = m.status === 200 ? 'loaded' : 'http_error';
    if (m.status === 200 && response?.url() === 'https://www.waithakandegwa.com/book') {
      m.availability = await page.evaluate(bookingDisplay).catch(() => 'unknown');
    }
    return response;
  } catch (error) {
    m.navigationMs = elapsed();
    m.outcome = error.name === 'TimeoutError' ? 'timeout' : 'failed';
    throw error;
  } finally {
    page.off('response', headers);
    console.log('Booking browser observation', JSON.stringify({width: record.width, ...m}));
  }
}

module.exports = {measureBooking, bookingDisplay};
