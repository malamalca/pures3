<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izracuni\KorekcijaCOPPrenosnikaTrait;
use App\Calc\GF\TSS\TSSPorociloNiz;
use App\Calc\GF\TSS\TSSPorociloPodatek;
use App\Lib\Calc;

/**
 * Toplotna črpalka zemlja (slanica)/voda
 *
 * Temperatura vira se pri površinskem kolektorju spreminja po mesecih (θso = 1,5 + 0,15 θe), pri globinskem
 * sistemu in podtalnici je konstantna 10 °C. COP se po mesecih popravlja s Carnotovim razmerjem glede na
 * temperaturo ponora in vira (EN 15316-4-2, Annex C), relativna toplotna moč pa je iz tabele po temperaturi
 * vira (zaokroženi na celo število) in temperaturi ponora.
 */
class ToplotnaCrpalkaZemljaVoda extends Generator
{
    use KorekcijaCOPPrenosnikaTrait;

    // referenčni preskusni pogoj nazivnega COP (B0/W35): temperatura kondenzacije in vira [°C]
    public const TEMPERATURA_KONDENZACIJE_REF = 35;
    public const TEMPERATURA_VIRA_REF = 0;

    public const SISTEMI_VIRA = ['povrsinskiKolektor', 'globinskiSistem', 'podtalnica'];

    // temperatura vira pri konstantnih sistemih [°C]
    public const TEMPERATURA_VIRA_KONSTANTNA = 10;

    // razpon temperature vira v tabeli relativne moči [°C]
    public const TEMPERATURA_VIRA_MIN = -10;
    public const TEMPERATURA_VIRA_MAX = 10;

    // relativna toplotna moč po temperaturi ponora (35, 40, 55 °C) in temperaturi vira od -10 do 10 °C
    public const RELATIVNA_MOC = [
        35 => [0.76, 0.78, 0.81, 0.83, 0.86, 0.88, 0.90, 0.93, 0.95, 0.98, 1.00,
            1.02, 1.05, 1.07, 1.10, 1.12, 1.14, 1.17, 1.19, 1.22, 1.24],
        40 => [0.75, 0.77, 0.80, 0.82, 0.85, 0.87, 0.89, 0.92, 0.94, 0.97, 0.99,
            1.01, 1.04, 1.06, 1.09, 1.11, 1.13, 1.16, 1.18, 1.21, 1.23],
        55 => [0.71, 0.74, 0.76, 0.79, 0.81, 0.84, 0.86, 0.89, 0.91, 0.94, 0.97,
            0.99, 1.01, 1.04, 1.06, 1.08, 1.10, 1.12, 1.15, 1.17, 1.19],
    ];

    public float $nazivniCOP;
    public string $sistemVira = 'povrsinskiKolektor';

    public float $elektricnaMocNaPrimarnemKrogu;
    public float $elektricnaMocNaSekundarnemKrogu;

    public array $E_tc = [];
    public array $temperaturaVira = [];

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

        $this->sistemVira = $config->sistemVira ?? 'povrsinskiKolektor';
        if (!in_array($this->sistemVira, self::SISTEMI_VIRA, true)) {
            throw new \Exception(
                sprintf('Sistem vira mora biti eden od: %s.', implode(', ', self::SISTEMI_VIRA))
            );
        }

        $this->elektricnaMocNaPrimarnemKrogu = $config->elektricnaMocNaPrimarnemKrogu ?? 0;
        $this->elektricnaMocNaSekundarnemKrogu = $config->elektricnaMocNaSekundarnemKrogu ?? 0;
    }

    /**
     * Temperatura vira v mesecu
     *
     * @param float $zunanjaT Povprečna zunanja temperatura v mesecu [°C]
     * @return float
     */
    public function temperaturaViraVMesecu(float $zunanjaT): float
    {
        if ($this->sistemVira == 'povrsinskiKolektor') {
            return 1.5 + 0.15 * $zunanjaT;
        }

        return self::TEMPERATURA_VIRA_KONSTANTNA;
    }

    /**
     * Razmerje Carnotovih COP pri dejanskih in referenčnih temperaturah (konstanten eksergijski izkoristek)
     *
     * COP_opr = COP_nazivni * COP_Carnot,opr / COP_Carnot,ref
     * (EN 15316-4-2:2017, Annex D, enačba D.2; v izdaji 2008 Annex C, enačba C.4; TSG-1-004, točka 10.7 (7)
     * napotuje na točko 6.7.2.2 standarda)
     *
     * @param float $temperaturaPonora Temperatura ponora [°C]
     * @param float $temperaturaVira Temperatura vira [°C]
     * @return float
     */
    public function faktorTemperature(float $temperaturaPonora, float $temperaturaVira): float
    {
        if ($temperaturaPonora <= $temperaturaVira) {
            throw new \Exception('Temperatura ponora mora biti višja od temperature vira.');
        }

        $kondenzacija = self::TEMPERATURA_KONDENZACIJE_REF;
        $carnotOpr = ($temperaturaPonora + 273.15) / ($temperaturaPonora - $temperaturaVira);
        $carnotRef = ($kondenzacija + 273.15) / ($kondenzacija - self::TEMPERATURA_VIRA_REF);

        return $carnotOpr / $carnotRef;
    }

    /**
     * Relativna toplotna moč glede na temperaturo vira in ponora
     *
     * Temperatura vira se zaokroži na celo število; zunaj razpona tabele (-10 do 10 °C) velja skrajna vrednost.
     *
     * @param float $temperaturaVira Temperatura vira [°C]
     * @param int $temperaturaPonora Temperatura ponora (35, 40 ali 55 °C)
     * @return float
     */
    public function relativnaMoc(float $temperaturaVira, int $temperaturaPonora): float
    {
        $t = (int)round($temperaturaVira);
        $t = max(self::TEMPERATURA_VIRA_MIN, min(self::TEMPERATURA_VIRA_MAX, $t));

        return self::RELATIVNA_MOC[$temperaturaPonora][$t - self::TEMPERATURA_VIRA_MIN];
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

        $temperaturaPonora = $sistem->{$namen}->rezim->temperaturaPonora();

        foreach (array_keys(Calc::MESECI) as $mesec) {
            $temperaturaVira = $this->temperaturaViraVMesecu($okolje->zunanjaT[$mesec]);
            $this->temperaturaVira[$mesec] = $temperaturaVira;

            // faktor obremenitve TČ FC = t,ON / th; t,ON = Q / (Pn · relativna moč), th = obratovalne ure ogrevanja
            $FC = 0;
            if ($namen != 'tsv') {
                $th = $sistem->steviloUrDelovanja($mesec, $cona, $okolje);
                $relativnaMoc = $this->relativnaMoc($temperaturaVira, $temperaturaPonora);
                $FC = $th > 0 ? $vneseneIzgube[$mesec] / ($this->nazivnaMoc * $relativnaMoc) / $th : 0;
            }

            // korekcija nazivnega COP za temperaturo ponora in vira v mesecu ter končni prenosnik
            // (radiatorji po FC, ploskovna 0,985 / 0,975, pri TSV 1)
            $COP_t = $this->nazivniCOP * $this->faktorTemperature($temperaturaPonora, $temperaturaVira) *
                $faktorRezima * $this->faktorCOPPrenosnika($sistem, $namen, $FC);

            $E_tc = $vneseneIzgube[$mesec] / $COP_t;

            $this->toplotneIzgube[$namen][$mesec] = ($this->toplotneIzgube[$namen][$mesec] ?? 0) + 0;
            $this->E_tc[$namen][$mesec] = ($this->E_tc[$namen][$mesec] ?? 0) + $E_tc;
            $this->potrebnaElektricnaEnergija[$namen][$mesec] = 0;
        }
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
            $this->obnovljivaEnergija[$namen][$mesec] = $vneseneIzgube[$mesec] - $this->E_tc[$namen][$mesec];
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
        $namen = $params['namen'] ?? 'ogrevanje';
        $temperaturaPonora = $sistem->{$namen}->rezim->temperaturaPonora();

        $this->vneseneIzgube[$namen] = $vneseneIzgube;

        foreach (array_keys(Calc::MESECI) as $mesec) {
            $temperaturaVira = $this->temperaturaViraVMesecu($okolje->zunanjaT[$mesec]);
            $Q_tc_dej = $this->nazivnaMoc * $this->relativnaMoc($temperaturaVira, $temperaturaPonora);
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
        foreach (['ogrevanje', 'tsv', 'hlajenje'] as $namen) {
            if (isset($this->E_tc[$namen])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc[$namen]);
            }
        }

        $this->porociloNizi[] = new TSSPorociloNiz(
            'ETC',
            'E<sub>TČ</sub>',
            'Energija za delovanje TČ',
            $E_tc,
            1
        );
        $this->porociloNizi[] = new TSSPorociloNiz(
            'thetaSo',
            'θ<sub>so</sub>',
            'Temperatura vira',
            $this->temperaturaVira,
            1,
            false
        );

        $this->porociloPodatki[] = new TSSPorociloPodatek('', 'Sistem vira', $this->sistemVira, '');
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
        $sistem->sistemVira = $this->sistemVira;
        $sistem->elektricnaMocNaPrimarnemKrogu = $this->elektricnaMocNaPrimarnemKrogu;
        $sistem->elektricnaMocNaSekundarnemKrogu = $this->elektricnaMocNaSekundarnemKrogu;

        return $sistem;
    }
}
