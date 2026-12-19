<?php

namespace App\Http\Controllers\Portail;

use App\Actions\Account\CorrectUnverifiedEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shared\CorrectEmailRequest;
use Illuminate\Http\RedirectResponse;

/** Envoi du formulaire de correction de l'adresse, depuis la page `verification.notice`. */
class CorrectEmailController extends Controller
{
    public function __invoke(CorrectEmailRequest $request, CorrectUnverifiedEmail $correct): RedirectResponse
    {
        $correct->handle($request->user(), $request->validated('email'));

        return to_route('verification.notice')->with('success', __('domain.email_corrected'));
    }
}
