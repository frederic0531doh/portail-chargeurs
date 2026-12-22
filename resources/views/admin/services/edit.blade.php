@extends('layouts.admin', ['title' => 'Modifier « '.$service->title_fr.' »', 'breadcrumbs' => [['label' => 'Fiches services', 'url' => route('admin.services.index')], ['label' => $service->code, 'url' => route('admin.services.show', $service)], ['label' => 'Modifier']]])

@php
    use App\Support\Admin\ServiceSheet;

    /** @var array<string, array{type: string, rows?: int, max: int}> rubrique => champ */
    $texts = [
        'title' => ['type' => 'text', 'max' => 255],
        'summary' => ['type' => 'textarea', 'rows' => 3, 'max' => 2000],
        'body' => ['type' => 'textarea', 'rows' => 12, 'max' => 20000],
        'audience' => ['type' => 'textarea', 'rows' => 3, 'max' => 2000],
        'access_note' => ['type' => 'text', 'max' => 255],
    ];
    $pendingIn = fn (string $field) => collect(['fr' => 'français', 'en' => 'anglais'])
        ->filter(fn (string $language, string $locale) => ServiceSheet::isPending($service->getAttribute($field.'_'.$locale)))->values()->all();
@endphp

@section('content')
    <x-admin.page-header eyebrow="Fiche service · {{ $service->code }}" title="Modifier « {{ $service->title_fr }} »"
        subtitle="Textes saisis tels que fournis par l’OIC. Un champ vide ou un passage entre crochets reste signalé « À fournir » ; rien n’est complété à sa place.">
        <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}">Retour à la fiche</a>
    </x-admin.page-header>

    <form method="post" action="{{ route('admin.services.update', $service) }}" class="flex max-w-4xl flex-col gap-6" data-once>
        @csrf
        @method('put')

        @if ($errors->any())
            <div class="alert alert-error" role="alert"><span class="font-medium">La fiche n’a pas été enregistrée : corrigez les champs signalés (onglets Français et Anglais).</span></div>
        @endif

        <x-admin.panel title="Textes de la fiche">
            <p class="text-sm text-base-content/70">Chaque rubrique se saisit en français, puis en anglais (onglets). Texte brut : les retours à la ligne sont conservés, sans mise en forme.</p>
            @foreach ($texts as $field => $input)
                <div class="flex flex-col gap-1 border-t border-base-300 pt-4 first-of-type:border-t-0 first-of-type:pt-0">
                    @if ($input['type'] === 'textarea')
                        <x-admin.translatable-field :field="$field" :label="ServiceSheet::TEXTS[$field]" :model="$service" type="textarea"
                            maxlength="{{ $input['max'] }}" rows="{{ $input['rows'] }}" />
                    @else
                        <x-admin.translatable-field :field="$field" :label="ServiceSheet::TEXTS[$field]" :model="$service"
                            :required="$field === 'title'" maxlength="{{ $input['max'] }}" />
                    @endif
                    @if ($pending = $pendingIn($field))
                        <p class="flex flex-wrap items-center gap-2 text-sm">
                            <span class="badge badge-warning badge-outline badge-sm">À fournir</span>
                            <span>{{ ucfirst(implode(' et ', $pending)) }}</span>
                        </p>
                    @endif
                </div>
            @endforeach
        </x-admin.panel>

        <x-admin.panel id="reglages" title="Informations pratiques et réglages">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.form-field name="fee_note" label="Frais (français)" :value="$service->fee_note" maxlength="255" lang="fr"
                    hint="Montant ou mention communiqués par l’OIC. Laissez « [à fournir] » ou vide tant qu’ils ne le sont pas." />
                <x-admin.form-field name="delay_note" label="Délai (français)" :value="$service->delay_note" maxlength="255" lang="fr"
                    hint="Délai communiqué par l’OIC. Laissez « [à fournir] » ou vide tant qu’il ne l’est pas." />
                <x-admin.form-field name="icon" type="select" label="Icône" :value="$service->icon" :options="$icons" required
                    hint="Icône du portail réservée aux 12 services." />
                <x-admin.form-field name="cover_path" label="Image de couverture" :value="$service->cover_path" maxlength="255"
                    hint="Chemin d’une image déjà déposée sur le disque public (exemple : services/bsc.jpg). Vide : aucune image." />
            </div>
            <x-admin.form-field name="requires_account" type="toggle" label="Demande en ligne réservée aux chargeurs connectés (compte requis)" :value="$service->requires_account" />
            <dl class="grid gap-3 border-t border-base-300 pt-4 text-sm sm:grid-cols-3">
                <div><dt class="text-base-content/70">Code</dt><dd class="font-medium">{{ $service->code }}</dd></div>
                <div><dt class="text-base-content/70">Catégorie</dt><dd class="font-medium">{{ $service->category->label() }}</dd></div>
                <div class="min-w-0 break-words"><dt class="text-base-content/70">Adresse publique</dt><dd class="font-medium">/services/{{ $service->slug }}</dd></div>
                <p class="text-base-content/70 sm:col-span-3">Les 12 fiches sont fixes : code, catégorie et adresse ne se modifient pas. L’ordre et la publication se règlent depuis la liste et la fiche.</p>
            </dl>
        </x-admin.panel>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-accent font-bold">Enregistrer la fiche</button>
            <a class="btn btn-ghost" href="{{ route('admin.services.show', $service) }}">Annuler</a>
        </div>
    </form>
@endsection
