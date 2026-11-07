<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Hranilniki;

use App\Lib\Calc;

class PosrednoOgrevanHranilnik extends Hranilnik
{
    public bool $istiProstorKotGrelnik;
    public bool $znotrajOvoja;

    /**
     * Nazivna moč polnilne črpalke P_p [W] (podatek proizvajalca); kadar ni podana, velja enačba (152).
     */
    public ?float $mocCrpalke = null;

    /**
     * Class Constructor
     *
     * @param \stdClass|string|null $config Configuration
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
        parent::parseConfig($config);

        if (is_string($config)) {
            $config = json_decode($config);
        }

        $this->istiProstorKotGrelnik = !empty($config->istiProstorKotGrelnik);
        $this->znotrajOvoja = !empty($config->znotrajOvoja);
        $this->mocCrpalke = isset($config->mocCrpalke) ? (float)$config->mocCrpalke : null;
    }

    /**
     * Polnjenje posredno ogrevanega hranilnika: električna energija črpalke in vračljivi deleži
     *
     * @param float $toplotaGeneratorja Toplota, ki jo generator odda hranilniku v mesecu [kWh]
     * @param float $nazivnaMocGeneratorja Nazivna moč generatorja [kW]
     * @return array{elektricnaEnergija: float, vracljivaVOgrevniMedij: float, vracljivaVZrak: float}
     */
    public function polnjenje(float $toplotaGeneratorja, float $nazivnaMocGeneratorja): array
    {
        // t - čas delovanja črpalke [h]
        // enačba 153
        $t_p = $toplotaGeneratorja * 1.1 / $nazivnaMocGeneratorja;

        // nazivna moč črpalke [W]. Podatek proizvajalca ali prevzeta vrednost
        // enačba 152
        $P_p = $this->mocCrpalke ?? 44 + 0.005 * pow($this->volumen, 1.43);

        // potrebna električna energija za pogon črpalke [kWh]
        // enačba 151
        $W_w_s_aux = 0.001 * $P_p * $t_p;

        return [
            'elektricnaEnergija' => $W_w_s_aux,
            // delež vrnjene energije v ogrevni medij (enačba 155)
            'vracljivaVOgrevniMedij' => $W_w_s_aux * 0.25,
            // delež vrnjene energije v okoliški zrak, če je črpalka v ogrevanem prostoru (coni) (enačba 156)
            'vracljivaVZrak' => $W_w_s_aux * 0.25 * ($this->znotrajOvoja ? 1 : 0),
        ];
    }

    /**
     * Analiza podsistema
     *
     * @param array $toplotneIzgube Toplotne izgube predhodnih TSS
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function analiza($toplotneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $this->toplotneIzgube($toplotneIzgube, $sistem, $cona, $okolje, $params);
    }

    /**
     * Izračun toplotnih izgub
     *
     * @param array $vneseneIzgube Vnešene izgube predhodnih TSS
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki cone
     * @param array $params Dodatni parametri za izračun
     * @return array
     */
    public function toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $namen = $params['namen'];

        $temperaturaOkolice = $this->znotrajOvoja ? $cona->notranjaTOgrevanje : 13;

        // f - vpliv cevne povezave med hranilnikom in grelnikom. Če sta
        // nameščena v istem prostoru, je fpovezava = 1,2. V nasprotnem primeru je fpovezava = 1,
        // toplotne izgube se izračunajo posebej po metodologiji opisani v poglavju 8.2.1.1. in
        // se prištejejo enačbi 122.
        $f_povezava = $this->istiProstorKotGrelnik ? 1.2 : 1;

        // q w,s,l - dnevne toplotne izgube hranilnika v stanju obratovalne pripravljenosti [kWh]. Podatek
        // proizvajalca ali enačba 123a ali 123b.
        if (isset($this->dnevneIzgube)) {
            // podatek proizvajalca (pri ΔT = 45 K)
            $dnevneIzgube = $this->dnevneIzgube;
        } elseif ($this->volumen > 1000) {
            $dnevneIzgube = 0.39 * pow($this->volumen, 0.35) + 0.5;
        } else {
            $dnevneIzgube = 0.8 + 0.02 * pow($this->volumen, 0.77);
        }

        foreach (array_keys(Calc::MESECI) as $mesec) {
            $stDni = Calc::steviloDni($mesec);

            $this->toplotneIzgube[$namen][$mesec] =
                $f_povezava * $dnevneIzgube * (50 - $temperaturaOkolice) / 45 * $stDni * $this->stevilo;

            $this->vracljiveIzgube[$namen][$mesec] = $this->znotrajOvoja ? $this->toplotneIzgube[$namen][$mesec] : 0;
        }

        return $this->toplotneIzgube;
    }
}
