{{-- Téléphone ou e-mail de l'OIC (settings.contact). Valeur absente : « [à fournir] ». --}}
@props(['type', 'value' => null])
@if (\App\Http\Controllers\Portail\Support\Catalog::isProvided($value))<a href="{{ $type === 'phone' ? 'tel:'.preg_replace('/[^+\d]/', '', $value) : 'mailto:'.$value }}" {{ $attributes }}>{{ $value }}</a>@else<span lang="fr">[à fournir]</span>@endif
