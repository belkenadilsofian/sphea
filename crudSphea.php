<?php
declare(strict_types=1);
require __DIR__ . '/includes/auth.php';

$adminEmail = e($_SESSION['admin_email'] ?? 'Administrateur');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administration SPHEA</title>
    <link rel="stylesheet" href="css/admin.css">
</head>
<body>
<header class="topbar">
    <div><span class="brand">SPHEA</span><span class="muted">Administration</span></div>
    <div class="header-actions">
        <span class="role">Administrateur</span>
        <form method="post" action="logout.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button class="button small secondary" type="submit">Déconnexion</button>
        </form>
    </div>
</header>
<main class="container admin-home">
    <section class="page-heading">
        <div>
            <p class="eyebrow">ESPACE SÉCURISÉ</p>
            <h1>Bienvenue dans l'administration SPHEA</h1>
            <p class="muted">Vous êtes connecté avec le compte <?= $adminEmail ?>.</p>
        </div>
    </section>
    <section class="panel rights-shortcut">
        <div>
            <h2>Gestion des utilisateurs</h2>
            <p class="muted">Modifier le rôle et les droits d’accès des comptes SPHEA.</p>
        </div>
        <a class="button primary" href="gestion_droits.php">Gérer les droits</a>
    </section>
    <section class="panel admin-welcome">
        <div class="admin-icon" aria-hidden="true">✓</div>
        <div>
            <h2>Connexion administrateur réussie</h2>
            <p class="muted">Votre espace administrateur est actif. La gestion des conférences est développée dans un module séparé par un autre membre du groupe.</p>
        </div>
    </section>
    <p class="footnote">Ce module permet la connexion administrateur et la gestion des rôles des utilisateurs. La gestion des conférences reste dans un module séparé.</p>
</main>
</body>
</html>
