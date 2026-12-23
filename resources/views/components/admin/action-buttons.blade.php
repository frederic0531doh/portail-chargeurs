{{-- Boutons d'une liste de App\Support\Admin\RecordAction : seules les actions permises sont affichées. --}}
@props(['actions', 'size' => null])
@php
    $styles = ['primary' => 'btn-primary', 'success' => 'btn-success', 'warning' => 'btn-warning', 'error' => 'btn-error btn-outline', 'neutral' => 'btn-neutral btn-outline'];
    $sizes = ['sm' => 'btn-sm'];
@endphp
@foreach ($actions as $action)
    @continue(! $action->available)
    @php($class = 'btn h-auto min-h-(--size) py-2 '.($styles[$action->style] ?? 'btn-primary').' '.($sizes[$size] ?? ''))
    @if ($action->needsDialog())
        <button type="button" class="{{ $class }}" data-dialog-open="action-{{ $action->key }}" aria-haspopup="dialog">{{ $action->label }}</button>
        <x-admin.confirm-modal :id="'action-'.$action->key" :title="$action->label" :action="$action->url" :style="$action->style"
            :submit="$action->label" :reason="$action->needsReason" :reason-hint="$action->reasonHint" :reason-help="$action->reasonHelp"
            :warning="$action->warning" :fields="$action->fields" :key-name="$action->key" :dismiss="$action->dismiss" :reason-max="$action->reasonMax">
            @if ($action->confirm)
                <p>{{ $action->confirm }}</p>
            @endif
            @if ($action->form)
                @include($action->form, ['action' => $action, ...$action->formData])
            @endif
        </x-admin.confirm-modal>
    @else
        <form method="post" action="{{ $action->url }}" data-once>
            @csrf
            <button class="{{ $class }} w-full">{{ $action->label }}</button>
        </form>
    @endif
@endforeach
