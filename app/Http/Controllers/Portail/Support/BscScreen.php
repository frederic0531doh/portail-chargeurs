<?php

namespace App\Http\Controllers\Portail\Support;

use App\Enums\BscDocumentKind;
use App\Enums\BscFeeDecision;
use App\Enums\BscStatus;
use App\Enums\OrganizationRole;
use App\Enums\UserType;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\Payment;
use App\Models\StatusHistory;
use App\Models\User;
use App\Support\Bsc\BscAbilities;
use App\Support\Bsc\BscFields;
use App\Support\Bsc\RequiredDocuments;
use App\Support\DisplayDate;
use App\Support\Files\PrivateFile;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/** Textes et liens des écrans du BSC. Lecture seule : droits et contrôles viennent du domaine (App\Support\Bsc). */
class BscScreen
{
    public function __construct(private RequiredDocuments $required) {}

    /** « Anvers → Abidjan », ou null si aucun port n'est saisi. */
    public static function route(BscRequest $bsc): ?string
    {
        $port = fn (?string $code) => $code === null ? '…' : (__('portail.ports')[$code] ?? $code);

        return $bsc->port_of_loading || $bsc->port_of_discharge ? $port($bsc->port_of_loading).' → '.$port($bsc->port_of_discharge) : null;
    }

    /**
     * Informations d'une étape, pour un récapitulatif.
     *
     * @return list<array{label: string, value: ?string, required: bool}>
     */
    public function details(BscRequest $bsc, int $step): array
    {
        return array_map(fn (string $field) => [
            'label' => $this->label($field),
            'value' => filled($bsc->getAttribute($field)) ? $this->value($bsc, $field) : null,
            'required' => in_array($field, BscFields::REQUIRED, true),
        ], BscFields::STEPS[$step]);
    }

    /**
     * Ce qu'il reste à faire avant l'envoi : étape => libellés.
     *
     * @return array<int, list<string>>
     */
    public function missing(BscRequest $bsc): array
    {
        $fields = BscFields::missing($bsc);

        return array_filter([
            1 => array_map($this->label(...), array_values(array_intersect(BscFields::STEPS[1], $fields))),
            2 => array_map($this->label(...), array_values(array_intersect(BscFields::STEPS[2], $fields))),
            3 => array_map(fn (BscDocumentKind $kind) => $kind->label(), $this->required->missing($bsc)),
        ]);
    }

    /** Étape à ouvrir pour reprendre un dossier : la première incomplète, sinon la vérification. */
    public function resumeStep(BscRequest $bsc): int
    {
        return array_key_first($this->missing($bsc)) ?? 5;
    }

    /**
     * Lien de la liste : l'action la plus utile à cet utilisateur.
     *
     * @return array{string, string} libellé, adresse
     */
    public function action(User $user, BscRequest $bsc): array
    {
        $can = BscAbilities::for($user, $bsc);
        $show = route('app.bsc.show', $bsc);

        return match (true) {
            $can['can_edit'] && $bsc->status === BscStatus::Draft => [__('portail.bsc.actions.resume'), route('app.bsc.step', [$bsc, $this->resumeStep($bsc)])],
            $can['can_edit'] => [__('portail.bsc.actions.complete_short'), $show],
            $can['can_pay'] => [__('portail.bsc.actions.pay_short'), $show.'#paiement'],
            $this->pdfReady($user, $bsc) => [__('portail.bsc.actions.download'), $this->fileUrl('app.bsc.pdf', $bsc)],
            in_array($bsc->status, [BscStatus::Submitted, BscStatus::InReview, BscStatus::AwaitingPayment], true) => [__('portail.bsc.actions.follow'), $show],
            default => [__('portail.actions.view'), $show],
        };
    }

    public function pdfReady(User $user, BscRequest $bsc): bool
    {
        return BscAbilities::for($user, $bsc)['can_download_pdf'] && PrivateFile::exists($bsc->pdf_path);
    }

    public function receiptUrl(BscRequest $bsc, ?Payment $payment): ?string
    {
        return $payment && PrivateFile::exists($payment->receipt_path)
            ? $this->fileUrl('app.bsc.receipt', $bsc, payment: $payment)
            : null;
    }

    /** Adresse signée, de courte durée. La route vérifie aussi la session et la policy. */
    public function fileUrl(string $route, BscRequest $bsc, mixed ...$parameters): string
    {
        return URL::temporarySignedRoute($route, now()->addMinutes(PrivateFile::LINK_MINUTES), ['bsc' => $bsc, ...$parameters]);
    }

    /**
     * Pourquoi cet utilisateur ne peut ni envoyer ni payer ; vide s'il le peut.
     *
     * @return list<string>
     */
    public function blockers(User $user, BscRequest $bsc): array
    {
        if ($user->can('submit', $bsc)) {
            return [];
        }

        $status = $bsc->organization->verification_status;
        $isMember = $user->organizationRole($bsc->organization) === OrganizationRole::Agent;

        return array_map(fn (string $key) => __('portail.bsc.blocked.'.$key), array_keys(array_filter([
            $status->value => $status !== VerificationStatus::Verified,
            'role' => $isMember && $status !== VerificationStatus::Suspended,
        ])));
    }

    /** Frais : décision de l'OIC, jamais un montant supposé. */
    public function fee(BscRequest $bsc): string
    {
        return match (true) {
            $bsc->fee_decision === BscFeeDecision::Waived => $bsc->fee_decision->label(),
            $bsc->fee_decision === BscFeeDecision::Charged => Money::xof((int) $bsc->amount_xof),
            in_array($bsc->status, [BscStatus::Draft, BscStatus::Submitted, BscStatus::InReview, BscStatus::Incomplete], true) => __('portail.bsc.fees.undecided'),
            default => __('portail.bsc.fees.none'),
        };
    }

    /**
     * Du plus récent au plus ancien, création comprise. Seule l'origine est donnée, jamais le nom d'un agent.
     *
     * @return Collection<int, array{label: string, by: string, date: string, comment: ?string}>
     */
    public function history(BscRequest $bsc): Collection
    {
        return $bsc->statusHistories->toBase()->map(fn (StatusHistory $history) => [
            'label' => BscStatus::from($history->to)->label(),
            'by' => __('portail.bsc.history.'.match ($history->user?->type) {
                UserType::Staff => 'oic',
                UserType::Shipper => 'shipper',
                null => 'system',
            }),
            'date' => self::moment($history->created_at),
            'comment' => $history->comment,
        ])->push([
            'label' => __('portail.bsc.history.created'),
            'by' => __('portail.bsc.history.shipper'),
            'date' => self::moment($bsc->created_at),
            'comment' => null,
        ]);
    }

    /** « Brouillon enregistré à 10 h 42 », avec la date si ce n'est pas aujourd'hui. */
    public static function saved(BscRequest $bsc): string
    {
        return DisplayDate::format($bsc->updated_at) === DisplayDate::format(now())
            ? __('portail.bsc.saved_at', ['time' => self::time($bsc->updated_at)])
            : __('portail.bsc.saved_on', ['date' => self::moment($bsc->updated_at)]);
    }

    /** « 16 déc. 2026 à 10 h 42 » */
    public static function moment(CarbonInterface $date): string
    {
        return __('portail.bsc.moment', ['date' => DisplayDate::format($date), 'time' => self::time($date)]);
    }

    private static function time(CarbonInterface $date): string
    {
        return DisplayDate::format($date, app()->isLocale('fr') ? "H[\u{00A0}h\u{00A0}]mm" : "h:mm[\u{00A0}]A");
    }

    private function label(string $field): string
    {
        return __('portail.bsc.recap')[$field] ?? __('portail.bsc.fields.'.$field);
    }

    private function value(BscRequest $bsc, string $field): string
    {
        $value = $bsc->getAttribute($field);

        return match ($field) {
            'port_of_loading', 'port_of_discharge' => isset(__('portail.ports')[$value]) ? __('portail.ports')[$value]." ({$value})" : $value,
            'eta' => $value->locale(app()->getLocale())->isoFormat('ll'), // date sans heure : aucun fuseau à appliquer
            'packaging' => $value->label(),
            'container_numbers' => implode("\n", $value),
            'gross_weight_kg' => Figure::format($value)."\u{00A0}kg",
            'containers_count', 'fob_value' => Figure::format($value),
            default => $value,
        };
    }
}
