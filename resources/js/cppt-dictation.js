const language = { langs: ['id-ID'], processLocally: true };
const digits = ['nol', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan'];
const positiveDigit = digits.slice(1).join('|');
const hundreds = new RegExp(`^(seratus|(${positiveDigit}) ratus)(?: (.+))?$`);
const tens = new RegExp(`^(sepuluh|sebelas|(${positiveDigit}) belas|(${positiveDigit}) puluh(?: (${positiveDigit}))?)$`);

function wholeNumber(text) {
    if (/^\d+$/.test(text)) return text;
    if (digits.includes(text)) return String(digits.indexOf(text));

    const hundred = text.match(hundreds);
    if (hundred) {
        const remainder = hundred[3] ? wholeNumber(hundred[3]) : '0';
        if (remainder === null || Number(remainder) >= 100) return null;
        return String((hundred[2] ? digits.indexOf(hundred[2]) : 1) * 100 + Number(remainder));
    }

    const ten = text.match(tens);
    if (!ten) return null;
    if (ten[1] === 'sepuluh') return '10';
    if (ten[1] === 'sebelas') return '11';
    if (ten[2]) return String(10 + digits.indexOf(ten[2]));
    return String(digits.indexOf(ten[3]) * 10 + (ten[4] ? digits.indexOf(ten[4]) : 0));
}

const vitalUnits = {
    suhu_tubuh: /\s*(?:°\s*c|(?:derajat\s+)?(?:celsius|celcius)|derajat)$/,
    tensi: /\s*(?:mm\s*hg|milimeter merkuri)$/,
    berat: /\s*(?:kg|kilogram|kilo gram|kilo)$/,
    tinggi: /\s*(?:cm|sentimeter|senti meter)$/,
    lingkar_perut: /\s*(?:cm|sentimeter|senti meter)$/,
    respirasi: /\s*(?:\/\s*menit|(?:kali\s+)?per\s+menit)$/,
    nadi: /\s*(?:bpm|\/\s*menit|(?:(?:kali|denyut)\s+)?per\s+menit)$/,
    spo2: /\s*(?:%|persen|prosen)$/,
};

export function normalizeVitalDictation(transcript, kind, field) {
    let text = transcript.toLocaleLowerCase('id-ID').replace(/[.!?]+$/, '').replace(/\s+/g, ' ').trim();
    const unit = vitalUnits[field.replace(/^cppt-vital-/, '')];
    if (unit) text = text.replace(unit, '').trim();

    if (kind === 'ratio' || kind === 'gcs') {
        const gcs = kind === 'gcs' ? text.match(/^e\s*(.+?)\s*v\s*(.+?)\s*m\s*(.+)$/) : null;
        const parts = gcs ? gcs.slice(1) : text.split(/\s*\/\s*|\s+per\s+/);
        if (!(kind === 'ratio' ? parts.length === 2 : [1, 3].includes(parts.length))) return null;
        const numbers = parts.map(part => wholeNumber(part.trim()));
        return numbers.every(value => value !== null) ? numbers.join('/') : null;
    }

    const parts = text.split(/\s*[.,]\s*|\s+koma\s+/);
    const whole = wholeNumber(parts[0]);
    if (whole === null || parts.length > 2) return null;
    if (parts.length === 1) return whole;
    const fractionWords = parts[1].split(' ');
    const fraction = fractionWords.every(word => digits.includes(word))
        ? fractionWords.map(word => digits.indexOf(word)).join('')
        : wholeNumber(parts[1]);
    return fraction === null ? null : whole + ',' + fraction;
}

export function cpptDictation() {
    let recognition;
    let request = 0;

    return {
        field: null,
        trigger: null,
        label: '',
        kind: '',
        quality: 'dictation',
        state: 'idle',
        transcript: '',
        preview: '',
        message: '',

        async openDictation(event) {
            this.trigger = event.currentTarget;
            this.field = document.getElementById(this.trigger.dataset.dictationField);
            if (!this.field || this.field.disabled || this.field.readOnly) return;
            this.label = this.trigger.dataset.dictationLabel;
            this.kind = this.trigger.dataset.dictationKind;
            this.transcript = this.preview = this.message = '';
            this.state = 'checking';
            this.$refs.voiceDialog.showModal();
            await this.check();
            if (this.$refs.voiceDialog.open && this.state === 'ready') this.start();
        },

        async check() {
            const Speech = window.SpeechRecognition ?? window.webkitSpeechRecognition;
            const token = ++request;
            try {
                if (!window.isSecureContext) {
                    throw new Error('Buka SIMRS melalui HTTPS atau localhost untuk memakai mikrofon.');
                }
                if (!Speech?.available || !('processLocally' in new Speech())) {
                    throw new Error('Browser ini belum mendukung dikte lokal. Isian masih bisa diketik seperti biasa.');
                }
                for (const quality of ['dictation', 'command']) {
                    const availability = await Speech.available({ ...language, quality });
                    if (request !== token) return;
                    if (availability === 'available' || (['downloadable', 'downloading'].includes(availability) && Speech.install)) {
                        this.quality = quality;
                        this.state = availability === 'available' ? 'ready' : 'install';
                        return;
                    }
                }
                throw new Error('Chrome belum menawarkan paket suara lokal Bahasa Indonesia. Tambahkan Bahasa Indonesia di chrome://settings/languages dan periksa izin mikrofon untuk SIMRS.');
            } catch (error) {
                if (request !== token) return;
                this.state = 'unavailable';
                this.message = error.name === 'Error' ? error.message : 'Dikte lokal tidak dapat disiapkan di browser ini.';
            }
        },

        async install() {
            const Speech = window.SpeechRecognition ?? window.webkitSpeechRecognition;
            const token = ++request;
            this.state = 'checking';
            try {
                const installed = await Speech.install({ ...language, quality: this.quality });
                if (request !== token) return;
                if (!installed) throw new Error();
                await this.check();
            } catch {
                if (request !== token) return;
                this.state = 'install';
                this.message = 'Paket bahasa belum berhasil dipasang. Coba lagi atau ketik isian secara manual.';
            }
        },

        start() {
            if (!['ready', 'review'].includes(this.state)) return;
            const Speech = window.SpeechRecognition ?? window.webkitSpeechRecognition;
            const session = new Speech();
            recognition = session;
            this.state = 'starting';
            this.transcript = this.preview = this.message = '';
            session.lang = 'id-ID';
            session.processLocally = true;
            if ('quality' in session) session.quality = this.quality;
            session.continuous = this.quality === 'dictation';
            session.interimResults = true;
            session.onstart = () => {
                if (recognition === session) this.state = 'listening';
            };
            session.onresult = (event) => {
                if (recognition !== session) return;
                const results = Array.from(event.results);
                this.transcript = results.filter(result => result.isFinal).map(result => result[0].transcript.trim()).join(' ');
                this.preview = results.map(result => result[0].transcript.trim()).join(' ');
            };
            session.onerror = (event) => {
                if (recognition !== session) return;
                this.message = ({
                    'not-allowed': 'Izin mikrofon ditolak. Periksa izin situs di browser.',
                    'audio-capture': 'Mikrofon tidak terdeteksi.',
                    'no-speech': 'Suara belum terdeteksi. Silakan coba lagi.',
                })[event.error] ?? 'Dikte terhenti. Silakan coba lagi.';
            };
            session.onend = () => {
                if (recognition !== session) return;
                recognition = null;
                const finished = this.state === 'finishing';
                this.state = this.transcript ? 'review' : 'ready';
                this.preview = this.transcript;
                if (finished && this.transcript) this.apply();
                else if (!this.transcript && !this.message) this.message = 'Suara belum dapat diubah menjadi teks.';
            };
            try {
                session.start();
            } catch {
                recognition = null;
                this.state = 'ready';
                this.message = 'Mikrofon belum dapat diaktifkan.';
            }
        },

        finish() {
            if (this.state === 'review') {
                this.apply();
                return;
            }
            if (this.state !== 'listening' || !recognition) return;
            this.state = 'finishing';
            recognition.stop();
        },

        apply() {
            const field = this.field;
            if (!field?.isConnected || field.disabled || field.readOnly) {
                this.$refs.voiceDialog.close();
                return;
            }
            let value = this.transcript.trim();
            if (this.kind === 'choice') {
                const normalize = text => text.toLocaleLowerCase('id-ID').replace(/[.!?]+$/, '').trim();
                const option = [...field.options].find(option => normalize(option.text) === normalize(value));
                if (!option?.value) {
                    this.message = 'Hasil dikte tidak cocok dengan pilihan Kesadaran. Ulangi atau pilih dari daftar.';
                    return;
                }
                value = option.value;
            } else if (this.kind === 'search') {
                value = value.replace(/[.!?]+$/, '').trimEnd();
            } else if (!['text', 'replace-text'].includes(this.kind)) {
                value = normalizeVitalDictation(value, this.kind, field.id);
                if (value === null) {
                    this.message = 'Nilai belum terbaca dengan jelas. Koreksi hasil dikte di bawah ini, lalu klik Selesai.';
                    return;
                }
            } else if (this.kind === 'text' && field.value.trim()) {
                value = field.value.trimEnd() + (field.tagName === 'TEXTAREA' ? '\n' : ' ') + value;
            }
            if (field.maxLength > 0 && value.length > field.maxLength) {
                this.message = 'Hasil dikte melebihi batas panjang kolom. Pendekkan isian atau ulangi dikte.';
                return;
            }
            field.value = value;
            field.dispatchEvent(new Event(this.kind === 'choice' ? 'change' : 'input', { bubbles: true }));
            this.trigger = field;
            this.$refs.voiceDialog.close();
        },

        closed() {
            this.destroy();
            this.trigger?.focus();
        },

        destroy() {
            request++;
            const session = recognition;
            recognition = null;
            session?.abort();
        },
    };
}
