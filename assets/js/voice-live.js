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
  let peer = null, stream = null, channel = null, requestSent = false, ending = false, started = false, timer = null, expiryTimer = null, sessionId = null;
  let selected = null, entity = null, socket = null, audioContext = null, pcm = null, micSource = null, mutedGain = null, audioEnd = 0;
  const playing = new Set();
  const cameraChoice = root.querySelector('[data-camera-choice]');
  const cameraRoot = root.querySelector('[data-live-camera]');
  let cameraConsent = false, cameraAuthorized = false, camera = null;
  function cameraAvailable() { return selected === 'gemini' && cameraAuthorized && started && !ending && !!socket && socket.readyState === WebSocket.OPEN && !document.hidden; }
  function cameraSelection() {
    if (!cameraChoice) return;
    const enabled = form.elements.provider?.value === 'gemini';
    cameraChoice.hidden = !enabled;
    form.elements.camera_consent.disabled = !enabled;
    form.elements.camera_consent.checked = false;
  }
  function prepareCamera() {
    if (!cameraRoot || !cameraAvailable() || typeof window.createWaithakaLiveCamera !== 'function') return;
    cameraRoot.hidden = false;
    if (!camera) camera = window.createWaithakaLiveCamera(cameraRoot, {
      canShare: cameraAvailable,
      sendFrame(data) {
        if (!cameraAvailable() || socket.bufferedAmount > 4096 || typeof data !== 'string' || data.length > 46000) return false;
        socket.send(JSON.stringify({realtimeInput:{video:{mimeType:'image/jpeg',data}}}));
        return true;
      }
    });
    camera.refresh();
  }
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
    clearTimeout(timer); clearTimeout(expiryTimer); releaseGemini();
    if (channel) { try { channel.close(); } catch (_) {} channel = null; }
    if (peer) { try { peer.close(); } catch (_) {} peer = null; }
    player.pause(); player.srcObject = null; player.hidden = true;
  }
  async function end(reason, leaving = false) {
    if (ending && !leaving) return;
    ending = true; started = false; releaseMic(); clearTimeout(timer); clearTimeout(expiryTimer);
    if (selected === 'gemini') releaseGemini();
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
      say(result.state === 'hangup accepted' ? 'Provider accepted hangup. Reload before a new session.' : result.state === 'browser stop requested' ? 'Microphone and socket stopped locally. After token expiry, review and reconcile the Gemini session before another start.' : 'Hangup is unconfirmed. Reload and reconcile the previous session.');
    } catch (_) {
      releaseTransport();
      say('Microphone stopped. Provider closure is unconfirmed; reload and review the retained session.');
    }
  }
  function clearGeminiPlayback() {
    for (const source of playing) { try { source.stop(); } catch (_) {} }
    playing.clear(); audioEnd = audioContext?.currentTime || 0;
  }
  function releaseGemini() {
    if (camera) camera.stop();
    cameraAuthorized = false;
    if (cameraRoot) cameraRoot.hidden = true;
    if (pcm) { try { pcm.port.postMessage('disable'); pcm.port.onmessage = null; pcm.disconnect(); } catch (_) {} pcm = null; }
    if (micSource) { try { micSource.disconnect(); } catch (_) {} micSource = null; }
    if (mutedGain) { try { mutedGain.disconnect(); } catch (_) {} mutedGain = null; }
    if (socket) { try { socket.close(1000); } catch (_) {} socket = null; }
    clearGeminiPlayback();
    if (audioContext) { audioContext.close().catch(() => {}); audioContext = null; }
  }
  function geminiCaption(field, text) {
    if (typeof text !== 'string') return;
    if (field.value.length + text.length > 18000) throw new Error('Transcript buffer limit');
    field.value += text; field.scrollTop = field.scrollHeight;
  }
  function geminiPlayback(part) {
    if (!audioContext || !part || typeof part.data !== 'string' || part.data.length > 262144) throw new Error('Invalid audio chunk');
    // Gemini returns 24 kHz PCM16 little endian. Reject unexpected formats.
    if (!/^audio\/pcm(?:;\s*rate=24000)?$/i.test(part.mimeType || '')) throw new Error('Unsupported audio format');
    const raw = atob(part.data);
    if (!raw.length || raw.length % 2) throw new Error('Invalid PCM');
    const now = audioContext.currentTime;
    if (audioEnd - now > 10 || playing.size >= 100) throw new Error('Playback queue limit');
    const buffer = audioContext.createBuffer(1, raw.length / 2, 24000);
    const channelData = buffer.getChannelData(0);
    for (let i = 0; i < channelData.length; i++) {
      let sample = raw.charCodeAt(i * 2) | (raw.charCodeAt(i * 2 + 1) << 8);
      if (sample & 32768) sample -= 65536;
      channelData[i] = sample / 32768;
    }
    const source = audioContext.createBufferSource();
    source.buffer = buffer; source.connect(audioContext.destination);
    playing.add(source); source.onended = () => { playing.delete(source); source.disconnect(); };
    const at = Math.max(now + 0.025, audioEnd);
    source.start(at); audioEnd = at + buffer.duration;
  }
  function geminiMessage(event) {
    if (ending) return;
    try {
      const raw = typeof event.data === 'string' ? event.data :
        event.data instanceof ArrayBuffer && event.data.byteLength <= 1048576 ? new TextDecoder('utf-8',{fatal:true}).decode(event.data) : null;
      if (!raw || raw.length > 1048576) throw new Error('Event size limit');
      const message = JSON.parse(raw);
      if (message.error || message.toolCall || message.toolCallCancellation || message.goAway || message.sessionResumptionUpdate) {
        void end('Gemini signalled an unsupported event or session ending.'); return;
      }
      if (Object.hasOwn(message, 'setupComplete') && !started) {
        started = true; clearTimeout(timer);
        if (stream) for (const track of stream.getAudioTracks()) track.enabled = true;
        if (pcm) pcm.port.postMessage('enable');
        say('Gemini Live · microphone active. Speak naturally.');
        prepareCamera(); return;
      }
      if (!started) return;
      const content = message.serverContent || {};
      if (content.interrupted === true) clearGeminiPlayback();
      geminiCaption(captions['session.input_transcript.delta'], content.inputTranscription?.text);
      geminiCaption(captions['session.output_transcript.delta'], content.outputTranscription?.text);
      if (content.interrupted !== true) {
        for (const part of content.modelTurn?.parts || []) if (part.inlineData) geminiPlayback(part.inlineData);
      }
      const total = message.usageMetadata?.totalTokenCount;
      if (Number.isSafeInteger(total) && total >= 0) usage.textContent = 'Latest browser-observed Gemini usage event: ' + total + ' total tokens. Not a cumulative or verified billing receipt.';
    } catch (_) { void end('Gemini audio or message could not be processed safely.'); }
  }
  async function startGemini() {
    for (const track of stream.getAudioTracks()) track.enabled = false;
    micSource = audioContext.createMediaStreamSource(stream);
    pcm = new AudioWorkletNode(audioContext, 'voice-live-pcm', { numberOfInputs: 1, numberOfOutputs: 1, channelCount: 1, channelCountMode: 'explicit', outputChannelCount: [1] });
    mutedGain = audioContext.createGain(); mutedGain.gain.value = 0;
    micSource.connect(pcm); pcm.connect(mutedGain); mutedGain.connect(audioContext.destination);
    pcm.port.onmessage = event => {
      if (ending || !started || !socket || socket.readyState !== WebSocket.OPEN) return;
      if (!(event.data instanceof ArrayBuffer) || event.data.byteLength !== 3200 || socket.bufferedAmount > 65536) { void end('Gemini input stream could not keep up.'); return; }
      try {
        const base64 = btoa(String.fromCharCode(...new Uint8Array(event.data)));
        socket.send(JSON.stringify({ realtimeInput: { audio: { mimeType: 'audio/pcm;rate=16000', data: base64 } } }));
      } catch (_) { void end('Gemini audio transfer failed.'); }
    };
    if (ending || document.hidden) throw new Error('Capture cancelled');
    say('Requesting a one-use Gemini Live credential. Microphone remains muted.');
    requestSent = true;
    timer = setTimeout(() => { if (!started) void end('Gemini startup timed out.'); }, 25000);
    const result = await post('start', { request_id: form.elements.request_id.value, provider: 'gemini', consent: '1', entity, camera_consent: cameraConsent ? '1' : '0' });
    sessionId = result.id;
    if (ending || !audioContext) {
      try { await post('stop', { id: sessionId }); } catch (_) {}
      return;
    }
    if (result.provider !== 'gemini' || typeof result.token !== 'string' || !/^(?:auth_tokens|authTokens)\/[A-Za-z0-9._-]{16,2048}$/.test(result.token)) throw new Error('Invalid Live credential');
    if (result.camera_authorized !== cameraConsent) throw new Error('Camera authorization mismatch');
    cameraAuthorized = cameraConsent && result.camera_authorized === true;
    // Only the provider-issued ephemeral token is exposed to the browser.
    // Do not persist or log the token or socket URL.
    socket = new WebSocket('wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=' + encodeURIComponent(result.token));
    delete result.token; socket.binaryType = 'arraybuffer';
    socket.onopen = () => {
      if (!ending) {
        // Full setup is locked by the server-issued token; do not attach data.
        try { socket.send(JSON.stringify({ setup: { model: 'models/gemini-4-live', generationConfig: { responseModalities: ['AUDIO'] } } })); }
        catch (_) { void end('Gemini setup could not be sent.'); }
      }
    };
    socket.onmessage = geminiMessage;
    socket.onerror = () => { if (!ending) void end('Gemini connection error.'); };
    socket.onclose = () => { if (!ending) void end('Gemini connection closed.'); };
    const deadline = Math.max(0, Math.min(300, Number(result.seconds) || 0));
    expiryTimer = setTimeout(() => { if (!ending) void end('Gemini token lifetime reached.'); }, deadline * 1000);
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
  if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
    say('Live audio is unavailable in this browser. Use recordings or typed notes.'); return;
  }
  start.hidden = false; stop.hidden = false; stop.disabled = true;
  say('Ready when you explicitly consent and start.');
  form.addEventListener('submit', event => event.preventDefault());
  form.elements.provider.addEventListener('change', () => { form.elements.consent.checked = false; cameraSelection(); });
  cameraSelection();
  start.addEventListener('click', async () => {
    if (!form.reportValidity() || ending || peer || requestSent) return;
    selected = form.elements.provider.value; entity = form.elements.entity.value;
    if (!['openai','gemini'].includes(selected)) return;
    cameraConsent = selected === 'gemini' && !!form.elements.camera_consent?.checked;
    if (form.elements.camera_consent) form.elements.camera_consent.disabled = true;
    start.disabled = true; stop.disabled = false;
    form.elements.provider.disabled = true; form.elements.entity.disabled = true; form.elements.consent.disabled = true;
    say('Requesting microphone permission…');
    try {
      if (selected === 'gemini') {
        if (typeof AudioContext !== 'function' || typeof AudioWorkletNode !== 'function' || typeof WebSocket !== 'function') throw new Error('Browser audio unavailable');
        audioContext = new AudioContext({ sampleRate: 16000 });
        await audioContext.resume();
        if (ending || audioContext.sampleRate !== 16000 || audioContext.state !== 'running') throw new Error('PCM audio unavailable');
        await audioContext.audioWorklet.addModule(root.dataset.worklet);
        if (ending) throw new Error('Capture cancelled');
      } else if (typeof RTCPeerConnection !== 'function') throw new Error('WebRTC unavailable');
      const acquired = await navigator.mediaDevices.getUserMedia({ audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true }, video: false });
      if (ending || document.hidden) { for (const track of acquired.getTracks()) track.stop(); throw new Error('Microphone capture cancelled.'); }
      stream = acquired;
      if (selected === 'gemini') { await startGemini(); return; }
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
      const result = await post('start', { request_id: form.elements.request_id.value, provider: selected, consent: '1', entity, sdp: peer.localDescription.sdp });
      sessionId = result.id;
      if (result.provider !== 'openai') throw new Error('Unexpected provider response');
      if (ending || !peer) {
        try { await post('stop', { id: sessionId }); } catch (_) {}
        return;
      }
      await peer.setRemoteDescription({ type: 'answer', sdp: result.sdp });
      clearTimeout(timer);
      timer = setTimeout(() => { if (!started) void end('Provider startup event not received.'); }, 15000);
      const deadline = Math.max(0, Math.min(300, Number(result.seconds) || 0));
      expiryTimer = setTimeout(() => { if (!ending) void end('Local five-minute session limit reached.'); }, deadline * 1000);
    } catch (error) {
      if (!ending) {
        if (requestSent) await end('Startup could not be confirmed.');
        else { ending = true; releaseTransport(); say('Microphone or connection unavailable. Reload or use the existing recorder.'); stop.disabled = true; }
      }
    }
  });
  stop.addEventListener('click', () => { void end('Microphone stopped.'); });
  document.addEventListener('visibilitychange', () => { if (document.hidden && (stream || requestSent || audioContext)) void end('Page hidden; microphone stopped.'); });
  window.addEventListener('pagehide', () => { if (stream || requestSent || audioContext) void end('Page closed.', true); });
})();
