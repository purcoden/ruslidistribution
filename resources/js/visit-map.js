/**
 * Peta kunjungan: titik customer + lingkaran radius check-in, dan titik check-in/out dari sales.
 * Data dikirim lewat atribut data-* (tanpa skrip inline).
 */
export default (config) => ({
    async init() {
        const { customer, radius, points = [] } = config;
        if (!customer) return;

        // Leaflet dimuat hanya di halaman yang memakai peta.
        const [{ default: L }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);

        const map = L.map(this.$refs.canvas, { scrollWheelZoom: false }).setView([customer.lat, customer.lng], 17);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '© OpenStreetMap',
        }).addTo(map);

        const bounds = L.latLngBounds([[customer.lat, customer.lng]]);
        const circle = L.circle([customer.lat, customer.lng], { radius, color: '#1d4ed8', weight: 1.5, fillOpacity: 0.08 }).addTo(map);
        bounds.extend(circle.getBounds());
        L.circleMarker([customer.lat, customer.lng], { radius: 7, color: '#1d4ed8', fillColor: '#1d4ed8', fillOpacity: 1 })
            .bindTooltip('Customer').addTo(map);

        for (const p of points) {
            const color = p.accepted ? '#15803d' : '#b91c1c';
            if (p.accuracy) L.circle([p.lat, p.lng], { radius: p.accuracy, color, weight: 1, fillOpacity: 0.06 }).addTo(map);
            L.circleMarker([p.lat, p.lng], { radius: 6, color: '#fff', weight: 2, fillColor: color, fillOpacity: 1 })
                .bindTooltip(p.label).addTo(map);
            bounds.extend([p.lat, p.lng]);
        }

        map.fitBounds(bounds, { padding: [24, 24], maxZoom: 18 });
        this.$nextTick(() => map.invalidateSize());
    },
});
