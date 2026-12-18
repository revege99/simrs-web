<x-layouts::app :title="config('simrs.additional_menus.'.$menu.'.label')">
    @php($pcareMonitorLayout = in_array($menu, ['monitoring', 'kunjungan-pcare'], true))
    @php($scrollablePanelLayout = $pcareMonitorLayout || in_array($menu, ['stok-opname', 'user', 'set-admin', 'log-bridging', 'antrean-terkirim-pcare', 'cek-kunjungan'], true))
    <div @class([
        'flex h-[calc(100dvh-4rem)] flex-col gap-2 overflow-hidden px-px pt-2' => in_array($menu, ['obat-alkes-bhp', 'dokter', 'petugas', 'pegawai'], true),
        'mx-auto max-w-[100rem] space-y-3 px-4 py-3 sm:px-8' => ! $scrollablePanelLayout && ! in_array($menu, ['obat-alkes-bhp', 'dokter', 'petugas', 'pegawai', 'jadwal-praktik', 'setting', 'penerimaan-obat'], true),
        'space-y-2 px-[13px] py-2 sm:px-[21px]' => $menu === 'setting',
        'flex h-[calc(100dvh-4rem)] flex-col overflow-hidden px-[13px] pt-2 sm:px-[21px]' => $scrollablePanelLayout,
        'px-[13px] py-2 sm:px-[21px] lg:flex lg:h-[calc(100dvh-4rem)] lg:flex-col lg:overflow-hidden' => $menu === 'jadwal-praktik',
    ])>
        @if (! $pcareMonitorLayout && ! in_array($menu, ['obat-alkes-bhp', 'dokter', 'petugas', 'pegawai', 'jadwal-praktik', 'stok-opname', 'user', 'set-admin', 'setting', 'penerimaan-obat', 'referensi-dokter-pcare', 'referensi-subspesialis-pcare', 'log-bridging', 'antrean-terkirim-pcare', 'cek-kunjungan'], true))
            <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300">
                <flux:icon.arrow-left class="size-4" /> Menu
            </a>
        @endif
        @if (in_array($menu, ['base-url-bridging', 'kredensial-bridging'], true))
            <livewire:menu.bridging-settings :menu="$menu" />
        @elseif ($menu === 'anjungan')
            <livewire:menu.anjungan />
        @elseif ($menu === 'antrean-terkirim-pcare')
            <livewire:menu.antrean-terkirim-pcare />
        @elseif ($menu === 'cek-kunjungan')
            <livewire:menu.cek-kunjungan />
        @elseif ($pcareMonitorLayout)
            <livewire:menu.waktu-tunggu-pcare :monitoring="true" :visit-report="$menu === 'kunjungan-pcare'" />
        @elseif ($menu === 'pengaturan-kios')
            <livewire:menu.kiosk-settings />
        @elseif ($menu === 'setup-rekam-medis')
            <livewire:menu.medical-record-setup />
        @elseif ($menu === 'konfigurasi-satusehat')
            <livewire:menu.satu-sehat-settings />
        @elseif ($menu === 'log-bridging')
            <livewire:menu.bridging-log />
        @elseif ($menu === 'jadwal-praktik')
            <livewire:menu.practice-schedule />
        @elseif ($menu === 'referensi-dokter-pcare')
            <livewire:menu.pcare-doctors />
        @elseif ($menu === 'referensi-subspesialis-pcare')
            <livewire:menu.pcare-subspecialists />
        @elseif ($menu === 'stok-opname')
            <livewire:menu.stock-opname />
        @elseif ($menu === 'setting')
            <livewire:menu.facility-settings />
        @elseif ($menu === 'penerimaan-obat')
            <livewire:menu.medicine-receipt />
        @elseif (in_array($menu, ['dokter', 'petugas'], true))
            <livewire:menu.doctors :menu="$menu" />
        @elseif ($menu === 'pegawai')
            <livewire:menu.employees />
        @elseif (in_array($menu, ['user', 'set-admin'], true))
            <livewire:menu.accounts :admin="$menu === 'set-admin'" />
        @else
            <livewire:menu.workspace :menu="$menu" />
        @endif
    </div>
</x-layouts::app>
