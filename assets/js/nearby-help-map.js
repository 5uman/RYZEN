(function () {
    'use strict';

    const dataElement = document.getElementById('nearbyFacilities');
    const mapElement = document.getElementById('nearbyHelpMap');
    const searchInput = document.getElementById('facilitySearch');
    const typeFilter = document.getElementById('facilityTypeFilter');
    const resultList = document.getElementById('facilityResults');
    const resultCount = document.getElementById('facilityResultCount');
    const locationButton = document.getElementById('useMyLocation');
    const locationStatus = document.getElementById('nearbyLocationStatus');

    if (!dataElement || !mapElement || !searchInput || !typeFilter || !resultList || !resultCount || !locationButton || !locationStatus) {
        return;
    }

    const facilities = JSON.parse(dataElement.textContent || '[]');
    const map = L.map(mapElement).setView([28.2, 84.1], 7);
    const markers = L.layerGroup().addTo(map);
    const userMarker = L.layerGroup().addTo(map);
    let userLocation = null;

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    function distanceKm(first, second) {
        const toRadians = function (degrees) {
            return degrees * Math.PI / 180;
        };
        const latitudeDelta = toRadians(second.lat - first.lat);
        const longitudeDelta = toRadians(second.lng - first.lng);
        const firstLatitude = toRadians(first.lat);
        const secondLatitude = toRadians(second.lat);
        const haversine = Math.sin(latitudeDelta / 2) ** 2
            + Math.cos(firstLatitude) * Math.cos(secondLatitude) * Math.sin(longitudeDelta / 2) ** 2;
        return 6371 * 2 * Math.atan2(Math.sqrt(haversine), Math.sqrt(1 - haversine));
    }

    function formatDistance(kilometres) {
        if (kilometres < 1) {
            return Math.round(kilometres * 1000) + ' m away';
        }
        return kilometres.toFixed(1) + ' km away';
    }

    function directionsUrl(facility) {
        return 'https://www.google.com/maps/dir/?api=1&destination='
            + encodeURIComponent(facility.lat + ',' + facility.lng);
    }

    function makeContact(phone) {
        const contact = document.createElement('p');
        contact.className = 'small mb-2';
        const label = document.createElement('strong');
        label.textContent = 'Contact: ';
        contact.append(label);
        if (phone && /^\+?[0-9][0-9 ()-]{6,29}$/.test(phone)) {
            const link = document.createElement('a');
            link.href = 'tel:' + phone.replace(/[ ()-]/g, '');
            link.textContent = phone;
            contact.append(link);
        } else {
            contact.append(document.createTextNode('Not listed'));
        }
        return contact;
    }

    function makePopup(facility) {
        const popup = document.createElement('div');
        const title = document.createElement('strong');
        title.textContent = facility.name;
        const type = document.createElement('p');
        type.className = 'mb-1';
        type.textContent = facility.type + (facility.simulated ? ' · SIMULATED' : ' · Verified');
        const address = document.createElement('p');
        address.className = 'mb-1';
        address.textContent = facility.address + ', ' + facility.district;
        popup.append(title, type, address, makeContact(facility.phone));
        const directions = document.createElement('a');
        directions.href = directionsUrl(facility);
        directions.target = '_blank';
        directions.rel = 'noopener noreferrer';
        directions.textContent = 'Get directions';
        popup.append(directions);
        return popup;
    }

    function render() {
        const query = searchInput.value.trim().toLocaleLowerCase();
        const selectedType = typeFilter.value;
        const visibleFacilities = facilities.filter(function (facility) {
            const matchesType = selectedType === '' || facility.type === selectedType;
            const searchable = [
                facility.name,
                facility.address,
                facility.district,
                facility.type,
                facility.phone
            ].join(' ').toLocaleLowerCase();
            return matchesType && (query === '' || searchable.includes(query));
        });
        markers.clearLayers();
        resultList.replaceChildren();
        const bounds = [];

        visibleFacilities.forEach(function (facility) {
            const position = { lat: Number(facility.lat), lng: Number(facility.lng) };
            const point = [position.lat, position.lng];
            bounds.push(point);
            L.circleMarker(point, {
                radius: 8,
                color: facility.simulated ? '#b7791f' : '#16744b',
                fillColor: facility.simulated ? '#f6c453' : '#37a36b',
                fillOpacity: 0.85,
                weight: 2
            }).bindPopup(makePopup(facility)).addTo(markers);

            const card = document.createElement('article');
            card.className = 'border rounded-3 p-3 mb-3';
            const titleRow = document.createElement('div');
            titleRow.className = 'd-flex justify-content-between align-items-start gap-2 mb-2';
            const title = document.createElement('h3');
            title.className = 'h6 mb-0';
            title.textContent = facility.name;
            const badge = document.createElement('span');
            badge.className = 'badge ' + (facility.simulated ? 'text-bg-warning' : 'text-bg-success');
            badge.textContent = facility.simulated ? 'SIMULATED' : 'VERIFIED';
            titleRow.append(title, badge);
            const type = document.createElement('p');
            type.className = 'small fw-semibold text-success mb-2';
            type.textContent = facility.type;
            const address = document.createElement('p');
            address.className = 'small mb-2';
            address.textContent = facility.address + ', ' + facility.district;
            card.append(titleRow, type, address, makeContact(facility.phone));
            if (userLocation !== null) {
                const distance = document.createElement('p');
                distance.className = 'small mb-2';
                distance.textContent = formatDistance(distanceKm(userLocation, position));
                card.append(distance);
            }
            if (facility.verified && facility.source) {
                const source = document.createElement('p');
                source.className = 'small text-secondary mb-2';
                source.textContent = 'Verified source: ' + facility.source;
                card.append(source);
            }
            const directions = document.createElement('a');
            directions.className = 'btn btn-sm btn-outline-success';
            directions.href = directionsUrl(facility);
            directions.target = '_blank';
            directions.rel = 'noopener noreferrer';
            directions.textContent = 'Get directions';
            card.append(directions);
            resultList.append(card);
        });

        resultCount.textContent = visibleFacilities.length + ' location' + (visibleFacilities.length === 1 ? '' : 's');
        if (visibleFacilities.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'text-secondary mb-0';
            empty.textContent = 'No facilities match this search. Try another location or facility type.';
            resultList.append(empty);
        } else if (bounds.length === 1) {
            map.setView(bounds[0], 12);
        } else {
            map.fitBounds(bounds, { padding: [24, 24], maxZoom: 10 });
        }
    }

    searchInput.addEventListener('input', render);
    typeFilter.addEventListener('change', render);
    locationButton.addEventListener('click', function () {
        if (!navigator.geolocation) {
            locationStatus.textContent = 'This browser does not support location access.';
            return;
        }
        locationButton.disabled = true;
        locationStatus.textContent = 'Waiting for location permission...';
        navigator.geolocation.getCurrentPosition(function (position) {
            userLocation = {
                lat: position.coords.latitude,
                lng: position.coords.longitude
            };
            userMarker.clearLayers();
            L.circleMarker([userLocation.lat, userLocation.lng], {
                radius: 9,
                color: '#155eef',
                fillColor: '#84adff',
                fillOpacity: 0.9,
                weight: 2
            }).bindPopup('Your location (kept in this browser)').addTo(userMarker);
            locationStatus.textContent = 'Distances are measured in your browser; your coordinates are not sent to RescueMind.';
            locationButton.disabled = false;
            render();
            map.setView([userLocation.lat, userLocation.lng], 10);
        }, function (error) {
            locationButton.disabled = false;
            locationStatus.textContent = error.code === error.PERMISSION_DENIED
                ? 'Location permission was denied. Search by district or location instead.'
                : 'Your location could not be determined. Search by district or location instead.';
        }, {
            enableHighAccuracy: false,
            maximumAge: 60000,
            timeout: 10000
        });
    });

    render();
}());
