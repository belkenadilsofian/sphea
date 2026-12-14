<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';    // session, user(), champCsrf(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/checkrightsSPHEA.php'; // verifierAcces()
require_once __DIR__ . '/includes/db.php';      // db()
require_once __DIR__ . '/fonctions.php';        // e()

verifierAcces([ROLE_ADMIN]);   // pas administrateur -> redirigé vers boardSPHEA.php

$pdo   = db();
$idMoi = user()['id'];   // id du compte connecté

$roles = [
    0 => 'Étudiant',
    1 => 'Enseignant',
    2 => 'Intervenant',
    3 => 'Administrateur',
];
$longueurMdpMin = 12;

/** Message affiché une fois après une redirection (évite le renvoi du formulaire au rechargement). */
function crudFlash(string $type, string $texte): void
{
    $_SESSION['crud_flash'] = ['type' => $type, 'texte' => $texte];
}

function crudRediriger(string $url = 'crudSphea.php'): void
{
    header('Location: ' . $url);
    exit;
}

function roleValide(mixed $role, array $roles): bool
{
    return is_int($role) && array_key_exists($role, $roles);
}

/** L'e-mail est-il déjà pris par un autre compte que $sauf ? */
function emailDejaUtilise(PDO $pdo, string $email, int $sauf = 0): bool
{
    $requete = $pdo->prepare('SELECT 1 FROM `User` WHERE email = :email AND id <> :id LIMIT 1');
    $requete->execute(['email' => $email, 'id' => $sauf]);

    return (bool) $requete->fetchColumn();
}

// ---------------------------------------------------------------------------
// Traitement des formulaires (ajouter / modifier / supprimer)
// ---------------------------------------------------------------------------
$erreurCreation = '';
$erreurEdition  = '';
$saisie         = ['email' => '', 'role' => 0];   // pour réafficher le formulaire d'ajout après une erreur
$modifierId     = filter_input(INPUT_GET, 'modifier', FILTER_VALIDATE_INT) ?: 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValide()) {
        http_response_code(403);
        exit('Requête invalide. Rechargez la page et réessayez.');
    }

    $action = (string) ($_POST['action'] ?? '');
    $id     = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: 0;
    $email  = trim((string) ($_POST['email'] ?? ''));
    $role   = filter_input(INPUT_POST, 'role', FILTER_VALIDATE_INT);
    $mdp    = (string) ($_POST['mdp'] ?? '');

    // ----- AJOUTER -----
    if ($action === 'creer') {
        $saisie = ['email' => $email, 'role' => is_int($role) ? $role : 0];

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $erreurCreation = 'Veuillez saisir une adresse e-mail valide.';
        } elseif (!roleValide($role, $roles)) {
            $erreurCreation = 'Le rôle choisi est invalide.';
        } elseif (strlen($mdp) < $longueurMdpMin) {
            $erreurCreation = "Le mot de passe doit contenir au moins $longueurMdpMin caractères.";
        } elseif (emailDejaUtilise($pdo, $email)) {
            $erreurCreation = 'Cette adresse e-mail est déjà utilisée.';
        } else {
            try {
                $requete = $pdo->prepare('INSERT INTO `User` (role, email, mdp) VALUES (:role, :email, :mdp)');
                $requete->execute([
                    'role'  => $role,
                    'email' => $email,
                    'mdp'   => password_hash($mdp, PASSWORD_DEFAULT),
                ]);
                crudFlash('success', 'Le compte ' . $email . ' a été créé.');
                crudRediriger();
            } catch (PDOException $exception) {
                $erreurCreation = 'Création impossible. Vérifiez les informations et réessayez.';
            }
        }
    }

    // ----- MODIFIER -----
    if ($action === 'modifier') {
        $modifierId = $id;

        $requete = $pdo->prepare('SELECT id, email, role FROM `User` WHERE id = :id');
        $requete->execute(['id' => $id]);
        $existant = $requete->fetch();

        if (!$existant) {
            crudFlash('danger', 'Utilisateur introuvable.');
            crudRediriger();
        }

        // On ne peut pas changer son propre rôle (évite de se retirer l'accès par erreur).
        if ($id === $idMoi) {
            $role = (int) $existant['role'];
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $erreurEdition = 'Veuillez saisir une adresse e-mail valide.';
        } elseif (!roleValide($role, $roles)) {
            $erreurEdition = 'Le rôle choisi est invalide.';
        } elseif ($mdp !== '' && strlen($mdp) < $longueurMdpMin) {
            $erreurEdition = "Le nouveau mot de passe doit contenir au moins $longueurMdpMin caractères.";
        } elseif (emailDejaUtilise($pdo, $email, $id)) {
            $erreurEdition = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
        } else {
            try {
                $sql    = 'UPDATE `User` SET email = :email, role = :role';
                $params = ['email' => $email, 'role' => $role, 'id' => $id];
                if ($mdp !== '') {                      // mot de passe vide = inchangé
                    $sql .= ', mdp = :mdp';
                    $params['mdp'] = password_hash($mdp, PASSWORD_DEFAULT);
                }
                $pdo->prepare($sql . ' WHERE id = :id')->execute($params);

                crudFlash('success', 'Le compte ' . $email . ' a été mis à jour.');
                crudRediriger();
            } catch (PDOException $exception) {
                $erreurEdition = 'Modification impossible. Veuillez réessayer.';
            }
        }
    }

    // ----- SUPPRIMER -----
    if ($action === 'supprimer') {
        if ($id === 0) {
            crudFlash('danger', 'Les informations transmises sont invalides.');
        } elseif ($id === $idMoi) {
            crudFlash('danger', 'Vous ne pouvez pas supprimer votre propre compte.');
        } else {
            try {
                $requete = $pdo->prepare('DELETE FROM `User` WHERE id = :id');
                $requete->execute(['id' => $id]);
                crudFlash(
                    $requete->rowCount() > 0 ? 'success' : 'danger',
                    $requete->rowCount() > 0 ? 'Le compte a été supprimé.' : 'Utilisateur introuvable.'
                );
            } catch (PDOException $exception) {
                // Clé étrangère : le compte est lié à des conférences, des inscriptions, etc.
                crudFlash('danger', 'Suppression impossible : ce compte est encore lié à des conférences ou des inscriptions.');
            }
        }
        crudRediriger();
    }
}

// ---------------------------------------------------------------------------
// Données à afficher
// ---------------------------------------------------------------------------
$flash = $_SESSION['crud_flash'] ?? null;
unset($_SESSION['crud_flash']);

// Compte en cours de modification (formulaire affiché au-dessus du tableau)
$enEdition = null;
if ($modifierId > 0) {
    $requete = $pdo->prepare('SELECT id, email, role FROM `User` WHERE id = :id');
    $requete->execute(['id' => $modifierId]);
    $enEdition = $requete->fetch() ?: null;
}

// Liste, avec recherche facultative par e-mail (?q=...)
$recherche = trim((string) ($_GET['q'] ?? ''));
$sql       = 'SELECT id, email, role FROM `User`';
$params    = [];
if ($recherche !== '') {
    $sql .= ' WHERE email LIKE :q';
    $params['q'] = '%' . addcslashes($recherche, '%_\\') . '%';
}
$requete = $pdo->prepare($sql . ' ORDER BY email ASC');
$requete->execute($params);
$utilisateurs = $requete->fetchAll();

function libelleRole(int $role, array $roles): string
{
    return $roles[$role] ?? 'Rôle inconnu';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administration SPHEA – Utilisateurs</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
<header class="site-header">
    <div class="container">
        <a class="brand" href="crudSphea.php">SPHEA – Administration</a>
        <div class="cluster">
            <span class="user-chip"><?= e(user()['email'] ?? '') ?></span>
            <a class="btn btn--accent btn--sm" href="boardSPHEA.php">Mon agenda</a>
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
            <h1 class="title-accent">Gestion des utilisateurs</h1>
            <a class="btn btn--primary" href="conference.php">Gérer les conférences</a>
        </div>

        <?php if ($flash): ?>
            <p class="alert alert--<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> mb-4" role="status">
                <?= e($flash['texte']) ?>
            </p>
        <?php endif; ?>

        <!-- ================= AJOUTER ================= -->
        <section class="card mb-5">
            <div class="card__header"><h2>Ajouter un utilisateur</h2></div>
            <div class="card__body">
                <?php if ($erreurCreation !== ''): ?>
                    <p class="alert alert--danger mb-4" role="alert"><?= e($erreurCreation) ?></p>
                <?php endif; ?>
                <form method="post" class="form form--2col">
                    <?= champCsrf() ?>
                    <input type="hidden" name="action" value="creer">

                    <div class="field">
                        <label class="field__label" for="creer-email">Adresse e-mail</label>
                        <input class="input" id="creer-email" type="email" name="email" required maxlength="255"
                               autocomplete="off" value="<?= e($saisie['email']) ?>" placeholder="prenom.nom@exemple.fr">
                    </div>

                    <div class="field">
                        <label class="field__label" for="creer-role">Rôle</label>
                        <select class="select" id="creer-role" name="role">
                            <?php foreach ($roles as $valeur => $libelle): ?>
                                <option value="<?= $valeur ?>" <?= $saisie['role'] === $valeur ? 'selected' : '' ?>>
                                    <?= e($libelle) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="field field--full">
                        <label class="field__label" for="creer-mdp">Mot de passe</label>
                        <input class="input" id="creer-mdp" type="password" name="mdp" required
                               minlength="<?= $longueurMdpMin ?>" autocomplete="new-password">
                        <span class="field__help"><?= $longueurMdpMin ?> caractères minimum. L'utilisateur pourra le changer plus tard.</span>
                    </div>

                    <div class="field--full">
                        <button class="btn btn--primary" type="submit">Créer le compte</button>
                    </div>
                </form>
            </div>
        </section>

        <!-- ================= MODIFIER (affiché si ?modifier=ID) ================= -->
        <?php if ($enEdition): ?>
            <?php $estMoi = (int) $enEdition['id'] === $idMoi; ?>
            <section class="card card--major mb-5" id="edition">
                <div class="card__header"><h2>Modifier le compte</h2></div>
                <div class="card__body">
                    <?php if ($erreurEdition !== ''): ?>
                        <p class="alert alert--danger mb-4" role="alert"><?= e($erreurEdition) ?></p>
                    <?php endif; ?>
                    <form method="post" class="form form--2col">
                        <?= champCsrf() ?>
                        <input type="hidden" name="action" value="modifier">
                        <input type="hidden" name="id" value="<?= (int) $enEdition['id'] ?>">

                        <div class="field">
                            <label class="field__label" for="modifier-email">Adresse e-mail</label>
                            <input class="input" id="modifier-email" type="email" name="email" required maxlength="255"
                                   value="<?= e($_POST['email'] ?? $enEdition['email']) ?>">
                        </div>

                        <div class="field">
                            <label class="field__label" for="modifier-role">Rôle</label>
                            <select class="select" id="modifier-role" name="role" <?= $estMoi ? 'disabled' : '' ?>>
                                <?php foreach ($roles as $valeur => $libelle): ?>
                                    <option value="<?= $valeur ?>" <?= (int) $enEdition['role'] === $valeur ? 'selected' : '' ?>>
                                        <?= e($libelle) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($estMoi): ?>
                                <span class="field__help">Vous ne pouvez pas modifier votre propre rôle.</span>
                            <?php endif; ?>
                        </div>

                        <div class="field field--full">
                            <label class="field__label" for="modifier-mdp">Nouveau mot de passe</label>
                            <input class="input" id="modifier-mdp" type="password" name="mdp"
                                   autocomplete="new-password" placeholder="Laisser vide pour ne pas le changer">
                            <span class="field__help"><?= $longueurMdpMin ?> caractères minimum si vous le changez.</span>
                        </div>

                        <div class="field--full cluster">
                            <button class="btn btn--primary" type="submit">Enregistrer</button>
                            <a class="btn btn--ghost" href="crudSphea.php">Annuler</a>
                        </div>
                    </form>
                </div>
            </section>
        <?php endif; ?>

        <!-- ================= LISTE ================= -->
        <section>
            <div class="board__toolbar">
                <h2><?= count($utilisateurs) ?> utilisateur<?= count($utilisateurs) > 1 ? 's' : '' ?></h2>
                <form method="get" class="cluster">
                    <label class="sr-only" for="recherche">Rechercher par e-mail</label>
                    <input class="input" id="recherche" type="search" name="q" value="<?= e($recherche) ?>"
                           placeholder="Rechercher par e-mail">
                    <button class="btn btn--ghost btn--sm" type="submit">Rechercher</button>
                    <?php if ($recherche !== ''): ?>
                        <a class="btn btn--ghost btn--sm" href="crudSphea.php">Effacer</a>
                    <?php endif; ?>
                </form>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Adresse e-mail</th><th>Rôle</th><th>Actions</th></tr>
                    </thead>
                    <tbody>
                    <?php if (!$utilisateurs): ?>
                        <tr><td colspan="3" class="text-muted">Aucun utilisateur trouvé.</td></tr>
                    <?php endif; ?>

                    <?php foreach ($utilisateurs as $compte): ?>
                        <?php $cestMoi = (int) $compte['id'] === $idMoi; ?>
                        <tr>
                            <td>
                                <strong><?= e($compte['email']) ?></strong>
                                <?php if ($cestMoi): ?><span class="badge">Votre compte</span><?php endif; ?>
                            </td>
                            <td>
                                <span class="badge<?= (int) $compte['role'] === ROLE_ADMIN ? ' badge--major' : '' ?>">
                                    <?= e(libelleRole((int) $compte['role'], $roles)) ?>
                                </span>
                            </td>
                            <td>
                                <div class="cluster">
                                    <a class="btn btn--ghost btn--sm"
                                       href="crudSphea.php?modifier=<?= (int) $compte['id'] ?>#edition">Modifier</a>
                                    <?php if (!$cestMoi): ?>
                                        <form method="post"
                                              onsubmit="return confirm('Supprimer définitivement ce compte ?');">
                                            <?= champCsrf() ?>
                                            <input type="hidden" name="action" value="supprimer">
                                            <input type="hidden" name="id" value="<?= (int) $compte['id'] ?>">
                                            <button class="btn btn--danger btn--sm" type="submit">Supprimer</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</main>
</body>
</html>