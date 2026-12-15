<!DOCTYPE html>
<html lang="id" class="scroll-pt-16">
    <head>
        @include('partials.head')
        @if (\App\Support\DevDebugger::enabled() && auth()->user()?->khanza_admin && auth()->user()->hasVerifiedEmail())
            <meta name="simrs-debug-response" content="">
        @endif
    </head>
    <body class="min-h-screen bg-workspace pt-16 text-workspace-ink dark:bg-zinc-950 dark:text-zinc-100">
        @php($modules = config('simrs.modules'))
        @php($moduleLinks = app(\App\Actions\KhanzaMenu::class)->links(auth()->user()))

        <header x-data="{ menuOpen: false }" @click.outside="menuOpen = false" @keydown.escape="if (menuOpen) { menuOpen = false; $refs.menuButton.focus() }" class="fixed inset-x-0 top-0 z-40 h-16 border-b border-workspace-line bg-white shadow-[0_4px_12px_rgba(15,23,42,0.10)] dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mx-auto flex h-full max-w-[100rem] items-center justify-between gap-2 px-4 sm:px-8">
                <flux:button type="button" size="sm" icon="bars-3" x-ref="menuButton" x-on:click="menuOpen = !menuOpen" aria-expanded="false" x-bind:aria-expanded="menuOpen.toString()" aria-controls="main-navigation" aria-label="Menu utama" class="text-xs! font-[550]! xl:hidden">
                    Menu
                </flux:button>

                <nav id="main-navigation" aria-label="Navigasi utama" :class="{ 'hidden': !menuOpen }"
                    class="absolute start-0 top-full hidden max-h-[calc(100dvh-4rem)] w-full max-w-[21rem] overflow-y-auto overscroll-contain rounded-ee-xl border-e border-b border-workspace-line bg-white p-3 shadow-lg xl:static xl:block xl:max-h-none xl:w-auto xl:max-w-none xl:overflow-visible xl:rounded-none xl:border-0 xl:bg-transparent xl:p-0 xl:shadow-none dark:border-zinc-800 dark:bg-zinc-900">
                    <div class="flex flex-col gap-1 xl:flex-row">
                        @foreach ($modules as $slug => $module)
                            @php($routeName = $slug === 'dashboard' ? 'dashboard' : $slug.'.index')
                            @php($active = request()->routeIs($slug === 'dashboard' ? 'dashboard' : $slug.'.*'))
                            <a href="{{ route($routeName) }}" x-on:click="menuOpen = false" @if ($active) aria-current="{{ request()->routeIs($routeName) ? 'page' : 'location' }}" @endif
                                @class(['flex min-h-11 items-center gap-3 whitespace-nowrap rounded-lg px-3 text-sm focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 xl:h-8 xl:min-h-0 xl:gap-2 xl:rounded-md xl:text-xs',
                                    'workspace-active font-semibold' => $active,
                                    'font-[550] text-workspace-heading hover:bg-workspace-stripe hover:text-teal-950 dark:text-zinc-200 dark:hover:bg-zinc-800' => ! $active])>
                                <flux:icon :icon="$module['icon']" class="size-[18px] shrink-0 xl:size-4" aria-hidden="true" />
                                {{ $module['label'] }}
                            </a>
                        @endforeach
                    </div>
                </nav>

                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    @can('view-khanza-cppt')
                        <livewire:queue-notifications />
                    @endcan
                    <flux:modal.trigger name="module-search" shortcut="ctrl.k">
                        <button type="button" aria-label="Cari modul" aria-keyshortcuts="Control+K"
                            class="flex h-9 cursor-pointer items-center gap-1.5 rounded-full border border-indigo-100 bg-slate-50 px-3 text-xs font-[550] text-indigo-950 shadow-sm hover:border-indigo-200 hover:bg-indigo-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 sm:px-4 dark:border-zinc-700 dark:bg-zinc-800 dark:text-indigo-100 dark:hover:bg-zinc-700">
                            <flux:icon.magnifying-glass class="size-4" />
                            <span class="hidden sm:inline">Cari modul</span>
                            <kbd class="ms-1 hidden font-sans text-compact-table font-medium text-indigo-700 md:inline dark:text-indigo-300">Ctrl+K</kbd>
                        </button>
                    </flux:modal.trigger>

                    <x-desktop-user-menu icon-only />
                </div>
            </div>
        </header>

        <flux:modal name="module-search" class="w-[calc(100%-2rem)] max-w-lg" x-data="{ query: '', matches(label) { return label.toLowerCase().includes(this.query.trim().toLowerCase()) } }" x-on:close="query = ''">
            <div class="space-y-4">
                <h2 class="text-section-title font-semibold text-[#315175] dark:text-slate-200">Pencarian cepat</h2>
                <div class="compact-form">
                    <flux:input label="Cari modul" type="search" placeholder="Nama modul" x-model="query" autofocus />
                </div>
                <ul class="max-h-[50dvh] space-y-1 overflow-y-auto">
                    @foreach ($moduleLinks as $module)
                        <li x-show="matches(@js($module['label']))">
                            <a href="{{ $module['url'] }}" @if ($module['new_tab'] ?? false) target="_blank" rel="noopener noreferrer" @endif class="flex items-center gap-3 rounded-lg px-3 py-2 text-xs font-[550] hover:bg-teal-50 focus-visible:outline-2 focus-visible:outline-teal-600 dark:hover:bg-teal-950">
                                @if (isset($module['icon_asset']))
                                    <img src="{{ asset($module['icon_asset']) }}" alt="" class="h-5 w-16 shrink-0 object-contain" />
                                @else
                                    <flux:icon :icon="$module['icon']" class="size-5" />
                                @endif
                                {{ $module['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
                <flux:text x-show="! @js(array_column($moduleLinks, 'label')).some(label => matches(label))" role="status">Modul tidak ditemukan.</flux:text>
            </div>
        </flux:modal>

        {{ $slot }}

        @if (\App\Support\DevDebugger::enabled() && auth()->user()?->khanza_admin && auth()->user()->hasVerifiedEmail())
            <x-dev-debug-panel />
        @endif

        @persist('toast')
            <flux:toast.group>
                <flux:toast class="app-toast" />
            </flux:toast.group>
        @endpersist

        @livewireScripts
        @fluxScripts
    </body>
</html>
