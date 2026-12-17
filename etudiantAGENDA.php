<?php
declare(strict_types=1);

// Tous les require se font AVANT le moindre affichage (sinon header() échoue).
require_once __DIR__ . '/includes/auth.php';          // session, user(), exiger(), champCsrf(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/includes/db.php';            // db()
require_once __DIR__ . '/includes/nav.php';           // afficherNavigation()
require_once __DIR__ . '/includes/inscriptions.php';  // inscrire(), desinscrire(), participe(), refusInscription(), horaires(), limiteDesinscription()
require_once __DIR__ . '/fonctions.php';              // e(), afficher(), lundiDeLaSemaine(), dateEnFrancais(), dureeEnTexte()

exiger('espace_etudiant.voir');   // réservé aux étudiants (voir config/permissions.php)

/**
 * Toutes les conférences que l'étudiant peut voir entre $debut (inclus) et $fin (exclue).
 *
 * Mêmes règles et mêmes colonnes que conferencesPourEtudiant() (includes/inscriptions.php),
 * car inscrire(), participe(), refusInscription()… attendent ces colonnes :
 *  - une conférence fermée (visibilite = 0) est invisible ;
 *  - une conférence réservée à des classes n'est visible que par les élèves de ces classes ;
 *  - une conférence sans classe est visible par tous les étudiants.
 *
 * Différences : une plage de dates précise (la semaine affichée, y compris les jours passés)
 * et deux colonnes en plus (lieu, entreprise_intervenant). email_pro n'est jamais sélectionné.
 */
function conferencesSemaineEtudiant(PDO $pdo, int $idEtudiant, DateTimeImmutable $debut, DateTimeImmutable $fin): array
{
    $requete = $pdo->prepare(<<<'SQL'
        SELECT c.id, c.nom, c.nom_intervenant, c.entreprise_intervenant, c.description,
               c.date, c.duree_minutes, c.lieu, c.nombre_places, c.visibilite,
               EXISTS (SELECT 1 FROM conference_classe cc
                       WHERE cc.id_conference = c.id) AS reservee,
               EXISTS (SELECT 1 FROM Inscription i
                       WHERE i.id_conference = c.id AND i.id_user = :id_inscrit) AS inscrit,
               (SELECT COUNT(*) FROM Inscription i
                WHERE i.id_conference = c.id) AS nb_inscrits
        FROM Conference c
        WHERE c.visibilite = 1
          AND c.date >= :debut
          AND c.date <  :fin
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
        'debut'      => $debut->format('Y-m-d H:i:s'),
        'fin'        => $fin->format('Y-m-d H:i:s'),
    ]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

$user       = user();
$fuseau     = new DateTimeZone('Europe/Paris');
$maintenant = new DateTimeImmutable('now', $fuseau);

// Lundi de la semaine affichée (?semaine=2026-W51), sinon semaine en cours.
// Après un clic sur « S'inscrire », la semaine revient dans le formulaire (champ caché « semaine »).
$lundi         = lundiDeLaSemaine($_POST['semaine'] ?? $_GET['semaine'] ?? null, $maintenant);
$semaine       = $lundi->format('o-\WW');
$urlSemaine    = 'etudiantAGENDA.php?semaine=' . $semaine;
$precedente    = $lundi->modify('-7 days')->format('o-\WW');
$suivante      = $lundi->modify('+7 days')->format('o-\WW');
$estSemaineEnCours = $semaine === lundiDeLaSemaine(null, $maintenant)->format('o-\WW');

// ---------------------------------------------------------------------------
// Inscription / désinscription (même traitement que conferences.php)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;
    $id     = filter_var($_POST['id_conference'] ?? null, FILTER_VALIDATE_INT);

    if (!csrfValide()) {
        $message = ['danger', 'Le formulaire a expiré, veuillez réessayer.'];
    } elseif ($id === false || !in_array($action, ['inscrire', 'desinscrire'], true)) {
        $message = ['danger', 'Demande invalide.'];
    } else {
        // Toutes les règles (places, chevauchement, délai, droits) sont vérifiées dans ces fonctions.
        $refus = $action === 'inscrire'
            ? inscrire(db(), $user['id'], $id, $maintenant)
            : desinscrire(db(), $user['id'], $id, $maintenant);

        $message = $refus !== null
            ? ['danger', $refus]
            : ['success', $action === 'inscrire' ? 'Inscription enregistrée.' : 'Désinscription enregistrée.'];
    }

    // Redirection après POST : actualiser la page ne renvoie pas le formulaire.
    $_SESSION['message'] = $message;
    header('Location: ' . $urlSemaine);
    exit;
}

$message = $_SESSION['message'] ?? null;
unset($_SESSION['message']);

// ---------------------------------------------------------------------------
// Données de la semaine
// ---------------------------------------------------------------------------
$conferences = conferencesSemaineEtudiant(db(), $user['id'], $lundi, $lundi->modify('+7 days'));

// Classées par jour : ['2026-12-17' => [conf, conf], ...]
$conferencesParJour = [];
foreach ($conferences as $conf) {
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
            <h1 class="title-accent mb-4">Mon interface</h1>

            <?php if ($message): ?>
                <p class="alert alert--<?= e($message[0]) ?> mb-4" role="alert"><?= e($message[1]) ?></p>
            <?php endif; ?>

            <div class="board__toolbar">
                <h2>Semaine du <?= e(lcfirst(dateEnFrancais($lundi))) ?> au <?= e(lcfirst(dateEnFrancais($lundi->modify('+4 days')))) ?></h2>
                <div class="cluster">
                    <a class="btn btn--ghost btn--sm" href="etudiantAGENDA.php?semaine=<?= e($precedente) ?>">← Semaine précédente</a>
                    <?php if (!$estSemaineEnCours): ?>
                        <a class="btn btn--ghost btn--sm" href="etudiantAGENDA.php">Cette semaine</a>
                    <?php endif; ?>
                    <a class="btn btn--ghost btn--sm" href="etudiantAGENDA.php?semaine=<?= e($suivante) ?>">Semaine suivante →</a>
                </div>
            </div>

            <?php if (!$conferencesParJour): ?>
                <p class="alert alert--info mb-4">Aucune conférence disponible cette semaine.</p>
            <?php endif; ?>

            <div class="board">
                <?php for ($n = 0; $n < 5; $n++): ?>
                    <?php
                    $jour = $lundi->modify("+$n days");
                    $duJour = $conferencesParJour[$jour->format('Y-m-d')] ?? [];
                    ?>
                    <section class="board__day<?= $jour->format('Y-m-d') === $maintenant->format('Y-m-d') ? ' is-today' : '' ?>">
                        <h3 class="board__day-title"><?= e(dateEnFrancais($jour)) ?></h3>
                        <div class="board__slot">

                        <?php if (!$duJour): ?>
                            <p class="text-sm text-muted">Aucune conférence</p>
                        <?php endif; ?>

                        <?php foreach ($duJour as $conf): ?>
                            <?php
                            [$debut, $fin] = horaires($conf, $fuseau);
                            $duree  = (int) $conf['duree_minutes'];
                            $limite = limiteDesinscription($conf, $fuseau);
                            // null = on peut s'inscrire ; sinon le motif (complet, déjà commencé, horaire en conflit…)
                            $refus  = participe($conf) ? null : refusInscription($conf, $conferences, $maintenant);
                            $places = $conf['nombre_places'] === null
                                ? null
                                : max(0, $conf['nombre_places'] - $conf['nb_inscrits']);
                            ?>
                            <button
                                class="event<?= participe($conf) ? ' event--inscrit' : '' ?>"
                                id="conference-<?= (int) $conf['id'] ?>"
                                type="button"
                                aria-haspopup="dialog"
                                aria-controls="conference-details-<?= (int) $conf['id'] ?>"
                            >
                                <span class="event__time"><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?></span>
                                <span class="event__title"><?= e($conf['nom']) ?></span>
                                <?php if ($conf['reservee']): ?>
                                    <span class="badge">Votre classe</span>
                                <?php elseif ($conf['inscrit']): ?>
                                    <span class="badge badge--open">Inscrit</span>
                                <?php elseif ($places === 0): ?>
                                    <span class="badge badge--full">Complet</span>
                                <?php endif; ?>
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
                                <div class="modal__body stack">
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
                                        <dd><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?></dd>
                                        <dt><strong>Durée</strong></dt>
                                        <dd><?= e(dureeEnTexte($duree)) ?></dd>
                                        <?php if (!$conf['reservee']): ?>
                                            <dt><strong>Places restantes</strong></dt>
                                            <dd><?= $places === null ? 'Illimitées' : $places . ' sur ' . (int) $conf['nombre_places'] ?></dd>
                                        <?php endif; ?>
                                        <dt><strong>Participation</strong></dt>
                                        <dd>
                                            <?php if ($conf['reservee']): ?>
                                                Inscription d’office avec votre classe
                                            <?php elseif ($conf['inscrit']): ?>
                                                Vous êtes inscrit
                                            <?php else: ?>
                                                Vous n’êtes pas inscrit
                                            <?php endif; ?>
                                        </dd>
                                    </dl>

                                    <!-- Action possible, selon la situation (même logique que conferences.php) -->
                                    <div class="cluster">
                                        <?php if ($conf['reservee']): ?>
                                            <span class="text-sm">Inscription d'office avec votre classe.</span>
                                        <?php elseif ($conf['inscrit'] && $maintenant >= $limite): ?>
                                            <span class="text-sm">Le délai de désinscription est dépassé.</span>
                                        <?php elseif ($refus !== null): ?>
                                            <span class="text-sm text-danger"><?= e($refus) ?></span>
                                        <?php else: ?>
                                            <form method="post" action="etudiantAGENDA.php">
                                                <?= champCsrf() ?>
                                                <input type="hidden" name="id_conference" value="<?= (int) $conf['id'] ?>">
                                                <input type="hidden" name="semaine" value="<?= e($semaine) ?>">
                                                <?php if ($conf['inscrit']): ?>
                                                    <button class="btn btn--ghost btn--sm" type="submit" name="action" value="desinscrire">Se désinscrire</button>
                                                <?php else: ?>
                                                    <button class="btn btn--primary btn--sm" type="submit" name="action" value="inscrire">S'inscrire</button>
                                                <?php endif; ?>
                                            </form>
                                            <?php if ($conf['inscrit']): ?>
                                                <span class="text-sm text-muted">Possible avant le <?= $limite->format('d/m à H:i') ?></span>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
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