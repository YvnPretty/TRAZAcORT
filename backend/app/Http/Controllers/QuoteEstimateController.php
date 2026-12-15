<?php

namespace App\Http\Controllers;

use App\Support\PaymentCurrency;
use App\Support\QuoteEstimate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class QuoteEstimateController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'lines.*.role' => ['required', 'string', 'max:80'],
            'lines.*.hours' => ['required', 'integer', 'min:1', 'max:10000'],
            'lines.*.rate' => ['required', 'regex:/\A\d{1,6}(?:\.\d{1,2})?\z/', 'numeric', 'gt:0', 'max:100000'],
            'currency' => ['sometimes', 'required', Rule::in(PaymentCurrency::CODES)],
            'complexity' => ['required', Rule::in(array_keys(QuoteEstimate::FACTORS))],
            'overhead' => ['required', 'integer', 'between:0,100'],
            'margin' => ['required', 'integer', 'between:0,95'],
        ], attributes: [
            'lines.*.role' => 'rol', 'lines.*.hours' => 'horas', 'lines.*.rate' => 'tarifa',
            'complexity' => 'complejidad', 'overhead' => 'indirectos', 'margin' => 'margen',
        ]);

        return response()->json(QuoteEstimate::calculate($data))->header('Cache-Control', 'no-store');
    }
}
