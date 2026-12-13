<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
 * Convention de session attendue après connexion :
 * $_SESSION['user_id']   = identifiant de User.id
 * $_SESSION['user_role'] = valeur de User.role (0, 1, 2 ou 3)
 */

function exigerConnexion(): void
{
    if (!isset($_SESSION['utilisateur'], $_SESSION['utilisateur']['role'])) {
        header('Location: index.php');
        exit;
    }
}

function exigerRoles(array $roles): void
{
    exigerConnexion();

    if (!in_array((int) $_SESSION['utilisateur']['role'], $roles, true)) {
        http_response_code(403);
        exit('Accès refusé.');
    }
}

function jetonCsrf(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verifierCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        http_response_code(400);
        exit('Requête invalide. Rechargez la page et réessayez.');
    }
}

function h($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}
