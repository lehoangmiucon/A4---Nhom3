export class CallAudio {
    sources = new Set();
    muted = false;
    silent = false;
    end = 0;
    closed = false;
    cushion = 0.075;

    async open(onFrame, onError) {
        const Audio = window.AudioContext || window.webkitAudioContext;
        const ctx = this.ctx = new Audio({ latencyHint: 'interactive' });
        if (!ctx.audioWorklet || ctx.sampleRate < 16000) throw new DOMException('AudioWorklet', 'NotSupportedError');
        const obtain = navigator.mediaDevices.getUserMedia({
            audio: { channelCount: 1, echoCancellation: true, noiseSuppression: true, autoGainControl: true },
        }).then(stream => {
            if (this.closed) stream.getTracks().forEach(track => track.stop());
            else this.stream = stream;
        });
        await Promise.all([ctx.resume(), obtain, ctx.audioWorklet.addModule(new URL('./capture.js?v=20261222', import.meta.url))]);
        if (this.closed) return;
        this.track = this.stream.getAudioTracks()[0];
        if (this.track?.readyState !== 'live') throw new DOMException('Microphone', 'NotReadableError');

        this.output = ctx.createGain();
        this.meter = ctx.createAnalyser();
        this.meter.fftSize = 512;
        this.samples = new Float32Array(this.meter.fftSize);
        this.output.connect(this.meter).connect(ctx.destination);
        this.node = new AudioWorkletNode(ctx, 'helpdesk-capture', { channelCount: 1, channelCountMode: 'explicit' });
        this.node.onprocessorerror = () => onError('Bộ xử lý microphone đã dừng. Hãy gọi lại.');
        this.node.port.onmessage = ({ data }) => {
            if (this.closed || this.muted || data.time < this.acceptAfter) return;
            if (ctx.currentTime - data.time > 0.5) {
                this.acceptAfter = ctx.currentTime;
                onFrame(null);
                return;
            }
            onFrame(data);
        };
        this.input = ctx.createMediaStreamSource(this.stream);
        this.high = ctx.createBiquadFilter();
        this.high.type = 'highpass';
        this.high.frequency.value = 80;
        this.low = ctx.createBiquadFilter();
        this.low.type = 'lowpass';
        this.low.frequency.value = 7200;
        this.input.connect(this.high).connect(this.low).connect(this.node).connect(ctx.destination);
    }

    get playbackTime() {
        // Use the device clock if available, including for Bluetooth outputs.
        const now = this.ctx.currentTime;
        const stamp = this.ctx.getOutputTimestamp?.();
        if (stamp?.performanceTime > 0 && now - stamp.contextTime < 1) {
            return Math.min(now, stamp.contextTime + (performance.now() - stamp.performanceTime) / 1000);
        }
        return Math.max(0, now - (this.ctx.outputLatency || 0));
    }

    get playing() {
        if (!this.end) return false;
        const position = this.playbackTime;
        return position >= this.start && position < this.end;
    }

    volume() {
        if (!this.sources.size || this.silent) return 0;
        this.meter.getFloatTimeDomainData(this.samples);
        let power = 0;
        for (const value of this.samples) power += value * value;
        return Math.sqrt(power / this.samples.length);
    }

    microphone(muted) {
        this.muted = muted;
        this.track.enabled = !muted;
        this.node.port.postMessage('reset');
        this.acceptAfter = this.ctx.currentTime + 0.02;
    }

    speaker(silent) {
        this.silent = silent;
        this.output.gain.cancelScheduledValues(this.ctx.currentTime);
        this.output.gain.setTargetAtTime(silent ? 0 : 1, this.ctx.currentTime, 0.006);
    }

    play({ data, mimeType }) {
        const rate = Number(/rate=(\d+)/i.exec(mimeType)?.[1] || 24000);
        if (rate < 8000 || rate > 96000 || !data || data.length > 2000000) throw new Error('Invalid PCM');
        const raw = atob(data);
        const bytes = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) bytes[i] = raw.charCodeAt(i);
        const pcm = new Int16Array(bytes.buffer);
        const ctx = this.ctx;
        const buffer = ctx.createBuffer(1, pcm.length, rate);
        const channel = buffer.getChannelData(0);
        for (let i = 0; i < pcm.length; i++) channel[i] = pcm[i] / 32768;

        const now = ctx.currentTime;
        const gap = this.chunkStart && this.end < now ? now - this.end : 0;
        if (this.end - now > 20) throw new Error('Playback queue full');
        if (this.end <= now) {
            // Increase the lead only after a short underrun within the same reply.
            this.cushion = gap > 0
                ? Math.min(0.18, this.cushion + Math.max(0.02, gap))
                : Math.max(0.075, this.cushion - 0.015);
            this.start = this.end = now + this.cushion;
            const fade = Math.min(pcm.length, Math.round(rate * 0.004));
            for (let i = 0; i < fade; i++) channel[i] *= i / fade;
        }
        const source = ctx.createBufferSource();
        source.buffer = buffer;
        source.connect(this.output);
        source.onended = () => {
            this.sources.delete(source);
            source.disconnect();
        };
        this.sources.add(source);
        this.chunkStart = this.end;
        source.start(this.end);
        this.end += buffer.duration;
        return gap ? gap + this.cushion : 0;
    }

    interrupt() {
        const fade = !this.closed && this.playing && this.ctx.state === 'running';
        const now = this.ctx?.currentTime;
        if (fade) {
            this.output.gain.cancelScheduledValues(now);
            this.output.gain.setTargetAtTime(0, now, 0.0015);
            this.output.gain.setValueAtTime(this.silent ? 0 : 1, now + 0.01);
        }
        for (const source of this.sources) {
            if (fade) source.stop(now + 0.009);
            else {
                source.onended = null;
                source.stop();
                source.disconnect();
            }
        }
        this.sources.clear();
        this.chunkStart = this.end = 0;
    }

    close() {
        if (this.closed) return;
        this.closed = true;
        this.interrupt();
        this.stream?.getTracks().forEach(track => track.stop());
        if (this.node) {
            this.node.onprocessorerror = this.node.port.onmessage = null;
            this.node.port.close();
        }
        for (const node of [this.input, this.high, this.low, this.node, this.output, this.meter]) node?.disconnect();
        this.ctx?.close().catch(() => {});
    }
}
