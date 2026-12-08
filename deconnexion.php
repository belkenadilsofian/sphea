<?php
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrfValide()) {
    deconnecter();
}

header('Location: connexion.php');
exit;
