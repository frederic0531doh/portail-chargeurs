{{-- Messages de session : success, info, warning, error. `wrap` : largeur de page (espace invité). --}}
@props(['wrap' => false])
@foreach (['success' => 'ok', 'info' => 'info', 'warning' => 'wait', 'error' => 'error'] as $key => $tone)
    @if (session($key))
        <div @class(['ep-wrap' => $wrap]) @style(['padding-top: 20px' => $wrap])>
            <p class="flash flash--{{ $tone }}" role="{{ $tone === 'error' ? 'alert' : 'status' }}">{{ session($key) }}</p>
        </div>
    @endif
@endforeach
