<?php
declare(strict_types=1);

namespace App\Command\Hrup;

/** Vmesni JSON in oba dokumenta PDF ostanejo ločeni do uspeha vseh korakov. */
final class ObjavaRezultatov
{
    private string $zacasna;

    /**
     * @param string $root Mapa projekta s končnim ločilom
     */
    public function __construct(private string $root)
    {
        $this->zacasna = $root . '.hrup-' . bin2hex(random_bytes(8));
        if (!mkdir($this->zacasna)) {
            throw new \RuntimeException('Začasne mape izračuna ni mogoče ustvariti.');
        }
    }

    /**
     * @param string $ime Ime podmape
     * @return string
     */
    public function mapa(string $ime): string
    {
        return $this->zacasna . DS . $ime;
    }

    /**
     * Zamenjaj samo ustvarjene datoteke. Druge priloge in ročne datoteke ostanejo na mestu.
     *
     * @return void
     */
    public function objavi(): void
    {
        $prejsnje = [];
        $nove = [];
        try {
            foreach (['izracuni', 'izracuni' . DS . 'elementi', 'pdf'] as $mapa) {
                $vir = $this->mapa($mapa);
                if (!is_dir($vir)) {
                    continue;
                }
                $cilj = $this->root . $mapa;
                if (!is_dir($cilj) && !mkdir($cilj, 0777, true)) {
                    throw new \RuntimeException("Mape $cilj ni mogoče ustvariti.");
                }
                foreach (new \DirectoryIterator($vir) as $datoteka) {
                    if (!$datoteka->isFile()) {
                        continue;
                    }
                    $pot = $cilj . DS . $datoteka->getFilename();
                    if (is_dir($pot)) {
                        throw new \RuntimeException("Namesto datoteke $pot obstaja mapa.");
                    }
                    if (is_file($pot)) {
                        $kopija = $this->mapa('prejsnji-' . count($prejsnje));
                        if (!rename($pot, $kopija)) {
                            throw new \RuntimeException("Prejšnje datoteke $pot ni mogoče premakniti.");
                        }
                        $prejsnje[$pot] = $kopija;
                    }
                    if (!rename($datoteka->getPathname(), $pot)) {
                        throw new \RuntimeException("Datoteke $pot ni mogoče objaviti.");
                    }
                    $nove[] = $pot;
                }
            }
        } catch (\Throwable $e) {
            foreach (array_reverse($nove) as $pot) {
                unlink($pot);
            }
            foreach ($prejsnje as $pot => $kopija) {
                if (!rename($kopija, $pot)) {
                    throw new \RuntimeException("Varnostne kopije so v mapi $this->zacasna.", 0, $e);
                }
            }
            throw $e;
        }
        foreach ($prejsnje as $kopija) {
            unlink($kopija);
        }
    }

    /**
     * Ne briši morebitnih neobnovljenih varnostnih kopij.
     *
     * @return void
     */
    public function pocisti(): void
    {
        foreach (['izracuni' . DS . 'elementi', 'izracuni', 'pdf'] as $mapa) {
            $dir = $this->mapa($mapa);
            if (!is_dir($dir) || is_link($dir)) {
                continue;
            }
            foreach (new \DirectoryIterator($dir) as $datoteka) {
                if ($datoteka->isFile()) {
                    unlink($datoteka->getPathname());
                }
            }
            if (scandir($dir) === ['.', '..']) {
                rmdir($dir);
            }
        }
        if (scandir($this->zacasna) === ['.', '..']) {
            rmdir($this->zacasna);
        }
    }
}
