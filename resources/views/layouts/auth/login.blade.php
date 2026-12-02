<!DOCTYPE html>
<html lang="id">
    <head>
        @include('partials.head', ['fixedLightAppearance' => true])
    </head>
    <body class="min-h-svh bg-workspace font-sans text-workspace-heading antialiased">
        <main class="relative isolate grid min-h-svh place-items-center overflow-hidden px-4 py-8 sm:px-6 sm:py-12">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 overflow-hidden text-teal-700/18">
                <div class="absolute -start-20 -top-12 size-44 rotate-[-22deg] rounded-e-[60px] border-e border-b border-current sm:size-64 sm:rounded-e-[88px]"></div>
                <div class="absolute -start-20 -top-8 size-48 rotate-[-22deg] rounded-e-[68px] border-e border-b border-current sm:size-72 sm:rounded-e-[100px]"></div>
                <div class="absolute -end-20 -bottom-14 size-44 rotate-[-22deg] rounded-s-[60px] border-s border-t border-current sm:size-64 sm:rounded-s-[88px]"></div>
                <div class="absolute -end-20 -bottom-18 size-48 rotate-[-22deg] rounded-s-[68px] border-s border-t border-current sm:size-72 sm:rounded-s-[100px]"></div>
                <flux:icon.plus class="absolute end-5 top-5 size-12 sm:end-[5vw] sm:top-8 sm:size-20 lg:size-24" stroke-width="0.45" />
                <flux:icon.plus class="absolute bottom-5 start-5 size-10 sm:bottom-8 sm:start-[6vw] sm:size-16 lg:size-20" stroke-width="0.45" />
            </div>

            <section aria-labelledby="login-heading" class="w-full max-w-[27rem] rounded-2xl border border-workspace-line/75 bg-white px-5 py-6 shadow-[0_14px_35px_-18px_#172d4759] sm:px-8 sm:py-7">
                <header class="mb-5 flex items-center justify-center gap-3 border-b border-workspace-line/70 pb-5">
                    <span aria-hidden="true" class="grid size-11 shrink-0 place-items-center rounded-xl bg-teal-900 text-white sm:size-12">
                        <flux:icon.plus class="size-6 sm:size-7" />
                    </span>
                    <div class="min-w-0">
                        <p class="text-xl font-bold tracking-tight text-workspace-heading sm:text-2xl">RSU Sint Lucia</p>
                        <p class="mt-0.5 text-xs leading-relaxed text-workspace-secondary">Sistem Informasi Manajemen Rumah Sakit</p>
                    </div>
                </header>

                {{ $slot }}

                <footer class="mt-5 border-t border-workspace-line/70 pt-3 text-center text-xs text-workspace-secondary">
                    Akses hanya untuk petugas yang berwenang
                </footer>
            </section>
        </main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>