<?php
declare(strict_types=1);

// Tous les require se font AVANT le moindre affichage (sinon header() échoue).
require_once __DIR__ . '/includes/auth.php';   // session, user(), exiger(), champCsrf() (charge aussi roles.php)
require_once __DIR__ . '/includes/db.php';     // db()
require_once __DIR__ . '/includes/nav.php';    // afficherNavigation()
require_once __DIR__ . '/fonctions.php';       // e(), afficher(), lundiDeLaSemaine(), dateEnFrancais(), dureeEnTexte()

exiger('espace_etudiant.voir');   // réservé aux étudiants (voir config/permissions.php)

/**
 * Conférences auxquelles l'étudiant participe entre $debut (inclus) et $fin (exclue).
 * Mêmes règles que includes/inscriptions.php (page conferences.php) :
 *  - une conférence fermée (visibilite = 0) est invisible ;
 *  - inscrit d'office si une classe de l'étudiant (fonction « élève ») est concernée ;
 *  - ou inscrit volontairement (table Inscription).
 * email_pro n'est jamais sélectionné.
 */
function conferencesAgendaEtudiant(PDO $pdo, int $idEtudiant, DateTimeImmutable $debut, DateTimeImmutable $fin): array
{
    $requete = $pdo->prepare(<<<'SQL'
        SELECT c.id, c.nom, c.nom_intervenant, c.entreprise_intervenant, c.description,
               c.date, c.duree_minutes, c.lieu,
               EXISTS (SELECT 1
                       FROM conference_classe cc
                       JOIN Association_Classe_User acu ON acu.id_classe = cc.id_classe
                       WHERE cc.id_conference = c.id
                         AND acu.id_user = :id_eleve
                         AND acu.fonction = 'élève') AS reservee,
               EXISTS (SELECT 1
                       FROM Inscription i
                       WHERE i.id_conference = c.id
                         AND i.id_user = :id_inscrit) AS inscrit
        FROM Conference c
        WHERE c.visibilite = 1
          AND c.date >= :debut
          AND c.date <  :fin
        HAVING reservee = 1 OR inscrit = 1
        ORDER BY c.date, c.id
        SQL);
    $requete->execute([
        'id_eleve'   => $idEtudiant,
        'id_inscrit' => $idEtudiant,
        'debut'      => $debut->format('Y-m-d H:i:s'),
        'fin'        => $fin->format('Y-m-d H:i:s'),
    ]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

$user   = user();
$fuseau = new DateTimeZone('Europe/Paris');

// Lundi de la semaine affichée (?semaine=2026-W51), sinon semaine en cours
$lundi = lundiDeLaSemaine($_GET['semaine'] ?? null, new DateTimeImmutable('now', $fuseau));

// Conférences de la semaine classées par jour : ['2026-12-17' => [conf, conf], ...]
$conferencesParJour = [];
foreach (conferencesAgendaEtudiant(db(), $user['id'], $lundi, $lundi->modify('+7 days')) as $conf) {
    $conferencesParJour[substr($conf['date'], 0, 10)][] = $conf;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA – Mon agenda</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="brand" href="boardSPHEA.php">SPHEA</a>
            <div class="cluster">
                <span class="user-chip"><?= e($user['email'] ?? '') ?></span>
                <?php afficherNavigation('agenda'); ?>
                <form method="post" action="deconnexion.php">
                    <?= champCsrf() ?>
                    <button class="btn btn--accent btn--sm" type="submit">Se déconnecter</button>
                </form>
            </div>
        </div>
    </header>

    <main class="main">
        <div class="container">
            <h1 class="title-accent mb-4">Mon agenda</h1>
            <h2 class="mb-4">Semaine du <?= e(lcfirst(dateEnFrancais($lundi))) ?> au <?= e(lcfirst(dateEnFrancais($lundi->modify('+4 days')))) ?></h2>

            <?php if (!$conferencesParJour): ?>
                <p class="alert alert--info mb-4">
                    Aucune conférence pour vous cette semaine.
                    <a href="conferences.php">Voir les conférences ouvertes pour s'inscrire.</a>
                </p>
            <?php endif; ?>

            <div class="board">
                <?php for ($n = 0; $n < 5; $n++): ?>
                    <?php
                    $jour = $lundi->modify("+$n days");
                    $duJour = $conferencesParJour[$jour->format('Y-m-d')] ?? [];
                    ?>
                    <section class="board__day<?= $jour->format('Y-m-d') === (new DateTimeImmutable('now', $fuseau))->format('Y-m-d') ? ' is-today' : '' ?>">
                        <h3 class="board__day-title"><?= e(dateEnFrancais($jour)) ?></h3>
                        <div class="board__slot">

                        <?php if (!$duJour): ?>
                            <p class="text-sm text-muted">Aucune conférence</p>
                        <?php endif; ?>

                        <?php foreach ($duJour as $conf): ?>
                            <?php
                            $debut = new DateTimeImmutable($conf['date'], $fuseau);
                            $duree = (int) $conf['duree_minutes'];
                            $fin = $debut->modify("+$duree minutes");
                            ?>
                            <button
                                class="event"
                                id="conference-<?= (int) $conf['id'] ?>"
                                type="button"
                                aria-haspopup="dialog"
                                aria-controls="conference-details-<?= (int) $conf['id'] ?>"
                            >
                                <span class="event__time"><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?></span>
                                <span class="event__title"><?= e($conf['nom']) ?></span>
                            </button>
                            <dialog
                                class="conference-dialog"
                                id="conference-details-<?= (int) $conf['id'] ?>"
                                aria-labelledby="conference-title-<?= (int) $conf['id'] ?>"
                            >
                                <header class="modal__header">
                                    <h2 id="conference-title-<?= (int) $conf['id'] ?>"><?= e($conf['nom']) ?></h2>
                                    <form method="dialog">
                                        <button class="modal__close" type="submit" aria-label="Fermer">×</button>
                                    </form>
                                </header>
                                <div class="modal__body">
                                    <dl class="meta">
                                        <dt><strong>Nom de la conférence</strong></dt>
                                        <dd><?= e($conf['nom']) ?></dd>
                                        <dt><strong>Intervenant</strong></dt>
                                        <dd><?= afficher($conf['nom_intervenant']) ?></dd>
                                        <dt><strong>Entreprise</strong></dt>
                                        <dd><?= afficher($conf['entreprise_intervenant']) ?></dd>
                                        <dt><strong>Contenu</strong></dt>
                                        <dd><?= nl2br(afficher($conf['description'])) ?></dd>
                                        <dt><strong>Lieu</strong></dt>
                                        <dd><?= afficher($conf['lieu']) ?></dd>
                                        <dt><strong>Date</strong></dt>
                                        <dd><time datetime="<?= $debut->format('Y-m-d') ?>"><?= e(dateEnFrancais($debut)) ?></time></dd>
                                        <dt><strong>Heure</strong></dt>
                                        <dd><?= $debut->format('H:i') ?></dd>
                                        <dt><strong>Durée</strong></dt>
                                        <dd><?= e(dureeEnTexte($duree)) ?></dd>
                                        <dt><strong>Participation</strong></dt>
                                        <dd><?= $conf['reservee'] ? 'Inscription d’office avec votre classe' : 'Vous êtes inscrit' ?></dd>
                                    </dl>
                                </div>
                            </dialog>
                        <?php endforeach; ?>
                        </div>
                    </section>
                <?php endfor; ?>
            </div>
        </div>
    </main>
    <script>
        document.querySelectorAll('.event[aria-controls]').forEach((trigger) => {
            const dialog = document.getElementById(trigger.getAttribute('aria-controls'));
            if (!(dialog instanceof HTMLDialogElement)) {
                throw new Error('La fenêtre de détails de la conférence est introuvable.');
            }

            trigger.addEventListener('click', () => dialog.showModal());
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) dialog.close();
            });
        });
    </script>
</body>
</html>