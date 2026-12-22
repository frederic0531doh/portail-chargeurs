{{--
    Nouvel ordre d'une liste (fiches, questions), envoyé complet : `uuids[]` dans l'ordre affiché.
    Paramètres : `action`, `items` (list<array{uuid, label, detail?}>), `title`, `help`, `submit`, `id`.
--}}
@php($orderError = $errors->first('uuids') ?: $errors->first('uuids.*'))
<details id="{{ $id }}" class="collapse collapse-arrow rounded-box border border-base-300 bg-base-100" @if ($orderError) open @endif>
    <summary class="collapse-title font-semibold">{{ $title }}</summary>
    <div class="collapse-content">
        <form method="post" action="{{ $action }}" class="flex flex-col gap-3" x-data="rowList(@js($items))" data-once>
            @csrf
            @method('put')
            <p class="text-sm text-base-content/70">{{ $help }}</p>
            @if ($orderError)
                <div class="alert alert-error" role="alert"><span class="font-medium">{{ $orderError }}</span></div>
            @endif
            <ol class="divide-y divide-base-300" aria-label="{{ $title }}">
                <template x-for="(row, index) in rows" :key="row.key">
                    <li class="flex items-center gap-3 py-2" :data-row-key="row.key">
                        <input type="hidden" name="uuids[]" :value="row.uuid">
                        <span class="badge badge-primary badge-outline tabular-nums" x-text="index + 1"></span>
                        <span class="min-w-0 flex-1 break-words">
                            <span class="font-semibold" x-text="row.label"></span>
                            <span class="block text-sm text-base-content/70" x-show="row.detail" x-text="row.detail"></span>
                        </span>
                        <span class="join">
                            <button type="button" class="btn btn-square join-item" data-move="up" x-bind:disabled="index === 0" x-on:click="move(index, -1)" x-bind:aria-label="'Monter « ' + row.label + ' »'"><x-admin.icon name="sort-asc" /></button>
                            <button type="button" class="btn btn-square join-item" data-move="down" x-bind:disabled="index === rows.length - 1" x-on:click="move(index, 1)" x-bind:aria-label="'Descendre « ' + row.label + ' »'"><x-admin.icon name="sort-desc" /></button>
                        </span>
                    </li>
                </template>
            </ol>
            <p class="sr-only" aria-live="polite" x-text="announcement"></p>
            <div><button class="btn btn-accent font-bold">{{ $submit }}</button></div>
        </form>
    </div>
</details>
