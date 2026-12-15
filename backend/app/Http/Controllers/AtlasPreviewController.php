<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class AtlasPreviewController extends Controller
{
    public function __invoke(): JsonResponse
    {
        try {
            $sample = DB::connection('mongo_stage')->getCollection('cotizaciones_prueba')->findOne(
                ['caso' => 'atlas-solo-prueba'],
                ['projection' => ['_id' => 0, 'moneda' => 1, 'importe_centavos' => 1,
                    'tasa_mxn_millones' => 1, 'equivalente_mxn_centavos' => 1], 'maxTimeMS' => 3000]
            );
            if ($sample !== null && $sample['moneda'] === 'USD') {
                return response()->json([
                    'status' => 'connected', 'data' => [
                        'currency' => 'USD',
                        'amount_cents' => (int) $sample['importe_centavos'],
                        'rate_units' => (int) $sample['tasa_mxn_millones'],
                        'mxn_cents' => (int) $sample['equivalente_mxn_centavos'],
                    ],
                ])->header('Cache-Control', 'no-store');
            }
        } catch (\Throwable) {
            // No publicar detalles de conexiones ni credenciales.
        }

        return response()->json(['status' => 'not_available'], 503)->header('Cache-Control', 'no-store');
    }
}
