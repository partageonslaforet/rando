-- Migration : champ "Informations supplémentaires" (URL) sur les événements
-- Date : 2026-11-23
-- Description : lien externe optionnel affiché dans la barre latérale de
--               l'événement, sous la section Contacts (ouverture nouvel onglet).
-- À exécuter dans phpMyAdmin.

ALTER TABLE `events`
    ADD COLUMN `info_url` VARCHAR(512) DEFAULT NULL AFTER `organisation`;

ALTER TABLE `draft_events`
    ADD COLUMN `info_url` VARCHAR(512) DEFAULT NULL AFTER `organisation`;
