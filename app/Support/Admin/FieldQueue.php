<?php

namespace App\Support\Admin;

use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Models\FieldRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Files des quatre services de terrain (parcs, entrepôt réel sous douane, transit, escorte). `sent_at` : premier envoi
 * à l'OIC (`submitted_at`), d'où se compte l'ancienneté.
 */
final class FieldQueue
{
    /** Demandes qui attendent l'OIC : badge du menu, tête de file, dossier suivant. */
    public const TO_INSTRUCT = [FieldRequestStatus::Submitted, FieldRequestStatus::InReview];

    /** Valeurs du filtre `?agent=`, en plus de l'`uuid` d'un agent. */
    public const MINE = 'moi';

    public const UNASSIGNED = 'aucun';

    /** Termes de recherche plus longs ignorés au-delà. */
    public const SEARCH_LENGTH = 60;

    /**
     * Demandes envoyées à l'OIC. Un brouillon n'est jamais montré, même annulé ensuite par le chargeur.
     *
     * @return Builder<FieldRequest>
     */
    public static function received(?FieldRequestType $type = null): Builder
    {
        return FieldRequest::query()
            ->when($type, fn (Builder $query) => $query->where('field_requests.type', $type))
            ->whereNot('field_requests.status', FieldRequestStatus::Draft)
            ->where(fn (Builder $query) => $query->whereNot('field_requests.status', FieldRequestStatus::Cancelled)->orWhereNotNull('field_requests.submitted_at'));
    }

    /**
     * Ajoute `sent_at` : premier envoi, ou création pour une demande d'avant la colonne `submitted_at`.
     *
     * @param  Builder<FieldRequest>  $query
     * @return Builder<FieldRequest>
     */
    public static function withSentAt(Builder $query): Builder
    {
        return $query->select('field_requests.*')
            ->selectRaw('coalesce(field_requests.submitted_at, field_requests.created_at) as sent_at')
            ->withCasts(['sent_at' => 'datetime']);
    }

    /** @return list<FieldRequestStatus> onglets de la file, sans le brouillon */
    public static function statuses(): array
    {
        return array_values(array_filter(FieldRequestStatus::cases(), fn (FieldRequestStatus $case) => $case !== FieldRequestStatus::Draft));
    }

    /**
     * Demandes à instruire d'abord.
     *
     * @param  Builder<FieldRequest>  $query
     * @return Builder<FieldRequest>
     */
    public static function toInstructFirst(Builder $query): Builder
    {
        return $query->orderByRaw('case when field_requests.status in (?, ?) then 0 else 1 end', array_column(self::TO_INSTRUCT, 'value'));
    }

    /**
     * Référence, texte de la demande (marchandise, trajet, déclaration, entrepôt) ou raison sociale de la structure.
     *
     * @param  Builder<FieldRequest>  $query
     * @return Builder<FieldRequest>
     */
    public static function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(fn (Builder $query) => $query
            ->whereHas('organization', fn (Builder $query) => $query->whereRaw("organizations.legal_name like ? escape '!'", [$like]))
            // La recherche du domaine retire ces caractères : un terme vide y correspondrait à tout.
            ->when(trim($term, ' \\%_') !== '', fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->search($term))));
    }

    /**
     * @param  Builder<FieldRequest>  $query
     * @param  string  $agent  MINE, UNASSIGNED ou `uuid` d'un agent
     * @return Builder<FieldRequest>
     */
    public static function forAgent(Builder $query, string $agent, User $user): Builder
    {
        return match ($agent) {
            self::MINE => $query->where('field_requests.assigned_to', $user->getKey()),
            self::UNASSIGNED => $query->whereNull('field_requests.assigned_to'),
            default => $query->whereHas('assignee', fn (Builder $query) => $query->where('users.uuid', $agent)),
        };
    }

    /**
     * `uuid` de la demande à instruire du même service qui suit celle-ci ; la première de la file si celle-ci n'y est
     * plus. Les demandes confiées à un collègue sont passées.
     */
    public static function after(FieldRequest $request, User $user): ?string
    {
        $queue = self::withSentAt(self::received($request->type))->whereIn('status', self::TO_INSTRUCT)
            ->where(fn (Builder $query) => $query->whereNull('assigned_to')->orWhere('assigned_to', $user->getKey())->orWhere('id', $request->getKey()))
            ->orderBy('sent_at')->orderBy('field_requests.id')->toBase()->pluck('uuid');
        $position = $queue->search($request->uuid);

        return $queue->get($position === false ? 0 : $position + 1);
    }

    /** Module de l'administration d'un type de demande (menu, fil d'Ariane, file). */
    public static function module(FieldRequestType $type): AdminModule
    {
        return match ($type) {
            FieldRequestType::Parking => AdminModule::Parking,
            FieldRequestType::BondedWarehouse => AdminModule::Warehouse,
            FieldRequestType::Transit => AdminModule::Transit,
            FieldRequestType::Escort => AdminModule::Escort,
        };
    }

    /** Mesure lisible : « 12,5 t », « 40 m³ ». */
    public static function measure(float|string|null $value, string $unit): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (float) $value;

        return number_format($value, fmod($value, 1) == 0 ? 0 : 2, ',', "\u{202F}")."\u{00A0}".$unit;
    }

    /** Mesure d'un export, sans unité ni zéro inutile : « 28 », « 12,5 ». */
    public static function number(float|string|null $value): string
    {
        return $value === null ? '' : str_replace('.', ',', (string) (float) $value);
    }
}
