<?php
declare(strict_types=1);

/**
 * Boutons de navigation de la barre du haut, identiques sur toutes les pages :
 *   Board  |  Mon agenda  |  Conférences (professeur, admin)  |  Utilisateurs (admin)
 *
 * Prérequis : includes/auth.php chargé avant l'appel (user() et les constantes ROLE_*).
 * $pageCourante : 'board', 'agenda', 'conferences' ou 'utilisateurs' (le bouton de la page
 * affichée reçoit aria-current="page", pour pouvoir le mettre en valeur en CSS).
 *
 * Pour ajouter une page plus tard, il suffit d'ajouter une ligne dans $liens :
 * le bouton apparaîtra partout.
 */
function afficherNavigation(string $pageCourante): void
{
    $role = user()['role'] ?? null;

    // L'agenda dépend du rôle : administrateur -> adminAGENDA.php, tous les autres -> etudiantAGENDA.php
    $agenda = $role === ROLE_ADMIN ? 'adminAGENDA.php' : 'etudiantAGENDA.php';

    $liens = [
        ['board', 'boardSPHEA.php', 'Mon agenda'],
        ['agenda', $agenda, 'Mon interface'],
    ];
    if ($role === ROLE_ADMIN || $role === ROLE_PROFESSEUR) {
        $liens[] = ['conferences', 'conference.php', 'Conférences'];
    }
    if ($role === ROLE_ADMIN) {
        $liens[] = ['utilisateurs', 'crudSphea.php', 'Utilisateurs'];
    }

    foreach ($liens as [$cle, $url, $libelle]) {
        echo '<a class="btn btn--accent btn--sm" href="', $url, '"',
            $cle === $pageCourante ? ' aria-current="page"' : '',
            '>', $libelle, '</a>', "\n";
    }
}