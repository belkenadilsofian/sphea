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

$formes = [
    'matin' => [
        'nom'   => 'Matin',
        'du'    => 'du matin',          // "le programme du matin"
        'ce'    => 'ce matin',          // "ce matin"
        'le'    => 'le matin',          // "le matin"
    ],
    'apres-midi' => [
        'nom'   => 'Après-midi',
        'du'    => "de l'après-midi",   // "le programme de l'après-midi"
        'ce'    => 'cet après-midi',    // "cet après-midi"
        'le'    => "l'après-midi",      // "l'après-midi"
    ],
];
$f = $formes[$moment];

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
        <div class="container container--wide">
          <div class="lobby-layout">
            <!-- Colonne de gauche (2/3) : le programme -->
            <div class="lobby-main">
            <h1 class="title-accent mb-4">Conférences du jour</h1>

            <?php if (!$conferences): ?>
                <p class="alert alert--info mb-4">Aucune conférence prévue pour cette demi-journée.</p>
            <?php endif; ?>

            <!-- Classes .reception__* déjà présentes dans styleSPHEA.css (§5.10 Plan d'accueil) -->
            <section class="reception__half">
                <h2 class="reception__title"><?= e($libelle) ?> – <?= e(dateEnFrancais($jour)) ?></h2>
                <ul class="reception__list">
                    <?php foreach ($conferences as $conf): ?>
                        <?php
                        $debut = new DateTimeImmutable($conf['date'], $fuseau);
                        $duree = (int) $conf['duree_minutes'];
                        $fin = $debut->modify("+$duree minutes");

                        $intervenant = $conf['nom_intervenant']
                            ?: trim(($conf['intervenant_prenom'] ?? '') . ' ' . ($conf['intervenant_nom'] ?? ''));
                        $enCours = $maintenant >= $debut && $maintenant < $fin;
                        ?>
                        <li class="reception__item<?= $enCours ? ' is-now' : '' ?>">
                            <span class="reception__hour"><?= $debut->format('H:i') ?><br>– <?= $fin->format('H:i') ?></span>
                            <div>
                                <strong><?= e($conf['nom']) ?></strong>
                                <p class="fw-bold"><?= afficher($intervenant) ?></p>
                                <?php if (!empty($conf['lieu'])): ?>
                                    <p class="reception__place">📍 <?= e($conf['lieu']) ?></p>
                                <?php endif; ?>
                                <?php if (!empty($conf['description'])): ?>
                                    <p class="text-muted"><?= nl2br(afficher($conf['description'])) ?></p>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
            </div>
            
            <!-- Colonne de droite (1/3) : affiche / logo -->
            <aside class="lobby-side" aria-label="Affiche">
                <h2>✨ Conférences <?= e($f['du']) ?> ✨</h2>
                <?php
                // Dépose ton affiche à côté d'index.php, nommée affiche.jpg ou affiche.png
                $affiche = null;
                foreach (['affiche.jpg', 'affiche.png'] as $fichier) {
                    if (is_file(__DIR__ . '/' . $fichier)) {
                        $affiche = $fichier;
                        break;
                    }
                }
                ?>
                <?php if ($affiche): ?>
                    <img src="<?= e($affiche) ?>" alt="Affiche de l'événement">
                <?php else: ?>
                    <p class="text-muted text-center">Ajouter affiche.jpg ou affiche.png</p>
                <?php endif; ?>
            </aside>
          </div>
        </div>
    </main>
</body>
</html>