<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white antialiased dark:bg-linear-to-b dark:from-neutral-950 dark:to-neutral-900">
        <div class="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <div class="flex w-full max-w-sm flex-col gap-2">
                <a href="{{ route('home') }}" class="mb-4 flex flex-col items-center gap-2 rounded-lg font-medium focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-teal-600">
                    <span class="grid size-12 place-items-center rounded-xl bg-teal-900 text-white">
                        <flux:icon.plus class="size-7" />
                    </span>
                    <span class="text-lg font-semibold">RSU Sint Lucia</span>
                    <span class="text-sm text-zinc-600 dark:text-zinc-300">SIMRS Web</span>
                </a>
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
