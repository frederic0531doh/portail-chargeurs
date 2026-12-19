<?php

namespace App\Models;

use App\Enums\ActivityChannel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;

/** Journal d'activité. Écrire par `logActivity()` (LogsActivity) ou `ActivityLog::record()`. */
#[Fillable(['user_id', 'action', 'changes', 'ip_hash', 'channel'])]
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'channel' => ActivityChannel::class,
        ];
    }

    /** @param  array<string, mixed>  $changes */
    public static function record(string $action, ?Model $subject = null, array $changes = [], ?User $by = null): self
    {
        $request = request();
        $fromRequest = $request->route() !== null;

        $log = new self([
            'user_id' => ($by ?? Auth::user())?->getKey(),
            'action' => $action,
            'changes' => $changes ?: null,
            'ip_hash' => $fromRequest && $request->ip() ? hash_hmac('sha256', $request->ip(), config('app.key')) : null,
            'channel' => match (true) {
                ! $fromRequest => ActivityChannel::System,
                $request->is('api', 'api/*') => ActivityChannel::Api,
                $request->is('admin', 'admin/*') => ActivityChannel::Admin,
                default => ActivityChannel::Web,
            },
        ]);

        if ($subject) {
            $log->subject()->associate($subject);
        }

        $log->save();

        return $log;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
