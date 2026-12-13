<?php
/**
 *   require_once __DIR__ . '/includes/auth.php';
 *
 *   exiger('conference.creer');                  // protège une page
 *   if (peut('conference.modifier', $conf)) {}   // renvoie true ou false
 *
 * Pages d'administration : voir verifierAcces([ROLE_ADMIN]) dans checkrightsSPHEA.php.
 */

require_once __DIR__ . '/../config/roles.php';

// Relatif : fonctionne quel que soit le nom du dossier du projet sur le serveur.
// Toutes les pages qui appellent exiger() sont à la racine, à côté de connexion.php.
const URL_CONNEXION = 'connexion.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}


/** À appeler après avoir vérifié le mot de passe. */
function connecter(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'         => (int) $user['id'],
        'email'      => (string) ($user['email'] ?? ''),
        'role'       => (int) $user['role'],
        'est_videur' => !empty($user['est_videur']),
    ];
}

function deconnecter(): void
{
    $_SESSION = [];
    session_destroy();
}

/** L'utilisateur connecté (id, email, role, est_videur) ou null. */
function user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/**
 * L'utilisateur connecté a-t-il ce droit ?
 * $conf (ligne de la table conference) nécessaire pour les droits d'une conférence.
 */
function peut(string $permission, ?array $conf = null): bool
{
    static $droits = null;
    $droits ??= require __DIR__ . '/../config/permissions.php';

    // Une faute de frappe doit se voir tout de suite.
    $connues = array_merge(...array_column($droits, 'oui'), ...array_column($droits, 'ses'));
    if (!in_array($permission, $connues, true)) {
        throw new InvalidArgumentException("Permission inconnue : $permission");
    }

    $user = user();
    if ($user === null) {
        return false;
    }

    if ($permission === 'presence.valider' && $user['est_videur']) {
        return true;
    }

    if ($permission === 'conference.voir' && empty($conf['visibilite'])) {
        return $conf !== null && peut('conference.voir_fermee', $conf);
    }

    if ($permission === 'inscription.creer' && empty($conf['visibilite'])) {
        return false;
    }

    $role = $droits[$user['role']] ?? ['oui' => [], 'ses' => []];

    return in_array($permission, $role['oui'], true)
        || (in_array($permission, $role['ses'], true) && estSaConference($conf));
}

/** Créateur, professeur référent ou intervenant de la conférence. */
function estSaConference(?array $conf): bool
{
    $user = user();
    if ($user === null || $conf === null) {
        return false;
    }

    $colonnes = ['id_createur'];
    if ($user['role'] === ROLE_PROFESSEUR) {
        $colonnes[] = 'id_prof_referent';
    }
    if ($user['role'] === ROLE_INTERVENANT) {
        $colonnes[] = 'id_intervenant';
    }

    foreach ($colonnes as $colonne) {
        if ((int) ($conf[$colonne] ?? 0) === $user['id']) {
            return true;
        }
    }

    return false;
}

function exiger(string $permission, ?array $conf = null): void
{
    if (user() === null) {
        header('Location: ' . URL_CONNEXION);
        exit;
    }

    if (!peut($permission, $conf)) {
        http_response_code(403);
        require __DIR__ . '/403.php';
        exit;
    }
}


/** À mettre dans chaque formulaire en POST. */
function champCsrf(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));

    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

/** À vérifier avant de traiter un formulaire. */
function csrfValide(): bool
{
    return isset($_SESSION['csrf'])
        && is_string($_POST['csrf'] ?? null)
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}