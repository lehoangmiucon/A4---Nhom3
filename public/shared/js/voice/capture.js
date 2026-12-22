// Keep a fractional sample across device frames, including 44.1 kHz inputs.
class HelpdeskCapture extends AudioWorkletProcessor {
    constructor() {
        super();
        this.width = sampleRate / 16000;
        this.reset();
        this.port.onmessage = () => this.reset();
    }

    reset() {
        this.remaining = this.width;
        this.sum = this.index = this.power = 0;
        this.frame = new Int16Array(320); // 20 ms
    }

    process(inputs) {
        const channel = inputs[0]?.[0];
        if (!channel) return true;
        for (let i = 0; i < channel.length; i++) {
            const sample = channel[i];
            if (this.remaining > 1) {
                this.sum += sample;
                this.remaining--;
                continue;
            }
            const value = (this.sum + sample * this.remaining) / this.width;
            this.sum = sample * (1 - this.remaining);
            this.remaining += this.width - 1;
            this.power += value * value;
            this.frame[this.index++] = Math.max(-32768, Math.min(32767, value * 32768));
            if (this.index === this.frame.length) {
                const pcm = this.frame.buffer;
                this.port.postMessage({ pcm, level: Math.sqrt(this.power / this.index), time: currentTime }, [pcm]);
                this.frame = new Int16Array(320);
                this.index = this.power = 0;
            }
        }
        return true;
    }
}
registerProcessor('helpdesk-capture', HelpdeskCapture);
