-- =============================================================================
-- Registre des sources de contacts du carnet mailing.
-- 1 ligne = 1 table source : où lire les contacts + mapping de colonnes +
-- code `source` affiché (badge/filtre). Déclarer ici toute nouvelle table
-- (calendrier_2028, abcXXXX, …) = zéro code à modifier ensuite.
-- MySQL : index inline (CREATE INDEX IF NOT EXISTS n'existe pas).
-- =============================================================================

CREATE TABLE IF NOT EXISTS mailing_sync_sources (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    table_name      VARCHAR(64) NOT NULL,           -- nom exact de la table source
    source          VARCHAR(40) NOT NULL,           -- badge/filtre : cal2027, abc2028, …
    enabled         TINYINT(1)  NOT NULL DEFAULT 1, -- 0 = ignorée par la synchro
    col_email       VARCHAR(64) NOT NULL,           -- colonne email (obligatoire)
    col_club        VARCHAR(64) NULL,
    col_responsable VARCHAR(64) NULL,
    col_lieu        VARCHAR(64) NULL,
    col_type        VARCHAR(64) NULL,
    created_at      DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_sync_table (table_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Source existante pré-déclarée
INSERT INTO mailing_sync_sources
    (table_name, source, col_email, col_club, col_responsable, col_lieu, col_type)
VALUES
    ('calendrier_2027', 'cal2027', 'email', 'club', 'responsable', 'lieu', 'type');
