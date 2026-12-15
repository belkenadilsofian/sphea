<?php
declare(strict_types=1);

/**
 * Fonctions communes à conference.php (création) et edit-conference.php (modification) :
 * lecture/validation du formulaire et affichage des champs.
 * Prérequis : includes/auth.php (champCsrf, roles.php) et fonctions.php (e()).
 */

/** Valeurs affichées dans un formulaire de création vide. */
function conferenceParDefaut(): array
{
    return [
        'nom'             => '',
        'nom_intervenant' => '',
        'entreprise'      => '',
        'email_pro'       => '',
        'description'     => '',
        'date'            => '',        // format du champ datetime-local : 2026-12-10T09:30
        'duree'           => 60,
        'places'          => null,      // null = illimité
        'lieu'            => 'Amphi',
        'visibilite'      => 1,
        'enregistrement'  => 0,
        'prof'            => null,
        'intervenant'     => null,
        'classes'         => [],
    ];
}

/** Le compte $id existe-t-il avec ce rôle ? */
function compteAvecRole(PDO $pdo, int $id, int $role): bool
{
    $requete = $pdo->prepare('SELECT 1 FROM `User` WHERE id = :id AND role = :role');
    $requete->execute(['id' => $id, 'role' => $role]);

    return (bool) $requete->fetchColumn();
}

/**
 * Lit et valide les champs envoyés par le formulaire.
 *
 * Retourne ['donnees' => [...], 'debut' => DateTimeImmutable|null, 'erreur' => '...'].
 * 'erreur' est vide quand tout est valide.
 * Seul l'administrateur choisit le lieu ; sinon on garde $lieuActuel.
 */
function lireConference(array $post, PDO $pdo, bool $estAdmin, string $lieuActuel): array
{
    $fuseau = new DateTimeZone('Europe/Paris');

    $texte = static function (string $cle) use ($post): string {
        $valeur = $post[$cle] ?? '';
        return is_string($valeur) ? trim($valeur) : '';
    };
    // null si le champ est vide, false s'il n'est pas un entier
    $entierFacultatif = static function (string $cle) use ($texte) {
        $brut = $texte($cle);
        return $brut === '' ? null : filter_var($brut, FILTER_VALIDATE_INT);
    };

    $donnees = [
        'nom'             => $texte('nom'),
        'nom_intervenant' => $texte('nom_intervenant'),
        'entreprise'      => $texte('entreprise_intervenant'),
        'email_pro'       => $texte('email_pro'),
        'description'     => $texte('description'),
        'date'            => $texte('date'),
        'duree'           => filter_var($texte('duree_minutes'), FILTER_VALIDATE_INT),
        'places'          => $entierFacultatif('nombre_places'),
        'lieu'            => $estAdmin ? ($texte('lieu') !== '' ? $texte('lieu') : 'Amphi') : $lieuActuel,
        'visibilite'      => $texte('visibilite') === '1' ? 1 : 0,
        'enregistrement'  => isset($post['enregistrement_autorise']) ? 1 : 0,
        'prof'            => $entierFacultatif('id_prof_referent'),
        'intervenant'     => $entierFacultatif('id_intervenant'),
        'classes'         => [],
    ];

    // Classes cochées : uniquement des entiers positifs
    $classesInvalides = false;
    $brutes = $post['classes'] ?? [];
    if (!is_array($brutes)) {
        $classesInvalides = true;
    } else {
        foreach ($brutes as $brute) {
            $classe = filter_var($brute, FILTER_VALIDATE_INT);
            if ($classe === false || $classe < 1) {
                $classesInvalides = true;
                break;
            }
            $donnees['classes'][] = $classe;
        }
        $donnees['classes'] = array_values(array_unique($donnees['classes']));
    }

    // Date + heure de début (champ datetime-local). Refuse les dates impossibles (31 février…).
    $debut  = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $donnees['date'], $fuseau);
    $alerte = DateTimeImmutable::getLastErrors();
    if ($debut !== false && $alerte !== false && ($alerte['warning_count'] > 0 || $alerte['error_count'] > 0)) {
        $debut = false;
    }

    $erreur = '';
    if ($donnees['nom'] === '') {
        $erreur = 'Le nom de la conférence est obligatoire.';
    } elseif ($debut === false) {
        $erreur = 'La date et l’heure de début sont obligatoires et doivent être valides.';
    } elseif ($donnees['duree'] === false || $donnees['duree'] < 1) {
        $erreur = 'La durée doit être un nombre entier de minutes supérieur à zéro.';
    } elseif ($donnees['places'] === false || ($donnees['places'] !== null && $donnees['places'] < 0)) {
        $erreur = 'Le nombre de places doit être un entier positif ou nul.';
    } elseif (mb_strlen($donnees['entreprise']) > 255) {
        $erreur = 'Le nom de l’entreprise ne doit pas dépasser 255 caractères.';
    } elseif ($donnees['email_pro'] !== '' && !filter_var($donnees['email_pro'], FILTER_VALIDATE_EMAIL)) {
        $erreur = 'L’adresse e-mail professionnelle est invalide.';
    } elseif ($donnees['prof'] === false || $donnees['intervenant'] === false || $classesInvalides) {
        $erreur = 'Les données sélectionnées sont invalides.';
    } elseif ($donnees['prof'] !== null && !compteAvecRole($pdo, $donnees['prof'], ROLE_PROFESSEUR)) {
        $erreur = 'Le professeur référent choisi est introuvable.';
    } elseif ($donnees['intervenant'] !== null && !compteAvecRole($pdo, $donnees['intervenant'], ROLE_INTERVENANT)) {
        $erreur = 'Le compte intervenant choisi est introuvable.';
    }

    return [
        'donnees' => $donnees,
        'debut'   => $debut === false ? null : $debut,
        'erreur'  => $erreur,
    ];
}

/** Affiche les champs du formulaire (la balise <form> et le bouton sont inclus). */
function afficherFormulaireConference(
    array $v,
    array $classes,
    array $professeurs,
    array $intervenants,
    bool $estAdmin,
    string $libelleBouton
): void {
    ?>
    <form method="post" class="form form--2col">
        <?= champCsrf() ?>

        <div class="field">
            <label class="field__label" for="nom">Nom de la conférence <span class="required">*</span></label>
            <input class="input" id="nom" type="text" name="nom" maxlength="255" required
                   value="<?= e((string) $v['nom']) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="date">Date et heure de début <span class="required">*</span></label>
            <input class="input" id="date" type="datetime-local" name="date" required
                   value="<?= e((string) $v['date']) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="duree_minutes">Durée (en minutes) <span class="required">*</span></label>
            <input class="input" id="duree_minutes" type="number" name="duree_minutes" min="1" required
                   value="<?= is_int($v['duree']) ? $v['duree'] : '' ?>">
        </div>

        <div class="field">
            <label class="field__label" for="nombre_places">Nombre de places</label>
            <input class="input" id="nombre_places" type="number" name="nombre_places" min="0"
                   value="<?= is_int($v['places']) ? $v['places'] : '' ?>">
            <span class="field__help">Laisser vide pour un nombre de places illimité.</span>
        </div>

        <div class="field">
            <label class="field__label" for="nom_intervenant">Nom de l’intervenant</label>
            <input class="input" id="nom_intervenant" type="text" name="nom_intervenant" maxlength="255"
                   value="<?= e((string) $v['nom_intervenant']) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="entreprise_intervenant">Entreprise de l’intervenant</label>
            <input class="input" id="entreprise_intervenant" type="text" name="entreprise_intervenant" maxlength="255"
                   value="<?= e((string) $v['entreprise']) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="email_pro">E-mail du professionnel</label>
            <input class="input" id="email_pro" type="email" name="email_pro" maxlength="255"
                   value="<?= e((string) $v['email_pro']) ?>">
        </div>

        <div class="field">
            <label class="field__label" for="id_intervenant">Compte intervenant</label>
            <select class="select" id="id_intervenant" name="id_intervenant">
                <option value="">-- Aucun --</option>
                <?php foreach ($intervenants as $intervenant): ?>
                    <option value="<?= (int) $intervenant['id'] ?>"
                        <?= (int) $v['intervenant'] === (int) $intervenant['id'] ? 'selected' : '' ?>>
                        <?= e($intervenant['email']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="field__help">Permet à l’intervenant de voir cette conférence dans son agenda.</span>
        </div>

        <div class="field">
            <label class="field__label" for="id_prof_referent">Professeur référent</label>
            <select class="select" id="id_prof_referent" name="id_prof_referent">
                <option value="">-- Aucun --</option>
                <?php foreach ($professeurs as $professeur): ?>
                    <option value="<?= (int) $professeur['id'] ?>"
                        <?= (int) $v['prof'] === (int) $professeur['id'] ? 'selected' : '' ?>>
                        <?= e($professeur['email']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($estAdmin): ?>
            <div class="field">
                <label class="field__label" for="lieu">Lieu (réservé à l’administrateur)</label>
                <input class="input" id="lieu" type="text" name="lieu" maxlength="255"
                       value="<?= e((string) $v['lieu']) ?>">
            </div>
        <?php else: ?>
            <div class="field">
                <span class="field__label">Lieu</span>
                <span class="field__help">Défini par l’administrateur (actuellement : <?= e((string) $v['lieu']) ?>).</span>
            </div>
        <?php endif; ?>

        <div class="field">
            <label class="field__label" for="visibilite">Visibilité</label>
            <select class="select" id="visibilite" name="visibilite">
                <option value="1" <?= (int) $v['visibilite'] === 1 ? 'selected' : '' ?>>Ouverte (publique)</option>
                <option value="0" <?= (int) $v['visibilite'] === 0 ? 'selected' : '' ?>>Fermée (privée)</option>
            </select>
        </div>

        <div class="field field--full">
            <label class="field__label" for="description">Description</label>
            <textarea class="textarea" id="description" name="description"><?= e((string) $v['description']) ?></textarea>
        </div>

        <fieldset class="fieldset field--full">
            <legend>Classes concernées</legend>
            <?php if (!$classes): ?>
                <p class="text-muted">Aucune classe enregistrée.</p>
            <?php endif; ?>
            <?php foreach ($classes as $classe): ?>
                <label class="checkbox">
                    <input type="checkbox" name="classes[]" value="<?= (int) $classe['id'] ?>"
                        <?= in_array((int) $classe['id'], array_map('intval', $v['classes']), true) ? 'checked' : '' ?>>
                    <?= e($classe['nom']) ?> (Section : <?= e((string) $classe['section']) ?>)
                </label>
            <?php endforeach; ?>
        </fieldset>

        <div class="field--full">
            <label class="checkbox">
                <input type="checkbox" name="enregistrement_autorise" value="1"
                    <?= (int) $v['enregistrement'] === 1 ? 'checked' : '' ?>>
                Enregistrement ou captation vidéo autorisé(e)
            </label>
        </div>

        <div class="field--full cluster">
            <button class="btn btn--primary" type="submit"><?= e($libelleBouton) ?></button>
            <?php if ($libelleBouton !== 'Enregistrer la conférence'): ?>
                <a class="btn btn--ghost" href="conference.php">Annuler</a>
            <?php endif; ?>
        </div>
    </form>
    <?php
}