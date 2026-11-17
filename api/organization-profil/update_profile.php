<?php
/**
 * Mise à jour du profil organisateur de l'utilisateur connecté.
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../src/Models/organizer_profile.php';

header('Content-Type: application/json');

try {
    // Vérifier si l'utilisateur est connecté
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        throw new Exception('Non autorisé');
    }

    // Initialiser la connexion à la base de données
    $db = getConnection();
    
    // Créer l'instance
    $organizerProfile = new OrganizerProfile($db, $_SESSION['user_id']);

    // Récupérer les données du formulaire
    $profileData = [
        'name' => $_POST['name'] ?? '',
        'address' => $_POST['address'] ?? null,
        'description' => $_POST['description'] ?? null,
        'website' => $_POST['website'] ?? null,
        'phone' => $_POST['phone'] ?? null,
        'email' => $_POST['email'] ?? null
    ];

    // Valider les données requises
    if (empty($profileData['name'])) {
        throw new Exception('Le nom est requis');
    }

    // Nettoyer les données
    $profileData = array_map(function($value) {
        return $value ? strip_tags(trim($value)) : null;
    }, $profileData);

    // Créer ou mettre à jour le profil
    $profile_id = !empty($_POST['profile_id']) ? intval($_POST['profile_id']) : null;
    $result = $organizerProfile->createOrUpdate($profileData, $profile_id);

    // Gérer l'upload du logo si présent
    $logoPath = null;
    if (!empty($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $logoPath = $organizerProfile->uploadLogo($_FILES['logo'], $result);
    }

    // Notification admin : nouvelle organisation (création uniquement, best-effort)
    if ($profile_id === null) {
        try {
            require_once __DIR__ . '/../../includes/mailer.php';
            require_once __DIR__ . '/../../logs/error.log.php';
            $userEmail = $_SESSION['user']['email'] ?? ($_SESSION['user_email'] ?? null);
            $adminTo = defined('CONTACT_TO_EMAIL') ? CONTACT_TO_EMAIL : 'rando@partageonslaforet.be';
            $adminLink = defined('APP_URL') ? rtrim(APP_URL, '/') . '/pages/admin/dashboard.php' : '';
            (new Mailer())->sendAdminRegistrationEmail($adminTo, 'organization', [
                'title' => $profileData['name'],
                'fields' => array_filter([
                    'Nom' => $profileData['name'],
                    'Email contact' => $profileData['email'],
                    'Téléphone' => $profileData['phone'],
                    'Site web' => $profileData['website'],
                    'Adresse' => $profileData['address'],
                    'Compte utilisateur' => $userEmail,
                ]),
                'admin_link' => $adminLink,
            ]);
        } catch (\Throwable $e) {
            if (function_exists('logError')) {
                logError('api/organization-profil/update_profile.php', 'Notif admin nouvelle organisation echouee', ['error' => $e->getMessage()]);
            }
        }
    }

    // Invalider le cache de la pastille header : l'utilisateur a désormais un profil
    $_SESSION['has_organizer_profile'] = true;

    // Préparer la réponse
    $response = [
        'success' => true,
        'message' => 'Profil mis à jour avec succès',
        'profile_id' => $result,
        'logo_path' => $logoPath
    ];

    echo json_encode($response);

} catch (Exception $e) {
    if (!in_array(http_response_code(), [400, 401], true)) {
        http_response_code($e->getMessage() === 'Le nom est requis' ? 400 : 500);
    }
    $response = [
        'success' => false,
        'message' => $e->getMessage()
    ];
    echo json_encode($response);
}
