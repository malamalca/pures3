<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

/**
 * Prenos vračljivih izgub sistema TSV v ogrevanje med ločenimi sistemi OHT iste cone.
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
     * Vrstni red izračuna: najprej sistemi samo za TSV, nato ostali; znotraj skupin ostane vrstni red vhoda.
     *
     * @param array<\stdClass> $sistemi Vhodni podatki sistemov OHT
     * @return array<\stdClass>
     */
    public static function vrstniRed(array $sistemi): array
    {
        $tsv = array_values(array_filter($sistemi, fn($s) => self::samoTSV($s)));
        $ostali = array_values(array_filter($sistemi, fn($s) => !self::samoTSV($s)));

        return array_merge($tsv, $ostali);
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
