<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Alihkan tamu ke halaman login dan pengguna login ke dashboard [D-45].
     */
    public function __invoke(Request $request): RedirectResponse
    {
        return to_route($request->user() ? 'dashboard' : 'login');
    }
}
