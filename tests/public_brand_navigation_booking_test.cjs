'use strict';
const {test} = require('node:test');
const assert = require('node:assert/strict');
const {EventEmitter} = require('node:events');
const {measureBooking, bookingDisplay} = require('./public_brand_navigation_booking.cjs');

test('booking states do not expose the offered time or treat failed checks as empty', () => {
  const original = global.document;
  try {
    for (const [selector, state] of [
      ['.booking-slots', 'shown'], ['.comm-empty', 'empty'], ['.comm-badge', 'paused'],
      ['[role="alert"]', 'unavailable'], ['unrecognised', 'unknown']
    ]) {
      const shell = {querySelector: query => query.includes(selector) ? {value: 'PRIVATE'} : null};
      global.document = {querySelector: () => shell};
      assert.equal(bookingDisplay(), state);
    }
    global.document = {querySelector: () => ({querySelector: () => ({value: 'PRIVATE'})})};
    assert.equal(bookingDisplay(), 'unavailable');
  } finally {
    if (original === undefined) delete global.document;
    else global.document = original;
  }
});

test('navigation is attempted once, retains only main-document timings and preserves failures', async () => {
  const page = new EventEmitter();
  const frame = {};
  page.mainFrame = () => frame;
  page.evaluate = async fn => {
    assert.equal(fn, bookingDisplay);
    return 'empty';
  };
  const response = {
    url: () => 'https://www.waithakandegwa.com/book',
    status: () => 200,
    request: () => ({isNavigationRequest: () => true, frame: () => frame})
  };
  for (const outcome of ['loaded', 'timeout', 'failed']) {
    const result = {width: 768};
    let calls = 0;
    const issue = new Error('PRIVATE');
    if (outcome === 'timeout') issue.name = 'TimeoutError';
    const run = measureBooking(page, result, async () => {
      calls++;
      page.emit('response', {...response, url: () => 'https://www.waithakandegwa.com/book/manage/PRIVATE'});
      page.emit('response', {...response, request: () => ({isNavigationRequest: () => false})});
      if (outcome !== 'failed') page.emit('response', response);
      if (outcome !== 'loaded') throw issue;
      return response;
    });
    if (outcome === 'loaded') assert.equal(await run, response);
    else await assert.rejects(run, error => error === issue);
    assert.equal(calls, 1);
    assert.equal(page.listenerCount('response'), 0);
    assert.equal(result.booking.outcome, outcome);
    assert.equal(result.booking.status, outcome === 'failed' ? null : 200);
    assert.equal(result.booking.availability, outcome === 'loaded' ? 'empty' : 'unknown');
    assert.equal(result.booking.headersMs === null, outcome === 'failed');
    assert.ok(result.booking.navigationMs >= 0);
    assert.doesNotMatch(JSON.stringify(result), /PRIVATE/);
  }
});
