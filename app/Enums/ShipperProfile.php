<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ShipperProfile: string
{
    use HasLabel;

    case Importer = 'importer';
    case Exporter = 'exporter';
    case Forwarder = 'forwarder';
    case Carrier = 'carrier';
    case ShippingAgent = 'shipping_agent';
    case Other = 'other';
}
