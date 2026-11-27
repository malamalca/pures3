<?php
declare(strict_types=1);

namespace App\Core;

use Michelf\MarkdownExtra;

/**
 * Tehnično poročilo (`podatki/tehnicnoPorocilo.md`) kot podatek.
 *
 * Poročilo se nikoli ne izvede kot PHP. Slike se v poročilu navedejo z imenom
 * datoteke v mapi `podatki/` projekta (`![Karta hrupa](karta1.png)` ali
 * `<img src="karta1.png">`); pot do datoteke, ki je odvisna od načina izrisa
 * (izvoz PDF iz ukazne vrstice ali spletni prikaz), določi jedro.
 */
final class TechnicalReport
{
    /**
     * Dovoljene končnice slik.
     */
    public const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp'];

    /**
     * Prebere poročilo; datoteke ni, vrne prazen niz.
     *
     * Starejša poročila s PHP oznakami za slike se pretvorijo v imena datotek
     * (glej fromLegacy()). Druga PHP koda se ne izvede: poročilo je zavrnjeno.
     *
     * @param string $filename Pot do `tehnicnoPorocilo.md`.
     * @return string
     * @throws \RuntimeException Datoteke ni mogoče prebrati ali vsebuje PHP kodo.
     */
    public static function read(string $filename): string
    {
        if (!is_file($filename)) {
            return '';
        }
        $text = file_get_contents($filename);
        if ($text === false) {
            throw new \RuntimeException(sprintf('Tehničnega poročila "%s" ni mogoče prebrati.', $filename));
        }
        $text = self::fromLegacy($text);
        if (str_contains($text, '<?')) {
            throw new \RuntimeException(sprintf(
                'Tehnično poročilo "%s" vsebuje PHP kodo, ki se ne izvaja. Slike navedite z imenom datoteke ' .
                'v mapi podatki, npr. ![Karta hrupa](karta1.png).',
                $filename
            ));
        }

        return $text;
    }

    /**
     * Pretvori PHP oznake starejših poročil v imena datotek.
     *
     * Pretvori le znane vzorce: glavo `<?php use App\Core\App; ?>`,
     * `<?= App::url('/project-image/{področje}/[{projekt}/]{datoteka}', true) ?>`
     * in `<?= App::projectUrl('{datoteka}', $projectId[, 'Področje']) ?>`.
     * Ostala koda ostane nespremenjena in jo read() zavrne.
     *
     * @param string $text Besedilo poročila.
     * @return string
     */
    public static function fromLegacy(string $text): string
    {
        $text = (string)preg_replace('/<\?php\s+use\s+App\\\\Core\\\\App;\s*\?>\r?\n?/', '', $text);
        $text = (string)preg_replace(
            '#<\?=\s*App::url\(\s*([\'"])/project-image/(?:[^/\'"]+/){1,2}([^/\'"]+)\1' .
                '\s*(?:,\s*(?:true|false)\s*)?\)\s*;?\s*\?>#i',
            '$2',
            $text
        );
        $text = (string)preg_replace(
            '#<\?=\s*App::projectUrl\(\s*([\'"])([^/\'"]+)\1\s*,\s*\$projectId' .
                '\s*(?:,\s*([\'"])\w+\3\s*)?\)\s*;?\s*\?>#',
            '$2',
            $text
        );

        return $text;
    }

    /**
     * Markdown poročila v HTML z razrešenimi slikami projekta.
     *
     * @param string $markdown Besedilo poročila (read()).
     * @param string $area Področje (`Hrup`, `Pures`).
     * @param string|null $projectId Id projekta; prazno pri lokalnem projektu.
     * @param bool $strict Neveljavna slika sproži izjemo (izvoz) namesto oznake v besedilu (spletni prikaz).
     * @return string
     */
    public static function render(string $markdown, string $area, ?string $projectId, bool $strict): string
    {
        $html = MarkdownExtra::defaultTransform($markdown);
        $folder = App::getProjectFolder($area, $projectId ?: null, 'podatki');
        $url = function (string $fileName) use ($area, $projectId): string {
            $path = '/project-image/' . $area . '/' . (empty($projectId) ? '' : $projectId . '/');

            return App::url($path . rawurlencode($fileName), true);
        };

        return self::resolveImages($html, $folder, $url, $strict);
    }

    /**
     * Zamenja `src` vsake slike z naslovom datoteke v mapi podatkov projekta.
     *
     * Dovoljeno je le golo ime datoteke z dovoljeno končnico, ki obstaja v
     * `$folder`. Absolutni naslovi, sheme (`http:`, `file:`, `data:`), poti z
     * mapami in `srcset` niso dovoljeni, da poročilo ne more naložiti tujih ali
     * lokalnih datotek zunaj projekta.
     *
     * @param string $html HTML poročila.
     * @param string $folder Mapa `podatki/` projekta.
     * @param callable(string): string $url Naslov za ime datoteke.
     * @param bool $strict Neveljavna slika sproži izjemo, sicer jo nadomesti oznaka.
     * @return string
     * @throws \InvalidArgumentException Neveljavna slika pri $strict.
     */
    public static function resolveImages(string $html, string $folder, callable $url, bool $strict): string
    {
        $root = realpath($folder);

        return (string)preg_replace_callback(
            '/<img\b[^>]*>/i',
            function (array $match) use ($root, $url, $strict): string {
                $tag = $match[0];
                $src = self::attribute($tag, 'src');
                $fileName = $src === null
                    ? ''
                    : rawurldecode(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (self::attribute($tag, 'srcset') !== null) {
                    $error = 'srcset ni dovoljen';
                } elseif (preg_match_all('/\ssrc\s*=/i', $tag) > 1) {
                    $error = 'več atributov src';
                } elseif ($fileName === '') {
                    $error = 'manjka src';
                } else {
                    $error = self::imageError($fileName, $root);
                }

                if ($error !== null) {
                    if ($strict) {
                        throw new \InvalidArgumentException(sprintf(
                            'Slika "%s" v tehničnem poročilu ni dovoljena: %s.',
                            $fileName,
                            $error
                        ));
                    }

                    return '<span class="slika-ni-na-voljo">[' .
                        htmlspecialchars($fileName . ': ' . $error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ']</span>';
                }

                $resolved = htmlspecialchars($url($fileName), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                // Event handlers (onerror, onload ...) would run script in the browser or the PDF engine.
                $tag = (string)preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+)/i', '', $tag);

                return (string)preg_replace(
                    '/\ssrc\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+)/i',
                    ' src="' . $resolved . '"',
                    $tag,
                    1
                );
            },
            $html
        );
    }

    /**
     * Razlog, zakaj ime ni dovoljena slika projekta, ali null.
     *
     * @param string $fileName Vrednost `src`.
     * @param string|false $root Realna pot mape podatkov.
     * @return string|null
     */
    private static function imageError(string $fileName, string|false $root): ?string
    {
        if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]*$/u', $fileName) || str_contains($fileName, '..')) {
            return 'dovoljeno je le ime datoteke v mapi podatki';
        }
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($extension, self::IMAGE_EXTENSIONS, true)) {
            return 'nepodprta vrsta datoteke';
        }
        if ($root === false) {
            return 'mapa podatki ne obstaja';
        }
        $path = realpath($root . DIRECTORY_SEPARATOR . $fileName);
        if ($path === false || !is_file($path) || dirname($path) !== $root) {
            return 'datoteke ni v mapi podatki';
        }

        return null;
    }

    /**
     * Vrednost atributa HTML oznake (brez dekodiranja) ali null.
     *
     * @param string $tag Oznaka.
     * @param string $name Ime atributa.
     * @return string|null
     */
    private static function attribute(string $tag, string $name): ?string
    {
        $pattern = '/\s' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>"\']+))/i';
        if (!preg_match($pattern, $tag, $m)) {
            return null;
        }
        foreach ([3, 2, 1] as $group) {
            if (isset($m[$group]) && $m[$group] !== '') {
                return $m[$group];
            }
        }

        return '';
    }
}
