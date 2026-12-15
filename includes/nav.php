<?php
declare(strict_types=1);

/**
 * Boutons de navigation de la barre du haut, identiques sur toutes les pages.
 *
 *   Administrateur : Board | Mon agenda (adminAGENDA.php)    | Conférences (gestion) | Utilisateurs
 *   Professeur     :         Mon agenda (boardSPHEA.php)     | Conférences (gestion)
 *   Intervenant    :         Mon agenda (boardSPHEA.php)
 *   Étudiant       : Board | Mon agenda (etudiantAGENDA.php) | Conférences (inscriptions, conferences.php)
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

    // Chaque rôle a sa page d'agenda. Professeurs et intervenants n'ont pas la permission
    // « espace_etudiant.voir » : ils utilisent l'agenda de base (boardSPHEA.php).
    if ($role === ROLE_ADMIN) {
        $agenda = 'adminAGENDA.php';
    } elseif ($role === ROLE_ETUDIANT) {
        $agenda = 'etudiantAGENDA.php';
    } else {
        $agenda = 'boardSPHEA.php';
    }
    $agendaEstLeBoard = $agenda === 'boardSPHEA.php';

    $liens = [];
    if (!$agendaEstLeBoard) {   // sinon « Board » et « Mon agenda » seraient le même bouton
        $liens[] = ['board', 'boardSPHEA.php', 'Board'];
    }
    $liens[] = ['agenda', $agenda, 'Mon agenda'];

    if ($role === ROLE_ETUDIANT) {
        $liens[] = ['conferences', 'conferences.php', 'Conférences'];
    }
    if ($role === ROLE_ADMIN || $role === ROLE_PROFESSEUR) {
        $liens[] = ['conferences', 'conference.php', 'Conférences'];
    }
    if ($role === ROLE_ADMIN) {
        $liens[] = ['utilisateurs', 'crudSphea.php', 'Utilisateurs'];
    }

    foreach ($liens as [$cle, $url, $libelle]) {
        $courant = $cle === $pageCourante
            || ($cle === 'agenda' && $agendaEstLeBoard && $pageCourante === 'board');

        echo '<a class="btn btn--accent btn--sm" href="', $url, '"',
            $courant ? ' aria-current="page"' : '',
            '>', $libelle, '</a>', "\n";
    }
}