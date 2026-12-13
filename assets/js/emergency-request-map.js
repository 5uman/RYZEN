(function () {
    var mapElement = document.getElementById('requestLocationMap');
    var latitudeInput = document.getElementById('latitude');
    var longitudeInput = document.getElementById('longitude');
    var statusElement = document.getElementById('locationStatus');
    var useLocationButton = document.getElementById('useCurrentLocation');

    if (!mapElement || !latitudeInput || !longitudeInput || !statusElement) {
        return;
    }

    if (typeof L === 'undefined') {
        statusElement.textContent = 'The map could not be loaded. Enter the district and a nearby landmark instead.';
        return;
    }

    var map = L.map(mapElement, { scrollWheelZoom: false }).setView([27.7172, 85.3240], 7);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    var marker = null;

    function setLocation(latitude, longitude, zoom) {
        var point = [latitude, longitude];
        if (marker) {
            marker.setLatLng(point);
        } else {
            marker = L.marker(point).addTo(map);
        }

        latitudeInput.value = latitude.toFixed(7);
        longitudeInput.value = longitude.toFixed(7);
        statusElement.textContent = 'Location pin set: ' + latitudeInput.value + ', ' + longitudeInput.value;
        if (zoom) {
            map.setView(point, zoom);
        }
    }

    var initialLatitude = Number(latitudeInput.value);
    var initialLongitude = Number(longitudeInput.value);
    if (latitudeInput.value !== '' && longitudeInput.value !== ''
        && Number.isFinite(initialLatitude) && Number.isFinite(initialLongitude)) {
        setLocation(initialLatitude, initialLongitude, 13);
    }

    map.on('click', function (event) {
        setLocation(event.latlng.lat, event.latlng.lng);
    });

    if (useLocationButton) {
        useLocationButton.addEventListener('click', function () {
            if (!navigator.geolocation) {
                statusElement.textContent = 'Your browser does not support device location. Tap the map to place a pin.';
                return;
            }

            statusElement.textContent = 'Finding your location…';
            navigator.geolocation.getCurrentPosition(
                function (position) {
                    setLocation(position.coords.latitude, position.coords.longitude, 15);
                },
                function (error) {
                    var message = error.code === error.PERMISSION_DENIED
                        ? 'Location permission was denied. Tap the map to place a pin.'
                        : 'Could not get your location. Tap the map to place a pin.';
                    statusElement.textContent = message;
                },
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 60000 }
            );
        });
    }
}());
