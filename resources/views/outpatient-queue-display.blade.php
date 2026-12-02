<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Display Antrean Rawat Jalan</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-dvh bg-slate-950 text-white">
    <main class="mx-auto grid w-full max-w-[110rem] gap-5 p-5 lg:p-8">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">Antrean Rawat Jalan</h1>
            <div class="text-right">
                <p id="clock" class="text-3xl font-semibold tabular-nums text-teal-200"></p>
                <p id="date" class="text-sm text-slate-300"></p>
            </div>
        </header>

        <div class="grid gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
            <section aria-labelledby="latest-title" class="flex min-h-80 flex-col justify-center rounded-2xl border border-teal-500/40 bg-teal-950 p-6 sm:p-10">
                <h2 id="latest-title" class="text-lg font-semibold text-teal-200">Panggilan Saat Ini</h2>
                <div aria-live="polite">
                    <p id="empty" class="mt-4 text-xl text-slate-200">Menunggu panggilan antrean…</p>
                    <div id="current" hidden>
                        <p id="number" class="mt-2 text-6xl leading-none font-bold tracking-tight tabular-nums sm:text-8xl lg:text-9xl"></p>
                        <p id="patient" class="mt-4 text-2xl font-semibold wrap-anywhere sm:text-4xl"></p>
                        <p id="clinic" class="mt-3 text-lg text-teal-200 sm:text-2xl"></p>
                    </div>
                </div>
            </section>
            <section aria-labelledby="recent-title" class="min-w-0 rounded-2xl border border-slate-700 bg-slate-900 p-5">
                <h2 id="recent-title" class="text-lg font-semibold">Panggilan Sebelumnya</h2>
                <p id="recent-empty" class="mt-3 text-sm text-slate-300">Belum ada riwayat hari ini.</p>
                <ol id="recent" class="mt-2 divide-y divide-slate-700"></ol>
                <template id="recent-row">
                    <li class="grid grid-cols-[5rem_minmax(0,1fr)_auto] items-center gap-3 py-3">
                        <span data-number class="font-bold tabular-nums text-teal-200"></span>
                        <div class="min-w-0">
                            <p data-patient class="font-semibold wrap-anywhere"></p>
                            <p data-clinic class="text-sm text-slate-300"></p>
                        </div>
                        <time data-time class="text-sm tabular-nums text-slate-300"></time>
                    </li>
                </template>
            </section>
        </div>

        <section aria-labelledby="clinics-title">
            <h2 id="clinics-title" class="mb-3 text-lg font-semibold">Nomor Aktif per Poli</h2>
            <p id="clinics-empty" class="text-sm text-slate-300">Belum ada nomor aktif.</p>
            <ul id="clinics" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"></ul>
            <template id="clinic-row">
                <li class="rounded-xl border border-slate-700 bg-slate-900 px-4 py-3">
                    <p data-clinic class="text-sm text-slate-300"></p>
                    <p data-number class="text-2xl font-bold tabular-nums text-teal-200"></p>
                </li>
            </template>
        </section>
        <p id="connection" role="status" class="text-sm text-slate-300">Menghubungkan display…</p>
    </main>
    <script>
        const stateUrl = @js(\Illuminate\Support\Facades\URL::signedRoute('rawat-jalan.queue-display.data', absolute: false));
        const element = id => document.getElementById(id);
        const clock = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', timeStyle: 'medium' });
        const date = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'full' });
        let loading = false;
        let lastState = '';

        function updateClock() {
            element('clock').textContent = clock.format(new Date());
            element('date').textContent = date.format(new Date());
        }

        function renderList(id, template, rows) {
            element(id + '-empty').hidden = rows.length > 0;
            element(id).replaceChildren(...rows.map(row => {
                const item = element(template).content.cloneNode(true);
                item.querySelector('[data-number]').textContent = row.number || '—';
                item.querySelector('[data-clinic]').textContent = row.clinic || 'Rawat Jalan';
                if (id === 'recent') {
                    item.querySelector('[data-patient]').textContent = row.patient || '—';
                    item.querySelector('[data-time]').textContent = row.called_at?.slice(11, 16) || '';
                }
                return item;
            }));
        }

        async function refresh() {
            if (loading) return;
            loading = true;
            try {
                const response = await fetch(stateUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) throw new Error();
                const state = await response.json();
                const snapshot = JSON.stringify(state);
                if (snapshot !== lastState) {
                    const call = state.latest;
                    element('current').hidden = !call;
                    element('empty').hidden = Boolean(call);
                    element('number').textContent = call?.number || '';
                    element('patient').textContent = call?.patient || '';
                    element('clinic').textContent = call?.clinic || '';
                    renderList('recent', 'recent-row', state.recent);
                    renderList('clinics', 'clinic-row', state.clinics);
                    lastState = snapshot;
                }
                element('connection').textContent = 'Display terhubung';
            } catch {
                lastState = '';
                element('current').hidden = true;
                element('empty').hidden = true;
                renderList('recent', 'recent-row', []);
                renderList('clinics', 'clinic-row', []);
                element('connection').textContent = 'Display belum dapat memperbarui antrean.';
            } finally {
                loading = false;
            }
        }

        updateClock();
        refresh();
        setInterval(updateClock, 1000);
        setInterval(refresh, 2000);
    </script>
</body>
</html>
