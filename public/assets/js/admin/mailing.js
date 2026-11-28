/**
 * localisation: public/assets/js/admin/mailing.js
 * Role: Module publipostage admin — carnet de contacts en popup
 *       (toggle/désinscrire/supprimer) et campagne d'envoi.
 * Pattern identique à sponsors.js — fetch JSON, rechargement via #section.
 */
document.addEventListener('DOMContentLoaded', function() {
    'use strict';

    function backToContacts() {
        const url = new URL(window.location.href);
        url.hash = 'section-mailing-contacts';
        window.location.href = url.toString();
        window.location.reload();
    }

    function backToCampaign() {
        const url = new URL(window.location.href);
        url.hash = 'section-mailing-campaign';
        window.location.href = url.toString();
        window.location.reload();
    }

    const CAMPAIGNS = {};
    (window.MAILING_CAMPAIGNS || []).forEach(function(c) { CAMPAIGNS[c.id] = c; });

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    // Nombre de contacts réellement cochés — toutes pages confondues, dédupliqué
    // par data-id car un contact présent dans 2 listes a 2 lignes (même data-id)
    function activeCount() {
        const ids = new Set();
        document.querySelectorAll('#mailingContactsBody .toggle-mailing:checked').forEach(function(cb) {
            ids.add(cb.dataset.id);
        });
        return ids.size;
    }

    // Synchronise les toggles jumeaux d'un même contact (lignes par appartenance)
    function syncTwinToggles(id, checked) {
        document.querySelectorAll('.toggle-mailing[data-id="' + id + '"]').forEach(function(cb) {
            cb.checked = checked;
        });
    }

    // ==================== Popups plein écran (carnet + rappels) ====================

    // nav-target → modale : la section ne garde qu'un bouton « Ouvrir » en fallback
    const popupMap = {
        'section-mailing-contacts':  'mailingTableModal',
        'section-mailing-reminders': 'calRemindModal'
    };
    const openBtns = {
        mailingOpenTable: 'mailingTableModal',
        calRemindOpen:    'calRemindModal'
    };
    // Dernière section « normale » visitée : fermeture d'un popup → retour dessus
    let lastTarget = 'section-events';

    const openPopup  = function(id) { const m = document.getElementById(id); if (m) m.classList.remove('d-none'); };
    const closePopup = function(id) { const m = document.getElementById(id); if (m) m.classList.add('d-none'); };
    const closeAllPopups = function() { Object.keys(popupMap).forEach(function(t) { closePopup(popupMap[t]); }); };

    // Clic sidebar : section-popup → ouvre sa modale ; autre section → mémorise + ferme tout
    document.querySelectorAll('.dash-sidenav .nav-link[data-target]').forEach(function(link) {
        link.addEventListener('click', function() {
            const t = link.getAttribute('data-target');
            if (popupMap[t]) {
                closeAllPopups();
                openPopup(popupMap[t]);
            } else {
                lastTarget = t;
                closeAllPopups();
            }
        });
    });

    // Réouverture après reload quand le hash pointe une section-popup
    if (popupMap[window.location.hash.slice(1)]) {
        openPopup(popupMap[window.location.hash.slice(1)]);
    }

    // Boutons « Ouvrir » des sections hôtes (fallback si JS/lien cassé)
    Object.keys(openBtns).forEach(function(btnId) {
        const b = document.getElementById(btnId);
        if (b) b.addEventListener('click', function() { openPopup(openBtns[btnId]); });
    });

    // Fermeture popup (✕ ou clic fond) → retour à la dernière section normale
    Object.keys(popupMap).forEach(function(navTarget) {
        const modal = document.getElementById(popupMap[navTarget]);
        if (!modal) return;
        const closeAndBack = function() {
            closePopup(popupMap[navTarget]);
            const sec = document.getElementById(navTarget);
            if (sec && !sec.classList.contains('d-none')) {
                const back = document.querySelector('.dash-sidenav .nav-link[data-target="' + lastTarget + '"]');
                if (back) back.click();
            }
        };
        const closeBtn = modal.querySelector('.btn-close');
        if (closeBtn) closeBtn.addEventListener('click', closeAndBack);
        modal.addEventListener('click', function(e) { if (e.target === modal) closeAndBack(); });
    });

    // ==================== Contacts : toggle + suppression ====================

    document.querySelectorAll('.toggle-mailing').forEach(toggle => {
        toggle.addEventListener('change', async function() {
            const active = this.checked;
            try {
                const response = await fetch('/api/admin/mailing/toggle.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: this.dataset.id, active: active })
                });
                const data = await response.json();
                if (!data.success) {
                    this.checked = !active;
                    alert(data.message || 'Une erreur est survenue');
                } else {
                    syncTwinToggles(this.dataset.id, active);
                    window.MAILING_ACTIVE_COUNT = activeCount();
                }
            } catch (error) {
                console.error('Erreur:', error);
                this.checked = !active;
                alert('Une erreur est survenue');
            }
        });
    });

    document.querySelectorAll('.delete-mailing').forEach(button => {
        button.addEventListener('click', async function() {
            if (!confirm('Supprimer ce contact ?')) return;
            try {
                const response = await fetch('/api/admin/mailing/delete.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: this.dataset.id })
                });
                const data = await response.json();
                if (data.success) {
                    backToContacts();
                } else {
                    alert(data.message || 'Une erreur est survenue');
                }
            } catch (error) {
                console.error('Erreur:', error);
                alert('Une erreur est survenue');
            }
        });
    });

    // ==================== Contacts : pagination ====================

    const contactsBody = document.getElementById('mailingContactsBody');
    const contactsPager = document.getElementById('mailingContactsPager');
    if (contactsBody && contactsPager) {
        let pageSize = 25;
        let currentPage = 1;
        let sourceFilter = '';
        let sentFilter = '';
        const pageSizeSel = document.getElementById('mailingPageSize');
        if (pageSizeSel) {
            pageSizeSel.addEventListener('change', function() {
                pageSize = parseInt(this.value, 10) || 25;
                showPage(1);
            });
        }
        const sourceFilterSel = document.getElementById('mailingSourceFilter');
        if (sourceFilterSel) {
            sourceFilterSel.addEventListener('change', function() {
                sourceFilter = this.value;
                showPage(1);
            });
        }
        const sentFilterSel = document.getElementById('mailingSentFilter');
        if (sentFilterSel) {
            sentFilterSel.addEventListener('change', function() {
                sentFilter = this.value;
                showPage(1);
            });
        }
        // Recherche par colonne : les inputs d'en-tête filtrent sur data-sort-value des cellules
        const colFilters = {};
        const contactsTable = contactsBody.closest('table');
        if (contactsTable) {
            contactsTable.querySelectorAll('input.col-search').forEach(function(inp) {
                colFilters[inp.dataset.col] = '';
                inp.addEventListener('input', function() {
                    colFilters[this.dataset.col] = this.value.trim().toLowerCase();
                    showPage(1);
                });
            });
        }
        function matchesFilter(r) {
            if (sourceFilter && (r.dataset.sources || '').split(' ').indexOf(sourceFilter) === -1) return false;
            if (sentFilter === 'never' && r.dataset.lastSent) return false;
            if (sentFilter === 'sent' && !r.dataset.lastSent) return false;
            for (const col in colFilters) {
                const q = colFilters[col];
                if (!q) continue;
                const td = r.children[col];
                if (!td) return false;
                const v = (td.getAttribute('data-sort-value') || td.textContent || '').toLowerCase();
                if (v.indexOf(q) === -1) return false;
            }
            return true;
        }
        function filteredRows() {
            return dataRows.filter(matchesFilter);
        }
        // Lignes de données (exclut la ligne "Aucun contact" à colspan)
        const dataRows = Array.from(contactsBody.querySelectorAll('tr')).filter(function(r) {
            return !r.querySelector('td[colspan]');
        });
        // Ids uniques cochés DANS le périmètre filtré — c'est la vraie sélection d'envoi
        function filteredCheckedIds() {
            const ids = new Set();
            filteredRows().forEach(function(r) {
                const cb = r.querySelector('.toggle-mailing');
                if (cb && cb.checked) ids.add(parseInt(cb.dataset.id, 10));
            });
            return Array.from(ids).filter(function(i) { return i > 0; });
        }
        window.MAILING_FILTERED_CHECKED = filteredCheckedIds;

        function pageCount() {
            return Math.max(1, Math.ceil(filteredRows().length / pageSize));
        }

        const rowsTotalSpan = document.getElementById('mailingRowsTotal');
        const uniqueCountSpan = document.getElementById('mailingUniqueCount');
        const activeCountSpan = document.getElementById('mailingActiveCount');
        function updateHeaderCounts() {
            const fr = filteredRows();
            if (rowsTotalSpan) rowsTotalSpan.textContent = fr.length;
            if (uniqueCountSpan) {
                const ids = new Set();
                fr.forEach(function(r) {
                    const cb = r.querySelector('.toggle-mailing');
                    if (cb) ids.add(cb.dataset.id);
                });
                uniqueCountSpan.textContent = ids.size;
            }
            if (activeCountSpan) activeCountSpan.textContent = filteredCheckedIds().length;
        }
        function renderPager() {
            const pages = pageCount();
            if (pages <= 1) {
                contactsPager.replaceChildren();
                return;
            }
            const rowCount = filteredRows().length;
            const from = rowCount ? (currentPage - 1) * pageSize + 1 : 0;
            const to = Math.min(currentPage * pageSize, rowCount);

            const pg = function(label, page, cls, disabled) {
                return '<button type="button" class="pg' + (cls ? ' ' + cls : '') + '" data-page="' + page + '"' +
                    (disabled ? ' disabled' : '') + '>' + label + '</button>';
            };
            const dots = '<span class="pg-dots">…</span>';

            let btns = pg('&lsaquo;', currentPage - 1, '', currentPage <= 1);
            // Numéros : tout si ≤ 10 pages, sinon fenêtre autour de la page courante
            let start = 1, end = pages;
            if (pages > 10) {
                start = Math.max(1, Math.min(currentPage - 2, pages - 4));
                end = Math.min(pages, start + 4);
                btns += pg('1', 1, currentPage === 1 ? 'active' : '');
                if (start > 2) btns += dots;
            }
            for (let p = start; p <= end; p++) {
                if (pages > 10 && (p === 1 || p === pages)) continue;
                btns += pg(String(p), p, p === currentPage ? 'active' : '');
            }
            if (pages > 10) {
                if (end < pages - 1) btns += dots;
                btns += pg(String(pages), pages, currentPage === pages ? 'active' : '');
            }
            btns += pg('&rsaquo;', currentPage + 1, '', currentPage >= pages);

            contactsPager.innerHTML =
                '<div class="mailing-pager">' +
                    '<span class="mailing-pager-info">' + from + '–' + to + ' / ' + rowCount + ' contacts</span>' +
                    '<span class="mailing-pager-pages">' + btns + '</span>' +
                '</div>';
            contactsPager.querySelectorAll('[data-page]').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    showPage(parseInt(this.dataset.page, 10));
                });
            });
        }

        function showPage(page) {
            const pages = pageCount();
            currentPage = Math.max(1, Math.min(page, pages));
            const from = (currentPage - 1) * pageSize;
            const to = from + pageSize;
            // Relit l'ordre courant du DOM → cohérent après un tri des colonnes
            // idx ne compte que les lignes correspondant au filtre de liste
            let idx = 0;
            Array.from(contactsBody.querySelectorAll('tr')).forEach(function(r) {
                if (r.querySelector('td[colspan]')) return;
                const match = matchesFilter(r);
                r.classList.toggle('d-none', !match || idx < from || idx >= to);
                // Zébrage recalculé sur les lignes filtrées (nth-child comptait les lignes masquées)
                r.classList.toggle('zebra-odd', match && idx % 2 === 1);
                if (match) idx++;
            });
            renderPager();
            updateHeaderCounts();
        }

        // Ré-applique la visibilité après un tri (sponsor-stats.js réordonne les <tr>)
        contactsBody.closest('table').querySelectorAll('th[data-sort]').forEach(function(th) {
            th.addEventListener('click', function() { showPage(currentPage); });
        });

        // ---- Tout cocher / décocher le périmètre FILTRÉ, toutes pages (colonne Sélection) ----
        const checkAllAbonne = document.getElementById('checkAllAbonne');
        function allToggles() {
            return dataRows.filter(matchesFilter)
                .map(function(r) { return r.querySelector('.toggle-mailing'); }).filter(Boolean);
        }
        function syncCheckAll() {
            updateHeaderCounts();
            if (!checkAllAbonne) return;
            const t = allToggles();
            const on = t.filter(function(cb) { return cb.checked; }).length;
            checkAllAbonne.checked = t.length > 0 && on === t.length;
            checkAllAbonne.indeterminate = on > 0 && on < t.length;
        }
        if (checkAllAbonne) {
            checkAllAbonne.addEventListener('click', function(e) { e.stopPropagation(); }); // ne pas trier
            checkAllAbonne.addEventListener('change', async function() {
                const t = allToggles();
                const active = this.checked;
                const ids = Array.from(new Set(t.map(function(cb) { return parseInt(cb.dataset.id, 10); }).filter(Boolean)));
                if (!ids.length) return;
                checkAllAbonne.disabled = true;
                try {
                    const response = await fetch('/api/admin/mailing/toggle.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ ids: ids, active: active })
                    });
                    const data = await response.json();
                    if (data.success) {
                        t.forEach(function(cb) { cb.checked = active; });
                        window.MAILING_ACTIVE_COUNT = activeCount();
                    } else {
                        checkAllAbonne.checked = !active;
                        console.error('[mailing] échec batch toggle:', data.message);
                        alert(data.message || 'Une erreur est survenue');
                    }
                } catch (error) {
                    console.error('Erreur:', error);
                    checkAllAbonne.checked = !active;
                    alert('Erreur de communication avec le serveur');
                } finally {
                    checkAllAbonne.disabled = false;
                    syncCheckAll();
                }
            });
        }
        // Sync du header quand un toggle individuel change OU quand la page change
        contactsBody.addEventListener('change', function(e) {
            if (e.target.classList.contains('toggle-mailing')) syncCheckAll();
        });
        contactsPager.addEventListener('click', function() { setTimeout(syncCheckAll, 0); });
        contactsBody.closest('table').querySelectorAll('th[data-sort]').forEach(function(th) {
            th.addEventListener('click', function() { setTimeout(syncCheckAll, 0); });
        });
        setTimeout(syncCheckAll, 0);

        showPage(1);
    }

    // ==================== Prévisualisation email ====================

    // Contact témoin : radio coché dans la liste (0 = données factices)
    let previewContactId = 0;
    document.querySelectorAll('.preview-contact').forEach(function(rb) {
        rb.addEventListener('change', function() {
            previewContactId = parseInt(rb.dataset.id, 10) || 0;
        });
    });

    const previewModal = document.getElementById('mailingPreviewModal');
    const previewFrame = document.getElementById('mailingPreviewFrame');
    const previewInfo  = document.getElementById('mailingPreviewInfo');

    /** Ouvre la modale d'aperçu avec l'email rendu (subject/body bruts, contact_id = témoin). */
    async function openMailPreview(subject, body, contactId) {
        if (!previewModal) return;
        if (!subject || !body) {
            alert('Objet et message requis pour l\'aperçu');
            return;
        }
        previewFrame.srcdoc = '';
        previewInfo.textContent = 'chargement…';
        previewModal.classList.remove('d-none');
        try {
            const response = await fetch('/api/admin/mailing/preview.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ subject: subject, body: body, contact_id: contactId || 0 })
            });
            const data = await response.json();
            if (data.success) {
                previewFrame.srcdoc = data.data.html;
                previewInfo.textContent = '— Objet : ' + data.data.subject;
            } else {
                previewModal.classList.add('d-none');
                alert(data.message || 'Aperçu impossible');
            }
        } catch (error) {
            console.error('Erreur:', error);
            previewModal.classList.add('d-none');
            alert('Erreur de communication avec le serveur');
        }
    }

    if (previewModal) {
        const closePreview = function() { previewModal.classList.add('d-none'); };
        document.getElementById('mailingPreviewClose').addEventListener('click', closePreview);
        previewModal.addEventListener('click', function(e) {
            if (e.target === previewModal) closePreview();
        });
    }

    // ==================== Modale : campagne (création + édition) ====================

    let openCampaignModal = function() {};
    const campaignModal = document.getElementById('campaignModal');
    if (campaignModal) {
        const modalId = document.getElementById('campaignModalId');
        const modalTitle = document.getElementById('campaignModalTitle');
        const modalSubject = document.getElementById('campaignModalSubject');
        const modalBody = document.getElementById('campaignModalBody');
        const modalSource = document.getElementById('campaignModalSource');
        const modalSendTo = document.getElementById('campaignModalSendTo');
        const modalResult = document.getElementById('campaignModalResult');
        const modalSave = document.getElementById('campaignModalSave');
        const modalSend = document.getElementById('campaignModalSendBtn');
        const modalSendToBlock = document.getElementById('campaignModalSendToBlock');
        const modalTargetHint = document.getElementById('campaignModalTargetHint');

        const MODE_CONTACTS = '__contacts__';
        const MODE_MANUAL = '__manual__';

        function targetMode() {
            return modalSource ? modalSource.value : '';
        }

        // Affiche le champ adresses en mode manuel + aide contextuelle de la cible
        function refreshTargetUI() {
            const mode = targetMode();
            if (modalSendToBlock) modalSendToBlock.classList.toggle('d-none', mode !== MODE_MANUAL);
            if (!modalTargetHint) return;
            if (mode === MODE_CONTACTS) {
                const n = window.MAILING_FILTERED_CHECKED ? window.MAILING_FILTERED_CHECKED().length : 0;
                modalTargetHint.textContent = n + ' contact(s) coché(s) dans le carnet recevront cet email.';
            } else if (mode === MODE_MANUAL) {
                modalTargetHint.textContent = 'Saisissez une ou plusieurs adresses email ci-dessous.';
            } else if (mode === '') {
                modalTargetHint.textContent = 'Tous les contacts actifs du carnet recevront cet email.';
            } else {
                modalTargetHint.innerHTML = 'Provenance <code>' + esc(mode) + '</code> — les inscrits du site sont exclus.';
            }
        }
        if (modalSource) modalSource.addEventListener('change', refreshTargetUI);

        let sendCloseTimer = null;
        function closeCampaignModal() {
            if (sendCloseTimer) { clearTimeout(sendCloseTimer); sendCloseTimer = null; }
            campaignModal.classList.add('d-none');
            modalResult.classList.add('d-none');
        }

        // c = null → nouvelle campagne ; objet campagne → édition pré-remplie
        openCampaignModal = function(c) {
            modalId.value = c ? c.id : '0';
            modalTitle.textContent = c ? 'Modifier la campagne' : 'Nouvelle campagne';
            modalSubject.value = c ? c.subject : '';
            modalBody.value = c ? c.body : '';
            if (sendCloseTimer) { clearTimeout(sendCloseTimer); sendCloseTimer = null; }
            if (modalSource) modalSource.value = c ? (c.source || '') : MODE_CONTACTS;
            refreshTargetUI();
            modalResult.classList.add('d-none');
            campaignModal.classList.remove('d-none');
            modalSubject.focus();
        };

        const newBtn = document.getElementById('campaignNewBtn');
        if (newBtn) {
            newBtn.addEventListener('click', function() { openCampaignModal(null); });
        }

        document.getElementById('campaignModalClose').addEventListener('click', closeCampaignModal);
        document.getElementById('campaignModalCancel').addEventListener('click', closeCampaignModal);
        campaignModal.addEventListener('click', function(e) {
            if (e.target === campaignModal) closeCampaignModal();
        });

        modalSave.addEventListener('click', async function() {
            const subject = modalSubject.value.trim();
            const body = modalBody.value.trim();
            if (!subject || !body) {
                modalResult.textContent = 'Objet et message requis';
                modalResult.classList.remove('d-none', 'alert-success');
                modalResult.classList.add('alert-danger');
                return;
            }
            modalSave.disabled = true;
            try {
                const response = await fetch('/api/admin/mailing/campaigns.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'save', id: parseInt(modalId.value, 10), subject, body,
                        source: (targetMode() === MODE_CONTACTS || targetMode() === MODE_MANUAL) ? '' : targetMode() })
                });
                const data = await response.json();
                if (data.success) {
                    backToCampaign();
                } else {
                    modalResult.textContent = data.message || 'Une erreur est survenue';
                    modalResult.classList.remove('d-none', 'alert-success');
                    modalResult.classList.add('alert-danger');
                }
            } catch (error) {
                console.error('Erreur:', error);
                modalResult.textContent = 'Erreur de communication avec le serveur';
                modalResult.classList.remove('d-none', 'alert-success');
                modalResult.classList.add('alert-danger');
            } finally {
                modalSave.disabled = false;
            }
        });

        document.getElementById('campaignModalPreview').addEventListener('click', function() {
            openMailPreview(modalSubject.value.trim(), modalBody.value.trim(), previewContactId);
        });

        modalSend.addEventListener('click', async function() {
            const subject = modalSubject.value.trim();
            const body = modalBody.value.trim();
            const mode = targetMode();
            const showErr = function(msg) {
                modalResult.textContent = msg;
                modalResult.classList.remove('d-none', 'alert-success');
                modalResult.classList.add('alert-danger');
            };
            if (!subject || !body) {
                showErr('Objet et message requis');
                return;
            }

            // Résolution de la cible : adresses manuelles / contacts cochés / source
            const payload = { subject: subject, body: body, campaign_id: parseInt(modalId.value, 10) || 0 };
            if (mode === MODE_MANUAL) {
                const toList = modalSendTo.value.split(/[,\s;]+/)
                    .map(function(a) { return a.trim(); })
                    .filter(Boolean);
                if (!toList.length) {
                    showErr('Au moins un destinataire requis');
                    return;
                }
                payload.send_to = toList;
            } else if (mode === MODE_CONTACTS) {
                const ids = window.MAILING_FILTERED_CHECKED ? window.MAILING_FILTERED_CHECKED() : [];
                if (!ids.length) {
                    showErr('Aucun contact coché dans le carnet');
                    return;
                }
                payload.ids = ids;
                payload.source = '';
                if (!(await askSendConfirm(subject, ids.length, 'Envoi limité aux contacts cochés dans le carnet.'))) return;
            } else {
                payload.source = mode;
                let count = 0;
                try {
                    const res = await fetch('/api/admin/mailing/count.php' + (mode ? '?source=' + encodeURIComponent(mode) : ''));
                    const d = await res.json();
                    if (d && d.success && d.data && typeof d.data.count === 'number') count = d.data.count;
                } catch (e) { /* garde le fallback DOM */ }
                if (!count) count = activeCount();
                if (!count) {
                    showErr('Aucun destinataire pour cette cible');
                    return;
                }
                if (!(await askSendConfirm(subject, count, ''))) return;
            }

            modalSend.disabled = true;
            try {
                const response = await fetch('/api/admin/mailing/send.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await response.json();
                const results = data && data.data && data.data.results;
                if (data.success) {
                    // Succès : message affiché 5 s, puis la modale se ferme automatiquement
                    modalResult.innerHTML = results && results.length
                        ? '<strong>' + esc(data.message) + '</strong>' +
                          '<ul class="mb-0 mt-2" style="max-height:200px;overflow:auto">' +
                          results.map(function(r) {
                              return '<li class="' + (r.ok ? 'text-success' : 'text-danger') + '">' +
                                  esc(r.email) + (r.ok ? ' — envoyé' : ' — ' + esc(r.error || 'échec')) + '</li>';
                          }).join('') + '</ul>'
                        : esc(data.message || 'Envoi terminé');
                    modalResult.classList.remove('d-none', 'alert-danger');
                    modalResult.classList.add('alert-success');
                    sendCloseTimer = setTimeout(closeCampaignModal, 5000);
                } else {
                    modalResult.textContent = data && data.message ? data.message : 'Une erreur est survenue';
                    modalResult.classList.remove('d-none', 'alert-success');
                    modalResult.classList.add('alert-danger');
                }
            } catch (error) {
                console.error('Erreur:', error);
                modalResult.textContent = 'Erreur de communication avec le serveur';
                modalResult.classList.remove('d-none', 'alert-success');
                modalResult.classList.add('alert-danger');
            } finally {
                modalSend.disabled = false;
            }
        });
    }

    document.querySelectorAll('.campaign-edit').forEach(button => {
        button.addEventListener('click', function() {
            const c = CAMPAIGNS[this.dataset.id];
            if (c) openCampaignModal(c);
        });
    });

    // ==================== Rappels organisateurs (calendrier 2027) ====================

    const calRemindCard = document.getElementById('calRemindCard');
    if (calRemindCard) {
        const remindAll    = document.getElementById('calRemindAll');
        const remindSend   = document.getElementById('calRemindSend');
        const remindCount  = document.getElementById('calRemindCount');
        const remindResult = document.getElementById('calRemindResult');
        const remindSubj   = document.getElementById('calRemindSubject');
        const remindBody   = document.getElementById('calRemindBody');
        const cbs = function() {
            return Array.from(calRemindCard.querySelectorAll('.cal-remind-cb'));
        };
        function refreshRemindCount() {
            if (remindCount) remindCount.textContent = cbs().filter(function(cb) { return cb.checked; }).length;
        }
        if (remindAll) {
            remindAll.addEventListener('change', function() {
                cbs().forEach(function(cb) { cb.checked = remindAll.checked; });
                refreshRemindCount();
            });
        }
        cbs().forEach(function(cb) { cb.addEventListener('change', refreshRemindCount); });
        refreshRemindCount();

        async function postReminders(ids, campaignId) {
            const response = await fetch('/api/admin/mailing/remind_cal2027.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ids: ids, campaign_id: campaignId })
            });
            return await response.json();
        }
        function showRemindResult(data) {
            if (data && data.data && data.data.results) {
                remindResult.innerHTML = '<strong>' + esc(data.message) + '</strong>' +
                    '<ul class="mb-0 mt-2" style="max-height:200px;overflow:auto">' +
                    data.data.results.map(function(r) {
                        return '<li class="' + (r.ok ? 'text-success' : 'text-danger') + '">' + esc(r.email) + ' — ' + esc(r.event_date || '') + '</li>';
                    }).join('') + '</ul>';
                remindResult.classList.remove('d-none', 'alert-danger');
                remindResult.classList.add('alert-success');
            } else {
                remindResult.textContent = data ? data.message : 'Erreur inconnue';
                remindResult.classList.remove('d-none', 'alert-success');
                remindResult.classList.add('alert-danger');
            }
        }
        // Badge « ✉ jj/mm » sur les lignes dont le rappel est parti (results[].ok + id)
        function markReminded(results) {
            const okIds = new Set((results || []).filter(function(r) { return r.ok; }).map(function(r) { return String(r.id); }));
            if (!okIds.size) return;
            const d = new Date();
            const dd = String(d.getDate()).padStart(2, '0') + '/' + String(d.getMonth() + 1).padStart(2, '0');
            cbs().forEach(function(cb) {
                if (!okIds.has(cb.dataset.id)) return;
                cb.checked = false;
                const tr = cb.closest('tr');
                const cell = tr ? tr.querySelector('.rappel-cell') : null;
                if (cell) cell.innerHTML = '<span class="badge bg-success">✉ ' + dd + '</span>';
            });
            refreshRemindCount();
        }
        function remindCampaignId() {
            const cid = remindCamp ? parseInt(remindCamp.value, 10) || 0 : 0;
            if (!cid) alert('Choisis une campagne (objet + message)');
            return cid;
        }
        async function runRemind(ids, campaignId, btn) {
            btn.disabled = true;
            try {
                const data = await postReminders(ids, campaignId);
                showRemindResult(data);
                markReminded(data && data.data ? data.data.results : null);
            } catch (error) {
                console.error('Erreur:', error);
                remindResult.textContent = 'Erreur de communication avec le serveur';
                remindResult.classList.remove('d-none', 'alert-success');
                remindResult.classList.add('alert-danger');
            } finally {
                btn.disabled = false;
            }
        }

        if (remindSend) remindSend.addEventListener('click', function() {
            const ids = cbs().filter(function(cb) { return cb.checked; }).map(function(cb) { return parseInt(cb.dataset.id, 10); });
            if (!ids.length) { alert('Aucun événement sélectionné'); return; }
            const cid = remindCampaignId();
            if (!cid) return;
            if (!confirm('Envoyer un rappel aux organisateurs de ' + ids.length + ' événement(s) ?')) return;
            runRemind(ids, cid, remindSend);
        });
        // Envoi unitaire par ligne (colonne Actions)
        calRemindCard.querySelectorAll('.cal-remind-one').forEach(function(b) {
            b.addEventListener('click', function() {
                const id = parseInt(b.dataset.id, 10);
                const cid = remindCampaignId();
                if (!id || !cid) return;
                if (!confirm('Envoyer le rappel à cet organisateur ?')) return;
                runRemind([id], cid, b);
            });
        });
    }

    document.querySelectorAll('.campaign-delete').forEach(button => {
        button.addEventListener('click', async function() {
            if (!confirm('Supprimer cette campagne ?')) return;
            try {
                const response = await fetch('/api/admin/mailing/campaigns.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', id: parseInt(this.dataset.id, 10) })
                });
                const data = await response.json();
                if (data.success) {
                    backToCampaign();
                } else {
                    alert(data.message || 'Une erreur est survenue');
                }
            } catch (error) {
                console.error('Erreur:', error);
                alert('Erreur de communication avec le serveur');
            }
        });
    });

    // Envoi direct d'une campagne enregistrée à sa cible
    const resultsBox = document.getElementById('campaignResults');
    const sendModal    = document.getElementById('mailingSendModal');
    const sendSubject  = document.getElementById('mailingSendSubject');
    const sendCount    = document.getElementById('mailingSendCount');
    const sendConfirm  = document.getElementById('mailingSendConfirm');
    const sendCancel   = document.getElementById('mailingSendCancel');
    const sendClose    = document.getElementById('mailingSendClose');

    function closeSendModal() {
        if (sendModal) sendModal.classList.add('d-none');
    }
    if (sendCancel) sendCancel.addEventListener('click', closeSendModal);
    if (sendClose) sendClose.addEventListener('click', closeSendModal);
    if (sendModal) sendModal.addEventListener('click', function(e) { if (e.target === sendModal) closeSendModal(); });

    // Ouvre la modale de confirmation ; renvoie une Promise<bool>
    function askSendConfirm(subject, count, scopeNote) {
        return new Promise(function(resolve) {
            if (!sendModal) { resolve(window.confirm('Envoyer « ' + subject + ' » à ' + count + ' contact(s) ?')); return; }
            sendSubject.textContent = '« ' + subject + ' »';
            sendCount.textContent = count;
            const scopeEl = document.getElementById('mailingSendScope');
            if (scopeEl) {
                scopeEl.textContent = scopeNote || '';
                scopeEl.classList.toggle('d-none', !scopeNote);
            }
            sendModal.classList.remove('d-none');
            const done = function(ok) { closeSendModal(); resolve(ok); };
            sendConfirm.onclick = function() { done(true); };
            sendCancel.onclick  = function() { done(false); };
            sendClose.onclick   = function() { done(false); };
        });
    }

    // ---- Modale de confirmation générique (même design que l'envoi) ----
    const confirmModal  = document.getElementById('mailingConfirmModal');
    const confirmTitle  = document.getElementById('mailingConfirmTitle');
    const confirmMsg    = document.getElementById('mailingConfirmMessage');
    const confirmOk     = document.getElementById('mailingConfirmOk');
    const confirmCancel = document.getElementById('mailingConfirmCancel');
    const confirmClose  = document.getElementById('mailingConfirmClose');

    function askConfirm(title, message) {
        return new Promise(function(resolve) {
            if (!confirmModal) { resolve(window.confirm(message)); return; }
            confirmTitle.textContent = title;
            confirmMsg.textContent = message;
            confirmModal.classList.remove('d-none');
            const done = function(ok) { confirmModal.classList.add('d-none'); resolve(ok); };
            confirmOk.onclick = function() { done(true); };
            confirmCancel.onclick = function() { done(false); };
            confirmClose.onclick = function() { done(false); };
        });
    }
    if (confirmModal) confirmModal.addEventListener('click', function(e) { if (e.target === confirmModal) confirmModal.classList.add('d-none'); });

    // ---- Modale d'information générique (résultats, erreurs) ----
    const infoModal = document.getElementById('mailingInfoModal');
    const infoTitle = document.getElementById('mailingInfoTitle');
    const infoBody  = document.getElementById('mailingInfoBody');
    const infoOk    = document.getElementById('mailingInfoOk');
    const infoClose = document.getElementById('mailingInfoClose');
    const escHtml = function(s) {
        const d = document.createElement('div');
        d.textContent = String(s == null ? '' : s);
        return d.innerHTML;
    };

    function showInfo(title, htmlLines, isError) {
        return new Promise(function(resolve) {
            if (!infoModal) { window.alert(title + (htmlLines ? '\n' + htmlLines.replace(/<br\s*\/?>/gi, '\n') : '')); resolve(); return; }
            infoTitle.innerHTML = isError
                ? '<i class="bi bi-exclamation-octagon text-danger me-1"></i>' + escHtml(title)
                : '<i class="bi bi-check-circle text-success me-1"></i>' + escHtml(title);
            infoBody.innerHTML = htmlLines || '';
            infoModal.classList.remove('d-none');
            const done = function() { infoModal.classList.add('d-none'); resolve(); };
            infoOk.onclick = done;
            infoClose.onclick = done;
        });
    }
    if (infoModal) infoModal.addEventListener('click', function(e) { if (e.target === infoModal) infoModal.classList.add('d-none'); });

    // ---- Bouton « Synchroniser sources » : tables du registre -> carnet d'adresses ----
    const syncCalBtn = document.getElementById('mailingSyncSources');
    if (syncCalBtn) {
        syncCalBtn.addEventListener('click', async function() {
            if (!(await askConfirm('Synchroniser sources', 'Mettre à jour les contacts depuis les sources déclarées (champs modifiés + nouveaux contacts) ?'))) return;
            this.disabled = true;
            try {
                const res = await fetch('/api/admin/mailing/sync_sources.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: '{}'
                });
                const d = await res.json();
                if (d && d.success) {
                    const lines = (d.data && Array.isArray(d.data.sources) ? d.data.sources : [])
                        .map(function(s) {
                            return '<div class="d-flex justify-content-between border-bottom py-1"><strong>' + escHtml(s.source) + '</strong>' +
                                '<span class="text-muted">' + (s.skipped
                                    ? 'ignorée — ' + escHtml(s.skipped)
                                    : s.updated + ' maj, ' + s.inserted + ' ajouté(s)') + '</span></div>';
                        })
                        .join('');
                    await showInfo('Synchronisation terminée', lines || escHtml(d.message), false);
                    location.reload();
                } else {
                    await showInfo('Synchronisation échouée', escHtml(d && d.message ? d.message : 'synchronisation impossible'), true);
                    this.disabled = false;
                }
            } catch (e) {
                await showInfo('Synchronisation échouée', 'Erreur réseau ou réponse invalide du serveur.', true);
                this.disabled = false;
            }
        });
    }

    document.querySelectorAll('.campaign-send').forEach(button => {
        button.addEventListener('click', async function() {
            const c = CAMPAIGNS[this.dataset.id];
            if (!c) return;
            // Si le filtre Contacts réduit la sélection, l'envoi est limité aux ids
            // cochés dans ce périmètre (« ce que tu vois = ce qui part »).
            const filteredIds = window.MAILING_FILTERED_CHECKED ? window.MAILING_FILTERED_CHECKED() : [];
            const restricted = filteredIds.length < activeCount();
            if (restricted && !filteredIds.length) {
                alert('Aucun contact sélectionné dans le filtre Contacts actuel — élargissez le filtre ou cochez des lignes.');
                return;
            }
            let count;
            if (restricted) {
                count = filteredIds.length;
            } else {
                // Vérité serveur : les destinataires de send.php sont les status=1 en base (filtrés par cible)
                count = activeCount(); // fallback DOM
                try {
                    const res = await fetch('/api/admin/mailing/count.php' + (c.source ? '?source=' + encodeURIComponent(c.source) : ''));
                    const d = await res.json();
                    if (d && d.success && d.data && typeof d.data.count === 'number') {
                        count = d.data.count;
                    }
                } catch (e) { /* garde le fallback DOM */ }
            }
            if (count === 0) {
                alert('Aucun contact sélectionné' + (c.source ? ' pour la cible « ' + c.source + ' »' : '') + ' — cochez des contacts dans l\'onglet Contacts (colonne « Sélection »).');
                return;
            }
            const scopeNote = restricted ? 'Envoi limité aux contacts cochés dans votre filtre Contacts actuel.' : '';
            if (!(await askSendConfirm(c.subject, count, scopeNote))) return;
            button.disabled = true;
            try {
                const response = await fetch('/api/admin/mailing/send.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ subject: c.subject, body: c.body, campaign_id: parseInt(c.id, 10) || null, source: c.source || '', ids: restricted ? filteredIds : null })
                });
                const data = await response.json();
                if (data && data.data && data.data.results) {
                    resultsBox.innerHTML = '<strong>' + esc(data.message) + '</strong>' +
                        '<ul class="mb-0 mt-2" style="max-height:250px;overflow:auto">' +
                        data.data.results.map(function(r) {
                            return '<li class="' + (r.ok ? 'text-success' : 'text-danger') + '">' + esc(r.email) + '</li>';
                        }).join('') + '</ul>';
                    resultsBox.classList.remove('d-none', 'alert-danger');
                    resultsBox.classList.add('alert-success');
                } else {
                    resultsBox.textContent = data ? data.message : 'Erreur inconnue';
                    resultsBox.classList.remove('d-none', 'alert-success');
                    resultsBox.classList.add('alert-danger');
                }
            } catch (error) {
                console.error('Erreur:', error);
                resultsBox.textContent = 'Erreur de communication avec le serveur';
                resultsBox.classList.remove('d-none', 'alert-success');
                resultsBox.classList.add('alert-danger');
            } finally {
                button.disabled = false;
            }
        });
    });

    // ==================== Modale : email à un contact ====================

    const mailModal = document.getElementById('contactMailModal');
    if (mailModal) {
        const mailId = document.getElementById('contactMailId');
        const mailTo = document.getElementById('contactMailTo');
        const mailCampaign = document.getElementById('contactMailCampaign');
        const mailSubject = document.getElementById('contactMailSubject');
        const mailBody = document.getElementById('contactMailBody');
        const mailResult = document.getElementById('contactMailResult');
        const mailSendBtn = document.getElementById('contactMailSend');

        // Remplit le select des campagnes une seule fois
        Object.keys(CAMPAIGNS).forEach(function(id) {
            const opt = document.createElement('option');
            opt.value = id;
            opt.textContent = CAMPAIGNS[id].subject;
            mailCampaign.appendChild(opt);
        });

        function closeMailModal() {
            mailModal.classList.add('d-none');
            mailResult.classList.add('d-none');
        }

        document.querySelectorAll('.email-mailing').forEach(button => {
            button.addEventListener('click', function() {
                mailId.value = this.dataset.id;
                mailTo.textContent = this.dataset.email;
                mailCampaign.value = '';
                mailSubject.value = '';
                mailBody.value = '';
                mailResult.classList.add('d-none');
                mailModal.classList.remove('d-none');
            });
        });

        document.getElementById('contactMailClose').addEventListener('click', closeMailModal);
        document.getElementById('contactMailCancel').addEventListener('click', closeMailModal);
        mailModal.addEventListener('click', function(e) {
            if (e.target === mailModal) closeMailModal();
        });

        // Pré-remplissage depuis une campagne (modifiable ensuite — option B)
        mailCampaign.addEventListener('change', function() {
            const c = CAMPAIGNS[this.value];
            mailSubject.value = c ? c.subject : '';
            mailBody.value = c ? c.body : '';
        });

        document.getElementById('contactMailPreview').addEventListener('click', function() {
            openMailPreview(mailSubject.value.trim(), mailBody.value.trim(), parseInt(mailId.value, 10) || 0);
        });

        mailSendBtn.addEventListener('click', async function() {
            const subject = mailSubject.value.trim();
            const body = mailBody.value.trim();
            if (!subject || !body) {
                alert('Objet et message requis');
                return;
            }
            mailSendBtn.disabled = true;
            try {
                const response = await fetch('/api/admin/mailing/send.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ contact_id: parseInt(mailId.value, 10), subject, body })
                });
                const data = await response.json();
                mailResult.textContent = data.message;
                mailResult.classList.remove('d-none', 'alert-success', 'alert-danger');
                mailResult.classList.add(data.success ? 'alert-success' : 'alert-danger');
            } catch (error) {
                console.error('Erreur:', error);
                mailResult.textContent = 'Erreur de communication avec le serveur';
                mailResult.classList.remove('d-none', 'alert-success');
                mailResult.classList.add('alert-danger');
            } finally {
                mailSendBtn.disabled = false;
            }
        });
    }
});
