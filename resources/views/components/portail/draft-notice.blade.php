{{-- Signale un écran de départ, à remplacer lors de son intégration (/portail-page). --}}
<p {{ $attributes->merge(['class' => 'flash']) }}>{{ $slot->isEmpty() ? __('portail.draft_text') : $slot }}</p>
