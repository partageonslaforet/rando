<?php
/**
 * localisation: api/admin/mailing/sync_cal2027.php
 * Role: Resynchronise mailing_contacts depuis calendrier_2027.
 * POST — met à jour club/contact_name/lieu/type des contacts dont l'email
 * figure au calendrier, et insère les emails manquants (source='cal2027').
 * Ne supprime rien : un email retiré du calendrier garde sa ligne contact,
 * l'appartenance cal2027 disparaît d'elle-même (jointure live à l'affichage).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../../includes/config.php';
require_once __DIR__ . '/../../../logs/error.log.php';
require_once __DIR__ . '/_helpers.php';

requireAdminApi();

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(false, 'POST requis');
    }

    $db = getConnection();

    // 1) Mettre à jour les champs des contacts dont l'email figure au calendrier
    $updated = (int) $db->exec(
        "UPDATE mailing_contacts mc
         JOIN calendrier_2027 c ON c.email = mc.email
         SET mc.club         = COALESCE(NULLIF(c.club,''),        mc.club),
             mc.contact_name = COALESCE(NULLIF(c.responsable,''), mc.contact_name),
             mc.lieu         = COALESCE(NULLIF(c.lieu,''),        mc.lieu),
             mc.type         = COALESCE(NULLIF(c.type,''),        mc.type),
             mc.updated_at   = NOW()"
    );

    // 2) Insérer les emails du calendrier absents du carnet (ex : email corrigé, nouveau)
    $inserted = (int) $db->exec(
        "INSERT INTO mailing_contacts (club, contact_name, email, lieu, type, source, status)
         SELECT COALESCE(NULLIF(c.club,''), NULLIF(c.responsable,''), NULLIF(c.lieu,''), 'Organisateur'),
                c.responsable, c.email, c.lieu, c.type, 'cal2027', 1
         FROM calendrier_2027 c
         JOIN (SELECT email, MIN(id) AS first_id
                 FROM calendrier_2027
                WHERE email IS NOT NULL AND email != ''
                GROUP BY email) x
           ON x.email = c.email AND x.first_id = c.id
         WHERE NOT EXISTS (SELECT 1 FROM mailing_contacts mc WHERE mc.email = c.email)"
    );

    sendJsonResponse(true, sprintf('%d contact(s) mis à jour, %d ajouté(s)', $updated, $inserted), [
        'updated'  => $updated,
        'inserted' => $inserted,
    ]);
} catch (Throwable $e) {
    logError('api/admin/mailing/sync_cal2027.php', 'Échec sync cal2027', ['error' => $e->getMessage()]);
    sendJsonResponse(false, 'Erreur serveur lors de la synchronisation');
}
