<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';
exiger('board.voir');

// email_pro n'est pas demandé : il n'apparaît jamais sur le board.
$conferences = db()->query(
    'SELECT id, nom, nom_intervenant, description, `date`, duree_minutes, lieu, visibilite,
            id_createur, id_prof_referent, id_intervenant
     FROM conference
     ORDER BY `date`'
)->fetchAll();

// On ne garde que les conférences que l'utilisateur a le droit de voir.
$conferences = array_filter($conferences, fn($c) => peut('conference.voir', $c));
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>SPHEA - Agenda</title>
</head>
<body>
    <h1>Agenda des conférences</h1>

    <form method="post" action="deconnexion.php">
        <?= champCsrf() ?>
        <button type="submit">Se déconnecter</button>
    </form>

    <?php if (peut('conference.creer')): ?>
        <a href="conference_creer.php">Créer une conférence</a>
    <?php endif; ?>

    <?php if (!$conferences): ?>
        <p>Aucune conférence.</p>
    <?php else: ?>
        <table border="1" cellpadding="6">
            <tr>
                <th>Nom</th>
                <th>Intervenant</th>
                <th>Description</th>
                <th>Date</th>
                <th>Durée</th>
                <th>Lieu</th>
                <th>Visibilité</th>
                <th>Mes droits</th>
            </tr>
            <?php foreach ($conferences as $c): ?>
                <tr>
                    <td><?= htmlspecialchars($c['nom']) ?></td>
                    <td><?= htmlspecialchars($c['nom_intervenant'] ?? '') ?></td>
                    <td><?= htmlspecialchars($c['description'] ?? '') ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($c['date'])) ?></td>
                    <td><?= (int) $c['duree_minutes'] ?> min</td>
                    <td><?= htmlspecialchars($c['lieu']) ?></td>
                    <td><?= $c['visibilite'] ? 'Ouverte' : 'Fermée' ?></td>
                    <td>
                        <?php if (peut('inscription.creer', $c)): ?>[S'inscrire]<?php endif; ?>
                        <?php if (peut('conference.modifier', $c)): ?>[Modifier]<?php endif; ?>
                        <?php if (peut('conference.supprimer', $c)): ?>[Supprimer]<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>
</body>
</html>
