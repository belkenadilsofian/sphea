<?php
declare(strict_types=1);

/**
 * Règles de l'interface étudiant.
 *
 *  - Une conférence fermée (visibilite = 0, pas encore validée par l'admin) est invisible.
 *  - Avec des classes participantes : visible par leurs élèves seuls, inscrits d'office.
 *  - Sans classe : visible par tous les étudiants, inscription libre.
 *  - Pas d'inscription à deux conférences qui se chevauchent.
 *  - Désinscription possible jusqu'à la fin de la demi-journée précédente.
 *
 * Les inscriptions d'office ne sont PAS écrites dans la table Inscription :
 * elles se déduisent de conference_classe et Association_Classe_User.
 */

/** Conférences visibles par l'étudiant, à partir de la veille (email_pro jamais sélectionné). */
function conferencesPourEtudiant(PDO $pdo, int $idEtudiant, DateTimeImmutable $maintenant): array
{
    $requete = $pdo->prepare(<<<'SQL'
        SELECT c.id, c.nom, c.nom_intervenant, c.description, c.date, c.duree_minutes,
               c.nombre_places, c.visibilite,
               EXISTS (SELECT 1 FROM conference_classe cc
                       WHERE cc.id_conference = c.id) AS reservee,
               EXISTS (SELECT 1 FROM Inscription i
                       WHERE i.id_conference = c.id AND i.id_user = :id_inscrit) AS inscrit,
               (SELECT COUNT(*) FROM Inscription i
                WHERE i.id_conference = c.id) AS nb_inscrits
        FROM Conference c
        WHERE c.visibilite = 1
          AND c.date >= :depuis
          AND (
                NOT EXISTS (SELECT 1 FROM conference_classe cc WHERE cc.id_conference = c.id)
             OR EXISTS (SELECT 1
                        FROM conference_classe cc
                        JOIN Association_Classe_User acu ON acu.id_classe = cc.id_classe
                        WHERE cc.id_conference = c.id
                          AND acu.id_user = :id_eleve
                          AND acu.fonction = 'élève')
          )
        ORDER BY c.date, c.id
        SQL);
    $requete->execute([
        'id_inscrit' => $idEtudiant,
        'id_eleve'   => $idEtudiant,
        'depuis'     => $maintenant->modify('-1 day')->format('Y-m-d 00:00:00'),
    ]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/** [début, fin] d'une conférence, dans le fuseau de $maintenant. */
function horaires(array $conf, DateTimeZone $fuseau): array
{
    $debut = new DateTimeImmutable($conf['date'], $fuseau);

    return [$debut, $debut->modify('+' . (int) $conf['duree_minutes'] . ' minutes')];
}

/** Réservée à une classe de l'étudiant (inscrit d'office) ou inscription volontaire. */
function participe(array $conf): bool
{
    return $conf['reservee'] || $conf['inscrit'];
}

/** Première conférence suivie par l'étudiant qui chevauche $conf, ou null. */
function conflit(array $conf, array $conferences, DateTimeZone $fuseau): ?array
{
    [$debut, $fin] = horaires($conf, $fuseau);

    foreach ($conferences as $autre) {
        if ($autre['id'] === $conf['id'] || !participe($autre)) {
            continue;
        }
        [$autreDebut, $autreFin] = horaires($autre, $fuseau);
        // Une conférence qui commence quand l'autre finit n'est pas un chevauchement.
        if ($debut < $autreFin && $autreDebut < $fin) {
            return $autre;
        }
    }

    return null;
}

/**
 * Dernier instant (exclu) pour se désinscrire : le début de la demi-journée de la conférence.
 * Conférence l'après-midi : le jour même à 12 h. Le matin : le jour même à 0 h.
 */
function limiteDesinscription(array $conf, DateTimeZone $fuseau): DateTimeImmutable
{
    [$debut] = horaires($conf, $fuseau);

    return $debut->setTime((int) $debut->format('H') < 12 ? 0 : 12, 0);
}

/** Pourquoi l'inscription est impossible, ou null si elle est possible. */
function refusInscription(array $conf, array $conferences, DateTimeImmutable $maintenant): ?string
{
    $fuseau = $maintenant->getTimezone();

    if (participe($conf)) {
        return 'Vous êtes déjà inscrit à cette conférence.';
    }
    if (horaires($conf, $fuseau)[0] <= $maintenant) {
        return 'Cette conférence a déjà commencé.';
    }
    if ($conf['nombre_places'] !== null && $conf['nb_inscrits'] >= $conf['nombre_places']) {
        return 'Cette conférence est complète.';
    }
    $autre = conflit($conf, $conferences, $fuseau);

    return $autre === null ? null : 'Horaire en conflit avec « ' . $autre['nom'] . ' ».';
}

function trouverConference(array $conferences, int $id): ?array
{
    foreach ($conferences as $conf) {
        if ((int) $conf['id'] === $id) {
            return $conf;
        }
    }

    return null;
}

/** Inscrit l'étudiant. Renvoie null si c'est fait, sinon le motif du refus. */
function inscrire(PDO $pdo, int $idEtudiant, int $idConference, DateTimeImmutable $maintenant): ?string
{
    $pdo->beginTransaction();
    try {
        // Verrous : pas deux inscriptions simultanées du même étudiant (chevauchement)
        // ni sur la même conférence (dernière place).
        $pdo->prepare('SELECT id FROM User WHERE id = ? FOR UPDATE')->execute([$idEtudiant]);
        $pdo->prepare('SELECT id FROM Conference WHERE id = ? FOR UPDATE')->execute([$idConference]);

        $conferences = conferencesPourEtudiant($pdo, $idEtudiant, $maintenant);
        $conf = trouverConference($conferences, $idConference);

        $refus = $conf === null || !peut('inscription.creer', $conf)
            ? 'Conférence indisponible.'
            : refusInscription($conf, $conferences, $maintenant);

        if ($refus === null) {
            $pdo->prepare('INSERT INTO Inscription (id_user, id_conference) VALUES (?, ?)')
                ->execute([$idEtudiant, $idConference]);
        }
        $pdo->commit();

        return $refus;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Désinscrit l'étudiant. Renvoie null si c'est fait, sinon le motif du refus. */
function desinscrire(PDO $pdo, int $idEtudiant, int $idConference, DateTimeImmutable $maintenant): ?string
{
    $conf = trouverConference(conferencesPourEtudiant($pdo, $idEtudiant, $maintenant), $idConference);

    if ($conf === null || !$conf['inscrit']) {
        return "Vous n'êtes pas inscrit à cette conférence.";
    }
    if ($conf['reservee']) {
        return 'Cette conférence est obligatoire pour votre classe.';
    }
    if ($maintenant >= limiteDesinscription($conf, $maintenant->getTimezone())) {
        return 'Le délai de désinscription est dépassé.';
    }

    $pdo->prepare('DELETE FROM Inscription WHERE id_user = ? AND id_conference = ?')
        ->execute([$idEtudiant, $idConference]);

    return null;
}
