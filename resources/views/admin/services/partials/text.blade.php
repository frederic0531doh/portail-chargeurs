{{-- Texte d'une fiche : vide, ou signalé « à fournir » quand il porte un passage entre crochets. --}}
@if (blank($text))
    <span class="text-base-content/60 italic">Non renseigné</span>
@else
    <span class="whitespace-pre-line break-words">{{ $text }}</span>
    @if (\App\Support\Admin\ServiceSheet::isPending($text))
        <span class="badge badge-warning badge-outline badge-sm whitespace-nowrap">À fournir</span>
    @endif
@endif
