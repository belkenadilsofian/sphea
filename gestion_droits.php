<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';   // session, user(), champCsrf(), csrfValide() (charge aussi roles.php)
require_once __DIR__ . '/checkrightsSPHEA.php'; // verifierAcces()
require_once __DIR__ . '/includes/db.php';     // db()
require_once __DIR__ . '/fonctions.php';       // e()

verifierAcces([ROLE_ADMIN]);   // pas administrateur -> redirigé vers boardSPHEA.php

$pdo  = db();
$idMoi = user()['id'];   // id du compte connecté (on ne peut pas modifier son propre rôle)

$roles = [
    0 => 'Étudiant',
    1 => 'Enseignant',
    2 => 'Intervenant',
    3 => 'Administrateur',
];

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValide()) {
        http_response_code(403);
        exit('Requête invalide. Rechargez la page et réessayez.');
    }

    $targetId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $newRole = filter_input(INPUT_POST, 'role', FILTER_VALIDATE_INT);

    if (!$targetId || $newRole === false || $newRole === null || !array_key_exists($newRole, $roles)) {
        $error = 'Les informations transmises sont invalides.';
    } elseif ($targetId === $idMoi) {
        $error = 'Vous ne pouvez pas modifier vos propres droits depuis cette page.';
    } else {
        try {
            $stmt = $pdo->prepare('UPDATE `User` SET role = :role WHERE id = :id');
            $stmt->execute(['role' => $newRole, 'id' => $targetId]);

            if ($stmt->rowCount() > 0) {
                $message = 'Les droits de l’utilisateur ont été mis à jour.';
            } else {
                $check = $pdo->prepare('SELECT id, role FROM `User` WHERE id = :id');
                $check->execute(['id' => $targetId]);
                $existing = $check->fetch();

                if (!$existing) {
                    $error = 'Utilisateur introuvable.';
                } elseif ((int)$existing['role'] === $newRole) {
                    $message = 'Aucune modification : cet utilisateur possède déjà ce rôle.';
                }
            }
        } catch (PDOException $e) {
            $error = 'Impossible de modifier les droits. Veuillez réessayer.';
        }
    }
}

$stmt = $pdo->query('SELECT id, email, role FROM `User` ORDER BY email ASC');
$users = $stmt->fetchAll();

function role_label(int $role, array $roles): string
{
    return $roles[$role] ?? 'Rôle inconnu';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gestion des droits - SPHEA</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
<header class="topbar">
    <div><span class="brand">SPHEA</span><span class="muted">Administration</span></div>
    <div class="header-actions">
        <span class="role">Administrateur</span>
        <a class="button small secondary" href="boardSPHEA.php">Mon agenda</a>
        <form method="post" action="deconnexion.php">
            <?= champCsrf() ?>
            <button class="button small secondary" type="submit">Déconnexion</button>
        </form>
    </div>
</header>

<main class="container">
    <section class="page-heading">
        <div>
            <p class="eyebrow">GESTION DES COMPTES</p>
            <h1>Droits des utilisateurs</h1>
            <p class="muted">Consultez les comptes et modifiez leur rôle sur la plateforme SPHEA.</p>
        </div>
        <a class="toplink" href="crudSphea.php">← Retour à l’administration</a>
    </section>

    <?php if ($message !== ''): ?><div class="alert success" role="status"><?= e($message) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>

    <section class="panel">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Utilisateur</th><th>Rôle actuel</th><th>Modifier les droits</th></tr>
                </thead>
                <tbody>
                <?php if (!$users): ?>
                    <tr><td colspan="3" class="empty">Aucun utilisateur trouvé.</td></tr>
                <?php else: ?>
                    <?php foreach ($users as $compte): ?>
                        <tr>
                            <td>
                                <strong><?= e($compte['email']) ?></strong>
                                <small>Identifiant : <?= (int)$compte['id'] ?></small>
                                <?php if ((int)$compte['id'] === $idMoi): ?>
                                    <small>Votre compte</small>
                                <?php endif; ?>
                            </td>
                            <td><span class="pill"><?= e(role_label((int)$compte['role'], $roles)) ?></span></td>
                            <td>
                                <?php if ((int)$compte['id'] === $idMoi): ?>
                                    <span class="muted">Modification personnelle désactivée</span>
                                <?php else: ?>
                                    <form method="post" class="role-edit-form">
                                        <?= champCsrf() ?>
                                        <input type="hidden" name="user_id" value="<?= (int)$compte['id'] ?>">
                                        <select name="role" aria-label="Nouveau rôle pour <?= e($compte['email']) ?>">
                                            <?php foreach ($roles as $value => $label): ?>
                                                <option value="<?= $value ?>" <?= (int)$compte['role'] === $value ? 'selected' : '' ?>>
                                                    <?= e($label) ?> (<?= $value ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button class="button primary small" type="submit">Enregistrer</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <p class="footnote">Les rôles disponibles sont : étudiant (0), enseignant (1), intervenant (2) et administrateur (3). Vous ne pouvez pas modifier le rôle de votre propre compte.</p>
    </section>
</main>
</body>
</html>