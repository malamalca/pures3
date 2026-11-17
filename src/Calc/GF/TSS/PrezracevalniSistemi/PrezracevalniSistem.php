<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\PrezracevalniSistemi;

use App\Calc\GF\TSS\TSSSistem;
use App\Lib\Calc;

abstract class PrezracevalniSistem extends TSSSistem
{
    public ?string $id;
    public string $idCone;
    public string $tss = 'prezracevanje';
    public string $vrsta;

    public int $stevilo;

    /**
     * Število ur delovanja sistema t_V,m (TSG-1-004:2022, točka 8.3.2.1 (2)): privzame se iz projektne
     * dokumentacije; za stanovanjske stavbe se predpostavi delovanje vse ure v mesecu.
     */
    public ?float $urNaDan = null;
    public ?float $dniNaTeden = null;
    public ?array $urMesecno = null;

    public float $skupnaPotrebnaEnergija = 0;
    public array $potrebnaEnergija = [];
    public array $potrebnaElektricnaEnergija = [];
    public array $energijaPoEnergentih = [];

    /**
     * Class Constructor
     *
     * @param string|\stdClass $config Configuration
     * @param bool $referencnaStavba Določa ali gre za referenčno stavbo ali ne
     * @return void
     */
    public function __construct($config = null, bool $referencnaStavba = false)
    {
        $this->referencnaStavba = $referencnaStavba;
        if ($config) {
            $this->parseConfig($config);
        }
    }

    /**
     * Loads configuration from json|stdClass
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    public function parseConfig($config)
    {
        if (is_string($config)) {
            $config = json_decode($config);
        }

        $this->id = $config->id;
        $this->idCone = $config->idCone;
        $this->vrsta = $config->vrsta;
        $this->stevilo = $config->stevilo ?? 1;

        $this->urNaDan = isset($config->urNaDan) ? (float)$config->urNaDan : null;
        $this->dniNaTeden = isset($config->dniNaTeden) ? (float)$config->dniNaTeden : null;
        if (isset($config->urMesecno)) {
            if (
                !is_array($config->urMesecno) || count($config->urMesecno) != 12 ||
                count(array_filter($config->urMesecno, 'is_numeric')) != 12
            ) {
                throw new \Exception(sprintf(
                    'Prezračevalni sistem "%s": "urMesecno" mora vsebovati 12 številskih vrednosti.',
                    $this->id
                ));
            }
            $this->urMesecno = array_map('floatval', array_values($config->urMesecno));
        }
    }

    /**
     * Število ur delovanja sistema mehanskega prezračevanja v mesecu t_V,m [h].
     *
     * Prednost ima "urMesecno", sicer se izračuna iz "urNaDan" (privzeto 24) in "dniNaTeden" (privzeto 7).
     *
     * @param int $mesec Številka meseca (0-11)
     * @return float
     */
    public function steviloUrDelovanja(int $mesec): float
    {
        if (!is_null($this->urMesecno)) {
            return $this->urMesecno[$mesec];
        }

        return Calc::steviloDni($mesec) * ($this->urNaDan ?? 24) * ($this->dniNaTeden ?? 7) / 7;
    }

    /**
     * Analiza podsistema
     *
     * @param array $potrebnaEnergija Potrebna energija predhodnih TSS
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    abstract public function analiza($potrebnaEnergija, $cona, $okolje, $params = []);

    /**
     * Izvoz kalkulacije
     *
     * @return \stdClass
     */
    public function export()
    {
        $ret = new \stdClass();
        $ret->id = $this->id;
        $ret->idCone = $this->idCone;
        $ret->tss = $this->tss;

        $ret->urDelovanja = array_map(fn($mesec) => $this->steviloUrDelovanja($mesec), array_keys(Calc::MESECI));

        $ret->porociloPodatki = $this->porociloPodatki;
        $ret->porociloNizi = $this->porociloNizi;

        return $ret;
    }
}
