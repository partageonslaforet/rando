<?php
/**
 * Template: Email de vérification d'abonnement
 * Variables disponibles: $email, $verificationUrl (injectées par api/subscribers/register.php)
 */
/** @var string $verificationUrl */
$verificationUrl ??= '';
$reminderMode = $reminderMode ?? false; // true = rappel auto 3 h (cron)
$headerTitle = $reminderMode ? 'Rappel d’activation' : 'Confirmation d’abonnement';
$headerClass = '';
$title = $reminderMode ? 'Activez vos notifications' : 'Confirmez votre abonnement';
ob_start();
?>
        <p>Bonjour,</p>

        <?php if ($reminderMode): ?>
        <p>Vous vous êtes inscrit·e aux notifications de randonnées sur rando.partageonslaforet.be, mais votre abonnement n'est pas encore activé. Cliquez sur le bouton ci-dessous pour activer vos notifications :</p>
        <?php else: ?>
        <p>Merci de vous être abonné à nos notifications d'événements ! Pour confirmer votre adresse email et activer votre abonnement, veuillez cliquer sur le bouton ci-dessous :</p>
        <?php endif; ?>

        <div style="text-align: center;">
            <a href="<?= htmlspecialchars($verificationUrl) ?>" class="button">Confirmer mon email</a>
        </div>

        <p>Ou copiez et collez ce lien dans votre navigateur :</p>
        <p class="link-box"><?= htmlspecialchars($verificationUrl) ?></p>

        <p>Ce lien expirera dans 24 heures.</p>

        <p class="muted">Si vous n'avez pas demandé cet abonnement, vous pouvez ignorer cet email.</p>

        <p>À bientôt sur Partageons La Forêt !<br>
        L'équipe</p>
<?php
$content = ob_get_clean();
include __DIR__ . '/_layout.php';
