(function () {
    'use strict';

    var mapElement = document.getElementById('routeMap');
    var form = document.getElementById('routeForm');
    if (!mapElement || !form || typeof L === 'undefined') {
        return;
    }

    var map = L.map(mapElement).setView([28.2, 84.1], 7);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var closures = JSON.parse(document.getElementById('roadClosures').textContent);
    var routeLayers = [];
    closures.forEach(function (closure) {
        var marker = L.circleMarker([Number(closure.latitude), Number(closure.longitude)], {
            radius: 8,
            color: Number(closure.is_simulated) === 1
                ? '#c47a00'
                : (closure.road_accessibility === 'Blocked' ? '#b42318' : '#c47a00'),
            fillOpacity: 0.85
        }).addTo(map);
        var label = document.createElement('span');
        label.textContent = (Number(closure.is_simulated) === 1 ? 'DEMO · ' : '')
            + closure.report_reference + ' · ' + closure.road_accessibility + ' · ' + closure.district;
        marker.bindPopup(label);
    });

    function clearRoutes() {
        routeLayers.forEach(function (layer) {
            map.removeLayer(layer);
        });
        routeLayers = [];
    }

    function nearClosure(coordinates) {
        var closeReports = [];
        closures.forEach(function (closure) {
            var closureLat = Number(closure.latitude);
            var closureLng = Number(closure.longitude);
            var closest = Infinity;
            for (var index = 1; index < coordinates.length; index += 1) {
                var previous = coordinates[index - 1];
                var current = coordinates[index];
                var meanLat = (previous[1] + current[1]) / 2;
                var scaleX = 111320 * Math.cos(meanLat * Math.PI / 180);
                var scaleY = 110540;
                var ax = previous[0] * scaleX;
                var ay = previous[1] * scaleY;
                var bx = current[0] * scaleX;
                var by = current[1] * scaleY;
                var px = closureLng * scaleX;
                var py = closureLat * scaleY;
                var dx = bx - ax;
                var dy = by - ay;
                var lengthSquared = dx * dx + dy * dy;
                var fraction = lengthSquared === 0 ? 0 : Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / lengthSquared));
                var distance = Math.hypot(px - (ax + fraction * dx), py - (ay + fraction * dy));
                closest = Math.min(closest, distance);
            }
            if (closest <= 500) {
                closeReports.push({
                    label: closure.report_reference + ' (' + closure.road_accessibility.toLowerCase() + ')',
                    weightedRisk: closure.road_accessibility === 'Blocked'
                });
            }
        });
        return closeReports;
    }

    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        clearRoutes();
        var results = document.getElementById('routeResults');
        results.textContent = 'Requesting road-network alternatives…';
        var origin = document.querySelector('#routeOrigin option:checked');
        var destination = document.querySelector('#routeDestination option:checked');
        if (!origin || !origin.value || !destination || !destination.value) {
            results.textContent = 'Select both a warehouse and an emergency destination.';
            return;
        }
        if (origin.dataset.simulated !== destination.dataset.simulated) {
            results.textContent = 'Choose a live warehouse and live incident, or a demo warehouse and demo incident. Live and demo locations cannot be mixed.';
            return;
        }

        var start = [Number(origin.dataset.lng), Number(origin.dataset.lat)];
        var end = [Number(destination.dataset.lng), Number(destination.dataset.lat)];
        var url = 'https://router.project-osrm.org/route/v1/driving/'
            + start.join(',') + ';' + end.join(',')
            + '?alternatives=3&overview=full&geometries=geojson&steps=false';

        try {
            var response = await fetch(url);
            if (!response.ok) {
                throw new Error('Routing service returned HTTP ' + response.status);
            }
            var data = await response.json();
            if (data.code !== 'Ok' || !Array.isArray(data.routes) || data.routes.length === 0) {
                throw new Error('No drivable route was found for these coordinates.');
            }

            var alternatives = data.routes.map(function (route) {
                var nearby = nearClosure(route.geometry.coordinates);
                var risk = nearby.reduce(function (total, closure) {
                    return total + (closure.weightedRisk ? 2 : 1);
                }, 0);
                return { route: route, nearby: nearby, risk: risk };
            }).sort(function (left, right) {
                return left.risk - right.risk || left.route.duration - right.route.duration;
            });
            var bounds = L.latLngBounds([]);
            var colors = ['#16744b', '#2672b8', '#8a4bb8'];
            var list = document.createElement('div');
            list.className = 'list-group';
            alternatives.forEach(function (alternative, index) {
                var route = alternative.route;
                var coordinates = route.geometry.coordinates;
                var latLngs = coordinates.map(function (coordinate) {
                    return [coordinate[1], coordinate[0]];
                });
                var layer = L.polyline(latLngs, {
                    color: colors[index % colors.length],
                    weight: index === 0 ? 6 : 4,
                    opacity: index === 0 ? 0.9 : 0.65
                }).addTo(map);
                routeLayers.push(layer);
                bounds.extend(layer.getBounds());

                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'list-group-item list-group-item-action';
                var distanceKm = (route.distance / 1000).toFixed(1);
                var durationMinutes = Math.round(route.duration / 60);
                button.textContent = 'Option ' + (index + 1) + ': ' + distanceKm + ' km · about '
                    + durationMinutes + ' min'
                    + (alternative.nearby.length
                        ? ' · Check reported access: ' + alternative.nearby.map(function (closure) { return closure.label; }).join(', ')
                        : ' · No nearby reported blockage');
                button.addEventListener('click', function () {
                    routeLayers.forEach(function (candidate) {
                        candidate.setStyle({ weight: candidate === layer ? 7 : 4, opacity: candidate === layer ? 1 : 0.45 });
                    });
                    map.fitBounds(layer.getBounds(), { padding: [24, 24] });
                });
                list.appendChild(button);
            });

            var heading = document.createElement('h2');
            heading.className = 'h6 mt-3';
            heading.textContent = 'Alternatives ranked by nearby access alerts, then travel time';
            results.replaceChildren(heading, list);
            if (bounds.isValid()) {
                map.fitBounds(bounds, { padding: [30, 30] });
            }
        } catch (error) {
            console.error('Route planning failed:', error);
            results.textContent = 'Routes could not be loaded. Check the coordinates or try again later.';
        }
    });
}());
