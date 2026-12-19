<?php

namespace App\Http\Controllers\Portail\App;

use Illuminate\Contracts\View\View;

class BscController extends DocumentController
{
    public function show(string $bsc): View
    {
        return $this->showDocument($bsc);
    }

    public function step(string $bsc, string $step): View
    {
        return view('portail.app.documents.bsc-step', [
            'document' => $this->findOrFail($bsc),
            'step' => (int) $step,
        ]);
    }

    protected function code(): string
    {
        return 'BSC';
    }
}
