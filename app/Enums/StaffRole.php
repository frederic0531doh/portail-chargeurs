<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

/** Rôles cumulables des agents OIC (docs/portail/domaine.md §1). */
enum StaffRole: string
{
    use HasLabel;

    case SuperAdmin = 'super_admin';
    case AccountOfficer = 'account_officer';
    case BscOfficer = 'bsc_officer';
    case DutOfficer = 'dut_officer';
    case FreightManager = 'freight_manager';
    case FleetSupervisor = 'fleet_supervisor';
    case FieldOfficer = 'field_officer';
    case TrainingOfficer = 'training_officer';
    case Editor = 'editor';
    case Support = 'support';
    case Finance = 'finance';
}
