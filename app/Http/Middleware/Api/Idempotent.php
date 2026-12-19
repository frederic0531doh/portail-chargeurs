<?php

namespace App\Http\Middleware\Api;

use App\Exceptions\PortailException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-tête `Idempotency-Key` (UUID) obligatoire : une clé rejouée renvoie la première réponse pendant
 * 24 h. Seules les réponses réussies sont conservées ; après une erreur, la clé peut resservir.
 */
class Idempotent
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if (! Str::isUuid($key)) {
            throw new PortailException(400, 'idempotency.key_required', __('api.idempotency_required'));
        }

        $hash = $this->hash($request);
        $record = $this->acquire($this->scope($request), Str::lower($key), $hash);

        if (! hash_equals($record->request_hash, $hash)) {
            throw new PortailException(422, 'idempotency.key_reused', __('api.idempotency_reused'));
        }

        if ($record->status_code !== null) {
            return response($record->response, $record->status_code, [
                'Content-Type' => 'application/json',
                'Idempotency-Replayed' => 'true',
            ]);
        }

        if (! $record->wasRecentlyCreated) {
            throw new PortailException(409, 'idempotency.in_progress', __('api.idempotency_in_progress'), ['Retry-After' => 1]);
        }

        // Une erreur du contrôleur arrive ici sous forme de réponse ; `finally` couvre le reste.
        $stored = false;

        try {
            $response = $next($request);

            if ($response->isSuccessful()) {
                $record->update([
                    'status_code' => $response->getStatusCode(),
                    'response' => (string) $response->getContent(),
                    'locked_at' => null,
                ]);
                $stored = true;
            }

            return $response;
        } finally {
            if (! $stored) {
                $record->delete();
            }
        }
    }

    /** Réserve la clé, ou retourne l'enregistrement existant. La contrainte d'unicité départage deux envois simultanés. */
    private function acquire(string $scope, string $key, string $hash): IdempotencyKey
    {
        $lockTimeout = now()->subSeconds(config('portail.api.idempotency_lock_seconds'));

        IdempotencyKey::query()->where(['scope' => $scope, 'key' => $key])
            ->where(fn ($query) => $query->where('expires_at', '<', now())
                ->orWhere(fn ($query) => $query->whereNull('status_code')->where('locked_at', '<', $lockTimeout)))
            ->delete();

        try {
            return IdempotencyKey::query()->create([
                'scope' => $scope,
                'key' => $key,
                'request_hash' => $hash,
                'locked_at' => now(),
                'expires_at' => now()->addHours(config('portail.api.idempotency_hours')),
            ]);
        } catch (UniqueConstraintViolationException) {
            return IdempotencyKey::query()->where(['scope' => $scope, 'key' => $key])->firstOrFail();
        }
    }

    private function scope(Request $request): string
    {
        $user = $request->user('sanctum');

        return ($user ? 'user:'.$user->getKey() : 'guest').'|'.$request->route()->getName();
    }

    private function hash(Request $request): string
    {
        $input = Arr::dot([...$request->post(), ...$request->json()->all()]);
        $files = array_map(
            fn ($file) => $file instanceof UploadedFile && $file->isValid() ? hash_file('sha256', $file->getPathname()) : null,
            Arr::dot($request->allFiles()),
        );
        ksort($input);
        ksort($files);

        // HMAC : le corps peut contenir un mot de passe.
        return hash_hmac('sha256', json_encode([$request->method(), $request->path(), $input, $files]), config('app.key'));
    }
}
