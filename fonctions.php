<?php
declare(strict_types=1);

/** Échappe une valeur avant de l'insérer dans le HTML (protection XSS). */
function e(?string $valeur): string
{
    return htmlspecialchars($valeur ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Valeur échappée, ou mention par défaut si le champ n'est pas encore rempli. */
function afficher(?string $valeur): string
{
    return trim($valeur ?? '') === '' ? 'Non renseigné' : e($valeur);
}

/**
 * Renvoie le lundi à 00:00 de la semaine demandée (format ISO "2026-W49").
 * Paramètre absent ou invalide : semaine en cours.
 */
function lundiDeLaSemaine(mixed $semaine, DateTimeImmutable $maintenant): DateTimeImmutable
{
    if (is_string($semaine) && preg_match('/^(\d{4})-W(\d{2})$/D', $semaine, $m)) {
        $lundi = $maintenant->setISODate((int) $m[1], (int) $m[2])->setTime(0, 0);

        // Rejette les semaines inexistantes (W00, W60...)
        if ($lundi->format('o-\WW') === $semaine) {
            return $lundi;
        }
    }

    return $maintenant->modify('monday this week')->setTime(0, 0);
}

function dateEnFrancais(DateTimeImmutable $date): string
{
    $jours = [1 => 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
    $mois = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet',
             'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    return sprintf(
        '%s %s %s %s',
        $jours[(int) $date->format('N')],
        $date->format('j') === '1' ? '1er' : $date->format('j'),
        $mois[(int) $date->format('n')],
        $date->format('Y')
    );
}

function dureeEnTexte(int $minutes): string
{
    $heures = intdiv($minutes, 60);
    $reste = $minutes % 60;

    if ($heures === 0) {
        return "$reste min";
    }

    return $reste === 0 ? "$heures h" : sprintf('%d h %02d', $heures, $reste);
}
