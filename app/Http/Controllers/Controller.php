<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * Answer for a record created from another form's "+" popup: hands it back to that form,
     * which selects it. Returns null when the create page was opened normally.
     *
     * @param array<string, mixed> $data data-* attributes for the new option
     */
    protected function quickCreated(int $id, string $label, array $data = []): ?Response
    {
        if (! request()->boolean('quick')) {
            return null;
        }

        return response()->view('partials.quick-created', [
            'message' => ['type' => 'quick-created', 'id' => $id, 'label' => $label, 'data' => (object) $data],
        ]);
    }
}