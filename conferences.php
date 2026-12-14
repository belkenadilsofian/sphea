<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/inscriptions.php';
require_once __DIR__ . '/fonctions.php';

exiger('espace_etudiant.voir');

$user       = user();
$fuseau     = new DateTimeZone('Europe/Paris');
$maintenant = new DateTimeImmutable('now', $fuseau);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;
    $id     = filter_var($_POST['id_conference'] ?? null, FILTER_VALIDATE_INT);

    if (!csrfValide()) {
        $message = ['danger', 'Le formulaire a expiré, veuillez réessayer.'];
    } elseif ($id === false || !in_array($action, ['inscrire', 'desinscrire'], true)) {
        $message = ['danger', 'Demande invalide.'];
    } else {
        $refus = $action === 'inscrire'
            ? inscrire(db(), $user['id'], $id, $maintenant)
            : desinscrire(db(), $user['id'], $id, $maintenant);

        $message = $refus !== null
            ? ['danger', $refus]
            : ['success', $action === 'inscrire' ? 'Inscription enregistrée.' : 'Désinscription enregistrée.'];
    }

    // Redirection après POST : actualiser la page ne renvoie pas le formulaire.
    $_SESSION['message'] = $message;
    header('Location: conferences.php');
    exit;
}

$message = $_SESSION['message'] ?? null;
unset($_SESSION['message']);

$conferences = conferencesPourEtudiant(db(), $user['id'], $maintenant);

// On n'affiche que les conférences non terminées, classées par jour.
$parJour = [];
foreach ($conferences as $conf) {
    if (horaires($conf, $fuseau)[1] > $maintenant) {
        $parJour[substr($conf['date'], 0, 10)][] = $conf;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA – Conférences</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="brand" href="boardSPHEA.php">SPHEA</a>
            <div class="cluster">
                <a class="nav__link" href="boardSPHEA.php">Mon agenda</a>
                <a class="nav__link is-active" href="conferences.php" aria-current="page">Conférences</a>
                <span class="user-chip"><?= e($user['email']) ?></span>
                <form method="post" action="deconnexion.php">
                    <?= champCsrf() ?>
                    <button class="btn btn--accent btn--sm" type="submit">Se déconnecter</button>
                </form>
            </div>
        </div>
    </header>

    <main class="main">
        <div class="container stack">
            <h1 class="title-accent">Conférences</h1>

            <?php if ($message): ?>
                <p class="alert alert--<?= e($message[0]) ?>" role="alert"><?= e($message[1]) ?></p>
            <?php endif; ?>

            <?php if (!$parJour): ?>
                <p class="alert alert--info">Aucune conférence à venir pour le moment.</p>
            <?php endif; ?>

            <?php foreach ($parJour as $date => $duJour): ?>
                <section class="stack">
                    <h2><?= e(dateEnFrancais(new DateTimeImmutable($date, $fuseau))) ?></h2>
                    <div class="grid grid--3">
                        <?php foreach ($duJour as $conf): ?>
                            <?php
                            [$debut, $fin] = horaires($conf, $fuseau);
                            $limite = limiteDesinscription($conf, $fuseau);
                            $refus  = participe($conf) ? null : refusInscription($conf, $conferences, $maintenant);
                            $places = $conf['nombre_places'] === null
                                ? null
                                : max(0, $conf['nombre_places'] - $conf['nb_inscrits']);
                            ?>
                            <article class="card" id="conference-<?= (int) $conf['id'] ?>">
                                <header class="card__header">
                                    <h3><?= e($conf['nom']) ?></h3>
                                    <?php if ($conf['reservee']): ?>
                                        <span class="badge">Votre classe</span>
                                    <?php elseif ($conf['inscrit']): ?>
                                        <span class="badge badge--open">Inscrit</span>
                                    <?php elseif ($places === 0): ?>
                                        <span class="badge badge--full">Complet</span>
                                    <?php endif; ?>
                                </header>
                                <div class="card__body stack">
                                    <dl class="meta">
                                        <dt><strong>Horaire</strong></dt>
                                        <dd><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?> (<?= e(dureeEnTexte((int) $conf['duree_minutes'])) ?>)</dd>
                                        <dt><strong>Intervenant</strong></dt>
                                        <dd><?= afficher($conf['nom_intervenant']) ?></dd>
                                        <dt><strong>Contenu</strong></dt>
                                        <dd><?= nl2br(afficher($conf['description'])) ?></dd>
                                        <?php if (!$conf['reservee']): ?>
                                            <dt><strong>Places restantes</strong></dt>
                                            <dd><?= $places === null ? 'Illimitées' : $places . ' sur ' . (int) $conf['nombre_places'] ?></dd>
                                        <?php endif; ?>
                                    </dl>
                                </div>
                                <footer class="card__footer">
                                    <?php if ($conf['reservee']): ?>
                                        <span class="text-sm">Inscription d'office avec votre classe.</span>
                                    <?php elseif ($conf['inscrit'] && $maintenant >= $limite): ?>
                                        <span class="text-sm">Le délai de désinscription est dépassé.</span>
                                    <?php elseif ($refus !== null): ?>
                                        <span class="text-sm text-danger"><?= e($refus) ?></span>
                                    <?php else: ?>
                                        <form method="post" action="conferences.php">
                                            <?= champCsrf() ?>
                                            <input type="hidden" name="id_conference" value="<?= (int) $conf['id'] ?>">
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
                                </footer>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </main>
</body>
</html>
