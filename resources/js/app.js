import { cpptDictation } from './cppt-dictation.js';
import './dev-debug-panel.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('cpptDictation', cpptDictation);
});
