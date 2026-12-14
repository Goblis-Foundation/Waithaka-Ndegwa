/* Local PCM conversion for the Gemini Live transport. No network access.
 * The controller uses a verified 16 kHz context; frames are 100 ms mono. */
class VoiceLivePcm extends AudioWorkletProcessor {
  constructor() {
    super();
    this.frame = new Int16Array(1600);
    this.used = 0;
    this.enabled = false;
    this.port.onmessage = event => {
      this.enabled = event.data === 'enable';
      this.used = 0;
    };
  }
  process(inputs) {
    const samples = inputs[0]?.[0];
    if (!this.enabled || !samples || sampleRate !== 16000) return true;
    for (const sample of samples) {
      const value = Math.max(-1, Math.min(1, Number.isFinite(sample) ? sample : 0));
      this.frame[this.used++] = Math.round(value < 0 ? value * 32768 : value * 32767);
      if (this.used === this.frame.length) {
        const bytes = new ArrayBuffer(this.frame.length * 2);
        const view = new DataView(bytes);
        for (let i = 0; i < this.frame.length; i++) view.setInt16(i * 2, this.frame[i], true);
        this.port.postMessage(bytes, [bytes]);
        this.used = 0;
      }
    }
    return true;
  }
}
registerProcessor('voice-live-pcm', VoiceLivePcm);
