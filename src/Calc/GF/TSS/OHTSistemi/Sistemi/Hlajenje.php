<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Sistemi;

use App\Calc\GF\Cone\Cona;
use App\Calc\GF\TSS\OHTSistemi\OHTSistem;
use App\Calc\GF\TSS\TSSInterface;
use App\Calc\GF\TSS\TSSVrstaEnergenta;

class Hlajenje extends TSSInterface
{
    // Excel ima 4 iteracije
    private const STEVILO_ITERACIJ = 1;

    /**
     * @var array $razvodi Seznam razvodov iz OHT, ki sodelujejo pri hlajenju
     */
    public array $razvodi = [];
    public array $prenosniki = [];
    public array $hranilniki = [];
    public array $generatorji = [];

    public array $energijaPoEnergentih = [];
    public array $potrebnaEnergija = [];
    public array $vrnjeneIzgubeVOgrevanje = [];

    /**
     * Class Constructor
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    public function __construct($config = null)
    {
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

        $this->id = $config->id ?? null;

        $this->razvodi = $config->razvodi ?? [];
        $this->prenosniki = $config->prenosniki ?? [];
        $this->hranilniki = $config->hranilniki ?? [];
        $this->generatorji = $config->generatorji ?? [];
    }

    /**
     * Analiza sistema
     *
     * @param array $toplotneIzgube Potrebna energija predhodnih TSS
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function analiza($toplotneIzgube, OHTSistem $sistem, $cona, $okolje, $params = [])
    {
        $this->energijaPoEnergentih = [];
        $vracljiveIzgube = $this->vrnjeneIzgubeVOgrevanje;

        // iteracija za vračljive izgube
        for ($i = 0; $i < self::STEVILO_ITERACIJ; $i++) {
            // PURES 3, AC1, vrstice 125–136. Vračljivo toploto prištejemo notranjim virom
            // samo na kopiji cone za izračun TSS. Osnovni Q_C,nd stavbe ostane nespremenjen.
            $spremembaCone = new Cona(null, $cona);
            $spremembaCone->notranjiViriHlajenje =
                array_sum_values($spremembaCone->notranjiViriHlajenje, $vracljiveIzgube);
            $spremembaCone->izracunFaktorjaIzkoristka();
            $spremembaCone->izracunEnergijeOgrevanjeHlajanje();
            $cona = $spremembaCone->export();

            $vracljiveIzgube = $this->vrnjeneIzgubeVOgrevanje;

            // Excel, list C: generator pokriva QC,nd + QDHU,nd * I101 (I101 = 0 pri ploskovnem hlajenju),
            // izgube končnih prenosnikov pa se vedno računajo od QC,nd + QDHU,nd (I124)
            $razvlazevanje = $cona->energijaRazvlazevanje ?? [];
            if ($sistem->upostevaRazvlazevanjeHlajenja()) {
                $this->potrebnaEnergija = array_sum_values($cona->energijaHlajenje, $razvlazevanje);
            } else {
                $this->potrebnaEnergija = $cona->energijaHlajenje;
            }
            $this->potrebnaElektricnaEnergija = [];
            $this->obnovljivaEnergija = [];

            // 1. korak: toplotne izgube prenosnikov in razvodov. Ure delovanja (Excel I26:T27 = I108:T109)
            // se računajo od QC,nd + QDHU,nd * I101 + QC,em,ls + QC,dis,ls, zato morajo biti izgube znane,
            // preden prenosniki in razvodi računajo pomožno energijo po urah delovanja.
            $prenosnikiHlajenja = [];
            // Vzporedni prenosniki si enakomerno razdelijo skupno obremenitev.
            $stevilo = max(1, count($this->prenosniki));
            $vhod = array_map(fn($q) => $q / $stevilo, array_sum_values($cona->energijaHlajenje, $razvlazevanje));
            $izgubePrenosnikov = [];
            foreach ($this->prenosniki as $prenosnikId) {
                $prenosnik = array_first_callback($sistem->koncniPrenosniki, fn($p) => $p->id == $prenosnikId);
                if (!$prenosnik) {
                    throw new \Exception(sprintf('Prenosnik hlajenja "%s" ne obstaja', $prenosnikId));
                }

                $prenosnik->toplotneIzgube($vhod, $sistem, $cona, $okolje, ['namen' => 'hlajenje']);
                $prenosnikiHlajenja[] = [$prenosnik, $vhod];

                $izgubePrenosnikov =
                    array_sum_values($izgubePrenosnikov, $prenosnik->toplotneIzgube['hlajenje']);
            }

            $this->potrebnaEnergija = array_sum_values($this->potrebnaEnergija, $izgubePrenosnikov);

            $razvodiHlajenja = [];
            foreach ($this->razvodi as $razvodId) {
                $razvod = array_first_callback($sistem->razvodi, fn($r) => $r->id == $razvodId);
                if (!$razvod) {
                    throw new \Exception(sprintf('Razvod hlajenja "%s" ne obstaja', $razvodId));
                }

                $vhod = $this->potrebnaEnergija;
                $razvod->toplotneIzgube($vhod, $sistem, $cona, $okolje, ['namen' => 'hlajenje']);
                $razvodiHlajenja[] = [$razvod, $vhod];

                $this->potrebnaEnergija =
                    array_sum_values($this->potrebnaEnergija, $razvod->toplotneIzgube['hlajenje']);
            }

            $sistem->energijaZaUreDelovanjaHlajenja = $this->potrebnaEnergija;

            // 2. korak: celotna analiza prenosnikov in razvodov (pomožna energija, vračljive izgube)
            foreach ($prenosnikiHlajenja as [$prenosnik, $vhod]) {
                $prenosnik->analiza($vhod, $sistem, $cona, $okolje, ['namen' => 'hlajenje']);

                $this->potrebnaElektricnaEnergija =
                    array_sum_values(
                        $this->potrebnaElektricnaEnergija,
                        $prenosnik->potrebnaElektricnaEnergija['hlajenje']
                    );

                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $prenosnik->vracljiveIzgube['hlajenje'] ?? []);
                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $prenosnik->vracljiveIzgubeAux['hlajenje'] ?? []);
            }

            foreach ($razvodiHlajenja as [$razvod, $vhod]) {
                $razvod->analiza($vhod, $sistem, $cona, $okolje, ['namen' => 'hlajenje']);

                $this->potrebnaElektricnaEnergija =
                    array_sum_values(
                        $this->potrebnaElektricnaEnergija,
                        $razvod->potrebnaElektricnaEnergija['hlajenje']
                    );

                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $razvod->vracljiveIzgube['hlajenje'] ?? []);
                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $razvod->vracljiveIzgubeAux['hlajenje'] ?? []);
            }

            foreach ($this->hranilniki as $hranilnikId) {
                $hranilnik = array_first_callback(
                    $sistem->hranilniki,
                    fn($hranilnik) => $hranilnik->id == $hranilnikId
                );
                if (!$hranilnik) {
                    throw new \Exception(sprintf('Hranilnik hlajenja "%s" ne obstaja', $hranilnikId));
                }

                $hranilnik->analiza([], $sistem, $cona, $okolje, ['namen' => 'hlajenje']);
                $this->potrebnaEnergija =
                    array_sum_values($this->potrebnaEnergija, $hranilnik->toplotneIzgube['hlajenje']);
                $this->potrebnaElektricnaEnergija =
                    array_sum_values(
                        $this->potrebnaElektricnaEnergija,
                        $hranilnik->potrebnaElektricnaEnergija['hlajenje']
                    );

                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $hranilnik->vracljiveIzgube['hlajenje']);
                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $hranilnik->vracljiveIzgubeAux['hlajenje']);
            }

            foreach ($this->generatorji as $generatorId) {
                $generator = array_first_callback($sistem->generatorji, fn($g) => $g->id == $generatorId);
                if (!$generator) {
                    throw new \Exception(sprintf('Generator hlajenja "%s" ne obstaja', $generatorId));
                }

                $generator->analiza($this->potrebnaEnergija, $sistem, $cona, $okolje, ['namen' => 'hlajenje']);

                $this->potrebnaEnergija =
                    array_sum_values($this->potrebnaEnergija, $generator->toplotneIzgube['hlajenje']);

                $this->potrebnaElektricnaEnergija = array_sum_values(
                    $this->potrebnaElektricnaEnergija,
                    $generator->potrebnaElektricnaEnergija['hlajenje']
                );

                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $generator->vracljiveIzgube['hlajenje'] ?? []);
                $vracljiveIzgube = array_sum_values($vracljiveIzgube, $generator->vracljiveIzgubeAux['hlajenje'] ?? []);

                $this->obnovljivaEnergija =
                    array_sum_values($this->obnovljivaEnergija, $generator->obnovljivaEnergija['hlajenje']);
            }
        }

        $this->potrebnaEnergija = array_map(
            fn($e) => $e / $sistem->izkoristek,
            $this->potrebnaEnergija
        );

        $this->potrebnaEnergija = array_map(
            fn($e) => $e / $sistem->energent->maksimalniIzkoristek(),
            $this->potrebnaEnergija
        );

        // dejanska energija za ogrevanje
        $dejanskaEnergija = array_subtract_values($this->potrebnaEnergija, $this->obnovljivaEnergija);
        $this->energijaPoEnergentih[$sistem->energent->value] = array_sum($dejanskaEnergija);

        $elektricnaEnergija = array_sum($this->potrebnaElektricnaEnergija);

        if (count($this->potrebnaElektricnaEnergija) > 0 && $elektricnaEnergija != 0) {
            //$this->energijaPoEnergentih[TSSVrstaEnergenta::Elektrika->value] = $elektricnaEnergija;
            $this->energijaPoEnergentih[TSSVrstaEnergenta::Elektrika->value] =
                ($this->energijaPoEnergentih[TSSVrstaEnergenta::Elektrika->value] ?? 0) +
                $elektricnaEnergija;
        }

        // obnovljivaEnergija pri hlajenju je odvedena toplota (odbitek zgoraj), ne obnovljiv vir iz okolja:
        // energent "okolje" se pri hlajenju ne poroča (enako kot v orodju Excel).
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $sistem = parent::export();
        $sistem->razvodi = $this->razvodi;
        $sistem->prenosniki = $this->prenosniki;
        $sistem->hranilniki = $this->hranilniki;
        $sistem->generatorji = $this->generatorji;

        $sistem->energijaPoEnergentih = $this->energijaPoEnergentih;

        return $sistem;
    }
}
