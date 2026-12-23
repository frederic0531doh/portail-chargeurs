<?php

namespace App\Jobs\Seminar;

use App\Actions\Seminar\GenerateSeminarCertificate;
use App\Models\SeminarRegistration;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateSeminarCertificateJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public SeminarRegistration $registration, public bool $force = false) {}

    /** Mise en file : une panne de la file ou du PDF ne défait jamais la saisie de la présence. */
    public static function start(SeminarRegistration $registration, bool $force = false): void
    {
        rescue(fn () => app(Dispatcher::class)->dispatch((new self($registration->withoutRelations(), $force))->afterCommit()));
    }

    public function handle(GenerateSeminarCertificate $generate): void
    {
        $generate->handle($this->registration, $this->force);
    }

    public function failed(?Throwable $e): void
    {
        $this->registration->logActivity('seminar_registration.certificate_failed');
    }
}
