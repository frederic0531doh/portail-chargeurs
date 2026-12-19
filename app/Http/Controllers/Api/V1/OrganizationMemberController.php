<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organization\ChangeMemberRole;
use App\Actions\Organization\RemoveMember;
use App\Enums\OrganizationRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ChangeRoleRequest;
use App\Http\Resources\V1\OrganizationMemberResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Membres de la structure active, gérés par un titulaire. Le membre est toujours cherché dans cette structure. */
class OrganizationMemberController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $organization = $request->user()->currentOrganization();
        Gate::authorize('manageMembers', $organization);

        return OrganizationMemberResource::collection($organization->members()->orderByPivot('id')->get());
    }

    /** Change le rôle d'un membre. */
    public function update(ChangeRoleRequest $request, string $member, ChangeMemberRole $change): Response
    {
        $change->handle($request->user()->currentOrganization(), $request->user(), $this->member($request, $member), $request->enum('role', OrganizationRole::class));

        return response()->noContent();
    }

    /** Retire un membre, qui perd aussitôt l'accès à la structure. */
    public function destroy(Request $request, string $member, RemoveMember $remove): Response
    {
        Gate::authorize('manageMembers', $request->user()->currentOrganization());
        $remove->handle($request->user()->currentOrganization(), $request->user(), $this->member($request, $member));

        return response()->noContent();
    }

    private function member(Request $request, string $uuid): User
    {
        return $request->user()->currentOrganization()->members()->where('uuid', $uuid)->firstOrFail();
    }
}
