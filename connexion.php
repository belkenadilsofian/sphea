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
    $email      = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    $motDePasse = is_string($_POST['mdp'] ?? null) ? $_POST['mdp'] : '';

    if (!csrfValide()) {
        $erreur = 'Le formulaire a expiré, veuillez réessayer.';
    } elseif ($email === '' || $motDePasse === '') {
        $erreur = 'Veuillez remplir les deux champs.';
    } else {
        $user = verifierIdentifiants($email, $motDePasse);
        if ($user !== null) {
            connecter($user);
            header('Location: boardSPHEA.php');
            exit;
        }
        $erreur = 'E-mail ou mot de passe incorrect.';
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA - Connexion</title>
    <link rel="stylesheet" href="styleSPHEA.css">
</head>
<body>
<main class="auth">
    <div class="auth__card stack">
        <h1 class="title-accent">Connexion</h1>

        <?php if ($erreur !== ''): ?>
            <div class="alert alert--danger" role="alert"><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <form class="form" method="post" action="connexion.php">
            <?= champCsrf() ?>

            <div class="field">
                <label class="field__label" for="email">Adresse e-mail</label>
                <input class="input" type="email" id="email" name="email"
                       value="<?= htmlspecialchars($email) ?>"
                       placeholder="vous@exemple.com" autocomplete="username" required autofocus>
            </div>

            <div class="field">
                <label class="field__label" for="mdp">Mot de passe</label>
                <input class="input" type="password" id="mdp" name="mdp"
                       autocomplete="current-password" required>
            </div>

            <button class="btn btn--primary btn--block" type="submit">Se connecter</button>
        </form>

        <a class="btn btn--ghost btn--block" href="inscriptionSPHEA.php">S'inscrire</a>
    </div>
</main>
</body>
</html>
