{{--
    Fil d'un ticket vu par le demandeur (chargeur ou invité) : TicketScreen::thread(), messages visibles seulement.
    `thread` : liste [author, staff, mine, body, date, attachment].
--}}
@php
    use App\Http\Controllers\Portail\Support\BscScreen;
@endphp
<ol class="tk-thread">
    @foreach ($thread as $message)
        <li @class(['tk-msg', 'tk-msg--staff' => $message['staff'], 'tk-msg--mine' => $message['mine']])>
            <div class="tk-meta">
                <span class="tk-author"><span class="tk-av" aria-hidden="true"><x-portail.icon :name="$message['staff'] ? 'ticket' : 'org'" size="16" /></span><b>{{ $message['author'] }}</b></span>
                @if ($message['date'])<time class="ep-xs" datetime="{{ $message['date']->toIso8601String() }}">{{ BscScreen::moment($message['date']) }}</time>@endif
            </div>
            <p class="tk-body">{{ $message['body'] }}</p>
            @if ($message['attachment'])
                <a href="{{ $message['attachment']['url'] }}" class="tk-file"><x-portail.icon name="download" size="16" stroke="2" /><span><span class="sr-only">{{ __('portail.tickets.show.download') }} </span>{{ $message['attachment']['name'] }}</span>@if ($message['attachment']['size'])<span class="ep-xs">{{ $message['attachment']['size'] }}</span>@endif</a>
            @endif
        </li>
    @endforeach
</ol>
