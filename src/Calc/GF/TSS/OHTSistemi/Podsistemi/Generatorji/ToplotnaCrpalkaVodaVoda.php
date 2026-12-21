<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izracuni\KorekcijaCOPPrenosnikaTrait;
use App\Calc\GF\TSS\TSSPorociloNiz;
use App\Calc\GF\TSS\TSSPorociloPodatek;
use App\Lib\Calc;

class ToplotnaCrpalkaVodaVoda extends Generator
{
    use KorekcijaCOPPrenosnikaTrait;

    // referenčni preskusni pogoj nazivnega COP (W10/W35): temperatura kondenzacije in vira [°C]
    public const TEMPERATURA_KONDENZACIJE_REF = 35;
    public const TEMPERATURA_VIRA_REF = 10;

    // relativna toplotna moč glede na temperaturo vira in temperaturo ponora (35, 40, 55 °C)
    public const RELATIVNA_MOC = [
        10 => [35 => 1.07, 40 => 1.05, 55 => 0.98],
        15 => [35 => 1.20, 40 => 1.18, 55 => 1.11],
    ];

    public float $nazivniCOP;
    public float $temperaturaVira;

    public float $elektricnaMocNaPrimarnemKrogu;
    public float $elektricnaMocNaSekundarnemKrogu;

    public array $E_tc = [];

    /**
     * Loads configuration from json|stdClass
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    public function parseConfig($config)
    {
        parent::parseConfig($config);

        if (!empty($config->nazivniCOP)) {
            $this->nazivniCOP = $config->nazivniCOP;
        }

        $this->temperaturaVira = $config->temperaturaVira ?? 10;

        if (!($this->temperaturaVira == 10 || $this->temperaturaVira == 15)) {
            throw new \Exception('Temperatura vira mora biti 10 ali 15°C.');
        }

        $this->elektricnaMocNaPrimarnemKrogu = $config->elektricnaMocNaPrimarnemKrogu ?? 0;
        $this->elektricnaMocNaSekundarnemKrogu = $config->elektricnaMocNaSekundarnemKrogu ?? 0;
    }

    /**
     * Izračun potrebne energije generatorja
     *
     * @param array $vneseneIzgube Vnešene izgube predhodnih TSS
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $this->E_tc = [];
        $namen = $params['namen'] ?? 'ogrevanje';

         // prilagoditveni faktor glede na režim
         $faktorRezima = 1;
        if ($namen != 'tsv') {
            $faktorRezima = $sistem->ogrevanje->rezim->faktorDeltaTempTC();
        }

        // korekcija nazivnega COP za temperaturo ponora in vira (EN 15316-4-2, Annex C)
        $temperaturaPonora = $sistem->{$namen}->rezim->temperaturaPonora();
        $dejanskiCOP = $this->nazivniCOP * $this->faktorTemperature($temperaturaPonora) * $faktorRezima;
        $relativnaMoc = self::RELATIVNA_MOC[(int)$this->temperaturaVira][$temperaturaPonora];

        foreach (array_keys(Calc::MESECI) as $mesec) {
            // faktor obremenitve TČ FC = t,ON / th; t,ON = Q / (Pn · relativna moč), th = obratovalne ure ogrevanja
            $FC = 0;
            if ($namen != 'tsv') {
                $th = $sistem->steviloUrDelovanja($mesec, $cona, $okolje);
                $FC = $th > 0 ? $vneseneIzgube[$mesec] / ($this->nazivnaMoc * $relativnaMoc) / $th : 0;
            }

            // korekcija COP glede na končni prenosnik (radiatorji po FC, ploskovna 0,985 / 0,975), pri TSV 1
            $COP_t = $dejanskiCOP * $this->faktorCOPPrenosnika($sistem, $namen, $FC);

            $E_tc[$mesec] = $vneseneIzgube[$mesec] / $COP_t;

            $this->toplotneIzgube[$namen][$mesec] = ($this->toplotneIzgube[$namen][$mesec] ?? 0) + 0;
            $this->E_tc[$namen][$mesec] = ($this->E_tc[$namen][$mesec] ?? 0) + $E_tc[$mesec];
            $this->potrebnaElektricnaEnergija[$namen][$mesec] = 0;
        }
    }

    /**
     * Razmerje Carnotovih COP pri dejanskih in referenčnih temperaturah (konstanten eksergijski izkoristek)
     *
     * COP_opr = COP_nazivni * COP_Carnot,opr / COP_Carnot,ref
     * (EN 15316-4-2:2017, Annex D, enačba D.2; v izdaji 2008 Annex C, enačba C.4; TSG-1-004, točka 10.7 (7)
     * napotuje na točko 6.7.2.2 standarda)
     *
     * @param float $temperaturaPonora Temperatura ponora [°C]
     * @return float
     */
    public function faktorTemperature(float $temperaturaPonora): float
    {
        $kondenzacija = self::TEMPERATURA_KONDENZACIJE_REF;
        $carnotOpr = ($temperaturaPonora + 273.15) / ($temperaturaPonora - $this->temperaturaVira);
        $carnotRef = ($kondenzacija + 273.15) / ($kondenzacija - self::TEMPERATURA_VIRA_REF);

        return $carnotOpr / $carnotRef;
    }

    /**
     * Uporabljena obnovljiva energija iz okolja
     *
     * @param array $vneseneIzgube Vnesene izgube
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function obnovljivaEnergija($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $namen = $params['namen'];

        if (empty($this->toplotneIzgube)) {
            $this->toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params);
        }

        foreach (array_keys(Calc::MESECI) as $mesec) {
            if (empty($namen)) {
                $this->obnovljivaEnergija[$mesec] = $vneseneIzgube[$mesec] - $this->E_tc[$mesec];
            } else {
                $this->obnovljivaEnergija[$namen][$mesec] = $vneseneIzgube[$mesec] - $this->E_tc[$namen][$mesec];
            }
        }
    }

    /**
     * Izračun potrebne električne energije
     *
     * @param array $vneseneIzgube Vnesene izgube
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function potrebnaElektricnaEnergija($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $dejanskaMoc = [];
        $cop = [];
        $namen = $params['namen'] ?? 'ogrevanje';
        $faktorMoci = self::RELATIVNA_MOC[(int)$this->temperaturaVira][$sistem->{$namen}->rezim->temperaturaPonora()];

        $Q_tc_dej = $this->nazivnaMoc * $faktorMoci;

        $this->vneseneIzgube[$namen] = $vneseneIzgube;

        foreach (array_keys(Calc::MESECI) as $mesec) {
            $delovanjeUr = $vneseneIzgube[$mesec] / $Q_tc_dej;

            $this->potrebnaElektricnaEnergija[$namen][$mesec] =
                ($this->potrebnaElektricnaEnergija[$namen][$mesec] ?? 0) +
                ($this->elektricnaMocNaPrimarnemKrogu + $this->elektricnaMocNaSekundarnemKrogu) *
                $delovanjeUr / 1000;
        }
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $E_tc = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00];
        if (isset($this->E_tc['ogrevanje']) || isset($this->E_tc['tsv']) || isset($this->E_tc['hlajenje'])) {
            if (isset($this->E_tc['ogrevanje'])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc['ogrevanje']);
            }
            if (isset($this->E_tc['tsv'])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc['tsv']);
            }
            if (isset($this->E_tc['hlajenje'])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc['hlajenje']);
            }
        } else {
            $E_tc = $this->E_tc;
        }

        $this->porociloNizi[] = new TSSPorociloNiz(
            'ETC',
            'E<sub>TČ</sub>',
            'Energija za delovanje TČ',
            $E_tc,
            1
        );

        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'θ<sub>so</sub>',
            'Temperatura vira',
            $this->temperaturaVira,
            '°C'
        );
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'P<sub>prim,aux</sub>',
            'El. moč na primarnem krogu',
            $this->elektricnaMocNaPrimarnemKrogu,
            'W'
        );
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'P<sub>sek,aux</sub>',
            'El. moč na sekundarnem krogu',
            $this->elektricnaMocNaSekundarnemKrogu,
            'W'
        );

        $sistem = parent::export();
        $sistem->nazivnaMoc = $this->nazivnaMoc;
        $sistem->temperaturaVira = $this->temperaturaVira;
        $sistem->elektricnaMocNaPrimarnemKrogu = $this->elektricnaMocNaPrimarnemKrogu;
        $sistem->elektricnaMocNaSekundarnemKrogu = $this->elektricnaMocNaSekundarnemKrogu;

        return $sistem;
    }
}
