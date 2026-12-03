(function (window) {
    'use strict';

    window.initHireSwipeMap = function (config) {
        const mapEl = document.getElementById(config.mapId);
        const addrInput = document.getElementById(config.addressInputId);
        const latInput = document.getElementById(config.latInputId);
        const lngInput = document.getElementById(config.lngInputId);
        const searchBtn = document.getElementById(config.searchBtnId);
        const locateBtn = document.getElementById(config.locateBtnId);
        const coordsBadge = document.getElementById(config.coordsBadgeId);

        const defaultLat = parseFloat(latInput.value) || 23.0225;
        const defaultLng = parseFloat(lngInput.value) || 72.5714;

        const map = L.map(mapEl).setView([defaultLat, defaultLng], 12);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);

        const marker = L.marker([defaultLat, defaultLng], { draggable: true }).addTo(map);

        function updateCoords(lat, lng, shouldReverseGeocode) {
            const fixedLat = Number(lat).toFixed(7);
            const fixedLng = Number(lng).toFixed(7);
            latInput.value = fixedLat;
            lngInput.value = fixedLng;

            if (coordsBadge) {
                coordsBadge.textContent = `Lat: ${fixedLat}, Lng: ${fixedLng}`;
            }

            if (shouldReverseGeocode) {
                fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${fixedLat}&lon=${fixedLng}`)
                    .then((res) => res.json())
                    .then((data) => {
                        if (data && data.display_name) {
                            addrInput.value = data.display_name;
                        }
                    })
                    .catch(() => {});
            }
        }

        marker.on('dragend', function () {
            const pos = marker.getLatLng();
            updateCoords(pos.lat, pos.lng, true);
        });

        map.on('click', function (e) {
            marker.setLatLng(e.latlng);
            updateCoords(e.latlng.lat, e.latlng.lng, true);
        });

        if (searchBtn) {
            searchBtn.addEventListener('click', function () {
                const query = addrInput.value.trim();
                if (!query) return;

                searchBtn.disabled = true;
                searchBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';

                fetch(`https://nominatim.openstreetmap.org/search?format=json&limit=1&q=${encodeURIComponent(query)}`)
                    .then((res) => res.json())
                    .then((results) => {
                        if (results && results.length > 0) {
                            const lat = parseFloat(results[0].lat);
                            const lng = parseFloat(results[0].lon);
                            map.setView([lat, lng], 14);
                            marker.setLatLng([lat, lng]);
                            addrInput.value = results[0].display_name;
                            updateCoords(lat, lng, false);
                        } else {
                            alert('Location not found. Try a broader city or area name, or click directly on the map.');
                        }
                    })
                    .catch(() => alert('Unable to search map right now. You can click directly on the map to pin your location.'))
                    .finally(() => {
                        searchBtn.disabled = false;
                        searchBtn.innerHTML = '<i class="fa-solid fa-magnifying-glass"></i>';
                    });
            });
        }

        if (locateBtn && navigator.geolocation) {
            locateBtn.addEventListener('click', function () {
                locateBtn.disabled = true;
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        map.setView([lat, lng], 14);
                        marker.setLatLng([lat, lng]);
                        updateCoords(lat, lng, true);
                        locateBtn.disabled = false;
                    },
                    () => {
                        alert('Location access denied. Click on the map or search your address instead.');
                        locateBtn.disabled = false;
                    }
                );
            });
        }

        // Seed coordinates display if pre-populated
        if (latInput.value && lngInput.value) {
            updateCoords(latInput.value, lngInput.value, false);
        }

        return {
            refreshSize: function () {
                setTimeout(() => map.invalidateSize(), 150);
            }
        };
    };
})(window);