<?php

/**
 * Redirige si l'utilisateur n'est pas connecté ou si son rôle n'est pas autorisé.
 * Exemple : verifierAcces([ROLE_PROFESSEUR, ROLE_ADMIN]);
 * (roles.php doit être chargé avant l'appel.)
 */
function verifierAcces(array $rolesAutorises, string $redirection = 'boardSPHEA.php'): void
{
    if (
        !isset($_SESSION['utilisateur']) ||
        !isset($_SESSION['utilisateur']['role']) ||
        !in_array((int) $_SESSION['utilisateur']['role'], $rolesAutorises, true)
    ) {
        header('Location: ' . $redirection);
        exit;
    }
}
