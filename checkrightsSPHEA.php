<?php

/**
 * Redirige si l'utilisateur n'est pas connecté ou si son rôle n'est pas autorisé.
 * Exemple : verifierAcces([ROLE_PROFESSEUR, ROLE_ADMIN]);
 * (includes/auth.php doit être chargé avant l'appel : il fournit user() et charge roles.php.)
 */
function verifierAcces(array $rolesAutorises, string $redirection = 'boardSPHEA.php'): void
{
    $utilisateur = user();

    if ($utilisateur === null || !in_array($utilisateur['role'], $rolesAutorises, true)) {
        header('Location: ' . $redirection);
        exit;
    }
}