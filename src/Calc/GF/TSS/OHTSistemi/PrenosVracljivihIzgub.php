<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

/**
 * Prenos vračljivih izgub med sistemi TSV, ogrevanja in hlajenja iste cone.
 *
 * Vračljive izgube razvoda TSV znotraj toplotnega ovoja zmanjšajo potrebno toploto, ki jo mora dati sistem
 * ogrevanja cone (SIST EN 15316, Excel orodje PURES 3: VracljiveIzgubeW). Kadar sta TSV in ogrevanje v istem
 * sistemu, to naredi OHTSistem sam. Kadar sta ločena (npr. toplotna črpalka za ogrevanje in sanitarna toplotna
 * črpalka), se morajo izgube sistemov samo za TSV prenesti v sistem z ogrevanjem iste cone:
 * - sistemi samo s TSV se izračunajo pred ostalimi (vrstniRed),
 * - njihove vračljive izgube se seštejejo po conah,
 * - porabi jih prvi naslednji sistem z ogrevanjem v isti coni (nato so za cono porabljene).
 */
final class PrenosVracljivihIzgub
{
    /**
     * @var array<string, array> mesečne vračljive izgube po conah [kWh]
     */
    private array $poConah = [];

    /**
     * @var array<string, array> Dobitki iz že izračunanih sistemov ogrevanja in njihove TSV.
     */
    private array $zaHlajenje = [];

    /**
     * Ogrevanje zmanjša porabo zaradi dobitkov TSV, pri hlajenju pa isti dobitki ostanejo v coni.
     * Po ogrevanju je v vracljiveIzgubeVCono že zajeta tudi prejeta toplota TSV.
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Sistem v obravnavani coni
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @return void
     */
    public function analiziraj(OHTSistem $sistem, \stdClass $cona, \stdClass $okolje): void
    {
        $id = $cona->id;
        $sistem->prejeteVracljiveIzgubeVOgrevanje = $this->zaSistem($id);
        $sistem->prejeteVracljiveIzgubeVHlajenje = $this->zaHlajenje[$id] ?? [];
        $sistem->analiza($cona, $okolje);
        $this->poSistemu($id, isset($sistem->ogrevanje), $sistem->vracljiveIzgubeVOgrevanje);

        if (isset($sistem->hlajenje)) {
            $this->zaHlajenje[$id] = [];
        } elseif (isset($sistem->ogrevanje)) {
            $this->zaHlajenje[$id] = array_sum_values(
                $sistem->prejeteVracljiveIzgubeVHlajenje,
                $sistem->ogrevanje->vracljiveIzgubeVCono
            );
        }
    }

    /**
     * Ali je sistem samo za pripravo TSV (brez ogrevanja)
     *
     * @param \stdClass $sistem Vhodni podatki sistema OHT
     * @return bool
     */
    public static function samoTSV(\stdClass $sistem): bool
    {
        return !empty($sistem->tsv) && empty($sistem->ogrevanje);
    }

    /**
     * Najprej TSV, nato ogrevanje, nazadnje ločeno hlajenje. Vrstni red znotraj skupin ostane enak.
     *
     * @param array<\stdClass> $sistemi Vhodni podatki sistemov OHT
     * @return array<\stdClass>
     */
    public static function vrstniRed(array $sistemi): array
    {
        $tsv = array_values(array_filter($sistemi, fn($s) => self::samoTSV($s)));
        $ogrevanje = array_filter($sistemi, fn($s) => !empty($s->ogrevanje));
        $ostali = array_filter($sistemi, fn($s) => empty($s->ogrevanje) && empty($s->tsv));

        return array_merge($tsv, $ogrevanje, $ostali);
    }

    /**
     * Vračljive izgube, ki jih prejme sistem v coni
     *
     * @param string $idCone Šifra cone
     * @return array
     */
    public function zaSistem(string $idCone): array
    {
        return $this->poConah[$idCone] ?? [];
    }

    /**
     * Stanje po izračunu sistema
     *
     * @param string $idCone Šifra cone
     * @param bool $imaOgrevanje Sistem ima ogrevanje (izgube porabi)
     * @param array $izgube Vračljive izgube sistema po izračunu (prejete in lastne izgube TSV)
     * @return void
     */
    public function poSistemu(string $idCone, bool $imaOgrevanje, array $izgube): void
    {
        $this->poConah[$idCone] = $imaOgrevanje ? [] : $izgube;
    }
}
