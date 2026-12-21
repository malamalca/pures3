<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Core\View;
use PHPUnit\Framework\TestCase;

/**
 * Prikaz kazalnikov energetske izkaznice (templates/Pures/Projekti/izkaznica.php)
 */
final class IzkaznicaTest extends TestCase
{
    /**
     * Izris predloge z zbiranjem opozoril PHP
     *
     * @param array $vars Spremenljivke predloge
     * @return array{0: string, 1: array<string>}
     */
    private function izris(array $vars): array
    {
        $opozorila = [];
        set_error_handler(function (int $errno, string $errstr) use (&$opozorila) {
            $opozorila[] = $errstr;

            return true;
        });
        try {
            $view = new View($vars);
            $view->area = 'Pures';
            $view->layout = false;
            $html = (string)$view->render('Projekti', 'izkaznica');
        } finally {
            restore_error_handler();
        }

        return [$html, $opozorila];
    }

    /**
     * Nezahtevna stavba kazalnikov EI ne izračuna: brez opozoril in brez pripisanega razreda
     *
     * @return void
     */
    public function testNezahtevnaStavba(): void
    {
        $splosniPodatki = json_decode('{"stavba": {"naziv": "Nezahtevna", "vrsta": "nezahtevna"}}');
        $stavba = json_decode('{"vrsta": "nezahtevna", "ogrevanaPovrsina": 120}');

        [$html, $opozorila] = $this->izris([
            'projectId' => 'TestniProjekt',
            'splosniPodatki' => $splosniPodatki,
            'stavba' => $stavba,
            'refStavba' => null,
        ]);

        $this->assertSame([], $opozorila);
        $this->assertStringContainsString('se kazalniki energetske izkaznice ne izračunajo', $html);
        $this->assertStringNotContainsString('Razred', $html);
        $this->assertStringContainsString('Kazalniki sNES', $html);
    }

    /**
     * Manj zahtevna stavba TestniProjekt: prikaz razreda in kazalnikov ostane nespremenjen
     *
     * @return void
     */
    public function testManjZahtevnaStavba(): void
    {
        $mapa = PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS;
        $splosniPodatki = json_decode((string)file_get_contents($mapa . 'podatki' . DS . 'splosniPodatki.json'));
        $stavba = json_decode((string)file_get_contents($mapa . 'izracuni' . DS . 'stavba.json'));

        [$html, $opozorila] = $this->izris([
            'projectId' => 'TestniProjekt',
            'splosniPodatki' => $splosniPodatki,
            'stavba' => $stavba,
            'refStavba' => null,
        ]);

        $this->assertSame([], $opozorila);
        $this->assertStringContainsString('Razred <b>', $html);
        $this->assertStringNotContainsString('ne izračunajo', $html);
    }
}
