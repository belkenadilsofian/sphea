<?php
declare(strict_types=1);

// Tous les require se font AVANT le moindre affichage (sinon header() échoue).
require_once __DIR__ . '/includes/auth.php';   // session, user(), peut(), exiger(), champCsrf(), csrfValide()
require_once __DIR__ . '/includes/db.php';     // db()
require_once __DIR__ . '/fonctions.php';       // e(), afficher(), lundiDeLaSemaine(), dateEnFrancais(), dureeEnTexte()
defined('ROLE_ADMIN') || require_once __DIR__ . '/config/roles.php';   // ROLE_ADMIN

/* ============================================================
   0. CONSTANTES
   ============================================================ */
const CAPACITE_AMPHI = 340;       // cahier des charges : conférence majeure = amphi, 340 places maximum
const LIEU_PAR_DEFAUT = 'Amphi';  // valeur par défaut de Conference.lieu

/* ============================================================
   1. CONTROLE D'ACCES
   ============================================================ */
exiger('board.voir');   // pas connecté -> connexion.php ; pas le droit -> 403

$user = user();

// Interface réservée à l'admin (rôle 3). On utilise user() (clé de session $_SESSION['user']),
// pas verifierAcces() de checkrightsSPHEA.php qui lit l'ancienne clé $_SESSION['utilisateur'].
if ((int) ($user['role'] ?? -1) !== ROLE_ADMIN) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}

/* ============================================================
   2. REQUETES SQL
   (à déplacer dans requetes.php si vous préférez tout centraliser)
   ============================================================ */

/**
 * TOUTES les conférences entre $debut (inclus) et $fin (exclue), sans filtre sur l'utilisateur.
 * L'admin a le droit de voir email_pro (tableau des droits : "Voir mail du pro" = oui pour l'admin).
 * Les sous-requêtes évitent les doublons (une ligne par conférence, quel que soit le nombre de classes).
 */
function conferencesAdminDeLaSemaine(PDO $pdo, DateTimeImmutable $debut, DateTimeImmutable $fin): array
{
    $sql = <<<'SQL'
        SELECT c.id,
               c.nom,
               c.nom_intervenant,
               c.email_pro,
               c.description,
               c.date,
               c.duree_minutes,
               c.nombre_places,
               c.visibilite,
               c.enregistrement_autorise,
               c.lieu,
               ref.email AS referent_email,
               (SELECT COUNT(*)
                FROM Inscription ins
                WHERE ins.id_conference = c.id) AS nb_inscrits,
               (SELECT GROUP_CONCAT(cl.nom ORDER BY cl.nom SEPARATOR ', ')
                FROM conference_classe cc
                JOIN Classe cl ON cl.id = cc.id_classe
                WHERE cc.id_conference = c.id) AS classes
        FROM Conference c
        LEFT JOIN User ref ON ref.id = c.id_prof_referent
        WHERE c.date >= :debut
          AND c.date <  :fin
        ORDER BY c.date, c.id
        SQL;

    $requete = $pdo->prepare($sql);
    $requete->execute([
        'debut' => $debut->format('Y-m-d H:i:s'),
        'fin'   => $fin->format('Y-m-d H:i:s'),
    ]);

    return $requete->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * E-mails des inscrits, classés par conférence : [id_conference => ['a@x.fr', 'b@x.fr'], ...]
 * Une seule requête pour toute la semaine (au lieu d'une par conférence).
 */
function inscritsParConference(PDO $pdo, array $ids): array
{
    if (!$ids) {
        return [];
    }

    $marques = implode(',', array_fill(0, count($ids), '?'));
    $requete = $pdo->prepare(
        "SELECT ins.id_conference, u.email
         FROM Inscription ins
         JOIN User u ON u.id = ins.id_user
         WHERE ins.id_conference IN ($marques)
         ORDER BY u.email"
    );
    $requete->execute(array_values($ids));

    $inscrits = [];
    foreach ($requete->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
        $inscrits[(int) $ligne['id_conference']][] = $ligne['email'];
    }
    return $inscrits;
}

/** Lieux déjà utilisés (+ le lieu par défaut) : suggestions pour le champ "Lieu". */
function lieuxConnus(PDO $pdo): array
{
    $lieux = $pdo->query('SELECT DISTINCT lieu FROM Conference ORDER BY lieu')->fetchAll(PDO::FETCH_COLUMN);
    $lieux[] = LIEU_PAR_DEFAUT;
    return array_values(array_unique($lieux));
}

/**
 * Regroupe les conférences d'un même jour en "créneaux simultanés" pour les afficher côte à côte.
 * Deux conférences sont dans le même groupe si leurs horaires se chevauchent
 * (le chevauchement se propage : A chevauche B et B chevauche C -> A, B et C ensemble).
 * Plusieurs conférences en même temps sont autorisées, mais jamais dans le même lieu
 * (voir verifierCreneau()).
 * Retourne [[conf, conf], [conf], ...] dans l'ordre chronologique ; dans un groupe, tri par lieu.
 */
function grouperParCreneau(array $conferences, DateTimeZone $fuseau): array
{
    $groupes   = [];
    $finGroupe = null;   // fin la plus tardive du groupe en cours

    foreach ($conferences as $conf) {   // déjà triées par date (ORDER BY c.date)
        $debut = new DateTimeImmutable($conf['date'], $fuseau);
        $fin   = $debut->modify('+' . (int) $conf['duree_minutes'] . ' minutes');

        if ($finGroupe !== null && $debut < $finGroupe) {
            $groupes[count($groupes) - 1][] = $conf;   // chevauche le groupe en cours
            $finGroupe = max($finGroupe, $fin);
        } else {
            $groupes[] = [$conf];                      // nouveau groupe
            $finGroupe = $fin;
        }
    }

    // Ordre stable côte à côte : par lieu
    foreach ($groupes as &$groupe) {
        usort($groupe, fn(array $a, array $b) => [$a['lieu'], $a['date'], $a['id']] <=> [$b['lieu'], $b['date'], $b['id']]);
    }
    unset($groupe);

    return $groupes;
}

/** Conférence à modifier (colonnes utiles aux contrôles), ou false si introuvable. */
function getConferenceAdmin(PDO $pdo, int $id): array|false
{
    $requete = $pdo->prepare('SELECT id, nom, date, duree_minutes, nombre_places, lieu FROM Conference WHERE id = :id');
    $requete->execute(['id' => $id]);
    return $requete->fetch(PDO::FETCH_ASSOC);
}

/**
 * Vérifie qu'on peut placer la conférence $conf à $debut dans $lieu.
 * Retourne un message d'erreur ou '' si tout est OK.
 *   - Amphi : 340 places maximum ;
 *   - le lieu ne doit pas déjà être occupé par une autre conférence sur le même créneau.
 */
function verifierCreneau(PDO $pdo, array $conf, DateTimeImmutable $debut, string $lieu): string
{
    if ($lieu === '' || mb_strlen($lieu) > 255) {
        return 'Le lieu est obligatoire (255 caractères maximum).';
    }

    if (mb_strtolower($lieu) === mb_strtolower(LIEU_PAR_DEFAUT)
        && $conf['nombre_places'] !== null
        && (int) $conf['nombre_places'] > CAPACITE_AMPHI) {
        return 'L\'amphithéâtre est limité à ' . CAPACITE_AMPHI . ' places : cette conférence en prévoit plus.';
    }

    $fin = $debut->modify('+' . (int) $conf['duree_minutes'] . ' minutes');

    // Chevauchement : l'autre conférence commence avant notre fin ET finit après notre début.
    $requete = $pdo->prepare(
        'SELECT nom
         FROM Conference
         WHERE lieu = :lieu
           AND id <> :id
           AND date < :fin
           AND DATE_ADD(date, INTERVAL duree_minutes MINUTE) > :debut
         LIMIT 1'
    );
    $requete->execute([
        'lieu'  => $lieu,
        'id'    => (int) $conf['id'],
        'fin'   => $fin->format('Y-m-d H:i:s'),
        'debut' => $debut->format('Y-m-d H:i:s'),
    ]);
    $autre = $requete->fetchColumn();

    return $autre !== false ? 'Lieu déjà occupé sur ce créneau par « ' . $autre . ' ».' : '';
}

/* ============================================================
   3. SEMAINE AFFICHEE
   ============================================================ */
$fuseau = new DateTimeZone('Europe/Paris');

// Lundi de la semaine affichée (?semaine=2026-W49), sinon semaine en cours
$lundi = lundiDeLaSemaine($_GET['semaine'] ?? null, new DateTimeImmutable('now', $fuseau));

/* ============================================================
   4. TRAITEMENT DES ACTIONS (méthode POST)
   Actions : deplacer (glisser-déposer), modifier (date, heure, lieu), supprimer.
   Pattern POST -> redirection -> GET : un F5 ne rejoue pas l'action.
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $pdo     = db();
    $action  = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $id      = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $message = ['danger', 'Action inconnue.'];
    $retour  = $lundi;   // semaine affichée après traitement

    // Etape 1 - Jeton CSRF et conférence existante
    if (!csrfValide()) {
        $message = ['danger', 'Le formulaire a expiré, veuillez réessayer.'];
    } elseif ($id === false || ($conf = getConferenceAdmin($pdo, $id)) === false) {
        $message = ['danger', 'Conférence introuvable.'];
    } else {
        try {
            $ancien = new DateTimeImmutable($conf['date'], $fuseau);

            // Etape 2 - Calcul du nouveau créneau selon l'action
            if ($action === 'deplacer') {
                // Glisser-déposer : on change le JOUR, l'heure et le lieu restent identiques
                $jour    = is_string($_POST['jour'] ?? null) ? $_POST['jour'] : '';
                $j       = DateTimeImmutable::createFromFormat('!Y-m-d', $jour, $fuseau);
                $nouveau = ($j !== false && $j->format('Y-m-d') === $jour)
                    ? $j->setTime((int) $ancien->format('H'), (int) $ancien->format('i'))
                    : null;
                $lieu = (string) $conf['lieu'];
            } elseif ($action === 'modifier') {
                $date    = is_string($_POST['date'] ?? null) ? $_POST['date'] : '';
                $heure   = is_string($_POST['heure'] ?? null) ? $_POST['heure'] : '';
                $nouveau = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $heure", $fuseau);
                if ($nouveau !== false && $nouveau->format('Y-m-d H:i') !== "$date $heure") {
                    $nouveau = null;
                }
                $lieu = trim(is_string($_POST['lieu'] ?? null) ? $_POST['lieu'] : '');
            }

            // Etape 3 - Contrôles puis écriture en base
            if ($action === 'deplacer' || $action === 'modifier') {
                if (!$nouveau) {
                    $message = ['danger', 'Date ou heure invalide.'];
                } elseif (($erreur = verifierCreneau($pdo, $conf, $nouveau, $lieu)) !== '') {
                    $message = ['danger', $erreur];
                } else {
                    $pdo->prepare('UPDATE Conference SET date = :date, lieu = :lieu WHERE id = :id')
                        ->execute(['date' => $nouveau->format('Y-m-d H:i:s'), 'lieu' => $lieu, 'id' => $id]);
                    $retour  = $nouveau->modify('monday this week')->setTime(0, 0);   // on suit la conférence
                    $message = ['success', '« ' . $conf['nom'] . ' » : ' . dateEnFrancais($nouveau)
                                . ' à ' . $nouveau->format('H:i') . ', lieu : ' . $lieu . '.'];
                }
            } elseif ($action === 'supprimer') {
                // Les inscriptions, présences et classes liées partent avec (ON DELETE CASCADE)
                $pdo->prepare('DELETE FROM Conference WHERE id = :id')->execute(['id' => $id]);
                $message = ['success', '« ' . $conf['nom'] . ' » a été supprimée.'];
            }
        } catch (PDOException $e) {
            error_log('SPHEA - adminAgenda : ' . $e->getMessage());
            $message = ['danger', 'Impossible d\'enregistrer la modification pour le moment.'];
        }
    }

    $_SESSION['flash_admin'] = $message;
    header('Location: adminAgenda.php?semaine=' . $retour->format('o-\WW'));
    exit;
}

// Message laissé par l'action précédente (affiché une seule fois)
$flash = $_SESSION['flash_admin'] ?? null;
unset($_SESSION['flash_admin']);

/* ============================================================
   5. DONNEES DE LA SEMAINE
   ============================================================ */
$conferences = conferencesAdminDeLaSemaine(db(), $lundi, $lundi->modify('+7 days'));
$inscrits    = inscritsParConference(db(), array_map('intval', array_column($conferences, 'id')));
$lieux       = lieuxConnus(db());

// Conférences classées par jour : ['2026-12-02' => [conf, conf], ...]
// Le board n'affiche que du lundi au vendredi : on compte celles du week-end pour les signaler.
$conferencesParJour = [];
$nbWeekend = 0;
foreach ($conferences as $conf) {
    $cle = substr($conf['date'], 0, 10);
    $conferencesParJour[$cle][] = $conf;
    if ((int) (new DateTimeImmutable($cle))->format('N') >= 6) {
        $nbWeekend++;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SPHEA – Interface admin</title>
    <link rel="stylesheet" href="styleSPHEA.css">
    <style>
        /* Le glisser-déposer HTML5 ne fonctionne pas au tactile : on garde le défilement de la page. */
        .draggable { touch-action: auto; }
        .event .seats, .event .form, .event .alert { margin-top: var(--sp-3); }
        /* Plusieurs conférences peuvent avoir lieu en même temps (dans des salles différentes) :
           chaque jour est une ligne pleine largeur, les conférences simultanées sont côte à côte.
           Pour revenir à la grille 5 colonnes, supprimer la ligne .board ci-dessous. */
        .board { grid-template-columns: 1fr; }
        .simultane { display: flex; flex-wrap: wrap; gap: var(--sp-2); align-items: flex-start; }
        .simultane > .event { flex: 1 1 16rem; width: auto; min-width: 0; cursor: grab; }
        .event[role="button"]:focus-visible { outline: 3px solid var(--c-accent); outline-offset: 2px; }
        /* Fenêtre de modification : centrée sur grand écran (la feuille de style l'ancre en bas, style mobile) */
        body.modal-open { overflow: hidden; }
        .modal__header h2 { margin: 0; font-size: var(--fs-lg); }
        .form--creneau { grid-template-columns: 1fr 1fr; }
        .form--creneau .field--lieu { grid-column: 1 / -1; }
        @media (min-width: 40rem) {
            .modal { align-items: center; padding: var(--sp-5); }
            .modal__dialog { max-width: 40rem; border-radius: var(--radius-lg); }
        }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="container">
            <a class="brand" href="boardSPHEA.php">SPHEA</a>
            <div class="cluster">
                <span class="user-chip"><?= e($user['email'] ?? '') ?></span>
                <form method="post" action="deconnexion.php">
                    <?= champCsrf() ?>
                    <button class="btn btn--accent btn--sm" type="submit">Se déconnecter</button>
                </form>
            </div>
        </div>
    </header>

    <main class="main">
        <div class="container">
            <h1 class="title-accent mb-4">Interface admin</h1>
            <h2 class="mb-4">Semaine du <?= e(lcfirst(dateEnFrancais($lundi))) ?> au <?= e(lcfirst(dateEnFrancais($lundi->modify('+4 days')))) ?></h2>

            <?php if ($flash): ?>
                <div class="alert alert--<?= $flash[0] === 'success' ? 'success' : 'danger' ?> mb-4" role="alert"><?= e($flash[1]) ?></div>
            <?php endif; ?>

            <p class="alert alert--info mb-4">Glissez une conférence sur un autre jour pour la déplacer (même heure, même lieu). Cliquez dessus pour ouvrir sa fenêtre : vous y changerez la date, l'heure et le lieu, ou vous la supprimerez. Plusieurs conférences peuvent avoir lieu en même temps (affichées côte à côte), à condition d'être dans des salles différentes.</p>

            <!-- Navigation entre les semaines -->
            <div class="board__toolbar">
                <a class="btn btn--ghost btn--sm" href="?semaine=<?= e($lundi->modify('-7 days')->format('o-\WW')) ?>">← Semaine précédente</a>
                <a class="btn btn--accent btn--sm" href="adminAgenda.php">Aujourd'hui</a>
                <a class="btn btn--ghost btn--sm" href="?semaine=<?= e($lundi->modify('+7 days')->format('o-\WW')) ?>">Semaine suivante →</a>
            </div>

            <?php if (!$conferencesParJour): ?>
                <p class="alert alert--info mb-4">Aucune conférence cette semaine.</p>
            <?php endif; ?>

            <?php if ($nbWeekend > 0): ?>
                <p class="alert alert--warning mb-4"><?= $nbWeekend ?> conférence(s) programmée(s) le week-end, non affichée(s) dans la grille.</p>
            <?php endif; ?>

            <!-- Formulaire unique du glisser-déposer : le JavaScript le remplit puis l'envoie -->
            <form id="form-deplacer" method="post" action="" hidden>
                <?= champCsrf() ?>
                <input type="hidden" name="action" value="deplacer">
                <input type="hidden" name="id" id="deplacer-id">
                <input type="hidden" name="jour" id="deplacer-jour">
            </form>

            <!-- Suggestions de lieux pour les champs "Lieu" -->
            <datalist id="liste-lieux">
                <?php foreach ($lieux as $lieuConnu): ?>
                    <option value="<?= e($lieuConnu) ?>">
                <?php endforeach; ?>
            </datalist>

            <div class="board">
                <?php for ($n = 0; $n < 5; $n++): ?>
                    <?php
                    $jour = $lundi->modify("+$n days");
                    $duJour = $conferencesParJour[$jour->format('Y-m-d')] ?? [];
                    ?>
                    <section class="board__day<?= $jour->format('Y-m-d') === (new DateTimeImmutable('now', $fuseau))->format('Y-m-d') ? ' is-today' : '' ?>">
                        <h3 class="board__day-title"><?= e(dateEnFrancais($jour)) ?></h3>
                        <!-- Chaque case-jour est une zone de dépôt (data-jour = date reçue par le serveur) -->
                        <div class="board__slot drop-zone" data-jour="<?= $jour->format('Y-m-d') ?>">

                        <?php if (!$duJour): ?>
                            <p class="text-sm text-muted">Aucune conférence</p>
                        <?php endif; ?>

                        <?php foreach (grouperParCreneau($duJour, $fuseau) as $groupe): ?>
                        <!-- Un groupe = conférences qui se chevauchent dans le temps, affichées côte à côte -->
                        <div class="simultane">
                        <?php foreach ($groupe as $conf): ?>
                            <?php
                            $id    = (int) $conf['id'];
                            $debut = new DateTimeImmutable($conf['date'], $fuseau);
                            $duree = (int) $conf['duree_minutes'];
                            $fin   = $debut->modify("+$duree minutes");

                            // Places : NULL = illimité (cahier des charges)
                            $places     = $conf['nombre_places'] === null ? null : (int) $conf['nombre_places'];
                            $nbInscrits = (int) $conf['nb_inscrits'];
                            $complet    = $places !== null && $nbInscrits >= $places;
                            $pourcent   = $places ? min(100, (int) round($nbInscrits / $places * 100)) : 0;
                            $remplissage = $pourcent >= 100 ? ' is-full' : ($pourcent >= 80 ? ' is-almost-full' : '');

                            $ouverte  = (int) $conf['visibilite'] === 1;
                            $majeure  = mb_strtolower((string) $conf['lieu']) === mb_strtolower(LIEU_PAR_DEFAUT) && $places === CAPACITE_AMPHI;
                            $classeEvent = 'event' . ($majeure ? ' event--major' : '') . (!$ouverte ? ' event--closed' : '') . ($complet ? ' event--full' : '');
                            ?>
                            <!-- Carte compacte : un clic ouvre la fenêtre de la conférence (voir plus bas).
                                 Toute la carte est déplaçable (glisser-déposer) ; clic simple = ouverture. -->
                            <article class="<?= $classeEvent ?> draggable" id="conference-<?= $id ?>" data-id="<?= $id ?>"
                                     draggable="true" role="button" tabindex="0"
                                     aria-haspopup="dialog" aria-controls="modal-<?= $id ?>"
                                     data-modal="modal-<?= $id ?>">
                                <span class="event__time"><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?></span>
                                <span class="event__title"><?= e($conf['nom']) ?></span>
                                <span class="event__speaker">Lieu : <?= e((string) $conf['lieu']) ?></span>
                                <span>
                                    <?php if ($majeure): ?><span class="badge badge--major">Majeure</span><?php endif; ?>
                                    <span class="badge <?= $ouverte ? 'badge--open' : 'badge--closed' ?>"><?= $ouverte ? 'Ouverte' : 'Fermée' ?></span>
                                    <?php if ($complet): ?><span class="badge badge--full">Complet</span><?php endif; ?>
                                </span>
                            </article>
                        <?php endforeach; ?>
                        </div>
                        <?php endforeach; ?>
                        </div>
                    </section>
                <?php endfor; ?>
            </div>
        </div>
    </main>

    <!-- Fenêtres de modification : une par conférence, hors de la grille pour ne pas gêner le glisser-déposer.
         Les boutons du pied de fenêtre sont reliés aux formulaires par l'attribut form="..." (pas de formulaires imbriqués). -->
    <?php foreach ($conferences as $conf): ?>
        <?php
        $id    = (int) $conf['id'];
        $debut = new DateTimeImmutable($conf['date'], $fuseau);
        $duree = (int) $conf['duree_minutes'];

        $places     = $conf['nombre_places'] === null ? null : (int) $conf['nombre_places'];
        $nbInscrits = (int) $conf['nb_inscrits'];
        $pourcent   = $places ? min(100, (int) round($nbInscrits / $places * 100)) : 0;
        $remplissage = $pourcent >= 100 ? ' is-full' : ($pourcent >= 80 ? ' is-almost-full' : '');
        ?>
        <div class="modal" id="modal-<?= $id ?>" role="dialog" aria-modal="true" aria-labelledby="modal-titre-<?= $id ?>">
            <div class="modal__dialog">
                <div class="modal__header">
                    <h2 id="modal-titre-<?= $id ?>"><?= e($conf['nom']) ?></h2>
                    <button class="modal__close" type="button" data-fermer aria-label="Fermer">&times;</button>
                </div>

                <div class="modal__body stack">
                    <dl class="meta">
                        <dt><strong>Intervenant</strong></dt>
                        <dd><?= afficher($conf['nom_intervenant']) ?></dd>
                        <dt><strong>E-mail du professionnel</strong></dt>
                        <dd><?= afficher($conf['email_pro']) ?></dd>
                        <dt><strong>Contenu</strong></dt>
                        <dd><?= nl2br(afficher($conf['description'])) ?></dd>
                        <dt><strong>Classes concernées</strong></dt>
                        <dd><?= afficher($conf['classes']) ?></dd>
                        <dt><strong>Référent</strong></dt>
                        <dd><?= afficher($conf['referent_email']) ?></dd>
                        <dt><strong>Durée</strong></dt>
                        <dd><?= e(dureeEnTexte($duree)) ?></dd>
                        <dt><strong>Enregistrement vidéo</strong></dt>
                        <dd><?= (int) $conf['enregistrement_autorise'] === 1 ? 'Autorisé' : 'Non autorisé' ?></dd>
                        <dt><strong>Inscrits</strong></dt>
                        <dd><?= empty($inscrits[$id]) ? 'Aucun inscrit' : e(implode(', ', $inscrits[$id])) ?></dd>
                    </dl>

                    <!-- Places disponibles (nombre_places NULL = illimité) -->
                    <div class="seats">
                        <?php if ($places === null): ?>
                            <span>Places illimitées – <?= $nbInscrits ?> inscrit(s)</span>
                        <?php else: ?>
                            <span><?= $nbInscrits ?> / <?= $places ?> places prises</span>
                            <div class="seats__bar">
                                <div class="seats__fill<?= $remplissage ?>" style="width: <?= $pourcent ?>%"></div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Attribution du lieu + changement de créneau -->
                    <form class="form form--creneau" id="form-modifier-<?= $id ?>" method="post" action="">
                        <?= champCsrf() ?>
                        <input type="hidden" name="action" value="modifier">
                        <input type="hidden" name="id" value="<?= $id ?>">

                        <div class="field">
                            <label class="field__label" for="date-<?= $id ?>">Date</label>
                            <input class="input" type="date" id="date-<?= $id ?>" name="date" value="<?= $debut->format('Y-m-d') ?>" required>
                        </div>
                        <div class="field">
                            <label class="field__label" for="heure-<?= $id ?>">Heure</label>
                            <input class="input" type="time" id="heure-<?= $id ?>" name="heure" value="<?= $debut->format('H:i') ?>" required>
                        </div>
                        <div class="field field--lieu">
                            <label class="field__label" for="lieu-<?= $id ?>">Lieu</label>
                            <input class="input" type="text" id="lieu-<?= $id ?>" name="lieu" list="liste-lieux"
                                   maxlength="255" value="<?= e((string) $conf['lieu']) ?>" required>
                            <span class="field__help">Seul l'admin attribue les lieux.</span>
                        </div>
                    </form>

                    <!-- Suppression (confirmation côté navigateur ; les inscriptions sont supprimées en cascade) -->
                    <form id="form-supprimer-<?= $id ?>" method="post" action=""
                          onsubmit="return confirm('Supprimer définitivement cette conférence et ses inscriptions ?');">
                        <?= champCsrf() ?>
                        <input type="hidden" name="action" value="supprimer">
                        <input type="hidden" name="id" value="<?= $id ?>">
                    </form>
                </div>

                <div class="modal__footer">
                    <button class="btn btn--danger btn--sm" type="submit" form="form-supprimer-<?= $id ?>">Supprimer</button>
                    <button class="btn btn--ghost btn--sm" type="button" data-fermer>Annuler</button>
                    <button class="btn btn--primary btn--sm" type="submit" form="form-modifier-<?= $id ?>">Enregistrer</button>
                </div>
            </div>
        </div>
    <?php endforeach; ?>

    <script>
    // Glisser-déposer : on dépose une conférence sur un jour -> le formulaire caché part au serveur,
    // qui vérifie le créneau (lieu libre, 340 places en amphi) puis enregistre ou refuse.
    (function () {
        var form = document.getElementById('form-deplacer');
        var enCours = null;   // carte en cours de déplacement

        document.querySelectorAll('.event.draggable').forEach(function (resume) {
            resume.addEventListener('dragstart', function (ev) {
                enCours = resume;
                resume.classList.add('is-dragging');
                ev.dataTransfer.effectAllowed = 'move';
                ev.dataTransfer.setData('text/plain', enCours.dataset.id);   // requis par Firefox
            });
            resume.addEventListener('dragend', function () {
                resume.classList.remove('is-dragging');
                document.querySelectorAll('.drop-zone').forEach(function (z) { z.classList.remove('is-over'); });
                enCours = null;
            });
        });

        document.querySelectorAll('.drop-zone').forEach(function (zone) {
            zone.addEventListener('dragover', function (ev) {
                if (!enCours) { return; }
                ev.preventDefault();   // autorise le dépôt
                zone.classList.add('is-over');
            });
            zone.addEventListener('dragleave', function (ev) {
                if (!zone.contains(ev.relatedTarget)) { zone.classList.remove('is-over'); }
            });
            zone.addEventListener('drop', function (ev) {
                ev.preventDefault();
                zone.classList.remove('is-over');
                if (!enCours || enCours.closest('.drop-zone') === zone) { return; }   // même jour : rien à faire
                document.getElementById('deplacer-id').value   = enCours.dataset.id;
                document.getElementById('deplacer-jour').value = zone.dataset.jour;
                form.submit();
            });
        });
    })();

    // Fenêtres de modification : ouverture au clic (ou Entrée / Espace), fermeture par la croix,
    // « Annuler », un clic sur le fond ou la touche Échap. Le focus revient sur la carte à la fermeture.
    (function () {
        var ouverte = null;   // fenêtre ouverte
        var origine = null;   // carte qui l'a ouverte

        function ouvrir(modale, carte) {
            ouverte = modale;
            origine = carte;
            modale.classList.add('is-open');
            document.body.classList.add('modal-open');
            var champ = modale.querySelector('input[name="date"]') || modale.querySelector('[data-fermer]');
            if (champ) { champ.focus(); }
        }

        function fermer() {
            if (!ouverte) { return; }
            ouverte.classList.remove('is-open');
            document.body.classList.remove('modal-open');
            if (origine) { origine.focus(); }
            ouverte = origine = null;
        }

        document.querySelectorAll('.event[data-modal]').forEach(function (carte) {
            var modale = document.getElementById(carte.dataset.modal);
            carte.addEventListener('click', function () { ouvrir(modale, carte); });
            carte.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); ouvrir(modale, carte); }
            });
        });

        document.querySelectorAll('.modal').forEach(function (modale) {
            modale.addEventListener('click', function (ev) {
                if (ev.target === modale || ev.target.closest('[data-fermer]')) { fermer(); }
            });
        });

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') { fermer(); }
        });
    })();
    </script>
</body>
</html>
