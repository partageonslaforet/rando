<?php
/**
 * localisation: templates/emails/admin_new_registration.php
 * Role: Email : Notification admin d'une nouvelle inscription
 *       (utilisateur / organisation / abonné)
 * Usage: Corps du mail envoye a l'administrateur
 * Variables attendues:
 *   - $type  string  'user' | 'organization' | 'subscriber'
 *   - $data  array   ['title' => string, 'fields' => [label => value], 'admin_link' => ?string]
 * Dépendances: templates/emails/_layout.php
 */
?>
<?php
$titles = [
    'user'         => 'Nouvel utilisateur inscrit',
    'organization' => 'Nouvelle organisation créée',
    'subscriber'   => 'Nouvel abonné aux notifications',
];
if (!isset($data) || !is_array($data)) {
    $data = [];
}
$headerTitle = $titles[$type ?? 'user'] ?? $titles['user'];
$headerClass = '';
$docTitle = $headerTitle . ' - ' . ($brand ?? 'Partageons la Forêt');
$fields = is_array($data['fields'] ?? null) ? $data['fields'] : [];
$adminLink = (string)($data['admin_link'] ?? '');
ob_start();
?>
        <div class="card">
          <div class="card-title"><?= htmlspecialchars((string)($data['title'] ?? $headerTitle), ENT_QUOTES, 'UTF-8') ?></div>
          <?php foreach ($fields as $label => $value): ?>
          <div class="field"><span class="label"><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?> :</span> <span class="value"><?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?></span></div>
          <?php endforeach; ?>
        </div>
        <?php if ($adminLink !== ''): ?>
        <div style="text-align: center;">
          <a href="<?= htmlspecialchars($adminLink, ENT_QUOTES, 'UTF-8') ?>" class="button">Ouvrir l'administration</a>
        </div>
        <?php endif; ?>
        <p class="muted">Notification automatique d'inscription.</p>
<?php
$content = ob_get_clean();
include __DIR__ . '/_layout.php';
