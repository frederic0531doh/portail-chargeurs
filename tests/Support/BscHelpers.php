<?php

use App\Enums\BscDocumentKind;
use App\Enums\BscStatus;
use App\Enums\Packaging;
use App\Enums\ReviewStatus;
use App\Models\BscRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\Payment\FakePaymentGateway;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Fonctions communes aux tests du module BSC et des paiements (chargées par tests/Pest.php). */
const PDF_BYTES = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";

/** Vrai fichier envoyé : contrairement à UploadedFile::fake(), son type est lu dans son contenu. */
function uploadOf(string $name, ?string $bytes = PDF_BYTES, string $announced = 'application/pdf'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'bsc');
    file_put_contents($path, $bytes);

    return new UploadedFile($path, $name, $announced, null, true);
}

function pngBytes(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
}

/** Appareil mobile connecté. */
function asShipper(User $user): void
{
    app('auth')->forgetGuards();
    test()->withToken($user->createToken('Test', ['shipper'], now()->addDay())->plainTextToken)->withHeader('Accept-Language', 'fr');
}

/** @return array<string, mixed> saisie complète des étapes 1 et 2 */
function bscInput(array $data = []): array
{
    return [
        'vessel_name' => 'Navire de test', 'bill_of_lading' => 'TEST-001', 'port_of_loading' => 'BEANR', 'port_of_discharge' => 'CIABJ',
        'eta' => '2027-01-08', 'goods_description' => 'Pièces détachées', 'hs_code' => '8708.99', 'packaging' => 'container_40',
        'containers_count' => 2, 'container_numbers' => ['MSCU 482193-0', 'MSCU 482207-4'],
        'gross_weight_kg' => 38400, 'fob_value' => 96500, 'currency' => 'EUR', ...$data,
    ];
}

/** BSC complet, avec ses deux pièces exigées, au statut voulu. */
function bscAt(BscStatus $status, Organization $organization, array $data = [], ReviewStatus $documents = ReviewStatus::Accepted): BscRequest
{
    $bsc = BscRequest::factory()->for($organization)->create();
    $bsc->forceFill([...bscInput(), 'packaging' => Packaging::Container40, 'status' => $status, ...$data])->save();

    foreach ([BscDocumentKind::BillOfLading, BscDocumentKind::CommercialInvoice] as $kind) {
        $path = "bsc/{$bsc->uuid}/".Str::uuid().'.pdf';
        Storage::disk('private')->put($path, PDF_BYTES);
        $bsc->documents()->create(['kind' => $kind, 'path' => $path, 'original_name' => $kind->value.'.pdf'])
            ->forceFill(['status' => $documents, 'mime_type' => 'application/pdf', 'size' => strlen(PDF_BYTES)])->save();
    }

    return $bsc->fresh();
}

/** Webhook du prestataire factice, signé comme il le ferait. */
function paymentWebhook(array $data, ?string $signature = null, string $provider = 'fake')
{
    $content = json_encode($data);

    return test()->flushHeaders()->call('POST', "/api/v1/webhooks/payments/{$provider}", server: [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'fr',
        'HTTP_'.strtoupper(str_replace('-', '_', FakePaymentGateway::SIGNATURE_HEADER)) => $signature ?? FakePaymentGateway::sign($content),
    ], content: $content);
}
