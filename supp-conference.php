<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';    // session, user(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/checkrightsSPHEA.php'; // verifierAcces()
require_once __DIR__ . '/includes/db.php';      // db()

verifierAcces([ROLE_PROFESSEUR, ROLE_ADMIN]);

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

$pdo      = db();
$userId   = user()['id'];
$estAdmin = user()['role'] === ROLE_ADMIN;

$requete = $pdo->prepare('SELECT id_createur FROM `Conference` WHERE id = ?');
$requete->execute([$idConf]);
$conf = $requete->fetch();

if (!$conf) {
    http_response_code(404);
    exit('Conférence introuvable.');
}

/* Un professeur supprime uniquement ses propres conférences. */
if (!$estAdmin && (int) $conf['id_createur'] !== $userId) {
    http_response_code(403);
    exit('Vous n’avez pas le droit de supprimer cette conférence.');
}

try {
    $pdo->beginTransaction();

    // On retire d'abord ce qui dépend de la conférence, sinon les clés étrangères bloquent.
    $pdo->prepare('DELETE FROM `conference_classe` WHERE id_conference = ?')->execute([$idConf]);
    $pdo->prepare('DELETE FROM `Inscription` WHERE id_conference = ?')->execute([$idConf]);
    $pdo->prepare('DELETE FROM `Conference` WHERE id = ?')->execute([$idConf]);

    $pdo->commit();
    header('Location: conference.php?deleted=1');
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($exception->getMessage());
    header('Location: conference.php?erreur=suppression');
    exit;
}