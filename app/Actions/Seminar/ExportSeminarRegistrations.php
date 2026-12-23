<?php

namespace App\Actions\Seminar;

use App\Models\SeminarSession;
use App\Models\User;
use App\Support\Seminar\RegistrationExport;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export CSV des inscriptions d'une session (agent), en flux. Le journal compte les lignes, sans leur contenu. */
class ExportSeminarRegistrations
{
    public function handle(SeminarSession $session, User $agent): StreamedResponse
    {
        Gate::forUser($agent)->authorize('export', $session);
        $export = new RegistrationExport($session);
        $session->logActivity('seminar_session.exported', ['rows' => $export->count()], $agent);

        return $export->download();
    }
}
