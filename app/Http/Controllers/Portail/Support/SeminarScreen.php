<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\PaymentStatus;
use App\Models\Organization;
use App\Models\SeminarRegistration;
use App\Models\SeminarSession;
use App\Models\User;
use App\Services\Payment\FakePaymentGateway;
use App\Support\DisplayDate;
use App\Support\Files\PrivateFile;
use App\Support\Money;
use App\Support\Seminar\RegistrationAbilities;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Séminaires de formation de /espace/carte#seminaires (App-CarteChargeur.dc.html) : calendrier, inscription et
 * inscriptions de la structure active. Lecture seule ; les droits viennent de RegistrationAbilities.
 */
class SeminarScreen
{
    /** @return Collection<int, SeminarSession> calendrier : publiées, non terminées, annulées comprises */
    public function sessions(): Collection
    {
        return SeminarSession::query()->calendar()->withCount('activeRegistrations')
            ->orderByRaw('case when starts_at is null then 1 else 0 end')->orderBy('starts_at')->orderBy('id')->get();
    }

    /** @return Collection<int, SeminarRegistration> inscriptions de la structure, les plus récentes d'abord */
    public function registrations(Organization $organization): Collection
    {
        return $organization->seminarRegistrations()->with(['session', 'payments', 'latestPayment'])->latest('id')->get();
    }

    /**
     * Inscriptions actives de la structure par session (pour la colonne « Action » du calendrier).
     *
     * @param  Collection<int, SeminarRegistration>  $registrations
     * @return array<int, int> id de session => inscriptions actives
     */
    public function registeredBySession(Collection $registrations): array
    {
        return $registrations->filter(fn (SeminarRegistration $registration) => in_array($registration->status, SeminarRegistration::HOLDING_SEAT, true))
            ->countBy('seminar_session_id')->all();
    }

    /** Session ouverte à l'inscription pour cet utilisateur et sa structure (places restantes non nulles). */
    public function canRegister(User $user, Organization $organization, SeminarSession $session): bool
    {
        return RegistrationAbilities::canRegister($user, $organization, $session);
    }

    /** @return array{can_cancel: bool, can_pay: bool, can_download_certificate: bool} */
    public function abilities(User $user, SeminarRegistration $registration): array
    {
        return RegistrationAbilities::for($user, $registration);
    }

    /** « 15 janv. 2027, 09:00 – 17:00 », « 15 janv. 2027 – 16 janv. 2027 », ou null sans date. */
    public function dates(SeminarSession $session): ?string
    {
        $start = $session->starts_at;

        if ($start === null) {
            return null;
        }

        $end = $session->ends_at;
        $sameDay = $end !== null && DisplayDate::format($start, 'YYYY-MM-DD') === DisplayDate::format($end, 'YYYY-MM-DD');

        return match (true) {
            $end === null => DisplayDate::format($start).', '.BscScreen::time($start),
            $sameDay => DisplayDate::format($start).', '.BscScreen::time($start)."\u{00A0}– ".BscScreen::time($end),
            default => DisplayDate::format($start)."\u{00A0}– ".DisplayDate::format($end),
        };
    }

    /** « 12 places restantes », « Complet » ou « Places non limitées ». */
    public function seats(SeminarSession $session): string
    {
        $left = $session->seatsLeft();

        return match (true) {
            $left === null => __('portail.seminars.seats_unlimited'),
            $left === 0 => __('portail.seminars.full'),
            default => trans_choice('portail.seminars.seats_left', $left),
        };
    }

    /** Tarif de la session, ou null s'il n'est pas connu (affiché « [à fournir] »). */
    public function fee(SeminarSession $session): ?string
    {
        return $session->fee() === null ? null : Money::xof($session->fee());
    }

    /** Fin du délai d'annulation en ligne, « 13 janv. 2027 à 9 h 00 », ou null sans date. */
    public function deadline(SeminarRegistration $registration): ?string
    {
        $deadline = $registration->session->cancellationDeadline();

        return $deadline ? BscScreen::moment($deadline) : null;
    }

    /** Paiement simulé en attente (passerelle de développement). */
    public function simulated(SeminarRegistration $registration): bool
    {
        $payment = $registration->latestPayment;

        return $payment?->status === PaymentStatus::Pending && $payment->provider === FakePaymentGateway::NAME;
    }

    public function hasPendingPayment(SeminarRegistration $registration): bool
    {
        return $registration->latestPayment?->status === PaymentStatus::Pending;
    }

    public function certificateUrl(SeminarRegistration $registration): string
    {
        return URL::temporarySignedRoute('app.seminars.certificate', now()->addMinutes(PrivateFile::LINK_MINUTES), ['registration' => $registration->uuid]);
    }
}
