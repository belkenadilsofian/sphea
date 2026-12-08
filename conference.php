<?php
declare(strict_types=1);

require_once __DIR__ . '/pdoSPHEA.php';
require_once __DIR__ . '/securite.php';

/* Professeurs (rôle 1) et administrateurs (rôle 3). */
exigerRoles([1, 3]);

$userId = (int) $_SESSION['utilisateur'];
$userRole = (int) $_SESSION['utilisateur']['role'];
$erreur = '';

$classes = $pdo->query(
    "SELECT id, nom, section FROM `Classe` ORDER BY nom"
)->fetchAll();

$professeurs = $pdo->query(
    "SELECT id, email FROM `User` WHERE role = 1 ORDER BY email"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierCsrf();

    $nom = trim($_POST['nom'] ?? '');
    $nomIntervenant = trim($_POST['nom_intervenant'] ?? '');
    $emailPro = trim($_POST['email_pro'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $dateSaisie = trim($_POST['date'] ?? '');
    $duree = filter_var($_POST['duree_minutes'] ?? null, FILTER_VALIDATE_INT);
    $placesBrut = trim($_POST['nombre_places'] ?? '');
    $places = ($placesBrut === '') ? null : filter_var($placesBrut, FILTER_VALIDATE_INT);
    // Seul l'administrateur peut choisir le lieu. Pour une création par un professeur,
    // on conserve la valeur par défaut prévue par la BDD.
    $lieu = $userRole === 3 ? trim($_POST['lieu'] ?? 'Amphi') : 'Amphi';
    $visibilite = ($_POST['visibilite'] ?? '0') === '1' ? 1 : 0;
    $enregistrement = isset($_POST['enregistrement_autorise']) ? 1 : 0;
    $profReferent = ($_POST['id_prof_referent'] ?? '') === ''
        ? null
        : filter_var($_POST['id_prof_referent'], FILTER_VALIDATE_INT);
    $classesSelectionnees = $_POST['classes'] ?? [];

    if ($nom === '') {
        $erreur = 'Le nom de la conférence est obligatoire.';
    } elseif ($dateSaisie === '') {
        $erreur = 'La date de la conférence est obligatoire.';
    } elseif ($duree === false || $duree < 1) {
        $erreur = 'La durée doit être un nombre entier supérieur à zéro.';
    } elseif ($placesBrut !== '' && ($places === false || $places < 0)) {
        $erreur = 'Le nombre de places doit être un entier positif ou nul.';
    } elseif ($emailPro !== '' && !filter_var($emailPro, FILTER_VALIDATE_EMAIL)) {
        $erreur = 'L’adresse e-mail professionnelle est invalide.';
    } elseif ($profReferent === false) {
        $erreur = 'Le professeur référent sélectionné est invalide.';
    } elseif (!is_array($classesSelectionnees)) {
        $erreur = 'La sélection des classes est invalide.';
    } else {
        $date = Date::createFromFormat('Y-m-d', $dateSaisie);

        if (!$date) {
            $erreur = 'La date saisie est invalide.';
        } else {
            try {
                $pdo->beginTransaction();

                if ($profReferent !== null) {
                    $checkProf = $pdo->prepare(
                        "SELECT COUNT(*) FROM `User` WHERE id = ? AND role = 1"
                    );
                    $checkProf->execute([$profReferent]);

                    if ((int) $checkProf->fetchColumn() !== 1) {
                        throw new RuntimeException('Le professeur référent choisi est introuvable.');
                    }
                }

                $insert = $pdo->prepare(
                    "INSERT INTO `Conference`
                    (nom, nom_intervenant, email_pro, description, `date`,
                     duree_minutes, nombre_places, visibilite,
                     enregistrement_autorise, lieu, id_createur, id_prof_referent)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );

                $insert->execute([
                    $nom,
                    $nomIntervenant !== '' ? $nomIntervenant : null,
                    $emailPro !== '' ? $emailPro : null,
                    $description !== '' ? $description : null,
                    $date->format('Y-m-d H:i:s'),
                    $duree,
                    $places,
                    $visibilite,
                    $enregistrement,
                    $lieu !== '' ? $lieu : 'Amphi',
                    $userId,
                    $profReferent
                ]);

                $conferenceId = (int) $pdo->lastInsertId();

                $insertClasse = $pdo->prepare(
                    "INSERT INTO `conference_classe` (id_conference, id_classe)
                     VALUES (?, ?)"
                );

                foreach ($classesSelectionnees as $classeId) {
                    $classeId = filter_var($classeId, FILTER_VALIDATE_INT);

                    if (!$classeId) {
                        throw new RuntimeException('Une classe sélectionnée est invalide.');
                    }

                    $insertClasse->execute([$conferenceId, $classeId]);
                }

                $pdo->commit();
                header('Location: conference.php?created=1');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());
                $erreur = 'La création a échoué. Vérifiez les informations et la configuration de la base.';
            }
        }
    }
}

/* Liste des conférences. */
$conferences = $pdo->query(
    "SELECT c.* FROM `Conference` c ORDER BY c.`date` ASC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA - Gestion des conférences</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="bord">
<main id="wrapper">
    <h1>SPHEA - Espace de gestion</h1>

    <?php if (isset($_GET['created'])): ?>
        <p>La conférence a bien été créée.</p>
    <?php endif; ?>

    <?php if (isset($_GET['updated'])): ?>
        <p>La conférence a bien été modifiée.</p>
    <?php endif; ?>

    <?php if (isset($_GET['deleted'])): ?>
        <p>La conférence a bien été supprimée.</p>
    <?php endif; ?>

    <?php if ($erreur !== ''): ?>
        <p class="erreur"><?= h($erreur) ?></p>
    <?php endif; ?>

    <h2>Créer une nouvelle conférence</h2>

    <form action="conference.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= h(jetonCsrf()) ?>">

        <div>
            <label for="nom">Nom de la conférence *</label>
            <input id="nom" type="text" name="nom" maxlength="255" required>
        </div>

        <div>
            <label for="nom_intervenant">Nom de l’intervenant</label>
            <input id="nom_intervenant" type="text" name="nom_intervenant" maxlength="255">
        </div>

        <div>
            <label for="email_pro">E-mail du professionnel</label>
            <input id="email_pro" type="email" name="email_pro" maxlength="255">
        </div>

        <div>
            <label for="description">Description</label>
            <textarea id="description" name="description"></textarea>
        </div>

        <?php if ($userRole === 3): ?>
            <div>
                <label for="lieu">Lieu (réservé à l’administrateur)</label>
                <input id="lieu" type="text" name="lieu" maxlength="255" value="Amphi">
            </div>
        <?php else: ?>
            <p>Le lieu sera défini par l’administrateur (valeur par défaut : Amphi).</p>
        <?php endif; ?>

        <div>
            <label for="date">Date *</label>
            <input id="date" type="date" name="date" required>
        </div>

        <div>
            <label for="duree_minutes">Durée (en minutes) *</label>
            <input id="duree_minutes" type="number" name="duree_minutes" min="1" required>
        </div>

        <div>
            <label for="nombre_places">Nombre de places (vide = illimité)</label>
            <input id="nombre_places" type="number" name="nombre_places" min="0">
        </div>

        <fieldset>
            <legend>Classes concernées</legend>
            <?php foreach ($classes as $classe): ?>
                <label>
                    <input type="checkbox" name="classes[]" value="<?= (int) $classe['id'] ?>">
                    <?= h($classe['nom']) ?> (Section : <?= h($classe['section']) ?>)
                </label><br>
            <?php endforeach; ?>
        </fieldset>

        <div>
            <label for="id_prof_referent">Professeur référent</label>
            <select id="id_prof_referent" name="id_prof_referent">
                <option value="">-- Aucun --</option>
                <?php foreach ($professeurs as $prof): ?>
                    <option value="<?= (int) $prof['id'] ?>"><?= h($prof['email']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label for="visibilite">Visibilité</label>
            <select id="visibilite" name="visibilite">
                <option value="1">Ouverte (publique)</option>
                <option value="0">Fermée (privée)</option>
            </select>
        </div>

        <div>
            <label>
                <input type="checkbox" name="enregistrement_autorise" value="1">
                Enregistrement ou captation vidéo autorisé(e)
            </label>
        </div>

        <button type="submit">Enregistrer la conférence</button>
    </form>

    <h2>Agenda des conférences</h2>

    <?php if (!$conferences): ?>
        <p>Aucune conférence trouvée.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Titre</th>
                    <th>Intervenant</th>
                    <th>Description</th>
                    <th>Date / durée</th>
                    <th>Lieu</th>
                    <th>Nombre de places</th>
                    <th>Enregistrement</th>
                    <th>Visibilité</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($conferences as $conf): ?>
                <tr>
                    <td><?= h($conf['nom']) ?></td>
                    <td><?= h($conf['nom_intervenant']) ?></td>
                    <td><?= h($conf['description']) ?></td>
                    <td>
                        <?= h(date('d/m/Y', strtotime($conf['date']))) ?>
                        (<?= (int) $conf['duree_minutes'] ?> min)
                    </td>
                    <td><?= h($conf['lieu']) ?></td>
                    <td><?= $conf['nombre_places'] === null ? 'Illimité' : (int) $conf['nombre_places'] ?></td>
                    <td><?= (int) $conf['enregistrement_autorise'] === 1 ? 'Oui' : 'Non' ?></td>
                    <td><?= (int) $conf['visibilite'] === 1 ? 'Ouverte' : 'Fermée' ?></td>
                    <td>
                        <?php if ($userRole === 3 || (int) $conf['id_createur'] === $userId): ?>
                            <a href="edit-conference.php?id=<?= (int) $conf['id'] ?>">Modifier</a>

                            <form method="post" action="supp-conference.php"
                                  onsubmit="return confirm('Voulez-vous vraiment supprimer cette conférence ?');"
                                  style="display:inline">
                                <input type="hidden" name="csrf_token" value="<?= h(jetonCsrf()) ?>">
                                <input type="hidden" name="id" value="<?= (int) $conf['id'] ?>">
                                <button type="submit">Supprimer</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</main>
</body>
</html>
