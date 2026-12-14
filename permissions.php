<?php
/**
 * Le seul fichier à modifier pour modifier un droit.
 *
 *   'oui' : toujours autorisé
 *   'ses' : seulement sur ses propres conférences
 */

return [
    ROLE_ETUDIANT => [
        'oui' => [
            'board.voir', 'accueil.voir', 'conference.voir',
            'inscription.creer',        
            'inscription.voir_nombre',
            'heures.valider',           
            'espace_etudiant.voir',           
        ],
        'ses' => [],
    ],

    ROLE_PROFESSEUR => [
        'oui' => [
            'board.voir', 'accueil.voir', 'conference.voir',
            'conference.voir_fermee', 'conference.voir_email_pro', 'conference.creer',
            'inscription.voir_nombre', 'inscription.voir_eleves',
            'videur.attribuer', 'profil_createur.voir',
            'compte.creer_eleve',
        ],
        'ses' => [
            'conference.modifier', 'conference.supprimer',
            'conference.attribuer_lieu', 'conference.deplacer',
            'presence.valider',
        ],
    ],

    ROLE_INTERVENANT => [
        'oui' => [
            'board.voir', 'accueil.voir', 'conference.voir', 'conference.creer',
            'inscription.voir_nombre', 'profil_createur.voir',
        ],
        'ses' => [
            'conference.voir_fermee', 'conference.voir_email_pro',
            'conference.modifier', 'conference.supprimer',
            'presence.valider',
        ],
    ],

    ROLE_ADMIN => [
        'oui' => [
            'board.voir', 'accueil.voir', 'conference.voir',
            'conference.voir_fermee', 'conference.voir_email_pro', 'conference.creer',
            'conference.modifier', 'conference.supprimer',
            'conference.attribuer_lieu', 'conference.deplacer',
            'inscription.creer',
            'inscription.voir_nombre', 'inscription.voir_eleves', 'inscription.voir_tous',
            'presence.valider', 'videur.attribuer', 'profil_createur.voir',
            'compte.gerer', 'compte.creer_eleve',
        ],
        'ses' => [],
    ],
];
