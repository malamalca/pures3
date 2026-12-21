<?php
declare(strict_types=1);

namespace App\Command\Pures;

use App\Calc\GF\Cone\Cona;
use App\Calc\GF\TSS\FotonapetostniSistemi\FotonapetostniSistem;
use App\Calc\GF\TSS\OHTSistemi\PrenosVracljivihIzgub;
use App\Calc\GF\TSS\Razsvetljava\Razsvetljava;
use App\Calc\GF\TSS\SistemOHTFactory;
use App\Calc\GF\TSS\SistemPrezracevanjaFactory;
use App\Core\App;
use App\Core\Command;

class IzracunTSS extends Command
{
    /**
     * Command run routine
     *
     * @param string|null $projectId Project id.
     * @param array|null $args Additional arguments
     * @return void
     */
    public function run($projectId = null, ...$args)
    {
        parent::run();

        /** @var \stdClass $splosniPodatki */
        $splosniPodatki = App::loadProjectData('Pures', $projectId, 'splosniPodatki');

        // leto projekta (zadnje 4 številke datuma), uporabljeno za referenčni svetlobni izkoristek (hL)
        $letoNiz = substr(trim((string)($splosniPodatki->datum ?? '')), -4);
        $letoProjekta = (int)$letoNiz;
        if (!ctype_digit($letoNiz) || $letoProjekta < 2000 || $letoProjekta > 2100) {
            throw new \Exception(sprintf(
                'Iz datuma projekta "%s" ni mogoče določiti veljavnega leta (zadnje 4 številke).',
                $splosniPodatki->datum ?? ''
            ));
        }

        /** @var \stdClass $okolje */
        $okolje = App::loadProjectCalculation('Pures', $projectId, 'okolje');

        /** @var array $cone */
        $cone = App::loadProjectCalculation('Pures', $projectId, 'cone');

        $referencneCone = [];
        if ($splosniPodatki->stavba->vrsta == 'zahtevna') {
            /** @var array $cone */
            $referencneCone = App::loadProjectCalculation('Pures', $projectId, 'Ref' . DS . 'cone');
        }

        $elektrikaPoConah = [];
        $elektrikaPoReferencnihConah = [];

        ///////////////////////////////////////////////////////////////////////////////////////////////////////////////
        $TSSSistemiPrezracevanja = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'prezracevanje') ?? [];
        $TSSSistemiPrezracevanjaOut = [];
        $TSSReferencniSistemiPrezracevanjaOut = [];
        if (count($TSSSistemiPrezracevanja) > 0) {
            if (!$this->validateSchema(json: $TSSSistemiPrezracevanja, schema: 'prezracevanje', area: 'Pures')) {
                throw new \Exception('Napake v opisu TSS Prezračevanje.');
            }
            foreach ($TSSSistemiPrezracevanja as $sistem) {
                $cona = array_first_callback($cone, fn($cona) => $cona->id == $sistem->idCone);
                if (!$cona) {
                    throw new \Exception(sprintf('TSS Prezračevanje: Cona "%s" ne obstaja.', $sistem->idCone));
                }
                $prezracevalniSistem = SistemPrezracevanjaFactory::create($sistem->vrsta, $sistem);
                $prezracevalniSistem->analiza([], $cona, $okolje);

                $elektrikaPoConah[$sistem->idCone] =
                    array_sum_values($elektrikaPoConah[$sistem->idCone], $prezracevalniSistem->potrebnaEnergija);

                $TSSSistemiPrezracevanjaOut[] = $prezracevalniSistem->export();
            }
            // za referenčno stavbo
            if ($splosniPodatki->stavba->vrsta == 'zahtevna') {
                foreach ($referencneCone as $cona) {
                    $conaClass = new Cona(null, $cona, ['leto' => $letoProjekta]);
                    $refSistemi = $conaClass->referencniTSS('prezracevanje');
                    foreach ($refSistemi as $refSistem) {
                        $referencniPrezracevalniSistem =
                            SistemPrezracevanjaFactory::create($refSistem->vrsta, $refSistem, true);
                        $referencniPrezracevalniSistem->analiza([], $cona, $okolje);

                        $elektrikaPoReferencnihConah[$refSistem->idCone] = array_sum_values(
                            $elektrikaPoReferencnihConah[$refSistem->idCone],
                            $referencniPrezracevalniSistem->potrebnaEnergija
                        );

                        $TSSReferencniSistemiPrezracevanjaOut[] = $referencniPrezracevalniSistem->export();
                    }
                }
            }
        }

        ///////////////////////////////////////////////////////////////////////////////////////////////////////////////
        $TSSSistemiRazsvetljava = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'razsvetljava') ?? [];
        $TSSSistemiRazsvetljavaOut = [];
        $TSSReferencniSistemiRazsvetljavaOut = [];
        if (count($TSSSistemiRazsvetljava) > 0) {
            if (!$this->validateSchema(json: $TSSSistemiRazsvetljava, schema: 'razsvetljava', area: 'Pures')) {
                throw new \Exception('Napake v opisu TSS Razsvetljava.');
            }
            foreach ($TSSSistemiRazsvetljava as $sistem) {
                $cona = array_first_callback($cone, fn($cona) => $cona->id == $sistem->idCone);
                if (!$cona) {
                    throw new \Exception('TSS Razsvetljava: Cona ne obstaja.');
                }

                $razsvetljava = new Razsvetljava($sistem);
                $razsvetljava->analiza([], $cona, $okolje);

                $elektrikaPoConah[$sistem->idCone] =
                    array_sum_values($elektrikaPoConah[$sistem->idCone], $razsvetljava->potrebnaEnergija);

                $TSSSistemiRazsvetljavaOut[] = $razsvetljava->export();
            }
            // za referenčno stavbo
            if ($splosniPodatki->stavba->vrsta == 'zahtevna') {
                foreach ($referencneCone as $cona) {
                    $conaClass = new Cona(null, $cona, ['leto' => $letoProjekta]);
                    $refSistemi = $conaClass->referencniTSS('razsvetljava');
                    foreach ($refSistemi as $refSistem) {
                        $referencnaRazsvetljava = new Razsvetljava($refSistem, true);
                        $referencnaRazsvetljava->analiza([], $cona, $okolje);
                        $elektrikaPoReferencnihConah[$cona->id] = array_sum_values(
                            $elektrikaPoReferencnihConah[$cona->id],
                            $referencnaRazsvetljava->potrebnaEnergija
                        );
                        $TSSReferencniSistemiRazsvetljavaOut[] = $referencnaRazsvetljava->export();
                    }
                }
            }
        }

        ///////////////////////////////////////////////////////////////////////////////////////////////////////////////
        $TSSSistemiOHT = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'ogrevanje') ?? [];
        $TSSSistemiOHTOut = [];
        $TSSReferencniSistemiOHTOut = [];
        if (count($TSSSistemiOHT) > 0) {
            if (!$this->validateSchema(json: $TSSSistemiOHT, schema: 'ogrevanje', area: 'Pures')) {
                throw new \Exception('Napake v opisu TSS Ogrevanje, hlajenje in TSV.');
            }
            // vračljive izgube TSV se prenesejo v ogrevanje tudi med ločenimi sistemi iste cone
            $prenosIzgub = new PrenosVracljivihIzgub();
            foreach (PrenosVracljivihIzgub::vrstniRed($TSSSistemiOHT) as $sistem) {
                $cona = array_first_callback($cone, fn($cona) => $cona->id == $sistem->idCone);
                if (!$cona) {
                    throw new \Exception('TSS OHT: Cona ne obstaja.');
                }

                $sistemOHT = SistemOHTFactory::create($sistem->vrsta, $sistem);
                if (!$sistemOHT) {
                    throw new \Exception(sprintf('TSS OHT: Sistem "%s" ne obstaja.', $sistem->id));
                }

                $sistemOHT->prejeteVracljiveIzgubeVOgrevanje = $prenosIzgub->zaSistem($sistem->idCone);
                $sistemOHT->analiza($cona, $okolje);

                $prenosIzgub->poSistemu(
                    $sistem->idCone,
                    !empty($sistem->ogrevanje),
                    $sistemOHT->vracljiveIzgubeVOgrevanje
                );

                // brez odvedene toplote hlajenja, ki ni električna energija (OHTSistem::$energijaZaFotovoltaiko)
                $elektrikaPoConah[$sistemOHT->idCone] = array_sum_values(
                    $elektrikaPoConah[$sistemOHT->idCone],
                    $sistemOHT->energijaZaFotovoltaiko
                );

                $TSSSistemiOHTOut[array_search($sistem, $TSSSistemiOHT, true)] = $sistemOHT->export();
            }
            // izhod v vrstnem redu vhoda
            ksort($TSSSistemiOHTOut);
            $TSSSistemiOHTOut = array_values($TSSSistemiOHTOut);

            // za referenčno stavbo
            if ($splosniPodatki->stavba->vrsta == 'zahtevna') {
                foreach ($referencneCone as $cona) {
                    $prenosRefIzgub = new PrenosVracljivihIzgub();

                    $conaClass = new Cona(null, $cona, ['leto' => $letoProjekta]);
                    $refTSSSistemiOHT = $conaClass->referencniTSS('OHT');

                    foreach (PrenosVracljivihIzgub::vrstniRed($refTSSSistemiOHT) as $refSistemOHT) {
                        $referencniSistemOHT = SistemOHTFactory::create($refSistemOHT->vrsta, $refSistemOHT, true);

                        $referencniSistemOHT->prejeteVracljiveIzgubeVOgrevanje = $prenosRefIzgub->zaSistem($cona->id);
                        $referencniSistemOHT->analiza($cona, $okolje);
                        $prenosRefIzgub->poSistemu(
                            $cona->id,
                            !empty($refSistemOHT->ogrevanje),
                            $referencniSistemOHT->vracljiveIzgubeVOgrevanje
                        );

                        $elektrikaPoReferencnihConah[$refSistemOHT->idCone] = array_sum_values(
                            $elektrikaPoReferencnihConah[$refSistemOHT->idCone],
                            $referencniSistemOHT->energijaZaFotovoltaiko
                        );

                        $TSSReferencniSistemiOHTOut[] = $referencniSistemOHT->export();
                    }
                }
            }
        }

        ///////////////////////////////////////////////////////////////////////////////////////////////////////////////
        $TSSFotonapetostniSistemi = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'fotovoltaika') ?? [];
        if ($TSSFotonapetostniSistemi && !$this->validateSchema($TSSFotonapetostniSistemi, 'fotovoltaika')) {
            return;
        }

        $refTSSFotonapetostniSistemi = [];
        if ($splosniPodatki->stavba->vrsta == 'zahtevna') {
            // Vsaka namembnost prispeva module glede na svojo površino. Breme je skupno.
            foreach ($referencneCone as $cona) {
                $conaClass = new Cona(null, $cona, ['leto' => $letoProjekta]);
                foreach ($conaClass->referencniTSS('fotovoltaika') as $refSistem) {
                    $refTSSFotonapetostniSistemi[] = $refSistem;
                }
            }
            usort($refTSSFotonapetostniSistemi, fn($a, $b) => strcmp($a->idCone, $b->idCone));
        }

        // Po uspešni analizi zapiši vse skupine, tudi prazne sezname po odstranitvi sistema.
        $skupine = [
            'prezracevanje' => [$TSSSistemiPrezracevanjaOut, $TSSReferencniSistemiPrezracevanjaOut],
            'razsvetljava' => [$TSSSistemiRazsvetljavaOut, $TSSReferencniSistemiRazsvetljavaOut],
            'ogrevanje' => [$TSSSistemiOHTOut, $TSSReferencniSistemiOHTOut],
            'fotovoltaika' => [
                $this->fotovoltaika($TSSFotonapetostniSistemi, $elektrikaPoConah, $okolje, false),
                $this->fotovoltaika($refTSSFotonapetostniSistemi, $elektrikaPoReferencnihConah, $okolje, true),
            ],
        ];
        foreach ($skupine as $ime => [$dejanski, $referencni]) {
            $pot = 'TSS' . DS . $ime;
            App::saveProjectCalculation('Pures', $projectId, $pot, $dejanski);
            if ($splosniPodatki->stavba->vrsta == 'zahtevna') {
                App::saveProjectCalculation('Pures', $projectId, 'Ref' . DS . $pot, $referencni);
            }
        }
    }

    /**
     * Za vsak fotonapetostni sistem upošteva preostalo porabo po predhodnih sistemih.
     *
     * @param array $sistemi Konfiguracije fotonapetostnih sistemov
     * @param array $elektrikaPoConah Mesečna poraba elektrike po conah
     * @param \stdClass $okolje Podatki okolja
     * @param bool $ref Ali gre za referenčno stavbo
     * @return \App\Calc\GF\TSS\FotonapetostniSistemi\FotonapetostniSistem[]
     */
    private function fotovoltaika(array $sistemi, array $elektrikaPoConah, \stdClass $okolje, bool $ref): array
    {
        $breme = array_fill(0, 12, 0.0);
        ksort($elektrikaPoConah);
        foreach ($elektrikaPoConah as $elektrika) {
            $breme = array_sum_values($breme, $elektrika);
        }

        $rezultati = [];
        foreach ($sistemi as $config) {
            $sistem = new FotonapetostniSistem($config, $ref);
            $sistem->analiza($breme, $okolje);
            $breme = FotonapetostniSistem::preostalaPotrebnaEnergija($breme, $sistem->porabljenaEnergija);
            $rezultati[] = $sistem;
        }

        return $rezultati;
    }
}
