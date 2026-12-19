<span @class(['badge badge-soft text-base-content whitespace-nowrap', $agent->is_active ? 'badge-success' : 'badge-neutral'])>
    <span @class(['status', $agent->is_active ? 'status-success' : 'status-neutral']) aria-hidden="true"></span>{{ $agent->is_active ? 'Actif' : 'Désactivé' }}
</span>
