<?php

use App\Models\User;
use App\Providers\DevDebugServiceProvider;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Livewire\Component;
use Livewire\Livewire;

function readDebugResponse(TestResponse $response): array
{
    preg_match('/simrs-debug;desc="([A-Za-z0-9+\/=]+)"/', implode(',', $response->headers->all('Server-Timing')), $match);

    return json_decode(base64_decode($match[1] ?? ''), true) ?? [];
}

beforeEach(function () {
    config([
        'dev-debug.enabled' => true,
        'database.connections.debug_probe' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
    ]);
    $this->app->instance('env', 'local');
    $provider = new DevDebugServiceProvider($this->app);
    $provider->register();
    $provider->boot();
});

test('each opted-in request sees its caught SQL error without sharing diagnostics with other requests', function () {
    Route::get('/debug-probe/{identifier}', function () {
        $db = DB::connection('debug_probe');
        $db->statement('create table if not exists visits (id integer, note text)');
        $db->select("select * from visits where note = 'Pasien Sangat Rahasia' and id = 1234567890123456");
        $db->select('select * from visits where note = ?', ['CATATAN_TERIKAT_RAHASIA']);
        try {
            $db->select('select * from visits left join registrasi_prolanis on visits.id = registrasi_prolanis.no_rawat');
        } catch (QueryException) {
        }

        return response('ok<meta name="simrs-debug-response" content="">');
    })->middleware('web');

    $admin = User::factory()->create(['khanza_admin' => true]);
    $this->actingAs($admin);
    $first = $this->get('/debug-probe/IDENTITAS_RAHASIA?token=TOKEN_RAHASIA&_simrs_debug=1')->assertOk();
    $entries = readDebugResponse($first);
    expect(array_column($entries['entries'], 'category'))->toContain('REQUEST', 'DATABASE', 'SQL', 'SQL ERROR', 'ERROR', 'PERFORMANCE')
        ->not->toContain('SUCCESS');
    expect(json_encode($entries))->toContain('Tabel `registrasi_prolanis` tidak ditemukan.', 'HTTP 200 dikembalikan, tetapi ada error backend', '0 baris hasil')
        ->not->toContain('Pasien Sangat Rahasia', '1234567890123456', 'CATATAN_TERIKAT_RAHASIA', 'IDENTITAS_RAHASIA', 'TOKEN_RAHASIA');
    $first->assertSee('content="'.base64_encode(json_encode($entries, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES)).'"', escape: false);

    $this->get('/debug-probe/tab-lain')->assertOk()->assertHeaderMissing('Server-Timing');
    $second = $this->get('/debug-probe/tab-lain', ['X-Simrs-Debug' => '1'])->assertOk();
    expect(readDebugResponse($second)['requestId'])->not->toBe($entries['requestId']);

    $this->actingAs(User::factory()->create())->get('/debug-probe/petugas', ['X-Simrs-Debug' => '1'])
        ->assertOk()->assertHeaderMissing('Server-Timing');
});

test('Blade errors remain HTTP errors and production omits diagnostics even when requested', function () {
    Route::get('/debug-view-probe', fn () => Blade::render('{{ $missingVariable }}'))->middleware('web');
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $response = $this->get('/debug-view-probe', ['X-Simrs-Debug' => '1'])->assertServerError();
    expect(array_column(readDebugResponse($response)['entries'], 'category'))->toContain('VIEW ERROR');

    $this->app->instance('env', 'production');
    $this->get('/debug-view-probe', ['X-Simrs-Debug' => '1'])->assertServerError()->assertHeaderMissing('Server-Timing');
});

test('Livewire actions attach diagnostics to their own update response', function () {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Livewire::component('debug-probe', DevDebugProbe::class);
    $component = Livewire::test('debug-probe');
    $snapshot = $component->snapshot;

    $token = 'debug-test-csrf';
    $response = $this->withSession(['_token' => $token])->postJson(route('default-livewire.update'), [
        'components' => [[
            'snapshot' => json_encode($snapshot),
            'updates' => [],
            'calls' => [['method' => 'search', 'params' => ['PARAMETER_RAHASIA']]],
        ]],
    ], ['X-Livewire' => 'true', 'X-Simrs-Debug' => '1', 'X-CSRF-TOKEN' => $token])->assertOk();

    expect(json_encode(readDebugResponse($response)))->toContain('debug-probe', 'search')
        ->not->toContain('PARAMETER_RAHASIA');
});

class DevDebugProbe extends Component
{
    public function search(string $query): void {}

    public function render(): string
    {
        return '<div>Pencarian</div>';
    }
}
