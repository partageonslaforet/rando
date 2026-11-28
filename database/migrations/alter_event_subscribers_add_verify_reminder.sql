-- Migration: Rappel automatique de vérification d'abonnement
-- Date: 2026-11-28
-- Description: Marque l'envoi du rappel (une seule fois) aux abonnés
--              dont l'email n'a pas été vérifié dans les 3 h.
-- À exécuter via phpMyAdmin.

ALTER TABLE `event_subscribers`
    ADD COLUMN `verify_reminder_sent_at` DATETIME NULL DEFAULT NULL AFTER `verified_at`;
