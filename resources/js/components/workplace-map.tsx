import 'leaflet/dist/leaflet.css';
import { circle, circleMarker, map, tileLayer } from 'leaflet';
import type { Circle, CircleMarker, Map as LeafletMap } from 'leaflet';
import { useEffect, useRef } from 'react';

export type Point = { latitude: number; longitude: number };

/** Mitte der Schweiz, solange noch kein Punkt gesetzt ist */
const SWITZERLAND: [number, number] = [46.8, 8.23];
const TILES =
    'https://wmts.geo.admin.ch/1.0.0/ch.swisstopo.pixelkarte-farbe/default/current/3857/{z}/{x}/{y}.jpeg';

/**
 * Karte von swisstopo zum Setzen eines Arbeitsorts. Lädt Kartenbilder direkt vom Bund, darum erst nach einem Klick
 * einbinden. Ohne Maus geht es über die Felder für Breite und Länge.
 */
export default function WorkplaceMap({
    point,
    radius,
    onPick,
}: {
    point: Point | null;
    radius: number;
    onPick: (point: Point) => void;
}) {
    const box = useRef<HTMLDivElement>(null);
    const pick = useRef(onPick);
    const shown = useRef<{
        map: LeafletMap;
        area: Circle;
        dot: CircleMarker;
    } | null>(null);
    useEffect(() => {
        pick.current = onPick;
    }, [onPick]);

    useEffect(() => {
        if (!box.current) {
            return;
        }
        const view = map(box.current, { maxZoom: 19 }).setView(SWITZERLAND, 8);
        tileLayer(TILES, {
            maxZoom: 19,
            attribution:
                '© <a href="https://www.swisstopo.admin.ch/">swisstopo</a>',
        }).addTo(view);
        view.attributionControl.setPrefix(
            '<a href="https://leafletjs.com/">Leaflet</a>',
        );
        view.on('click', ({ latlng }) =>
            pick.current({
                latitude: round(latlng.lat),
                longitude: round(latlng.wrap().lng),
            }),
        );
        shown.current = {
            map: view,
            area: circle(SWITZERLAND, { radius: 0, color: '#c2410c' }),
            dot: circleMarker(SWITZERLAND, {
                radius: 6,
                color: '#ffffff',
                fillColor: '#c2410c',
                fillOpacity: 1,
            }),
        };

        return () => {
            view.remove();
            shown.current = null;
        };
    }, []);

    const latitude = point?.latitude;
    const longitude = point?.longitude;
    useEffect(() => {
        const current = shown.current;
        if (!current || latitude === undefined || longitude === undefined) {
            return;
        }
        const at: [number, number] = [latitude, longitude];
        current.area.setLatLng(at).setRadius(radius).addTo(current.map);
        current.dot.setLatLng(at).addTo(current.map);
        if (
            !current.map.getBounds().contains(at) ||
            current.map.getZoom() < 13
        ) {
            current.map.setView(at, 16);
        }
    }, [latitude, longitude, radius]);

    return (
        <div
            ref={box}
            role="application"
            aria-label="Karte. Ein Klick setzt den Arbeitsort."
            className="isolate h-72 w-full rounded-lg border border-border"
        />
    );
}

const round = (value: number): number => Math.round(value * 1e6) / 1e6;
