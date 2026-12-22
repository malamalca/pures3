<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji;

use App\Calc\GF\TSS\OHTSistemi\OHTSistem;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaHladilnegaKompresorja;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaHlajenjaHladilnegaSistema;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaOdvodaToplote;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaRegulacijeHladilnegaKompresorja;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaRegulacijeTemperatureHladilneVode;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izracuni\KorekcijaEER;
use App\Calc\GF\TSS\TSSPorociloNiz;
use App\Calc\GF\TSS\TSSPorociloPodatek;
use App\Lib\Calc;

class HladilniKompresor extends Generator
{
    public float $nazivnaMoc;
    public float $EER;

    public float $mocRegulatorja;
    public float $steviloRegulatorjev;

    public bool $kondenzatorVKanalu = true;

    public VrstaHlajenjaHladilnegaSistema $vrstaHlajenja;
    public VrstaHladilnegaKompresorja $vrstaKompresorja;
    public VrstaRegulacijeHladilnegaKompresorja $vrstaRegulacije;
    public VrstaOdvodaToplote $vrstaOdvodaToplote;
    public VrstaRegulacijeTemperatureHladilneVode $vrstaRegulacijeTemperatureHladilneVode;

    /**
     * φhr,n - nazivna toplotna moč prenosnika za odvod toplote (kW), samo vodno hlajen sistem
     */
    public float $nazivnaMocPrenosnikaOdvodaToplote = 0;

    // PURES 3, list C, E44 in E45 (kW električne moči na kW odvedene toplote).
    public float $specificnaMocPrenosnikaOdvodaToplote = 0;
    public float $specificnaMocCrpalkeHladilneVode = 0;
    public array $odvedenaToplota = [];
    public array $energijaPrenosnikaOdvodaToplote = [];
    public array $energijaCrpalkeHladilneVode = [];
    public array $opozorila = [];

    /**
     * Regulacija hladilne moči generatorja (orodje PURES 3, izbira E9). Brez nje je f_hr,pl = 1.
     */
    public bool $regulacijaHladilneMoci = true;

    /**
     * ϑC,wat,hr,in - izračunana temperatura hladilne vode na vstopu v kondenzator po mesecih
     * (samo vodno hlajen sistem)
     */
    // phpcs:ignore
    public array $TvstopneHladilneVode = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];

    /**
     * Največje število iteracij za temperaturo hladilne vode in zahtevana natančnost (K)
     */
    private const ITERACIJE_T_HLADILNE_VODE = 50;
    private const NATANCNOST_T_HLADILNE_VODE = 0.0001;

    public int $TizhodnegaZraka = 20;

    public array $korekcijskiFaktorEER = [0, 0, 0, 0, 0, 0, 0, 0, 0,0, 0, 0];
    public array $stUrDelovanjaNaDan = [0, 0, 0, 0, 0, 0, 0, 0, 0,0, 0, 0];
    public array $E_C_gen = [0, 0, 0, 0, 0, 0, 0, 0, 0,0, 0, 0];

    private array $performanceLevels = [
        // VrstaHlajenjaHladilnegaSistema::ZracnoHlajen
        0 => [
            // VrstaHladilnegaKompresorja::Batni
            0 => [
                // VrstaRegulacijeHladilnegaKompresorja::OnOff
                0 => [0.83, 0.87, 0.92, 0.95, 0.98, 1.00, 1.01, 1.02, 1.01, 1.00],
                // VrstaRegulacijeHladilnegaKompresorja::Vecstopenjsko
                2 => [0.87, 1.03, 1.05, 1.06, 1.03, 1.08, 1.09, 1.07, 1.03, 1.00],
            ],
            // VrstaHladilnegaKompresorja::Spiralni
            1 => [
                // VrstaRegulacijeHladilnegaKompresorja::OnOff
                0 => [0.83, 0.87, 0.92, 0.95, 0.98, 1.00, 1.01, 1.02, 1.01, 1.00],
                // VrstaRegulacijeHladilnegaKompresorja::Vecstopenjsko
                2 => [0.87, 1.03, 1.05, 1.06, 1.03, 1.08, 1.09, 1.07, 1.03, 1.00],
                // VrstaRegulacijeHladilnegaKompresorja::Prilagodljivo
                1 => [0.43, 0.54, 0.65, 0.75, 0.84, 0.91, 0.97, 1.01, 1.02, 1.00],
            ],
            // VrstaHladilnegaKompresorja::Vijačni
            2 => [
                // VrstaRegulacijeHladilnegaKompresorja::Prilagodljivo
                1 => [1.19, 1.19, 1.13, 1.08, 1.05, 1.04, 1.03, 1.03, 1.02, 1.00],
            ],
            // VrstaHladilnegaKompresorja::Turbinski
            3 => [
                // VrstaRegulacijeHladilnegaKompresorja::Prilagodljivo
                1 => [1.4, 1.4, 1.32, 1.24, 1.18, 1.13, 1.09, 1.06, 1.03, 1.00],
            ],
        ],
        // VrstaHlajenjaHladilnegaSistema::VodnoHlajen
        1 => [
            // VrstaHladilnegaKompresorja::Batni
            0 => [
                // VrstaRegulacijeHladilnegaKompresorja::OnOff
                0 => [0.96, 0.94, 0.92, 0.90, 0.90, 0.90, 0.92, 0.94, 0.96, 1.00],
                // VrstaRegulacijeHladilnegaKompresorja::Vecstopenjsko
                2 => [1.14, 1.17, 1.19, 1.20, 1.18, 1.16, 1.13, 1.10, 1.05, 1.00],
            ],
            // VrstaHladilnegaKompresorja::Spiralni
            1 => [
                // VrstaRegulacijeHladilnegaKompresorja::OnOff
                0 => [0.96, 0.94, 0.92, 0.90, 0.90, 0.90, 0.92, 0.94, 0.96, 1.00],
                // VrstaRegulacijeHladilnegaKompresorja::Vecstopenjsko
                2 => [1.14, 1.17, 1.19, 1.20, 1.18, 1.16, 1.13, 1.10, 1.05, 1.00],
            ],
            // VrstaHladilnegaKompresorja::Vijačni
            2 => [
                // VrstaRegulacijeHladilnegaKompresorja::Prilagodljivo
                1 => [0.62, 0.77, 0.88, 0.95, 0.98, 1.00, 1.00, 0.99, 0.99, 1.00],
            ],
            // VrstaHladilnegaKompresorja::Turbinski
            3 => [
                // VrstaRegulacijeHladilnegaKompresorja::Prilagodljivo
                1 => [1.42, 1.41, 1.38, 1.34, 1.29, 1.24, 1.18, 1.12, 1.06, 1.00],
            ],
        ],
    ];

    /**
     * Loads configuration from json|stdClass
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    public function parseConfig($config)
    {
        parent::parseConfig($config);

        if (!isset($config->nazivnaMoc)) {
            throw new \Exception('Ni vpisane nazivne moči split sistema hlajenja.');
        }

        if (!isset($config->EER)) {
            throw new \Exception('Ni vpisanega EER faktorja split sistema hlajenja.');
        }

        $this->nazivnaMoc = $config->nazivnaMoc;
        $this->EER = $config->EER;

        $this->vrstaHlajenja = VrstaHlajenjaHladilnegaSistema::from($config->vrstaHlajenja ?? 'zracno');
        $this->vrstaKompresorja = VrstaHladilnegaKompresorja::from($config->vrstaKompresorja ?? 'batni');
        $this->vrstaRegulacije = VrstaRegulacijeHladilnegaKompresorja::from($config->vrstaRegulacije ?? 'onOff');
        $this->vrstaOdvodaToplote = VrstaOdvodaToplote::from($config->vrstaOdvodaToplote ?? 'suhiPrenosnik');
        $this->vrstaRegulacijeTemperatureHladilneVode = VrstaRegulacijeTemperatureHladilneVode::from(
            $config->vrstaRegulacijeTemperatureHladilneVode ?? 'brezRegulacije'
        );

        $this->regulacijaHladilneMoci = (bool)($config->regulacijaHladilneMoci ?? true);

        $this->TizhodnegaZraka = $config->TizhodnegaZraka ?? 20;

        $this->nazivnaMocPrenosnikaOdvodaToplote = (float)($config->nazivnaMocPrenosnikaOdvodaToplote ?? 0);
        $this->specificnaMocPrenosnikaOdvodaToplote = (float)($config->specificnaMocPrenosnikaOdvodaToplote ?? 0);
        $this->specificnaMocCrpalkeHladilneVode = (float)($config->specificnaMocCrpalkeHladilneVode ?? 0);
        foreach ([$this->specificnaMocPrenosnikaOdvodaToplote, $this->specificnaMocCrpalkeHladilneVode] as $moc) {
            if ($moc < 0 || !is_finite($moc)) {
                throw new \DomainException('Specifična električna moč mora biti končno nenegativno število.');
            }
        }

        if (
            $this->vrstaHlajenja == VrstaHlajenjaHladilnegaSistema::VodnoHlajen &&
            $this->vrstaRegulacijeTemperatureHladilneVode !=
                VrstaRegulacijeTemperatureHladilneVode::KonstantnaTemperatura &&
            $this->nazivnaMocPrenosnikaOdvodaToplote <= 0
        ) {
            throw new \Exception(
                'Ni vpisane nazivne toplotne moči prenosnika za odvod toplote (φhr,n) ' .
                'vodno hlajenega hladilnega sistema.'
            );
        }

        $this->kondenzatorVKanalu = (bool)($config->kondenzatorVKanalu ?? false);

        $this->mocRegulatorja = $config->mocRegulatorja ?? 0;
        $this->steviloRegulatorjev = $config->steviloRegulatorjev ?? 1;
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
        $this->opozorila = [];
        $this->odvedenaToplota = array_fill(0, 12, 0.0);
        $this->TvstopneHladilneVode = array_fill(0, 12, 0.0);
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $this->vneseneIzgube['hlajenje'][$mesec] = $vneseneIzgube[$mesec];

            $stDni = Calc::steviloDni($mesec);

            $potrebnaEnergija = $this->energijaZaGenerator($sistem, $cona, $mesec);

            $this->stUrDelovanjaNaDan[$mesec] = $this->urDelovanjaNaDan($vneseneIzgube, $sistem, $cona, $mesec);

            // t_C_gen_op_m
            $stUrNaMesec = $this->stUrDelovanjaNaDan[$mesec] * $stDni;

            if ($stUrNaMesec > 0) {
                // f_C,pl
                $f_Cpl = $potrebnaEnergija / $stUrNaMesec / $this->nazivnaMoc;

                $k = $f_Cpl > 1 ? 1.0 : round($f_Cpl, 1);

                if ($k == 0.0) {
                    // orodje PURES 3: pri f_C,pl pod 0,05 je f_C,pl,k = 1
                    $f_C_pl_k = 1.0;
                } else {
                    $idx = (int)round($k * 10) - 1;

                    $levels = $this->performanceLevels[$this->vrstaHlajenja->getOrdinal()] ?? [];
                    $levels = $levels[$this->vrstaKompresorja->getOrdinal()] ?? [];
                    $levels = $levels[$this->vrstaRegulacije->getOrdinal()] ?? [];

                    if (!isset($levels[$idx])) {
                        throw new \Exception('Kombinacija kompresor/regulacija ne obstaja.');
                    }
                    $f_C_pl_k = $levels[$idx];
                }

                // ϑC,gen,hr,req,in,ref: temperatura, ki vstopa v f_hr,pl in f_EER,corr. Pri zračno
                // hlajenem sistemu je to temperatura zraka okoli kondenzatorja, pri vodno hlajenem
                // pa temperatura hladilne vode na vstopu v kondenzator.
                if ($this->vrstaHlajenja == VrstaHlajenjaHladilnegaSistema::VodnoHlajen) {
                    $temperaturaOkoljaKondenzatorja = $this->izracunTvstopneHladilneVode(
                        $vneseneIzgube[$mesec],
                        $f_C_pl_k,
                        $okolje->zunanjaT[$mesec],
                        $okolje->zunanjaVlaga[$mesec],
                        $stUrNaMesec,
                        $mesec
                    );
                    $this->TvstopneHladilneVode[$mesec] = $temperaturaOkoljaKondenzatorja;
                } else {
                    $temperaturaOkoljaKondenzatorja =
                        $this->kondenzatorVKanalu ? $cona->notranjaTHlajenje : $okolje->zunanjaT[$mesec];
                }

                $PLV = $f_C_pl_k * $this->faktorHrPl($temperaturaOkoljaKondenzatorja, $mesec);

                // f_EER_corr
                $this->korekcijskiFaktorEER[$mesec] = $this->korekcijskiFaktorEER(
                    $temperaturaOkoljaKondenzatorja,
                    $mesec
                );
                if (!is_finite($PLV) || $PLV <= 0) {
                    throw new \DomainException('Neveljaven faktor PLV za mesec ' . Calc::MESECI[$mesec]);
                }

                $E_C_gen_el_in = $vneseneIzgube[$mesec] /
                    ($this->korekcijskiFaktorEER[$mesec] * $this->EER * $PLV);
                if ($this->vrstaHlajenja == VrstaHlajenjaHladilnegaSistema::VodnoHlajen) {
                    $this->odvedenaToplota[$mesec] = $this->izracunOdvedeneToplote(
                        $vneseneIzgube[$mesec],
                        $f_C_pl_k,
                        $this->korekcijskiFaktorEER[$mesec]
                    );
                }
            } else {
                $this->korekcijskiFaktorEER[$mesec] = 0;
                $E_C_gen_el_in = 0;
            }

            // potrebna energija za hlajenje
            $this->E_C_gen[$mesec] = $E_C_gen_el_in;
            //$this->toplotneIzgube['hlajenje'][$mesec] = $E_C_gen_el_in;
            $this->toplotneIzgube['hlajenje'][$mesec] =
                        ($this->toplotneIzgube['hlajenje'][$mesec] ?? 0) + 0;
        }
    }

    /**
     * QC,nd + QDHU,nd * I101: potrebna energija za ure delovanja in f_C,pl (Excel, list C, I107 in I111)
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem|mixed $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param int $mesec Mesec (0-11)
     * @return float
     */
    private function energijaZaGenerator($sistem, $cona, $mesec): float
    {
        if ($sistem instanceof OHTSistem) {
            return $sistem->energijaHlajenjaZaGenerator($cona, $mesec);
        }

        return $cona->energijaHlajenje[$mesec] + ($cona->energijaRazvlazevanje[$mesec] ?? 0);
    }

    /**
     * Število ur delovanja na dan (Excel, list C, I107 in I108; makro prepiše I26:T27 iz I108:T109)
     *
     * Ure se računajo le, kadar je QC,nd + QDHU,nd * I101 > 0, in sicer od energije na vhodu
     * generatorja, ki vsebuje tudi izgube končnih prenosnikov in razvoda.
     *
     * @param array $vneseneIzgube Energija na vhodu generatorja (QC,nd + QDHU,nd * I101 + QC,em,ls + QC,dis,ls)
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem|mixed $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param int $mesec Mesec (0-11)
     * @return float
     */
    private function urDelovanjaNaDan($vneseneIzgube, $sistem, $cona, $mesec): float
    {
        if ($this->energijaZaGenerator($sistem, $cona, $mesec) <= 0) {
            return 0.0;
        }

        return OHTSistem::urDelovanjaHlajenjaNaDan((float)$vneseneIzgube[$mesec], $mesec, (float)$this->nazivnaMoc);
    }

    /**
     * f_hr,pl - korekcija zaradi temperature okolja kondenzatorja
     *
     * Brez regulacije hladilne moči generatorja (orodje PURES 3, izbira E9 = Ne) je f_hr,pl = 1.
     *
     * @param float $temperaturaOkoljaKondenzatorja ϑC,gen,hr,req,in,ref (°C)
     * @param int $mesec Mesečni indeks
     * @return float
     */
    private function faktorHrPl($temperaturaOkoljaKondenzatorja, int $mesec)
    {
        if (!$this->regulacijaHladilneMoci) {
            return 1.0;
        }

        [$min, $max] = $this->vrstaKompresorja->obmocjeVeljavnostiFaktorA(
            $this->vrstaHlajenja,
            $this->vrstaOdvodaToplote
        );
        if ($temperaturaOkoljaKondenzatorja < $min || $temperaturaOkoljaKondenzatorja > $max) {
            $this->opozorila[] = sprintf(
                '%s – temperatura na vstopu v kondenzator (%.2f °C) je zunaj območja %.0f–%.0f °C. ' .
                'Faktor f_hr,pl je izračunan z ekstrapolacijo.',
                Calc::MESECI[$mesec],
                $temperaturaOkoljaKondenzatorja,
                $min,
                $max
            );
        }

        $a = $this->vrstaKompresorja->faktorA($this->vrstaHlajenja, $this->vrstaOdvodaToplote);

        return $a[0] + $a[1] * $temperaturaOkoljaKondenzatorja +
            $a[2] * pow($temperaturaOkoljaKondenzatorja, 2);
    }

    /**
     * f_EER,corr - korekcija nazivnega EER na dejanske temperaturne razmere
     *
     * @param float $temperaturaOkoljaKondenzatorja ϑC,gen,hr,req,in,ref (°C)
     * @param int $mesec Mesečni indeks
     * @return float
     */
    private function korekcijskiFaktorEER($temperaturaOkoljaKondenzatorja, int $mesec)
    {
        $deltaCond = $this->vrstaHlajenja->deltaTnaKondenzatorju($this->kondenzatorVKanalu);
        $deltaEvap = $this->vrstaHlajenja->deltaTnaUparjalniku();

        return KorekcijaEER::faktor(
            $mesec,
            $this->EER,
            $this->TizhodnegaZraka - $deltaEvap,
            $temperaturaOkoljaKondenzatorja + $deltaCond,
            $this->vrstaHlajenja->TnaIzstopuIzUparjalnika() - $deltaEvap,
            $this->vrstaHlajenja->TzaHlajenjeKondenzatorja() + $deltaCond
        );
    }

    /**
     * ϑC,wat,hr,in - temperatura hladilne vode na vstopu v kondenzator
     *
     * Temperatura na vstopu je odvisna od temperature na izstopu iz prenosnika za odvod toplote,
     * ta pa spet od vstopne; odvedena toplota je poleg tega odvisna od f_EER,corr, torej od iskane
     * temperature. Orodje PURES 3 to krožno odvisnost razreši z iteracijo (makro prepiše vrstico
     * 128 v vrstico 131 desetkrat od 25 °C). PHPures začne pri računski vrednosti in iterira
     * do konvergence.
     *
     * @param float $vneseneIzgube Vnesene izgube predhodnih podsistemov v tem mesecu (kWh)
     * @param float $f_C_pl_k Faktor delne obremenitve kompresorja
     * @param float $zunanjaT Zunanja temperatura (°C)
     * @param float $zunanjaVlaga Zunanja relativna vlažnost (%)
     * @param float $stUrNaMesec t_C,gen,op,m - število ur delovanja v mesecu
     * @param int $mesec Mesečni indeks
     * @return float
     */
    // phpcs:ignore
    private function izracunTvstopneHladilneVode(
        $vneseneIzgube,
        $f_C_pl_k,
        $zunanjaT,
        $zunanjaVlaga,
        $stUrNaMesec,
        int $mesec
    ) {
        $Tref = $this->vrstaOdvodaToplote->TvstopneHladilneVode();

        if (
            $this->vrstaRegulacijeTemperatureHladilneVode ==
            VrstaRegulacijeTemperatureHladilneVode::KonstantnaTemperatura
        ) {
            return $Tref;
        }

        $TmokregaTermometra = Calc::TmokregaTermometra($zunanjaT, $zunanjaVlaga);
        $izkoristek = $this->vrstaOdvodaToplote->izkoristek($TmokregaTermometra);
        $Tponora = $this->vrstaOdvodaToplote->TponoraToplote($zunanjaT, $TmokregaTermometra);
        $deltaTref = $Tref - $this->vrstaOdvodaToplote->TizstopneHladilneVode();

        $Tvstopna = $Tref;
        $konvergirala = false;

        for ($i = 0; $i < self::ITERACIJE_T_HLADILNE_VODE; $i++) {
            // ϑC,wat,hr,out - temperatura na izstopu iz prenosnika za odvod toplote
            $Tizstopna = $Tvstopna - $izkoristek * ($Tvstopna - $Tponora);

            // Q_hr,out - toplota, odvedena prek prenosnika
            $odvedenaToplota = $this->izracunOdvedeneToplote(
                $vneseneIzgube,
                $f_C_pl_k,
                $this->korekcijskiFaktorEER($Tvstopna, $mesec)
            );

            $nova = $Tizstopna +
                $odvedenaToplota / ($stUrNaMesec * $this->nazivnaMocPrenosnikaOdvodaToplote) * $deltaTref;

            if (
                $this->vrstaRegulacijeTemperatureHladilneVode ==
                VrstaRegulacijeTemperatureHladilneVode::SpremenljivaTemperatura
            ) {
                $nova = max(20.0, $nova);
            }

            $konvergirala = abs($nova - $Tvstopna) < self::NATANCNOST_T_HLADILNE_VODE;
            $Tvstopna = $nova;

            if ($konvergirala) {
                break;
            }
        }

        // Pri premajhnem prenosniku za odvod toplote iteracija divergira oziroma se ustavi nad
        // območjem veljavnosti polinoma f_hr,pl, kjer ta postane negativen in da negativno
        // potrebno energijo. Zgornjo mejo zato preverimo; spodnja je samo ekstrapolacija.
        $zgornjaMeja = $this->vrstaKompresorja->obmocjeVeljavnostiFaktorA(
            $this->vrstaHlajenja,
            $this->vrstaOdvodaToplote
        )[1];

        if (!$konvergirala || $Tvstopna > $zgornjaMeja) {
            throw new \Exception(sprintf(
                'Temperatura hladilne vode na vstopu v kondenzator (%s) presega območje ' .
                'veljavnosti %.0f °C. Nazivna toplotna moč prenosnika za odvod toplote ' .
                '(%.2f kW) je premajhna.',
                $konvergirala ? sprintf('%.1f °C', $Tvstopna) : 'izračun ne konvergira',
                $zgornjaMeja,
                $this->nazivnaMocPrenosnikaOdvodaToplote
            ));
        }

        return $Tvstopna;
    }

    /**
     * Q_hr,out (PURES 3, list C, vrstica 140) uporablja samo f_C,pl,k in korekcijo EER, brez f_hr,pl.
     *
     * @param float $vhod Energija na vhodu generatorja [kWh]
     * @param float $faktorObremenitve Faktor f_C,pl,k
     * @param float $korekcijaEER Korekcija EER
     * @return float
     */
    private function izracunOdvedeneToplote(float $vhod, float $faktorObremenitve, float $korekcijaEER): float
    {
        return $vhod * (1 + 1 / ($this->EER * $faktorObremenitve * $korekcijaEER));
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
        $vodno = $this->vrstaHlajenja == VrstaHlajenjaHladilnegaSistema::VodnoHlajen;
        if ($vodno && !$this->odvedenaToplota) {
            $this->toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params);
        }
        $faktor = $this->vrstaRegulacijeTemperatureHladilneVode->faktorDelneObremenitve($this->vrstaOdvodaToplote);
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $ure = $this->urDelovanjaNaDan($vneseneIzgube, $sistem, $cona, $mesec);
            $this->stUrDelovanjaNaDan[$mesec] = $ure;
            $regulatorji = $ure * Calc::steviloDni($mesec) * $this->steviloRegulatorjev * $this->mocRegulatorja * 0.001;

            // PURES 3, list C, vrstici 44 in 45. Faktor delne obremenitve velja le za prenosnik.
            $toplota = $vodno && $ure > 0 ? $this->odvedenaToplota[$mesec] : 0.0;
            $this->energijaPrenosnikaOdvodaToplote[$mesec] =
                $toplota * $this->specificnaMocPrenosnikaOdvodaToplote * $faktor;
            $this->energijaCrpalkeHladilneVode[$mesec] = $toplota * $this->specificnaMocCrpalkeHladilneVode;
            $this->potrebnaElektricnaEnergija['hlajenje'][$mesec] = $regulatorji +
                $this->energijaPrenosnikaOdvodaToplote[$mesec] + $this->energijaCrpalkeHladilneVode[$mesec];
        }
    }

    /**
     * Toplota, ki jo hladilni kompresor odvede (obremenitev brez električne energije kompresorja).
     *
     * Sistem hlajenja jo odšteje od potrebne energije, da ostane dovedena električna energija.
     * Ne gre za obnovljivo energijo iz okolja in se ne poroča kot energent "okolje".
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
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $this->obnovljivaEnergija['hlajenje'][$mesec] =
                $vneseneIzgube[$mesec] - $this->toplotneIzgube['hlajenje'][$mesec] - $this->E_C_gen[$mesec];
        }
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $this->porociloPodatki = [];
        $this->porociloNizi = [];
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'EER<sub>n</sub>',
            'Nazivni faktor energijske učinkovitosti',
            $this->EER,
            'kW/kW'
        );
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            '',
            'Vrsta regulacije',
            $this->vrstaRegulacije->toString(),
            ''
        );

        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'ϑ<sub>C,gen,req,out</sub>',
            'Temperatura vpihovanega zraka ali ohlajene vode',
            $this->TizhodnegaZraka,
            '°C'
        );

        if ($this->vrstaHlajenja == VrstaHlajenjaHladilnegaSistema::VodnoHlajen) {
            $this->porociloPodatki[] = new TSSPorociloPodatek(
                '',
                'Odvod toplote s kondenzatorja',
                $this->vrstaOdvodaToplote->toString(),
                ''
            );
            $this->porociloPodatki[] = new TSSPorociloPodatek(
                '',
                'Regulacija temperature hladilne vode',
                $this->vrstaRegulacijeTemperatureHladilneVode->toString(),
                ''
            );
            $this->porociloPodatki[] = new TSSPorociloPodatek(
                'φ<sub>hr,n</sub>',
                'Nazivna toplotna moč prenosnika za odvod toplote',
                $this->nazivnaMocPrenosnikaOdvodaToplote,
                'kW'
            );

            $this->porociloPodatki[] = new TSSPorociloPodatek(
                'p<sub>hr,el</sub>',
                'Specifična električna moč prenosnika za odvod toplote',
                $this->specificnaMocPrenosnikaOdvodaToplote,
                'kW/kW',
                4
            );
            $this->porociloPodatki[] = new TSSPorociloPodatek(
                'p<sub>dis,hr,el</sub>',
                'Specifična električna moč črpalke hladilne vode',
                $this->specificnaMocCrpalkeHladilneVode,
                'kW/kW',
                4
            );
            $this->porociloNizi[] = new TSSPorociloNiz(
                'Whr',
                'W<sub>hr,el,in</sub>',
                'Električna energija prenosnika za odvod toplote',
                $this->energijaPrenosnikaOdvodaToplote,
                2
            );
            $this->porociloNizi[] = new TSSPorociloNiz(
                'WdisHr',
                'W<sub>dis,hr,el,in</sub>',
                'Električna energija črpalke hladilne vode',
                $this->energijaCrpalkeHladilneVode,
                2
            );
            $this->porociloNizi[] = new TSSPorociloNiz(
                'Twat',
                'ϑ<sub>C,wat,hr,in</sub>',
                'Temperatura hladilne vode na vstopu v kondenzator',
                $this->TvstopneHladilneVode,
                1,
                false
            );
        }

        $this->porociloNizi[] = new TSSPorociloNiz(
            'tCgen',
            't<sub>C,gen,op,d</sub>',
            'Število ur delovanja na dan',
            $this->stUrDelovanjaNaDan,
            1
        );

        $this->porociloNizi[] = new TSSPorociloNiz(
            'fEER',
            'f<sub>EER,corr</sub>',
            'Korekcijski faktor ERR',
            $this->korekcijskiFaktorEER,
            2,
            false
        );

        $this->porociloNizi[] = new TSSPorociloNiz(
            'Ec',
            'E<sub>C,del,m</sub>; E<sub>C,del,an</sub>',
            'Energija za delovanje',
            $this->E_C_gen,
            2,
            true
        );

        $sistem = parent::export();

        $sistem->nazivnaMoc = $this->nazivnaMoc;
        $sistem->opozorila = $this->opozorila;
        if ($this->vrstaHlajenja == VrstaHlajenjaHladilnegaSistema::VodnoHlajen) {
            $sistem->specificnaMocPrenosnikaOdvodaToplote = $this->specificnaMocPrenosnikaOdvodaToplote;
            $sistem->specificnaMocCrpalkeHladilneVode = $this->specificnaMocCrpalkeHladilneVode;
            $sistem->odvedenaToplota = $this->odvedenaToplota;
            $sistem->energijaPrenosnikaOdvodaToplote = $this->energijaPrenosnikaOdvodaToplote;
            $sistem->energijaCrpalkeHladilneVode = $this->energijaCrpalkeHladilneVode;
        }

        return $sistem;
    }
}
