<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';    // session, user(), champCsrf(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/checkrightsSPHEA.php'; // verifierAcces()
require_once __DIR__ . '/includes/db.php';      // db()
require_once __DIR__ . '/fonctions.php';        // e()
require_once __DIR__ . '/conference_form.php';  // lireConference(), afficherFormulaireConference()

verifierAcces([ROLE_PROFESSEUR, ROLE_ADMIN]);

$pdo      = db();
$fuseau   = new DateTimeZone('Europe/Paris');
$userId   = user()['id'];
$estAdmin = user()['role'] === ROLE_ADMIN;

$idConf = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$idConf) {
    http_response_code(400);
    exit('Identifiant de conférence invalide.');
}

$requete = $pdo->prepare('SELECT * FROM `Conference` WHERE id = ?');
$requete->execute([$idConf]);
$conf = $requete->fetch();

if (!$conf) {
    http_response_code(404);
    exit('Conférence introuvable.');
}

/* Un professeur ne modifie que ses conférences ; l'administrateur peut tout modifier. */
if (!$estAdmin && (int) $conf['id_createur'] !== $userId) {
    http_response_code(403);
    exit('Vous n’avez pas le droit de modifier cette conférence.');
}

$classes      = $pdo->query('SELECT id, nom, section FROM `Classe` ORDER BY nom')->fetchAll();
$professeurs  = $pdo->query('SELECT id, email FROM `User` WHERE role = ' . ROLE_PROFESSEUR . ' ORDER BY email')->fetchAll();
$intervenants = $pdo->query('SELECT id, email FROM `User` WHERE role = ' . ROLE_INTERVENANT . ' ORDER BY email')->fetchAll();

$requeteClasses = $pdo->prepare('SELECT id_classe FROM `conference_classe` WHERE id_conference = ?');
$requeteClasses->execute([$idConf]);
$classesActuelles = array_map('intval', $requeteClasses->fetchAll(PDO::FETCH_COLUMN));

/* Valeurs affichées : celles de la base, remplacées par la saisie si le formulaire est refusé. */
$valeurs = [
    'nom'             => (string) $conf['nom'],
    'nom_intervenant' => (string) $conf['nom_intervenant'],
    'entreprise'      => (string) ($conf['entreprise_intervenant'] ?? ''),
    'email_pro'       => (string) $conf['email_pro'],
    'description'     => (string) $conf['description'],
    'date'            => (new DateTimeImmutable($conf['date'], $fuseau))->format('Y-m-d\TH:i'),
    'duree'           => (int) $conf['duree_minutes'],
    'places'          => $conf['nombre_places'] === null ? null : (int) $conf['nombre_places'],
    'lieu'            => (string) $conf['lieu'],
    'visibilite'      => (int) $conf['visibilite'],
    'enregistrement'  => (int) $conf['enregistrement_autorise'],
    'prof'            => $conf['id_prof_referent'] === null ? null : (int) $conf['id_prof_referent'],
    'intervenant'     => $conf['id_intervenant'] === null ? null : (int) $conf['id_intervenant'],
    'classes'         => $classesActuelles,
];
$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValide()) {
        http_response_code(403);
        exit('Requête invalide. Rechargez la page et réessayez.');
    }

    // Le lieu reste modifiable uniquement par l'administrateur.
    $lecture = lireConference($_POST, $pdo, $estAdmin, (string) $conf['lieu']);
    $valeurs = $lecture['donnees'];
    $erreur  = $lecture['erreur'];

    if ($erreur === '') {
        $d = $lecture['donnees'];

        try {
            $pdo->beginTransaction();

            $miseAJour = $pdo->prepare(
                'UPDATE `Conference` SET
                    nom = ?, nom_intervenant = ?, email_pro = ?, description = ?,
                    `date` = ?, duree_minutes = ?, nombre_places = ?, visibilite = ?,
                    enregistrement_autorise = ?, lieu = ?, id_prof_referent = ?, id_intervenant = ?,
                    entreprise_intervenant = ?
                 WHERE id = ?'
            );
            $miseAJour->execute([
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
                $d['prof'],
                $d['intervenant'],
                $d['entreprise'] !== '' ? $d['entreprise'] : null,
                $idConf,
            ]);

            $pdo->prepare('DELETE FROM `conference_classe` WHERE id_conference = ?')->execute([$idConf]);

            $insertionClasse = $pdo->prepare(
                'INSERT INTO `conference_classe` (id_conference, id_classe) VALUES (?, ?)'
            );
            foreach ($d['classes'] as $classeId) {
                $insertionClasse->execute([$idConf, $classeId]);
            }

            $pdo->commit();
            header('Location: conference.php?updated=1');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($exception->getMessage());
            $erreur = 'La modification a échoué. Vérifiez les informations saisies.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Modifier la conférence – SPHEA</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
<header class="site-header">
    <div class="container">
        <a class="brand" href="boardSPHEA.php">SPHEA – Conférences</a>
        <div class="cluster">
            <span class="user-chip"><?= e(user()['email'] ?? '') ?></span>
            <a class="btn btn--accent btn--sm" href="conference.php">Retour à la liste</a>
            <form method="post" action="deconnexion.php">
                <?= champCsrf() ?>
                <button class="btn btn--accent btn--sm" type="submit">Se déconnecter</button>
            </form>
        </div>
    </div>
</header>

<main class="main">
    <div class="container">
        <h1 class="title-accent mb-4">Modifier la conférence</h1>

        <?php if ($erreur !== ''): ?>
            <p class="alert alert--danger mb-4" role="alert"><?= e($erreur) ?></p>
        <?php endif; ?>

        <section class="card card--major">
            <div class="card__body">
                <?php afficherFormulaireConference($valeurs, $classes, $professeurs, $intervenants, $estAdmin, 'Enregistrer les modifications'); ?>
            </div>
        </section>
    </div>
</main>
</body>
</html>