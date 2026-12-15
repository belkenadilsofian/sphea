<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';    // session, user(), champCsrf(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/checkrightsSPHEA.php'; // verifierAcces()
require_once __DIR__ . '/includes/db.php';      // db()
require_once __DIR__ . '/includes/nav.php';     // afficherNavigation()
require_once __DIR__ . '/fonctions.php';        // e()
require_once __DIR__ . '/conference_form.php';  // lireConference(), afficherFormulaireConference()

/* Professeurs et administrateurs. */
verifierAcces([ROLE_PROFESSEUR, ROLE_ADMIN]);

$pdo      = db();
$fuseau   = new DateTimeZone('Europe/Paris');
$userId   = user()['id'];
$estAdmin = user()['role'] === ROLE_ADMIN;

$classes      = $pdo->query('SELECT id, nom, section FROM `Classe` ORDER BY nom')->fetchAll();
$professeurs  = $pdo->query('SELECT id, email FROM `User` WHERE role = ' . ROLE_PROFESSEUR . ' ORDER BY email')->fetchAll();
$intervenants = $pdo->query('SELECT id, email FROM `User` WHERE role = ' . ROLE_INTERVENANT . ' ORDER BY email')->fetchAll();

$erreur = '';
$valeurs = conferenceParDefaut();

/* ----------------------------- Création ----------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValide()) {
        http_response_code(403);
        exit('Requête invalide. Rechargez la page et réessayez.');
    }

    // Création par un professeur : le lieu prend la valeur par défaut « Amphi ».
    $lecture = lireConference($_POST, $pdo, $estAdmin, 'Amphi');
    $valeurs = $lecture['donnees'];
    $erreur  = $lecture['erreur'];

    if ($erreur === '') {
        $d = $lecture['donnees'];

        try {
            $pdo->beginTransaction();

            $insertion = $pdo->prepare(
                'INSERT INTO `Conference`
                    (nom, nom_intervenant, email_pro, description, `date`,
                     duree_minutes, nombre_places, visibilite,
                     enregistrement_autorise, lieu, id_createur, id_prof_referent, id_intervenant,
                     entreprise_intervenant)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insertion->execute([
                $d['nom'],
                $d['nom_intervenant'] !== '' ? $d['nom_intervenant'] : null,
                $d['email_pro'] !== '' ? $d['email_pro'] : null,
                $d['description'] !== '' ? $d['description'] : null,
                $lecture['debut']->format('Y-m-d H:i:s'),
                $d['duree'],
                $d['places'],
                $d['visibilite'],
                $d['enregistrement'],
                $d['lieu'],
                $userId,
                $d['prof'],
                $d['intervenant'],
                $d['entreprise'] !== '' ? $d['entreprise'] : null,
            ]);

            $conferenceId = (int) $pdo->lastInsertId();

            $insertionClasse = $pdo->prepare(
                'INSERT INTO `conference_classe` (id_conference, id_classe) VALUES (?, ?)'
            );
            foreach ($d['classes'] as $classeId) {
                $insertionClasse->execute([$conferenceId, $classeId]);
            }

            $pdo->commit();
            header('Location: conference.php?created=1');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $erreur = 'La création a échoué. Vérifiez les informations et la configuration de la base.';
        }
    }
}

/* ----------------------------- Liste ----------------------------- */
$conferences = $pdo->query('SELECT * FROM `Conference` ORDER BY `date` ASC')->fetchAll();

// Conférences auxquelles l'utilisateur connecté participe (table Inscription)
$requete = $pdo->prepare('SELECT id_conference FROM `Inscription` WHERE id_user = ?');
$requete->execute([$userId]);
$mesConferences = array_map('intval', $requete->fetchAll(PDO::FETCH_COLUMN));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA – Gestion des conférences</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
<header class="site-header">
    <div class="container">
        <a class="brand" href="boardSPHEA.php">SPHEA – Conférences</a>
        <div class="cluster">
            <span class="user-chip"><?= e(user()['email'] ?? '') ?></span>
            <?php afficherNavigation('conferences'); ?>
            <form method="post" action="deconnexion.php">
                <?= champCsrf() ?>
                <button class="btn btn--accent btn--sm" type="submit">Se déconnecter</button>
            </form>
        </div>
    </div>
</header>

<main class="main">
    <div class="container">
        <h1 class="title-accent mb-4">Gestion des conférences</h1>

        <?php if (isset($_GET['created'])): ?>
            <p class="alert alert--success mb-4" role="status">La conférence a bien été créée.</p>
        <?php endif; ?>
        <?php if (isset($_GET['updated'])): ?>
            <p class="alert alert--success mb-4" role="status">La conférence a bien été modifiée.</p>
        <?php endif; ?>
        <?php if (isset($_GET['deleted'])): ?>
            <p class="alert alert--success mb-4" role="status">La conférence a bien été supprimée.</p>
        <?php endif; ?>
        <?php if (isset($_GET['participe'])): ?>
            <p class="alert alert--success mb-4" role="status">Vous participez à cette conférence : elle apparaît dans votre agenda.</p>
        <?php endif; ?>
        <?php if (isset($_GET['retire'])): ?>
            <p class="alert alert--success mb-4" role="status">Vous ne participez plus à cette conférence.</p>
        <?php endif; ?>
        <?php if (($_GET['erreur'] ?? '') === 'participation'): ?>
            <p class="alert alert--danger mb-4" role="alert">Impossible de modifier votre participation à cette conférence.</p>
        <?php endif; ?>
        <?php if (($_GET['erreur'] ?? '') === 'suppression'): ?>
            <p class="alert alert--danger mb-4" role="alert">Suppression impossible : la conférence est encore liée à d’autres données.</p>
        <?php endif; ?>
        <?php if ($erreur !== ''): ?>
            <p class="alert alert--danger mb-4" role="alert"><?= e($erreur) ?></p>
        <?php endif; ?>

        <section class="card mb-5">
            <div class="card__header"><h2>Créer une nouvelle conférence</h2></div>
            <div class="card__body">
                <?php afficherFormulaireConference($valeurs, $classes, $professeurs, $intervenants, $estAdmin, 'Enregistrer la conférence'); ?>
            </div>
        </section>

        <section>
            <h2 class="mb-4">Agenda des conférences</h2>

            <?php if (!$conferences): ?>
                <p class="alert alert--info">Aucune conférence trouvée.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Titre</th>
                                <th>Intervenant</th>
                                <th>Date et heure</th>
                                <th>Durée</th>
                                <th>Lieu</th>
                                <th>Places</th>
                                <th>Visibilité</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($conferences as $conf): ?>
                            <?php $debut = new DateTimeImmutable($conf['date'], $fuseau); ?>
                            <tr>
                                <?php $participe = in_array((int) $conf['id'], $mesConferences, true); ?>
                                <td>
                                    <strong><?= e($conf['nom']) ?></strong>
                                    <?php if ($participe): ?><span class="badge">Vous participez</span><?php endif; ?>
                                </td>
                                <td><?= e((string) $conf['nom_intervenant']) ?></td>
                                <td><?= $debut->format('d/m/Y H:i') ?></td>
                                <td><?= (int) $conf['duree_minutes'] ?> min</td>
                                <td><?= e((string) $conf['lieu']) ?></td>
                                <td><?= $conf['nombre_places'] === null ? 'Illimité' : (int) $conf['nombre_places'] ?></td>
                                <td>
                                    <span class="badge <?= (int) $conf['visibilite'] === 1 ? 'badge--open' : 'badge--closed' ?>">
                                        <?= (int) $conf['visibilite'] === 1 ? 'Ouverte' : 'Fermée' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($estAdmin || (int) $conf['id_createur'] === $userId): ?>
                                        <div class="cluster">
                                            <?php if ($estAdmin): ?>
                                                <form method="post" action="participer-conference.php">
                                                    <?= champCsrf() ?>
                                                    <input type="hidden" name="id" value="<?= (int) $conf['id'] ?>">
                                                    <input type="hidden" name="participer" value="<?= $participe ? '0' : '1' ?>">
                                                    <button class="btn btn--ghost btn--sm" type="submit">
                                                        <?= $participe ? 'Je ne participe plus' : 'Je participe' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <a class="btn btn--ghost btn--sm"
                                               href="edit-conference.php?id=<?= (int) $conf['id'] ?>">Modifier</a>
                                            <form method="post" action="supp-conference.php"
                                                  onsubmit="return confirm('Voulez-vous vraiment supprimer cette conférence ?');">
                                                <?= champCsrf() ?>
                                                <input type="hidden" name="id" value="<?= (int) $conf['id'] ?>">
                                                <button class="btn btn--danger btn--sm" type="submit">Supprimer</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
</body>
</html>