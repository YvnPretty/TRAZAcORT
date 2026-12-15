<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class InstantQuoteInput
{
    public static function validate(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'brief' => ['required', 'string', 'max:4000'],
            'desired_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'project_type' => ['required', Rule::in(array_keys(InstantQuote::TYPES))],
            'features' => ['sometimes', 'array', 'list', 'max:5'],
            'features.*' => ['string', 'distinct', Rule::in(array_keys(InstantQuote::FEATURES))],
            'payment_currency' => ['required', Rule::in(PaymentCurrency::CODES)],
            'amount_cents' => ['prohibited'], 'exchange_rate' => ['prohibited'],
        ]);
        $data['features'] ??= [];
        sort($data['features']);
        [$url, $files, $links] = ProjectReferences::validatedInput($request);
        $refs = array_map(fn ($file) => [$file->getClientOriginalName(), hash_file('sha256', $file->getPathname())], $files);

        return [$data, hash('sha256', json_encode([$data, $url, $refs, $links], JSON_THROW_ON_ERROR))];
    }
}
