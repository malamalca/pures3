<?php
declare(strict_types=1);

namespace App\Calc\GF\Stavbe;

use App\Calc\GF\Stavbe\Izbire\VrstaGradnje;
use App\Calc\GF\TSS\TSSVrstaEnergenta;

class ManjzahtevnaStavba extends Stavba
{
    public float $brutoProstornina = 0;
    public float $netoProstornina = 0;
    public float $povrsinaOvoja = 0;
    public float $ogrevanaPovrsina = 0;
    public float $transparentnaPovrsina = 0;

    public float $faktorOblike = 1;
    public float $razmerjeTranspCelota = 1;
    public float $povprecnaLetnaTemp = 0;

    public float $specTransmisijskeIzgube = 0;
    public float $specVentilacijskeIzgube = 0;
    public float $skupnaEnergijaOgrevanje = 0;
    public float $skupnaEnergijaHlajenje = 0;
    public float $skupnaEnergijaTSV = 0;
    public float $skupnaEnergijaNavlazevanje = 0;
    public float $skupnaEnergijaRazvlazevanje = 0;
    public float $skupnaEnergijaRazsvetljava = 0;

    public float $specKoeficientTransmisijskihIzgub = 0;
    public float $specLetnaToplota = 0;
    public float $specLetniHlad = 0;
    public float $specEnergijaTSV = 0;
    public float $specEnergijaNavlazevanje = 0;
    public float $specEnergijaRazvlazevanje = 0;

    /**
     * Šesti odstavek 11. člena pravilnika: največja dovoljena prekoračitev
     * Q'H,nd,dov,kor,an energetsko manj zahtevne stavbe (delež).
     */
    public const NAJVECJA_PREKORACITEV_QHND = 0.2;

    public float $dovoljenaSpecLetnaToplota = 25;
    public float $najvecjaSpecLetnaToplota = 30;
    public float $dovoljenSpecKoeficientTransmisijskihIzgub = 25;

    public float $neutezenaDovedenaEnergija = 0;
    public float $utezenaDovedenaEnergija = 0;
    public float $skupnaPrimarnaEnergija = 0;
    // TSG-1-004:2022, t. 9.2 (2), korak A: skupna primarna energija brez odbitka oddanih energentov
    // (osnova za ROVE = E_Pren,an / E_Ptot,an)
    public float $skupnaPrimarnaEnergijaKorakA = 0;
    // PURES-3, 14. člen, 3. odstavek: prispevek oddaljenih sistemov OVE (lastniški delež), le za ROVE
    public float $obnovljivaPrimarnaEnergijaOddaljeni = 0;
    public float $skupnaPrimarnaEnergijaOddaljeni = 0;
    public float $neobnovljivaPrimarnaEnergija = 0;
    public float $obnovljivaPrimarnaEnergija = 0;
    public float $izpustCO2 = 0;

    public float $skupnaOddanaElektricnaEnergija = 0;
    public float $skupnaProizvedenaPorabljenaElektricnaEnergija = 0;
    public float $skupnaProizvedenaElektricnaEnergija = 0;

    public float $skupnaOddanaToplota = 0;

    // vsota k_exp · E_exp,el za oddano električno energijo (za tehtan k_exp v izvozu)
    private float $utezenaOddanaElektricnaEnergija = 0;
    // vsota k_exp · E_exp · f_Ptot, odšteta od skupne primarne energije (korak B)
    private float $odstetaOddanaPrimarnaEnergija = 0;

    public float $faktorUjemanja = 0;

    public float $ROVE = 0;
    public float $minROVE = 0;

    public float $specificnaPrimarnaEnergija = 0;
    public float $korigiranaSpecificnaPrimarnaEnergija = 0;

    public float $dovoljenaSpecificnaPrimarnaEnergija = 75;
    public float $dovoljenaKorigiranaSpecificnaPrimarnaEnergija = 75;

    public array $energijaTSSPoEnergentih = [];

    // PURES-3, 12. člen, 4. odstavek: povprečna letna učinkovitost sistema za proizvodnjo in oskrbo
    // s toploto v stavbi (TSG-1-004:2022, pojem 46: ogrevanje, priprava TSV in toplotno gnan
    // hladilni agregat). Priloga 2 pravilnika jo za energetsko zahtevno stavbo navede kot eno
    // vrednost ηH,W,C,an poleg učinkovitosti posameznih sistemov.
    public float $letnaUcinkovitostOgrHlaTsv = 0;
    // Tabela 12 Priloge 1 določa mejo po vrsti generatorja toplote. Za stavbo z več generatorji
    // pravilnik meje za povprečje ne določa, zato je tu najstrožja med vključenimi sistemi;
    // zavezujoča ostane presoja posameznega sistema.
    public float $minLetnaUcinkovitostOgrHlaTsv = 0;

    /**
     * Analiza stavbe
     *
     * @param \stdClass $okolje Podatki okolja
     * @return void
     */
    public function analiza($okolje)
    {
        $this->brutoProstornina =
            (float)array_reduce($this->cone, fn($vsota, $cona) => $vsota + $cona->brutoProstornina, 0);
        $this->povrsinaOvoja =
            (float)array_reduce($this->cone, fn($vsota, $cona) => $vsota + $cona->povrsinaOvoja, 0);
        $this->ogrevanaPovrsina =
            (float)array_reduce($this->cone, fn($vsota, $cona) => $vsota + $cona->ogrevanaPovrsina, 0);
        $this->netoProstornina =
            (float)array_reduce($this->cone, fn($vsota, $cona) => $vsota + $cona->netoProstornina, 0);

        if ($this->povrsinaOvoja == 0.00 || $this->ogrevanaPovrsina == 0.00) {
            return;
        }

        foreach ($this->cone as $cona) {
            foreach ($cona->ovoj->transparentneKonstrukcije as $elementOvoja) {
                $this->transparentnaPovrsina += $elementOvoja->povrsina *
                    (1 - $elementOvoja->delezOkvirja) *
                    $elementOvoja->stevilo;
            }
        }

        $this->faktorOblike = round($this->povrsinaOvoja / $this->brutoProstornina, 3);
        $this->razmerjeTranspCelota = $this->transparentnaPovrsina / $this->povrsinaOvoja;

        foreach ($this->cone as $cona) {
            $this->specTransmisijskeIzgube += $cona->specTransmisijskeIzgube;
            $this->specVentilacijskeIzgube += $cona->specVentilacijskeIzgube;
            $this->skupnaEnergijaOgrevanje += $cona->skupnaEnergijaOgrevanje;
            $this->skupnaEnergijaHlajenje += $cona->skupnaEnergijaHlajenje;
            $this->skupnaEnergijaTSV += $cona->skupnaEnergijaTSV;
            $this->skupnaEnergijaNavlazevanje += $cona->skupnaEnergijaNavlazevanje;
            $this->skupnaEnergijaRazvlazevanje += $cona->skupnaEnergijaRazvlazevanje;
            $this->skupnaEnergijaRazsvetljava += $cona->skupnaEnergijaRazsvetljava;
        }

        $this->specKoeficientTransmisijskihIzgub = $this->specTransmisijskeIzgube / $this->povrsinaOvoja;
        $this->specLetnaToplota = $this->skupnaEnergijaOgrevanje / $this->ogrevanaPovrsina;
        $this->specLetniHlad = $this->skupnaEnergijaHlajenje / $this->ogrevanaPovrsina;
        $this->specEnergijaTSV = $this->skupnaEnergijaTSV / $this->ogrevanaPovrsina;
        $this->specEnergijaNavlazevanje = $this->skupnaEnergijaNavlazevanje / $this->ogrevanaPovrsina;
        $this->specEnergijaRazvlazevanje = $this->skupnaEnergijaRazvlazevanje / $this->ogrevanaPovrsina;

        $this->dovoljenaSpecLetnaToplota = 25 * $this->X_Hnd();
        $this->najvecjaSpecLetnaToplota = $this->dovoljenaSpecLetnaToplota * (1 + self::NAJVECJA_PREKORACITEV_QHND);

        $this->povprecnaLetnaTemp = $okolje->povprecnaLetnaTemp < 7 ? 7 :
            ($okolje->povprecnaLetnaTemp > 11 ? 11 : $okolje->povprecnaLetnaTemp);

        $faktorOblike = $this->faktorOblike < 0.2 ? 0.2 :
            ($this->faktorOblike > 1.2 ? 1.2 : $this->faktorOblike);

        $this->dovoljenSpecKoeficientTransmisijskihIzgub = 0.25 +
            $this->povprecnaLetnaTemp / 300 +
            0.04 / $faktorOblike +
            ($this->transparentnaPovrsina / $this->povrsinaOvoja) / 8;
    }

    /**
     * Glavna metoda za analizo TSS
     *
     * @return void
     */
    public function analizaTSS()
    {
        $utezenaDovedenaEnergijaOgrHlaTsv = 0;
        $skupnaPotrebnaElektricnaEnergijaOgrHlaTsv = 0;
        $koristnaToplotaOgrHlaTsv = [];
        $minUcinkovitostiSistemov = [];
        $conePoId = [];
        foreach ($this->cone as $cona) {
            $conePoId[(string)$cona->id] = $cona;
        }
        $faktorjiUjemanja = [];

        foreach ($this->sistemi as $sistem) {
            // PURES-3, 14. člen, 3. odstavek: oddaljeni sistem OVE z lastniškim ali solastniškim deležem
            // se upošteva le pri dokazovanju ROVEmin; E_Ptot,an zajema le energijo v, na, ob stavbi
            // ali v njeni neposredni bližini (TSG-1-004:2022, t. 9.2).
            if (($sistem->tss ?? null) == 'fotovoltaika' && ($sistem->lokacija ?? 'stavba') == 'oddaljen') {
                $skupine = [
                    (array)($sistem->energijaPoEnergentih ?? []),
                    (array)($sistem->proizvedenaEnergijaPoEnergentih ?? []),
                ];
                foreach ($skupine as $energijePoEnergentih) {
                    foreach ($energijePoEnergentih as $energent => $energija) {
                        $this->obnovljivaPrimarnaEnergijaOddaljeni +=
                            $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('ren');
                        $this->skupnaPrimarnaEnergijaOddaljeni +=
                            $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('tot');
                    }
                }
                continue;
            }

            // V kazalnik ηH,W,C,an se šteje koristna toplota za ogrevanje in pripravo TSV, in sicer
            // enkrat na stavbo - tudi kadar isti namen oskrbuje več sistemov. Kompresorsko hlajenje
            // v kazalnik ne sodi (TSG-1-004:2022, pojem 46; tabela 12 Priloge 1 pravilnika določa
            // meje po vrsti generatorja toplote).
            if (!empty($sistem->jeOgrevalniSistem) && (isset($sistem->ogrevanje) || isset($sistem->tsv))) {
                $idCone = (string)($sistem->idCone ?? '');
                $cona = $conePoId[$idCone] ?? null;
                if (isset($sistem->ogrevanje)) {
                    $koristnaToplotaOgrHlaTsv['ogrevanje'][$idCone] = $cona !== null ?
                        $cona->skupnaEnergijaOgrevanje : $this->skupnaEnergijaOgrevanje;
                }
                if (isset($sistem->tsv)) {
                    $koristnaToplotaOgrHlaTsv['tsv'][$idCone] = $cona !== null ?
                        $cona->skupnaEnergijaTSV : $this->skupnaEnergijaTSV;
                }
                if (!empty($sistem->potrebnaElektricnaEnergija)) {
                    $skupnaPotrebnaElektricnaEnergijaOgrHlaTsv += array_sum($sistem->potrebnaElektricnaEnergija);
                }
                // Imenovalec vzamem iz sistema, ker ta vsota ne vsebuje energije za hlajenje,
                // medtem ko energijaPoEnergentih zajema vse namene sistema skupaj.
                $utezenaDovedenaEnergijaOgrHlaTsv += (float)($sistem->utezenaDovedenaEnergijaOgrHlaTsv ?? 0);
                $minUcinkovitostiSistemov[] = (float)($sistem->minLetnaUcinkovitostOgrHlaTsv ?? 0);
            }

            // razčlenitev OHT po namenih (ogrevanje, hlajenje, TSV) se doda enkrat na sistem, ne za vsak energent
            $ohtRazclenjen = false;

            foreach ((array)$sistem->energijaPoEnergentih as $energent => $energija) {
                if ($energija > 0) {
                    // če je energija manjška kot nič pomeni, da je proizvedena in se je porabila v stavbi
                    $this->neutezenaDovedenaEnergija += $energija;
                    $this->utezenaDovedenaEnergija +=
                        $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('tsg');

                    $tss = $sistem->tss;
                    if ($tss == 'oht') {
                        if ($ohtRazclenjen) {
                            $tss = null;
                        } else {
                            $ohtRazclenjen = true;
                        }
                    }
                    if ($tss == 'oht') {
                        if (isset($sistem->ogrevanje)) {
                            foreach ((array)$sistem->ogrevanje->energijaPoEnergentih as $energentOgr => $energijaOgr) {
                                $this->energijaTSSPoEnergentih['ogrevanje'][$energentOgr] =
                                    ($this->energijaTSSPoEnergentih['ogrevanje'][$energentOgr] ?? 0) + $energijaOgr;
                            }
                        }
                        if (isset($sistem->hlajenje)) {
                            foreach ((array)$sistem->hlajenje->energijaPoEnergentih as $energentHl => $energijaHl) {
                                $this->energijaTSSPoEnergentih['hlajenje'][$energentHl] =
                                    ($this->energijaTSSPoEnergentih['hlajenje'][$energentHl] ?? 0) + $energijaHl;
                            }
                        }
                        if (isset($sistem->tsv)) {
                            foreach ((array)$sistem->tsv->energijaPoEnergentih as $energentTsv => $energijaTsv) {
                                $this->energijaTSSPoEnergentih['tsv'][$energentTsv] =
                                    ($this->energijaTSSPoEnergentih['tsv'][$energentTsv] ?? 0) + $energijaTsv;
                            }
                        }
                    } elseif ($tss !== null) {
                        $this->energijaTSSPoEnergentih[$tss][$energent] =
                            ($this->energijaTSSPoEnergentih[$tss][$energent] ?? 0) + $energija;
                    }
                } else {
                    if ($energent == TSSVrstaEnergenta::Elektrika->value) {
                        $this->skupnaProizvedenaPorabljenaElektricnaEnergija += $energija * -1;
                    }
                }

                $this->neobnovljivaPrimarnaEnergija +=
                    $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('nren');

                $this->obnovljivaPrimarnaEnergija +=
                    $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('ren');

                $this->skupnaPrimarnaEnergija +=
                    $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('tot');

                $this->izpustCO2 +=
                    $energija * TSSVrstaEnergenta::from($energent)->faktorIzpustaCO2();
            }

            if (isset($sistem->proizvedenaEnergijaPoEnergentih)) {
                foreach ((array)$sistem->proizvedenaEnergijaPoEnergentih as $energent => $energija) {
                    $this->neobnovljivaPrimarnaEnergija +=
                        $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('nren');

                    $this->obnovljivaPrimarnaEnergija +=
                        $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('ren');

                    $this->skupnaPrimarnaEnergija +=
                        $energija * TSSVrstaEnergenta::from($energent)->utezniFaktor('tot');

                    $this->izpustCO2 +=
                        $energija * TSSVrstaEnergenta::from($energent)->faktorIzpustaCO2();

                    $this->skupnaProizvedenaElektricnaEnergija += $energija;
                }
            }

            if (isset($sistem->oddanaEnergijaPoEnergentih)) {
                foreach ((array)$sistem->oddanaEnergijaPoEnergentih as $energent => $energija) {
                    // PURES-3, Priloga 1, tabela 13: oddana toplota 1,0; električna energija 1,0 do 1. 1. 2026
                    // in 0,8 od 1. 1. 2026 (leto iz datuma projekta); iz sistema z baterijami 1,0.
                    if ($energent == TSSVrstaEnergenta::Elektrika->value) {
                        $vrstaKexp = empty($sistem->vgrajenHranilnik) ? 'elektrika' : 'elektrikaSHranilnikom';
                    } else {
                        $vrstaKexp = 'toplota';
                    }
                    $kExp = $this->k_exp($vrstaKexp, $this->year);

                    $odbitek = $energija * $kExp * TSSVrstaEnergenta::from($energent)->utezniFaktor('tot');
                    $this->skupnaPrimarnaEnergija -= $odbitek;
                    $this->odstetaOddanaPrimarnaEnergija += $odbitek;

                    $this->izpustCO2 -= $energija * TSSVrstaEnergenta::from($energent)->faktorIzpustaCO2();

                    if ($energent == TSSVrstaEnergenta::Elektrika->value) {
                        $this->skupnaOddanaElektricnaEnergija += $energija;
                        $this->utezenaOddanaElektricnaEnergija += $kExp * $energija;
                    }
                }
            }

            if (isset($sistem->faktorUjemanja)) {
                $faktorjiUjemanja[] = array_sum($sistem->faktorUjemanja) / count($sistem->faktorUjemanja);
            }
        }

        if (count($faktorjiUjemanja) > 0) {
            $this->faktorUjemanja = array_sum($faktorjiUjemanja) / count($faktorjiUjemanja);
        }

        // Povprečje je uteženo s koristno toploto (razmerje vsot), ne aritmetično povprečje
        // učinkovitosti posameznih sistemov.
        $skupnaDovedenaEnergijaOgrHlaTsv = 0;
        foreach ($koristnaToplotaOgrHlaTsv as $toplotaPoConah) {
            $skupnaDovedenaEnergijaOgrHlaTsv += array_sum($toplotaPoConah);
        }

        if ($utezenaDovedenaEnergijaOgrHlaTsv > 0) {
            $this->letnaUcinkovitostOgrHlaTsv =
                $skupnaDovedenaEnergijaOgrHlaTsv / $utezenaDovedenaEnergijaOgrHlaTsv;
        }

        if (count($minUcinkovitostiSistemov) > 0) {
            $this->minLetnaUcinkovitostOgrHlaTsv = max($minUcinkovitostiSistemov);
        }

        // korak A (TSG 9.2 (2)): vsa dovedena ter v, na, ob stavbi ali v bližini proizvedena energija,
        // brez odbitka oddanih energentov (ta se upošteva le v koraku B za E_Ptot,an)
        $this->skupnaPrimarnaEnergijaKorakA = $this->skupnaPrimarnaEnergija + $this->odstetaOddanaPrimarnaEnergija;

        if ($this->skupnaPrimarnaEnergija == 0.0 && $this->skupnaPrimarnaEnergijaKorakA == 0.0) {
            return;
        }

        $skupnaZaROVE = $this->skupnaPrimarnaEnergijaKorakA + $this->skupnaPrimarnaEnergijaOddaljeni;
        if ($skupnaZaROVE > 0) {
            $this->ROVE = ($this->obnovljivaPrimarnaEnergija + $this->obnovljivaPrimarnaEnergijaOddaljeni) /
                $skupnaZaROVE * 100;
        } else {
            $this->ROVE = 100;
        }
        if ($this->ROVE > 100) {
            $this->ROVE = 100;
        }

        $this->minROVE = 50 * $this->X_OVE($this->year);
        if ($this->ROVE < $this->minROVE) {
            //$this->minROVE = $this->minROVE / 2;
        }

        $this->specificnaPrimarnaEnergija =
            $this->skupnaPrimarnaEnergija / $this->ogrevanaPovrsina;
        $this->korigiranaSpecificnaPrimarnaEnergija =
            $this->specificnaPrimarnaEnergija * $this->Y_Hnd() * $this->Y_ROVE();
        $this->dovoljenaKorigiranaSpecificnaPrimarnaEnergija =
            75 * $this->X_p($this->year) * $this->X_s();
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $stavba = parent::export();

        $reflect = new \ReflectionClass(ManjzahtevnaStavba::class);
        $props = $reflect->getProperties(\ReflectionProperty::IS_PUBLIC);
        foreach ($props as $prop) {
            // cone in sistemi se že hranijo v cone.json oz. TSS/*.json, zato jih tu ne podvajamo
            if (in_array($prop->getName(), ['cone', 'sistemi'], true)) {
                continue;
            }
            $stavba->{$prop->getName()} = $prop->getValue($this);
        }

        $stavba->X_Htr = $this->X_Htr();
        $stavba->X_Hnd = $this->X_Hnd();
        $stavba->X_s = $this->X_s();
        $stavba->Y_Hnd = $this->Y_Hnd();
        $stavba->Y_ROVE = $this->Y_ROVE();
        $stavba->roveKompenzacijaDopustna = $this->roveKompenzacijaDopustna();
        $stavba->prekoracitevQHndDopustna = $this->prekoracitevQHndDopustna();

        $stavba->X_OVE = $this->X_OVE($this->year);
        $stavba->X_p = $this->X_p($this->year);

        // k_exp za oddano električno energijo: tehtano po sistemih (z/brez baterij),
        // brez oddaje pa vrednost po datumu projekta za sistem brez baterij
        $stavba->k_exp = $this->skupnaOddanaElektricnaEnergija > 0 ?
            $this->utezenaOddanaElektricnaEnergija / $this->skupnaOddanaElektricnaEnergija :
            $this->k_exp('elektrika', $this->year);

        return $stavba;
    }

    /**
     * tabela 4: 1. korekcijski faktor specifičnega koeficienta transmisijskih toplotnih izgub
     *
     * @return float
     */
    // phpcs:ignore
    public function X_Htr()
    {
        $ret = 1;
        if ($this->tip == VrstaGradnje::CelovitaObnova) {
            $ret = 1.2;
        } elseif ($this->javna) {
            $ret = 0.9;
        }

        return $ret;
    }

    /**
     * tabela 4: 2. korekcijski faktor potrebne toplote za ogrevanje stavbe
     *
     * @return float
     */
    // phpcs:ignore
    public function X_Hnd()
    {
        if ($this->tip == VrstaGradnje::CelovitaObnova) {
            if ($this->javna) {
                $ret = 1.25;
            } else {
                $ret = 1.4;
            }
        } else {
            if ($this->javna) {
                $ret = 0.9;
            } else {
                $ret = 1.0;
            }
        }

        return $ret;
    }

    /**
     * tabela 4: 3. korekcijski faktor dovoljene potrebne primarne energije za delovanje TSS glede na vrsto stavbe
     *
     * @return float
     */
    // phpcs:ignore
    public function X_s()
    {
        $ret = 1;
        if ($this->tip == VrstaGradnje::CelovitaObnova) {
            $ret = 1.2;
        } elseif ($this->javna) {
            $ret = 0.9;
        }

        return $ret;
    }

    /**
     * tabela 4: 4. kompenzacijski faktor primarne energije, potrebne za ogrevanje stavbe
     *
     * @return float
     */
    // phpcs:ignore
    public function Y_Hnd()
    {
        if ($this->tip == VrstaGradnje::CelovitaObnova) {
            if ($this->specLetnaToplota > $this->dovoljenaSpecLetnaToplota) {
                $ret = 1.2;
            } else {
                $ret = 1.0;
            }
        } else {
            // nove
            if ($this->specLetnaToplota > $this->dovoljenaSpecLetnaToplota) {
                $ret = 1.2;
            } else {
                $ret = 1.0;
            }
        }

        return $ret;
    }

    /**
     * tabela 4: 5. kompenzacijski faktor primarne energije
     *
     * @return float
     */
    // phpcs:ignore
    public function Y_ROVE()
    {
        $ret = 1;
        // Kompenzacija je po četrtem odstavku 14. člena pravilnika dopustna šele,
        // ko ROVE ni mogoče zagotoviti po drugem in tretjem odstavku istega člena.
        if ($this->ROVE < $this->minROVE && $this->roveNiMogoceZagotoviti) {
            $ret = 1.2;
        }
        if ($this->ROVE > 50 * $this->X_OVE(2026)) {
            $ret = 0.8;
        }

        return $ret;
    }

    /**
     * Četrti odstavek 14. člena pravilnika: pri uporabi kompenzacijskega faktorja
     * YROVE mora biti dosežen vsaj polovični zahtevani delež ROVEmin.
     *
     * @return bool
     */
    public function roveKompenzacijaDopustna()
    {
        return $this->ROVE >= $this->minROVE / 2;
    }

    /**
     * Šesti odstavek 11. člena pravilnika: kadar Q'H,nd,dov,kor,an ni mogoče izpolniti,
     * je dovoljena prekoračitev tega kazalnika največ 20 % (s kompenzacijskim faktorjem YH,nd).
     * Pri večji prekoračitvi kompenzacija ni dopustna in stavba zahtev ne izpolnjuje.
     *
     * @return bool
     */
    public function prekoracitevQHndDopustna(): bool
    {
        return $this->specLetnaToplota <= $this->najvecjaSpecLetnaToplota;
    }

    /**
     * 20. člen pravilnika
     * mejne vrednosti učinkovite rabe energije v prihodnjem obdobju
     *
     * @param int $year Current year
     * @return float
     */
    // phpcs:ignore
    public function X_OVE($year)
    {
        if ($this->javna) {
            if ($year > 2025) {
                $ret = 1.44;
            } else {
                $ret = 1.1;
            }
        } else {
            if ($year > 2025) {
                $ret = 1.3;
            } else {
                $ret = 1.0;
            }
        }

        return $ret;
    }

    /**
     * 20. člen pravilnika
     * mejne vrednosti učinkovite rabe energije v prihodnjem obdobju
     *
     * @param int $year Current year
     * @return float
     */
    // phpcs:ignore
    public function X_p($year)
    {
        if ($this->javna) {
            if ($year > 2025) {
                $ret = 0.72;
            } else {
                $ret = 0.9;
            }
        } else {
            if ($year > 2025) {
                $ret = 0.8;
            } else {
                $ret = 1.0;
            }
        }

        return $ret;
    }

    /**
     *  Kontrolni faktor na stavbi proizvedenega in oddanega energenta
     *
     * @param string $vrsta 'toplota', 'elektrika', 'elektrikaSHranilnikom'
     * @param int $year Current year
     * @return float
     */
    // phpcs:ignore
    public function k_exp($vrsta, $year)
    {
        if ($vrsta == 'elektrika') {
            if ($year > 2025) {
                $ret = 0.8;
            } else {
                $ret = 1;
            }
        } else {
            $ret = 1;
        }

        return $ret;
    }
}
