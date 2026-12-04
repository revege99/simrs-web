@props(['title' => null, 'facilityName'])

<!DOCTYPE html>
<html lang="id">
    <head>
        @include('partials.head', ['fixedLightAppearance' => true, 'applicationName' => $facilityName])
        @stack('login-assets')
    </head>
    <body class="relative isolate flex min-h-svh flex-col overflow-x-hidden bg-[#edf5f9] font-sans text-slate-900 antialiased">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
            <div class="absolute -start-28 -top-32 h-64 w-[46rem] -rotate-12 rounded-[50%] bg-teal-500/10"></div>
            <div class="absolute -end-52 bottom-12 h-64 w-[48rem] -rotate-[28deg] rounded-[50%] border-2 border-white/80 bg-teal-500/10 lg:bottom-24"></div>
            <div class="absolute -end-36 -bottom-32 h-80 w-[43rem] -rotate-[28deg] rounded-[50%] border-2 border-white/80 bg-teal-500/10"></div>
            <flux:icon.plus class="absolute end-[3vw] top-20 size-20 text-teal-700/15 sm:size-28" stroke-width="0.5" />
        </div>

        <header class="mx-2 flex items-center gap-2.5 rounded-b-[1.5rem] bg-white/80 px-5 py-3 shadow-sm sm:px-10">
            <span aria-hidden="true" class="grid size-9 shrink-0 place-items-center rounded-full bg-teal-700 text-white ring-2 ring-teal-100">
                <flux:icon.plus class="size-6" stroke-width="2.5" />
            </span>
            <div>
                <p class="text-sm font-bold leading-tight text-[#12264c] sm:text-base">{{ $facilityName }}</p>
                <p class="text-[11px] font-medium italic text-teal-800">Melayani dengan Kasih</p>
            </div>
        </header>

        <main class="relative isolate flex flex-1 items-center px-4 py-6 sm:px-8 sm:py-8 lg:px-14">
            <img src="{{ asset('login-hospital.webp') }}" alt="" aria-hidden="true"
                class="pointer-events-none absolute start-0 bottom-0 -z-10 hidden h-[64%] w-[55%] object-cover object-left-bottom lg:block"
                style="mask-image: linear-gradient(to right, black 68%, transparent 100%), linear-gradient(to top, black 72%, transparent 100%); mask-composite: intersect;">

            <div class="mx-auto grid w-full max-w-[76rem] items-center gap-8 lg:grid-cols-2 lg:gap-12">
                <section aria-label="Tentang SIMRS" class="hidden self-start px-4 pt-12 lg:block xl:px-8">
                    <p class="text-4xl font-extrabold leading-tight tracking-tight text-[#11254d] xl:text-5xl">{{ $facilityName }}</p>
                    <p class="mt-1 text-lg font-semibold text-slate-700 xl:text-xl">Sistem Informasi Manajemen FKTP</p>
                    <div aria-hidden="true" class="my-5 h-1 w-20 rounded-full bg-teal-600"></div>
                    <p class="max-w-sm leading-relaxed text-slate-700">Pengelolaan layanan, data pasien, dan operasional rumah sakit dalam satu sistem.</p>
                </section>

                <section aria-labelledby="login-heading" class="mx-auto w-full max-w-[28rem] rounded-[1.75rem] border border-white/90 bg-white/95 px-6 py-6 shadow-[0_18px_40px_-22px_#21466e65] sm:px-9 sm:py-7 lg:mx-0">
                    <header class="mb-4 grid justify-items-center gap-2 text-center">
                        <img src="{{ asset('logosimrs-web.png') }}" alt="" class="size-14 object-contain" />
                        <p class="text-lg font-bold tracking-tight text-[#11254d]">{{ $facilityName }}</p>
                    </header>
                    {{ $slot }}
                </section>
            </div>
        </main>

        <footer class="flex flex-wrap items-center justify-between gap-x-6 gap-y-1 border-t border-white/80 bg-white/70 px-5 py-3 text-[11px] text-slate-600 sm:px-10">
            <span class="inline-flex items-center gap-2">
                <flux:icon.building-office-2 class="size-4 text-slate-700" />
                <span class="font-semibold text-slate-700">{{ $facilityName }}</span>
                <span class="hidden border-s border-slate-300 ps-2 sm:inline">Sistem Informasi Manajemen FKTP</span>
            </span>
            <span>Akses hanya untuk petugas yang berwenang</span>
        </footer>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
