-- =============================================================================
-- Migration : ciblage mailing Calendrier 2027
-- Date     : 2026-11-10
-- À exécuter dans phpMyAdmin sur la base de production.
-- (Déjà appliquée en local — les ALTER échoueront « duplicate column » si rejoués)
--
-- ORDRE : 1) importer les événements (docs/cal2027.sql)  2) exécuter ce fichier.
-- Si l'étape 4 tourne sur une table vide, la synchro n'ajoute aucun contact.
-- =============================================================================

-- 0) Table du calendrier 2027 (absente en prod ; IF NOT EXISTS = sûr si déjà là)
CREATE TABLE IF NOT EXISTS calendrier_2027 (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    federation  VARCHAR(20)  NULL,
    event_date  DATE         NULL,
    lieu        VARCHAR(160) NULL,
    type        VARCHAR(40)  NULL,
    club        VARCHAR(160) NULL,
    responsable VARCHAR(160) NULL,
    telephone   VARCHAR(60)  NULL,
    email       VARCHAR(190) NULL,
    notes       VARCHAR(255) NULL,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cal_email (email),
    KEY idx_cal_date  (event_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1) Provenance des contacts ('initiale', 'cal2027', …) — immuable ensuite
ALTER TABLE mailing_contacts
    ADD COLUMN source VARCHAR(40) NULL AFTER type,
    ADD KEY idx_mailing_source (source);

-- 2) Cible mémorisée par campagne (NULL = tous les contacts)
ALTER TABLE mailing_campaigns
    ADD COLUMN source VARCHAR(40) NULL AFTER body;

-- 3) Trace du rappel -30 jours sur chaque événement du calendrier
ALTER TABLE calendrier_2027
    ADD COLUMN reminder_sent_at DATETIME NULL;

-- 4) Synchro : emails uniques du calendrier → carnet d'adresses
--    (1 ligne réelle par email via JOIN sur MIN(id) — compatible ONLY_FULL_GROUP_BY ;
--     fallback club → responsable → lieu car mailing_contacts.club est NOT NULL ;
--     la source d'un contact existant n'est PAS écrasée — provenance immuable)
INSERT INTO mailing_contacts (club, contact_name, email, lieu, type, source, status)
SELECT COALESCE(NULLIF(c.club,''), NULLIF(c.responsable,''), NULLIF(c.lieu,''), 'Organisateur'),
       c.responsable, c.email, c.lieu, c.type, 'cal2027', 1
FROM calendrier_2027 c
JOIN (
    SELECT email, MIN(id) AS first_id
    FROM calendrier_2027
    WHERE email IS NOT NULL AND email != ''
    GROUP BY email
) x ON x.email = c.email AND x.first_id = c.id
ON DUPLICATE KEY UPDATE updated_at = NOW();
-- NB : la cible « cal2027 » d'une campagne = « email présent dans calendrier_2027 »
-- (voir send.php / count.php), indépendante de la colonne source.

-- 5) Les contacts pré-existants (source restée NULL) = liste initiale
UPDATE mailing_contacts SET source = 'initiale' WHERE source IS NULL OR source = '';

-- 6) Collation : mailing_logs (créée en utf8mb4_0900_ai_ci) doit pouvoir être
--    jointe à mailing_contacts (utf8mb4_unicode_ci) sur email → aligner,
--    sinon erreur 1267 « Illegal mix of collations » dans le dashboard
ALTER TABLE mailing_logs CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
