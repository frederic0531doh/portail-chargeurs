<?php

namespace App\Actions\Account;

use App\Exceptions\EmailCorrectionRefused;
use App\Models\Organization;
use App\Models\User;
use App\Support\OneTimeCodes;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Un chargeur corrige l'adresse saisie à l'inscription, tant qu'elle n'est pas vérifiée. */
class CorrectUnverifiedEmail
{
    public const ERROR_BAG = 'correctEmail';

    private const PER_HOUR = 5;

    public function __construct(private OneTimeCodes $codes, private SendEmailVerification $sendVerification) {}

    /**
     * Règles communes au web et à l'API. Le mot de passe est contrôlé pour la garde en cours (session ou jeton).
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(User $user): array
    {
        return [
            'current_password' => ['bail', 'required', 'string', 'current_password'],
            'email' => ['bail', function (string $attribute, mixed $value, Closure $fail) use ($user) {
                if ($value === $user->email) {
                    $fail(__('domain.email_unchanged'));
                }
            }, ...RegisterShipper::emailRules()],
        ];
    }

    /**
     * À appeler aussi avant la validation des champs, pour donner le vrai motif du refus.
     *
     * @throws EmailCorrectionRefused
     */
    public static function ensureAllowed(User $user): void
    {
        match (true) {
            ! $user->is_active => throw new EmailCorrectionRefused(403, 'auth.account_disabled', __('domain.account_disabled')),
            ! $user->isShipper() => throw new EmailCorrectionRefused(403, 'auth.shipper_only', __('domain.shipper_only')),
            $user->hasVerifiedEmail() => throw new EmailCorrectionRefused(409, 'auth.email_already_verified', __('domain.email_already_verified')),
            default => null,
        };
    }

    /**
     * @param  string  $email  adresse validée par rules()
     * @param  bool  $codeRequired  application mobile : rien n'est modifié si aucun code ne peut être délivré
     */
    public function handle(User $user, string $email, bool $codeRequired = false): User
    {
        try {
            return DB::transaction(fn () => $this->correct($user, $email, $codeRequired));
        } catch (UniqueConstraintViolationException) {
            // Adresse prise par un autre compte depuis la validation.
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => __('validation.attributes.email')]),
            ])->errorBag(self::ERROR_BAG);
        }
    }

    private function correct(User $user, string $email, bool $codeRequired): User
    {
        // Relu et verrouillé : l'adresse a pu être vérifiée ou corrigée depuis le début de la requête.
        $account = User::query()->whereKey($user->getKey())->lockForUpdate()->sole();
        self::ensureAllowed($account);

        $limit = 'email-correction:'.$account->getKey();

        if (RateLimiter::tooManyAttempts($limit, self::PER_HOUR)) {
            throw new EmailCorrectionRefused(429, 'auth.too_many_email_changes', __('domain.too_many_email_changes'), [
                'Retry-After' => RateLimiter::availableIn($limit),
            ]);
        }

        $previous = $account->email;

        // Avant le changement : les jetons de mot de passe sont rangés par adresse.
        Password::broker(config('fortify.passwords'))->deleteToken($account);
        $this->codes->revoke($account);

        $account->forceFill(['email' => $email])->save();
        $account->logActivity('account.email_corrected', ['fields' => ['email']], $account);

        $account->organizations
            ->filter(fn (Organization $organization) => Str::lower((string) $organization->email) === $previous)
            ->each(function (Organization $organization) use ($account) {
                $organization->update(['email' => $account->email]);
                $organization->logActivity('organization.updated', ['fields' => ['email']], $account);
            });

        $this->sendVerification->handle($account, $codeRequired);
        RateLimiter::hit($limit, 3600);

        return $account;
    }
}
