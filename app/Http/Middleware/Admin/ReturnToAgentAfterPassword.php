<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * À placer avant `password.confirm`. Quand la confirmation du mot de passe interrompt l'envoi, l'utilisateur
 * retrouve la fiche de l'agent : l'action n'est pas rejouée, un message l'invite à recommencer.
 */
class ReturnToAgentAfterPassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->isRedirect(route('password.confirm'))) {
            redirect()->setIntendedUrl(route('admin.staff.show', ['agent' => $request->route('agent'), 'interrompu' => 1]));
        }

        return $response;
    }
}
