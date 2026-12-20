<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organization\SwitchOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SwitchOrganizationRequest;
use App\Http\Resources\V1\MeResource;
use App\Http\Resources\V1\OrganizationMembershipResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Structures de la personne connectée et choix de la structure active. */
class MyOrganizationController extends Controller
{
    /** Structures dont la personne est membre, dans l'ordre d'arrivée. */
    public function index(Request $request): AnonymousResourceCollection
    {
        return OrganizationMembershipResource::collection($request->user()->organizations);
    }

    /** Change la structure active du compte, sur le portail comme dans l'application. */
    public function update(SwitchOrganizationRequest $request, SwitchOrganization $switch): MeResource
    {
        $organization = $request->user()->organizations()->where('organizations.uuid', strtolower($request->validated('organization_uuid')))->firstOrFail();

        return new MeResource($switch->handle($request->user(), $organization));
    }
}
