<?php
declare(strict_types=1);

/**
 * Conférences auxquelles l'utilisateur participe entre $debut (inclus) et $fin (exclue).
 *
 * Il participe s'il remplit au moins une de ces conditions :
 *   1. il est inscrit à la conférence ;
 *   2. il est rattaché (élève, prof ou RP) à une classe concernée ;
 *   3. il est l'intervenant ;
 *   4. il est le professeur référent.
 *
 * EXISTS évite les doublons quand plusieurs conditions sont vraies.
 * Les colonnes sont listées une à une : email_pro ne doit JAMAIS être sélectionné.
 */
function conferencesDeLaSemaine(
    PDO $pdo,
    int $idUtilisateur,
    DateTimeImmutable $debut,
    DateTimeImmutable $fin
): array {
    $sql = <<<'SQL'
        SELECT c.id,
            c.nom,
            c.nom_intervenant,
            c.entreprise_intervenant,
            c.description,
            c.date,
            c.duree_minutes,
            ref.email AS referent_email
        FROM Conference c
        LEFT JOIN `User` ref ON ref.id = c.id_prof_referent
         WHERE c.date >= :debut
          AND c.date <  :fin
          AND (
                EXISTS (SELECT 1
                        FROM Inscription ins
                        WHERE ins.id_conference = c.id
                          AND ins.id_user = :id_inscrit)
             OR EXISTS (SELECT 1
                        FROM conference_classe cc
                        JOIN Association_Classe_User acu ON acu.id_classe = cc.id_classe
                        WHERE cc.id_conference = c.id
                          AND acu.id_user = :id_membre)
             OR c.id_intervenant   = :id_intervenant
             OR c.id_prof_referent = :id_referent
          )
        ORDER BY c.date, c.id
        SQL;

    $requete = $pdo->prepare($sql);
    // Un nom par emplacement : PDO natif interdit de réutiliser un paramètre nommé
    $requete->execute([
        'debut'          => $debut->format('Y-m-d H:i:s'),
        'fin'            => $fin->format('Y-m-d H:i:s'),
        'id_inscrit'     => $idUtilisateur,
        'id_membre'      => $idUtilisateur,
        'id_intervenant' => $idUtilisateur,
        'id_referent'    => $idUtilisateur,
    ]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * TOUTES les conférences entre $debut (inclus) et $fin (exclue), quel que soit
 * le compte concerné. Sert à l'affichage d'accueil (index.php).
 *
 * Mêmes colonnes que conferencesDeLaSemaine() : rien de sensible n'est renvoyé.
 */
function toutesLesConferences(
    PDO $pdo,
    DateTimeImmutable $debut,
    DateTimeImmutable $fin
): array {
    $sql = <<<'SQL'
        SELECT c.id,
            c.nom,
            c.nom_intervenant,
            c.description,
            c.date,
            c.duree_minutes,
            c.lieu
        FROM Conference c
        WHERE c.date >= :debut
        AND c.date <  :fin
        ORDER BY c.date, c.id
        SQL;

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'debut' => $debut->format('Y-m-d H:i:s'),
        'fin'   => $fin->format('Y-m-d H:i:s'),
    ]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}