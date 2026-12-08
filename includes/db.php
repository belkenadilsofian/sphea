<?php

function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $c = require __DIR__ . '/../config/database.php';
        try {
            $pdo = new PDO(
                "mysql:host={$c['hote']};port={$c['port']};dbname={$c['base']};charset=utf8mb4",
                $c['utilisateur'],
                $c['mot_de_passe'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            error_log('SPHEA - connexion BDD : ' . $e->getMessage());
            http_response_code(500);
            exit('Base de données indisponible. Vérifiez que MySQL est démarré.');
        }
    }

    return $pdo;
}

/** Renvoie la ligne de l'utilisateur si l'e-mail et le mdp est bon sinon null. */
function verifierIdentifiants(string $email, string $motDePasse): ?array
{
    $req = db()->prepare('SELECT id, email, role, mdp, est_videur FROM User WHERE email = ?');
    $req->execute([$email]);
    $user = $req->fetch();

    if (!$user) {
        password_hash($motDePasse, PASSWORD_DEFAULT);
        return null;
    }

    return password_verify($motDePasse, $user['mdp']) ? $user : null;
}
