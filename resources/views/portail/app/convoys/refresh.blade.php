{{-- Actualisation des positions (portailConvoyMap) : bouton, rythme automatique, messages. Masqués sans JavaScript. --}}
<div class="gv-refresh" hidden :hidden="false">
    <button type="button" class="ep-pill ep-pill--line ep-pill--sm" @click="refresh()" :disabled="loading">
        <span x-show="!loading">{{ __('portail.convoys.refresh') }}</span><span x-show="loading" x-cloak>{{ __('portail.convoys.refreshing') }}</span>
    </button>
    <span class="ep-xs" x-show="!reduced">{{ __('portail.convoys.auto') }}</span>
    <span class="ep-xs" x-show="reduced" x-cloak>{{ __('portail.convoys.auto_off') }}</span>
</div>
<p class="flash flash--error" role="alert" hidden :hidden="!failed">{{ __('portail.convoys.refresh_failed') }}</p>
<p class="flash flash--wait" role="status" hidden :hidden="!changed">{{ __('portail.convoys.changed') }} <a href="{{ request()->fullUrl() }}">{{ __('portail.convoys.reload') }}</a></p>
