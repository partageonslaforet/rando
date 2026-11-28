/**
 * Fichier: /assets/js/home/filters.js
 * Rôle: Gestion des filtres (période, catégorie, recherche) et de l’état `window.currentFilters`.
 * Utilisation: met à jour les compteurs et déclenche le rendu paginé via EventsAPI.
 * Dépendances: window.EventsAPI, DOM (boutons data-period/data-category, champ recherche).
 */
// État global des filtres (exposé sur window pour accès inter-scripts)
window.currentFilters = window.currentFilters || {
    period: null,
    category: null,
    search: null,
    dateFilter: null
};
const currentFilters = window.currentFilters;
if (!('dateFilter' in currentFilters)) currentFilters.dateFilter = null;

// Plage [debut, fin] incluse pour une cle data-datefilter (bloc temporel fin)
function dateFilterRange(key) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    switch (key) {
        case 'weekend': {
            // Samedi+dimanche du week-end courant (ou prochain en semaine)
            const dow = today.getDay(); // 0=dimanche, 6=samedi
            const sat = new Date(today);
            if (dow === 0) sat.setDate(sat.getDate() - 1);            // dimanche → samedi veille
            else if (dow !== 6) sat.setDate(sat.getDate() + (6 - dow)); // lun–ven → samedi prochain
            const sun = new Date(sat);
            sun.setDate(sun.getDate() + 1);
            return [sat, sun];
        }
        case 'next3m': {
            const end = new Date(today);
            end.setMonth(end.getMonth() + 3);
            return [today, end];
        }
        case 'year':
            return [today, new Date(today.getFullYear(), 11, 31)];
        default: {
            if (typeof key === 'string' && key.startsWith('month:')) {
                const [y, m] = key.slice(6).split('-').map(Number);
                if (y && m) return [new Date(y, m - 1, 1), new Date(y, m, 0)]; // mois entier
            }
            return null;
        }
    }
}

// Parse "YYYY-MM-DD" ou "YYYY-MM-DD HH:MM:SS" — iOS Safari refuse
// new Date('2026-11-29 08:00:00') (Invalid Date) : forcer le format ISO avec 'T'.
function parseEventDate(dateStr) {
    if (!dateStr) return new Date(NaN);
    return new Date(String(dateStr).replace(' ', 'T'));
}

// Chargement des événements depuis l'API
async function loadEvents() {
    try {
        const response = await fetch('/api/events/events-counts.php');
        if (!response.ok) throw new Error(`Erreur HTTP: ${response.status}`);
        const data = await response.json();
        return data.data || [];
    } catch (error) {
        console.error('❌ Erreur lors du chargement des événements:', error);
        return null; // échec réseau/API : distinct d'un résultat vide légitime
    }
}

// Fonction principale de filtrage
async function filterEvents() {
    try {
        const events = await loadEvents();

        // Échec de l'API : ne pas vider la carte ni la liste, garder l'état précédent
        if (!events) return [];

        // 1. D'abord, filtrer par recherche si elle existe
        let filteredEvents = events;
        if (currentFilters.search) {
            // Contexte recherché: activer "À venir" et désactiver catégorie
            currentFilters.period = 'upcoming';
            currentFilters.category = null;
            
            const searchTerm = String(currentFilters.search || '').toLowerCase();
            filteredEvents = events.filter(event => {
                const title = String(event.title || '').toLowerCase();
                const organisation = String(event.organisation || '').toLowerCase();
                const location = String(event.location || '').toLowerCase();
                const venue = String(event.venue || '').toLowerCase();
                const meetingName = String(event.meeting_name || '').toLowerCase();
                const meetingAddress = String(event.meeting_address || '').toLowerCase();
                const meetingCity = String(event.meeting_city || '').toLowerCase();
                return (
                    title.includes(searchTerm)
                    || organisation.includes(searchTerm)
                    || location.includes(searchTerm)
                    || venue.includes(searchTerm)
                    || meetingName.includes(searchTerm)
                    || meetingAddress.includes(searchTerm)
                    || meetingCity.includes(searchTerm)
                );
            });
        }

        // 2. Mettre à jour les compteurs sur l'ensemble des événements (indépendant de la recherche)
        updateCounters(events);
        
        // 3. Mettre à jour les classes actives des filtres (visuel bouton)
        document.querySelectorAll('[data-period]').forEach(button => {
            const isActive = button.dataset.period === currentFilters.period;
            button.classList.toggle('active', isActive);
            button.classList.toggle('btn-primary', isActive);
            button.classList.toggle('btn-light', !isActive);
        });

        document.querySelectorAll('[data-category]').forEach(button => {
            const isActive = button.dataset.category === currentFilters.category;
            button.classList.toggle('active', isActive);
            // Optionnel: refléter visuellement avec Bootstrap
            button.classList.toggle('btn-primary', isActive);
            button.classList.toggle('btn-light', !isActive);
        });

        document.querySelectorAll('[data-datefilter]').forEach(button => {
            const isActive = button.dataset.datefilter === currentFilters.dateFilter;
            button.classList.toggle('active', isActive);
            button.classList.toggle('btn-primary', isActive);
            button.classList.toggle('btn-light', !isActive);
        });
        
        // 4. Appliquer les autres filtres
        filteredEvents = filteredEvents.filter(event => applyFilters(event, currentFilters));
        
        // 5. Pour la carte : mêmes événements mais SANS le critère distance
        //    (les marqueurs hors rayon restent visibles, grisés par map.js)
        const filtersNoDistance = Object.assign({}, currentFilters, { distance: null });
        const eventsForMap = events.filter(event => applyFilters(event, filtersNoDistance));
        
        updateUI(filteredEvents, eventsForMap);
        return filteredEvents;
    } catch (error) {
        console.error('❌ Erreur dans filterEvents:', error);
        return [];
    }
}

// Application des filtres
function applyFilters(event, filters) {
    
    const eventDate = parseEventDate(event.date);
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    // Vérification des filtres
    if (filters.period) {
        const result = (() => {
            switch (filters.period) {
                case 'upcoming':
                    return eventDate >= today;
                case 'today':
                    return eventDate.toDateString() === today.toDateString();
                case 'past':
                    return eventDate < today;
                default:
                    return true;
            }
        })();
        if (!result) return false;
    }

    if (filters.category && filters.category !== 'all') {
        const eventCategories = event.category_ids || (event.category_id ? [event.category_id] : []);
        const result = eventCategories.includes(parseInt(filters.category));
        if (!result) return false;
    }

    // Filtre temporel fin (bloc B) : plage de dates incluse
    if (filters.dateFilter) {
        const range = dateFilterRange(filters.dateFilter);
        if (range) {
            const day = new Date(eventDate.getFullYear(), eventDate.getMonth(), eventDate.getDate());
            if (day < range[0] || day > range[1]) return false;
        }
    }

    if (filters.search) {
        const searchTerm = String(filters.search || '').toLowerCase();
        const title = String(event.title || '').toLowerCase();
        const organisation = String(event.organisation || '').toLowerCase();
        const location = String(event.location || '').toLowerCase();
        const venue = String(event.venue || '').toLowerCase();
        const meetingName = String(event.meeting_name || '').toLowerCase();
        const meetingAddress = String(event.meeting_address || '').toLowerCase();
        const meetingCity = String(event.meeting_city || '').toLowerCase();
        const anyMatch = (
            title.includes(searchTerm)
            || organisation.includes(searchTerm)
            || location.includes(searchTerm)
            || venue.includes(searchTerm)
            || meetingName.includes(searchTerm)
            || meetingAddress.includes(searchTerm)
            || meetingCity.includes(searchTerm)
        );
        if (!anyMatch) return false;
    }

    // Filtre distance : l'événement doit être dans le rayon (liste seulement,
    // les marqueurs hors rayon restent actifs sur la carte — voir updateUI)
    if (filters.distance && window.distanceFilter && typeof window.distanceFilter.eventWithinRadius === 'function') {
        if (!window.distanceFilter.eventWithinRadius(event, filters.distance)) return false;
    }

    return true;
}

// Mise à jour des compteurs
function updateCounters(allEvents) {
    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    
    // 1. Compteurs temporels (basés sur TOUS les événements)
    const temporalCounts = {
        all: allEvents.length,
        upcoming: 0,
        today: 0,
        past: 0
    };

    allEvents.forEach(event => {
        const eventDate = parseEventDate(event.date);
        if (eventDate >= today) temporalCounts.upcoming++;
        if (eventDate.toDateString() === today.toDateString()) temporalCounts.today++;
        if (eventDate < today) temporalCounts.past++;
    });

    // Mise à jour des badges temporels
    document.querySelectorAll('[data-period]').forEach(button => {
        const period = button.dataset.period;
        const badge = button.querySelector('.badge');
        const count = temporalCounts[period] || 0;
        if (badge) badge.textContent = count;
        button.classList.toggle('active', period === currentFilters.period);
        button.classList.toggle('disabled', count === 0);
    });

    // 2. Compteurs de catégories (basés sur les événements de la période sélectionnée)
    const eventsInPeriod = allEvents.filter(event => {
        const eventDate = parseEventDate(event.date);
        switch(currentFilters.period) {
            case 'upcoming': return eventDate >= today;
            case 'today': return eventDate.toDateString() === today.toDateString();
            case 'past': return eventDate < today;
            default: return true;
        }
    });

    const categoryCounts = {
        all: eventsInPeriod.length,
        categories: {}
    };

    eventsInPeriod.forEach(event => {
        const categoryIds = event.category_ids || (event.category_id ? [event.category_id] : []);
        categoryIds.forEach(categoryId => {
            categoryCounts.categories[categoryId] = (categoryCounts.categories[categoryId] || 0) + 1;
        });
    });

    // Mise à jour des badges de catégories
    document.querySelectorAll('[data-category]').forEach(button => {
        const categoryId = button.dataset.category;
        const count = categoryId === 'all' ? categoryCounts.all : (categoryCounts.categories[categoryId] || 0);
        const badge = button.querySelector('.badge');
        if (badge) badge.textContent = count;
        button.classList.toggle('active', categoryId === currentFilters.category);
        button.classList.toggle('disabled', count === 0);
    });

    // 3. Compteurs du filtre temporel fin : scope = période ∩ catégorie
    const eventsForDateFilter = eventsInPeriod.filter(event => {
        if (!currentFilters.category || currentFilters.category === 'all') return true;
        const ids = event.category_ids || (event.category_id ? [event.category_id] : []);
        return ids.includes(parseInt(currentFilters.category));
    });

    document.querySelectorAll('[data-datefilter]').forEach(button => {
        const range = dateFilterRange(button.dataset.datefilter);
        const count = range ? eventsForDateFilter.reduce((n, event) => {
            const d = parseEventDate(event.date);
            const day = new Date(d.getFullYear(), d.getMonth(), d.getDate());
            return n + (day >= range[0] && day <= range[1] ? 1 : 0);
        }, 0) : 0;
        const isActive = button.dataset.datefilter === currentFilters.dateFilter;
        const badge = button.querySelector('.badge');
        if (badge) badge.textContent = count;
        button.classList.toggle('active', isActive);
        // Une pill active reste cliquable pour se désélectionner même à 0
        button.classList.toggle('disabled', count === 0 && !isActive);
    });
}

// Mise à jour de l'interface
// eventsForMap : événements pour la carte (sans critère distance — hors rayon grisés)
async function updateUI(filteredEvents, eventsForMap) {

    // Mémorise le dataset destiné à la carte : si map.js est lazy-chargé
    // après cet updateUI (mobile), initMap repeindra avec ce jeu filtré
    // au lieu du dataset brut (bug 57 marqueurs vs 23).
    window.lastMapEvents = eventsForMap || filteredEvents;

    if (window.mapFunctions && window.mapFunctions.updateMapMarkers) {
        window.mapFunctions.updateMapMarkers(window.lastMapEvents);
    }

    // Rendu de la liste: utiliser l'API paginée avec les filtres courants
    const containerEl = document.getElementById('events-container');
    let perPage = 5;
    try {
        const stored = localStorage.getItem('events_per_page');
        if (stored && !Number.isNaN(parseInt(stored, 10))) {
            perPage = parseInt(stored, 10);
        } else if (containerEl && containerEl.dataset.pageSize) {
            const v = parseInt(containerEl.dataset.pageSize, 10);
            if (!Number.isNaN(v) && v > 0) perPage = v;
        }
    } catch (e) { /* ignore */ }

    const apiFilters = {};
    if (currentFilters.period) apiFilters.period = currentFilters.period;
    if (currentFilters.category && currentFilters.category !== 'all') apiFilters.category = currentFilters.category;
    if (currentFilters.search) apiFilters.search = currentFilters.search;

    // Le filtre distance et le filtre temporel fin n'existent pas côté API : rendu client de la liste filtrée
    if (currentFilters.distance || currentFilters.dateFilter) {
        if (window.eventListFunctions && typeof window.eventListFunctions.updateEventsList === 'function') {
            window.eventListFunctions.updateEventsList(filteredEvents || []);
        }
        return;
    }

    const loadPaged = (page = 1, limit = perPage) => {
        if (!window.EventsAPI || typeof window.EventsAPI.getAllEventsPaged !== 'function') {
            if (window.eventListFunctions && typeof window.eventListFunctions.updateEventsList === 'function') {
                window.eventListFunctions.updateEventsList(filteredEvents);
            }
            return Promise.resolve();
        }
        return window.EventsAPI.getAllEventsPaged(apiFilters, page, limit).then(({ data, pagination }) => {
            if (window.eventListFunctions && typeof window.eventListFunctions.updateEventsList === 'function') {
                window.eventListFunctions.updateEventsList(data || [], pagination && pagination.total);
            }
            if (window.eventListFunctions && typeof window.eventListFunctions.renderPagination === 'function') {
                window.eventListFunctions.renderPagination(pagination, (newPage) => loadPaged(newPage, limit));
            }
            if (window.eventListFunctions && typeof window.eventListFunctions.renderPerPageControl === 'function') {
                window.eventListFunctions.renderPerPageControl(limit, (newPerPage) => {
                    try { localStorage.setItem('events_per_page', String(newPerPage)); } catch (e) {}
                    perPage = newPerPage;
                    loadPaged(1, newPerPage);
                });
            }
        }).catch(err => {
            console.error('❌ Erreur chargement paginé filtré:', err);
            if (window.eventListFunctions && typeof window.eventListFunctions.updateEventsList === 'function') {
                window.eventListFunctions.updateEventsList(filteredEvents || []);
            }
        });
    };

    loadPaged(1, perPage);

    const eventsContainer = document.querySelector('#eventsList');
    if (eventsContainer) {
        try {
            const response = await fetch('/templates/components/events/events-list.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    filters: currentFilters
                })
            });

            if (!response.ok) throw new Error(`HTTP error! status: ${response.status}`);
            const html = await response.text();
            eventsContainer.innerHTML = html;
        } catch (error) {
            console.error('❌ Erreur mise à jour liste:', error);
        }
    }
}

// Gestionnaires d'événements
document.addEventListener('DOMContentLoaded', async () => {
    // Indiquer que les filtres pilotent la liste
    window.__filtersDrivesList = true;
    // 1. Initialisation avec "upcoming" par défaut
    currentFilters.period = 'upcoming';
    await filterEvents();
    
    // 2. Écouteurs pour les filtres temporels
    document.querySelectorAll('[data-period]').forEach(button => {
        button.addEventListener('click', async () => {
            if (button.classList.contains('disabled')) return;
            
            const period = button.dataset.period;
            currentFilters.period = button.dataset.period;
            await filterEvents();
        });
    });

    // 3. Écouteurs pour les filtres de catégories
    document.querySelectorAll('[data-category]').forEach(button => {
        button.addEventListener('click', async () => {
            if (button.classList.contains('disabled')) return;
            
            const category = button.dataset.category;
            currentFilters.category = category === currentFilters.category ? null : category;
            await filterEvents();
        });
    });

    // 3bis. Écouteurs pour le filtre temporel fin (bloc B)
    document.querySelectorAll('[data-datefilter]').forEach(button => {
        button.addEventListener('click', async () => {
            if (button.classList.contains('disabled')) return;
            
            const value = button.dataset.datefilter;
            currentFilters.dateFilter = value === currentFilters.dateFilter ? null : value;
            await filterEvents();
        });
    });

    // 4. Écouteurs pour la recherche
    const searchInput = document.getElementById('searchInput');
    const resetButton = document.querySelector('.reset-button');
    const searchButton = document.getElementById('searchButton');

    // Vérifier que les éléments existent avant d'ajouter les écouteurs
    if (searchInput && resetButton && searchButton) {
        // Fonction de recherche
        const handleSearch = async () => {
            const term = (searchInput.value || '').trim();
            currentFilters.search = term;
            // Forcer le filtre période "À venir" et vider la catégorie + le filtre temporel
            currentFilters.period = 'upcoming';
            currentFilters.category = null;
            currentFilters.dateFilter = null;

            // Lance le filtrage + mise à jour UI (paginée)
            const results = await filterEvents();

            // Afficher un toast avec le nombre total (via pagination de l'API)
            try {
                let total = Array.isArray(results) ? results.length : 0;
                if (window.EventsAPI && typeof window.EventsAPI.getAllEventsPaged === 'function') {
                    const { pagination } = await window.EventsAPI.getAllEventsPaged(
                        { search: term, period: 'upcoming' },
                        1,
                        1
                    );
                    if (pagination && typeof pagination.total === 'number') {
                        total = pagination.total;
                    }
                }
                if (typeof showToast === 'function') {
                    const toastCls = total > 0 ? 'bg-success' : 'bg-danger';
                    showToast(`${total} résultat${total > 1 ? 's' : ''}`, toastCls);
                }
            } catch (e) {
                console.warn('Impossible d’afficher le toast du total', e);
            }

            // Vider le champ de recherche après exécution
            searchInput.value = '';

            // Aller directement à la liste
            const list = document.getElementById('events-container');
            if (list && typeof list.scrollIntoView === 'function') {
                list.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            // Forcer visuellement le filtre "À venir" actif
            document.querySelectorAll('[data-period]').forEach(btn => {
                const is = btn.dataset.period === 'upcoming';
                btn.classList.toggle('active', is);
                btn.classList.toggle('btn-primary', is);
                btn.classList.toggle('btn-light', !is);
            });
        };

        // Recherche sur clic du bouton
        searchButton.addEventListener('click', handleSearch);

        // Recherche sur Enter
        searchInput.addEventListener('keypress', async (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                await handleSearch();
            }
        });

        // Reset de la recherche
        resetButton.addEventListener('click', async () => {
            searchInput.value = '';
            currentFilters.search = null;
            await filterEvents();
        });
    } else {
        console.warn('Éléments de recherche non trouvés dans le DOM');
    }


    // 5. Écouteur pour les clics sur le calendrier
    document.querySelectorAll('.calendar-day.has-events').forEach(day => {
        day.addEventListener('click', async () => {
            // Réinitialiser les autres filtres
            currentFilters.period = null;
            currentFilters.category = null;
            currentFilters.search = null;
            currentFilters.dateFilter = null;
            
            // Définir la date sélectionnée
            currentFilters.selectedDate = day.getAttribute('data-date');
            
            // Réinitialiser le champ de recherche si présent
            const searchInput = document.getElementById('searchInput');
            if (searchInput) {
                searchInput.value = '';
            }
            
            await filterEvents();
        });
    });

    // 6. Premier chargement
    filterEvents();

});

// ============================================================
// Bouton « Filtres » mobile : replie/déplie le panneau de filtres
// (catégories, dates, distance) et la colonne calendrier.
// Affiche aussi les tags des filtres actifs (hors période, déjà
// visible au-dessus) et un bouton de réinitialisation globale.
// ============================================================
document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('.filters-toggle');
    const panel = document.getElementById('filtersPanel');
    const collapsibles = document.querySelectorAll('.filters-collapsible');
    if (!toggle || !panel || !collapsibles.length) return;

    const tagsEl = toggle.querySelector('.filters-tags');
    const resetEl = document.querySelector('.filters-reset');

    toggle.addEventListener('click', () => {
        const open = !panel.classList.contains('open');
        collapsibles.forEach(el => el.classList.toggle('open', open));
        toggle.setAttribute('aria-expanded', String(open));
    });

    // Libellé d'un bouton de filtre sans son badge compteur
    const labelOf = (btn) => {
        const badge = btn.querySelector('.badge');
        return btn.textContent.replace(badge ? badge.textContent : '', '').trim();
    };

    // Tags des filtres actifs : catégories, dates, distance, recherche
    function updateTags() {
        if (!tagsEl) return;
        const labels = [];
        document.querySelectorAll('[data-datefilter].active, [data-category].active:not([data-category="all"])')
            .forEach(btn => labels.push(labelOf(btn)));
        if (currentFilters.search) labels.push('« ' + currentFilters.search + ' »');
        if (currentFilters.distance) labels.push('≤ ' + currentFilters.distance.radius + ' km');
        tagsEl.replaceChildren(...labels.map(t => {
            const s = document.createElement('span');
            s.className = 'filters-tag';
            s.textContent = t;
            return s;
        }));
        // Le bouton reset n'apparaît que si un filtre diffère du défaut
        if (resetEl) {
            resetEl.hidden = labels.length === 0 && currentFilters.period === 'upcoming';
        }
    }

    // Reset global : distance via son bouton dédié (remet aussi le
    // marqueur/cercle carte), puis retour à l'état initial.
    if (resetEl) {
        resetEl.addEventListener('click', () => {
            document.getElementById('distanceClear')?.click();
            const searchInput = document.getElementById('searchInput');
            if (searchInput) searchInput.value = '';
            currentFilters.period = 'upcoming';
            currentFilters.category = 'all';
            currentFilters.dateFilter = null;
            currentFilters.search = null;
            filterEvents();
        });
    }

    // Rafraîchir les tags après chaque filtrage, quelle qu'en soit
    // la source (clics filtres, recherche, slider de distance).
    const origFilterEvents = filterEvents;
    window.filterEvents = async function () {
        const r = await origFilterEvents.apply(this, arguments);
        updateTags();
        return r;
    };
    updateTags();
});