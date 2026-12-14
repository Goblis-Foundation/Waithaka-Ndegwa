(() => {
  const root = document.querySelector('[data-live-voice]');
  if (!root) return;
  const form = root.querySelector('[data-live-form]');
  const status = root.querySelector('[data-live-status]');
  const start = root.querySelector('[data-live-start]');
  const stop = root.querySelector('[data-live-stop]');
  const closeExisting = root.querySelector('[data-live-close-existing]');
  const player = root.querySelector('[data-live-audio]');
  const captions = { 'session.input_transcript.delta': root.querySelector('[data-live-input]'), 'session.output_transcript.delta': root.querySelector('[data-live-output]') };
  const usage = root.querySelector('[data-live-usage]');
  let peer = null, stream = null, channel = null, requestSent = false, ending = false, started = false, finished = false, timer = null, sessionId = null;
  const say = text => { status.textContent = text; };
  function requestBody(action, fields = {}) {
    const data = new FormData();
    data.set('csrf', form.elements.csrf.value);
    data.set('action', action);
    for (const [key, value] of Object.entries(fields)) data.set(key, value);
    return data;
  }
  async function post(action, fields) {
    const response = await fetch(root.dataset.endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error', body: requestBody(action, fields) });
    const result = await response.json();
    if (!response.ok) throw new Error(typeof result.error === 'string' ? result.error : 'The session operation could not be confirmed.');
    return result;
  }
  function releaseMic() {
    if (stream) for (const track of stream.getTracks()) { track.enabled = false; track.stop(); }
  }
  function releaseTransport() {
    releaseMic();
    clearTimeout(timer);
    if (channel) { try { channel.close(); } catch (_) {} channel = null; }
    if (peer) { try { peer.close(); } catch (_) {} peer = null; }
    player.pause(); player.srcObject = null; player.hidden = true;
  }
  async function end(reason, leaving = false) {
    if (ending && !leaving) return;
    ending = true; started = false; releaseMic(); clearTimeout(timer);
    if (start) start.disabled = true;
    if (stop) stop.disabled = true;
    const id = sessionId || (requestSent ? form.elements.request_id.value : null);
    if (!id) { releaseTransport(); if (!leaving) say(reason + ' Reload before starting again.'); return; }
    if (leaving) {
      try { navigator.sendBeacon(root.dataset.endpoint, requestBody('stop', { id })); } catch (_) {}
      releaseTransport(); return;
    }
    say(reason + ' Closing the provider session…');
    // Keep the event channel available during the hangup request.
    try {
      const result = await post('stop', { id });
      await new Promise(resolve => setTimeout(resolve, 1000));
      releaseTransport();
      say(result.state === 'hangup accepted' ? 'Provider accepted hangup. Reload before a new session.' : 'Hangup is unconfirmed. Reload and reconcile the previous session.');
    } catch (_) {
      releaseTransport();
      say('Microphone stopped. Provider closure is unconfirmed; reload and review the retained session.');
    }
  }
  function observe(event) {
    if (typeof event.data !== 'string' || event.data.length > 65536) { void end('Unexpected event.'); return; }
    let message;
    try { message = JSON.parse(event.data); } catch (_) { return; }
    if (!message || typeof message.type !== 'string') return;
    if (message.type === 'session.started' && !ending && !started) {
      started = true;
      if (stream) for (const track of stream.getAudioTracks()) track.enabled = true;
      say('Live · microphone active. Speak naturally.'); return;
    }
    if (message.type === 'session.closed') {
      finished = true;
      if (Number.isFinite(message.usage?.seconds) && message.usage.seconds >= 0) usage.textContent = 'Provider final duration event observed in this browser: ' + message.usage.seconds + ' seconds. Not an invoice or server-verified usage receipt.';
      if (!ending) void end('Provider reported session closure.');
      return;
    }
    if (message.type === 'error') { if (!ending) void end('Provider reported an error.'); return; }
    if (ending || !started || !Object.hasOwn(captions, message.type) || typeof message.delta !== 'string') return;
    const field = captions[message.type];
    if (field.value.length + message.delta.length > 18000) { void end('Transcript review buffer reached its limit.'); return; }
    field.value += message.delta; field.scrollTop = field.scrollHeight;
  }
  if (closeExisting) {
    closeExisting.hidden = false;
    closeExisting.addEventListener('click', async () => {
      closeExisting.disabled = true;
      try {
        const result = await post('stop', { id: form.elements.existing.value });
        say(result.state === 'hangup accepted' ? 'Provider accepted hangup. Reload the page.' : 'Closure remains unconfirmed. Review the original account.');
      } catch (error) { say(error.message); closeExisting.disabled = false; }
    });
  }
  if (!start || !stop) return;
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || typeof RTCPeerConnection !== 'function') {
    say('Live audio is unavailable in this browser. Use recordings or typed notes.'); return;
  }
  start.hidden = false; stop.hidden = false; stop.disabled = true;
  say('Ready when you explicitly consent and start.');
  start.addEventListener('click', async () => {
    if (!form.reportValidity() || ending || peer) return;
    start.disabled = true; stop.disabled = false;
    say('Requesting microphone permission…');
    try {
      const acquired = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true }, video: false });
      if (ending || document.hidden) { for (const track of acquired.getTracks()) track.stop(); throw new Error('Microphone capture cancelled.'); }
      stream = acquired;
      peer = new RTCPeerConnection();
      for (const track of stream.getAudioTracks()) { track.enabled = false; peer.addTrack(track, stream); }
      peer.addEventListener('track', event => {
        if (!ending && event.track.kind === 'audio') {
          player.srcObject = event.streams[0] || new MediaStream([event.track]);
          player.hidden = false; player.play().catch(() => say('Press Play if automatic audio playback is blocked.'));
        }
      });
      peer.addEventListener('connectionstatechange', () => {
        if (peer && ['failed','closed','disconnected'].includes(peer.connectionState) && !ending) void end('Connection ended.');
      });
      channel = peer.createDataChannel('oai-events');
      channel.addEventListener('message', observe);
      channel.addEventListener('close', () => { if (!ending) void end('Event channel closed.'); });
      const offer = await peer.createOffer();
      if (ending) throw new Error('Capture cancelled.');
      await peer.setLocalDescription(offer);
      if (ending || document.hidden) throw new Error('Capture cancelled.');
      say('Connecting to OpenAI. Microphone remains muted until ready.');
      requestSent = true;
      timer = setTimeout(() => { if (!started) void end('Startup timed out.'); }, 25000);
      const result = await post('start', { request_id: form.elements.request_id.value, consent: '1', entity: form.elements.entity.value, sdp: peer.localDescription.sdp });
      sessionId = result.id;
      if (ending || !peer) {
        try { await post('stop', { id: sessionId }); } catch (_) {}
        return;
      }
      await peer.setRemoteDescription({ type: 'answer', sdp: result.sdp });
      clearTimeout(timer);
      timer = setTimeout(() => { if (!started) void end('Provider startup event not received.'); }, 15000);
      const deadline = Math.max(0, Math.min(300, Number(result.seconds) || 0));
      setTimeout(() => { if (!ending) void end('Local five-minute session limit reached.'); }, deadline * 1000);
    } catch (error) {
      if (!ending) {
        if (requestSent) await end('Startup could not be confirmed.');
        else { ending = true; releaseTransport(); say('Microphone or connection unavailable. Reload or use the existing recorder.'); stop.disabled = true; }
      }
    }
  });
  stop.addEventListener('click', () => { void end('Microphone stopped.'); });
  document.addEventListener('visibilitychange', () => { if (document.hidden && (stream || requestSent)) void end('Page hidden; microphone stopped.'); });
  window.addEventListener('pagehide', () => { if (stream || requestSent) void end('Page closed.', true); });
})();
