<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\PrezracevalniSistemi;

use App\Calc\GF\TSS\PrezracevalniSistemi\CentralniPrezracevalniSistem;
use PHPUnit\Framework\TestCase;

final class CentralniPrezracevalniSistemTest extends TestCase
{
    public function testToplotneIzgube(): void
    {
        $cona = new \stdClass();
        $cona->id = 'Cona1';

        $config = <<<EOT
        {
            "id": "Prezracevanje",
            "idCone": "Cona1",
            "vrsta": "centralni",
            "razredH1H2": true,
            "mocSenzorjev": 1,
            "odvod": {
                "filter": "hepa"
            },
            "dovod": {
                "filter": "hepa"
            },
            "volumenProjekt": 200
        }
        EOT;

        $sistem = new CentralniPrezracevalniSistem($config);

        $sistem->analiza([], $cona, null);

        $izgubeRazvoda = $sistem->potrebnaEnergija;
        $roundedResult = array_map(fn($el) => round($el, 2), $izgubeRazvoda);
        $expected = [160.74, 145.18, 160.74, 155.55, 160.74, 155.55, 160.74, 160.74, 155.55, 160.74, 155.55, 160.74];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * TSG-1-004:2022, točka 8.3.2.1 (2): število ur delovanja t_V,m se privzame iz projektne dokumentacije.
     */
    public function testUreDelovanja(): void
    {
        $cona = new \stdClass();
        $cona->id = 'Cona1';

        $osnova = [
            'id' => 'Prezracevanje', 'idCone' => 'Cona1', 'vrsta' => 'centralni', 'volumenProjekt' => 699,
            'dovod' => ['mocVentilatorja' => 0.15], 'odvod' => ['mocVentilatorja' => 0.12],
            'krmiljenje' => 'casovnik',
        ];

        // privzeto: 24 h, 7 dni
        $sistem = new CentralniPrezracevalniSistem(json_decode((string)json_encode($osnova)));
        $sistem->analiza([], $cona, null);
        $this->assertEqualsWithDelta(0.27 * 0.95 * 8760, $sistem->skupnaPotrebnaEnergija, 1e-6);
        $this->assertEqualsWithDelta(744, $sistem->steviloUrDelovanja(0), 1e-9);

        // 12 h/dan, 5 dni/teden
        $config = $osnova + ['urNaDan' => 12, 'dniNaTeden' => 5];
        $sistem = new CentralniPrezracevalniSistem(json_decode((string)json_encode($config)));
        $sistem->analiza([], $cona, null);
        $this->assertEqualsWithDelta(31 * 12 * 5 / 7, $sistem->steviloUrDelovanja(0), 1e-9);
        $this->assertEqualsWithDelta(0.27 * 0.95 * 365 * 12 * 5 / 7, $sistem->skupnaPotrebnaEnergija, 1e-6);
        $this->assertEqualsWithDelta(31 * 12 * 5 / 7, $sistem->export()->urDelovanja[0], 1e-9);

        // neposreden vnos po mesecih ima prednost
        $config = $osnova + ['urNaDan' => 12, 'urMesecno' => array_fill(0, 12, 100)];
        $sistem = new CentralniPrezracevalniSistem(json_decode((string)json_encode($config)));
        $sistem->analiza([], $cona, null);
        $this->assertEqualsWithDelta(0.27 * 0.95 * 1200, $sistem->skupnaPotrebnaEnergija, 1e-6);
    }

    public function testUreMesecnoNapacnaDolzina(): void
    {
        $this->expectException(\Exception::class);
        new CentralniPrezracevalniSistem(json_decode(
            '{"id": "P", "idCone": "Cona1", "vrsta": "centralni", "volumenProjekt": 100, "urMesecno": [1, 2]}'
        ));
    }
}
