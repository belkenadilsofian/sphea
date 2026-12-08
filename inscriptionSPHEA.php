<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/db.php';

if (user() !== null) {
    header('Location: boardSPHEA.php');
    exit;
}

$erreur = '';
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email        = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $motDePasse   = is_string($_POST['mdp'] ?? null) ? $_POST['mdp'] : '';
    $confirmation = is_string($_POST['mdp_confirmation'] ?? null) ? $_POST['mdp_confirmation'] : '';

    if (!csrfValide()) {
        $erreur = 'Le formulaire a expiré, veuillez réessayer.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $erreur = 'Adresse e-mail invalide.';
    } elseif (strlen($motDePasse) < 8) {
        $erreur = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif (strlen($motDePasse) > 60) {
        $erreur = 'Le mot de passe est trop long.';
    } elseif ($motDePasse !== $confirmation) {
        $erreur = 'Les deux mots de passe sont différents.';
    } else {
        try {
            db()->prepare('INSERT INTO User (role, email, mdp) VALUES (?, ?, ?)')
                ->execute([ROLE_ETUDIANT, $email, password_hash($motDePasse, PASSWORD_DEFAULT)]);

            connecter(['id' => db()->lastInsertId(), 'role' => ROLE_ETUDIANT, 'email' => $email]);
            header('Location: boardSPHEA.php');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                error_log('SPHEA - inscription : ' . $e->getMessage());
                $erreur = "Impossible de créer le compte pour le moment.";
            } else {
                $erreur = 'Un compte existe déjà avec cette adresse e-mail.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA - Inscription</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
<main class="auth">
    <div class="auth__card stack">
        <h1 class="title-accent">Inscription</h1>

        <?php if ($erreur !== ''): ?>
            <div class="alert alert--danger" role="alert"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form class="form" method="post" action="inscriptionSPHEA.php">
            <?= champCsrf() ?>

            <div class="field">
                <label class="field__label" for="email">Adresse e-mail</label>
                <input class="input" type="email" id="email" name="email"
                       value="<?= htmlspecialchars($email) ?>"
                       maxlength="255" placeholder="vous@exemple.com" autocomplete="username" required autofocus>
            </div>

            <div class="field">
                <label class="field__label" for="mdp">Mot de passe</label>
                <input class="input" type="password" id="mdp" name="mdp"
                       minlength="8" autocomplete="new-password" required>
                <span class="field__help">8 caractères minimum.</span>
            </div>

            <div class="field">
                <label class="field__label" for="mdp_confirmation">Confirmer le mot de passe</label>
                <input class="input" type="password" id="mdp_confirmation" name="mdp_confirmation"
                       minlength="8" autocomplete="new-password" required>
            </div>

            <button class="btn btn--primary btn--block" type="submit">Créer mon compte</button>
        </form>

        <a class="btn btn--ghost btn--block" href="connexion.php">Déjà un compte ? Se connecter</a>
    </div>
</main>
</body>
</html>
