import { Controller } from '@hotwired/stimulus';

/**
 * Carte des trajets : survol = aperçu, clic = panneau détail / réservation.
 */
export default class extends Controller {
    static targets = ['canvas', 'legend', 'panel'];
    static values = {
        routes: Array,
        routesLabel: String,
        priceTemplate: { type: String, default: '%amount% MAD' },
        seatsTemplate: { type: String, default: '%count%' },
        durationTemplate: { type: String, default: '%minutes% min' },
        clickHint: { type: String, default: '' },
        guestNotice: { type: String, default: '' },
        arrow: { type: String, default: '→' },
        fitRoutes: { type: Boolean, default: true },
        autoSelect: { type: Boolean, default: true },
    };

    async connect() {
        if (!this.hasCanvasTarget || this.routesValue.length === 0) {
            return;
        }

        await this.#ensureLeaflet();
        this.#buildMap();
    }

    disconnect() {
        if (this.map) {
            this.map.remove();
            this.map = null;
        }
    }

    async #ensureLeaflet() {
        if (window.L) {
            return;
        }

        await Promise.all([
            this.#loadStylesheet('/vendor/leaflet/leaflet.css'),
            this.#loadScript('/vendor/leaflet/leaflet.js'),
        ]);
    }

    #buildMap() {
        const L = window.L;
        this.map = L.map(this.canvasTarget, {
            scrollWheelZoom: false,
            zoomControl: true,
            attributionControl: false,
        });

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 14,
            attribution: '',
        }).addTo(this.map);

        const colors = ['#0f6b52', '#d55e27', '#295d88', '#0b5441', '#b3372f', '#7a5c1e', '#3b4741', '#0d3b2f'];
        const bounds = [];
        this.layerById = new Map();

        this.routesValue.forEach((route, index) => {
            if (!route.stops || route.stops.length < 2) {
                return;
            }

            const color = colors[index % colors.length];
            // Tracé OSRM (géométrie routière) si disponible, sinon segments ville → ville.
            const latLngs = (Array.isArray(route.geometry) && route.geometry.length >= 2)
                ? route.geometry
                : route.stops.map((stop) => [stop.lat, stop.lng]);

            latLngs.forEach((point) => bounds.push(point));
            route.stops.forEach((stop) => bounds.push([stop.lat, stop.lng]));

            const line = L.polyline(latLngs, {
                color,
                weight: 4,
                opacity: 0.92,
                lineJoin: 'round',
            }).addTo(this.map);

            line.bindTooltip(this.#routeTooltip(route), {
                sticky: true,
                direction: 'top',
                opacity: 0.96,
                className: 'map-tooltip',
            });

            line.on('click', () => this.#selectRoute(route, color, line));
            line.on('mouseover', () => {
                if (this.selectedId !== route.id) {
                    line.setStyle({ weight: 6, opacity: 1 });
                }
            });
            line.on('mouseout', () => {
                if (this.selectedId !== route.id) {
                    line.setStyle({ weight: 4, opacity: 0.92 });
                }
            });

            route.stops.forEach((stop, stopIndex) => {
                const isEnd = stopIndex === 0 || stopIndex === route.stops.length - 1;
                const marker = L.circleMarker([stop.lat, stop.lng], {
                    radius: isEnd ? 8 : 5,
                    color: '#fff',
                    weight: 2,
                    fillColor: color,
                    fillOpacity: 1,
                }).addTo(this.map);

                marker.bindTooltip(this.#stopTooltip(stop, route), {
                    direction: 'top',
                    opacity: 0.96,
                    className: 'map-tooltip',
                });
                marker.on('click', () => this.#selectRoute(route, color, line));
            });

            this.layerById.set(route.id, { line, color, route });
        });

        if (this.hasLegendTarget) {
            this.legendTarget.innerHTML = `<span><i class="map-dot map-dot-route"></i>${this.routesLabelValue}</span>`;
        }

        if (bounds.length > 0 && this.fitRoutesValue) {
            this.map.fitBounds(bounds, { padding: [36, 36], maxZoom: 9 });
        } else {
            this.map.fitBounds([[21.0, -17.2], [36.0, -0.8]], { padding: [24, 24] });
        }

        if (this.autoSelectValue) {
            const first = this.layerById.values().next().value;
            if (first) {
                this.#selectRoute(first.route, first.color, first.line);
            }
        }

        requestAnimationFrame(() => this.map.invalidateSize());
    }

    #selectRoute(route, color, line) {
        this.selectedId = route.id;

        this.layerById.forEach(({ line: other }) => other.setStyle({ weight: 4, opacity: 0.55 }));
        line.setStyle({ weight: 6, opacity: 1, color });
        line.bringToFront();

        if (!this.hasPanelTarget) {
            return;
        }

        const stopsHtml = route.stops.map((stop, index) => {
            const price = index === 0 || !stop.price
                ? ''
                : `<em>${this.priceTemplateValue.replace('%amount%', String(stop.price))}</em>`;

            return `<li>
                <strong>${stop.time}</strong>
                <span>${stop.name}</span>
                ${price}
            </li>`;
        }).join('');

        const price = this.priceTemplateValue.replace('%amount%', String(route.price));
        const seats = this.seatsTemplateValue.replace('%count%', String(route.seats));
        const duration = this.durationTemplateValue.replace('%minutes%', String(route.duration ?? 0));
        const openLabel = this.clickHintValue || '→';
        const notice = this.guestNoticeValue
            ? `<p class="map-panel-notice">${this.guestNoticeValue}</p>`
            : '';

        this.panelTarget.hidden = false;
        this.panelTarget.innerHTML = `
            <div class="map-panel-head" style="border-color:${color}">
                <div>
                    <p class="map-panel-date">${route.date ?? ''}</p>
                    <h3>${route.fromTime} ${route.from} <span aria-hidden="true">${this.arrowValue}</span> ${route.toTime} ${route.to}</h3>
                    <p class="map-panel-meta">${route.driver} · ${duration} · ${price} · ${seats}</p>
                </div>
                ${route.url ? `<a class="btn btn-primary btn-sm" href="${route.url}">${openLabel}</a>` : ''}
            </div>
            ${notice}
            <ol class="map-panel-stops">${stopsHtml}</ol>
        `;
    }

    #routeTooltip(route) {
        const price = this.priceTemplateValue.replace('%amount%', String(route.price));
        const seats = this.seatsTemplateValue.replace('%count%', String(route.seats));
        const duration = this.durationTemplateValue.replace('%minutes%', String(route.duration ?? 0));

        return [
            `<strong>${route.fromTime} ${route.from} ${this.arrowValue} ${route.toTime} ${route.to}</strong>`,
            route.date ?? '',
            `${route.driver} · ${duration}`,
            `${price} · ${seats}`,
        ].filter(Boolean).join('<br>');
    }

    #stopTooltip(stop, route) {
        const bits = [`<strong>${stop.time} · ${stop.name}</strong>`];
        if (stop.date) {
            bits.push(stop.date);
        }
        if (route.from && route.to) {
            bits.push(`${route.from} ${this.arrowValue} ${route.to}`);
        }
        if (route.driver) {
            bits.push(route.driver);
        }

        return bits.join('<br>');
    }

    #loadScript(src) {
        return new Promise((resolve, reject) => {
            const existing = document.querySelector(`script[src="${src}"]`);
            if (existing) {
                if (window.L) {
                    resolve();
                    return;
                }
                existing.addEventListener('load', () => resolve());
                existing.addEventListener('error', reject);
                return;
            }

            const script = document.createElement('script');
            script.src = src;
            script.async = true;
            script.onload = () => resolve();
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    #loadStylesheet(href) {
        return new Promise((resolve, reject) => {
            if (document.querySelector(`link[href="${href}"]`)) {
                resolve();
                return;
            }

            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            link.onload = () => resolve();
            link.onerror = reject;
            document.head.appendChild(link);
        });
    }
}
