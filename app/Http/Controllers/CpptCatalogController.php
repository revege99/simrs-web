<?php

namespace App\Http\Controllers;

use App\Actions\CpptCatalog;
use App\Actions\PcareClient;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class CpptCatalogController extends Controller
{
    public function __invoke(string $type, Request $request, CpptCatalog $catalog, PcareClient $pcare): JsonResponse
    {
        Gate::authorize('view-khanza-cppt');

        if ($type === 'diagnoses') {
            $query = trim($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');
            try {
                $items = $query === '' ? [] : $pcare->diagnosisReferences($query);

                return response()->json(['items' => $items], headers: ['Cache-Control' => 'no-store']);
            } catch (ConnectionException|RuntimeException) {
                return response()->json(['message' => 'Referensi diagnosa PCare sementara tidak tersedia.'], 503);
            }
        }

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
