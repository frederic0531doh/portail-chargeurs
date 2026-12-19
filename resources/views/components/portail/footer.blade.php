{{-- PortalFooter.dc.html --}}
@php
    // Noms courts des menus (lang/*/portail.php, `services`). À défaut, le titre de la fiche.
    $names = [
        'bsc' => 'bsc', 'dut' => 'dut', 'fret' => 'fret', 'geolocalisation' => 'geo_long', 'sysanev' => 'sysanev',
        'parcs' => 'parc', 'entrepot-sous-douane' => 'erd_long', 'transit' => 'transit', 'escorte' => 'esc',
        'carte-chargeur' => 'carte', 'seminaires' => 'form_long', 'observatoire' => 'otl_long',
    ];
    $groups = $published->groupBy(fn ($service) => $service->category->value);
@endphp
<footer class="ft">
    <div aria-hidden="true" style="position: absolute; inset: 0; z-index: -1; background: radial-gradient(700px 300px at 90% 0%, rgba(6,84,149,.5), transparent 70%)"></div>
    <div class="ep-wrap" style="padding-top: 64px; padding-bottom: 28px">
        <div style="display: flex; flex-wrap: wrap; gap: 24px; justify-content: space-between; align-items: center; padding-bottom: 44px; border-bottom: 1px solid rgba(255,255,255,.12)">
            <p style="margin: 0; font-family: Jost, sans-serif; font-weight: 700; font-size: 38px; line-height: 44px; letter-spacing: -0.02em; max-width: 640px">{{ __('portail.footer.question') }} <span style="color: #F27E2F">{{ __('portail.footer.answer') }}</span></p>
            <div style="display: flex; flex-wrap: wrap; gap: 12px">
                <x-portail.pill :href="route('home').'/#aide'" icon="arrow">{{ __('portail.actions.contact') }}</x-portail.pill>
                @if (filled($links['website'] ?? null))
                    <x-portail.pill :href="$links['website']" variant="ghost">{{ __('portail.footer.site') }}</x-portail.pill>
                @endif
            </div>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 40px; padding-top: 44px">
            <div style="flex: 1 1 280px; max-width: 340px; display: flex; flex-direction: column; gap: 18px">
                <img src="{{ asset('images/portail/logo-oic-blanc.png') }}" alt="{{ __('portail.oic') }}" style="height: 54px; width: auto; align-self: flex-start">
                <p style="margin: 0; font-size: 14px; line-height: 23px; color: #BDC8DC">{{ $contact['address'] ?? '[à fournir]' }}<br>{{ $contact['postal_box'] ?? '[à fournir]' }}<br>{{ $contact['phone'] ?? '[à fournir]' }} · {{ $contact['email'] ?? '[à fournir]' }}</p>
                <div style="display: flex; gap: 12px; align-items: center; padding: 12px; border-radius: 18px; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.12)">
                    <img src="{{ asset('images/portail/afaq-iso-9001.png') }}" alt="AFAQ ISO 9001" style="height: 46px; width: auto; border-radius: 6px">
                    <img src="{{ asset('images/portail/afaq-iso-27001.jpg') }}" alt="AFAQ ISO 27001" style="height: 46px; width: auto; border-radius: 6px">
                    <span style="font-size: 13px; line-height: 18px; color: #D5DEEA">{{ __('portail.footer.certified') }}</span>
                </div>
            </div>
            <div style="flex: 2 1 560px; display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 24px">
                @foreach (array_filter(['online', 'field', 'support'], $groups->has(...)) as $group)
                    <nav aria-label="{{ __('portail.footer.'.$group) }}" style="display: flex; flex-direction: column">
                        <span class="mx-eyebrow" style="color: #F27E2F; margin-bottom: 8px">{{ __('portail.footer.'.$group) }}</span>
                        @foreach ($groups[$group] as $service)
                            <a href="{{ route('services.show', $service) }}" class="fl">@isset($names[$service->slug]){{ __('portail.services.'.$names[$service->slug]) }}@else<x-portail.translated :model="$service" field="title" />@endisset</a>
                        @endforeach
                    </nav>
                @endforeach
            </div>
        </div>
        <div style="display: flex; flex-wrap: wrap; gap: 12px 24px; justify-content: space-between; align-items: center; margin-top: 44px; padding-top: 20px; border-top: 1px solid rgba(255,255,255,.12); font-size: 13px; color: #9FB0C9">
            {{-- [à fournir] : pages Mentions légales et Données personnelles (href="#" dans la maquette) --}}
            <span>© {{ now()->year }} {{ __('portail.oic') }} (OIC) · <span class="fl fl--sm">{{ __('portail.footer.legal') }}</span> · <span class="fl fl--sm">{{ __('portail.footer.privacy') }}</span></span>
            <span style="display: flex; gap: 6px; height: 4px" aria-hidden="true"><span style="width: 40px; border-radius: 4px; background: #F27E2F"></span><span style="width: 40px; border-radius: 4px; background: #FFFFFF"></span><span style="width: 40px; border-radius: 4px; background: #46A24B"></span></span>
        </div>
    </div>
</footer>
