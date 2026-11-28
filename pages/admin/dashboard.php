<?php
/**
 * Tableau de bord administrateur.
 */
// Activer l'affichage des erreurs
ini_set('display_errors', 0);
error_reporting(E_ALL);

// Démarrer la session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: /?showLogin=1&redirect=' . urlencode('/pages/admin/dashboard.php'));
    exit();
}

// Inclure la configuration et les dépendances
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../src/Models/EventCategory.php';
require_once __DIR__ . '/../../src/Utils/helpers.php';

try {
    // Connexion à la base de données
    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);

    // Récupérer les informations de l'utilisateur
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        session_destroy();
        header('Location: /');
        exit();
    }

    if ($user['role'] !== 'admin') {
        header('Location: /?error=admin_required');
        exit();
    }

    // Récupérer les statistiques avec vérification des erreurs
    try {
        $stats = [
            'total_users' => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
            'total_events' => $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn(),
            'pending_events' => $pdo->query("SELECT COUNT(*) FROM events WHERE status = 'pending'")->fetchColumn(),
            'active_events' => $pdo->query("SELECT COUNT(*) FROM events WHERE status = 'approved' AND date >= CURDATE()")->fetchColumn()
        ];
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'stats query failed: ' . $e->getMessage());
        $stats = [
            'total_users' => 0,
            'total_events' => 0,
            'pending_events' => 0,
            'active_events' => 0
        ];
    }

    // Compter les abonnés email (actifs & vérifiés)
    try {
        $stats['total_subscribers'] = (int) $pdo
            ->query("SELECT COUNT(*) FROM event_subscribers WHERE is_active = 1 AND verified_at IS NOT NULL")
            ->fetchColumn();
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'subscribers count failed: ' . $e->getMessage());
        $stats['total_subscribers'] = 0;
    }

    try {
        $stats['total_organizations'] = $pdo->query("SELECT COUNT(*) FROM organizer_profiles")->fetchColumn();
    } catch (PDOException $e) {
        error_log("Erreur total_organizations : " . $e->getMessage());
        $stats['total_organizations'] = 0;
    }

    try {
        $stats['total_event_views'] = $pdo->query("SELECT COALESCE(SUM(view_count), 0) FROM events")->fetchColumn();
    } catch (PDOException $e) {
        error_log("Erreur total_event_views : " . $e->getMessage());
        $stats['total_event_views'] = 0;
    }

    // Statistiques de fréquentation (site_visits)
    $allowedPeriods = [7, 14, 30, 90];
    $statsPeriod = (int) ($_GET['period'] ?? 14);
    if (!in_array($statsPeriod, $allowedPeriods, true)) {
        $statsPeriod = 14;
    }

    // Vérifier si la colonne is_human est déployée dans la base courante
    $hasIsHuman = false;
    try {
        $hasIsHuman = (bool) $pdo->query("SHOW COLUMNS FROM site_visits LIKE 'is_human'")->fetchColumn();
    } catch (Throwable $e) {
        $hasIsHuman = false;
    }

    $eventTitles = [];

    try {
        $stats['visits_today'] = (int) $pdo->query("SELECT COUNT(*) FROM site_visits WHERE DATE(visited_at) = CURDATE()")->fetchColumn();
        $stats['sessions_today'] = (int) $pdo->query("SELECT COUNT(DISTINCT session_id) FROM site_visits WHERE DATE(visited_at) = CURDATE()")->fetchColumn();
        if ($hasIsHuman) {
            $stats['unique_ips_today'] = (int) $pdo->query("SELECT COUNT(DISTINCT ip_address) FROM site_visits WHERE DATE(visited_at) = CURDATE() AND is_human = 1")->fetchColumn();
            $stats['non_humans_today'] = (int) $pdo->query("SELECT COUNT(*) FROM site_visits WHERE DATE(visited_at) = CURDATE() AND is_human = 0")->fetchColumn();
        } else {
            $stats['unique_ips_today'] = (int) $pdo->query("SELECT COUNT(DISTINCT ip_address) FROM site_visits WHERE DATE(visited_at) = CURDATE()")->fetchColumn();
            $stats['non_humans_today'] = 0;
        }

        if ($hasIsHuman) {
            $stmt = $pdo->prepare("
                SELECT DATE(visited_at) AS day,
                       COUNT(*) AS visits,
                       COUNT(DISTINCT session_id) AS sessions,
                       COUNT(DISTINCT ip_address) AS unique_ips,
                       SUM(CASE WHEN is_human = 0 THEN 1 ELSE 0 END) AS non_humans
                FROM site_visits
                WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL :period DAY)
                GROUP BY DATE(visited_at)
                ORDER BY day DESC
            ");
        } else {
            $stmt = $pdo->prepare("
                SELECT DATE(visited_at) AS day,
                       COUNT(*) AS visits,
                       COUNT(DISTINCT session_id) AS sessions,
                       COUNT(DISTINCT ip_address) AS unique_ips,
                       0 AS non_humans
                FROM site_visits
                WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL :period DAY)
                GROUP BY DATE(visited_at)
                ORDER BY day DESC
            ");
        }
        $stmt->bindValue(':period', $statsPeriod - 1, PDO::PARAM_INT);
        $stmt->execute();
        $visitsPerDay = $stmt->fetchAll();

        $stmt = $pdo->prepare("
            SELECT url, COUNT(*) AS visits
            FROM site_visits
            WHERE visited_at >= DATE_SUB(CURDATE(), INTERVAL :period DAY)
            GROUP BY url
            ORDER BY visits DESC
            LIMIT 50
        ");
        $stmt->bindValue(':period', $statsPeriod - 1, PDO::PARAM_INT);
        $stmt->execute();
        $topPages = $stmt->fetchAll();

        // Agréger les deux formes d'URL d'un même événement (/event?id=N -> /event/N)
        $mergedTopPages = [];
        foreach ($topPages as $row) {
            $u = (string)($row['url'] ?? '');
            if (preg_match('/^\/event\?id=(\d+)$/', $u, $m)) {
                $u = '/event/' . (int)$m[1];
            }
            if (!isset($mergedTopPages[$u])) {
                $mergedTopPages[$u] = ['url' => $u, 'visits' => 0];
            }
            $mergedTopPages[$u]['visits'] += (int)$row['visits'];
        }
        usort($mergedTopPages, function ($a, $b) { return $b['visits'] <=> $a['visits']; });
        $topPages = array_slice(array_values($mergedTopPages), 0, 10);

        if ($hasIsHuman) {
            $recentVisits = $pdo->query("
                SELECT url, ip_address, user_agent, is_human, referrer, visited_at
                FROM site_visits
                ORDER BY visited_at DESC
                LIMIT 30
            ")->fetchAll();
        } else {
            $recentVisits = $pdo->query("
                SELECT url, ip_address, user_agent, 1 AS is_human, referrer, visited_at
                FROM site_visits
                ORDER BY visited_at DESC
                LIMIT 30
            ")->fetchAll();
        }

        // Résolution géo (avec cache) uniquement pour les IP uniques affichées
        $ipCache = [];
        foreach ($recentVisits as &$visit) {
            $ip = $visit['ip_address'] ?? '';
            if (!isset($ipCache[$ip])) {
                $ipCache[$ip] = resolveIpLocation($ip);
            }
            $visit['country'] = $ipCache[$ip]['country'];
            $visit['city'] = $ipCache[$ip]['city'];
        }
        unset($visit);

        // Titres d'événements pour les URLs /event?id=XXX et /event/XXX
        $eventIds = [];
        foreach (array_merge($topPages, $recentVisits) as $r) {
            $url = $r['url'] ?? '';
            if (preg_match('/^\/event\?id=(\d+)$/', $url, $m) || preg_match('/^\/event\/(\d+)$/', $url, $m)) {
                $eventIds[(int) $m[1]] = true;
            }
        }
        if (!empty($eventIds)) {
            $ids = array_keys($eventIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $titleStmt = $pdo->prepare("SELECT id, title FROM events WHERE id IN ($placeholders)");
            $titleStmt->execute($ids);
            $eventTitles = $titleStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        }

        // Visites par pays (toutes périodes)
        try {
            $stmt = $pdo->query("
                SELECT COUNT(DISTINCT g.country) AS total_countries
                FROM site_visits s
                INNER JOIN ip_geo_cache g ON s.ip_address = g.ip_address
                WHERE s.url NOT REGEXP '\\\\.(png|jpg|jpeg|gif|svg|ico|css|js|txt|xml|json|woff|woff2|ttf|eot|map|pdf|webp|bmp|mp4|mp3|webm|ogg|avif|zip|gz|tar)$'
            ");
            $totalCountries = (int) $stmt->fetchColumn();
        } catch (PDOException $e) {
            error_log("Erreur visites par pays : " . $e->getMessage());
            $totalCountries = 0;
        }

        // Visites avec referrer externe, toutes périodes (hors rando.*)
        $totalReferred = (int) $pdo->query("
            SELECT COUNT(*) FROM site_visits
            WHERE referrer IS NOT NULL AND referrer <> ''
              AND referrer NOT LIKE '%rando.partageonslaforet%'
        ")->fetchColumn();
    } catch (PDOException $e) {
        error_log("Erreur statistiques de fréquentation : " . $e->getMessage());
        $statsError = $e->getMessage();
        $stats['visits_today'] = 0;
        $stats['sessions_today'] = 0;
        $stats['unique_ips_today'] = 0;
        $stats['non_humans_today'] = 0;
        $visitsPerDay = [];
        $topPages = [];
        $recentVisits = [];
        $totalCountries = 0;
        $totalReferred = 0;
    }

    // Libellé lisible d'une page : /event?id=XXX → titre de l'événement
    $pageLabel = function ($url) use ($eventTitles) {
        $url = (string) $url;
        if (preg_match('/^\/event\?id=(\d+)$/', $url, $m) || preg_match('/^\/event\/(\d+)$/', $url, $m)) {
            $t = $eventTitles[(int) $m[1]] ?? '';
            return $t !== '' ? 'Événement : ' . $t : $url;
        }
        if ($url === '/') return 'Accueil';
        if ($url === '/?create=1') return 'Accueil (création)';
        return $url;
    };

    // Totaux pour les tuiles de fréquentation (toutes périodes, sauf dernières visites)
    $totalVisits = 0;
    $totalPages = 0;
    $totalUtmVisits = 0;
    try {
        $totalVisits = (int) $pdo->query("SELECT COUNT(*) FROM site_visits")->fetchColumn();
        $totalPages = (int) $pdo->query("SELECT COUNT(DISTINCT url) FROM site_visits")->fetchColumn();
        $totalUtmVisits = (int) $pdo->query("SELECT COUNT(*) FROM site_visits WHERE url LIKE '%utm_source=%'")->fetchColumn();
    } catch (PDOException $e) {
        error_log("Erreur totaux tuiles fréquentation : " . $e->getMessage());
    }
    $totalRecent7 = count($recentVisits);

    // Récupérer tous les événements avec leurs catégories (les pills filtrent l'ensemble, comme les tuiles KPI)
    try {
        $recentEvents = $pdo->query("
            SELECT e.*, u.name as organizer_name, c.name as category_name, c.icon as category_icon, c.color as category_color
            FROM events e 
            JOIN users u ON e.user_id = u.id 
            LEFT JOIN event_categories c ON e.category_id = c.id
            ORDER BY e.date DESC
        ")->fetchAll();
    } catch (PDOException $e) {
        error_log("Erreur lors de la récupération des événements récents : " . $e->getMessage());
        $recentEvents = [];
    }

    // Statut dérivé identique à my-events.php : 'expired' = statut DB OU approuvé dont la date est passée
    $pillCounts = ['all' => count($recentEvents), 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'expired' => 0];
    foreach ($recentEvents as $e) {
        $st = strtolower($e['status'] ?? 'pending');
        $exp = !empty($e['date']) && strtotime($e['date']) < strtotime('today');
        if ($st === 'expired' || ($st === 'approved' && $exp)) $pillCounts['expired']++;
        elseif ($st === 'approved') $pillCounts['approved']++;
        elseif ($st === 'rejected') $pillCounts['rejected']++;
        else $pillCounts['pending']++;
    }

    // Sponsors pour la section dédiée
    try {
        $sponsors = $pdo->query('SELECT * FROM sponsors ORDER BY position ASC, id ASC')->fetchAll();
    } catch (PDOException $e) {
        error_log("Erreur récupération sponsors : " . $e->getMessage());
        $sponsors = [];
    }

    // Stats de clics par sponsor (tolérant si sponsor_clicks n'est pas encore déployé)
    $sponsorClickStats = [];
    $sponsorVisitors = [];
    $sponsorLastClick = [];
    $sponsorClicksPerDay = [];
    $recentClicks = [];
    $sponsorKpis = ['total' => 0, 'today' => 0, 'unique_ips' => 0, 'sessions' => 0, 'non_humans' => 0];
    try {
        foreach ($pdo->query('SELECT sponsor_id, context, COUNT(*) AS c FROM sponsor_clicks GROUP BY sponsor_id, context') as $r) {
            $sponsorClickStats[(int) $r['sponsor_id']][$r['context']] = (int) $r['c'];
        }
        // Visiteurs par sponsor : IP et sessions distinctes, bots, dernier clic
        foreach ($pdo->query('SELECT sponsor_id, COUNT(DISTINCT ip_address) AS uniq_ips, COUNT(DISTINCT session_id) AS uniq_sessions, SUM(is_human = 0) AS non_humans, MAX(clicked_at) AS last_click FROM sponsor_clicks GROUP BY sponsor_id') as $r) {
            $sponsorVisitors[(int) $r['sponsor_id']] = [
                'uniq_ips' => (int) $r['uniq_ips'],
                'uniq_sessions' => (int) $r['uniq_sessions'],
                'non_humans' => (int) $r['non_humans'],
            ];
            $sponsorLastClick[(int) $r['sponsor_id']] = $r['last_click'];
        }
        $sponsorKpis = [
            'total' => (int) $pdo->query('SELECT COUNT(*) FROM sponsor_clicks')->fetchColumn(),
            'today' => (int) $pdo->query('SELECT COUNT(*) FROM sponsor_clicks WHERE DATE(clicked_at) = CURDATE()')->fetchColumn(),
            'unique_ips' => (int) $pdo->query('SELECT COUNT(DISTINCT ip_address) FROM sponsor_clicks WHERE is_human = 1')->fetchColumn(),
            'sessions' => (int) $pdo->query('SELECT COUNT(DISTINCT session_id) FROM sponsor_clicks')->fetchColumn(),
            'non_humans' => (int) $pdo->query('SELECT COUNT(*) FROM sponsor_clicks WHERE is_human = 0')->fetchColumn(),
        ];
        $sponsorClicksPerDay = $pdo->query("SELECT DATE(clicked_at) AS day, COUNT(*) AS clics,
            COUNT(DISTINCT session_id) AS sessions, COUNT(DISTINCT ip_address) AS unique_ips,
            SUM(is_human = 0) AS non_humans
            FROM sponsor_clicks
            GROUP BY DATE(clicked_at) ORDER BY day DESC")->fetchAll();
        $recentClicks = $pdo->query(
            "SELECT c.context, c.event_id, c.ip_address, c.is_human, c.clicked_at,
                    s.name AS sponsor_name, e.title AS event_title
             FROM sponsor_clicks c
             LEFT JOIN sponsors s ON s.id = c.sponsor_id
             LEFT JOIN events e ON e.id = c.event_id
             ORDER BY c.clicked_at DESC LIMIT 30")->fetchAll();
        // Résolution géo (avec cache) — même mécanisme que les visites
        $clickIpCache = [];
        foreach ($recentClicks as &$click) {
            $cip = (string) ($click['ip_address'] ?? '');
            if (!isset($clickIpCache[$cip])) {
                $clickIpCache[$cip] = resolveIpLocation($cip);
            }
            $click['country'] = $clickIpCache[$cip]['country'];
            $click['city'] = $clickIpCache[$cip]['city'];
        }
        unset($click);
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'sponsor click stats unavailable', ['error' => $e->getMessage()]);
    }

    // Contacts de publipostage (tolérant si la table n'est pas encore déployée)
    $mailingContacts = [];
    $mailingSources  = [];
    try {
        $mailingContacts = $pdo->query("SELECT mc.id, mc.club, mc.contact_name, mc.email, mc.phone, mc.lieu, mc.type, mc.source, mc.status, EXISTS (SELECT 1 FROM calendrier_2027 cal WHERE cal.email = mc.email) AS in_cal2027, (SELECT MAX(l.sent_at) FROM mailing_logs l WHERE l.email = mc.email AND l.is_test = 0) AS last_sent, EXISTS (SELECT 1 FROM users u WHERE u.email = mc.email AND u.id IN (SELECT op2.user_id FROM organizer_profiles op2 WHERE op2.user_id IS NOT NULL)) AS user_linked_match, EXISTS (SELECT 1 FROM users u WHERE u.email = mc.email) AS user_email_match, EXISTS (SELECT 1 FROM users u WHERE REPLACE(u.name, '-', ' ') = REPLACE(mc.contact_name, '-', ' ') OR REPLACE(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '-', ' ') = REPLACE(mc.contact_name, '-', ' ')) AS user_name_match, EXISTS (SELECT 1 FROM organizer_profiles op WHERE op.email = mc.email AND op.user_id IS NOT NULL) AS orga_linked_match, EXISTS (SELECT 1 FROM organizer_profiles op WHERE op.email = mc.email) AS orga_email_match, EXISTS (SELECT 1 FROM organizer_profiles op WHERE REPLACE(op.name, '-', ' ') = REPLACE(mc.club, '-', ' ')) AS orga_name_match FROM mailing_contacts mc ORDER BY mc.club ASC, mc.email ASC")->fetchAll();
        // Listes = appartenances : un contact peut être dans 'initiale' ET 'cal2027'
        $mailingSources = array_values(array_unique(array_filter(array_column($mailingContacts, 'source'))));
        sort($mailingSources);
        foreach ($mailingContacts as &$mc) {
            $ms = [];
            if (!empty($mc['source'])) $ms[] = $mc['source'];
            if (!empty($mc['in_cal2027']) && !in_array('cal2027', $ms, true)) $ms[] = 'cal2027';
            $mc['memberships'] = $ms;
        }
        unset($mc);
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'mailing_contacts unavailable', ['error' => $e->getMessage()]);
    }
    $mailingActiveCount = count(array_filter($mailingContacts, fn($c) => !empty($c['status'])));
    // Le tableau rend une ligne par appartenance (initiale + cal2027 = 2 lignes) : 206 ≠ 119 contacts
    $mailingRowCount = array_sum(array_map(
        fn($c) => max(1, count($c['memberships'] ?? [])),
        $mailingContacts
    ));

    // Événements calendrier 2027 à venir (bloc « Rappels organisateurs », envoi manuel)
    $calReminders = [];
    try {
        $calReminders = $pdo->query("SELECT id, event_date, lieu, type, club, responsable, email, reminder_sent_at, DATEDIFF(event_date, CURDATE()) AS days_left FROM calendrier_2027 WHERE email IS NOT NULL AND email != '' AND event_date >= CURDATE() ORDER BY event_date ASC")->fetchAll();
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'calendrier_2027 unavailable', ['error' => $e->getMessage()]);
    }

    // Historique des envois (tolérant si la table n'est pas encore déployée)
    $mailingLogs = [];
    try {
        $mailingLogs = $pdo->query('SELECT l.*, c.club FROM mailing_logs l LEFT JOIN mailing_contacts c ON c.id = l.contact_id ORDER BY l.sent_at DESC, l.id DESC LIMIT 500')->fetchAll();
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'mailing_logs unavailable', ['error' => $e->getMessage()]);
    }

    $mailingCampaigns = [];
    try {
        $mailingCampaigns = $pdo->query('SELECT id, subject, body, source, updated_at, created_at FROM mailing_campaigns ORDER BY updated_at DESC, created_at DESC')->fetchAll();
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'mailing_campaigns unavailable', ['error' => $e->getMessage()]);
    }

    // Tous les emails sortants (tolérant si la table n'est pas encore déployée)
    $sentEmails = [];
    try {
        $sentEmails = $pdo->query('SELECT id, recipient, subject, type, status, error, sent_at FROM sent_emails ORDER BY sent_at DESC, id DESC LIMIT 500')->fetchAll();
    } catch (PDOException $e) {
        logError('pages/admin/dashboard.php', 'sent_emails unavailable', ['error' => $e->getMessage()]);
    }

    // Regroupe les logs en « campagnes menées » : même campaign_id + même type (test/réel),
    // envois consécutifs espacés de ≤ 120 s (l'envoi réel fait ~0,5 s/email).
    $campaignSubjects = [];
    foreach ($mailingCampaigns as $cp) {
        $campaignSubjects[(int) $cp['id']] = $cp['subject'];
    }
    $mailingRuns = [];
    foreach (array_reverse($mailingLogs) as $lg) { // ordre chronologique
        $ts   = strtotime((string) $lg['sent_at']) ?: 0;
        $i    = count($mailingRuns) - 1;
        $last = $i >= 0 ? $mailingRuns[$i] : null;
        if ($last !== null
            && (int) $last['campaign_id'] === (int) $lg['campaign_id']
            && (int) $last['is_test'] === (int) $lg['is_test']
            && $ts - $last['last_ts'] <= 120) {
            $mailingRuns[$i]['items'][]  = $lg;
            $mailingRuns[$i]['last_ts']  = $ts;
            $mailingRuns[$i][$lg['status'] === 'ok' ? 'ok' : 'failed']++;
        } else {
            $mailingRuns[] = [
                'campaign_id' => (int) $lg['campaign_id'],
                'is_test'     => (int) $lg['is_test'],
                'first_ts'    => $ts,
                'last_ts'     => $ts,
                'ok'          => $lg['status'] === 'ok' ? 1 : 0,
                'failed'      => $lg['status'] === 'ok' ? 0 : 1,
                'items'       => [$lg],
            ];
        }
    }
    $mailingRuns = array_reverse($mailingRuns); // plus récent en premier

    // Récupérer toutes les catégories
    $categoryManager = new EventCategory($pdo);
    $categories = $categoryManager->getAll();
    // Tri alphabétique sur le nom uniquement (insensible à la casse)
    if (is_array($categories)) {
        usort($categories, function($a, $b) {
            return strcasecmp($a['name'] ?? '', $b['name'] ?? '');
        });
    }

} catch (PDOException $e) {
    error_log("Erreur base de données: " . $e->getMessage());
    header('Location: /?error=db');
    exit();
}

// Titre de la page
$pageTitle = "Administration";
$additionalStyles = '<link rel="stylesheet" href="/assets/css/pages/admin/dashboard.css">' . "\n"
                  . '<link rel="stylesheet" href="/assets/css/pages/admin/admin-dashboard.css">';

// Inclure l'en-tête
include __DIR__ . '/../../templates/layouts/header-solid.php';
?>

<div class="container mt-4">
  <!-- Hero -->
  <div class="dash-hero d-flex justify-content-between align-items-center">
    <h1>Tableau de bord</h1>
    <div class="hero-actions">
      <!-- <a href="/?create=1" class="btn btn-success btn-pill"><i class="bi bi-plus-lg"></i> Créer un événement</a>
      <a href="/pages/admin/events.php" class="btn btn-outline-secondary btn-pill ms-2"><i class="bi bi-list-ul"></i> Tous les événements</a> -->
    </div>
  </div>

  <!-- Tuiles de fréquentation cliquables -->
  <div class="summary-tiles">
    <div class="summary-card" data-stat-modal="visits" role="button" tabindex="0">
      <div class="summary-icon views"><i class="bi bi-graph-up"></i></div>
      <div>
        <div class="summary-label">VISITES</div>
        <div class="summary-value"><?= (int)$totalVisits ?></div>
      </div>
    </div>
    <div class="summary-card" data-stat-modal="pages" role="button" tabindex="0">
      <div class="summary-icon views"><i class="bi bi-file-earmark-text"></i></div>
      <div>
        <div class="summary-label">PAGES VISITÉES</div>
        <div class="summary-value"><?= (int)$totalPages ?></div>
      </div>
    </div>
    <div class="summary-card" data-stat-modal="recent" role="button" tabindex="0">
      <div class="summary-icon users"><i class="bi bi-geo-alt"></i></div>
      <div>
        <div class="summary-label">DERNIÈRES VISITES (IP &amp; LOC)</div>
        <div class="summary-value"><?= (int)$totalRecent7 ?></div>
      </div>
    </div>
    <div class="summary-card" data-stat-modal="countries" role="button" tabindex="0">
      <div class="summary-icon users"><i class="bi bi-globe"></i></div>
      <div>
        <div class="summary-label">VISITES PAR PAYS</div>
        <div class="summary-value"><?= (int)$totalCountries ?></div>
      </div>
    </div>
    <div class="summary-card" data-stat-modal="sources" role="button" tabindex="0">
      <div class="summary-icon users"><i class="bi bi-box-arrow-in-right"></i></div>
      <div>
        <div class="summary-label">VISITES RÉFÉRÉES</div>
        <div class="summary-value"><?= (int)$totalReferred ?></div>
      </div>
    </div>
    <div class="summary-card" data-stat-modal="utm" role="button" tabindex="0">
      <div class="summary-icon views"><i class="bi bi-megaphone"></i></div>
      <div>
        <div class="summary-label">CAMPAGNES (UTM)</div>
        <div class="summary-value"><?= (int)$totalUtmVisits ?></div>
      </div>
    </div>
  </div>

  <!-- KPIs -->
  <div class="kpi-grid">
    <div class="kpi-card" data-kpi-modal="users" role="button" tabindex="0">
      <div class="kpi-icon users"><i class="bi bi-people-fill"></i></div>
      <div>
        <div class="kpi-label">UTILISATEURS</div>
        <div class="kpi-value"><?php echo (int)$stats['total_users']; ?></div>
      </div>
    </div>
    <div class="kpi-card" data-kpi-modal="organizations" role="button" tabindex="0">
      <div class="kpi-icon users"><i class="bi bi-building"></i></div>
      <div>
        <div class="kpi-label">ASSOCIATIONS</div>
        <div class="kpi-value"><?php echo (int)($stats['total_organizations'] ?? 0); ?></div>
      </div>
    </div>
    <div class="kpi-card" data-kpi-modal="subscribers" role="button" tabindex="0" title="Abonnés aux notifications (actifs &amp; vérifiés)">
      <div class="kpi-icon users"><i class="bi bi-bell-fill"></i></div>
      <div>
        <div class="kpi-label">ABONNÉS NOTIFS</div>
        <div class="kpi-value"><?php echo (int)($stats['total_subscribers'] ?? 0); ?></div>
      </div>
    </div>
    <div class="kpi-card" data-kpi-modal="events" role="button" tabindex="0">
      <div class="kpi-icon events"><i class="bi bi-calendar-event-fill"></i></div>
      <div>
        <div class="kpi-label">ÉVÉNEMENTS</div>
        <div class="kpi-value"><?php echo (int)$stats['total_events']; ?></div>
      </div>
    </div>
    <div class="kpi-card" data-kpi-modal="pending" role="button" tabindex="0">
      <div class="kpi-icon pending"><i class="bi bi-hourglass-split"></i></div>
      <div>
        <div class="kpi-label">EN ATTENTE</div>
        <div class="kpi-value"><?php echo (int)$stats['pending_events']; ?></div>
      </div>
    </div>
    <div class="kpi-card" data-kpi-modal="active" role="button" tabindex="0">
      <div class="kpi-icon active"><i class="bi bi-check2-circle"></i></div>
      <div>
        <div class="kpi-label">ACTIFS</div>
        <div class="kpi-value"><?php echo (int)$stats['active_events']; ?></div>
      </div>
    </div>
    <div class="kpi-card" data-kpi-modal="categories" role="button" tabindex="0">
      <div class="kpi-icon categories"><i class="bi bi-tags-fill"></i></div>
      <div>
        <div class="kpi-label">CATÉGORIES</div>
        <div class="kpi-value"><?php echo is_array($categories) ? count($categories) : 0; ?></div>
      </div>
    </div>
  </div>

  <!-- Toolbar -->
  <div class="dash-toolbar">
    <div class="pills">
      <button type="button" class="pill active" data-filter="all">Tous <span class="pill-count"><?= (int)$pillCounts['all'] ?></span></button>
      <button type="button" class="pill" data-filter="pending">En attente <span class="pill-count"><?= (int)$pillCounts['pending'] ?></span></button>
      <button type="button" class="pill" data-filter="approved">Actifs <span class="pill-count"><?= (int)$pillCounts['approved'] ?></span></button>
      <button type="button" class="pill" data-filter="rejected">Rejetés <span class="pill-count"><?= (int)$pillCounts['rejected'] ?></span></button>
      <button type="button" class="pill" data-filter="expired">Échus <span class="pill-count"><?= (int)$pillCounts['expired'] ?></span></button>
    </div>
    <div class="search"><input type="search" id="dashSearch" class="form-control" placeholder="Rechercher par titre ou organisateur…"></div>
  </div>

  <div class="row g-4">
    <aside class="col-lg-3">
      <div class="dash-sidenav">
        <nav class="nav flex-column">
          <a href="#" class="nav-link active" data-target="section-events"><i class="bi bi-calendar-event me-1"></i> Événements</a>
          <a href="#" class="nav-link" data-target="section-categories"><i class="bi bi-tags-fill me-1"></i> Catégories</a>
          <div class="nav-parent"><i class="bi bi-megaphone me-1"></i> Sponsors</div>
          <a href="#" class="nav-link nav-sub" data-target="section-sponsors"><i class="bi bi-pencil-square me-1"></i> Gestion</a>
          <a href="#" class="nav-link nav-sub" data-target="section-sponsors-stats"><i class="bi bi-graph-up me-1"></i> Statistiques</a>
          <div class="nav-parent"><i class="bi bi-envelope me-1"></i> Mailing</div>
          <a href="#" class="nav-link nav-sub" data-target="section-mailing-contacts"><i class="bi bi-people me-1"></i> Contacts</a>
          <a href="#" class="nav-link nav-sub" data-target="section-mailing-reminders"><i class="bi bi-bell me-1"></i> Rappels organisateurs</a>
          <a href="#" class="nav-link nav-sub" data-target="section-mailing-campaign"><i class="bi bi-send me-1"></i> Campagne</a>
          <a href="#" class="nav-link nav-sub" data-target="section-mailing-history"><i class="bi bi-clock-history me-1"></i> Historique</a>
          <a href="#" class="nav-link nav-sub" data-target="section-sent-emails"><i class="bi bi-envelope-paper me-1"></i> Emails envoyés</a>
        </nav>
      </div>
    </aside>

    <main class="col-lg-9">
      <!-- Section Événements -->
      <section id="section-events" data-section>
        <!-- Événements récents -->
        <div class="card">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
              <h5 class="card-title mb-0"><i class="bi bi-clock-history"></i> Événements récents</h5>
              <button type="button" id="subscriberNotifToggle" class="btn btn-sm btn-outline-secondary"
                      title="Couper/activer les emails envoyés aux abonnés newsletter lors d'une approbation ou modification">
                <i class="bi bi-bell"></i> Notifs abonnés : …
              </button>
            </div>
            <div class="table-responsive">
              <table class="table align-middle">
                <thead>
                  <tr>
                    <th class="sortable sorted" data-sort="date" data-sort-dir="desc" role="button" title="Trier par date">DATE <i class="bi bi-sort-up sort-icon"></i></th>
                    <th class="sortable" data-sort="title" data-sort-dir="asc" role="button" title="Trier par titre">TITRE <i class="bi bi-arrow-down-up sort-icon"></i></th>
                    <th class="sortable" data-sort="org" data-sort-dir="asc" role="button" title="Trier par organisateur">ORGANISATEUR <i class="bi bi-arrow-down-up sort-icon"></i></th>
                    <th class="sortable" data-sort="status" data-sort-dir="asc" role="button" title="Trier par statut">STATUT <i class="bi bi-arrow-down-up sort-icon"></i></th>
                    <th class="text-end actions-col">ACTIONS</th>
                  </tr>
                </thead>
                <tbody>
                <?php foreach ($recentEvents as $event): 
                  $rawStatus = strtolower($event['status'] ?? 'pending');
                  $isExpired = !empty($event['date']) && strtotime($event['date']) < strtotime('today');
                  // Même logique que les compteurs : 'expired' = statut DB ou approuvé échu
                  $status = ($rawStatus === 'expired' || ($rawStatus === 'approved' && $isExpired)) ? 'expired' : $rawStatus;
                  $badgeClass = $status === 'approved' ? 'status-approved' : ($status === 'rejected' ? 'status-rejected' : ($status === 'expired' ? 'status-expired' : 'status-pending'));
                  $dateTxt = !empty($event['date']) ? date('d/m/Y', strtotime($event['date'])) : '-';
                  $titleTxt = h($event['title'] ?? 'Sans titre');
                  $orgTxt = h($event['organizer_name'] ?? '-');
                ?>
                  <tr data-status="<?= $status ?>" data-title="<?= $titleTxt ?>" data-org="<?= $orgTxt ?>" data-expired="<?= $isExpired ? '1' : '0' ?>" data-date="<?= !empty($event['date']) ? (int)strtotime($event['date']) : 0 ?>" data-fb="<?= !empty($event['fb_post_id']) ? '1' : '0' ?>">
                    <td><?= $dateTxt ?></td>
                    <td>
                      <?= $titleTxt ?>
                      <?php if (!empty($event['fb_post_id'])): ?>
                        <i class="bi bi-facebook fb-posted" title="Publié sur la Page Facebook"></i>
                      <?php endif; ?><br>
                      <small class="text-muted">
                        <?php
                          $rawIcon = $event['category_icon'] ?? '';
                          $iconClass = 'bi bi-tree';
                          if ($rawIcon) {
                            if (str_starts_with($rawIcon, 'fa')) {
                              $iconClass = (str_contains($rawIcon, 'fa-') && !str_contains($rawIcon, 'fa-solid') && !str_starts_with($rawIcon, 'fas ')) ? ('fa-solid ' . $rawIcon) : $rawIcon;
                            } elseif (str_starts_with($rawIcon, 'bi-')) {
                              $iconClass = 'bi ' . $rawIcon;
                            }
                          }
                        ?>
                        <i class="<?= htmlspecialchars($iconClass) ?> cat-icon" style="--cat-color: <?= htmlspecialchars($event['category_color'] ?? '') ?>"></i>
                        <?= h($event['category_name'] ?? '') ?>
                      </small>
                    </td>
                    <td><?= $orgTxt ?></td>
                    <td><span class="status-badge <?= $badgeClass ?>"><?php if ($status === 'approved'): ?>Actif<?php elseif ($status === 'rejected'): ?>Rejeté<?php elseif ($status === 'expired'): ?>Échu<?php else: ?>En attente<?php endif; ?></span></td>
                    <td class="text-end actions-cell">
                      <a href="/pages/admin/view_event.php?id=<?= (int)$event['id'] ?>#eventMap" class="btn btn-sm btn-view btn-pill"><i class="bi bi-eye"></i> Voir</a>
                      <?php if ($status === 'approved'): ?>
                        <?php $alreadyNotified = !empty($event['organizer_notified_at']); ?>
                        <button type="button" class="btn btn-sm btn-<?= $alreadyNotified ? 'outline-secondary' : 'btn-notify' ?> btn-pill"
                                onclick="notifyOrganizer(<?= (int)$event['id'] ?>)"
                                title="<?= $alreadyNotified
                                    ? 'Organisateur déjà notifié le ' . date('d/m/Y H:i', strtotime($event['organizer_notified_at'])) . ' — cliquer pour renvoyer'
                                    : 'Notifier l\'organisateur par email' ?>">
                          <i class="bi <?= $alreadyNotified ? 'bi-envelope-check' : 'bi-envelope' ?>"></i>
                        </button>
                      <?php endif; ?>
                      <button type="button" class="btn btn-sm btn-delete btn-pill" onclick="deleteEvent(<?= (int)$event['id'] ?>)"><i class="bi bi-trash"></i> Suppr.</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
                <?php if (empty($recentEvents)): ?>
                  <tr><td colspan="5" class="text-center text-muted py-4">Aucun événement récent</td></tr>
                <?php endif; ?>
                <tr id="filterEmptyRow" class="d-none"><td colspan="5" class="text-center text-muted py-4">Aucun événement pour ce filtre</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Section Catégories -->
      <section id="section-categories" class="d-none" data-section>
        <div class="card">
          <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h5 class="mb-0">Gestion des catégories</h5>
            <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#categoryModal">
              <i class="bi bi-plus"></i> Nouvelle catégorie
            </button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table">
                <thead>
                  <tr>
                    <th>Code</th>
                    <th>Nom</th>
                    <th>Icône</th>
                    <th>Couleur</th>
                    <th class="actions-col">Actions</th>
                  </tr>
                </thead>
                <tbody id="categoriesTableBody">
                  <?php foreach ($categories as $category): ?>
                    <tr data-id="<?= htmlspecialchars($category['id']) ?>">
                      <td><?= htmlspecialchars($category['code']) ?></td>
                      <td><?= htmlspecialchars($category['name']) ?></td>
                      <td>
                        <?php 
                          $rawIcon = $category['icon'] ?? '';
                          if ($rawIcon) {
                            $iconClass = 'bi bi-tree';
                            if (str_starts_with($rawIcon, 'fa')) {
                              $iconClass = (str_contains($rawIcon, 'fa-') && !str_contains($rawIcon, 'fa-solid') && !str_starts_with($rawIcon, 'fas '))
                                  ? ('fa-solid ' . $rawIcon)
                                  : $rawIcon;
                            } elseif (str_starts_with($rawIcon, 'bi-')) {
                              $iconClass = 'bi ' . $rawIcon;
                            }
                            echo '<i class="' . htmlspecialchars($iconClass) . '"></i>';
                          }
                        ?>
                      </td>
                      <td>
                        <?php if ($category['color']): ?>
                          <span class="color-preview" style="--cat-color: <?= htmlspecialchars($category['color']) ?>"></span>
                        <?php endif; ?>
                      </td>
                      <td class="actions-cell">
                        <button type="button" class="btn btn-sm btn-outline-primary edit-category"
                                data-id="<?= $category['id'] ?>"
                                data-code="<?= htmlspecialchars($category['code']) ?>"
                                data-name="<?= htmlspecialchars($category['name']) ?>"
                                data-icon="<?= htmlspecialchars($category['icon'] ?? '') ?>"
                                data-color="<?= htmlspecialchars($category['color'] ?? '') ?>">
                          <i class="bi bi-pencil"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger delete-category" data-id="<?= $category['id'] ?>">
                          <i class="bi bi-trash"></i>
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Section Sponsors -->
      <section id="section-sponsors" class="d-none" data-section>
        <div class="card">
          <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
            <h5 class="mb-0">Gestion des sponsors</h5>
            <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#sponsorModal">
              <i class="bi bi-plus"></i> Nouveau sponsor
            </button>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table align-middle sponsors-table">
                <thead>
                  <tr>
                    <th class="col-visual">Visuel</th>
                    <th>Nom</th>
                    <th>Lien</th>
                    <th class="col-order">Ordre</th>
                    <th class="col-period">Période</th>
                    <th class="col-active">Actif</th>
                    <th class="actions-col">Actions</th>
                  </tr>
                </thead>
                <tbody id="sponsorsTableBody">
                  <?php foreach ($sponsors as $s): ?>
                    <tr data-id="<?= (int)$s['id'] ?>">
                      <td><img src="<?= htmlspecialchars($s['image_path']) ?>" alt="" class="sponsor-thumb"></td>
                      <td><?= htmlspecialchars($s['name']) ?></td>
                      <td>
                        <?php if (!empty($s['link_url'])): ?>
                          <a href="<?= htmlspecialchars($s['link_url']) ?>" target="_blank" rel="noopener" class="d-inline-block text-truncate truncate-180"><?= htmlspecialchars($s['link_url']) ?></a>
                        <?php else: ?>—<?php endif; ?>
                      </td>
                      <td><?= (int)$s['position'] ?></td>
                      <td>
                        <?php if (!empty($s['start_date']) || !empty($s['end_date'])): ?>
                          <div class="small text-nowrap">
                            <?= !empty($s['start_date']) ? htmlspecialchars(date('d/m/Y', strtotime($s['start_date']))) : '…' ?> →
                            <?= !empty($s['end_date']) ? htmlspecialchars(date('d/m/Y', strtotime($s['end_date']))) : '…' ?>
                          </div>
                        <?php else: ?>
                          <span class="text-muted">—</span>
                        <?php endif; ?>
                        <?php if (!empty($s['start_date']) && $s['start_date'] > date('Y-m-d')): ?>
                          <span class="badge text-bg-warning">Programmé</span>
                        <?php elseif (!empty($s['end_date']) && $s['end_date'] < date('Y-m-d')): ?>
                          <span class="badge text-bg-secondary">Expiré</span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <div class="form-check form-switch">
                          <input type="checkbox" class="form-check-input toggle-sponsor" data-id="<?= (int)$s['id'] ?>" <?= $s['active'] ? 'checked' : '' ?>>
                        </div>
                      </td>
                      <td class="actions-cell">
                        <button type="button" class="btn btn-sm btn-outline-primary edit-sponsor"
                                data-id="<?= (int)$s['id'] ?>"
                                data-name="<?= htmlspecialchars($s['name']) ?>"
                                data-image="<?= htmlspecialchars($s['image_path']) ?>"
                                data-link="<?= htmlspecialchars($s['link_url'] ?? '') ?>"
                                data-alt="<?= htmlspecialchars($s['alt_text'] ?? '') ?>"
                                data-position="<?= (int)$s['position'] ?>"
                                data-start="<?= htmlspecialchars($s['start_date'] ?? '') ?>"
                                data-end="<?= htmlspecialchars($s['end_date'] ?? '') ?>">
                          <i class="bi bi-pencil"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger delete-sponsor" data-id="<?= (int)$s['id'] ?>">
                          <i class="bi bi-trash"></i>
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (empty($sponsors)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Aucun sponsor — la card ne s'affiche nulle part.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Section Statistiques sponsors -->
      <section id="section-sponsors-stats" class="d-none" data-section>
        <div class="kpi-grid mb-3">
          <div class="kpi-card">
            <div class="kpi-icon categories"><i class="bi bi-cursor-fill"></i></div>
            <div>
              <div class="kpi-label">CLICS TOTAL</div>
              <div class="kpi-value"><?= (int) $sponsorKpis['total'] ?></div>
            </div>
          </div>
          <div class="kpi-card">
            <div class="kpi-icon active"><i class="bi bi-calendar-check"></i></div>
            <div>
              <div class="kpi-label">CLICS AUJOURD'HUI</div>
              <div class="kpi-value"><?= (int) $sponsorKpis['today'] ?></div>
            </div>
          </div>
          <div class="kpi-card">
            <div class="kpi-icon events"><i class="bi bi-globe"></i></div>
            <div>
              <div class="kpi-label">IP UNIQUES</div>
              <div class="kpi-value"><?= (int) $sponsorKpis['unique_ips'] ?></div>
            </div>
          </div>
          <div class="kpi-card">
            <div class="kpi-icon pending"><i class="bi bi-people"></i></div>
            <div>
              <div class="kpi-label">SESSIONS</div>
              <div class="kpi-value"><?= (int) $sponsorKpis['sessions'] ?></div>
            </div>
          </div>
          <div class="kpi-card">
            <div class="kpi-icon users"><i class="bi bi-robot"></i></div>
            <div>
              <div class="kpi-label">NON-HUMAINS</div>
              <div class="kpi-value"><?= (int) $sponsorKpis['non_humans'] ?></div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header bg-white py-3">
            <h5 class="mb-0"><i class="bi bi-megaphone"></i> Clics par sponsor</h5>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table align-middle sortable-table">
                <thead>
                  <tr>
                    <th data-sort>Sponsor <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Total <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>IP uniques <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Sessions <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Footer <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Événement <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Non-humains <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Dernier clic <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($sponsors as $s): $sid = (int) $s['id']; $sc = $sponsorClickStats[$sid] ?? []; $sv = $sponsorVisitors[$sid] ?? null; ?>
                    <tr>
                      <td data-sort-value="<?= htmlspecialchars($s['name']) ?>"><?= htmlspecialchars($s['name']) ?></td>
                      <td data-sort-value="<?= (int) ($s['click_count'] ?? 0) ?>"><span class="badge text-bg-light border"><?= (int) ($s['click_count'] ?? 0) ?></span></td>
                      <td data-sort-value="<?= (int) ($sv['uniq_ips'] ?? 0) ?>"><?= (int) ($sv['uniq_ips'] ?? 0) ?></td>
                      <td data-sort-value="<?= (int) ($sv['uniq_sessions'] ?? 0) ?>"><?= (int) ($sv['uniq_sessions'] ?? 0) ?></td>
                      <td data-sort-value="<?= (int) ($sc['footer'] ?? 0) ?>"><?= (int) ($sc['footer'] ?? 0) ?></td>
                      <td data-sort-value="<?= (int) ($sc['event'] ?? 0) ?>"><?= (int) ($sc['event'] ?? 0) ?></td>
                      <td data-sort-value="<?= (int) ($sv['non_humans'] ?? 0) ?>"><?= (int) ($sv['non_humans'] ?? 0) ?></td>
                      <td data-sort-value="<?= !empty($sponsorLastClick[$sid]) ? strtotime($sponsorLastClick[$sid]) : 0 ?>"><?= !empty($sponsorLastClick[$sid]) ? htmlspecialchars(date('d/m/Y H:i', strtotime($sponsorLastClick[$sid]))) : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (empty($sponsors)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">Aucun sponsor.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header bg-white py-3">
            <h5 class="mb-0"><i class="bi bi-clock-history"></i> Derniers clics (IP &amp; localisation)</h5>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table align-middle sortable-table">
                <thead>
                  <tr>
                    <th data-sort>Sponsor <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Date <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Heure <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Emplacement <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>IP <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Localisation <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Humain <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($recentClicks as $click): ?>
                    <?php $loc = trim((string) ($click['country'] ?? '') . (!empty($click['city']) ? ' / ' . $click['city'] : '')); ?>
                    <tr>
                      <td data-sort-value="<?= htmlspecialchars($click['sponsor_name'] ?? '') ?>"><?= htmlspecialchars($click['sponsor_name'] ?? '—') ?></td>
                      <td data-sort-value="<?= strtotime($click['clicked_at']) ?>"><?= htmlspecialchars(date('d/m/Y', strtotime($click['clicked_at']))) ?></td>
                      <td data-sort-value="<?= strtotime($click['clicked_at']) ?>"><?= htmlspecialchars(date('H:i:s', strtotime($click['clicked_at']))) ?></td>
                      <td data-sort-value="<?= htmlspecialchars($click['context'] === 'event' ? ($click['event_title'] ?? 'Événement') : 'Footer') ?>">
                        <?php if ($click['context'] === 'event' && !empty($click['event_title'])): ?>
                          <a href="/event/<?= (int) $click['event_id'] ?>" class="d-inline-block text-truncate truncate-220"
                             title="Événement : <?= htmlspecialchars($click['event_title']) ?>">
                            <i class="bi bi-calendar-event"></i> <?= htmlspecialchars($click['event_title']) ?>
                          </a>
                        <?php else: ?>
                          <?= $click['context'] === 'footer' ? 'Footer' : ($click['context'] === 'event' ? 'Événement' : htmlspecialchars($click['context'])) ?>
                        <?php endif; ?>
                      </td>
                      <td data-sort-value="<?= htmlspecialchars($click['ip_address'] ?? '') ?>"><?= htmlspecialchars($click['ip_address'] ?? '—') ?></td>
                      <td data-sort-value="<?= htmlspecialchars($loc) ?>"><?= $loc !== '' ? htmlspecialchars($loc) : '—' ?></td>
                      <td data-sort-value="<?= (int) ($click['is_human'] ?? 1) ?>">
                        <?php if (empty($click['is_human'])): ?>
                          <span class="badge bg-warning text-dark">Non-humain</span>
                        <?php else: ?>
                          <span class="badge bg-success">Humain</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (empty($recentClicks)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">Aucun clic enregistré.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header bg-white py-3">
            <h5 class="mb-0"><i class="bi bi-calendar3"></i> Clics par jour</h5>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table align-middle sortable-table">
                <thead>
                  <tr>
                    <th data-sort>Jour <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Clics <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Sessions <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>IP uniques <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Non-humains <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($sponsorClicksPerDay as $row): ?>
                    <tr>
                      <td data-sort-value="<?= strtotime($row['day']) ?>"><?= htmlspecialchars(date('d/m/Y', strtotime($row['day']))) ?></td>
                      <td data-sort-value="<?= (int) $row['clics'] ?>"><?= (int) $row['clics'] ?></td>
                      <td data-sort-value="<?= (int) $row['sessions'] ?>"><?= (int) $row['sessions'] ?></td>
                      <td data-sort-value="<?= (int) $row['unique_ips'] ?>"><?= (int) $row['unique_ips'] ?></td>
                      <td data-sort-value="<?= (int) $row['non_humans'] ?>"><?= (int) $row['non_humans'] ?></td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (empty($sponsorClicksPerDay)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">Aucun clic enregistré.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Section Contacts mailing -->
      <section id="section-mailing-contacts" class="d-none" data-section>
        <div class="card">
          <div class="card-body py-3 text-center">
            <button type="button" id="mailingOpenTable" class="btn btn-primary"><i class="bi bi-table"></i> Ouvrir le carnet de contacts</button>
          </div>
        </div>
      </section>

      <!-- Modale : carnet de contacts (tableau complet) -->
      <div id="mailingTableModal" class="d-none modal-overlay">
        <div class="card modal-card-xl">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0"><i class="bi bi-people"></i> Contacts : <span id="mailingRowsTotal"><?= (int) $mailingRowCount ?></span> lignes (<span id="mailingUniqueCount"><?= count($mailingContacts) ?></span> emails uniques) — <span id="mailingActiveCount"><?= (int) $mailingActiveCount ?></span> sélectionnés</h5>
            <div class="d-flex gap-2 align-items-center">
              <button type="button" id="mailingSyncSources" class="btn btn-sm btn-outline-primary" title="Met à jour le carnet depuis les sources déclarées (mailing_sync_sources : champs modifiés + nouveaux contacts)">
                <i class="bi bi-arrow-repeat"></i> Synchroniser sources
              </button>
              <button type="button" id="mailingTableClose" class="btn-close" aria-label="Fermer"></button>
            </div>
          </div>
          <div class="card-body modal-body-fill">
            <div class="table-responsive">
              <table class="table align-middle sortable-table">
                <thead>
                  <tr>
                    <th data-sort><input type="checkbox" id="checkAllAbonne" class="form-check-input me-1" title="Tout cocher/décocher (toutes pages)">Sélection <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Source <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th class="col-eye" title="Cocher pour utiliser ce contact dans l'aperçu"><i class="bi bi-eye"></i></th>
                    <th data-sort>Club <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Responsable <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Email <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort class="d-none">Téléphone <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Lieu <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort>Type <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort title="3 = inscrit lié à une fiche orga, 2 = email inscrit, 1 = nom du responsable proche d'un utilisateur">User <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort title="3 = fiche orga liée à un compte, 2 = email fiche orga, 1 = nom orga proche du club">Orga <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th class="actions-col">Actions</th>
                  </tr>
                  <tr class="mailing-col-filters">
                    <td></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="1" placeholder="Source…" aria-label="Filtrer par source"></td>
                    <td></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="3" placeholder="Club…" aria-label="Filtrer par club"></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="4" placeholder="Responsable…" aria-label="Filtrer par responsable"></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="5" placeholder="Email…" aria-label="Filtrer par email"></td>
                    <td class="d-none"></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="7" placeholder="Lieu…" aria-label="Filtrer par lieu"></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="8" placeholder="Type…" aria-label="Filtrer par type"></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="9" placeholder="0-3" aria-label="Filtrer par compte utilisateur" title="3 = inscrit lié à une fiche orga, 2 = email inscrit, 1 = nom proche"></td>
                    <td><input type="search" class="form-control form-control-sm col-search" data-col="10" placeholder="0-3" aria-label="Filtrer par fiche organisateur" title="3 = fiche liée à un compte, 2 = email fiche, 1 = nom proche du club"></td>
                    <td></td>
                  </tr>
                </thead>
                <tbody id="mailingContactsBody">
                  <?php foreach ($mailingContacts as $mc):
                      // Une ligne par appartenance : initiale + cal2027 = 2 lignes
                      $rowSources = !empty($mc['memberships']) ? $mc['memberships'] : [''];
                      // Correspondances : compte utilisateur (0-3) et fiche organisateur (0-3)
                      $userLevel = 0;
                      $userLabel = '';
                      if (!empty($mc['user_linked_match'])) { $userLevel = 3; $userLabel = 'Utilisateur inscrit lié à une fiche organisateur'; }
                      elseif (!empty($mc['user_email_match'])) { $userLevel = 2; $userLabel = 'Email d\'un utilisateur inscrit'; }
                      elseif (!empty($mc['user_name_match'])) { $userLevel = 1; $userLabel = 'Nom du responsable proche d\'un utilisateur'; }
                      $orgaLevel = 0;
                      $orgaLabel = '';
                      if (!empty($mc['orga_linked_match'])) { $orgaLevel = 3; $orgaLabel = 'Fiche organisateur liée à un compte'; }
                      elseif (!empty($mc['orga_email_match'])) { $orgaLevel = 2; $orgaLabel = 'Email d\'une fiche organisateur'; }
                      elseif (!empty($mc['orga_name_match'])) { $orgaLevel = 1; $orgaLabel = 'Nom d\'organisation proche du club'; }
                      foreach ($rowSources as $rowSrc): ?>
                    <tr data-sources="<?= htmlspecialchars($rowSrc) ?>" data-last-sent="<?= !empty($mc['last_sent']) ? '1' : '' ?>">
                      <td data-sort-value="<?= (int) $mc['status'] ?>">
                        <div class="form-check form-switch">
                          <input type="checkbox" class="form-check-input toggle-mailing" data-id="<?= (int) $mc['id'] ?>" <?= $mc['status'] ? 'checked' : '' ?>>
                        </div>
                      </td>
                      <td data-sort-value="<?= htmlspecialchars($rowSrc) ?>"><?= $rowSrc !== '' ? '<span class="badge text-bg-light border">' . htmlspecialchars($rowSrc) . '</span>' : '—' ?></td>
                      <td class="text-center"><input type="radio" name="previewContact" class="form-check-input preview-contact" data-id="<?= (int) $mc['id'] ?>" title="Utiliser ce contact pour l'aperçu"></td>
                      <td data-sort-value="<?= htmlspecialchars($mc['club']) ?>"><?= htmlspecialchars($mc['club']) ?></td>
                      <td data-sort-value="<?= htmlspecialchars($mc['contact_name'] ?? '') ?>"><?= htmlspecialchars($mc['contact_name'] ?? '—') ?></td>
                      <td data-sort-value="<?= htmlspecialchars($mc['email']) ?>"><?= htmlspecialchars($mc['email']) ?><?= !empty($mc['last_sent']) ? ' <span class="text-muted last-sent" title="Dernier envoi le ' . htmlspecialchars($mc['last_sent']) . '">✉ ' . date('d/m', strtotime($mc['last_sent'])) . '</span>' : '' ?></td>
                      <td data-sort-value="<?= htmlspecialchars($mc['phone'] ?? '') ?>" class="d-none"><?= htmlspecialchars($mc['phone'] ?? '—') ?></td>
                      <td data-sort-value="<?= htmlspecialchars($mc['lieu'] ?? '') ?>"><?= htmlspecialchars($mc['lieu'] ?? '—') ?></td>
                      <td data-sort-value="<?= htmlspecialchars($mc['type'] ?? '') ?>"><?= htmlspecialchars($mc['type'] ?? '—') ?></td>
                      <td data-sort-value="<?= $userLevel ?>">
                        <?php if ($userLevel > 0): ?>
                          <div class="progress match-progress" role="progressbar" title="<?= htmlspecialchars($userLabel) ?>" aria-label="<?= htmlspecialchars($userLabel) ?>">
                            <div class="progress-bar <?= [1 => 'bg-danger', 2 => 'bg-warning', 3 => 'bg-success'][$userLevel] ?>" style="width:<?= [1 => 33, 2 => 66, 3 => 100][$userLevel] ?>%"></div>
                          </div>
                        <?php else: ?>
                          <span class="text-muted">—</span>
                        <?php endif; ?>
                      </td>
                      <td data-sort-value="<?= $orgaLevel ?>">
                        <?php if ($orgaLevel > 0): ?>
                          <div class="progress match-progress" role="progressbar" title="<?= htmlspecialchars($orgaLabel) ?>" aria-label="<?= htmlspecialchars($orgaLabel) ?>">
                            <div class="progress-bar <?= [1 => 'bg-danger', 2 => 'bg-warning', 3 => 'bg-success'][$orgaLevel] ?>" style="width:<?= [1 => 33, 2 => 66, 3 => 100][$orgaLevel] ?>%"></div>
                          </div>
                        <?php else: ?>
                          <span class="text-muted">—</span>
                        <?php endif; ?>
                      </td>
                      <td class="actions-cell">
                        <button type="button" class="btn btn-sm btn-outline-primary email-mailing" data-id="<?= (int) $mc['id'] ?>" data-email="<?= htmlspecialchars($mc['email']) ?>" title="Envoyer un email">
                          <i class="bi bi-envelope"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger delete-mailing" data-id="<?= (int) $mc['id'] ?>">
                          <i class="bi bi-trash"></i>
                        </button>
                      </td>
                    </tr>
                  <?php endforeach; endforeach; ?>
                  <?php if (empty($mailingContacts)): ?>
                    <tr><td colspan="12" class="text-center text-muted py-4">Aucun contact — importez un CSV ci-dessus.</td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
            <div class="d-flex align-items-center gap-2 mt-2">
              <label for="mailingSourceFilter" class="form-label mb-0 small text-muted">Liste</label>
              <select id="mailingSourceFilter" class="form-select form-select-sm form-select-auto">
                <option value="" selected>Toutes</option>
                <?php foreach (array_unique(array_merge($mailingSources, ['cal2027'])) as $ms): ?>
                  <option value="<?= htmlspecialchars($ms) ?>"><?= htmlspecialchars($ms) ?></option>
                <?php endforeach; ?>
              </select>
              <label for="mailingSentFilter" class="form-label mb-0 small text-muted">Envoi</label>
              <select id="mailingSentFilter" class="form-select form-select-sm form-select-auto">
                <option value="" selected>Tous</option>
                <option value="never">Jamais contactés</option>
                <option value="sent">Déjà contactés</option>
              </select>
              <label for="mailingPageSize" class="form-label mb-0 small text-muted">Par page</label>
              <select id="mailingPageSize" class="form-select form-select-sm form-select-auto">
                <option value="25" selected>25</option>
                <option value="50">50</option>
                <option value="100">100</option>
                <option value="250">250</option>
              </select>
              <nav id="mailingContactsPager" class="flex-grow-1" aria-label="Pagination des contacts"></nav>
            </div>
          </div>
        </div>
      </div>

      <!-- Section Rappels organisateurs : événements calendrier 2027 à venir (envoi manuel) -->
      <section id="section-mailing-reminders" class="d-none" data-section>
        <div class="card">
          <div class="card-body py-3 text-center">
            <button type="button" id="calRemindOpen" class="btn btn-primary"><i class="bi bi-table"></i> Ouvrir les rappels</button>
          </div>
        </div>
      </section>

      <!-- Modale : rappels organisateurs -->
      <div id="calRemindModal" class="d-none modal-overlay">
        <div class="card modal-card-lg" id="calRemindCard">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0"><i class="bi bi-bell"></i> Rappels organisateurs — calendrier 2027 <span class="text-muted fw-normal">(<?= count($calReminders) ?> événement<?= count($calReminders) > 1 ? 's' : '' ?> à venir)</span></h5>
            <button type="button" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body modal-body-fill">
            <?php if (empty($calReminders)): ?>
              <p class="text-muted mb-0">Aucun événement à venir dans le calendrier 2027.</p>
            <?php else: ?>
              <div class="row g-2 mb-3 align-items-end">
                <div class="col-lg-5">
                  <label for="calRemindCampaign" class="form-label fw-semibold small">Campagne</label>
                  <select id="calRemindCampaign" class="form-select form-select-sm">
                    <option value="">— choisir une campagne —</option>
                    <?php foreach ($mailingCampaigns as $cp): ?>
                      <option value="<?= (int) $cp['id'] ?>"><?= htmlspecialchars($cp['subject']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-lg-7">
                  <div class="form-text mt-0">L'objet et le message sont repris de la campagne choisie. Placeholders disponibles : <code>{contact}</code> <code>{club}</code> <code>{lieu}</code> <code>{type}</code> <code>{event_date}</code></div>
                </div>
              </div>
              <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                  <thead>
                    <tr>
                      <th><input type="checkbox" id="calRemindAll" class="form-check-input" title="Tout cocher/décocher"></th>
                      <th>Date</th>
                      <th>J-?</th>
                      <th>Lieu</th>
                      <th>Type</th>
                      <th>Club</th>
                      <th>Responsable</th>
                      <th>Email</th>
                      <th>Rappel</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($calReminders as $ce): ?>
                      <?php $ceClass = $ce['days_left'] < 40 ? 'cal-remind-critical' : ($ce['days_left'] < 50 ? 'cal-remind-urgent' : ''); ?>
                      <tr class="<?= $ceClass ?>">
                        <td><input type="checkbox" class="form-check-input cal-remind-cb" data-id="<?= (int) $ce['id'] ?>" <?= ($ce['days_left'] <= 45 && empty($ce['reminder_sent_at'])) ? 'checked' : '' ?>></td>
                        <td class="text-nowrap"><?= htmlspecialchars(date('d/m/Y', strtotime($ce['event_date']))) ?></td>
                        <td class="text-nowrap">J-<?= (int) $ce['days_left'] ?></td>
                        <td><?= htmlspecialchars($ce['lieu'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($ce['type'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($ce['club'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($ce['responsable'] ?? '—') ?></td>
                        <td class="text-nowrap"><?= htmlspecialchars($ce['email']) ?></td>
                        <td class="rappel-cell"><?= !empty($ce['reminder_sent_at']) ? '<span class="badge bg-success" title="' . htmlspecialchars($ce['reminder_sent_at']) . '">✉ ' . date('d/m', strtotime($ce['reminder_sent_at'])) . '</span>' : '<span class="text-muted">—</span>' ?></td>
                        <td><button type="button" class="btn btn-sm btn-outline-success cal-remind-one" data-id="<?= (int) $ce['id'] ?>" title="Envoyer le rappel à cet organisateur"><i class="bi bi-send"></i></button></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <div class="d-flex align-items-center gap-2 mt-3">
                <button type="button" id="calRemindSend" class="btn btn-sm btn-success"><i class="bi bi-send"></i> Envoyer aux sélectionnés (<span id="calRemindCount">0</span>)</button>
                <span class="text-muted small">Pré-cochés : événements à J-45 ou moins, pas encore rappelés.</span>
              </div>
              <div id="calRemindResult" class="alert d-none mt-3 mb-0"></div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- Section Campagne mailing -->
      <section id="section-mailing-campaign" class="d-none" data-section>
        <div class="card">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-send"></i> Campagnes</h5>
            <button type="button" id="campaignNewBtn" class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-lg"></i> Nouvelle</button>
          </div>
          <div class="card-body">
            <?php if (!empty($mailingCampaigns)): ?>
              <div class="mb-3">
                <label class="form-label fw-semibold">Campagnes enregistrées</label>
                <ul class="list-group">
                  <?php foreach ($mailingCampaigns as $cp): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                      <span class="text-truncate"><?= htmlspecialchars($cp['subject']) ?><?= !empty($cp['source']) ? ' <span class="badge text-bg-light border ms-1">' . htmlspecialchars($cp['source']) . '</span>' : '' ?></span>
                      <span class="btn-group btn-group-sm flex-shrink-0">
                        <button type="button" class="btn btn-outline-secondary campaign-edit" data-id="<?= (int) $cp['id'] ?>" title="Charger pour modifier"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-outline-success campaign-send" data-id="<?= (int) $cp['id'] ?>" title="Envoyer à la cible"><i class="bi bi-send"></i></button>
                        <button type="button" class="btn btn-outline-danger campaign-delete" data-id="<?= (int) $cp['id'] ?>" title="Supprimer"><i class="bi bi-trash"></i></button>
                      </span>
                    </li>
                  <?php endforeach; ?>
                </ul>
            <?php else: ?>
              <p class="text-muted mb-0">Aucune campagne enregistrée — cliquez sur « Nouvelle » pour en créer une.</p>
            <?php endif; ?>
            <div id="campaignResults" class="alert d-none mt-3"></div>
          </div>
        </div>
      </section>

      <!-- Section Campagnes menées (historique des envois mailing) -->
      <section id="section-mailing-history" class="d-none" data-section>
        <div class="card">
          <div class="card-header bg-white py-3">
            <h5 class="mb-0"><i class="bi bi-clock-history"></i> Campagnes menées <?= !empty($mailingRuns) ? '(' . count($mailingRuns) . ')' : '' ?></h5>
          </div>
          <div class="card-body">
            <?php foreach ($mailingRuns as $run):
                $runSubject = $campaignSubjects[$run['campaign_id']] ?? ($run['items'][0]['subject'] ?? '—');
            ?>
              <details class="mailing-run">
                <summary>
                  <span class="mailing-run-title">
                    <i class="bi <?= $run['is_test'] ? 'bi-flask' : 'bi-megaphone' ?>"></i>
                    <?= htmlspecialchars($runSubject) ?>
                    <?php if ($run['is_test']): ?><span class="badge bg-secondary">Test</span><?php endif; ?>
                  </span>
                  <span class="mailing-run-meta">
                    <?= date('d/m/Y H:i', $run['first_ts']) ?> ·
                    <span class="badge bg-success"><?= $run['ok'] ?> envoyé<?= $run['ok'] > 1 ? 's' : '' ?></span>
                    <?php if ($run['failed']): ?><span class="badge bg-danger"><?= $run['failed'] ?> échec<?= $run['failed'] > 1 ? 's' : '' ?></span><?php endif; ?>
                  </span>
                </summary>
                <div class="mailing-run-list">
                  <?php foreach ($run['items'] as $lg): ?>
                    <div class="mailing-run-item <?= $lg['status'] === 'ok' ? '' : 'is-error' ?>" <?= $lg['status'] !== 'ok' ? 'title="' . htmlspecialchars($lg['error'] ?? 'Échec') . '"' : '' ?>>
                      <strong><?= htmlspecialchars($lg['club'] ?? '—') ?></strong>
                      <span class="text-muted"><?= htmlspecialchars($lg['email']) ?></span>
                      <?php if ($lg['status'] !== 'ok'): ?><span class="badge bg-danger">Échec</span><?php endif; ?>
                    </div>
                  <?php endforeach; ?>
                </div>
              </details>
            <?php endforeach; ?>
            <?php if (empty($mailingRuns)): ?>
              <p class="text-muted text-center py-4 mb-0">Aucune campagne envoyée pour le moment.</p>
            <?php endif; ?>
          </div>
        </div>
      </section>

      <!-- Section Emails envoyés (tous les emails sortants) -->
      <section id="section-sent-emails" class="d-none" data-section>
        <div class="card">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0"><i class="bi bi-envelope-paper"></i> Emails envoyés <?= !empty($sentEmails) ? '(' . count($sentEmails) . ')' : '' ?></h5>
            <div class="d-flex gap-2">
              <button type="button" id="sentEmailsFailBtn" class="btn btn-sm btn-outline-danger" title="N'afficher que les envois en échec">
                <i class="bi bi-x-octagon"></i> Échecs
              </button>
              <select id="sentEmailsTypeFilter" class="form-select form-select-sm form-select-auto">
                <option value="">Tous les types</option>
                <?php foreach (array_unique(array_column($sentEmails, 'type')) as $t): ?>
                  <option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option>
                <?php endforeach; ?>
              </select>
              <input type="search" id="sentEmailsSearch" class="form-control form-control-sm search-input" placeholder="Destinataire ou objet…">
            </div>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table align-middle sortable-table" id="sentEmailsTable">
                <thead>
                  <tr>
                    <th data-sort data-dir="desc" role="button" title="Trier par date">Date <i class="bi bi-caret-down-fill sort-icon"></i></th>
                    <th data-sort role="button" title="Trier par destinataire">Destinataire <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort role="button" title="Trier par objet">Objet <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort role="button" title="Trier par type">Type <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                    <th data-sort role="button" title="Trier par statut">Statut <i class="bi bi-caret-up sort-icon text-muted"></i></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($sentEmails as $m): ?>
                    <tr data-type="<?= htmlspecialchars($m['type']) ?>"
                        data-mail-status="<?= htmlspecialchars($m['status'] ?? '') ?>"
                        data-search="<?= htmlspecialchars(mb_strtolower(($m['recipient'] ?? '') . ' ' . ($m['subject'] ?? ''))) ?>">
                      <td class="text-nowrap text-muted" data-sort-value="<?= strtotime($m['sent_at']) ?>"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($m['sent_at']))) ?></td>
                      <td data-sort-value="<?= htmlspecialchars($m['recipient']) ?>"><?= htmlspecialchars($m['recipient']) ?></td>
                      <td data-sort-value="<?= htmlspecialchars($m['subject']) ?>"><?= htmlspecialchars($m['subject']) ?></td>
                      <td data-sort-value="<?= htmlspecialchars($m['type']) ?>"><span class="badge bg-secondary"><?= htmlspecialchars($m['type']) ?></span></td>
                      <td data-sort-value="<?= $m['status'] === 'ok' ? 1 : 0 ?>">
                        <?php if ($m['status'] === 'ok'): ?>
                          <span class="badge bg-success">Envoyé</span>
                        <?php else: ?>
                          <span class="badge bg-danger" title="<?= htmlspecialchars($m['error'] ?? 'Échec') ?>">Échec</span>
                          <?php if (!empty($m['error'])): ?>
                            <div class="small text-danger mt-1 error-note"><?= htmlspecialchars($m['error']) ?></div>
                          <?php endif; ?>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php if (empty($sentEmails)): ?>
              <p class="text-muted text-center py-4 mb-0">Aucun email enregistré pour le moment.</p>
            <?php endif; ?>
          </div>
        </div>
      </section>

      <!-- Modale : confirmation d'envoi d'une campagne -->
      <div id="mailingSendModal" class="d-none modal-overlay">
        <div class="card modal-card-sm">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-send"></i> Envoyer la campagne</h5>
            <button type="button" id="mailingSendClose" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body">
            <p class="mb-2">Vous allez envoyer l'email <strong id="mailingSendSubject"></strong> à <strong><span id="mailingSendCount">0</span> contact(s)</strong>.</p>
            <p id="mailingSendScope" class="d-none mb-2 text-warning-emphasis modal-note"></p>
            <p class="text-muted mb-0 modal-note">Chaque destinataire recevra un email personnalisé ({club}, {contact}, {lieu}, {type}). Un délai de 0,5 s est appliqué entre les envois.</p>
          </div>
          <div class="card-footer bg-white py-3 d-flex justify-content-end gap-2">
            <button type="button" id="mailingSendCancel" class="btn btn-outline-secondary">Annuler</button>
            <button type="button" id="mailingSendConfirm" class="btn btn-success"><i class="bi bi-send"></i> Envoyer</button>
          </div>
        </div>
      </div>

      <!-- Modale : confirmation générique (synchronisation, etc.) -->
      <div id="mailingConfirmModal" class="d-none modal-overlay">
        <div class="card modal-card-sm">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0" id="mailingConfirmTitle"></h5>
            <button type="button" id="mailingConfirmClose" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body">
            <p class="mb-0" id="mailingConfirmMessage"></p>
          </div>
          <div class="card-footer bg-white py-3 d-flex justify-content-end gap-2">
            <button type="button" id="mailingConfirmCancel" class="btn btn-outline-secondary">Annuler</button>
            <button type="button" id="mailingConfirmOk" class="btn btn-primary">Confirmer</button>
          </div>
        </div>
      </div>

      <!-- Modale : message d'information (résultat de synchro, erreurs) -->
      <div id="mailingInfoModal" class="d-none modal-overlay">
        <div class="card modal-card-sm">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0" id="mailingInfoTitle"></h5>
            <button type="button" id="mailingInfoClose" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body">
            <div id="mailingInfoBody" class="small mb-0"></div>
          </div>
          <div class="card-footer bg-white py-3 d-flex justify-content-end">
            <button type="button" id="mailingInfoOk" class="btn btn-primary">OK</button>
          </div>
        </div>
      </div>

      <!-- Modale : envoi d'email à un contact -->
      <div id="contactMailModal" class="d-none modal-overlay">
        <div class="card modal-card-md">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-envelope"></i> Email à <span id="contactMailTo"></span></h5>
            <button type="button" id="contactMailClose" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body">
            <input type="hidden" id="contactMailId" value="">
            <div class="mb-3">
              <label for="contactMailCampaign" class="form-label fw-semibold">Pré-remplir depuis une campagne</label>
              <select id="contactMailCampaign" class="form-select">
                <option value="">— Email libre —</option>
              </select>
            </div>
            <div class="mb-3">
              <label for="contactMailSubject" class="form-label fw-semibold">Objet</label>
              <input type="text" id="contactMailSubject" class="form-control" maxlength="255">
            </div>
            <div class="mb-3">
              <label for="contactMailBody" class="form-label fw-semibold">Message</label>
              <textarea id="contactMailBody" class="form-control" rows="8"></textarea>
              <div class="form-text">Placeholders : <code>{club}</code> <code>{contact}</code> <code>{lieu}</code> <code>{type}</code></div>
            </div>
            <div class="d-flex gap-2">
              <button type="button" id="contactMailSend" class="btn btn-success"><i class="bi bi-send"></i> Envoyer</button>
              <button type="button" id="contactMailPreview" class="btn btn-outline-primary"><i class="bi bi-eye"></i> Aperçu</button>
              <button type="button" id="contactMailCancel" class="btn btn-outline-secondary">Annuler</button>
            </div>
            <div id="contactMailResult" class="alert d-none mt-3 mb-0"></div>
          </div>
        </div>
      </div>

      <!-- Modale : nouvelle campagne -->
      <div id="campaignModal" class="d-none modal-overlay">
        <div class="card modal-card-md">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-envelope-paper"></i> <span id="campaignModalTitle">Nouvelle campagne</span></h5>
            <button type="button" id="campaignModalClose" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body">
            <input type="hidden" id="campaignModalId" value="0">
            <div class="mb-3">
              <label for="campaignModalSubject" class="form-label fw-semibold">Objet</label>
              <input type="text" id="campaignModalSubject" class="form-control" maxlength="255">
            </div>
            <div class="mb-3">
              <label for="campaignModalBody" class="form-label fw-semibold">Message</label>
              <textarea id="campaignModalBody" class="form-control" rows="8"></textarea>
              <div class="form-text">Placeholders : <code>{club}</code> <code>{contact}</code> <code>{lieu}</code> <code>{type}</code></div>
            </div>
            <div class="mb-3">
              <label for="campaignModalSource" class="form-label fw-semibold">Cible</label>
              <select id="campaignModalSource" class="form-select">
                <option value="__contacts__">Contacts sélectionnés dans le carnet</option>
                <option value="__manual__">Adresses saisies à la main</option>
                <option value="">Tous les contacts</option>
                <?php foreach ($mailingSources as $ms): ?>
                  <option value="<?= htmlspecialchars($ms) ?>"><?= htmlspecialchars($ms) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="form-text" id="campaignModalTargetHint"></div>
            </div>
            <div class="mb-3 d-none" id="campaignModalSendToBlock">
              <label for="campaignModalSendTo" class="form-label fw-semibold">Destinataires</label>
              <input type="text" id="campaignModalSendTo" class="form-control" placeholder="vous@exemple.be, autre@exemple.be">
              <div class="form-text">Séparez les adresses par des virgules — un email est envoyé à chacune.</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
              <button type="button" id="campaignModalSave" class="btn btn-success"><i class="bi bi-save"></i> Enregistrer</button>
              <button type="button" id="campaignModalPreview" class="btn btn-outline-primary"><i class="bi bi-eye"></i> Aperçu</button>
              <button type="button" id="campaignModalSendBtn" class="btn btn-primary"><i class="bi bi-envelope-check"></i> Envoyer</button>
              <button type="button" id="campaignModalCancel" class="btn btn-outline-secondary">Annuler</button>
            </div>
            <div id="campaignModalResult" class="alert d-none mt-3 mb-0"></div>
          </div>
        </div>
      </div>

      <!-- Modale : aperçu de l'email rendu (iframe) -->
      <div id="mailingPreviewModal" class="d-none modal-overlay modal-overlay-top">
        <div class="card modal-card-preview">
          <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-eye"></i> Aperçu de l'email <span id="mailingPreviewInfo" class="text-muted fs-6 fw-normal ms-2"></span></h5>
            <button type="button" id="mailingPreviewClose" class="btn-close" aria-label="Fermer"></button>
          </div>
          <div class="card-body p-0 modal-body-stretch">
            <iframe id="mailingPreviewFrame" title="Aperçu email" class="preview-frame"></iframe>
          </div>
        </div>
      </div>

      <!-- Section Statistiques -->
      <section id="section-stats" class="d-none" data-section>
        <?php if (!empty($statsError)): ?>
          <div class="alert alert-danger mb-3">
            <strong>Erreur SQL :</strong> <?= htmlspecialchars($statsError) ?>
          </div>
        <?php endif; ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="mb-0"><i class="bi bi-graph-up"></i> Fréquentation</h5>
          <div class="btn-group" role="group" aria-label="Sélecteur de période">
            <?php foreach ($allowedPeriods as $p): ?>
              <a href="?period=<?= $p ?>#section-stats"
                 class="btn btn-sm <?= $p === $statsPeriod ? 'btn-secondary' : 'btn-outline-secondary' ?> period-link">
                <?= $p ?>j
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="row g-4">
          <div class="col-lg-7">
            <div class="card">
              <div class="card-body">
                <h5 class="card-title mb-3"><i class="bi bi-calendar-week"></i> Visites des <?= $statsPeriod ?> derniers jours</h5>
                <div class="table-responsive">
                  <table class="table align-middle">
                    <thead>
                      <tr>
                        <th>DATE</th>
                        <th class="text-end">VISITES</th>
                        <th class="text-end">SESSIONS</th>
                        <th class="text-end">VISITEURS UNIQUES (IP)</th>
                        <th class="text-end">NON-HUMAINS</th>
                      </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($visitsPerDay as $row): ?>
                      <tr>
                        <td><a href="#" data-visit-date="<?= htmlspecialchars($row['day']) ?>"><?= date('d/m/Y', strtotime($row['day'])) ?></a></td>
                        <td class="text-end"><?= (int)$row['visits'] ?></td>
                        <td class="text-end"><?= (int)$row['sessions'] ?></td>
                        <td class="text-end"><?= (int)$row['unique_ips'] ?></td>
                        <td class="text-end"><?= (int)$row['non_humans'] ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (empty($visitsPerDay)): ?>
                      <tr><td colspan="5" class="text-center text-muted py-4">Aucune donnée de visite</td></tr>
                    <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          <div class="col-lg-5">
            <div class="card">
              <div class="card-body">
                <h5 class="card-title mb-3"><i class="bi bi-file-earmark-text"></i> Pages les plus visitées (<?= $statsPeriod ?>j)</h5>
                <div class="table-responsive">
                  <table class="table align-middle">
                    <thead>
                      <tr>
                        <th>PAGE</th>
                        <th class="text-end">VISITES</th>
                      </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($topPages as $row): ?>
                      <tr>
                        <td><?= htmlspecialchars($pageLabel($row['url'])) ?></td>
                        <td class="text-end"><?= (int)$row['visits'] ?></td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (empty($topPages)): ?>
                      <tr><td colspan="2" class="text-center text-muted py-4">Aucune donnée de visite</td></tr>
                    <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          <div class="col-lg-12">
            <div class="card">
              <div class="card-body">
                <h5 class="card-title mb-3"><i class="bi bi-geo-alt"></i> Dernières visites (IP &amp; localisation)</h5>
                <div class="table-responsive">
                  <table class="table align-middle">
                    <thead>
                      <tr>
                        <th>DATE</th>
                        <th>PAGE</th>
                        <th>IP</th>
                        <th>LOCALISATION</th>
                        <th>TYPE</th>
                        <th>SOURCE</th>
                      </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentVisits as $row): ?>
                      <tr>
                        <td><?= date('d/m/Y H:i', strtotime($row['visited_at'])) ?></td>
                        <td><?= htmlspecialchars($pageLabel($row['url'])) ?></td>
                        <td><?php if (!empty($row['ip_address'])): ?><a href="#" data-ip="<?= htmlspecialchars($row['ip_address']) ?>"><?= htmlspecialchars($row['ip_address']) ?></a><?php else: ?>-<?php endif; ?></td>
                        <td>
                          <?php
                            $loc = trim(implode(', ', array_filter([$row['city'] ?? null, $row['country'] ?? null])));
                            echo $loc !== '' ? htmlspecialchars($loc) : '<span class="text-muted">Inconnue</span>';
                          ?>
                        </td>
                        <td>
                          <?php if (empty($row['is_human'])): ?>
                            <span class="badge bg-warning text-dark">Non-humain</span>
                          <?php else: ?>
                            <span class="badge bg-success">Humain</span>
                          <?php endif; ?>
                        </td>
                        <td>
                          <?php
                            $ref = $row['referrer'] ?? '';
                            $fromPlf = $ref !== ''
                                && stripos($ref, 'partageonslaforet') !== false
                                && stripos($ref, 'rando.partageonslaforet') === false;
                          ?>
                          <?php if ($fromPlf): ?>
                            <span class="badge bg-info text-dark" title="<?= htmlspecialchars($ref) ?>">PLF</span>
                          <?php else: ?>
                            <span class="text-muted">-</span>
                          <?php endif; ?>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (empty($recentVisits)): ?>
                      <tr><td colspan="6" class="text-center text-muted py-4">Aucune donnée de visite</td></tr>
                    <?php endif; ?>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>
    </main>
  </div>
</div>

    <!-- Modal statistiques de fréquentation -->
    <div class="modal fade" id="statsModal" tabindex="-1" aria-labelledby="statsModalTitle" aria-hidden="true">
      <div class="modal-dialog modal-fit modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="statsModalTitle">Fréquentation</h5>
            <div class="d-flex align-items-center flex-wrap gap-2 ms-auto me-2">
              <div class="btn-group" role="group" aria-label="Période">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-stat-period="1">Aujourd'hui</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-stat-period="7">7j</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-stat-period="14">14j</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-stat-period="30">30j</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-stat-period="90">90j</button>
              </div>
              <div class="input-group stats-date-input">
                <span class="input-group-text"><i class="bi bi-calendar"></i></span>
                <input type="date" class="form-control form-control-sm" id="statsModalDate">
              </div>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div id="statsModalBody"></div>
          </div>
          <div class="modal-footer">
            <div id="statsModalFooter" class="flex-grow-1"></div>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal détail KPI -->
    <div class="modal fade" id="kpiModal" tabindex="-1" aria-labelledby="kpiModalTitle" aria-hidden="true">
      <div class="modal-dialog modal-fit modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title" id="kpiModalTitle">Détail</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div id="kpiModalBody"></div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal pour les catégories -->
    <div class="modal fade" id="categoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form id="categoryForm">
                    <div class="modal-header border-0 pb-0">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <div class="form-modal-header">
                            <div class="auth-icon" aria-hidden="true"><i class="bi bi-tags"></i></div>
                            <h5 class="page-title" id="categoryModalTitle">Nouvelle catégorie</h5>
                            <p class="page-subtitle">La catégorie sert à filtrer et illustrer les événements.</p>
                        </div>
                        <input type="hidden" id="category_id" name="id">

                        <div class="card mb-3">
                            <div class="card-body">
                                <h3 class="card-title">Informations</h3>
                                <div class="row g-3">
                                    <div class="col-md-5">
                                        <label for="category_code" class="form-label required-field">Code</label>
                                        <input type="text" class="form-control" id="category_code" name="code" required>
                                        <div class="form-text">Identifiant unique (ex : hiking)</div>
                                    </div>
                                    <div class="col-md-7">
                                        <label for="category_name" class="form-label required-field">Nom</label>
                                        <input type="text" class="form-control" id="category_name" name="name" required>
                                        <div class="form-text">Nom affiché (ex : Randonnée)</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-body">
                                <h3 class="card-title">Apparence</h3>
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-7">
                                        <label for="category_icon" class="form-label">Icône</label>
                                        <input type="text" class="form-control" id="category_icon" name="icon">
                                        <div class="form-text">Bootstrap Icons (ex : bi-bicycle)</div>
                                    </div>
                                    <div class="col-md-5">
                                        <label for="category_color" class="form-label">Couleur</label>
                                        <div class="d-flex align-items-center gap-2">
                                            <input type="color" class="form-control form-control-color" id="category_color" name="color">
                                            <span class="color-preview flex-shrink-0" id="categoryColorPreview"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal sponsor -->
    <div class="modal fade" id="sponsorModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <form id="sponsorForm" enctype="multipart/form-data">
                    <div class="modal-header border-0 pb-0">
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <div class="form-modal-header">
                            <div class="auth-icon" aria-hidden="true"><i class="bi bi-megaphone"></i></div>
                            <h5 class="page-title" id="sponsorModalTitle">Nouveau sponsor</h5>
                            <p class="page-subtitle">Le visuel s'affiche dans la card sponsor des événements et le pied de page de l'accueil.</p>
                        </div>
                        <input type="hidden" id="sponsor_id" name="id">

                        <div class="card mb-3">
                            <div class="card-body">
                                <h3 class="card-title">Partenaire</h3>
                                <div class="mb-3">
                                    <label for="sponsor_name" class="form-label required-field">Nom</label>
                                    <input type="text" class="form-control" id="sponsor_name" name="name" required maxlength="255">
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-7">
                                        <label for="sponsor_link_url" class="form-label">Lien du site partenaire</label>
                                        <input type="url" class="form-control" id="sponsor_link_url" name="link_url" placeholder="https://…">
                                    </div>
                                    <div class="col-md-5">
                                        <label for="sponsor_alt_text" class="form-label">Texte alternatif</label>
                                        <input type="text" class="form-control" id="sponsor_alt_text" name="alt_text" maxlength="255">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-body">
                                <h3 class="card-title">Visuel</h3>
                                <p class="form-intro">Fichier image (max 2 Mo) ou URL externe.</p>
                                <div class="row g-3 align-items-start">
                                    <div class="col-auto">
                                        <div class="sponsor-image-box" id="sponsorImageBox">
                                            <img id="sponsor_current_image" class="sponsor-image-preview" alt="Aperçu du visuel">
                                            <label class="image-upload-button">
                                                <i class="bi bi-upload"></i>
                                                <span>Choisir l'image</span>
                                                <input type="file" id="sponsor_image" name="image" accept="image/jpeg,image/png,image/webp,image/gif" class="d-none">
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col">
                                        <label for="sponsor_image_url" class="form-label">ou URL de l'image</label>
                                        <input type="url" class="form-control" id="sponsor_image_url" name="image_url" placeholder="https://…">
                                        <div class="form-text">En édition : laisser vide pour conserver l'image actuelle.</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3">
                            <div class="card-body">
                                <h3 class="card-title">Diffusion</h3>
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="sponsor_position" class="form-label">Ordre</label>
                                        <input type="number" class="form-control" id="sponsor_position" name="position" value="0">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="sponsor_start_date" class="form-label">Début d'affichage</label>
                                        <input type="date" class="form-control" id="sponsor_start_date" name="start_date">
                                    </div>
                                    <div class="col-md-4">
                                        <label for="sponsor_end_date" class="form-label">Fin d'affichage</label>
                                        <input type="date" class="form-control" id="sponsor_end_date" name="end_date">
                                    </div>
                                    <div class="col-12"><small class="text-muted">Dates vides = toujours visible.</small></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer border-0">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                        <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> Enregistrer</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.14.0/Sortable.min.js" integrity="sha384-vxc713BCZYoMxC6DlBK6K4M+gLAS8+63q7TtgB2+KZVn8GNafLKZCJ7Wk2S6ZEl1" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="/assets/js/admin/categories.js"></script>
    <script src="/assets/js/admin/sponsors.js"></script>
    <script src="/assets/js/admin/sponsor-stats.js"></script>
    <script>
      // Campagnes enregistrées — utilisées par mailing.js (select de la modale + envoi direct).
      window.MAILING_CAMPAIGNS = <?= json_encode($mailingCampaigns, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      window.MAILING_ACTIVE_COUNT = <?= (int) $mailingActiveCount ?>;
    </script>
    <script src="/assets/js/admin/mailing.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/admin/mailing.js') ?>"></script>
    <script src="/assets/js/admin/admin-dashboard.js?v=<?= filemtime(__DIR__ . '/../../public/assets/js/admin/admin-dashboard.js') ?>"></script>
    <script src="/assets/js/admin/dashboard-stats.js"></script>
    <script src="/assets/js/admin/subscriber-notifications-toggle.js"></script>
    <script src="/assets/js/admin/dashboard-kpis.js"></script>
    <script src="/assets/js/admin/notify-organizer.js"></script>
    <script>
    function updateEventStatus(eventId, status) {
        if (!confirm('Êtes-vous sûr de vouloir ' + (status === 'approved' ? 'approuver' : 'rejeter') + ' cet événement ?')) {
            return;
        }

        fetch('/api/admin/events/update_status.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                event_id: eventId,
                status: status
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Erreur: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Une erreur est survenue');
        });
    }

    function deleteEvent(eventId) {
        if (!confirm('Êtes-vous sûr de vouloir supprimer cet événement ?')) {
            return;
        }

        fetch('/api/admin/events/delete.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                event_id: eventId
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                location.reload();
            } else {
                alert('Erreur: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Une erreur est survenue');
        });
    }

    // Ancien filtre retiré (remplacé par admin-dashboard.js)

    </script>

</div>
    <?php include __DIR__ . '/../../templates/layouts/footer.php'; ?>
    <?php include __DIR__ . '/../../templates/layouts/footer.php'; ?>
