@props(['iconOnly' => false])

<flux:dropdown position="bottom" align="end">
    @if ($iconOnly)
        <button type="button" aria-label="Akun petugas" data-test="sidebar-menu-button"
            class="grid size-9 cursor-pointer place-items-center rounded-full border border-indigo-200 bg-indigo-50 text-indigo-800 shadow-sm hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600 dark:border-indigo-800 dark:bg-indigo-950 dark:text-indigo-200 dark:hover:bg-indigo-900">
            <flux:icon.user variant="solid" class="size-5" />
        </button>
    @else
    <button type="button" aria-label="Akun petugas" data-test="sidebar-menu-button" class="flex h-[30px] cursor-pointer items-center gap-2 rounded-[5px] border border-workspace-line px-1.5 text-xs font-[550] text-workspace-ink hover:bg-slate-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 sm:px-2.5 dark:border-zinc-700 dark:text-zinc-100 dark:hover:bg-zinc-800">
        <flux:avatar size="xs" :initials="auth()->user()->initials()" />
        <span class="hidden max-w-32 truncate sm:inline">{{ auth()->user()->name }}</span>
        <flux:icon.chevron-down class="hidden size-4 sm:block" />
    </button>
    @endif

    <flux:menu>
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <flux:avatar
                :name="auth()->user()->name"
                :initials="auth()->user()->initials()"
            />
            <div class="grid flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                <flux:text class="truncate">{{ auth()->user()->khanza_identity !== null ? (auth()->user()->khanza_doctor_code ?? 'Akun Khanza') : auth()->user()->email }}</flux:text>
            </div>
        </div>
        <flux:menu.separator />
        <flux:menu.radio.group>
            <flux:menu.item :href="route(config('simrs.khanza_auth.enabled') ? 'appearance.edit' : 'profile.edit')" icon="cog">
                {{ __('Settings') }}
            </flux:menu.item>
            <form method="POST" action="{{ route('logout') }}" class="w-full">
                @csrf
                <flux:menu.item
                    as="button"
                    type="submit"
                    icon="arrow-right-start-on-rectangle"
                    class="w-full cursor-pointer"
                    data-test="logout-button"
                >
                    {{ __('Log out') }}
                </flux:menu.item>
            </form>
        </flux:menu.radio.group>
    </flux:menu>
</flux:dropdown>
