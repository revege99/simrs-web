import { cpptDictation } from './cppt-dictation.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('cpptDictation', cpptDictation);
});
