<?php

use App\Actions\Freight\AcceptFreightProposal;
use App\Actions\Freight\CancelFreightOffer;
use App\Actions\Freight\CloseFreightCapacity;
use App\Actions\Freight\CloseFreightOffer;
use App\Actions\Freight\CreateFreightOffer;
use App\Actions\Freight\ModerateFreightCapacity;
use App\Actions\Freight\ModerateFreightOffer;
use App\Actions\Freight\PublishFreightCapacity;
use App\Actions\Freight\PublishFreightOffer;
use App\Actions\Freight\RejectFreightProposal;
use App\Actions\Freight\SubmitFreightProposal;
use App\Actions\Freight\UpdateFreightOffer;
use App\Actions\Freight\WithdrawFreightProposal;
use App\Enums\FreightCapacityStatus;
use App\Enums\FreightOfferStatus;
use App\Enums\FreightProposalStatus;
use App\Enums\OrganizationRole;
use App\Enums\StaffRole;
use App\Enums\VerificationStatus;
use App\Exceptions\ActionRefused;
use App\Exceptions\InvalidTransition;
use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\FreightCapacity;
use App\Models\FreightOffer;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\Freight\FreightUpdated;
use App\Services\Push\PushSender;
use App\Support\Freight\FreightAbilities;
use App\Support\Freight\FreightOfferFields;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->organization = Organization::factory()->verified()->create();
    $this->owner = User::factory()->inOrganization($this->organization)->create();
    $this->member = User::factory()->inOrganization($this->organization, OrganizationRole::Agent)->create();
    $this->officer = User::factory()->staff(StaffRole::FreightManager)->create();
    [$this->carrier, $this->carrierOwner] = carrierWithMember();
});

test('parcours complet : brouillon, publication, propositions, attribution, clôture', function () {
    $offer = app(CreateFreightOffer::class)->handle($this->organization, $this->member);
    expect($offer)->status->toBe(FreightOfferStatus::Draft)->created_by->toBe($this->member->id)->reference->toStartWith('FRET-')
        ->and(FreightOfferFields::missing($offer))->toBe(FreightOfferFields::REQUIRED);

    // Tel que saisi dans un formulaire web : champs réservés ignorés.
    app(UpdateFreightOffer::class)->handle($offer, $this->member, freightInput([
        'origin' => ' San Pedro ', 'weight_t' => '28,5', 'budget_xof' => '1 500 000', 'goods_description' => '',
        'status' => 'awarded', 'organization_id' => 999, 'awarded_proposal_id' => 1,
    ]));
    expect($offer->fresh())->origin->toBe('San Pedro')->weight_t->toBe('28.50')->budget_xof->toBe(1500000)->goods_description->toBeNull()
        ->status->toBe(FreightOfferStatus::Draft)->organization_id->toBe($this->organization->id)->awarded_proposal_id->toBeNull();

    app(PublishFreightOffer::class)->handle($offer, $this->owner);
    $pickup = $offer->fresh()->pickup_date->format('Y-m-d');
    expect($offer->fresh())->status->toBe(FreightOfferStatus::Open)->published_at->not->toBeNull()
        ->and($offer->fresh()->closing_at->toIso8601String())->toBe(FreightOfferFields::defaultClosing($offer->pickup_date)->toIso8601String())
        ->and($offer->fresh()->closing_at->setTimezone('Africa/Abidjan')->format('Y-m-d H:i:s'))->toBe($pickup.' 23:59:59')
        ->and(FreightOffer::query()->marketplace()->pluck('id')->all())->toBe([$offer->id]);

    [$other, $otherOwner] = carrierWithMember();
    $first = app(SubmitFreightProposal::class)->handle($offer, $this->carrier, $this->carrierOwner, ['price_xof' => 450000, 'trucks_count' => 2, 'message' => '  Disponible demain  ']);
    $second = app(SubmitFreightProposal::class)->handle($offer, $other, $otherOwner, ['price_xof' => 400000]);
    expect($first)->status->toBe(FreightProposalStatus::Pending)->message->toBe('Disponible demain')->created_by->toBe($this->carrierOwner->id)
        ->and($second->trucks_count)->toBe(1);

    app(AcceptFreightProposal::class)->handle($first, $this->owner);
    expect($offer->fresh())->status->toBe(FreightOfferStatus::Awarded)->awarded_proposal_id->toBe($first->id)
        ->and($first->fresh()->status)->toBe(FreightProposalStatus::Accepted)->and($second->fresh()->status)->toBe(FreightProposalStatus::Rejected)
        ->and($second->statusHistories()->sole()->only(['from', 'to', 'user_id']))->toBe(['from' => 'pending', 'to' => 'rejected', 'user_id' => $this->owner->id]);

    app(CloseFreightOffer::class)->handle($offer, $this->owner);
    expect($offer->fresh()->status)->toBe(FreightOfferStatus::Closed)
        ->and($offer->statusHistories()->pluck('to')->all())->toBe(['closed', 'awarded', 'open'])
        ->and(ActivityLog::query()->where('subject_type', 'freight_offer')->pluck('action')->all())
        ->toBe(['freight_offer.created', 'freight_offer.updated', 'freight_offer.open', 'freight_offer.awarded', 'freight_offer.closed'])
        ->and(ActivityLog::query()->where('action', 'freight_proposal.created')->first()->changes)->toBe(['offer' => $offer->reference])
        ->and(ActivityLog::query()->where('action', 'freight_offer.updated')->first()->channel->value)->toBe('system');
});

test('publication : champs exigés, dates contrôlées, une seule fois', function () {
    $offer = app(CreateFreightOffer::class)->handle($this->organization, $this->owner, ['origin' => 'Abidjan']);
    $errors = fn (FreightOffer $offer) => rescue(fn () => app(PublishFreightOffer::class)->handle($offer, $this->owner), fn (ValidationException $e) => array_keys($e->errors()), false);

    expect($errors($offer))->toBe(['destination', 'goods_type', 'weight_t', 'truck_type', 'pickup_date']);

    app(UpdateFreightOffer::class)->handle($offer, $this->owner, freightInput(['pickup_date' => now()->subDay()->toDateString()]));
    expect($errors($offer))->toBe(['pickup_date']);

    $pickup = now(config('portail.timezone'))->addDays(3);
    app(UpdateFreightOffer::class)->handle($offer, $this->owner, ['pickup_date' => $pickup->toDateString(), 'closing_at' => $pickup->copy()->addDay()->format('Y-m-d').'T08:00']);
    expect($errors($offer))->toBe(['closing_at']);

    app(UpdateFreightOffer::class)->handle($offer, $this->owner, ['closing_at' => $pickup->format('Y-m-d').'T08:00']);
    app(PublishFreightOffer::class)->handle($offer, $this->owner);
    expect($offer->fresh()->closing_at->toIso8601String())->toBe($pickup->copy()->setTime(8, 0)->utc()->toIso8601String());

    expect(fn () => app(PublishFreightOffer::class)->handle($offer, $this->owner))->toThrow(InvalidTransition::class)
        ->and(fn () => app(UpdateFreightOffer::class)->handle($offer, $this->owner, ['origin' => 'Man']))->toThrow(ActionRefused::class);
    expect(fn () => app(UpdateFreightOffer::class)->handle($offer, $this->owner, ['weight_t' => -1]))->toThrow(ActionRefused::class);
});

test('droits du chargeur : brouillon pour tous, publication et annulation d’une offre ouverte réservées', function () {
    $draft = freightOfferAt(FreightOfferStatus::Draft, $this->organization);
    expect(fn () => app(PublishFreightOffer::class)->handle($draft, $this->member))->toThrow(AuthorizationException::class);
    app(CancelFreightOffer::class)->handle($draft, $this->member);
    expect($draft->fresh()->status)->toBe(FreightOfferStatus::Cancelled);

    $open = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    expect(fn () => app(CancelFreightOffer::class)->handle($open, $this->member))->toThrow(AuthorizationException::class);

    $this->organization->forceFill(['verification_status' => VerificationStatus::Pending])->save();
    $pending = freightOfferAt(FreightOfferStatus::Draft, $this->organization);
    expect(fn () => app(PublishFreightOffer::class)->handle($pending, $this->owner->fresh()))->toThrow(AuthorizationException::class);

    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    expect(fn () => app(CreateFreightOffer::class)->handle($this->organization->fresh(), $this->owner->fresh()))->toThrow(AuthorizationException::class);

    $stranger = User::factory()->inOrganization()->create();
    expect(Gate::forUser($stranger)->inspect('cancel', $open)->status())->toBe(404);
});

test('propositions : transporteur vérifié seulement, ni sa propre offre, ni offre close, ni doublon', function () {
    $offer = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $submit = fn (Organization $carrier, User $user) => app(SubmitFreightProposal::class)->handle($offer, $carrier, $user, ['price_xof' => 100000]);
    $code = fn (Closure $call) => rescue($call, fn (ActionRefused $e) => $e->errorCode, false);

    // Un importateur, un simple agent ou un transporteur non vérifié ne proposent pas.
    expect(fn () => $submit($this->organization, $this->owner))->toThrow(AuthorizationException::class);
    [$agentCarrier, $agentUser] = carrierWithMember(OrganizationRole::Agent);
    expect(fn () => $submit($agentCarrier, $agentUser))->toThrow(AuthorizationException::class);
    $unverified = Organization::factory()->carrier()->create();
    expect(fn () => $submit($unverified, User::factory()->inOrganization($unverified)->create()))->toThrow(AuthorizationException::class);

    // Sa propre offre : la structure est aussi transporteur.
    $this->organization->forceFill(['profile' => 'carrier'])->save();
    expect($code(fn () => $submit($this->organization->fresh(), $this->owner->fresh())))->toBe('freight.own_offer');

    $proposal = $submit($this->carrier, $this->carrierOwner);
    expect($code(fn () => $submit($this->carrier, $this->carrierOwner)))->toBe('freight.proposal_exists');

    app(WithdrawFreightProposal::class)->handle($proposal, $this->carrierOwner);
    expect($proposal->fresh()->status)->toBe(FreightProposalStatus::Withdrawn)
        ->and(fn () => app(WithdrawFreightProposal::class)->handle($proposal, $this->carrierOwner))->toThrow(InvalidTransition::class);
    $again = $submit($this->carrier, $this->carrierOwner);

    $this->travel(3)->days(); // clôture passée, avant le passage de la tâche planifiée
    expect($code(fn () => $submit(...carrierWithMember())))->toBe('freight.offer_closed')
        ->and($code(fn () => app(AcceptFreightProposal::class)->handle($again, $this->owner)))->toBe('freight.offer_closed')
        ->and(FreightAbilities::proposal($this->owner, $again->fresh()->load('offer.organization', 'organization'))['can_accept'])->toBeFalse();

    config(['portail.freight.carrier_profiles' => ['carrier', 'forwarder']]);
    $forwarder = Organization::factory()->verified()->create(['profile' => 'forwarder']);
    expect(Gate::forUser(User::factory()->inOrganization($forwarder)->create())->allows('offerTransport', $forwarder))->toBeTrue();
});

test('décisions : refus, acceptation, droits des deux parties', function () {
    $offer = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $proposal = proposalOn($offer, $this->carrier);

    expect(fn () => app(AcceptFreightProposal::class)->handle($proposal, $this->carrierOwner))->toThrow(AuthorizationException::class)
        ->and(fn () => app(AcceptFreightProposal::class)->handle($proposal, $this->member))->toThrow(AuthorizationException::class)
        ->and(fn () => app(WithdrawFreightProposal::class)->handle($proposal, $this->owner))->toThrow(AuthorizationException::class)
        ->and(Gate::forUser($this->carrierOwner)->inspect('accept', $proposal))->denied()->toBeTrue()->status()->toBeNull()
        ->and(Gate::forUser(User::factory()->inOrganization()->create())->inspect('accept', $proposal)->status())->toBe(404);

    app(RejectFreightProposal::class)->handle($proposal, $this->owner);
    expect($proposal->fresh()->status)->toBe(FreightProposalStatus::Rejected)->and($offer->fresh()->status)->toBe(FreightOfferStatus::Open)
        ->and(fn () => app(AcceptFreightProposal::class)->handle($proposal, $this->owner))->toThrow(InvalidTransition::class);

    $accepted = proposalOn($offer, $this->carrier);
    app(AcceptFreightProposal::class)->handle($accepted, $this->owner);
    $late = proposalOn($offer, carrierWithMember()[0]); // créée directement, comme une course perdue
    expect(fn () => app(AcceptFreightProposal::class)->handle($late, $this->owner))->toThrow(ActionRefused::class)
        ->and(fn () => app(CancelFreightOffer::class)->handle($offer, $this->owner))->toThrow(InvalidTransition::class);
});

test('annulation, retrait par l’OIC et expiration refusent les propositions en attente', function () {
    $cancelled = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $p1 = proposalOn($cancelled, $this->carrier);
    app(CancelFreightOffer::class)->handle($cancelled, $this->owner);
    expect($cancelled->fresh()->status)->toBe(FreightOfferStatus::Cancelled)->and($p1->fresh()->status)->toBe(FreightProposalStatus::Rejected);

    $moderated = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $p2 = proposalOn($moderated, $this->carrier);
    expect(fn () => app(ModerateFreightOffer::class)->handle($moderated, $this->owner, 'Motif'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ModerateFreightOffer::class)->handle($moderated, $this->officer, '   '))->toThrow(ValidationException::class);
    app(ModerateFreightOffer::class)->handle($moderated, $this->officer, 'Annonce trompeuse');
    expect($moderated->fresh())->status->toBe(FreightOfferStatus::Cancelled)->cancellation_reason->toBe('Annonce trompeuse')
        ->and($moderated->statusHistories()->first()->comment)->toBe('Annonce trompeuse')->and($p2->fresh()->status)->toBe(FreightProposalStatus::Rejected)
        ->and(fn () => app(ModerateFreightOffer::class)->handle(freightOfferAt(FreightOfferStatus::Draft, $this->organization), $this->officer, 'Motif'))->toThrow(InvalidTransition::class);

    $expiring = freightOfferAt(FreightOfferStatus::Open, $this->organization, ['closing_at' => now()->addHour()]);
    $later = freightOfferAt(FreightOfferStatus::Open, $this->organization, ['closing_at' => now()->addDays(5)]);
    $p3 = proposalOn($expiring, $this->carrier);
    $past = FreightCapacity::factory()->create(['available_from' => now()->addDay(), 'available_to' => now()->addDays(2)]);
    $noEnd = FreightCapacity::factory()->create(['available_from' => now()->addDay()]);
    $future = FreightCapacity::factory()->create(['available_from' => now()->addDay(), 'available_to' => now()->addDays(10)]);

    $this->artisan('portail:expire-freight')->assertSuccessful();
    expect($expiring->fresh()->status)->toBe(FreightOfferStatus::Open);

    $this->travel(3)->days();
    $this->artisan('portail:expire-freight')->expectsOutputToContain('Offres expirées : 1')->assertSuccessful();
    expect($expiring->fresh()->status)->toBe(FreightOfferStatus::Expired)->and($later->fresh()->status)->toBe(FreightOfferStatus::Open)
        ->and($p3->fresh()->status)->toBe(FreightProposalStatus::Rejected)->and($p3->statusHistories()->first()->user_id)->toBeNull()
        ->and($past->fresh()->status)->toBe(FreightCapacityStatus::Expired)->and($noEnd->fresh()->status)->toBe(FreightCapacityStatus::Expired)
        ->and($future->fresh()->status)->toBe(FreightCapacityStatus::Open);

    $this->artisan('portail:expire-freight')->expectsOutputToContain('Offres expirées : 0 ; annonces de camions expirées : 0')->assertSuccessful();
});

test('camions disponibles : publication, place de marché, fin et retrait par l’OIC', function () {
    $today = now(config('portail.timezone'))->toDateString();
    expect(fn () => app(PublishFreightCapacity::class)->handle($this->organization, $this->owner, ['origin' => 'Bouaké', 'truck_type' => 'flatbed', 'capacity_t' => 30, 'available_from' => $today]))
        ->toThrow(AuthorizationException::class);

    $errors = rescue(fn () => app(PublishFreightCapacity::class)->handle($this->carrier, $this->carrierOwner, ['origin' => '', 'truck_type' => 'avion', 'capacity_t' => 0, 'available_from' => now()->subDay()->toDateString(), 'available_to' => now()->subDays(2)->toDateString()]),
        fn (ValidationException $e) => array_keys($e->errors()), false);
    expect($errors)->toBe(['origin', 'truck_type', 'capacity_t', 'available_from', 'available_to']);

    $capacity = app(PublishFreightCapacity::class)->handle($this->carrier, $this->carrierOwner, ['origin' => ' Bouaké ', 'destination' => '', 'truck_type' => 'container_carrier', 'capacity_t' => '40,5', 'trucks_count' => 3, 'available_from' => $today]);
    expect($capacity->fresh())->status->toBe(FreightCapacityStatus::Open)->origin->toBe('Bouaké')->destination->toBeNull()->capacity_t->toBe('40.50')->trucks_count->toBe(3)
        ->and(FreightCapacity::query()->available()->pluck('id')->all())->toBe([$capacity->id]);

    $this->carrier->forceFill(['verification_status' => VerificationStatus::Pending])->save();
    expect(FreightCapacity::query()->available()->count())->toBe(0);
    $this->carrier->forceFill(['verification_status' => VerificationStatus::Verified])->save();

    expect(fn () => app(ModerateFreightCapacity::class)->handle($capacity, $this->carrierOwner, 'Motif'))->toThrow(AuthorizationException::class);
    app(CloseFreightCapacity::class)->handle($capacity, $this->carrierOwner);
    expect($capacity->fresh()->status)->toBe(FreightCapacityStatus::Taken)
        ->and(fn () => app(ModerateFreightCapacity::class)->handle($capacity, $this->officer, 'Motif'))->toThrow(InvalidTransition::class);

    $other = FreightCapacity::factory()->for($this->carrier)->create();
    app(ModerateFreightCapacity::class)->handle($other, $this->officer, 'Doublon');
    expect($other->fresh())->status->toBe(FreightCapacityStatus::Cancelled)->cancellation_reason->toBe('Doublon')
        ->and($other->status->label())->toBe('Retiré');
});

test('lecture d’une offre : place de marché, parties, agents ; sinon 404', function () {
    $draft = freightOfferAt(FreightOfferStatus::Draft, $this->organization);
    $open = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    $awarded = freightOfferAt(FreightOfferStatus::Awarded, $this->organization);
    proposalOn($awarded, $this->carrier, ['status' => FreightProposalStatus::Rejected]);
    $stranger = User::factory()->inOrganization()->create();
    $status = fn (User $user, FreightOffer $offer) => Gate::forUser($user)->inspect('view', $offer)->status() ?? 200;

    expect($status($stranger, $draft))->toBe(404)->and($status($stranger, $open))->toBe(200)->and($status($stranger, $awarded))->toBe(404)
        ->and($status($this->carrierOwner, $awarded))->toBe(200)->and($status($this->member, $draft))->toBe(200)
        ->and($status($this->officer, $draft))->toBe(200)->and($status(User::factory()->staff(StaffRole::DutOfficer)->create(), $open))->toBe(404)
        ->and($status(User::factory()->create(), $open))->toBe(404); // aucune structure

    $this->organization->forceFill(['verification_status' => VerificationStatus::Suspended])->save();
    expect($status($stranger, $open->fresh()))->toBe(404)->and(FreightOffer::query()->marketplace()->count())->toBe(0);
});

test('notifications : proposition reçue, acceptée, refusée, offre expirée ou retirée, camions retirés', function () {
    $english = User::factory()->inOrganization($this->organization, OrganizationRole::Manager)->create(['locale' => 'en']);
    $disabled = User::factory()->inOrganization($this->organization)->create(['is_active' => false]);
    Device::factory()->for($this->carrierOwner)->create(['push_token' => 'jeton']);
    [$other, $otherOwner] = carrierWithMember();
    $titles = fn (User $user) => $user->notifications()->get()->pluck('data.title')->sort()->values()->all(); // identifiants UUID : pas d'ordre
    $data = fn (User $user, string $event) => $user->notifications()->get()->firstWhere('data.event', $event)?->data;
    $offer = freightOfferAt(FreightOfferStatus::Open, $this->organization);

    $first = app(SubmitFreightProposal::class)->handle($offer, $this->carrier, $this->carrierOwner, ['price_xof' => 1000]);
    $second = app(SubmitFreightProposal::class)->handle($offer, $other, $otherOwner, ['price_xof' => 900]);
    expect($titles($this->owner))->toBe(['Nouvelle proposition', 'Nouvelle proposition'])->and($titles($this->member))->toHaveCount(2)
        ->and($titles($english))->toBe(['New proposal', 'New proposal'])->and($titles($disabled))->toBe([])->and($titles($this->carrierOwner))->toBe([])
        ->and($data($this->owner, 'proposal_received'))->toMatchArray(['type' => 'freight', 'uuid' => $offer->uuid, 'event' => 'proposal_received', 'reference' => $offer->reference]);

    app(AcceptFreightProposal::class)->handle($first, $this->owner);
    expect($titles($this->carrierOwner))->toBe(['Proposition acceptée'])->and($titles($otherOwner))->toBe(['Proposition non retenue'])
        ->and(collect(app(PushSender::class)->sent)->pluck('message.data')->all())->toContain(['type' => 'freight', 'uuid' => $offer->uuid, 'event' => 'proposal_accepted'])
        ->and($titles($this->owner))->toHaveCount(2);

    // Ce que la structure fait elle-même ne lui est pas notifié.
    $withdrawn = freightOfferAt(FreightOfferStatus::Open, $this->organization);
    app(WithdrawFreightProposal::class)->handle(proposalOn($withdrawn, $this->carrier), $this->carrierOwner);
    app(CancelFreightOffer::class)->handle(freightOfferAt(FreightOfferStatus::Open, $this->organization), $this->owner);
    expect($titles($this->owner))->toHaveCount(2)->and($titles($this->carrierOwner))->toHaveCount(1);

    app(ModerateFreightOffer::class)->handle($withdrawn, $this->officer, 'Annonce trompeuse');
    expect($titles($this->owner))->toHaveCount(3)->toContain('Offre retirée')->and($data($this->owner, 'offer_moderated')['reason'])->toBe('Annonce trompeuse');

    freightOfferAt(FreightOfferStatus::Open, $this->organization, ['closing_at' => now()->subMinute()]);
    $this->artisan('portail:expire-freight');
    expect($titles($this->owner))->toHaveCount(4)->toContain('Offre expirée');

    $capacity = FreightCapacity::factory()->for($this->carrier)->create(['origin' => 'Bouaké', 'destination' => 'Abidjan']);
    app(ModerateFreightCapacity::class)->handle($capacity, $this->officer, 'Doublon');
    expect($data($this->carrierOwner, 'capacity_moderated'))->toMatchArray(['event' => 'capacity_moderated', 'uuid' => $capacity->uuid, 'reference' => null])
        ->and($titles($this->carrierOwner))->toBe(['Annonce retirée', 'Proposition acceptée']);

    app()->setLocale('en');
    $mail = (new FreightUpdated('capacity_moderated', $capacity->uuid, 'Bouaké → [Abidjan]', 'Doublon'))->toMail($english)->render()->toHtml();
    expect($mail)->toContain('/en/espace/fret')->toContain('Bouaké → (Abidjan)')->toContain('Doublon');
});
