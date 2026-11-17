<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji;

use App\Calc\GF\TSS\TSSPorociloPodatek;

/**
 * Toplotna črpalka zrak/zrak za ogrevanje (toplozračni ogrevalni sistem na električno energijo)
 *
 * Model je enak toplotni črpalki zrak/voda (razdelitev potrebne energije po temperaturnih razredih
 * zunanjega zraka w-7, w2, w7 in w10), razlikuje se v ponoru toplote:
 * - ponor je zrak v coni, zato je θout = 20 °C in velja tabela relativnih moči za 20 °C,
 * - prilagoditveni faktor temperaturnega režima je fΔθ,TČ = 1 (režima razvoda ni),
 * - korekcije COP glede na končni prenosnik ni (ft,TČ = 1).
 */
class ToplotnaCrpalkaZrakZrak extends ToplotnaCrpalkaZrakVoda
{
    /**
     * θout – temperatura ponora toplote (zrak v coni) [°C]
     */
    public const TEMPERATURA_PONORA = 20;

    /**
     * Privzeta grelna števila po temperaturnih razredih za ponor 20 °C (SIST EN 15316-4-2).
     * Uporabijo se, kadar nazivni COP in grelna števila niso vnesena.
     */
    public const PRIVZETI_COP = [
        'w-7' => 3.4,
        'w2' => 3.9,
        'w7' => 4.6,
        'w10' => 4.8,
    ];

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

        parent::parseConfig($config);

        foreach (array_keys(self::PRIVZETI_COP) as $rezim) {
            if (isset($config->cop->$rezim)) {
                $this->cop[$rezim] = (float)$config->cop->$rezim;
            }
        }

        // brez vnesenega nazivnega COP veljajo tabelirane vrednosti za ponor 20 °C
        if (empty($this->cop) && empty($config->nazivniCOP)) {
            $this->cop = self::PRIVZETI_COP;
        }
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
        $this->preveriNamen($params['namen'] ?? 'ogrevanje');
        $this->preveriNazivnoMoc();

        parent::toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params);
    }

    /**
     * θout – ponor toplote toplotne črpalke zrak/zrak je zrak v coni
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param string $namen Namen (ogrevanje)
     * @return int
     */
    protected function temperaturaPonora($sistem, string $namen): int
    {
        return self::TEMPERATURA_PONORA;
    }

    /**
     * Toplotna črpalka zrak/zrak ni vezana na temperaturni režim razvoda, zato fΔθ,TČ = 1
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param string $namen Namen (ogrevanje)
     * @return float
     */
    protected function faktorDeltaTempTC($sistem, string $namen): float
    {
        return 1;
    }

    /**
     * Pri ponoru v zrak korekcije COP glede na končni prenosnik ni, zato ft,TČ = 1
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param string $namen Namen (ogrevanje)
     * @param float $faktorObremenitve Faktor obremenitve toplotne črpalke FC (del polne moči, 0 do 1)
     * @return float
     */
    protected function faktorCOPPrenosnika($sistem, string $namen, float $faktorObremenitve): float
    {
        return 1;
    }

    /**
     * Model velja samo za ogrevanje; za pripravo TSV in hlajenje tabeliranih vrednosti ni
     *
     * @param string $namen Namen (ogrevanje, tsv, hlajenje)
     * @return void
     * @throws \Exception Kadar generator ni uporabljen za ogrevanje
     */
    private function preveriNamen(string $namen): void
    {
        if ($namen != 'ogrevanje') {
            throw new \Exception(sprintf(
                'Toplotna črpalka zrak/zrak "%s" je namenjena samo ogrevanju, ne namenu "%s".',
                $this->id,
                $namen
            ));
        }
    }

    /**
     * Nazivna moč je podlaga za izračun relativnih moči in števila ur obratovanja po temperaturnih
     * razredih, zato brez nje izračuna ni mogoče izvesti
     *
     * @return void
     * @throws \Exception Kadar nazivna moč ni vnesena
     */
    private function preveriNazivnoMoc(): void
    {
        if ($this->nazivnaMoc <= 0) {
            throw new \Exception(sprintf(
                'Toplotna črpalka zrak/zrak "%s" nima vnesene nazivne moči.',
                $this->id
            ));
        }
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'ϑ<sub>out</sub>',
            'Temperatura ponora toplote (zrak v coni)',
            self::TEMPERATURA_PONORA,
            '°C'
        );

        foreach (array_keys(self::PRIVZETI_COP) as $rezim) {
            if (isset($this->cop[$rezim])) {
                $this->porociloPodatki[] = new TSSPorociloPodatek(
                    sprintf('COP<sub>%s</sub>', $rezim),
                    sprintf('Grelno število v temperaturnem razredu %s', $rezim),
                    $this->cop[$rezim],
                    '-'
                );
            }
        }

        return parent::export();
    }
}
