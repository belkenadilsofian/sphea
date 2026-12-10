<?php
declare(strict_types=1);

// Page d'accueil du bâtiment : affiche TOUTES les conférences d'une demi-journée.
// Pas de connexion requise (affichage sur écran d'accueil) : on n'inclut donc pas auth.php.
require_once __DIR__ . '/includes/db.php';     // db()
require_once __DIR__ . '/fonctions.php';       // e(), afficher(), dateEnFrancais(), dureeEnTexte()
require_once __DIR__ . '/requetes.php';        // toutesLesConferences()

$fuseau = new DateTimeZone('Europe/Paris');
$maintenant = new DateTimeImmutable('now', $fuseau);

// Jour affiché : ?date=2026-12-10, sinon aujourd'hui
$dateDemandee = $_GET['date'] ?? '';
$jour = DateTimeImmutable::createFromFormat('!Y-m-d', $dateDemandee, $fuseau);
if (!$jour || $jour->format('Y-m-d') !== $dateDemandee) {
    $jour = $maintenant->setTime(0, 0);
}

// Demi-journée affichée : ?moment=matin ou ?moment=apres-midi, sinon celle en cours
$moment = $_GET['moment'] ?? '';
if (!in_array($moment, ['matin', 'apres-midi'], true)) {
    $moment = ((int) $maintenant->format('H') < 12) ? 'matin' : 'apres-midi';
}

if ($moment === 'matin') {
    $libelle = 'Matin';
    $debutPeriode = $jour->setTime(0, 0);
    $finPeriode = $jour->setTime(12, 0);
} else {
    $libelle = 'Après-midi';
    $debutPeriode = $jour->setTime(12, 0);
    $finPeriode = $jour->modify('+1 day')->setTime(0, 0);
}

$conferences = toutesLesConferences(db(), $debutPeriode, $finPeriode);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="300"><!-- rechargement automatique toutes les 5 minutes -->
    <title>SPHEA – Conférences</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
    <header class="site-header">
        <div class="container">
            <span class="brand">SPHEA</span>
        </div>
    </header>

    <main class="main">
        <div class="container">
            <h1 class="title-accent mb-4"><?= e($libelle) ?> – <?= e(dateEnFrancais($jour)) ?></h1>

            <?php if (!$conferences): ?>
                <p class="alert alert--info mb-4">Aucune conférence prévue pour cette demi-journée.</p>
            <?php endif; ?>

            <div class="lobby">
                <?php foreach ($conferences as $conf): ?>
                    <?php
                    $debut = new DateTimeImmutable($conf['date'], $fuseau);
                    $duree = (int) $conf['duree_minutes'];
                    $fin = $debut->modify("+$duree minutes");

                    $intervenant = $conf['nom_intervenant']
                        ?: trim(($conf['intervenant_prenom'] ?? '') . ' ' . ($conf['intervenant_nom'] ?? ''));
                    $enCours = $maintenant >= $debut && $maintenant < $fin;
                    ?>
                    <article class="lobby__event<?= $enCours ? ' is-now' : '' ?>">
                        <p class="lobby__time"><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?></p>
                        <div class="lobby__body">
                            <h2 class="lobby__title"><?= e($conf['nom']) ?></h2>
                            <p class="lobby__speaker">
                                <?= afficher($intervenant) ?>
                                <?php if (!empty($conf['entreprise_intervenant'])): ?>
                                    – <?= e($conf['entreprise_intervenant']) ?>
                                <?php endif; ?>
                            </p>
                            <?php if (!empty($conf['description'])): ?>
                                <p class="lobby__desc"><?= nl2br(afficher($conf['description'])) ?></p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</body>
</html>