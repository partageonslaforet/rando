/**
 * Fichier: /assets/js/events/event-page.js
 * Rôle: Page publique d'un événement — actions de l'organisateur.
 * Utilisation: templates/events/event.php (bouton « Modifier »).
 * Dépendances: Fetch API (/api/events/create_draft_from_event.php).
 */

// Éditer l'événement via un brouillon (formulaire moderne, même flux que my-events.js et l'admin)
async function editEventAsDraft(eventId) {
    try {
        const res = await fetch('/api/events/create_draft_from_event.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ event_id: eventId })
        });
        const data = await res.json();
        if (data && data.success && data.draft_id) {
            window.location.href = '/?create=1&draft_id=' + encodeURIComponent(data.draft_id);
        } else {
            alert((data && data.message) || 'Impossible de préparer la modification.');
        }
    } catch (e) {
        console.error('[event-page] Erreur create_draft_from_event:', e);
        alert('Erreur réseau lors de la préparation de la modification.');
    }
}

window.editEventAsDraft = editEventAsDraft;
