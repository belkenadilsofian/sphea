<?php

/* ============================================================
   0. CONFIGURATION ET DEPENDANCES
   ============================================================ */
require_once __DIR__ . '/roles.php';   // ROLE_ETUDIANT, ROLE_PROFESSEUR, ROLE_INTERVENANT, ROLE_ADMIN

const DB_HOST      = 'localhost';
const DB_NAME      = 'ProjetSPHEA';    // base créée par conferences_schema.sql
const DB_USER      = 'root';
const DB_PASS      = 'root';
const PAGE_ACCUEIL = 'boardSPHEA.php'; // page affichée après connexion

/* ============================================================
   1. CONNEXION A LA BASE DE DONNEES
   ============================================================ */
function getConnexion(): PDO {
    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        return $pdo;
    } catch (PDOException $e) {
        die('Erreur de connexion : ' . $e->getMessage());
    }
}

/* ============================================================
   2. FONCTIONS METIER
   ============================================================ */

/**
 * Valide les champs du formulaire.
 * Retourne un message d'erreur ou '' si tout est OK.
 */
function validerFormulaire(string $email, string $mdp): string {
    if (empty($email) || empty($mdp)) {
        return 'Veuillez remplir tous les champs.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Adresse e-mail invalide.';
    }
    return '';
}

/**
 * Cherche l'utilisateur en base par son email.
 * Retourne le tableau de données ou false si introuvable.
 * Table User (cahier des charges) : id, role, email, mdp, ...
 */
function getUtilisateurParEmail(string $email): array|false {
    $pdo  = getConnexion();
    $stmt = $pdo->prepare('SELECT id, email, mdp, role FROM User WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    return $stmt->fetch();
}

/**
 * Vérifie les identifiants contre la base de données.
 * Retourne le tableau utilisateur ou false si échec.
 */
function authentifier(string $email, string $mdp): array|false {
    $utilisateur = getUtilisateurParEmail($email);

    // Email introuvable
    if ($utilisateur === false) {
        return false;
    }

    // Mot de passe incorrect
    // password_verify() compare le mdp saisi avec le hash stocké en base
    if (!password_verify($mdp, $utilisateur['mdp'])) {
        return false;
    }

    return $utilisateur;
}

/**
 * Crée la session après connexion réussie.
 * session_regenerate_id(true) prévient le vol de session.
 */
function creerSession(array $utilisateur): void {
    session_regenerate_id(true);
    $_SESSION['utilisateur'] = [
        'id'    => (int) $utilisateur['id'],
        'email' => $utilisateur['email'],
        'role'  => (int) $utilisateur['role'],   // 0 étudiant, 1 professeur, 2 intervenant, 3 admin
    ];
}

function executerRequete(string $sql, array $params = []): array|false {
    try {
        $pdo  = getConnexion();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return false;
    }
}

/* ============================================================
   3. REDIRECTION SELON LE ROLE
   ============================================================ */

function redirigerSelonRole(int $role): void {
    // Page d'arrivée par rôle : à modifier ici si l'admin ou un autre rôle
    // doit atterrir ailleurs (ex. une interface admin dédiée).
    $pages = [
        ROLE_ETUDIANT    => PAGE_ACCUEIL,
        ROLE_PROFESSEUR  => PAGE_ACCUEIL,
        ROLE_INTERVENANT => PAGE_ACCUEIL,
        ROLE_ADMIN       => PAGE_ACCUEIL,
    ];
    header('Location: ' . ($pages[$role] ?? PAGE_ACCUEIL));
    exit;
}

/* ============================================================
   4. TRAITEMENT DU FORMULAIRE (méthode POST)
   ============================================================ */

$erreur = '';
$succes = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email = trim($_POST['email'] ?? '');
    $mdp   = $_POST['mdp']        ?? '';

    // Etape 1 - Validation des champs
    $erreur = validerFormulaire($email, $mdp);

    // Etape 2 - Vérification des identifiants en base
    if ($erreur === '') {
        $utilisateur = authentifier($email, $mdp);

        if ($utilisateur === false) {
            $erreur = 'Identifiants incorrects.';
        } else {
            // Etape 3 - Création de session
            creerSession($utilisateur);

            // Etape 4 - Redirection selon le rôle
            redirigerSelonRole((int) $utilisateur['role']);
        }
    }
}

// L'utilisateur est-il déjà connecté ?
$dejaConnecte = isset($_SESSION['utilisateur']);
$session      = $_SESSION['utilisateur'] ?? null;
