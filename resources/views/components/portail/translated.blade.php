{{--
    Contenu traduisible du domaine (colonnes *_fr et *_en). Sans traduction anglaise, le texte français
    est affiché avec lang="fr". `model` : modèle avec t(), ou tableau d'exemple aux mêmes clés.
--}}
@props(['model', 'field', 'tag' => 'span'])
@php
    $fallback = ! app()->isLocale('fr') && blank(data_get($model, $field.'_'.app()->getLocale()));
    $text = is_object($model) ? $model->t($field) : data_get($model, $field.'_fr');
@endphp
<{{ $tag }} {{ $attributes->merge($fallback ? ['lang' => 'fr'] : []) }}>{{ $text }}</{{ $tag }}>
