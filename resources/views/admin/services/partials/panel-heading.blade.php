{{-- Titre d'un bloc de la fiche, avec son lien de modification (`link`, `linkLabel`, `linkIcon`) s'il est permis. --}}
<div class="flex flex-wrap items-center justify-between gap-3">
    <h2 class="text-xl font-semibold">{{ $heading }}</h2>
    @if ($link ?? null)
        <a class="btn btn-sm btn-outline btn-primary" href="{{ $link }}"><x-admin.icon :name="$linkIcon ?? 'pencil'" class="size-4" />{{ $linkLabel }}</a>
    @endif
</div>
