<div class="board">
    <?php for ($n = 0; $n < 5; $n++): ?>
        <?php
        $jour = $lundi->modify("+$n days");
        $duJour = $conferencesParJour[$jour->format('Y-m-d')] ?? [];

        // Répartition par demi-journée selon l'heure de début
        $demiJournees = ['Matin' => [], 'Après-midi' => []];
        foreach ($duJour as $conf) {
            $heureDebut = (int) (new DateTimeImmutable($conf['date'], $fuseau))->format('H');
            $demiJournees[$heureDebut < 12 ? 'Matin' : 'Après-midi'][] = $conf;
        }
        ?>
        <section class="board__day<?= $jour->format('Y-m-d') === (new DateTimeImmutable('now', $fuseau))->format('Y-m-d') ? ' is-today' : '' ?>">
            <h3 class="board__day-title"><?= e(dateEnFrancais($jour)) ?></h3>

            <?php foreach ($demiJournees as $libelle => $confs): ?>
                <div class="board__slot board__slot--<?= $libelle === 'Matin' ? 'matin' : 'apres-midi' ?>">
                    <h4 class="board__slot-title"><?= e($libelle) ?></h4>

                    <?php if (!$confs): ?>
                        <p class="text-sm text-muted">Aucune conférence</p>
                    <?php endif; ?>

                    <?php foreach ($confs as $conf): ?>
                        <?php
                        $debut = new DateTimeImmutable($conf['date'], $fuseau);
                        $duree = (int) $conf['duree_minutes'];
                        $fin = $debut->modify("+$duree minutes");

                        $intervenant = $conf['nom_intervenant']
                            ?: trim(($conf['intervenant_prenom'] ?? '') . ' ' . ($conf['intervenant_nom'] ?? ''));
                        $referent = trim(($conf['referent_prenom'] ?? '') . ' ' . ($conf['referent_nom'] ?? ''));
                        ?>
                        <details class="event" id="conference-<?= (int) $conf['id'] ?>">
                            <summary>
                                <span class="event__time"><?= $debut->format('H:i') ?> - <?= $fin->format('H:i') ?></span>
                                <br>
                                <span class="event__title"><?= e($conf['nom']) ?></span>
                            </summary>
                            <dl class="meta">
                                <dt><strong>Nom de la conférence</strong></dt>
                                <dd><?= e($conf['nom']) ?></dd>
                                <dt><strong>Intervenant</strong></dt>
                                <dd><?= afficher($intervenant) ?></dd>
                                <dt><strong>Entreprise</strong></dt>
                                <dd><?= afficher($conf['entreprise_intervenant'] ?? null) ?></dd>
                                <dt><strong>Contenu</strong></dt>
                                <dd><?= nl2br(afficher($conf['description'])) ?></dd>
                                <dt><strong>Date</strong></dt>
                                <dd><time datetime="<?= $debut->format('Y-m-d') ?>"><?= e(dateEnFrancais($debut)) ?></time></dd>
                                <dt><strong>Heure</strong></dt>
                                <dd><?= $debut->format('H:i') ?></dd>
                                <dt><strong>Durée</strong></dt>
                                <dd><?= e(dureeEnTexte($duree)) ?></dd>
                                <dt><strong>Référent</strong></dt>
                                <dd><?= afficher($referent) ?></dd>
                            </dl>
                        </details>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </section>
    <?php endfor; ?>
</div>