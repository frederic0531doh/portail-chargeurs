<?php

namespace App\Actions\Bsc;

use App\Enums\BscStatus;
use App\Exceptions\ActionRefused;
use App\Models\BscRequest;
use App\Support\Files\PrivateFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Document PDF d'un BSC validé (modèle provisoire). Sans effet si le fichier existe déjà. */
class GenerateBscPdf
{
    public function handle(BscRequest $bsc): BscRequest
    {
        $bsc->refresh()->load('organization');

        if ($bsc->status !== BscStatus::Validated) {
            throw ActionRefused::because('bsc.not_validated');
        }

        if (PrivateFile::exists($bsc->pdf_path)) {
            return $bsc;
        }

        $path = "bsc/{$bsc->uuid}/document/{$bsc->reference}.pdf";
        Storage::disk('private')->put($path, Pdf::loadView('pdf.bsc', ['bsc' => $bsc])->setOption('isFontSubsettingEnabled', true)->output());
        $bsc->forceFill(['pdf_path' => $path])->save();
        $bsc->logActivity('bsc_request.pdf_generated');

        return $bsc;
    }
}
