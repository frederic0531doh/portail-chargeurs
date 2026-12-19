<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum OrganizationDocumentKind: string
{
    use HasLabel;

    case Ncc = 'ncc';
    case Rccm = 'rccm';
    case IdRepresentative = 'id_representative';
    case Other = 'other';
}
