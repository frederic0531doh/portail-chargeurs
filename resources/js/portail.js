// Portail des Chargeurs (espace invité et espace chargeur) — sans Tailwind
// Les styles ont leur propre entrée Vite : resources/css/portail.css (chargée par les layouts).
import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import focus from '@alpinejs/focus';
import intersect from '@alpinejs/intersect';

Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.plugin(intersect);

// Onglets (<x-portail.tabs> + <x-portail.tab-panel>) : flèches, Origine et Fin au clavier.
Alpine.data('portailTabs', (initial) => ({
  tab: initial,
  move(event) {
    const tabs = [...event.currentTarget.querySelectorAll('[role="tab"]')];
    const index = tabs.indexOf(document.activeElement);
    const next = {
      ArrowRight: (index + 1) % tabs.length,
      ArrowLeft: (index - 1 + tabs.length) % tabs.length,
      Home: 0,
      End: tabs.length - 1,
    }[event.key];
    if (index < 0 || next === undefined) return;
    event.preventDefault();
    tabs[next].focus();
    this.tab = tabs[next].dataset.tab;
  },
}));

// Pièce jointe : un fichier trop lourd est refusé avant l'envoi. `max` en octets.
Alpine.data('portailFile', (max) => ({
  tooLarge: false,
  check(event) {
    this.tooLarge = (event.target.files[0]?.size ?? 0) > max;
    if (this.tooLarge) event.target.value = '';
  },
}));

// Formulaire [data-once] : un double clic n'envoie qu'une fois. Réarmé au retour sur la page.
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (event.defaultPrevented || !form.matches('[data-once]')) return;
  if (form.dataset.sent) event.preventDefault();
  form.dataset.sent = '1';
});
window.addEventListener('pageshow', () => {
  document.querySelectorAll('[data-sent]').forEach((form) => delete form.dataset.sent);
});

// Carte des convois (Leaflet, chargé à la demande) : resources/views/portail/app/convoys/* et portail/track.
// TODO portail-api : adresse des tuiles et attribution à déplacer dans la configuration (config/portail.php) ;
// OpenStreetMap ne convient qu'au développement (politique d'usage des tuiles).
const MAP_TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const MAP_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
const MAP_CENTER = [7.54, -5.55]; // Côte d'Ivoire, faute de position
const REFRESH_MS = 30000;
const TRUCK_SVG = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 7h12v9H2zM14 10h4l3 3v3h-7"></path></svg>';

const escapeHtml = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

/**
 * `config` : mode (index, show, public), url (JSON d'actualisation), selected (uuid), convoys (uuid => ConvoyScreen::mapData),
 * points (page publique), labels. Les textes affichés viennent du serveur ; ce composant ne fait que les replacer.
 */
Alpine.data('portailConvoyMap', (config) => ({
  mode: config.mode,
  selected: config.selected,
  convoys: config.convoys ?? {},
  updated: '',
  loading: false,
  failed: false,
  changed: false,
  mapFailed: false,
  reduced: window.matchMedia('(prefers-reduced-motion: reduce)').matches,
  until: null,
  timer: null,

  init() {
    const statuses = Object.fromEntries(Object.values(this.convoys).map((c) => [c.uuid, c.status]));
    this.initialStatuses = statuses;
    this.updated = this.$el.querySelector('[x-text="updated"]')?.textContent.trim() ?? '';
    this.layers = { markers: {}, traces: {} };
    if (this.$refs.map) this.loadMap();
    if (!config.url) return;
    if (this.mode === 'show') this.refresh(); // tracé complet, même après l'arrivée
    if (!this.isMoving()) return;
    this.schedule();
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        clearInterval(this.timer);
        this.timer = null;
      } else {
        this.refresh();
        this.schedule();
      }
    });
  },

  isMoving() {
    return Object.values(this.convoys).some((c) => c.moving);
  },

  // Sous « animations réduites », aucune actualisation automatique : le bouton reste.
  schedule() {
    if (this.reduced || this.timer || document.hidden) return;
    this.timer = setInterval(() => this.refresh(), REFRESH_MS);
  },

  select(uuid) {
    this.selected = uuid;
    this.drawMarkers();
    const marker = this.layers.markers[uuid];
    if (marker && this.map) this.map.panTo(marker.getLatLng(), { animate: !this.reduced });
  },

  latest(convoy) {
    return convoy.vehicles.map((v) => v.position).filter(Boolean).sort((a, b) => (a.at < b.at ? 1 : -1))[0] ?? null;
  },

  speed(uuid) {
    const position = this.convoys[uuid] ? this.latest(this.convoys[uuid]) : null;
    return position?.speed ?? null;
  },

  // Même composition que ConvoyScreen::vehicleText().
  vehicleText(convoyUuid, vehicleUuid) {
    const vehicle = this.convoys[convoyUuid]?.vehicles.find((v) => v.uuid === vehicleUuid);
    if (!vehicle) return '';
    if (vehicle.position) return [vehicle.position.coords, vehicle.position.time, vehicle.position.speed].filter(Boolean).join(' · ');
    return vehicle.tracked ? config.labels.noPosition : config.labels.noTracker;
  },

  async loadMap() {
    try {
      const { default: L } = await import('leaflet');
      this.L = L;
      this.map = L.map(this.$refs.map, {
        zoomAnimation: !this.reduced, fadeAnimation: !this.reduced, markerZoomAnimation: !this.reduced, scrollWheelZoom: false,
      }).setView(MAP_CENTER, 7);
      // Seule l'origine du site part avec les tuiles, jamais l'adresse (elle peut contenir un jeton).
      L.tileLayer(MAP_TILES, { maxZoom: 18, attribution: MAP_ATTRIBUTION, referrerPolicy: 'strict-origin' }).addTo(this.map);
      this.drawMarkers();
      this.fit();
    } catch (error) {
      this.mapFailed = true;
    }
  },

  icon(label, on) {
    return this.L.divIcon({
      className: 'mk-wrap',
      html: `<span class="mk${on ? ' on' : ''}"><b>${TRUCK_SVG}</b>${escapeHtml(label)}</span>`,
      iconSize: null,
    });
  },

  place(key, latLng, label, title, on, onClick) {
    const L = this.L;
    let marker = this.layers.markers[key];
    if (!marker) {
      marker = L.marker(latLng, { keyboard: true, title, alt: title, riseOnHover: true }).addTo(this.map);
      if (onClick) marker.on('click', onClick); // Leaflet déclenche aussi « click » avec Entrée sur un marqueur
      this.layers.markers[key] = marker;
    }
    marker.setLatLng(latLng).setIcon(this.icon(label, on)).setZIndexOffset(on ? 1000 : 0);
  },

  drawMarkers() {
    if (!this.map) return;
    if (this.mode === 'public') {
      (config.points ?? []).forEach((p, i) => this.place(`p${i}`, [p.lat, p.lng], p.label, p.label, false));
      return;
    }
    Object.values(this.convoys).forEach((convoy) => {
      if (this.mode === 'index') {
        const position = this.latest(convoy);
        if (!position) return;
        const title = config.labels.convoy.replace(':reference', convoy.reference);
        this.place(convoy.uuid, [position.lat, position.lng], convoy.reference, title, convoy.uuid === this.selected, () => this.select(convoy.uuid));
        return;
      }
      convoy.vehicles.forEach((vehicle) => {
        if (!vehicle.position) return;
        const title = config.labels.vehicle.replace(':plate', vehicle.plate);
        this.place(vehicle.uuid, [vehicle.position.lat, vehicle.position.lng], vehicle.plate, title, false);
      });
    });
  },

  fit() {
    const points = Object.values(this.layers.markers).map((m) => m.getLatLng());
    if (points.length === 1) this.map.setView(points[0], 10);
    if (points.length > 1) this.map.fitBounds(this.L.latLngBounds(points), { padding: [48, 48], maxZoom: 11 });
  },

  addTrace(vehicleUuid, positions) {
    if (!this.map || positions.length === 0) return;
    const points = positions.map((p) => [p.lat, p.lng]);
    const trace = this.layers.traces[vehicleUuid];
    if (trace) points.forEach((p) => trace.addLatLng(p));
    else this.layers.traces[vehicleUuid] = this.L.polyline(points, { color: '#F27E2F', weight: 4, opacity: 0.85 }).addTo(this.map);
  },

  async refresh() {
    if (this.loading || !config.url) return;
    this.loading = true;
    try {
      const firstLoad = this.mode === 'show' && this.until === null;
      for (let page = 0; page < 20; page++) {
        const url = new URL(config.url, window.location.href);
        if (this.mode === 'show' && this.until) url.searchParams.set('depuis', this.until);
        const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error(String(response.status));
        const data = await response.json();
        this.updated = data.updated;
        if (this.mode === 'index') {
          this.receiveLatest(data);
          break;
        }
        this.receivePositions(data);
        if (!data.has_more) break;
      }
      this.drawMarkers();
      if (firstLoad && this.map) this.fit();
      this.failed = false;
    } catch (error) {
      this.failed = true;
    } finally {
      this.loading = false;
    }
  },

  receiveLatest(data) {
    data.convoys.forEach((convoy) => {
      if (this.initialStatuses[convoy.uuid] !== undefined && this.initialStatuses[convoy.uuid] !== convoy.status) this.changed = true;
      if (this.convoys[convoy.uuid]) this.convoys[convoy.uuid] = convoy;
    });
  },

  receivePositions(data) {
    const convoy = this.convoys[this.selected];
    if (data.status !== this.initialStatuses[this.selected]) this.changed = true;
    data.vehicles.forEach((group) => {
      const vehicle = convoy.vehicles.find((v) => v.uuid === group.uuid);
      if (!vehicle || group.positions.length === 0) return;
      const last = group.positions[group.positions.length - 1];
      if (!vehicle.position || last.at >= vehicle.position.at) vehicle.position = last;
      this.addTrace(group.uuid, group.positions);
    });
    if (data.until) this.until = data.until;
  },
}));

window.Alpine = Alpine;
Alpine.start();
