{{-- Référence d'un dossier, avec un lien vers sa fiche si son module est livré. --}}
@props(['record'])
@php($url = \App\Support\Admin\RecordUrl::for($record))
@if ($url)
    <a class="link link-primary" href="{{ $url }}">{{ $record->reference }}</a>
@else
    {{ $record->reference }}
@endif
