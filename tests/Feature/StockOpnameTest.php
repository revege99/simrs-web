<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function (): void {
    config(['simrs.pharmacy.batch_stock' => false, 'cache.default' => 'database']);
    $schema = Schema::connection('khanza');
    $schema->create('bangsal', function (Blueprint $table): void {
        $table->string('kd_bangsal')->primary();
        $table->string('nm_bangsal');
        $table->string('status');
    });
    $schema->create('databarang', function (Blueprint $table): void {
        $table->string('kode_brng')->primary();
        foreach (['nama_brng', 'kdjns', 'kode_sat', 'status'] as $column) {
            $table->string($column);
        }
        $table->double('dasar');
    });
    $schema->create('jenis', function (Blueprint $table): void {
        $table->string('kdjns')->primary();
        $table->string('nama');
    });
    $schema->create('kodesatuan', function (Blueprint $table): void {
        $table->string('kode_sat')->primary();
        $table->string('satuan');
    });
    $identity = ['kode_brng', 'kd_bangsal', 'no_batch', 'no_faktur'];
    $schema->create('gudangbarang', function (Blueprint $table) use ($identity): void {
        foreach ($identity as $column) {
            $table->string($column);
        }
        $table->double('stok');
        $table->primary($identity);
    });
    $schema->create('opname', function (Blueprint $table) use ($identity): void {
        foreach ([...$identity, 'tanggal', 'keterangan'] as $column) {
            $table->string($column);
        }
        foreach (['h_beli', 'stok', 'real', 'selisih', 'lebih', 'nomihilang', 'nomilebih'] as $column) {
            $table->double($column);
        }
        $table->primary([...$identity, 'tanggal']);
    });
    $schema->create('riwayat_barang_medis', function (Blueprint $table) use ($identity): void {
        foreach ([...$identity, 'posisi', 'tanggal', 'jam', 'petugas', 'status', 'keterangan'] as $column) {
            $table->string($column);
        }
        foreach (['stok_awal', 'masuk', 'keluar', 'stok_akhir'] as $column) {
            $table->double($column);
        }
    });

    $db = DB::connection('khanza');
    $db->table('bangsal')->insert(['kd_bangsal' => 'AP', 'nm_bangsal' => 'Apotek', 'status' => '1']);
    $db->table('jenis')->insert(['kdjns' => 'OB', 'nama' => 'Obat']);
    $db->table('kodesatuan')->insert(['kode_sat' => 'TAB', 'satuan' => 'Tablet']);
    $db->table('databarang')->insert([
        ['kode_brng' => 'O1', 'nama_brng' => 'Barang A', 'kdjns' => 'OB', 'kode_sat' => 'TAB', 'status' => '1', 'dasar' => 1000],
        ['kode_brng' => 'O2', 'nama_brng' => 'Barang B', 'kdjns' => 'OB', 'kode_sat' => 'TAB', 'status' => '1', 'dasar' => 500],
    ]);
    $db->table('gudangbarang')->insert([
        ['kode_brng' => 'O1', 'kd_bangsal' => 'AP', 'no_batch' => '', 'no_faktur' => '', 'stok' => 10],
        ['kode_brng' => 'O2', 'kd_bangsal' => 'AP', 'no_batch' => '', 'no_faktur' => '', 'stok' => 1],
    ]);
});

afterEach(function (): void {
    DB::purge('khanza');
});

test('the stock opname page shows the complete cached catalog and can refresh it', function (): void {
    $inventory = route('stock-opname.inventory', ['location' => 'AP']);
    $this->get($inventory)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $this->get(route('menu.show', 'stok-opname'))->assertOk()->assertSee('Qty Real')->assertSee('Riwayat');
    $this->getJson($inventory)->assertOk()->assertJsonCount(2, 'items')
        ->assertJsonPath('items.0.unit', 'Tablet')->assertJsonPath('items.0.stock', 10);

    DB::connection('khanza')->table('databarang')->where('kode_brng', 'O1')->update(['nama_brng' => 'Barang A Baru']);
    $this->getJson($inventory)->assertJsonPath('items.0.name', 'Barang A');
    Livewire::test('menu.stock-opname')->call('refreshCatalog')->assertDispatched('stock-opname-refresh');
    $this->getJson($inventory)->assertJsonPath('items.0.name', 'Barang A Baru');
});

test('confirmation posts only entered counts with shortages, surplus and stock history', function (): void {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    $page = Livewire::test('menu.stock-opname')->set('location', 'AP')->set('note', 'Hitung fisik')
        ->call('confirmSave', [
            ['code' => 'O1', 'qty' => 0, 'stock' => 10, 'price' => 1000],
            ['code' => 'O2', 'qty' => 3, 'stock' => 1, 'price' => 500],
        ])->assertHasNoErrors();
    $this->assertDatabaseCount('opname', 0, 'khanza');
    $page->call('saveOpname')->assertHasNoErrors()->assertDispatched('stock-opname-saved');
    $this->assertDatabaseHas('opname', ['kode_brng' => 'O1', 'real' => 0, 'selisih' => 10, 'nomihilang' => 10000, 'lebih' => 0], 'khanza');
    $this->assertDatabaseHas('opname', ['kode_brng' => 'O2', 'real' => 3, 'selisih' => 0, 'lebih' => 2, 'nomilebih' => 1000], 'khanza');
    $this->assertDatabaseHas('gudangbarang', ['kode_brng' => 'O1', 'stok' => 0], 'khanza');
    $this->assertDatabaseHas('riwayat_barang_medis', ['kode_brng' => 'O2', 'stok_awal' => 1, 'stok_akhir' => 3, 'posisi' => 'Opname'], 'khanza');
});

test('a stock change after loading the catalog rolls back the entire opname', function (): void {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Livewire::test('menu.stock-opname')->set('location', 'AP')->set('note', 'Hitung fisik')
        ->call('confirmSave', [
            ['code' => 'O1', 'qty' => 5, 'stock' => 10, 'price' => 1000],
            ['code' => 'O2', 'qty' => 3, 'stock' => 2, 'price' => 500],
        ])->call('saveOpname')->assertHasErrors('opname');
    $this->assertDatabaseCount('opname', 0, 'khanza');
    $this->assertDatabaseCount('riwayat_barang_medis', 0, 'khanza');
    $this->assertDatabaseHas('gudangbarang', ['kode_brng' => 'O1', 'stok' => 10], 'khanza');
});

test('a missing stock opname note is reported through a toast without opening confirmation', function (): void {
    $this->actingAs(User::factory()->create(['khanza_admin' => true]));
    Livewire::test('menu.stock-opname')->set('location', 'AP')
        ->call('confirmSave', [['code' => 'O1', 'qty' => 5, 'stock' => 10, 'price' => 1000]])
        ->assertSet('pending', null)
        ->assertDispatched('toast-show')
        ->assertDontSee('Isi keterangan opname.');
});
