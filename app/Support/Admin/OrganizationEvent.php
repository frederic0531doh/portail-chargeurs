<?php

namespace App\Support\Admin;

use App\Enums\OrganizationDocumentKind;
use App\Enums\OrganizationRole;

/**
 * Événements du journal (`activity_logs.action`) affichés sur la fiche d'une structure. Les changements de statut de la
 * structure n'y sont pas : ils viennent de `status_histories`, avec leur motif.
 */
enum OrganizationEvent: string
{
    case Registered = 'organization.registered';
    case Updated = 'organization.updated';
    case DocumentAdded = 'organization.document_added';
    case DocumentRemoved = 'organization.document_removed';
    case DocumentAccepted = 'organization_document.accepted';
    case DocumentRejected = 'organization_document.rejected';
    case DocumentReopened = 'organization_document.pending';
    case MemberInvited = 'organization.member_invited';
    case InvitationResent = 'organization.invitation_resent';
    case InvitationCancelled = 'organization.invitation_cancelled';
    case MemberJoined = 'organization.member_joined';
    case MemberRemoved = 'organization.member_removed';
    case MemberLeft = 'organization.member_left';
    case MemberRoleChanged = 'organization.member_role_changed';

    private const FIELDS = [
        'legal_name' => 'raison sociale',
        'profile' => 'profil',
        'ncc' => 'NCC',
        'rccm' => 'RCCM',
        'address' => 'adresse',
        'city' => 'ville',
        'phone' => 'téléphone',
        'email' => 'e-mail',
    ];

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Structure inscrite',
            self::Updated => 'Informations modifiées',
            self::DocumentAdded => 'Pièce ajoutée',
            self::DocumentRemoved => 'Pièce retirée',
            self::DocumentAccepted => 'Pièce acceptée',
            self::DocumentRejected => 'Pièce refusée',
            self::DocumentReopened => 'Pièce à contrôler de nouveau',
            self::MemberInvited => 'Membre invité',
            self::InvitationResent => 'Invitation renvoyée',
            self::InvitationCancelled => 'Invitation annulée',
            self::MemberJoined => 'Membre arrivé',
            self::MemberRemoved => 'Membre retiré',
            self::MemberLeft => 'Membre parti',
            self::MemberRoleChanged => 'Rôle modifié',
        };
    }

    /** @param  array<int, mixed>  $fields  noms de colonnes ; un nom inconnu est tu */
    public static function fieldNames(array $fields): string
    {
        return implode(', ', array_intersect_key(self::FIELDS, array_flip(array_filter($fields, is_string(...)))));
    }

    /**
     * Détails lisibles de `changes`. Seules les valeurs attendues sont rendues : toute autre donnée du journal est tue.
     *
     * @param  array<string, mixed>|null  $changes
     * @param  array<string, string>  $members  uuid => nom des membres actuels
     * @param  OrganizationDocumentKind|null  $kind  type de la pièce, pour une décision sur une pièce
     * @return list<string>
     */
    public function details(?array $changes, array $members = [], ?OrganizationDocumentKind $kind = null): array
    {
        $text = fn (string $key) => is_string($changes[$key] ?? null) ? $changes[$key] : '';
        $role = fn (string $key) => OrganizationRole::tryFrom($text($key))?->label() ?? '';

        $lines = match ($this) {
            self::Registered => [],
            self::Updated => ['Champs modifiés' => self::fieldNames((array) ($changes['fields'] ?? []))],
            self::DocumentAdded, self::DocumentRemoved => [
                'Pièce' => OrganizationDocumentKind::tryFrom($text('kind'))?->label() ?? '',
                'Remplacement' => ($changes['replaced'] ?? false) === true ? 'l’ancienne pièce est retirée' : '',
            ],
            self::DocumentAccepted, self::DocumentRejected, self::DocumentReopened => ['Pièce' => $kind?->label() ?? ''],
            self::MemberInvited, self::InvitationResent, self::InvitationCancelled,
            self::MemberJoined, self::MemberRemoved, self::MemberLeft => ['Rôle' => $role('role')],
            self::MemberRoleChanged => [
                'Membre' => $members[$text('member')] ?? 'ancien membre',
                'Ancien rôle' => $role('from'),
                'Nouveau rôle' => $role('to'),
            ],
        };
        $lines = array_filter($lines, fn (string $line) => $line !== '');

        return array_map(fn (string $label, string $line) => "{$label} : {$line}", array_keys($lines), $lines);
    }
}
