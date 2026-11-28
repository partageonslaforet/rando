<?php
/**
 * localisation: templates/layouts/modals.php
 * Role: Layout : Modals
 * Usage: Chargement centralisé des modales du site
 * Dépendances: templates/modals/*.php
 */
// Inclusion des modales
$modalFiles = [
    'contact' => __DIR__ . '/../modals/contact.php',
    'forgot-password' => __DIR__ . '/../modals/forgot-password.php',
    'login' => __DIR__ . '/../modals/login.php',
    'register' => __DIR__ . '/../modals/register.php',
    'reset-password' => __DIR__ . '/../modals/reset-password.php',
    'subscribers' => __DIR__ . '/../modals/subscribers.php',
    'subscribe-reminder' => __DIR__ . '/../modals/subscribe-reminder.php',
    'manage-subscribers' => __DIR__ . '/../modals/manage-subscribers.php',
    'subscriber-verified' => __DIR__ . '/../modals/subscriber-verified.php',
    'guide' => __DIR__ . '/../modals/guide.php',
    'legal' => __DIR__ . '/../modals/legal.php'
];

foreach ($modalFiles as $name => $file) {
    if (file_exists($file)) {
        include $file;
    }
}
?>
