@extends('layouts.admin', ['title' => 'Agents OIC', 'breadcrumbs' => [['label' => 'Agents OIC']]])

@section('content')
    <x-admin.page-header eyebrow="Administration" title="Agents OIC" subtitle="Comptes, rôles et accès des agents.">
        @can('createStaff', \App\Models\User::class)
            <a class="btn btn-accent" href="{{ route('admin.staff.create') }}">Créer un agent</a>
        @endcan
    </x-admin.page-header>

    <x-admin.data-table id="agents" caption="Agents de l’OIC" :rows="$agents" :sort="$sort" search="Nom ou e-mail" empty="Aucun agent ne correspond à cette recherche."
        :columns="['name' => ['label' => 'Nom', 'sortable' => true], 'email' => ['label' => 'E-mail', 'sortable' => true], 'roles' => 'Rôles', 'account' => 'Compte', 'two_factor' => ['label' => 'Double authentification', 'class' => 'whitespace-normal'], 'last_login_at' => ['label' => 'Dernière connexion', 'sortable' => true, 'class' => 'whitespace-normal']]">
        <x-slot:filters>
            <x-admin.form-field name="role" type="select" label="Rôle" :value="$filters['role']" :options="\App\Enums\StaffRole::options()" placeholder="Tous" />
            <x-admin.form-field name="compte" type="select" label="Compte" :value="$filters['compte']" :options="\App\Support\Admin\AccountState::options()" placeholder="Tous" />
            <x-admin.form-field name="double" type="select" label="Double authentification" :value="$filters['double']" :options="\App\Support\Admin\TwoFactorState::options()" placeholder="Toutes" />
        </x-slot:filters>
        @foreach ($agents as $agent)
            <tr>
                <th scope="row"><a class="link link-primary" href="{{ route('admin.staff.show', $agent) }}">{{ $agent->name }}</a></th>
                <td>{{ $agent->email }}</td>
                <td>{{ $agent->staffRoles->map(fn ($assigned) => $assigned->role->label())->join(', ') ?: 'Aucun rôle' }}</td>
                <td>@include('admin.staff.account-badge')</td>
                <td><x-admin.status-badge :status="\App\Support\Admin\TwoFactorState::of($agent)" /></td>
                <td class="whitespace-nowrap">{{ \App\Support\DisplayDate::format($agent->last_login_at, 'DD/MM/YYYY HH:mm') ?? 'Jamais' }}</td>
            </tr>
        @endforeach
    </x-admin.data-table>
@endsection
