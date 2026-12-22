{{-- Texte d'un avis : vide, il est signalé « À fournir » (jamais complété à la place de l'OIC). --}}
@if (blank($text))
    <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">À fournir</span>
@else
    <span class="break-words whitespace-pre-line">{{ $text }}</span>
@endif
