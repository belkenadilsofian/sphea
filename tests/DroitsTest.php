<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class DroitsTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    private function connecteComme(int $role, int $id = 1): void
    {
        $_SESSION['user'] = ['id' => $id, 'email' => 'test@exemple.fr', 'role' => $role, 'est_videur' => false];
    }

    public function testVisiteurNaAucunDroit(): void
    {
        $this->assertFalse(peut('board.voir'));
    }

    public function testEtudiantNePeutPasCreerDeConference(): void
    {
        $this->connecteComme(ROLE_ETUDIANT);

        $this->assertFalse(peut('conference.creer'));
    }

    public function testProfNeModifieQueSesConferences(): void
    {
        $this->connecteComme(ROLE_PROFESSEUR, 5);

        $this->assertTrue(peut('conference.modifier', ['id_prof_referent' => 5]));
        $this->assertFalse(peut('conference.modifier', ['id_prof_referent' => 9]));
    }

    public function testPermissionInconnue(): void
    {
        $this->expectException(InvalidArgumentException::class);

        peut('conference.creeer');
    }

    public function testConferenceOuverteVisibleParUnEtudiant(): void
    {
        $this->connecteComme(ROLE_ETUDIANT);

        $this->assertTrue(peut('conference.voir', ['visibilite' => 1]));
        $this->assertTrue(peut('inscription.creer', ['visibilite' => 1]));
    }

    public function testConferenceFermeeInterditeAUnEtudiant(): void
    {
        $this->connecteComme(ROLE_ETUDIANT);

        $this->assertFalse(peut('conference.voir', ['visibilite' => 0]));
        $this->assertFalse(peut('inscription.creer', ['visibilite' => 0]));
    }

    public function testIntervenantNeVoitQueSesConferencesFermees(): void
    {
        $this->connecteComme(ROLE_INTERVENANT, 5);

        $this->assertTrue(peut('conference.voir', ['visibilite' => 0, 'id_intervenant' => 5]));
        $this->assertFalse(peut('conference.voir', ['visibilite' => 0, 'id_intervenant' => 9]));
    }

    public function testColonneDunAutreRoleIgnoree(): void
    {
        $this->connecteComme(ROLE_PROFESSEUR, 5);

        $this->assertFalse(peut('conference.modifier', ['id_intervenant' => 5]));
    }

    public function testCreateurPeutModifierSaConference(): void
    {
        $this->connecteComme(ROLE_INTERVENANT, 5);

        $this->assertTrue(peut('conference.modifier', ['id_createur' => 5]));
    }

    public function testAdminModifieToutesLesConferences(): void
    {
        $this->connecteComme(ROLE_ADMIN, 1);

        $this->assertTrue(peut('conference.modifier', ['id_createur' => 9]));
    }

    public function testVideurPeutValiderLesPresences(): void
    {
        $this->connecteComme(ROLE_ETUDIANT);
        $this->assertFalse(peut('presence.valider'));

        $_SESSION['user']['est_videur'] = true;
        $this->assertTrue(peut('presence.valider'));
    }
}
