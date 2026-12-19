{{-- Informations d'une étape (BscScreen::details). `todo` : signale ce qui manque avant l'envoi. --}}
<dl class="dc-dl">
    @foreach ($details as $row)
        <dt>{{ $row['label'] }}</dt>
        @if ($row['value'] !== null)
            <dd>{{ $row['value'] }}</dd>
        @elseif ($todo && $row['required'])
            <dd class="dc-todo">{{ __('portail.bsc.todo') }}</dd>
        @else
            <dd class="dc-none">{{ __('portail.bsc.empty_value') }}</dd>
        @endif
    @endforeach
</dl>
