/**
 * Fichier: /assets/js/user/profile.js
 * Rôle: Gestion des formulaires profil utilisateur/organisateur (update, email, logo, mot de passe).
 * Utilisation: /pages/user/profile.php.
 * Dépendances: Fetch API (/api/user-profil/*, /api/organization-profil/*), DOM (#profileForm...).
 */

document.addEventListener('DOMContentLoaded', function() {
    // Gestion du formulaire de profil
    const profileForm = document.getElementById('profileForm');
    if (profileForm) {
        profileForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            
            const formData = {
                name: document.getElementById('name').value.trim(),
                email: document.getElementById('email').value.trim()
            };
            
            if (!formData.name || !formData.email) {
                alert('Le nom d\'utilisateur et l\'email sont requis');
                submitBtn.disabled = false;
                return;
            }
            
            fetch('/api/user-profil/update.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(formData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert(data.message || 'Une erreur est survenue');
                    submitBtn.disabled = false;
                }
            })
            .catch(error => {
                console.error('Erreur:', error);
                alert('Une erreur est survenue');
                submitBtn.disabled = false;
            });
        });
    }

    // Gestion du formulaire de mot de passe
    const passwordForm = document.getElementById('passwordForm');
    if (passwordForm) {
        passwordForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            
            const formData = {
                currentPassword: document.getElementById('currentPassword').value,
                newPassword: document.getElementById('newPassword').value
            };
            
            if (!formData.currentPassword || !formData.newPassword) {
                alert('Tous les champs sont requis');
                submitBtn.disabled = false;
                return;
            }
            
            if (formData.newPassword.length < 8) {
                alert('Le nouveau mot de passe doit contenir au moins 8 caractères');
                submitBtn.disabled = false;
                return;
            }
            
            fetch('/api/user-profil/change-password.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(formData)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message);
                    this.reset();
                } else {
                    alert(data.message || 'Une erreur est survenue');
                }
                submitBtn.disabled = false;
            })
            .catch(error => {
                console.error('Erreur:', error);
                alert('Une erreur est survenue');
                submitBtn.disabled = false;
            });
        });
    }

    // Gestion du formulaire organisateur
    const organizerForm = document.getElementById('organizerProfileForm');
    if (organizerForm) {

        // Logique de la modale partagée (page profil + wizard création d'événement)
        window.OrganizerModal?.init({
            onSuccess: function () {
                window.location.href = window.location.pathname + '?tab=organizer';
            }
        });

        // Gestion de la suppression des profils
        document.querySelectorAll('.delete-profile').forEach(button => {
            button.addEventListener('click', async function(e) {
                e.preventDefault();
                const profileId = this.getAttribute('data-profile-id');

                if (!profileId) {
                    console.error('[Delete] ID du profil manquant');
                    alert('Erreur: Impossible d\'identifier le profil à supprimer');
                    return;
                }

                if (!confirm('Êtes-vous sûr de vouloir supprimer ce profil ?')) {
                    return;
                }

                try {
                    const response = await fetch('/api/organization-profil/delete_profile.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({ profile_id: profileId })
                    });

                    const text = await response.text();

                    let data;
                    try {
                        data = text ? JSON.parse(text) : {};
                    } catch (e) {
                        console.error('[Delete] Erreur de parsing JSON:', e);
                        throw new Error('Erreur lors de la communication avec le serveur');
                    }

                    if (!response.ok || !data.success) {
                        throw new Error(data.message || 'Une erreur est survenue lors de la suppression');
                    }

                    window.location.href = window.location.pathname + '?tab=organizer';
                } catch (error) {
                    console.error('[Delete] Erreur lors de la suppression:', error);
                    alert(error.message || 'Une erreur est survenue lors de la suppression du profil');
                }
            });
        });

        // Auto-ouverture de la modale depuis les CTA d'incitation (?tab=organizer&new=1)
        try {
            const url = new URL(window.location.href);
            if (url.searchParams.get('new') === '1' && url.searchParams.get('tab') === 'organizer') {
                window.OrganizerModal.open();
            }
        } catch (_) { /* URL non parsable ou bootstrap absent : ignorer */ }
    }
});
