{{-- Accordéon, un seul panneau ouvert. `items` : modèles Faq, ou [['question' => …, 'answer' => …]] ; `open` : indice ouvert, -1 pour aucun. --}}
@props(['items', 'open' => 0, 'id' => 'faq'])
<div {{ $attributes }} x-data="{ open: {{ (int) $open }} }">
    @foreach ($items as $index => $item)
        <div @class(['ep-acc', 'open' => $index === $open]) :class="{ open: open === {{ $index }} }">
            <button type="button" class="ep-acc-btn" id="{{ $id }}-{{ $index }}" aria-controls="{{ $id }}-{{ $index }}-texte" aria-expanded="{{ $index === $open ? 'true' : 'false' }}" :aria-expanded="open === {{ $index }} ? 'true' : 'false'" @click="open = open === {{ $index }} ? -1 : {{ $index }}">@if (is_object($item))<x-portail.translated :model="$item" field="question" />@else{{ $item['question'] }}@endif<span class="pm" aria-hidden="true"><x-portail.icon name="plus" size="16" stroke="2" /></span></button>
            <div id="{{ $id }}-{{ $index }}-texte" role="region" aria-labelledby="{{ $id }}-{{ $index }}" x-show="open === {{ $index }}" x-collapse @unless ($index === $open) x-cloak @endunless>
                @if (is_object($item))<x-portail.translated :model="$item" field="answer" tag="div" class="ep-acc-body" />@else<div class="ep-acc-body">{{ $item['answer'] }}</div>@endif
            </div>
        </div>
    @endforeach
</div>
