<?php
declare(strict_types=1);

require_once __DIR__ . '/pdoSPHEA.php';
require_once __DIR__ . '/securite.php';

exigerRoles([1, 3]);

$userId = (int) $_SESSION['utilisateur'];
$userRole = (int) $_SESSION['utilisateur']['role'];

$idConf = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$idConf) {
    http_response_code(400);
    exit('Identifiant de conférence invalide.');
}

$stmt = $pdo->prepare("SELECT * FROM `Conference` WHERE id = ?");
$stmt->execute([$idConf]);
$conf = $stmt->fetch();

if (!$conf) {
    http_response_code(404);
    exit('Conférence introuvable.');
}

/* Un professeur ne modifie que ses conférences ; l'administrateur peut tout modifier. */
if ($userRole !== 3 && (int) $conf['id_createur'] !== $userId) {
    http_response_code(403);
    exit('Vous n’avez pas le droit de modifier cette conférence.');
}

$classes = $pdo->query(
    "SELECT id, nom, section FROM `Classe` ORDER BY nom"
)->fetchAll();

$professeurs = $pdo->query(
    "SELECT id, email FROM `User` WHERE role = 1 ORDER BY email"
)->fetchAll();

$stmtClasses = $pdo->prepare(
    "SELECT id_classe FROM `conference_classe` WHERE id_conference = ?"
);
$stmtClasses->execute([$idConf]);
$classesActuelles = array_map('intval', $stmtClasses->fetchAll(PDO::FETCH_COLUMN));

$erreur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifierCsrf();

    $nom = trim($_POST['nom'] ?? '');
    $nomIntervenant = trim($_POST['nom_intervenant'] ?? '');
    $emailPro = trim($_POST['email_pro'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $dateSaisie = trim($_POST['date'] ?? '');
    $duree = filter_var($_POST['duree_minutes'] ?? null, FILTER_VALIDATE_INT);
    $placesBrut = trim($_POST['nombre_places'] ?? '');
    $places = $placesBrut === '' ? null : filter_var($placesBrut, FILTER_VALIDATE_INT);
    $profReferent = ($_POST['id_prof_referent'] ?? '') === ''
        ? null
        : filter_var($_POST['id_prof_referent'], FILTER_VALIDATE_INT);
    $classesSelectionnees = $_POST['classes'] ?? [];
    $visibilite = ($_POST['visibilite'] ?? '0') === '1' ? 1 : 0;
    $enregistrement = isset($_POST['enregistrement_autorise']) ? 1 : 0;

    /* Le lieu reste modifiable uniquement par l'administrateur, comme prévu dans votre code initial. */
    $lieu = $userRole === 3
        ? trim($_POST['lieu'] ?? '')
        : $conf['lieu'];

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
    } elseif ($profReferent === false || !is_array($classesSelectionnees)) {
        $erreur = 'Les données sélectionnées sont invalides.';
    } else {
        $date = Date::createFromFormat('Y-m-d', $dateSaisie);

        if (!$date) {
            $erreur = 'La date ou l’heure saisie est invalide.';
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

                $update = $pdo->prepare(
                    "UPDATE `Conference` SET
                        nom = ?, nom_intervenant = ?, email_pro = ?, description = ?,
                        `date` = ?, duree_minutes = ?, nombre_places = ?, visibilite = ?,
                        enregistrement_autorise = ?, lieu = ?, id_prof_referent = ?
                     WHERE id = ?"
                );

                $update->execute([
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
                    $profReferent,
                    $idConf
                ]);

                $pdo->prepare(
                    "DELETE FROM `conference_classe` WHERE id_conference = ?"
                )->execute([$idConf]);

                $insertClasse = $pdo->prepare(
                    "INSERT INTO `conference_classe` (id_conference, id_classe)
                     VALUES (?, ?)"
                );

                foreach ($classesSelectionnees as $classeId) {
                    $classeId = filter_var($classeId, FILTER_VALIDATE_INT);

                    if (!$classeId) {
                        throw new RuntimeException('Une classe sélectionnée est invalide.');
                    }

                    $insertClasse->execute([$idConf, $classeId]);
                }

                $pdo->commit();
                header('Location: conference.php?updated=1');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());
                $erreur = 'La modification a échoué. Vérifiez les informations saisies.';
            }
        }
    }
}

$dateForm = date('Y-m-d\TH:i', strtotime($conf['date']));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Modifier la conférence - SPHEA</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main>
    <h1>Modifier la conférence</h1>

    <?php if ($erreur !== ''): ?>
        <p class="erreur"><?= h($erreur) ?></p>
    <?php endif; ?>

    <form method="post" action="edit-conference.php?id=<?= (int) $idConf ?>">
        <input type="hidden" name="csrf_token" value="<?= h(jetonCsrf()) ?>">

        <div>
            <label for="nom">Nom de la conférence *</label>
            <input id="nom" type="text" name="nom" maxlength="255"
                   value="<?= h($conf['nom']) ?>" required>
        </div>

        <div>
            <label for="nom_intervenant">Nom de l’intervenant</label>
            <input id="nom_intervenant" type="text" name="nom_intervenant"
                   value="<?= h($conf['nom_intervenant']) ?>">
        </div>

        <div>
            <label for="email_pro">E-mail professionnel</label>
            <input id="email_pro" type="email" name="email_pro"
                   value="<?= h($conf['email_pro']) ?>">
        </div>

        <div>
            <label for="description">Description</label>
            <textarea id="description" name="description"><?= h($conf['description']) ?></textarea>
        </div>

        <div>
            <label for="date">Date *</label>
            <input id="date" type="date" name="date"
                   value="<?= h($dateForm) ?>" required>
        </div>

        <div>
            <label for="duree_minutes">Durée (en minutes) *</label>
            <input id="duree_minutes" type="number" name="duree_minutes" min="1"
                   value="<?= (int) $conf['duree_minutes'] ?>" required>
        </div>

        <div>
            <label for="nombre_places">Nombre de places (vide = illimité)</label>
            <input id="nombre_places" type="number" name="nombre_places" min="0"
                   value="<?= h($conf['nombre_places']) ?>">
        </div>

        <?php if ($userRole === 3): ?>
            <div>
                <label for="lieu">Lieu (réservé à l’administrateur)</label>
                <input id="lieu" type="text" name="lieu" value="<?= h($conf['lieu']) ?>">
            </div>
        <?php endif; ?>

        <div>
            <label for="id_prof_referent">Professeur référent</label>
            <select id="id_prof_referent" name="id_prof_referent">
                <option value="">-- Aucun --</option>
                <?php foreach ($professeurs as $prof): ?>
                    <option value="<?= (int) $prof['id'] ?>"
                        <?= (int) $conf['id_prof_referent'] === (int) $prof['id'] ? 'selected' : '' ?>>
                        <?= h($prof['email']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <fieldset>
            <legend>Classes concernées</legend>
            <?php foreach ($classes as $classe): ?>
                <label>
                    <input type="checkbox" name="classes[]" value="<?= (int) $classe['id'] ?>"
                        <?= in_array((int) $classe['id'], $classesActuelles, true) ? 'checked' : '' ?>>
                    <?= h($classe['nom']) ?> (<?= h($classe['section']) ?>)
                </label><br>
            <?php endforeach; ?>
        </fieldset>

        <div>
            <label for="visibilite">Visibilité</label>
            <select id="visibilite" name="visibilite">
                <option value="1" <?= (int) $conf['visibilite'] === 1 ? 'selected' : '' ?>>
                    Ouverte (publique)
                </option>
                <option value="0" <?= (int) $conf['visibilite'] === 0 ? 'selected' : '' ?>>
                    Fermée (privée)
                </option>
            </select>
        </div>

        <label>
            <input type="checkbox" name="enregistrement_autorise" value="1"
                <?= (int) $conf['enregistrement_autorise'] === 1 ? 'checked' : '' ?>>
            Enregistrement vidéo autorisé
        </label>

        <p><button type="submit">Enregistrer les modifications</button></p>
    </form>

    <p><a href="conference.php">Retour à la liste</a></p>
</main>
</body>
</html>
