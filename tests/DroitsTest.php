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
}
