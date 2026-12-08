<?php


if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/roles.php';
require_once __DIR__ . '/../includes/db.php';

$email = $argv[1] ?? '';
$role  = $argv[2] ?? '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ['0', '1', '2', '3'], true)) {
    exit("Usage : php outils/creer_utilisateur.php <email> <role 0-3>\n");
}

echo 'Mot de passe (8 caractères minimum, visible à la saisie) : ';
$motDePasse = rtrim((string) fgets(STDIN), "\r\n");

if (strlen($motDePasse) < 8) {
    exit("Mot de passe trop court.\n");
}

try {
    db()->prepare('INSERT INTO User (role, email, mdp) VALUES (?, ?, ?)')
        ->execute([(int) $role, $email, password_hash($motDePasse, PASSWORD_DEFAULT)]);
    echo "Compte créé.\n";
} catch (PDOException $e) {
    echo $e->getCode() === '23000' ? "Cet e-mail existe déjà.\n" : 'Erreur : ' . $e->getMessage() . "\n";
    exit(1);
}
