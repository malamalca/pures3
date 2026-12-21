<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

use App\Lib\Calc;

class SplitHladilniOHTSistem extends OHTSistem
{
    public bool $jeOgrevalniSistem = false;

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
        if (!$config instanceof \stdClass) {
            throw new \InvalidArgumentException('Konfiguracija split sistema mora biti objekt.');
        }

        // postavim array hlajenja
        $config->hlajenje = new \stdClass();
        $config->hlajenje->generatorji = ['splitHlajenje'];

        // Sistem se v celoti opiše kot en generator (id »splitHlajenje«, nanj se sklicuje sklop hlajenja); id sistema ostane
        // tak, kot ga poda uporabnik (brez njega »splitHlajenje«), generator pa je kopija, da ne nastane krožna referenca.
        $generator = clone $config;
        $generator->id = 'splitHlajenje';
        $config->id ??= 'splitHlajenje';
        $config->generatorji = [$generator];

        parent::parseConfig($config);
    }

    /**
     * @inheritDoc
     */
    public function standardnaMoc($cona, $okolje): float
    {
        return $this->generatorji[0]->nazivnaMoc;
    }

    /**
     * @inheritDoc
     */
    public function steviloUrDelovanja($mesec, $cona, $okolje): float
    {
        return Calc::steviloDni($mesec) * self::urDelovanjaHlajenjaNaDan(
            $this->energijaHlajenjaZaGenerator($cona, $mesec),
            $mesec,
            $this->standardnaMoc($cona, $okolje)
        );
    }
}
