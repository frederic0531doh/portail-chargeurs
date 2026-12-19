<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum BscDocumentKind: string
{
    use HasLabel;

    case BillOfLading = 'bill_of_lading';
    case CommercialInvoice = 'commercial_invoice';
    case Other = 'other';
}
