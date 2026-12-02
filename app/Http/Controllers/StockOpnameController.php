<?php

namespace App\Http\Controllers;

use App\Actions\KhanzaMenu;
use App\Actions\StockOpname;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StockOpnameController extends Controller
{
    public function __invoke(Request $request, KhanzaMenu $menus): View
    {
        abort_unless(isset($menus->visible($request->user())['stok-opname']), 403);

        return view('menu', ['menu' => 'stok-opname']);
    }

    public function inventory(Request $request, KhanzaMenu $menus, StockOpname $opname): JsonResponse
    {
        abort_unless(isset($menus->visible($request->user())['stok-opname']), 403);
        $location = $request->validate(['location' => ['nullable', 'string', 'max:5']])['location'] ?? null;

        return response()->json(['items' => $opname->inventory($location)], headers: ['Cache-Control' => 'private, no-store']);
    }
}
