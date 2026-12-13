<?php
declare(strict_types=1);

require_once __DIR__ . '/pdoSPHEA.php';
require_once __DIR__ . '/securite.php';

exigerRoles([1, 3]);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}

verifierCsrf();

$idConf = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$idConf) {
    http_response_code(400);
    exit('Identifiant de conférence invalide.');
}

$userId = (int) $_SESSION['utilisateur'];
$userRole = (int) $_SESSION['utilisateur']['role'];

$stmt = $pdo->prepare(
    "SELECT id_createur FROM `Conference` WHERE id = ?"
);
$stmt->execute([$idConf]);
$conf = $stmt->fetch();

if (!$conf) {
    http_response_code(404);
    exit('Conférence introuvable.');
}

/* Un professeur supprime uniquement ses propres conférences. */
if ($userRole !== 3 && (int) $conf['id_createur'] !== $userId) {
    http_response_code(403);
    exit('Vous n’avez pas le droit de supprimer cette conférence.');
}

try {
    $delete = $pdo->prepare("DELETE FROM `Conference` WHERE id = ?");
    $delete->execute([$idConf]);

    header('Location: conference.php?deleted=1');
    exit;
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('Une erreur est survenue pendant la suppression.');
}
