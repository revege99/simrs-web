
<section aria-label="Daftar menu" x-data="{
    query: '',
    storageKey: @js('simrs.home-search.'.auth()->id()),
    init() {
        try {
            this.query = sessionStorage.getItem(this.storageKey) ?? '';
        } catch {
            return;
        }

        this.$watch('query', value => {
            try {
                if (value === '') sessionStorage.removeItem(this.storageKey);
                else sessionStorage.setItem(this.storageKey, value);
            } catch {
                // The search still works if the browser blocks storage.
            }
        });
    },
    matches(label) {
        return this.query.toLocaleLowerCase('id-ID').trim().split(/\s+/).every(word => label.toLocaleLowerCase('id-ID').includes(word));
    }
}">
    @php($links = $this->links)
    <div class="mb-3 flex w-full items-center gap-1 rounded-lg border border-workspace-line bg-white/90 px-1 py-0.5 shadow-sm dark:border-zinc-700 dark:bg-zinc-900/90">
        <flux:button type="button" variant="ghost" size="sm" icon="x-mark" aria-label="Hapus pencarian" class="shrink-0 cursor-pointer" x-on:click="query = ''; $refs.search.querySelector('input').focus()" />
        <div class="min-w-0 flex-1" x-ref="search">
            <flux:input type="text" size="sm" icon="magnifying-glass" placeholder="Cari menu" aria-label="Cari menu di Home" x-model="query" />
        </div>
    </div>
    <div class="grid grid-cols-3 gap-x-2 gap-y-3 sm:grid-cols-5 sm:gap-y-4">
        @foreach ($links as $link)
            <a href="{{ $link['url'] }}" x-show="matches(@js($link['label']))"
                @if ($link['new_tab'] ?? false) target="_blank" rel="noopener noreferrer" @endif
                class="group flex min-w-0 cursor-pointer flex-col items-center gap-2 rounded-lg px-2 py-2 text-center text-xs leading-tight font-semibold text-workspace-heading focus-visible:outline-2 focus-visible:outline-teal-600 sm:py-3 sm:text-sm dark:text-zinc-100">
                @if (isset($link['icon_asset']))
                    <span class="grid h-14 w-full max-w-40 shrink-0 place-items-center rounded-lg px-1 sm:h-[4.5rem] dark:bg-white/90">
                        <img src="{{ asset($link['icon_asset']) }}" alt="" class="max-h-10 w-full object-contain">
                    </span>
                @else
                    <span class="grid size-14 shrink-0 place-items-center rounded-full bg-teal-100/80 text-teal-800 group-hover:bg-teal-200/90 sm:size-[4.5rem] dark:bg-teal-950/80 dark:text-teal-300 dark:group-hover:bg-teal-900">
                        <flux:icon :icon="$link['icon']" class="size-7 sm:size-9" />
                    </span>
                @endif
                <span class="w-full wrap-anywhere">{{ $link['label'] }}</span>
            </a>
        @endforeach
    </div>
    <p x-show="! @js(array_column($links, 'label')).some(label => matches(label))" style="display: none" role="status" class="text-xs">Menu tidak ditemukan.</p>
</section>
