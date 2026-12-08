<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class FonctionsTest extends TestCase
{
    public function testDureeEnTexte(): void
    {
        $this->assertSame('45 min', dureeEnTexte(45));
        $this->assertSame('2 h', dureeEnTexte(120));
        $this->assertSame('1 h 05', dureeEnTexte(65));
    }

    public function testEchappeLeHtml(): void
    {
        $this->assertSame('&lt;b&gt;', e('<b>'));
        $this->assertSame('Non renseigné', afficher('   '));
    }

    public function testDateEnFrancais(): void
    {
        $this->assertSame('Mardi 1er décembre 2026', dateEnFrancais(new DateTimeImmutable('2026-12-01')));
    }

    public function testSemaineInvalideDonneLaSemaineEnCours(): void
    {
        $maintenant = new DateTimeImmutable('2026-12-08 15:00');

        $this->assertSame('2026-12-07 00:00', lundiDeLaSemaine('2026-W99', $maintenant)->format('Y-m-d H:i'));
    }

    public function testDureesLimites(): void
    {
        $this->assertSame('0 min', dureeEnTexte(0));
        $this->assertSame('1 h', dureeEnTexte(60));
    }

    public function testAfficherValeurRemplieOuAbsente(): void
    {
        $this->assertSame('Salle &quot;A&quot;', afficher('Salle "A"'));
        $this->assertSame('Non renseigné', afficher(null));
    }

    public function testSemaineValide(): void
    {
        $maintenant = new DateTimeImmutable('2026-12-08 15:00');

        $this->assertSame('2026-11-30 00:00', lundiDeLaSemaine('2026-W49', $maintenant)->format('Y-m-d H:i'));
        // 2026 compte 53 semaines, la dernière commence en décembre
        $this->assertSame('2026-12-28', lundiDeLaSemaine('2026-W53', $maintenant)->format('Y-m-d'));
    }

    public function testSemaineAbsenteOuMalFormee(): void
    {
        $maintenant = new DateTimeImmutable('2026-12-08 15:00');

        foreach ([null, '', 'abc', ['2026-W49'], "2026-W49\n"] as $valeur) {
            $this->assertSame('2026-12-07', lundiDeLaSemaine($valeur, $maintenant)->format('Y-m-d'));
        }
    }
}
