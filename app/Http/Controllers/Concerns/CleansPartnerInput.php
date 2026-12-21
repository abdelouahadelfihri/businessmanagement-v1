<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/** Shared by customers and suppliers: accepts identifiers and websites the way people type them. */
trait CleansPartnerInput
{
    private function cleanPartnerInput(Request $request): void
    {
        foreach (['ice', 'rib', 'swift'] as $field) {
            if (is_string($value = $request->input($field))) {
                $request->merge([$field => preg_replace('/[\s.\-]+/', '', $value) ?: null]);
            }
        }

        $website = $request->input('website');
        if (is_string($website) && $website !== '' && ! str_contains($website, '://')) {
            $request->merge(['website' => 'https://' . $website]);
        }
    }
}
