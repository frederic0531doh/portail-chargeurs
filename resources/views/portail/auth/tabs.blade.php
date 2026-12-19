<x-portail.tabs :label="__('portail.auth.access')" :active="$tab" style="align-self: flex-start; background: #F5F8FC" :tabs="[
    'login' => ['label' => __('portail.actions.login'), 'href' => route('login')],
    'register' => ['label' => __('portail.actions.register'), 'href' => route('register')],
]" />
