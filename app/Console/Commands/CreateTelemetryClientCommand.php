<?php

namespace App\Console\Commands;

use App\Actions\Convoy\CreateTelemetryClient;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Client de télématique, en attendant l'écran de l'administration. Le jeton n'est affiché qu'une fois. */
class CreateTelemetryClientCommand extends Command
{
    protected $signature = 'portail:telemetry-client {name : nom du prestataire ou du boîtier, pour le reconnaître}';

    protected $description = 'Crée un client de télématique autorisé à envoyer des positions GPS (POST /api/v1/telemetry/positions).';

    public function handle(CreateTelemetryClient $create): int
    {
        try {
            [$client, $token] = $create->handle((string) $this->argument('name'), null);
        } catch (ValidationException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Client « {$client->name} » créé.");
        $this->line('Jeton, à transmettre au prestataire par un canal sûr ; il ne sera plus affiché :');
        $this->line($token);

        return self::SUCCESS;
    }
}
