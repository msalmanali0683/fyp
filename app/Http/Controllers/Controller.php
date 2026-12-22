<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Largest page size any list endpoint will return, so a client cannot
     * dump a whole table with ?per_page=1000000.
     */
    public const MAX_PER_PAGE = 500;

    protected function perPage(Request $request, int $default = 15): int
    {
        $requested = $request->integer('per_page', $default);

        return max(1, min($requested, self::MAX_PER_PAGE));
    }
}
