<?php

namespace App\Http\Controllers\Portail\App;

use Illuminate\Contracts\View\View;

class DutController extends DocumentController
{
    public function show(string $dut): View
    {
        return $this->showDocument($dut);
    }

    protected function code(): string
    {
        return 'DUT';
    }
}
