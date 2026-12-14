<?php
declare(strict_types=1);

// Tous les require se font AVANT le moindre affichage (sinon header() échoue).
require_once __DIR__ . '/includes/auth.php';   // session, user(), peut(), exiger(), champCsrf() (charge aussi roles.php : ROLE_ADMIN)
require_once __DIR__ . '/includes/db.php';     // db()
require_once __DIR__ . '/fonctions.php';       // e(), afficher(), lundiDeLaSemaine(), dateEnFrancais(), dureeEnTexte()
require_once __DIR__ . '/requetes.php';        // conferencesDeLaSemaine()

exiger('board.voir');   // pas connecté -> connexion.php ; pas le droit -> 403

$user   = user();
$fuseau = new DateTimeZone('Europe/Paris');

// Lundi de la semaine affichée (?semaine=2026-W49), sinon semaine en cours
$lundi = lundiDeLaSemaine($_GET['semaine'] ?? null, new DateTimeImmutable('now', $fuseau));

// Conférences de la semaine classées par jour : ['2026-12-02' => [conf, conf], ...]
$conferencesParJour = [];
foreach (conferencesDeLaSemaine(db(), $user['id'], $lundi, $lundi->modify('+7 days')) as $conf) {
    $conferencesParJour[substr($conf['date'], 0, 10)][] = $conf;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA – Agenda de la semaine</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="brand" href="boardSPHEA.php">SPHEA</a>
            <?php if ($user['role'] === ROLE_ADMIN || $user['role'] === ROLE_PROFESSEUR): ?>
                <a class="btn btn--primary" href="conference.php">Gérer les conférences</a>
            <?php endif; ?>
            <div class="cluster">
                <?php if (peut('espace_etudiant.voir')): ?>
                    <a class="nav__link" href="conferences.php">Conférences</a>
                <?php endif; ?>
                <span class="user-chip"><?= e($user['email'] ?? '') ?></span>
                <form method="post" action="deconnexion.php">
                    <?= champCsrf() ?>
                    <button class="btn btn--accent btn--sm" type="submit">Se déconnecter</button>
                </form>
            </div>
        </div>
    </header>

    <main class="main">
        <div class="container">
            <div class="board__toolbar">
                <h1 class="title-accent">Mon agenda</h1>
                <?php if ($user['role'] === ROLE_ADMIN): ?>
                    <a class="btn btn--primary" href="crudSphea.php">Administration</a>
                <?php endif; ?>
            </div>
            <h2 class="mb-4">Semaine du <?= e(lcfirst(dateEnFrancais($lundi))) ?> au <?= e(lcfirst(dateEnFrancais($lundi->modify('+4 days')))) ?></h2>
            <!-- <h2 class="mb-4">Semaine du 5 octobre 2026 au 11 octobre 2026</h2> -->

            <?php if (!$conferencesParJour): ?>
                <p class="alert alert--info mb-4">Aucune conférence pour vous cette semaine.</p>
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

                            // Colonnes absentes du schéma actuel (?? = pas d'erreur) :
                            // entreprise_intervenant, prenom/nom des comptes intervenant et référent.
                            // Elles s'afficheront si requetes.php les renvoie un jour.
                            $intervenant = $conf['nom_intervenant']
                                ?: trim(($conf['intervenant_prenom'] ?? '') . ' ' . ($conf['intervenant_nom'] ?? ''));
                            $referent = trim(($conf['referent_prenom'] ?? '') . ' ' . ($conf['referent_nom'] ?? ''));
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
                                        <dd><?= afficher($intervenant) ?></dd>
                                        <dt><strong>Entreprise</strong></dt>
                                        <dd><?= afficher($conf['entreprise_intervenant'] ?? null) ?></dd>
                                        <dt><strong>Contenu</strong></dt>
                                        <dd><?= nl2br(afficher($conf['description'])) ?></dd>
                                        <dt><strong>Date</strong></dt>
                                        <dd><time datetime="<?= $debut->format('Y-m-d') ?>"><?= e(dateEnFrancais($debut)) ?></time></dd>
                                        <dt><strong>Heure</strong></dt>
                                        <dd><?= $debut->format('H:i') ?></dd>
                                        <dt><strong>Durée</strong></dt>
                                        <dd><?= e(dureeEnTexte($duree)) ?></dd>
                                        <dt><strong>Référent</strong></dt>
                                        <dd><?= afficher($referent) ?></dd>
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