<?php

namespace App\Http\Controllers;

use App\Actions\CpptCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CpptCatalogController extends Controller
{
    public function __invoke(string $type, CpptCatalog $catalog): JsonResponse
    {
        Gate::authorize('view-khanza-cppt');

        return $this->response($catalog, $type);
    }

    public function pharmacyMedicines(CpptCatalog $catalog): JsonResponse
    {
        Gate::authorize('view-khanza-pharmacy', 'validasi');

        return $this->response($catalog, 'medicines');
    }

    private function response(CpptCatalog $catalog, string $type): JsonResponse
    {
        try {
            return response()->json(['items' => $catalog->items($type)], headers: ['Cache-Control' => 'private, max-age=3600']);
        } catch (QueryException) {
            return response()->json(['message' => 'Katalog Khanza sementara tidak tersedia.'], 503);
        }
    }
}
