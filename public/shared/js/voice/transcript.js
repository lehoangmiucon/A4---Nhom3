// Gemini emits transcription independently of audio. Release text on the
// playback clock, and persist only the portion presented before a barge-in.
export class Transcript {
    input = '';
    output = '';
    pending = [];
    complete = false;

    constructor(ui, audio, save) {
        this.ui = ui;
        this.audio = audio;
        this.save = save;
    }

    hear(text) {
        if (!text) return;
        this.input = (this.input + text).slice(0, 5000);
        this.ui.caption('input', this.input);
    }

    queue(text, start) {
        if (!text) return;
        this.pending.push({ text, at: start || this.audio.chunkStart || null });
    }

    advance() {
        if (!this.pending.length && !this.complete) return;
        const now = this.audio.playbackTime;
        const drained = this.complete && now >= this.audio.end;
        const before = this.output;
        while (this.pending.length) {
            const part = this.pending[0];
            if (part.at === null && this.audio.chunkStart) part.at = this.audio.chunkStart;
            if (!drained && (part.at === null || part.at > now)) break;
            this.output = (this.output + this.pending.shift().text).slice(0, 5000);
        }
        if (before !== this.output) this.ui.caption('output', this.output);
        if (drained) this.flush();
    }

    flush() {
        const input = this.input.trim();
        const output = this.output.trim();
        if (input || output) {
            this.save(input, output);
            this.ui.next();
        }
        this.input = this.output = '';
        this.pending.length = 0;
        this.complete = false;
        this.audio.chunkStart = 0;
    }
}

export async function postVoice(request, path, data, timeoutMs = 6000) {
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), timeoutMs);
    try {
        const result = await request(path, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data), keepalive: true, signal: controller.signal,
        });
        if (data.turn ? !result.saved : !result.ended) throw new Error('Missing acknowledgement');
        return result;
    } finally {
        clearTimeout(timeout);
    }
}
