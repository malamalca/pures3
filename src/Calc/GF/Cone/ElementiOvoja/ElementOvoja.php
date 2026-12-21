<?php
declare(strict_types=1);

namespace App\Calc\GF\Cone\ElementiOvoja;

use App\Lib\Calc;
use App\Lib\EvalMath;

abstract class ElementOvoja
{
    public ?string $id = null;
    public string $idKonstrukcije = '';
    public ?\stdClass $konstrukcija;

    protected array $options = [];

    public string $opis = '';
    public int $stevilo = 1;

    public string $orientacija = '';
    public int $naklon = 0;
    public float $povrsina = 0;

    // temperaturni korekcijski faktor
    public float $b = 1;
    public float $U = 0;

    // toplotni tok
    public float $H_ogrevanje = 0;
    public float $H_hlajenje = 0;

    public array $faktorSencenja = [];
    public array $soncnoObsevanje = [];

    public array $transIzgubeOgrevanje = [];
    public array $transIzgubeHlajenje = [];

    public array $solarniDobitkiOgrevanje = [];
    public array $solarniDobitkiHlajenje = [];

    /**
     * Class Constructor
     *
     * @param \stdClass|null $konstrukcija Podatki konstrukcije
     * @param \stdClass|string $config Configuration
     * @param array $options Možnosti izračuna
     * @return void
     */
    public function __construct($konstrukcija, $config = null, $options = [])
    {
        $this->options = $options;

        if (empty($konstrukcija)) {
            if (isset($config->konstrukcija)) {
                $this->konstrukcija = $config->konstrukcija;
                $this->idKonstrukcije = $this->konstrukcija->id;
            } else {
                $this->konstrukcija = new \stdClass();
            }
        } else {
            $this->konstrukcija = $konstrukcija;
            $this->idKonstrukcije = $this->konstrukcija->id;
        }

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
    protected function parseConfig($config)
    {
        if (is_string($config)) {
            $config = json_decode($config);
        }

        $EvalMath = new EvalMath();

        if (isset($config->id)) {
            $this->id = $config->id;
        }

        $this->opis = $config->opis ?? '';

        $this->stevilo = $config->stevilo ?? 1;
        if ($this->stevilo < 1) {
            throw new \DomainException("Število elementov $this->id mora biti pozitivno.");
        }

        $this->orientacija = $config->orientacija ?? '';
        $this->naklon = $config->naklon ?? 0;

        if (isset($config->A) && isset($config->B)) {
            foreach (['A', 'B'] as $mera) {
                if (is_string($config->$mera)) {
                    $config->$mera = (float)$EvalMath->e($config->$mera);
                }
                if (!is_finite($config->$mera) || $config->$mera <= 0) {
                    throw new \DomainException("Mera $mera elementa $this->id mora biti pozitivna.");
                }
                $EvalMath->setVar($mera, $config->$mera);
            }
            $this->povrsina = $config->A * $config->B;
        } else {
            $povrsina = $config->povrsina ?? 0;
            if (gettype($povrsina) == 'string') {
                $povrsina = (float)$EvalMath->e($povrsina);
            }
            $this->povrsina = $povrsina;
        }

        $this->U = $this->konstrukcija->U ?? 0;
        $this->faktorSencenja = $config->faktorSencenja ?? array_map(fn($m) => 1, Calc::MESECI);
    }

    /**
     * Analiza elementa
     *
     * @param \App\Calc\GF\Cone\Cona $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @return void
     */
    abstract public function analiza($cona, $okolje);

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $elementOvoja = new \stdClass();
        if (isset($this->id)) {
            $elementOvoja->id = $this->id;
        }
        // celotne konstrukcije (materiali ipd.) ne shranjujemo — hranijo se v konstrukcije/*.json.
        // ob prikazu se konstrukcija poišče po idKonstrukcije v mapah ($ntKonsMap, $tKonsMap).
        $elementOvoja->idKonstrukcije = $this->idKonstrukcije;
        $elementOvoja->opis = $this->opis;

        $elementOvoja->stevilo = $this->stevilo;

        $elementOvoja->orientacija = $this->orientacija;
        $elementOvoja->naklon = $this->naklon;
        $elementOvoja->povrsina = $this->povrsina;

        $elementOvoja->b = $this->b;
        $elementOvoja->U = $this->U;

        $elementOvoja->H_ogrevanje = $this->H_ogrevanje;
        $elementOvoja->H_hlajenje = $this->H_hlajenje;

        $elementOvoja->faktorSencenja = $this->faktorSencenja;
        $elementOvoja->soncnoObsevanje = $this->soncnoObsevanje;

        $elementOvoja->transIzgubeOgrevanje = $this->transIzgubeOgrevanje;
        $elementOvoja->transIzgubeHlajenje = $this->transIzgubeHlajenje;

        $elementOvoja->solarniDobitkiOgrevanje = $this->solarniDobitkiOgrevanje;
        $elementOvoja->solarniDobitkiHlajenje = $this->solarniDobitkiHlajenje;

        return $elementOvoja;
    }
}
