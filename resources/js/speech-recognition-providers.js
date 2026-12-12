/**
 * @typedef {'ready' | 'install'} SpeechAvailability
 * @typedef {{ state: SpeechAvailability, quality?: string }} SpeechReadiness
 *
 * Providers prepare recognition and create a session with the Web Speech lifecycle
 * (start, stop, abort, and start/result/error/end handlers).
 * @typedef {{
 *   check(): Promise<SpeechReadiness>,
 *   install?(quality: string): Promise<boolean>,
 *   createSession(quality?: string): SpeechRecognition
 * }} SpeechProvider
 */

function browserProvider({ language, local }, browser) {
    const options = { langs: [language], processLocally: local };

    function recognitionType() {
        const Speech = browser.SpeechRecognition ?? browser.webkitSpeechRecognition;
        if (typeof Speech !== 'function') {
            throw new Error('Browser ini belum mendukung dikte. Isian masih bisa diketik.');
        }

        return Speech;
    }

    return {
        async check() {
            const Speech = recognitionType();
            if (!local) return { state: 'ready' };

            if (typeof Speech.available !== 'function' || !('processLocally' in new Speech())) {
                throw new Error('Browser ini belum mendukung dikte lokal. Isian masih bisa diketik.');
            }

            for (const quality of ['dictation', 'command']) {
                const availability = await Speech.available({ ...options, quality });
                if (availability === 'available') return { state: 'ready', quality };
                if (['downloadable', 'downloading'].includes(availability) && typeof Speech.install === 'function') {
                    return { state: 'install', quality };
                }
            }

            throw new Error(`Paket suara lokal untuk ${language} belum tersedia di browser ini.`);
        },

        async install(quality) {
            return recognitionType().install({ ...options, quality });
        },

        createSession(quality) {
            const Speech = recognitionType();
            const session = new Speech();
            session.lang = language;
            if ('processLocally' in session) session.processLocally = local;
            if (quality && 'quality' in session) session.quality = quality;
            if ('continuous' in session) session.continuous = quality !== 'command';
            session.interimResults = true;

            return session;
        },
    };
}

/** @returns {SpeechProvider} */
export function speechRecognitionProvider(config, browser = window) {
    switch (config.provider) {
        case 'browser_local':
            return browserProvider({ language: config.language, local: true }, browser);
        case 'browser_online':
            return browserProvider({ language: config.language, local: false }, browser);
        case 'internal_ai':
            return {
                async check() {
                    throw new Error('Dikte AI internal belum terintegrasi. Isian masih bisa diketik.');
                },
                createSession() {
                    throw new Error('Dikte AI internal belum terintegrasi.');
                },
            };
        default:
            throw new Error('Provider dikte tidak dikenal. Periksa konfigurasi aplikasi.');
    }
}
