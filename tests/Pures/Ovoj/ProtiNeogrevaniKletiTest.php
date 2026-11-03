<?php
declare(strict_types=1);

namespace App\Test\Pures\Ovoj;

use App\Calc\GF\Cone\ElementiOvoja\NetransparentenElementOvoja;
use App\Lib\CalcKonstrukcije;
use PHPUnit\Framework\TestCase;

final class ProtiNeogrevaniKletiTest extends TestCase
{
    public function testValidacijaTSG(): void
    {
        $okolje = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'okolje.json'));

        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $konstrukcije = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'konstrukcije' . DS . 'netransparentne.json'));

        $konstrukcija = $konstrukcije[1];
        $konstrukcija->vrsta = 13;
        $konstrukcija->Rsi = 0.0;
        $konstrukcija->Rse = 0.1;
        $konstrukcija = CalcKonstrukcije::konstrukcija($konstrukcija, $okolje); // to je zaradi drugačnih Rsi/Rse

        $elementOvoja = json_decode(<<<PRN
        {
            "idKonstrukcije": "Tp1",
            "povrsina": 200,
            "obseg": 40,
            "debelinaStene": 0.4,
            "globina": 2,
            "lambdaTla": 2,
            "U_tla": 0.2,
            "U_zid": 0.3,
            "U_zid_nadTerenom": 0.1,
            "visinaNadTerenom": 1,
            "prostorninaKleti": 400,
            "izmenjavaZraka": 0.3
        }
        PRN);
        $elementOvoja = new NetransparentenElementOvoja($konstrukcija, $elementOvoja);
        $elementOvoja->analiza($cona, $okolje);

        $this->assertEquals(0.13521, round($elementOvoja->U, 5));
        $this->assertEquals(30.89981, round($elementOvoja->Lpi, 5));
        $this->assertEquals(7.80707, round($elementOvoja->Lpe, 5));
    }

    /**
     * Več elementov nad isto kletjo: z podano skupno površino se obseg in prostornina kleti razdelijo sorazmerno,
     * zato je vsota enaka računu za en sam element (ISO 13370, 7.4).
     */
    public function testVecElementovNadIstoKletjo(): void
    {
        $okolje = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'okolje.json'));
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $konstrukcije = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'konstrukcije' . DS . 'netransparentne.json'));
        $konstrukcija = $konstrukcije[1];
        $konstrukcija->vrsta = 13;
        $konstrukcija->Rsi = 0.0;
        $konstrukcija->Rse = 0.1;
        $konstrukcija = CalcKonstrukcije::konstrukcija($konstrukcija, $okolje);

        $osnova = [
            'idKonstrukcije' => 'Tp1', 'obseg' => 40, 'debelinaStene' => 0.4, 'globina' => 2, 'lambdaTla' => 2,
            'U_tla' => 0.2, 'U_zid' => 0.3, 'U_zid_nadTerenom' => 0.1, 'visinaNadTerenom' => 1,
            'prostorninaKleti' => 400, 'izmenjavaZraka' => 0.3,
        ];

        $sestevek = ['UA' => 0, 'Lpi' => 0, 'Lpe' => 0];
        foreach ([120, 80] as $povrsina) {
            $config = (object)($osnova + ['povrsina' => $povrsina, 'povrsinaTalNadKletjo' => 200]);
            $element = new NetransparentenElementOvoja($konstrukcija, $config);
            $element->analiza($cona, $okolje);

            // enaka U kot pri enem samem elementu
            $this->assertEquals(0.13521, round($element->U, 5));
            $sestevek['UA'] += $element->U * $povrsina;
            $sestevek['Lpi'] += $element->Lpi;
            $sestevek['Lpe'] += $element->Lpe;
        }

        $this->assertEqualsWithDelta(0.13521 * 200, $sestevek['UA'], 0.01);
        $this->assertEquals(30.89981, round($sestevek['Lpi'], 5));
        $this->assertEquals(7.80707, round($sestevek['Lpe'], 5));
    }
}
