// Downsample the device clock (including 44.1 kHz) into 20 ms PCM frames.
class HelpdeskCapture extends AudioWorkletProcessor {
    constructor() {
        super();
        this.phase = this.sum = this.count = this.index = 0;
        this.frame = new Int16Array(320);
    }

    process(inputs) {
        const channel = inputs[0]?.[0];
        if (!channel) return true;
        for (const sample of channel) {
            this.sum += sample;
            this.count++;
            this.phase += 16000;
            if (this.phase < sampleRate) continue;
            this.phase -= sampleRate;
            this.frame[this.index++] = Math.max(-32768, Math.min(32767, this.sum / this.count * 32768));
            this.sum = this.count = 0;
            if (this.index === this.frame.length) {
                this.port.postMessage(this.frame.buffer, [this.frame.buffer]);
                this.frame = new Int16Array(320);
                this.index = 0;
            }
        }
        return true;
    }
}
registerProcessor('helpdesk-capture', HelpdeskCapture);
