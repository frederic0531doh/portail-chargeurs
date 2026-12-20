<?php

namespace App\Support\Admin;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * Modules de l'administration (docs/portail/admin.md) : libellé, groupe, icône et rôles.
 * Chaque module a sa permission `admin.<module>` (menu, badges, routes : `can:admin.bsc`). Son entrée de
 * menu devient un lien dès que la route `admin.<module>.index` existe.
 */
enum AdminModule: string
{
    case Organizations = 'organizations';
    case Cards = 'cards';
    case Bsc = 'bsc';
    case Dut = 'dut';
    case Freight = 'freight';
    case Convoys = 'convoys';
    case Sysanev = 'sysanev';
    case Parking = 'parking';
    case Warehouse = 'warehouse';
    case Transit = 'transit';
    case Escort = 'escort';
    case Seminars = 'seminars';
    case Observatory = 'observatory';
    case Services = 'services';
    case Notices = 'notices';
    case Documents = 'documents';
    case Tickets = 'tickets';
    case Notifications = 'notifications';
    case Payments = 'payments';
    case Staff = 'staff';
    case Api = 'api';
    case Settings = 'settings';
    case Activity = 'activity';

    public function label(): string
    {
        return match ($this) {
            self::Organizations => 'Comptes et structures',
            self::Cards => 'Cartes du chargeur',
            self::Bsc => 'BSC',
            self::Dut => 'DUT',
            self::Freight => 'Bourse de Fret',
            self::Convoys => 'Convois et géolocalisation',
            self::Sysanev => 'SYSANEV',
            self::Parking => 'Parcs de stationnement',
            self::Warehouse => 'Entrepôt réel sous douane',
            self::Transit => 'Transit',
            self::Escort => 'Escorte',
            self::Seminars => 'Séminaires',
            self::Observatory => 'Observatoire',
            self::Services => 'Fiches services',
            self::Notices => 'Avis et informations',
            self::Documents => 'Documents',
            self::Tickets => 'Assistance',
            self::Notifications => 'Notifications',
            self::Payments => 'Paiements',
            self::Staff => 'Agents OIC',
            self::Api => 'Application mobile et API',
            self::Settings => 'Paramètres',
            self::Activity => 'Journal d’activité',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::Organizations, self::Cards => 'Chargeurs',
            self::Bsc, self::Dut, self::Freight, self::Convoys, self::Sysanev => 'Plateformes',
            self::Parking, self::Warehouse, self::Transit, self::Escort => 'Terrain',
            self::Seminars, self::Observatory => 'Accompagnement',
            self::Services, self::Notices, self::Documents => 'Contenus',
            self::Tickets, self::Notifications => 'Relation',
            self::Payments => 'Finances',
            self::Staff, self::Api, self::Settings, self::Activity => 'Administration',
        };
    }

    /** Nom d'icône de <x-admin.icon>. */
    public function icon(): string
    {
        return match ($this) {
            self::Organizations => 'building',
            self::Cards => 'card',
            self::Bsc => 'file',
            self::Dut => 'file-check',
            self::Freight => 'swap',
            self::Convoys => 'map-pin',
            self::Sysanev => 'calculator',
            self::Parking => 'parking',
            self::Warehouse => 'box',
            self::Transit => 'truck',
            self::Escort => 'shield',
            self::Seminars => 'academic',
            self::Observatory => 'chart',
            self::Services => 'grid',
            self::Notices => 'megaphone',
            self::Documents => 'folder',
            self::Tickets => 'chat',
            self::Notifications => 'bell',
            self::Payments => 'cash',
            self::Staff => 'users',
            self::Api => 'phone',
            self::Settings => 'cog',
            self::Activity => 'clock',
        };
    }

    /** @return list<StaffRole> rôles admis, en plus du super administrateur */
    public function roles(): array
    {
        return match ($this) {
            self::Organizations, self::Cards => [StaffRole::AccountOfficer],
            self::Bsc => [StaffRole::BscOfficer],
            self::Dut => [StaffRole::DutOfficer],
            self::Freight => [StaffRole::FreightManager],
            self::Convoys => [StaffRole::FleetSupervisor],
            self::Parking, self::Warehouse, self::Transit, self::Escort => [StaffRole::FieldOfficer],
            self::Seminars => [StaffRole::TrainingOfficer],
            self::Observatory, self::Services, self::Notices, self::Documents, self::Notifications => [StaffRole::Editor],
            self::Tickets => [StaffRole::Support],
            self::Payments => [StaffRole::Finance],
            self::Sysanev, self::Staff, self::Api, self::Settings, self::Activity => [],
        };
    }

    /** Modules ouverts par un rôle, pour aider à le choisir. */
    public static function summaryFor(StaffRole $role): string
    {
        return $role === StaffRole::SuperAdmin
            ? 'Tous les modules, y compris les comptes des agents'
            : collect(self::cases())->filter(fn (self $module) => in_array($role, $module->roles(), true))->map->label()->join(', ');
    }

    public function ability(): string
    {
        return 'admin.'.$this->value;
    }

    public function allows(User $user): bool
    {
        return $user->hasStaffRole(StaffRole::SuperAdmin, ...$this->roles());
    }

    /** Adresse du module, ou null tant qu'il n'est pas livré (« à venir »). */
    public function url(): ?string
    {
        $name = $this->ability().'.index';

        return Route::has($name) ? route($name) : null;
    }

    /** @return array<string, list<self>> groupe => modules permis à cet agent */
    public static function menuFor(User $user): array
    {
        return collect(self::cases())
            ->filter(fn (self $module) => $module->allows($user))
            ->groupBy(fn (self $module) => $module->group())
            ->map(fn ($modules) => $modules->values()->all())
            ->all();
    }
}
