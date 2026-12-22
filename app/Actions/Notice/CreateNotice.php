<?php

namespace App\Actions\Notice;

use App\Actions\Notice\Concerns\ValidatesNotice;
use App\Models\Notice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Crée un avis, toujours non publié : la publication a son action (PublishNotice). */
class CreateNotice
{
    use ValidatesNotice;

    /** @param  array<string, mixed>  $data  champs de rules() ; les autres sont ignorés */
    public function handle(User $by, array $data): Notice
    {
        Gate::forUser($by)->authorize('create', Notice::class);
        $data = $this->validated($data, partial: false);

        return DB::transaction(function () use ($by, $data) {
            $notice = (new Notice)->fill($data)->forceFill(['is_published' => false]);
            $notice->save();
            $notice->logActivity('notice.created', ['kind' => $notice->kind->value], $by);

            return $notice->refresh();
        });
    }
}
