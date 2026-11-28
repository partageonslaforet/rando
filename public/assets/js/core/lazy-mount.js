/**
 * Fichier: /assets/js/core/lazy-mount.js
 * Rôle: Chargement différé de la carte (Leaflet + MarkerCluster + map.js)
 *       et du calendrier (FullCalendar + calendar.js) lorsque leurs
 *       conteneurs deviennent visibles, ou à la demande.
 * Dépendances: aucune — expose window.plfLazyMount { map(), calendar() }.
 * Chaque fonction retourne une Promise résolue après chargement + init.
 */
(function () {
    'use strict';

    function loadScript(src, integrity) {
        return new Promise(function (resolve, reject) {
            const s = document.createElement('script');
            s.src = src;
            if (integrity) {
                s.integrity = integrity;
                s.crossOrigin = 'anonymous';
                s.referrerPolicy = 'no-referrer';
            }
            s.onload = resolve;
            s.onerror = function () {
                console.warn('lazy-mount: échec de chargement de ' + src);
                reject(new Error('load failed: ' + src));
            };
            document.body.appendChild(s);
        });
    }

    // --- Carte : Leaflet -> MarkerCluster -> map.js -> initMap() ---
    let mapPromise = null;
    function loadMap() {
        if (!mapPromise) {
            mapPromise = Promise.resolve()
                .then(function () {
                    return loadScript(
                        'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
                        'sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH'
                    );
                })
                .then(function () {
                    return loadScript(
                        'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js',
                        'sha384-eXVCORTRlv4FUUgS/xmOyr66XBVraen8ATNLMESp92FKXLAMiKkerixTiBvXriZr'
                    );
                })
                .then(function () {
                    const v = (window.plfAssetVersions && window.plfAssetVersions.map) || 1;
                    return loadScript('/assets/js/home/map.js?v=' + v);
                })
                .then(function () {
                    if (typeof initMap === 'function') {
                        initMap();
                        if (typeof ensureRichEventsData === 'function') ensureRichEventsData();
                    } else {
                        console.warn('lazy-mount: map.js chargé mais initMap() absent — vider le cache');
                    }
                });
        }
        return mapPromise;
    }

    // --- Calendrier : FullCalendar -> calendar.js -> initCalendar() ---
    let calendarPromise = null;
    function loadCalendar() {
        if (!calendarPromise) {
            calendarPromise = Promise.resolve()
                .then(function () {
                    return loadScript(
                        'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.10/index.global.min.js',
                        'sha384-WfE/vOHqht3KDj6FvpwQUf3UxEPUHoGJ3w1yZ8rhpLWnVigt8HjXL2zXqtcfS7mf'
                    );
                })
                .then(function () {
                    const v = (window.plfAssetVersions && window.plfAssetVersions.calendar) || 1;
                    return loadScript('/assets/js/home/calendar.js?v=' + v);
                })
                .then(function () {
                    if (typeof initCalendar === 'function') {
                        initCalendar();
                    } else {
                        console.warn('lazy-mount: calendar.js chargé mais initCalendar() absent — vider le cache');
                    }
                });
        }
        return calendarPromise;
    }

    window.plfLazyMount = { map: loadMap, calendar: loadCalendar };

    // Observe un conteneur et déclenche le chargement ~200px avant sa visibilité.
    function observe(id, loader) {
        const el = document.getElementById(id);
        if (!el) return;
        if (!('IntersectionObserver' in window)) {
            loader();
            return;
        }
        const observer = new IntersectionObserver(function (entries) {
            if (entries.some(function (e) { return e.isIntersecting; })) {
                observer.disconnect();
                loader();
            }
        }, { rootMargin: '200px' });
        observer.observe(el);
    }

    document.addEventListener('DOMContentLoaded', function () {
        observe('map', loadMap);
        observe('calendar', loadCalendar);
    });
})();
