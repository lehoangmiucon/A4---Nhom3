export class CallAudio {
    sources = new Set();
    muted = false;
    silent = false;
    end = 0;
    closed = false;

    async open(onFrame) {
        const ctx = this.ctx = new AudioContext({ latencyHint: 'interactive' });
        if (!ctx.audioWorklet || ctx.sampleRate < 16000) throw new Error('unsupported');
        const obtain = navigator.mediaDevices.getUserMedia({
            audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        }).then(stream => {
            if (this.closed) stream.getTracks().forEach(track => track.stop());
            else this.stream = stream;
        });
        await Promise.all([ctx.resume(), obtain, ctx.audioWorklet.addModule(new URL('./capture.js', import.meta.url))]);
        if (this.closed) return;
        this.meter = ctx.createAnalyser();
        this.meter.fftSize = 512;
        this.samples = new Float32Array(this.meter.fftSize);
        this.meter.connect(ctx.destination);
        this.node = new AudioWorkletNode(ctx, 'helpdesk-capture', { channelCount: 1, channelCountMode: 'explicit' });
        this.node.port.onmessage = ({ data }) => {
            if (this.closed || this.muted) return;
            const pcm = new Int16Array(data);
            let power = 0;
            for (const sample of pcm) power += sample * sample;
            onFrame(btoa(String.fromCharCode(...new Uint8Array(data))), Math.sqrt(power / pcm.length) / 32768);
        };
        ctx.createMediaStreamSource(this.stream).connect(this.node).connect(ctx.destination);
        if (this.stream.getAudioTracks()[0]?.readyState !== 'live') {
            throw new DOMException('Microphone', 'NotReadableError');
        }
    }

    volume() {
        if (!this.sources.size) return 0;
        this.meter.getFloatTimeDomainData(this.samples);
        let power = 0;
        for (const value of this.samples) power += value * value;
        return Math.sqrt(power / this.samples.length);
    }

    microphone(muted) {
        this.muted = muted;
        this.stream.getAudioTracks().forEach(track => { track.enabled = !muted; });
    }

    play(data) {
        if (this.silent || this.closed) return;
        const bytes = Uint8Array.from(atob(data), ch => ch.charCodeAt(0));
        const pcm = new Int16Array(bytes.buffer);
        const buffer = this.ctx.createBuffer(1, pcm.length, 24000);
        const channel = buffer.getChannelData(0);
        for (let i = 0; i < pcm.length; i++) channel[i] = pcm[i] / 32768;
        const source = this.ctx.createBufferSource();
        source.buffer = buffer;
        source.connect(this.meter);
        source.onended = () => {
            this.sources.delete(source);
            source.disconnect();
        };
        this.sources.add(source);
        const start = Math.max(this.end, this.ctx.currentTime);
        source.start(start);
        this.end = start + buffer.duration;
    }

    interrupt() {
        for (const source of this.sources) {
            source.stop();
            source.disconnect();
        }
        this.sources.clear();
        this.end = 0;
    }

    close() {
        this.closed = true;
        this.interrupt();
        this.stream?.getTracks().forEach(track => track.stop());
        this.node?.port.close();
        this.node?.disconnect();
        this.ctx?.close().catch(() => {});
    }
}
