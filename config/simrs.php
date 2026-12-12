<?php

return [
    'demo_login_email' => 'admin@simrs.invalid',
    'khanza_auth' => [
        'enabled' => (bool) env('KHANZA_AUTH_ENABLED', true),
        'identifier_key' => env('KHANZA_AUTH_IDENTIFIER_KEY'),
        'password_key' => env('KHANZA_AUTH_PASSWORD_KEY'),
    ],
    'pharmacy' => [
        'depot' => env('KHANZA_PHARMACY_DEPOT'),
        'batch_stock' => (bool) env('KHANZA_PHARMACY_BATCH_STOCK', false),
    ],
    'registration_operator_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('SIMRS_REGISTRATION_OPERATOR_IDS', ''))))),

    'additional_menus' => [
        'obat-alkes-bhp' => ['label' => 'Obat, Alkes, dan BHP', 'icon' => 'cube', 'permission' => 'obat'],
        'penerimaan-obat' => ['label' => 'Penerimaan Obat, Alkes dan BHP', 'icon' => 'archive-box-arrow-down', 'permission' => 'pemesanan_obat'],
        'set-admin' => ['label' => 'Set Admin', 'icon' => 'shield-check', 'permission' => null],
        'user' => ['label' => 'User', 'icon' => 'key', 'permission' => null],
        'dokter' => ['label' => 'Dokter', 'icon' => 'identification', 'permission' => 'dokter'],
        'jadwal-praktik' => ['label' => 'Jadwal Praktik', 'icon' => 'calendar-days', 'permission' => 'jadwal_praktek'],
        'petugas' => ['label' => 'Petugas', 'icon' => 'identification', 'permission' => 'petugas'],
        'pegawai' => ['label' => 'Pegawai', 'icon' => 'user-group', 'permission' => 'pegawai_admin'],
        'stok-opname' => ['label' => 'Stok Opname', 'icon' => 'clipboard-document-check', 'permission' => 'stok_opname_obat'],
        'pcare' => ['label' => 'PCare', 'icon' => 'link', 'permission' => 'bridging_pcare_daftar', 'placeholder' => true],
        'referensi-dokter-pcare' => ['label' => 'Referensi Dokter PCare', 'icon' => 'identification', 'icon_asset' => 'pcare-logo.png', 'permission' => 'pcare_cek_dokter'],
        'referensi-subspesialis-pcare' => ['label' => 'Referensi Subspesialis PCare', 'icon' => 'identification', 'icon_asset' => 'pcare-logo.png', 'permission' => 'pcare_cek_subspesialis'],
        'anjungan' => ['label' => 'Anjungan', 'icon' => 'computer-desktop', 'permission' => 'pcare_cek_kartu', 'new_tab' => true],
        'monitoring' => ['label' => 'Monitoring Bridging PCare', 'icon' => 'presentation-chart-bar', 'permission' => null],
        'kunjungan-pcare' => ['label' => 'Kunjungan PCare', 'icon' => 'clipboard-document-list', 'permission' => null],
        'antrean-terkirim-pcare' => ['label' => 'Antrean Terkirim PCare', 'icon' => 'paper-airplane', 'permission' => null],
        'rekap-obat' => ['label' => 'Rekap Obat', 'icon' => 'chart-bar', 'permission' => 'rekap_obat_poli'],
        'rekap-pasien' => ['label' => 'Rekap Pasien', 'icon' => 'chart-bar', 'permission' => 'rekap_kunjungan'],
        'base-url-bridging' => ['label' => 'Base URL Bridging', 'icon' => 'link', 'permission' => null],
        'kredensial-bridging' => ['label' => 'Kredensial Bridging', 'icon' => 'key', 'permission' => null],
        'pengaturan-kios' => ['label' => 'Pengaturan Kios', 'icon' => 'cog-6-tooth', 'permission' => null],
        'konfigurasi-satusehat' => ['label' => 'Konfigurasi SATUSEHAT', 'icon' => 'cog-6-tooth', 'permission' => null],
        'log-bridging' => ['label' => 'Log Bridging', 'icon' => 'clipboard-document-list', 'permission' => null],
        'setting' => ['label' => 'Setting', 'icon' => 'cog-6-tooth', 'permission' => null],
    ],

    'modules' => [
        'dashboard' => ['label' => 'Menu', 'icon' => 'home', 'description' => 'Dashboard operasional rumah sakit'],
        'registrasi' => ['label' => 'Registrasi', 'icon' => 'clipboard-document-list', 'description' => 'Pendaftaran pasien dan kunjungan'],
        'igd' => ['label' => 'Igd', 'icon' => 'bolt', 'description' => 'Layanan gawat darurat'],
        'laborat' => ['label' => 'Laborat', 'icon' => 'beaker', 'description' => 'Permintaan dan hasil laboratorium'],
        'radiologi' => ['label' => 'Radiologi', 'icon' => 'viewfinder-circle', 'description' => 'Layanan pencitraan medis'],
        'farmasi' => ['label' => 'Farmasi', 'icon' => 'archive-box', 'description' => 'Pelayanan resep dan obat'],
        'rawat-inap' => ['label' => 'Rawat Inap', 'icon' => 'building-office-2', 'description' => 'Bangsal dan ketersediaan tempat tidur'],
        'rawat-jalan' => ['label' => 'Rawat Jalan', 'icon' => 'users', 'description' => 'Daftar pasien dan akses CPPT'],
        'kunjungan-online' => ['label' => 'Kunjungan Online', 'icon' => 'globe-alt', 'description' => 'Daftar pasien kunjungan online'],
    ],
];
