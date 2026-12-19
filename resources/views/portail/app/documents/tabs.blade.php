<x-portail.tabs :label="__('portail.app.documents')" :active="$doc" :tabs="[
    'bsc' => ['label' => __('portail.services.bsc'), 'href' => route('app.bsc.index')],
    'dut' => ['label' => __('portail.services.dut'), 'href' => route('app.dut.index')],
]" />
