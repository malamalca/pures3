<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\GeneratorFactory;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\HranilnikFactory;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosnikFactory;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\RazvodFactory;
use App\Calc\GF\TSS\OHTSistemi\Sistemi\Hlajenje;
use App\Calc\GF\TSS\OHTSistemi\Sistemi\Ogrevanje;
use App\Calc\GF\TSS\OHTSistemi\Sistemi\TSV;
use App\Calc\GF\TSS\TSSSistem;
use App\Calc\GF\TSS\TSSVrstaEnergenta;
use App\Lib\Calc;

abstract class OHTSistem extends TSSSistem
{
    public ?string $id;
    public ?string $idCone;
    public string $tss = 'oht';

    public string $vrsta;
    public float $izkoristek = 1;
    public bool $jeOgrevalniSistem = true;
    public TSSVrstaEnergenta $energent;

    /**
     * Povprecna obremenitev podsistemov
     */
    public array $povprecnaObremenitev;

    public array $podsistemi = [];

    public array $koncniPrenosniki = [];
    public array $razvodi = [];
    public array $hranilniki = [];
    public array $generatorji = [];

    public array $potrebnaEnergija = [];
    public array $potrebnaElektricnaEnergija = [];
    public array $potrebnaEnergijaHlajenje = [];

    /**
     * Mesečna energija za ure delovanja generatorja hladu: QC,nd + QDHU,nd * I101 + QC,em,ls + QC,dis,ls
     * (Excel, list C, I107); nastavi jo analiza hlajenja, preden se računa pomožna energija.
     *
     * @var array $energijaZaUreDelovanjaHlajenja
     */
    public array $energijaZaUreDelovanjaHlajenja = [];

    public array $obnovljivaEnergija = [];
    public array $vracljiveIzgube = [];
    public array $energijaPoEnergentih = [];

    public ?Ogrevanje $ogrevanje = null;
    public ?TSV $tsv = null;
    public ?Hlajenje $hlajenje = null;

    /**
     * Vračljive izgube, ki jih sistem prejme od drugih sistemov iste cone (PrenosVracljivihIzgub).
     * Analiza jih ne spreminja, zato ponovna analiza na istem objektu ne prišteje lastnih izgub
     * prejšnjega izračuna.
     *
     * @var array $prejeteVracljiveIzgubeVOgrevanje
     */
    public array $prejeteVracljiveIzgubeVOgrevanje = [];

    /**
     * @var array Dobitki iz že izračunanih ogrevalnih sistemov iste cone, skupaj z njihovo TSV.
     */
    public array $prejeteVracljiveIzgubeVHlajenje = [];

    // prejete izgube drugih sistemov, po analizi povečane za lastne vračljive izgube TSV
    public array $vracljiveIzgubeVOgrevanje = [];

    /**
     * Mesečna energija sistema, ki se posreduje izračunu lastne rabe fotonapetostnih sistemov (kWh):
     * pomožna elektrika in električni pogon po odbitku toplote iz okolja oziroma odvedene toplote.
     *
     * @var array $energijaZaFotovoltaiko
     */
    public array $energijaZaFotovoltaiko = [];

    public float $letnaUcinkovitostOgrHlaTsv = 0;
    public float $minLetnaUcinkovitostOgrHlaTsv = 0;
    // Števec in imenovalec kazalnika ηH,W,C,an tega sistema (brez hlajenja), da jih lahko
    // stavba sešteje v povprečje po PURES-3, 12. členu, 4. odstavku.
    public float $koristnaToplotaOgrHlaTsv = 0;
    public float $utezenaDovedenaEnergijaOgrHlaTsv = 0;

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
    protected function parseConfig($config)
    {
        if (is_string($config)) {
            $config = json_decode($config);
        }

        $this->id = $config->id ?? null;
        $this->idCone = $config->idCone ?? null;
        $this->vrsta = $config->vrsta;
        $this->energent = TSSVrstaEnergenta::from($config->energent ?? 'elektrika');

        // nameni TSS
        if (!empty($config->ogrevanje)) {
            $this->ogrevanje = new Ogrevanje($config->ogrevanje);
        }
        if (!empty($config->tsv)) {
            $this->tsv = new TSV($config->tsv);
        }
        if (!empty($config->hlajenje)) {
            $this->hlajenje = new Hlajenje($config->hlajenje);
        }

        if (!empty($config->razvodi)) {
            foreach ($config->razvodi as $razvod) {
                $this->razvodi[] = RazvodFactory::create($razvod->vrsta, $razvod);
            }
        }

        if (!empty($config->prenosniki)) {
            foreach ($config->prenosniki as $prenosnik) {
                $this->koncniPrenosniki[] = KoncniPrenosnikFactory::create($prenosnik->vrsta, $prenosnik);
            }
        }

        if (!empty($config->hranilniki)) {
            foreach ($config->hranilniki as $hranilnik) {
                $this->hranilniki[] = HranilnikFactory::create($hranilnik->vrsta, $hranilnik);
            }
        }

        if (!empty($config->generatorji)) {
            foreach ($config->generatorji as $generator) {
                $this->generatorji[] = GeneratorFactory::create($generator->vrsta, $generator);
            }
        }
    }

    /**
     * Funkcija mora vrniti standardno moč
     * QN – standardna potrebna toplotna moč za ogrevanje ali hlajenje (cone) – skladno s SIST
     * EN 12831 ali z drugimi enakovrednimi, v stroki priznanimi računskimi metodami [kW]
     *
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @return float
     */
    abstract public function standardnaMoc($cona, $okolje): float;

    /**
     * Funkcija mora vrniti število ur delovanja
     *
     * @param int $mesec Mesec
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @return float
     */
    abstract public function steviloUrDelovanja($mesec, $cona, $okolje): float;

    /**
     * Moč generatorja hladu tudi pri skupnem sistemu za ogrevanje in hlajenje.
     *
     * @return float
     */
    public function nazivnaMocHlajenja(): float
    {
        $id = $this->hlajenje->generatorji[0] ?? null;
        $generator = $id === null ? ($this->generatorji[0] ?? null) :
            array_first_callback($this->generatorji, fn($g) => $g->id === $id);

        return (float)($generator->nazivnaMoc ?? 0);
    }

    /**
     * Mesečne ure hlajenja za prenosnike in razvod (PURES 3, list C, vrstice 107–109).
     *
     * @param int $mesec Indeks meseca
     * @param \stdClass $cona Podatki cone
     * @return float
     */
    public function steviloUrHlajenja(int $mesec, \stdClass $cona): float
    {
        $potreba = $this->energijaHlajenjaZaGenerator($cona, $mesec);
        if ($potreba <= 0) {
            return 0.0;
        }

        return Calc::steviloDni($mesec) * self::urDelovanjaHlajenjaNaDan(
            (float)($this->energijaZaUreDelovanjaHlajenja[$mesec] ?? $potreba),
            $mesec,
            $this->nazivnaMocHlajenja()
        );
    }

    /**
     * Ali generator hladu pokriva tudi energijo za razvlaževanje (Excel, list C, I101)
     *
     * Razvlaževanje se ne upošteva, kadar so vsi končni prenosniki hlajenja ploskovni.
     * Brez končnih prenosnikov (npr. split sistem) se upošteva.
     *
     * @return bool
     */
    public function upostevaRazvlazevanjeHlajenja(): bool
    {
        if (empty($this->hlajenje) || empty($this->hlajenje->prenosniki)) {
            return true;
        }

        foreach ($this->koncniPrenosniki as $prenosnik) {
            if (in_array($prenosnik->id, $this->hlajenje->prenosniki, true) && $prenosnik->upostevaRazvlazevanje()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Število ur delovanja generatorja hladu na dan (Excel, list C, I107 do I109)
     *
     * Ure na dan se zaokrožijo navzgor (I108), mesečne ure pa so omejene na 24 × število dni (I109),
     * zato je rezultat največ 24. Uporabljajo ga generator, razvod in končni prenosniki, da so ure
     * delovanja vseh porabnikov enake.
     *
     * @param float $energija Mesečna energija za ure delovanja (kWh)
     * @param int $mesec Mesec (0-11)
     * @param float $nazivnaMoc Nazivna moč generatorja (kW)
     * @return float
     */
    public static function urDelovanjaHlajenjaNaDan(float $energija, int $mesec, float $nazivnaMoc): float
    {
        if ($energija <= 0 || $nazivnaMoc <= 0) {
            return 0.0;
        }

        return min(24.0, ceil($energija / Calc::steviloDni($mesec) / $nazivnaMoc));
    }

    /**
     * Mesečna potrebna energija, ki jo pokriva generator hladu: QC,nd + QDHU,nd * I101 (kWh)
     *
     * @param \stdClass $cona Podatki cone
     * @param int $mesec Mesec (0-11)
     * @return float
     */
    public function energijaHlajenjaZaGenerator($cona, $mesec): float
    {
        $razvlazevanje = $this->upostevaRazvlazevanjeHlajenja() ? ($cona->energijaRazvlazevanje[$mesec] ?? 0) : 0;

        return $cona->energijaHlajenje[$mesec] + $razvlazevanje;
    }

    /**
     * Glavna metoda za analizo ogrevalnega sistema
     *
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @return void
     */
    public function analiza($cona, $okolje)
    {
        $this->energijaPoEnergentih = [];

        $this->potrebnaEnergija = [];
        $this->potrebnaElektricnaEnergija = [];
        $this->obnovljivaEnergija = [];
        $this->energijaZaFotovoltaiko = [];

        // izhodišče so vedno prejete izgube drugih sistemov, ne rezultat morebitne prejšnje analize
        $this->vracljiveIzgubeVOgrevanje = $this->prejeteVracljiveIzgubeVOgrevanje;

        $this->podsistemi = [];

        $skupnaDovedenaEnergijaOgrHlaTsv = 0;
        $utezenaDovedenaEnergijaOgrHlaTsv = 0;

        // najprej analiziram toplo vodo
        if (!empty($this->tsv)) {
            $skupnaDovedenaEnergijaOgrHlaTsv += $cona->skupnaEnergijaTSV;

            $this->tsv->analiza([], $this, $cona, $okolje);
            // prejete izgube (sistemi samo za TSV v isti coni, PrenosVracljivihIzgub) + lastne izgube TSV
            $this->vracljiveIzgubeVOgrevanje =
                array_sum_values($this->vracljiveIzgubeVOgrevanje, $this->tsv->vracljiveIzgubeVOgrevanje);

            $this->potrebnaEnergija =
                array_sum_values($this->potrebnaEnergija, $this->tsv->potrebnaEnergija);

            $this->potrebnaElektricnaEnergija =
                array_sum_values($this->potrebnaElektricnaEnergija, $this->tsv->potrebnaElektricnaEnergija);

            $this->obnovljivaEnergija =
                array_sum_values($this->obnovljivaEnergija, $this->tsv->obnovljivaEnergija);

            $dejanskaEnergija =
                array_subtract_values($this->tsv->potrebnaEnergija, $this->tsv->obnovljivaEnergija);

            foreach ($this->tsv->energijaPoEnergentih as $energentId => $energija) {
                if ($energija != 0) {
                    $this->energijaPoEnergentih[$energentId] =
                        ($this->energijaPoEnergentih[$energentId] ?? 0) + $energija;
                }
            }

            $utezenaDovedenaEnergijaOgrHlaTsv +=
                array_sum($dejanskaEnergija) * $this->energent->utezniFaktor('tsg') +
                array_sum($this->tsv->potrebnaElektricnaEnergija) * TSSVrstaEnergenta::Elektrika->utezniFaktor('tsg') +
                array_sum($this->tsv->obnovljivaEnergija) * TSSVrstaEnergenta::Okolje->utezniFaktor('tsg');
        }

        // potem ogrevanje
        if (!empty($this->ogrevanje)) {
            $skupnaDovedenaEnergijaOgrHlaTsv += $cona->skupnaEnergijaOgrevanje;

            $this->ogrevanje->vrnjeneIzgubeVOgrevanje = $this->vracljiveIzgubeVOgrevanje;
            $this->ogrevanje->analiza([], $this, $cona, $okolje);

            $this->potrebnaEnergija =
                array_sum_values($this->potrebnaEnergija, $this->ogrevanje->potrebnaEnergija);

            $this->potrebnaElektricnaEnergija =
                array_sum_values($this->potrebnaElektricnaEnergija, $this->ogrevanje->potrebnaElektricnaEnergija);

            $this->obnovljivaEnergija =
                array_sum_values($this->obnovljivaEnergija, $this->ogrevanje->obnovljivaEnergija);

            $dejanskaEnergija =
                array_subtract_values($this->ogrevanje->potrebnaEnergija, $this->ogrevanje->obnovljivaEnergija);

            foreach ($this->ogrevanje->energijaPoEnergentih as $energentId => $energija) {
                if ($energija != 0) {
                    $this->energijaPoEnergentih[$energentId] =
                        ($this->energijaPoEnergentih[$energentId] ?? 0) + $energija;
                }
            }

            $utezenaDovedenaEnergijaOgrHlaTsv +=
                array_sum($dejanskaEnergija) * $this->energent->utezniFaktor('tsg') +
                array_sum($this->ogrevanje->potrebnaElektricnaEnergija) *
                TSSVrstaEnergenta::Elektrika->utezniFaktor('tsg') +
                array_sum($this->ogrevanje->obnovljivaEnergija) * TSSVrstaEnergenta::Okolje->utezniFaktor('tsg');
        }

        // potem hlajenje
        if (!empty($this->hlajenje)) {
            // hlajenje se v kazalnik ηH/W/C,an ne šteje: po slovarju TSG (pojem 46) kazalnik
            // zajema oskrbo s toploto za ogrevanje, pripravo TSV in toplotno gnan hladilni
            // agregat, tabela 12 priloge 1 pravilnika pa določa meje po vrsti generatorja
            // toplote. Kompresorsko hlajenje sem ne sodi.

            $this->hlajenje->vrnjeneIzgubeVOgrevanje = array_sum_values(
                $this->prejeteVracljiveIzgubeVHlajenje,
                $this->ogrevanje->vracljiveIzgubeVCono ?? $this->vracljiveIzgubeVOgrevanje
            );
            $this->hlajenje->analiza([], $this, $cona, $okolje);

            $this->potrebnaEnergija =
                array_sum_values($this->potrebnaEnergija, $this->hlajenje->potrebnaEnergija);

            $this->potrebnaElektricnaEnergija =
                array_sum_values($this->potrebnaElektricnaEnergija, $this->hlajenje->potrebnaElektricnaEnergija);

            // obnovljivaEnergija hlajenja je odvedena toplota (notranji odbitek), ne obnovljiv vir iz okolja:
            // v obnovljivaEnergija sistema se zato ne prišteva, za fotovoltaiko pa se odšteje spodaj

            foreach ($this->hlajenje->energijaPoEnergentih as $energentId => $energija) {
                if ($energija != 0) {
                    $this->energijaPoEnergentih[$energentId] =
                        ($this->energijaPoEnergentih[$energentId] ?? 0) + $energija;
                }
            }
        }

        // Pomožna elektrika vseh sistemov, električni pogon le pri električnem energentu.
        $this->energijaZaFotovoltaiko = $this->potrebnaElektricnaEnergija;
        if ($this->energent === TSSVrstaEnergenta::Elektrika) {
            foreach ([$this->ogrevanje, $this->tsv, $this->hlajenje] as $namen) {
                if ($namen !== null) {
                    $pogon = array_subtract_values($namen->potrebnaEnergija, $namen->obnovljivaEnergija);
                    $this->energijaZaFotovoltaiko = array_sum_values($this->energijaZaFotovoltaiko, $pogon);
                }
            }
        }

        if ($utezenaDovedenaEnergijaOgrHlaTsv > 0) {
            $this->letnaUcinkovitostOgrHlaTsv = $skupnaDovedenaEnergijaOgrHlaTsv / $utezenaDovedenaEnergijaOgrHlaTsv;
        } else {
            $this->letnaUcinkovitostOgrHlaTsv = 0;
        }
        $this->koristnaToplotaOgrHlaTsv = $skupnaDovedenaEnergijaOgrHlaTsv;
        $this->utezenaDovedenaEnergijaOgrHlaTsv = $utezenaDovedenaEnergijaOgrHlaTsv;
        $this->minLetnaUcinkovitostOgrHlaTsv = $this->energent->minimalniIzkoristekOgrHlaTsv();
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $sistem = new \stdClass();
        $sistem->id = $this->id;
        $sistem->idCone = $this->idCone;
        $sistem->tss = $this->tss;
        $sistem->vrsta = $this->vrsta;
        $sistem->energent = $this->energent;
        $sistem->jeOgrevalniSistem = $this->jeOgrevalniSistem;

        $sistem->potrebnaEnergija = $this->potrebnaEnergija;
        $sistem->potrebnaEnergijaHlajenje = $this->potrebnaEnergijaHlajenje;
        $sistem->potrebnaElektricnaEnergija = $this->potrebnaElektricnaEnergija;
        $sistem->obnovljivaEnergija = $this->obnovljivaEnergija;
        $sistem->vracljiveIzgube = $this->vracljiveIzgube;

        $sistem->energijaPoEnergentih = $this->energijaPoEnergentih;

        $sistem->letnaUcinkovitostOgrHlaTsv = $this->letnaUcinkovitostOgrHlaTsv;
        $sistem->minLetnaUcinkovitostOgrHlaTsv = $this->minLetnaUcinkovitostOgrHlaTsv;
        $sistem->koristnaToplotaOgrHlaTsv = $this->koristnaToplotaOgrHlaTsv;
        $sistem->utezenaDovedenaEnergijaOgrHlaTsv = $this->utezenaDovedenaEnergijaOgrHlaTsv;

        $sistem->porociloPodatki = [];
        $sistem->porociloNizi = [];

        if (!empty($this->ogrevanje)) {
            $sistem->ogrevanje = $this->ogrevanje->export();
            $sistem->porociloNizi = array_merge($sistem->porociloNizi, $sistem->ogrevanje->porociloNizi);
            $sistem->porociloPodatki = array_merge($sistem->porociloPodatki, $sistem->ogrevanje->porociloPodatki);
        }
        if (!empty($this->tsv)) {
            $sistem->tsv = $this->tsv->export();
            $sistem->porociloNizi = array_merge($sistem->porociloNizi, $sistem->tsv->porociloNizi);
            $sistem->porociloPodatki = array_merge($sistem->porociloPodatki, $sistem->tsv->porociloPodatki);
        }
        if (!empty($this->hlajenje)) {
            $sistem->hlajenje = $this->hlajenje->export();
            $sistem->porociloNizi = array_merge($sistem->porociloNizi, $sistem->hlajenje->porociloNizi);
            $sistem->porociloPodatki = array_merge($sistem->porociloPodatki, $sistem->hlajenje->porociloPodatki);
        }

        if (!empty($this->koncniPrenosniki)) {
            $sistem->prenosniki = [];
            foreach ($this->koncniPrenosniki as $prenosnik) {
                $sistem->prenosniki[] = $prenosnik->export();
            }
        }

        if (!empty($this->razvodi)) {
            $sistem->razvodi = [];
            foreach ($this->razvodi as $razvod) {
                $sistem->razvodi[] = $razvod->export();
            }
        }

        if (!empty($this->hranilniki)) {
            $sistem->hranilniki = [];
            foreach ($this->hranilniki as $hranilnik) {
                $sistem->hranilniki[] = $hranilnik->export();
            }
        }

        if (!empty($this->generatorji)) {
            $sistem->generatorji = [];
            foreach ($this->generatorji as $generator) {
                $sistem->generatorji[] = $generator->export();
            }
        }

        return $sistem;
    }
}
