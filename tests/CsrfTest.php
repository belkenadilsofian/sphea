<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $_POST = [];
    }

    public function testChampContientLeJetonDeSession(): void
    {
        $champ = champCsrf();

        $this->assertStringContainsString($_SESSION['csrf'], $champ);
    }

    public function testBonJetonAccepte(): void
    {
        champCsrf();
        $_POST['csrf'] = $_SESSION['csrf'];

        $this->assertTrue(csrfValide());
    }

    public function testJetonAbsentOuFauxRefuse(): void
    {
        champCsrf();
        $this->assertFalse(csrfValide());

        $_POST['csrf'] = 'faux';
        $this->assertFalse(csrfValide());

        $_POST['csrf'] = ['tableau'];
        $this->assertFalse(csrfValide());
    }
}
