<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Endpoint FocusFlow memakai cookie session yang sama seperti versi
        // PHP native (SameSite=Lax). Token CSRF tidak bisa disisipkan ke
        // halaman frontend statis, jadi jalur backend/* dikecualikan.
        'backend/*',
    ];
}
