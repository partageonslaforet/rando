<?php
/**
 * localisation: api/admin/mailing/sync_sources.php
 * Role: Resynchronise mailing_contacts depuis les sources déclarées dans
 * mailing_sync_sources (1 ligne = 1 table : nom, code source, mapping colonnes).
 * POST { source? } — ex. {source:'cal2027'} ou {source:'calendrier_2027'}
 *   ne sync que cette source ; sans paramètre, toutes les sources enabled=1.
 * Pour chaque source : UPDATE des champs mappés des contacts dont l'email y
 * figure, puis INSERT des emails absents (source = code déclaré).
 * Ne supprime rien. Tables/colonnes validées contre la base réelle (whitelist).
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

    // Registre des sources actives
    try {
        $sources = $db->query('SELECT * FROM mailing_sync_sources WHERE enabled = 1')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        sendJsonResponse(false, 'Table mailing_sync_sources absente — exécutez la migration 2026_11_11_mailing_sync_sources.sql');
    }

    // Filtre optionnel : {source:'cal2027'} (code) ou {source:'calendrier_2027'} (table)
    $payload = json_decode(file_get_contents('php://input'), true) ?? [];
    $only = trim((string) ($payload['source'] ?? ($_GET['source'] ?? '')));
    if ($only !== '') {
        $sources = array_values(array_filter($sources, function ($s) use ($only) {
            return $s['source'] === $only || $s['table_name'] === $only;
        }));
        if (empty($sources)) {
            sendJsonResponse(false, 'Source « ' . $only . ' » introuvable ou désactivée');
        }
    }
    if (empty($sources)) {
        sendJsonResponse(false, 'Aucune source active dans mailing_sync_sources');
    }

    // Whitelist : seules les tables réellement présentes en base sont utilisables
    $realTables = array_fill_keys(
        $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), true
    );

    $q = function (string $ident): string { // quote identifier
        return '`' . str_replace('`', '``', $ident) . '`';
    };

    $report = [];
    $parts  = [];

    foreach ($sources as $s) {
        $t   = (string) $s['table_name'];
        $src = (string) $s['source'];
        $row = ['table' => $t, 'source' => $src];

        if (!isset($realTables[$t])) {
            $row['skipped'] = 'table absente de la base';
            $report[] = $row;
            $parts[]  = $src . ' : ignorée (table absente)';
            continue;
        }

        // Colonnes réelles de la table
        $cols = array_map('strtolower',
            $db->query('SHOW COLUMNS FROM ' . $q($t))->fetchAll(PDO::FETCH_COLUMN));

        $map = [
            'club'         => $s['col_club'],
            'contact_name' => $s['col_responsable'],
            'lieu'         => $s['col_lieu'],
            'type'         => $s['col_type'],
        ];
        $emailCol = (string) $s['col_email'];

        $missing = !in_array(strtolower($emailCol), $cols, true) ? [$emailCol] : [];
        foreach ($map as $dest => $c) {
            if ($c !== null && $c !== '' && !in_array(strtolower($c), $cols, true)) {
                $missing[] = $c;
            }
        }
        if ($missing) {
            $row['skipped'] = 'colonnes absentes : ' . implode(', ', $missing);
            $report[] = $row;
            $parts[]  = $src . ' : ignorée (colonnes)';
            continue;
        }

        // 1) UPDATE des champs mappés pour les contacts dont l'email figure dans la source
        $set = ['mc.updated_at = NOW()'];
        foreach ($map as $dest => $c) {
            if ($c !== null && $c !== '') {
                $set[] = "mc.`{$dest}` = COALESCE(NULLIF(src." . $q($c) . ",''), mc.`{$dest}`)";
            }
        }
        $row['updated'] = (int) $db->exec(
            'UPDATE mailing_contacts mc JOIN ' . $q($t) . ' src ON src.' . $q($emailCol) . ' = mc.email SET ' . implode(', ', $set)
        );

        // 2) INSERT des emails absents (1 ligne par email via GROUP BY, pas besoin d'id)
        $sel = function (?string $c, string $alias) use ($emailCol) {
            return ($c !== null && $c !== '') ? 'MAX(src.' . ('`' . str_replace('`', '``', $c) . '`') . ') AS ' . $alias : 'NULL AS ' . $alias;
        };
        $sub =
            'SELECT src.' . $q($emailCol) . ' AS email, ' .
            $sel($map['club'], 'g_club') . ', ' .
            $sel($map['contact_name'], 'g_resp') . ', ' .
            $sel($map['lieu'], 'g_lieu') . ', ' .
            $sel($map['type'], 'g_type') .
            ' FROM ' . $q($t) . ' src' .
            ' WHERE src.' . $q($emailCol) . " IS NOT NULL AND src." . $q($emailCol) . " != ''" .
            ' GROUP BY src.' . $q($emailCol);

        $stmt = $db->prepare(
            'INSERT INTO mailing_contacts (club, contact_name, email, lieu, type, source, status) ' .
            "SELECT COALESCE(NULLIF(g.g_club,''), NULLIF(g.g_resp,''), NULLIF(g.g_lieu,''), 'Organisateur')," .
            ' g.g_resp, g.email, g.g_lieu, g.g_type, ?, 1' .
            ' FROM (' . $sub . ') g' .
            ' WHERE NOT EXISTS (SELECT 1 FROM mailing_contacts mc WHERE mc.email = g.email)'
        );
        $stmt->execute([$src]);
        $row['inserted'] = $stmt->rowCount();

        $report[] = $row;
        $parts[]  = $src . ' : ' . $row['updated'] . ' maj, ' . $row['inserted'] . ' ajouté(s)';
    }

    sendJsonResponse(true, implode(' — ', $parts), ['sources' => $report]);
} catch (Throwable $e) {
    logError('api/admin/mailing/sync_sources.php', 'Échec sync sources', ['error' => $e->getMessage()]);
    sendJsonResponse(false, 'Erreur serveur lors de la synchronisation');
}
