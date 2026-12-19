<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Page `password.confirm`, demandée avant toute opération sur la double authentification. */
class ConfirmPasswordController extends Controller
{
    public function __invoke(Request $request): View
    {
        // Page ouverte directement : sans destination, Fortify renverrait un agent vers /espace.
        if (! $request->session()->has('url.intended')) {
            redirect()->setIntendedUrl(route($request->user()->isStaff() ? 'admin.two-factor.setup' : 'app.dashboard'));
        }

        return view('admin.auth.confirm-password');
    }
}
