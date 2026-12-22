<?php

namespace App\Actions\Service;

use App\Models\Faq;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Retire une question (`deleted_at`) et renumérote les questions de son groupe. */
class DeleteFaq
{
    public function handle(Faq $faq, User $by): void
    {
        Gate::forUser($by)->authorize('update', Service::class);

        DB::transaction(function () use ($faq, $by) {
            $faq->delete();

            $others = Faq::query()->where('service_id', $faq->service_id)->orderBy('position')->orderBy('id')->lockForUpdate()->get();

            foreach ($others->values() as $index => $other) {
                if ($other->position !== $index + 1) {
                    $other->forceFill(['position' => $index + 1])->save();
                }
            }

            $slug = $faq->service_id ? Service::withTrashed()->whereKey($faq->service_id)->value('slug') : null;
            $faq->logActivity('faq.deleted', ['service' => $slug], $by);
        });
    }
}
