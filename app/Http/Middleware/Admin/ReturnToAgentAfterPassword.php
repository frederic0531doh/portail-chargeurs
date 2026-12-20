<?php

namespace App\Http\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * À placer avant `password.confirm`. Quand la confirmation du mot de passe interrompt l'envoi, l'utilisateur retrouve
 * le formulaire, avec sa saisie, ou la fiche de l'agent : l'action n'est pas rejouée, un message l'invite à recommencer.
 */
class ReturnToAgentAfterPassword
{
    /** Saisie interrompue, gardée en session jusqu'au prochain formulaire d'agent ouvert. */
    public const DRAFT = 'admin.staff.draft';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response->isRedirect(route('password.confirm'))) {
            $form = match (true) {
                $request->routeIs('admin.staff.store') => route('admin.staff.create'),
                $request->routeIs('admin.staff.update') => route('admin.staff.edit', $request->route('agent')),
                default => null,
            };

            if ($form) {
                $request->session()->put(self::DRAFT, ['form' => $form, 'input' => $request->only(['name', 'email', 'phone', 'roles', 'fingerprint'])]);
            }

            redirect()->setIntendedUrl(($form ?? route('admin.staff.show', $request->route('agent'))).'?interrompu=1');
        }

        return $response;
    }

    /** Remet dans le formulaire la saisie interrompue, une seule fois. */
    public static function restore(Request $request): void
    {
        $draft = $request->session()->pull(self::DRAFT);

        if ($request->boolean('interrompu') && ($draft['form'] ?? null) === $request->url() && ! $request->session()->hasOldInput()) {
            $request->session()->now('_old_input', $draft['input']);
        }
    }
}
