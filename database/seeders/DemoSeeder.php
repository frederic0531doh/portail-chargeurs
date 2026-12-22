<?php

namespace Database\Seeders;

use App\Enums\BscDocumentKind;
use App\Enums\BscStatus;
use App\Enums\ConvoyStatus;
use App\Enums\DutStatus;
use App\Enums\FieldRequestStatus;
use App\Enums\FieldRequestType;
use App\Enums\FreightOfferStatus;
use App\Enums\NoticeKind;
use App\Enums\OrganizationRole;
use App\Enums\Packaging;
use App\Enums\ParkingSite;
use App\Enums\SeminarKind;
use App\Enums\ShipperCardStatus;
use App\Enums\ShipperProfile;
use App\Enums\TruckType;
use App\Enums\VerificationStatus;
use App\Models\BscRequest;
use App\Models\Convoy;
use App\Models\DutDocument;
use App\Models\FieldRequest;
use App\Models\FreightOffer;
use App\Models\Notice;
use App\Models\Organization;
use App\Models\Parking;
use App\Models\SeminarSession;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Reference;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Dossiers fictifs de la maquette, en environnement local (et dans les tests) seulement.
 *
 * Mot de passe du compte : PORTAIL_DEMO_PASSWORD. Sans cette variable, il est aléatoire et n'est jamais
 * affiché ; relancer le seeder après l'avoir renseignée le met à jour.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('DemoSeeder refusé : environnement local uniquement.');

            return;
        }

        Model::unguarded(fn () => $this->seed());
    }

    private function seed(): void
    {
        [$organization, $user] = $this->account();
        $owned = ['organization_id' => $organization->id, 'created_by' => $user->id];

        $this->bsc($owned);
        $this->convoysAndDuts($owned);
        $this->fieldRequests($owned);

        $this->record(FreightOffer::class, 'FRET-2026-00977', [
            ...$owned, 'published_at' => '2026-12-10 09:05:00', 'closing_at' => '2026-12-22 23:59:59',
            'origin' => 'San Pedro', 'destination' => 'Man',
            'goods_type' => 'Ciment en sacs', 'weight_t' => 28, 'truck_type' => TruckType::Flatbed,
            'pickup_date' => '2026-12-22', 'status' => FreightOfferStatus::Open, 'created_at' => '2026-12-10 09:00:00',
        ]);

        $organization->shipperCards()->firstOrCreate([], ['status' => ShipperCardStatus::Active]); // numéro et dates [à fournir]

        foreach ([
            [NoticeKind::Info, '[Annonce à publier par l’OIC — ex. nouvelle fonctionnalité du portail]'],
            [NoticeKind::Maintenance, '[Avis de maintenance d’une plateforme, à renseigner]'],
            [NoticeKind::Training, '[Prochaine session de séminaire, à renseigner]'],
        ] as [$kind, $title]) {
            Notice::query()->firstOrCreate(['title_fr' => $title], ['kind' => $kind, 'is_published' => true]);
        }

        foreach ([
            [SeminarKind::Seminar, '[Intitulé du séminaire — procédures d’importation]', 'Abidjan'],
            [SeminarKind::Workshop, '[Intitulé de l’atelier — documents de transport]', 'San Pedro'],
            [SeminarKind::Conference, '[Intitulé du colloque — logistique et compétitivité]', 'Bouaké'],
        ] as [$kind, $title, $city]) {
            SeminarSession::query()->firstOrCreate(['title_fr' => $title], ['kind' => $kind, 'city' => $city, 'is_published' => true]);
        }
    }

    /** @return array{Organization, User} */
    private function account(): array
    {
        $password = config('portail.demo.password');

        $user = User::query()->firstOrCreate(['email' => 'aminata.kone@societe-demo.example'], [
            'name' => 'Aminata Koné',
            'password' => $password ?: Str::random(40),
            'email_verified_at' => now(),
        ]);

        if ($password && ! Hash::check($password, $user->password)) {
            $user->update(['password' => $password]);
        }

        if (! $password) {
            $this->command?->warn('Compte de démonstration sans mot de passe connu : renseigner PORTAIL_DEMO_PASSWORD puis relancer DemoSeeder.');
        }

        $organization = Organization::query()->firstOrCreate(['ncc' => 'DEMO-NCC'], [
            'legal_name' => 'Société Démo SA',
            'profile' => ShipperProfile::Importer,
            'rccm' => 'DEMO-RCCM',
            'verification_status' => VerificationStatus::Verified,
            'verified_at' => now(),
        ]);

        $organization->members()->syncWithoutDetaching([$user->id => ['role' => OrganizationRole::Owner, 'accepted_at' => now()]]);

        return [$organization, $user];
    }

    /** @param  array<string, int>  $owned */
    private function bsc(array $owned): void
    {
        $antwerp = ['port_of_loading' => 'BEANR', 'port_of_discharge' => 'CIABJ'];

        $this->record(BscRequest::class, 'BSC-2026-04821', [...$owned, ...$antwerp,
            'status' => BscStatus::Draft, 'vessel_name' => '[Nom du navire]', 'bill_of_lading' => 'ANR-77120391',
            'eta' => '2027-01-08', 'packaging' => Packaging::Container40, 'containers_count' => 2,
            'container_numbers' => ['MSCU 482193-0', 'MSCU 482207-4'], 'created_at' => '2026-12-18 10:42:00']);

        $incomplete = $this->record(BscRequest::class, 'BSC-2026-04812', [...$owned, ...$antwerp,
            'status' => BscStatus::Incomplete, 'goods_description' => 'Conteneurs 2 × 40’',
            'packaging' => Packaging::Container40, 'containers_count' => 2,
            'submitted_at' => '2026-12-16 10:00:00', 'created_at' => '2026-12-16 09:12:00']);

        $incomplete->documents()->firstOrCreate(['kind' => BscDocumentKind::BillOfLading], [
            'path' => 'demo/connaissement.pdf', 'original_name' => 'connaissement-demo.pdf', // fichier fictif, absent du disque
        ]);

        $this->record(BscRequest::class, 'BSC-2026-04790', [...$owned,
            'status' => BscStatus::InReview, 'port_of_loading' => 'THBKK', 'port_of_discharge' => 'CISPY',
            'goods_description' => 'Vrac riz', 'packaging' => Packaging::Bulk,
            'submitted_at' => '2026-12-14 10:00:00', 'created_at' => '2026-12-14 09:00:00']);

        $this->record(BscRequest::class, 'BSC-2026-04655', [...$owned,
            'status' => BscStatus::Validated, 'port_of_loading' => 'CNSHA', 'port_of_discharge' => 'CIABJ',
            'submitted_at' => '2026-12-02 10:00:00', 'validated_at' => '2026-12-04 10:00:00', 'created_at' => '2026-12-02 09:00:00']);
    }

    /** @param  array<string, int>  $owned */
    private function convoysAndDuts(array $owned): void
    {
        $this->record(DutDocument::class, 'DUT-2026-11873', [...$owned,
            'status' => DutStatus::Issued, 'origin' => 'Abidjan', 'destination' => 'Ouagadougou',
            'qr_token' => Str::random(40), 'created_at' => '2026-12-13 09:00:00']);

        foreach ([
            ['CV-0412', 'Abidjan', 'Bouaké', ConvoyStatus::EnRoute, 5, 62, true, 'DUT-2026-11902', DutStatus::InTransit],
            ['CV-0415', 'San Pedro', 'Daloa', ConvoyStatus::Stopped, 4, 28, false, 'DUT-2026-11915', DutStatus::InTransit],
            ['CV-0398', 'Bouaké', 'Korhogo', ConvoyStatus::Arrived, 3, 100, true, 'DUT-2026-11866', DutStatus::Delivered],
        ] as [$reference, $from, $to, $status, $trucks, $progress, $escorted, $dutReference, $dutStatus]) {
            $convoy = $this->record(Convoy::class, $reference, [
                'organization_id' => $owned['organization_id'], 'origin' => $from, 'destination' => $to,
                'status' => $status, 'progress' => $progress, 'escorted' => $escorted,
            ]);

            $dut = $this->record(DutDocument::class, $dutReference, [...$owned,
                'status' => $dutStatus, 'origin' => $from, 'destination' => $to,
                'convoy_id' => $convoy->id, 'qr_token' => Str::random(40)]);

            for ($i = 1; $i <= $trucks; $i++) {
                $vehicle = Vehicle::query()->firstOrCreate(
                    ['plate' => "DEMO-{$reference}-{$i}"],
                    ['organization_id' => $owned['organization_id'], 'type' => TruckType::ContainerCarrier],
                );
                $convoy->vehicles()->syncWithoutDetaching([$vehicle->id => ['dut_document_id' => $dut->id]]);
            }
        }
    }

    /** @param  array<string, int>  $owned */
    private function fieldRequests(array $owned): void
    {
        $convoy = Convoy::query()->where('reference', 'CV-0412')->firstOrFail();
        $sanPedro = Parking::query()->where('site', ParkingSite::SanPedroPort)->value('id'); // ParkingSeeder, s'il a été lancé

        foreach ([
            ['ESC-2026-00341', FieldRequestType::Escort, FieldRequestStatus::Submitted, '2026-12-19 06:00:00', ['from' => 'Abidjan', 'to' => 'Bouaké', 'vehicles_count' => 5], $convoy->id],
            ['PARC-2026-02210', FieldRequestType::Parking, FieldRequestStatus::Confirmed, '2026-12-18 08:00:00', array_filter(['parking_id' => $sanPedro, 'trucks_count' => 4]), null],
            ['ERD-2026-00188', FieldRequestType::BondedWarehouse, FieldRequestStatus::InReview, '2027-01-08 08:00:00', ['goods' => 'Pièces détachées', 'duration' => 'three_months'], null],
            ['TRS-2026-00412', FieldRequestType::Transit, FieldRequestStatus::Draft, '2027-01-09 08:00:00', [], null],
        ] as [$reference, $type, $status, $date, $details, $convoyId]) {
            $request = $this->record(FieldRequest::class, $reference, [...$owned,
                'type' => $type, 'status' => $status, 'requested_for' => $date, 'details' => $details, 'convoy_id' => $convoyId]);

            if ($type === FieldRequestType::Escort) {
                $convoy->update(['escort_request_id' => $request->id]);
            }
        }
    }

    /**
     * UUID stable, repris des données d'exemple du portail web : 00000000-0000-4000-8000-{numéro}.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @param  array<string, mixed>  $attributes
     * @return TModel
     */
    private function record(string $class, string $reference, array $attributes): Model
    {
        $uuid = '00000000-0000-4000-8000-'.str_pad(Str::afterLast($reference, '-'), 12, '0', STR_PAD_LEFT);
        $record = $class::query()->firstOrCreate(['reference' => $reference], ['uuid' => $uuid, ...$attributes]);

        // Une nouvelle référence ne doit pas retomber sur un numéro de démonstration.
        Reference::reserve($reference);

        return $record;
    }
}
