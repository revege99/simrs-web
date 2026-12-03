<aside data-debug-panel class="fixed right-3 bottom-3 z-40 flex max-w-[calc(100vw-1.5rem)] flex-col items-end gap-2">
    <section id="dev-debug-output" data-debug-output hidden class="w-[36rem] max-w-full overflow-hidden rounded-lg border border-slate-700 bg-slate-950 text-slate-100 shadow-xl">
        <div class="flex items-center justify-between border-b border-slate-700 px-3 py-2 text-xs">
            <h2 class="font-semibold">Debug sesi</h2>
            <button type="button" data-debug-reload class="cursor-pointer rounded px-2 py-1 text-teal-200 hover:bg-slate-800">Ulangi halaman</button>
        </div>
        <pre data-debug-result aria-live="polite" class="max-h-[50dvh] min-h-20 overflow-auto whitespace-pre-wrap break-words p-3 font-mono text-xs"></pre>
    </section>
    <button type="button" data-debug-toggle aria-expanded="false" aria-controls="dev-debug-output"
        class="cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-slate-700">Debug sesi</button>
</aside>
