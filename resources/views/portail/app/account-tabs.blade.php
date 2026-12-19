<x-portail.tabs :label="__('portail.app.account')" :active="$tab" :tabs="[
    'profile' => ['label' => __('portail.app.profile'), 'href' => route('app.profile')],
    'organization' => ['label' => __('portail.app.organization'), 'href' => route('app.organization')],
]" />
