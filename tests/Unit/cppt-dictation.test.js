import assert from 'node:assert/strict';
import { test } from 'node:test';
import { cpptDictation, normalizeVitalDictation } from '../../resources/js/cppt-dictation.js';
import { speechRecognitionProvider } from '../../resources/js/speech-recognition-providers.js';

test('local provider checks and installs Indonesian locally without switching provider', async () => {
    const checked = [];
    const installed = [];
    class LocalSpeech {
        processLocally = false;
        continuous = false;
        quality = '';
        static async available(options) {
            checked.push(options);
            return options.quality === 'command' ? 'downloadable' : 'unavailable';
        }
        static async install(options) {
            installed.push(options);
            return true;
        }
    }
    const provider = speechRecognitionProvider({ provider: 'browser_local', language: 'id-ID' }, { SpeechRecognition: LocalSpeech });
    const readiness = await provider.check();
    assert.deepEqual(readiness, { state: 'install', quality: 'command' });
    assert.equal(await provider.install(readiness.quality), true);
    assert.deepEqual(checked.map(options => options.quality), ['dictation', 'command']);
    assert.deepEqual(installed, [{ langs: ['id-ID'], processLocally: true, quality: 'command' }]);
    const session = provider.createSession(readiness.quality);
    assert.equal(session.lang, 'id-ID');
    assert.equal(session.processLocally, true);
    assert.equal(session.continuous, false);
});

test('online provider uses the browser API without local language pack methods', async () => {
    class OnlineSpeech {
        processLocally = true;
        continuous = false;
        static available() { assert.fail('Online mode must not check local packs.'); }
        static install() { assert.fail('Online mode must not install local packs.'); }
    }
    const provider = speechRecognitionProvider({ provider: 'browser_online', language: 'id-ID' }, { webkitSpeechRecognition: OnlineSpeech });
    assert.deepEqual(await provider.check(), { state: 'ready' });
    const session = provider.createSession();
    assert.equal(session.lang, 'id-ID');
    assert.equal(session.processLocally, false);
    assert.equal(session.continuous, true);
    assert.equal(session.interimResults, true);
});

test('unavailable providers report errors without fallback', async () => {
    const config = { language: 'id-ID' };
    class OnlineOnlySpeech {}
    await assert.rejects(speechRecognitionProvider({ ...config, provider: 'browser_online' }, {}).check(), /belum mendukung dikte/);
    await assert.rejects(speechRecognitionProvider({ ...config, provider: 'browser_local' }, { SpeechRecognition: OnlineOnlySpeech }).check(), /belum mendukung dikte lokal/);
    await assert.rejects(speechRecognitionProvider({ ...config, provider: 'internal_ai' }, {}).check(), /belum terintegrasi/);
    assert.throws(() => speechRecognitionProvider({ ...config, provider: 'unknown' }, {}), /tidak dikenal/);
});

function dictationFixture(t, options, kind, fieldId) {
    const sessions = [];
    class MockSpeech {
        processLocally = false;
        continuous = false;
        constructor() { sessions.push(this); }
        static async available() { return 'available'; }
        start() { this.onstart(); }
        stop() { this.onend(); }
        abort() { this.aborted = true; }
    }

    const browser = Object.assign(new EventTarget(), { isSecureContext: true, SpeechRecognition: MockSpeech });
    const field = Object.assign(new EventTarget(), { isConnected: true, value: '', id: fieldId, focus() {} });
    const document = Object.assign(new EventTarget(), { getElementById: () => field });
    const voiceDialog = {
        open: false,
        showModal() { this.open = true; },
        close() { this.open = false; dictation.closed(); },
    };
    const dictation = Object.assign(cpptDictation(options), { $refs: { voiceDialog } });
    globalThis.window = browser;
    globalThis.document = document;
    dictation.init();
    t.after(() => {
        dictation.destroy();
        delete globalThis.window;
        delete globalThis.document;
    });

    return {
        dictation, field, document, sessions,
        open: () => dictation.openDictation({ currentTarget: { focus() {}, dataset: {
            dictationField: fieldId, dictationKind: kind, dictationLabel: 'Dikte Uji',
        } } }),
    };
}

function result(transcript, isFinal) {
    return Object.assign([{ transcript }], { isFinal });
}

test('local dictation previews interim results and requires review before filling blood pressure', async t => {
    const { dictation, field, sessions, open } = dictationFixture(t, {}, 'ratio', 'cppt-vital-tensi');
    await open();
    const session = sessions.at(-1);
    assert.equal(session.processLocally, true);
    session.onresult({ results: [result('seratus dua puluh', true), result('per', false)] });
    assert.equal(dictation.preview, 'seratus dua puluh per');
    session.onresult({ results: [result('seratus dua puluh', true), result('per delapan puluh', true)] });
    assert.equal(dictation.transcript, 'seratus dua puluh per delapan puluh');
    dictation.finish();
    assert.equal(dictation.state, 'review');
    assert.equal(field.value, '');
    dictation.transcript = 'seratus dua puluh per delapan puluh mmHg';
    let inputs = 0;
    field.addEventListener('input', () => inputs++);
    dictation.apply();
    assert.equal(field.value, '120/80');
    assert.equal(inputs, 1);
});

test('online dictation requires approval, reports errors, and aborts sessions during navigation', async t => {
    const { dictation, document, field, sessions, open } = dictationFixture(
        t, { provider: 'browser_online', allowOnline: true }, 'search', 'cppt-catalog-search-input',
    );
    await open();
    assert.equal(dictation.state, 'ready');
    assert.equal(sessions.length, 0);
    dictation.start();
    const session = sessions.at(-1);
    session.onerror({ error: 'network' });
    assert.match(dictation.message, /Koneksi/);
    session.onerror({ error: 'not-allowed' });
    assert.match(dictation.message, /Izin mikrofon/);
    session.onerror({ error: 'audio-capture' });
    assert.match(dictation.message, /Mikrofon tidak terdeteksi/);
    session.onresult({ results: [result('Obat simulasi.', true)] });
    dictation.finish();
    dictation.apply();
    assert.equal(field.value, 'Obat simulasi');

    await open();
    const nextSession = sessions.at(-1);
    document.dispatchEvent(new Event('livewire:navigating'));
    assert.equal(nextSession.aborted, true);
    assert.equal(nextSession.onresult, null);
    assert.equal(dictation.state, 'idle');
    assert.equal(dictation.transcript, '');

    await open();
    const closingSession = sessions.at(-1);
    dictation.$refs.voiceDialog.close();
    assert.equal(closingSession.aborted, true);
});

test('online dictation cannot start in a production configuration', async t => {
    const { dictation, sessions, open } = dictationFixture(t, { provider: 'browser_online' }, 'text', 'soap');
    await open();
    assert.equal(dictation.state, 'unavailable');
    assert.equal(sessions.length, 0);
});

test('Indonesian vital normalization keeps decimal, GCS, and integer formats', () => {
    assert.equal(normalizeVitalDictation('tiga puluh enam koma lima derajat', 'number', 'cppt-vital-suhu_tubuh'), '36,5');
    assert.equal(normalizeVitalDictation('e empat v lima m enam', 'gcs', 'cppt-vital-gcs'), '4/5/6');
    assert.equal(normalizeVitalDictation('delapan puluh denyut per menit', 'number', 'cppt-vital-nadi'), '80');
    assert.equal(normalizeVitalDictation('suara tidak jelas', 'number', 'cppt-vital-nadi'), null);
});
