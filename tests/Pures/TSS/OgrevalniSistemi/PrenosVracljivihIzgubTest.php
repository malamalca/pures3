<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\OHTSistemi;

use App\Calc\GF\TSS\OHTSistemi\PrenosVracljivihIzgub;
use App\Calc\GF\TSS\OHTSistemi\ToplovodniOHTSistem;
use PHPUnit\Framework\TestCase;

/**
 * Vračljive izgube razvoda TSV v ovoju zmanjšajo toploto za ogrevanje tudi, kadar sta TSV in ogrevanje
 * ločena sistema iste cone (npr. TČ za ogrevanje in sanitarna TČ). Pred popravkom (21. 12. 2026) so se izgube
 * prenesle le znotraj istega sistema; pri ločenih sistemih se je ogrevanje izračunalo brez njih
 * (projekt 2026-87 B2: −11,7 % dovedene energije v Excel orodju PURES 3).
 */
final class PrenosVracljivihIzgubTest extends TestCase
{
    private const TSV = <<<EOT
        "tsv": {
            "steviloIteracij": 1,
            "rezim": "55/45",
            "generatorji": ["ElGrelec"],
            "razvodi": ["TSV"],
            "hranilniki": ["TSVH"]
        }
    EOT;

    private const OGREVANJE = <<<EOT
        "ogrevanje": {
            "rezim": "40/30",
            "generatorji": ["TC"],
            "razvodi": ["Ogrevanje"],
            "prenosniki": ["Talno"]
        }
    EOT;

    private const GEN_TSV = '{"id": "ElGrelec", "vrsta": "elektricniGrelnik", "nazivnaMoc": 6}';
    private const GEN_TC = '{"id": "TC", "vrsta": "TC_zrakvoda", "podnebje": "celinsko", "nazivnaMoc": 6, ' .
        '"nazivniCOP": 3, "elektricnaMocNaPrimarnemKrogu": 6, "elektricnaMocNaSekundarnemKrogu": 3}';
    private const RAZVOD_TSV = '{"vrsta": "toplavoda", "id": "TSV", "crpalka": {}, "ceviHorizontaliVodi": {}, ' .
        '"ceviDvizniVodi": {}, "ceviPrikljucniVodi": {}}';
    private const RAZVOD_OGR = '{"vrsta": "dvocevni", "id": "Ogrevanje", "idPrenosnika": "Talno", "crpalka": {}, ' .
        '"ceviHorizontaliVodi": {"delezVOgrevaniConi": 0.8}, "ceviDvizniVodi": {"delezVOgrevaniConi": 0.8}, ' .
        '"ceviPrikljucniVodi": {}}';
    private const PRENOSNIK = '{"id": "Talno", "vrsta": "ploskovnaOgrevala", "sistem": "talno_mokri", ' .
        '"izolacija": "100%", "hidravlicnoUravnotezenje": "staticnoDviznihVodov", ' .
        '"regulacijaTemperature": "referencniProstor", "mocRegulatorja": 1, "steviloRegulatorjev": 1}';
    private const HRANILNIK = '{"id": "TSVH", "vrsta": "neposrednoOgrevan", "volumen": 250, ' .
        '"istiProstorKotGrelnik": true, "znotrajOvoja": true}';

    private function sistemSamoTSV(): string
    {
        return '{"id": "TSV", "idCone": "Cona1", "vrsta": "toplovodni", "energent": "elektrika", ' . self::TSV .
            ', "generatorji": [' . self::GEN_TSV . '], "razvodi": [' . self::RAZVOD_TSV . '], ' .
            '"hranilniki": [' . self::HRANILNIK . ']}';
    }

    private function sistemSamoOgrevanje(): string
    {
        return '{"id": "OHT", "idCone": "Cona1", "vrsta": "toplovodni", "energent": "elektrika", ' .
            self::OGREVANJE . ', "generatorji": [' . self::GEN_TC . '], "razvodi": [' . self::RAZVOD_OGR . '], ' .
            '"prenosniki": [' . self::PRENOSNIK . ']}';
    }

    private function sistemZdruzen(): string
    {
        return '{"id": "OHT", "idCone": "Cona1", "vrsta": "toplovodni", "energent": "elektrika", ' .
            self::OGREVANJE . ', ' . self::TSV . ', "generatorji": [' . self::GEN_TC . ', ' . self::GEN_TSV . '], ' .
            '"razvodi": [' . self::RAZVOD_OGR . ', ' . self::RAZVOD_TSV . '], "prenosniki": [' . self::PRENOSNIK .
            '], "hranilniki": [' . self::HRANILNIK . ']}';
    }

    private function conaInOkolje(): array
    {
        $coneIn = json_decode(file_get_contents(
            PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'
        ));
        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        return [$coneIn[0], $okolje];
    }

    public function testVrstniRedNajprejSamoTSV(): void
    {
        $sistemi = [
            (object)['id' => 'A', 'ogrevanje' => new \stdClass()],
            (object)['id' => 'B', 'tsv' => new \stdClass()],
            (object)['id' => 'C', 'ogrevanje' => new \stdClass(), 'tsv' => new \stdClass()],
            (object)['id' => 'D', 'tsv' => new \stdClass()],
        ];
        $ids = array_map(fn($s) => $s->id, PrenosVracljivihIzgub::vrstniRed($sistemi));
        $this->assertSame(['B', 'D', 'A', 'C'], $ids);
    }

    public function testIzgubePorabiPrviSistemZOgrevanjemVIstiConi(): void
    {
        $prenos = new PrenosVracljivihIzgub();
        $prenos->poSistemu('Cona1', false, [10, 20]);
        $this->assertSame([], $prenos->zaSistem('Cona2'));
        $this->assertSame([10, 20], $prenos->zaSistem('Cona1'));

        $prenos->poSistemu('Cona1', true, [10, 20]);
        $this->assertSame([], $prenos->zaSistem('Cona1'));
    }

    /**
     * Ločena sistema (samo TSV + samo ogrevanje) dasta za ogrevanje enako toploto kot en združen sistem.
     */
    public function testLocenaSistemaEnakoKotZdruzen(): void
    {
        [$cona, $okolje] = $this->conaInOkolje();

        $zdruzen = new ToplovodniOHTSistem($this->sistemZdruzen());
        $zdruzen->analiza($cona, $okolje);

        // brez prenosa (stanje pred popravkom)
        $brezPrenosa = new ToplovodniOHTSistem($this->sistemSamoOgrevanje());
        $brezPrenosa->analiza($cona, $okolje);

        // s prenosom, sistem samo za TSV je v vhodu za sistemom ogrevanja
        $vhod = [json_decode($this->sistemSamoOgrevanje()), json_decode($this->sistemSamoTSV())];
        $prenos = new PrenosVracljivihIzgub();
        $ogrevanje = null;
        foreach (PrenosVracljivihIzgub::vrstniRed($vhod) as $cfg) {
            $sistem = new ToplovodniOHTSistem($cfg);
            $sistem->prejeteVracljiveIzgubeVOgrevanje = $prenos->zaSistem($cfg->idCone);
            $sistem->analiza($cona, $okolje);
            $prenos->poSistemu($cfg->idCone, !empty($cfg->ogrevanje), $sistem->vracljiveIzgubeVOgrevanje);
            if (!empty($cfg->ogrevanje)) {
                $ogrevanje = $sistem;
            }
        }

        $qZdruzen = array_sum($zdruzen->ogrevanje->potrebnaEnergija);
        $qLoceno = array_sum($ogrevanje->ogrevanje->potrebnaEnergija);
        $qBrez = array_sum($brezPrenosa->ogrevanje->potrebnaEnergija);

        $this->assertEqualsWithDelta($qZdruzen, $qLoceno, 1e-6);
        $this->assertLessThan($qBrez, $qLoceno);
        $this->assertSame([], $prenos->zaSistem('Cona1'), 'izgube so porabljene');
    }

    /**
     * Ponovna analiza istega objekta ne prišteje lastnih vračljivih izgub TSV prejšnjega izračuna
     * (pred popravkom so se izgube ob drugem klicu podvojile: 5933,65 → 11.847,97 kWh). Po vsaki analizi
     * so izgube enake prejetim in lastnim izgubam TSV tega izračuna.
     */
    public function testPonovnaAnaliza(): void
    {
        [$cona, $okolje] = $this->conaInOkolje();

        $samoTSV = new ToplovodniOHTSistem($this->sistemSamoTSV());
        $samoTSV->analiza($cona, $okolje);
        $prejete = $samoTSV->vracljiveIzgubeVOgrevanje;
        $this->assertGreaterThan(0, array_sum($prejete));

        foreach ([[], $prejete] as $prejeteIzgube) {
            $sistem = new ToplovodniOHTSistem($this->sistemZdruzen());
            $sistem->prejeteVracljiveIzgubeVOgrevanje = $prejeteIzgube;

            $sistem->analiza($cona, $okolje);
            $prva = $sistem->vracljiveIzgubeVOgrevanje;
            $prvoOgrevanje = $sistem->ogrevanje->potrebnaEnergija;
            $prviEnergenti = $sistem->energijaPoEnergentih;
            $this->assertEqualsWithDelta(
                $prviEnergenti['elektrika'],
                array_sum($sistem->energijaZaFotovoltaiko),
                1e-9
            );

            $sistem->analiza($cona, $okolje);
            $izgube = $sistem->vracljiveIzgubeVOgrevanje;
            $ogrevanje = $sistem->ogrevanje->potrebnaEnergija;
            $this->assertEqualsWithDelta(
                array_sum_values($prejeteIzgube, $sistem->tsv->vracljiveIzgubeVOgrevanje),
                $izgube,
                1e-9
            );
            $this->assertEqualsWithDelta($prva, $izgube, 1e-9);
            $this->assertEqualsWithDelta($prvoOgrevanje, $ogrevanje, 1e-9);
            $this->assertEqualsWithDelta($prviEnergenti, $sistem->energijaPoEnergentih, 1e-9);

            $sistem->analiza($cona, $okolje);
            $this->assertEqualsWithDelta($izgube, $sistem->vracljiveIzgubeVOgrevanje, 1e-9);
            $this->assertEqualsWithDelta($ogrevanje, $sistem->ogrevanje->potrebnaEnergija, 1e-9);
            $this->assertSame($prejeteIzgube, $sistem->prejeteVracljiveIzgubeVOgrevanje);
        }
    }
}
