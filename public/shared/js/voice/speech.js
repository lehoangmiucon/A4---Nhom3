// Limit idle audio only. A level crossing is not a confirmed interruption.
// All frame counts below use the capture worklet's 20 ms frames.
export class SpeechGate {
    noise = 0.002;
    echo = 0;
    floor = 1;
    measured = 0;

    constructor() {
        this.reset();
    }

    reset() {
        this.prefix = [];
        this.echo = 0;
        this.active = false;
        this.loud = this.quiet = this.duration = this.voiced = 0;
    }

    measure(level) {
        this.floor = Math.min(this.floor, level);
        if (++this.measured >= 30) {
            this.noise += (this.floor - this.noise) * 0.5;
            this.floor = 1;
            this.measured = 0;
        }
    }

    push({ pcm, level }, speaker, playing, onStart, onAudio, onEnd) {
        this.echo = Math.max(speaker * 0.12, this.echo * 0.88);
        const threshold = Math.max(0.0025, this.noise * 2.3, this.echo);
        // Once open, a long vowel must not train the noise floor upwards.
        if (!playing && (!this.active || level < threshold * 0.62)) this.measure(level);
        if (!this.active) {
            if (!playing && level < threshold) {
                this.noise += (level - this.noise) * 0.04;
            }
            this.prefix.push(pcm);
            if (this.prefix.length > 12) this.prefix.shift();
            this.loud = level >= threshold ? this.loud + 1 : Math.max(0, this.loud - 1);
            if (this.loud < (playing ? 5 : 2)) return;
            this.active = true;
            this.voiced = this.loud;
            onStart();
            for (const frame of this.prefix) {
                if (!this.active) break;
                onAudio(frame);
            }
            this.prefix.length = 0;
            return;
        }

        this.duration++;
        if (level >= threshold) this.voiced++;
        this.quiet = level < threshold * 0.62 ? this.quiet + 1 : 0;
        onAudio(pcm);
        // Let server VAD see the end of speech before pausing the mic stream.
        // Never split a long utterance solely because a local timer expired.
        if (this.quiet >= 50) onEnd();
    }
}
