<?php

namespace App\Support\Ticket;

use App\Exceptions\ActionRefused;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Protection contre les envois abusifs, sans paquet (docs/portail/domaine.md, « Règles de l'assistance ») : champ piège,
 * délai minimal de saisie (jeton de formulaire chiffré) et limites par adresse IP, par e-mail, par compte et par ticket.
 * Les clés de limite sont des empreintes : aucune adresse en clair dans le cache.
 */
final class TicketSpamGuard
{
    /** Champ piège du formulaire `/aide` : invisible pour une personne, il doit rester vide. */
    public const HONEYPOT = 'website';

    /** Champ caché du formulaire `/aide` : valeur de formToken(), créée à l'affichage. */
    public const FORM_TOKEN = 'form_token';

    private const TOKEN_TAG = 'ticket-form';

    /** Jeton à placer dans le formulaire invité à son affichage (horodatage chiffré). */
    public static function formToken(): string
    {
        return Crypt::encryptString(self::TOKEN_TAG.'|'.now()->getTimestamp());
    }

    /**
     * Formulaire web : piège vide, et envoi ni trop rapide ni trop tardif après l'affichage.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ActionRefused ticket.rejected (422)
     */
    public static function checkForm(array $input): void
    {
        if (filled($input[self::HONEYPOT] ?? null)) {
            throw self::rejected();
        }

        try {
            [$tag, $time] = array_pad(explode('|', Crypt::decryptString((string) ($input[self::FORM_TOKEN] ?? '')), 2), 2, '');
        } catch (DecryptException) {
            throw self::rejected();
        }

        $elapsed = now()->getTimestamp() - (int) $time;

        if ($tag !== self::TOKEN_TAG || ! ctype_digit($time) || $elapsed < config('portail.tickets.guest_min_seconds')
            || $elapsed > config('portail.tickets.guest_form_ttl_minutes') * 60) {
            throw self::rejected();
        }
    }

    /**
     * Ouverture par un invité : au plus N par adresse IP et par heure, et par e-mail et par jour.
     *
     * @throws ActionRefused ticket.too_many (429)
     */
    public static function hitGuestLimits(string $email, ?string $ip): void
    {
        $limits = ['email:'.self::fingerprint(Str::lower(trim($email))) => [config('portail.tickets.guest_per_email_per_day'), 86400]];

        if ($ip !== null && $ip !== '') {
            $limits['ip:'.self::fingerprint($ip)] = [config('portail.tickets.guest_per_ip_per_hour'), 3600];
        }

        self::hit($limits);
    }

    /** Ouverture par un chargeur connecté : au plus N par compte et par heure. */
    public static function hitUserLimit(User $user): void
    {
        self::hit(['user:'.$user->getKey() => [config('portail.tickets.per_user_per_hour'), 3600]]);
    }

    /** Réponses d'un invité par son lien : au plus N par ticket et par heure. */
    public static function hitGuestReplyLimit(Ticket $ticket): void
    {
        self::hit(['reply:'.$ticket->getKey() => [config('portail.tickets.guest_replies_per_hour'), 3600]]);
    }

    /** @param  array<string, array{0: int, 1: int}>  $limits  clé => [maximum, durée en secondes] */
    private static function hit(array $limits): void
    {
        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts('tickets:'.$key, $max)) {
                $seconds = max(1, RateLimiter::availableIn('tickets:'.$key));

                throw ActionRefused::because('ticket.too_many', ['minutes' => (int) ceil($seconds / 60)], 429, $seconds);
            }
        }

        foreach ($limits as $key => [, $decay]) {
            RateLimiter::hit('tickets:'.$key, $decay);
        }
    }

    private static function fingerprint(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private static function rejected(): ActionRefused
    {
        return ActionRefused::because('ticket.rejected', status: 422);
    }
}
