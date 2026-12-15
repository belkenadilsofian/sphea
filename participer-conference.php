<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';    // session, user(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/checkrightsSPHEA.php'; // verifierAcces()
require_once __DIR__ . '/includes/db.php';      // db()

/*
 * L'administrateur s'ajoute (ou se retire) comme participant d'une conférence.
 * Il utilise la table Inscription : la conférence apparaît ensuite dans son agenda,
 * car l'agenda affiche déjà les conférences auxquelles on est inscrit.
 */
verifierAcces([ROLE_ADMIN]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}

if (!csrfValide()) {
    http_response_code(403);
    exit('Requête invalide. Rechargez la page et réessayez.');
}

$idConf = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$idConf) {
    http_response_code(400);
    exit('Identifiant de conférence invalide.');
}

$participer = ($_POST['participer'] ?? '') === '1';   // 1 = je participe, 0 = je ne participe plus
$pdo        = db();
$userId     = user()['id'];

$requete = $pdo->prepare('SELECT 1 FROM `Conference` WHERE id = ?');
$requete->execute([$idConf]);
if (!$requete->fetchColumn()) {
    http_response_code(404);
    exit('Conférence introuvable.');
}

try {
    if ($participer) {
        // Pas de doublon si l'administrateur est déjà inscrit
        $requete = $pdo->prepare('SELECT 1 FROM `Inscription` WHERE id_conference = ? AND id_user = ?');
        $requete->execute([$idConf, $userId]);

        if (!$requete->fetchColumn()) {
            $pdo->prepare('INSERT INTO `Inscription` (id_conference, id_user) VALUES (?, ?)')
                ->execute([$idConf, $userId]);
        }
        header('Location: conference.php?participe=1');
    } else {
        $pdo->prepare('DELETE FROM `Inscription` WHERE id_conference = ? AND id_user = ?')
            ->execute([$idConf, $userId]);
        header('Location: conference.php?retire=1');
    }
    exit;
} catch (Throwable $exception) {
    error_log($exception->getMessage());
    header('Location: conference.php?erreur=participation');
    exit;
}