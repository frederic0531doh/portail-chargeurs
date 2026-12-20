<?php

namespace App\Actions\Dut;

use App\Models\DutDocument;
use App\Support\Files\PrivateFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** Document PDF d'un DUT émis (modèle provisoire). Sans effet si le fichier existe, ou si le DUT a été annulé entre-temps. */
class GenerateDutPdf
{
    public function handle(DutDocument $dut): DutDocument
    {
        $dut->refresh();

        if (! $dut->hasPdf() || PrivateFile::exists($dut->pdf_path)) {
            return $dut;
        }

        $path = "dut/{$dut->uuid}/document/{$dut->reference}.pdf";
        $pdf = Pdf::loadView('pdf.dut', ['dut' => $dut->load(['organization', 'bscRequest'])])->setOption('isFontSubsettingEnabled', true);
        Storage::disk('private')->put($path, $pdf->output());
        $dut->forceFill(['pdf_path' => $path])->save();
        $dut->logActivity('dut_document.pdf_generated');

        return $dut;
    }
}
