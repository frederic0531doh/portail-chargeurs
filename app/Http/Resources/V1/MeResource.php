<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** @mixin User */
class MeResource extends UserResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $organization = $this->currentOrganization();
        $allows = fn (string $ability) => $organization !== null && Gate::forUser($this->resource)->allows($ability, $organization);
        $submit = $allows('submit');

        return [
            ...parent::toArray($request),
            'organization' => $organization ? new OrganizationResource($organization) : null,
            'role' => $this->organizationRole()?->value,
            'role_label' => $this->organizationRole()?->label(),
            // Droits calculés par OrganizationPolicy : l'application ne recode pas les règles.
            'can' => [
                'create_drafts' => $allows('draft'),
                'submit_bsc' => $submit,
                'issue_dut' => $submit,
                'publish_freight' => $submit,
                'submit_field_request' => $submit,
                'pay' => $submit,
                'propose_freight' => $allows('offerTransport'),
                'view_freight_contacts' => $allows('viewFreightContacts'),
                'manage_members' => $allows('manageMembers'),
            ],
        ];
    }
}
