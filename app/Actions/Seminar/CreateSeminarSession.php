<?php

namespace App\Actions\Seminar;

use App\Actions\Seminar\Concerns\ValidatesSeminarSession;
use App\Models\SeminarSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Crée une session de formation, toujours non publiée : la publication a son action (PublishSeminarSession). */
class CreateSeminarSession
{
    use ValidatesSeminarSession;

    /** @param  array<string, mixed>  $data  champs de rules() ; les autres sont ignorés */
    public function handle(User $by, array $data): SeminarSession
    {
        Gate::forUser($by)->authorize('create', SeminarSession::class);
        $data = $this->validated($data, partial: false);

        return DB::transaction(function () use ($by, $data) {
            $session = (new SeminarSession)->fill($data)->forceFill(['is_published' => false]);
            $session->save();
            $session->logActivity('seminar_session.created', ['kind' => $session->kind->value], $by);

            return $session->refresh();
        });
    }
}
