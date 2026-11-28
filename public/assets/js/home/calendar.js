/**
 * Fichier: /assets/js/home/calendar.js
 * Rôle: Initialisation FullCalendar (fr), affichage des badges/jours et interactions dateClick.
 * Utilisation: composant calendrier sur la home.
 * Dépendances: FullCalendar 6, selectDate() exposée par les filtres si présente.
 */
// Initialisation différée : appelée par lazy-mount.js quand le
// calendrier devient visible, ou au DOMContentLoaded si la lib est
// déjà chargée (inclusion directe sans lazy-mount).
function initCalendar() {
    const calendarEl = document.getElementById('calendar');
    // Attention : window.calendar vaut déjà l'élément #calendar
    // (named property) — on vérifie une instance FullCalendar.
    if (!calendarEl || window.calendar instanceof FullCalendar.Calendar) return;
    
    window.calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        locale: 'fr',
        firstDay: 1,
        headerToolbar: {
            left: 'prev',
            center: 'title',
            right: 'next'
        },
        eventDisplay: 'block',
        displayEventTime: false,
        displayEventEnd: false,
        height: 'auto',
        dayHeaderFormat: { weekday: 'short' },
        // Nouvelles options pour gérer les bordures
        borderColor: 'transparent',
        dayCellClassNames: 'no-border',
        dayMaxEvents: true,
        views: {
            dayGrid: {
                dayMaxEventRows: 0,
                fixedWeekCount: false
            }
        },
        eventContent: function(arg) {
            const dayEvents = arg.event.extendedProps.categories.length;
            return { 
                html: `<div class="event-badge">${dayEvents}</div>`
            };
        },
        dateClick: function(info) {
            selectDate(info.dateStr);
        },
        eventClick: function(info) {
            const date = info.event.startStr ? info.event.startStr.split('T')[0] : '';
            if (date) selectDate(date);
            info.jsEvent.preventDefault();
        }
    });
    
    window.calendar.render();

    // Fonction pour filtrer les événements d'une date et mettre à jour la carte/liste
    function selectDate(date) {
        if (!window.allEvents || !window.mapFunctions || !window.eventListFunctions) return;

        const selectedEvents = window.allEvents.filter(event => {
            if (!event.date) return false;
            return event.date.split(' ')[0] === date;
        });

        if (selectedEvents.length > 0) {
            window.mapFunctions.updateMapMarkers(selectedEvents);
            window.eventListFunctions.updateEventsList(selectedEvents);
        }
    }

    // Charger les événements
    if (typeof EventsAPI !== 'undefined') {
        EventsAPI.getAllEvents().then(events => {
            window.allEvents = events;
            // Les marqueurs de carte sont pilotés par filters.js (état filtré)
            // — ne pas les réécrire ici avec le dataset complet.
    
            // Grouper les événements par date
            const eventsByDate = Object.groupBy(events, event => event.date.split(' ')[0]);
    
    
            // Créer les événements du calendrier avec les badges groupés
            const calendarEvents = Object.entries(eventsByDate).map(([date, dayEvents]) => {
                const categories = [...new Set(dayEvents.map(event => event.category))];
                
                return {
                    start: date,
                    categories: categories,
                    allDay: true
                };
            });
    
            window.calendar.removeAllEvents();
            window.calendar.addEventSource(calendarEvents);
        });
    }
}

// Compat : si FullCalendar est déjà chargé (inclusion directe),
// init au DOMContentLoaded comme avant. En mode lazy-mount,
// FullCalendar est absent ici et lazy-mount appellera initCalendar().
document.addEventListener('DOMContentLoaded', function() {
    if (typeof FullCalendar !== 'undefined') initCalendar();
});