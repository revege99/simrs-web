<?php

use App\Actions\CallOutpatientQueue;
use App\Actions\KhanzaMenu;
use App\Http\Controllers\CpptCatalogController;
use App\Http\Controllers\CpptReferralController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\StockOpnameController;
use App\Http\Middleware\EnsureKhanzaIdentity;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

Route::get('/', fn () => to_route('dashboard'))->name('home');

Route::get('display/antrean', fn () => response()->view('outpatient-queue-display')
    ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer'))
    ->middleware('signed:relative')->name('rawat-jalan.queue-display.public');
Route::get('display/antrean/data', function (CallOutpatientQueue $queue): JsonResponse {
    return response()->json($queue->display())->header('Cache-Control', 'private, no-store');
})->middleware('signed:relative')->name('rawat-jalan.queue-display.data');

Route::prefix('anjungan')->name('kiosk.')->group(function (): void {
    Route::get('/', [KioskController::class, 'index'])->name('index');
    Route::get('cek-peserta', fn (): RedirectResponse => to_route('kiosk.index'));
    Route::post('cek-peserta', [KioskController::class, 'lookup'])->middleware('throttle:8,1,kiosk-lookup')->block(45, 6)->name('lookup');
    Route::post('pilihan', [KioskController::class, 'selection'])->middleware('throttle:10,1,kiosk-selection')->block(45, 6)->name('selection');
    Route::post('pasien/persiapan', [KioskController::class, 'preparePatient'])->middleware('throttle:10,1,kiosk-rm')->block(45, 6)->name('patient.prepare');
    Route::post('wilayah', [KioskController::class, 'regions'])->middleware('throttle:40,1,kiosk-regions')->name('regions');
    Route::post('pasien', [KioskController::class, 'createPatient'])->middleware('throttle:5,1,kiosk-patient')->block(45, 6)->name('patient.create');
    Route::post('antrean', [KioskController::class, 'register'])->middleware('throttle:8,1,kiosk-register')->block(45, 6)->name('register');
});

Route::middleware(['auth', EnsureKhanzaIdentity::class, 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::get('dashboard/wallpaper', function (): Response {
        try {
            $wallpaper = DB::connection('khanza')->table('setting')
                ->whereRaw('LENGTH(wallpaper) > 0')->orderBy('nama_instansi')->value('wallpaper');
        } catch (QueryException) {
            return response()->noContent();
        }

        $mime = is_string($wallpaper) ? (@getimagesizefromstring($wallpaper)['mime'] ?? null) : null;
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true)) {
            return response()->noContent();
        }

        return response($wallpaper, 200, [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    })->name('dashboard.wallpaper');
    Route::get('menu/stok-opname', StockOpnameController::class);
    Route::get('menu/stok-opname/inventory', [StockOpnameController::class, 'inventory'])->name('stock-opname.inventory');
    Route::view('menu/waktu-tunggu-pcare', 'module', ['module' => ['label' => 'Waktu Tunggu PCare']])
        ->can('view-khanza-cppt')->name('pcare.waiting-time');
    Route::view('menu/waktu-layanan-poli', 'module', ['module' => ['label' => 'Waktu Layanan Poli']])
        ->can('view-khanza-cppt')->name('pcare.service-time');
    Route::get('menu/{menu}', function (string $menu, KhanzaMenu $menus): View {
        abort_unless(config("simrs.additional_menus.$menu") !== null, 404);
        abort_unless(isset($menus->visible(auth()->user())[$menu]), 403);

        return view('menu', ['menu' => $menu]);
    })->where('menu', '[a-z-]+')->name('menu.show');

    foreach (config('simrs.modules') as $slug => $module) {
        if (in_array($slug, ['dashboard', 'farmasi'], true)) {
            continue;
        }

        Route::view($slug, 'module', ['module' => $module])->name($slug.'.index');
    }

    Route::view('farmasi', 'farmasi', ['section' => 'daftar', 'careType' => 'ralan'])->name('farmasi.index');
    Route::view('farmasi/daftar-resep-dokter/rawat-inap', 'farmasi', ['section' => 'daftar', 'careType' => 'ranap'])->name('farmasi.rawat-inap');
    Route::view('farmasi/no-resep', 'farmasi', ['section' => 'nomor'])->name('farmasi.nomor-resep');
    Route::get('farmasi/katalog-obat', [CpptCatalogController::class, 'pharmacyMedicines'])->name('farmasi.katalog-obat');
    Route::get('farmasi/validasi/{careType}/{recipe}', fn (string $careType, string $recipe): View => view('farmasi', [
        'section' => 'daftar',
        'careType' => $careType,
        'recipe' => $recipe,
    ]))
        ->whereIn('careType', ['ralan', 'ranap'])
        ->where('recipe', '[A-Za-z0-9_-]{1,14}')
        ->name('farmasi.validasi');

    Route::get('rawat-jalan/billing/{tab}/{visit}', fn (string $tab, string $visit): View => view('outpatient-billing', [
        'tab' => $tab,
        'visit' => $visit,
    ]))
        ->middleware('can:view-khanza-outpatient-billing')
        ->whereIn('tab', ['tagihan', 'pembayaran', 'permintaan'])
        ->where('visit', '[0-9]{4}/[0-9]{2}/[0-9]{2}/[0-9]{6}')
        ->name('rawat-jalan.billing');

    Route::get('rawat-jalan/display-antrean', function (): RedirectResponse {
        abort_unless(auth()->user()->can('view-khanza-cppt'), 403);

        return redirect(URL::signedRoute('rawat-jalan.queue-display.public', absolute: false));
    })->name('rawat-jalan.queue-display');

    Route::get('rawat-jalan/cppt/catalog/{type}', CpptCatalogController::class)
        ->whereIn('type', ['diagnoses', 'medicines', 'directions'])
        ->name('rawat-jalan.cppt.catalog');

    Route::get('rawat-jalan/cppt/surat/rujukan/{visit}', CpptReferralController::class)
        ->where('visit', '[0-9]{4}/[0-9]{2}/[0-9]{2}/[0-9]{6}')
        ->can('view-khanza-cppt')->name('rawat-jalan.cppt.referral');

    Route::get('rawat-jalan/cppt/{section}/{visit}', fn (string $section, string $visit): View => view('cppt', [
        'section' => $section,
        'visit' => $visit,
    ]))
        ->whereIn('section', ['icare', 'pemeriksaan', 'diagnosa', 'resep', 'bridging'])
        ->where('visit', '[0-9]{4}/[0-9]{2}/[0-9]{2}/[0-9]{6}')
        ->name('rawat-jalan.cppt');
});

require __DIR__.'/settings.php';
