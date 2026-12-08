<?php

// Déconnexion (doit s'exécuter avant tout affichage : include en haut de page)
if (isset($_GET['logout'])) {
    $_SESSION = [];
    session_destroy();
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Le traitement du formulaire de connexion (POST) est géré par pdoSPHEA.php
// (authentifier() + creerSession() + redirigerSelonRole()).
// Ce fichier ne s'occupe que de l'affichage du bloc connexion / déconnexion.

$dejaConnecte = isset($_SESSION['utilisateur']);

function afficherBlocConnexion(bool $dejaConnecte, string $erreur, string $lienInscription = 'inscriptionSPHEA.php'): void {
    if (!$dejaConnecte): ?>
        <main class="auth">
            <div class="auth__card stack">
                <h1 class="title-accent">Connexion</h1>

                <?php if ($erreur !== ''): ?>
                    <div class="alert alert--danger" role="alert"><?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>

                <form class="form" method="POST" action="">
                    <div class="field">
                        <label class="field__label" for="email">Adresse e-mail</label>
                        <input class="input" type="email" id="email" name="email"
                               placeholder="vous@exemple.com" autocomplete="email"
                               value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                               required autofocus>
                    </div>
                    <div class="field">
                        <label class="field__label" for="mdp">Mot de passe</label>
                        <input class="input" type="password" id="mdp" name="mdp"
                               placeholder="••••••••" autocomplete="current-password" required>
                    </div>
                    <button class="btn btn--primary btn--block" type="submit">Se connecter</button>
                </form>

                <a class="btn btn--ghost btn--block" href="<?= htmlspecialchars($lienInscription, ENT_QUOTES, 'UTF-8') ?>">S'inscrire</a>
            </div>
        </main>
    <?php else: ?>
        <header class="site-header">
            <div class="container">
                <a class="brand" href="boardSPHEA.php">SPHEA</a>
                <div class="cluster">
                    <span class="user-chip"><?= htmlspecialchars($_SESSION['utilisateur']['email'], ENT_QUOTES, 'UTF-8') ?></span>
                    <a class="btn btn--accent btn--sm" href="?logout=1">Se déconnecter</a>
                </div>
            </div>
        </header>
    <?php endif;
}
