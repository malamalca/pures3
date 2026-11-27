<?php
declare(strict_types=1);

namespace App\Test\Core;

use App\Core\TechnicalReport;
use Michelf\MarkdownExtra;
use PHPUnit\Framework\TestCase;

class TechnicalReportTest extends TestCase
{
    /**
     * Začasna mapa projekta z mapo podatki
     *
     * @var string
     */
    private string $project = '';

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->project = TMP . 'technicalreport-' . uniqid() . DS;
        mkdir($this->project . 'podatki', 0777, true);
        mkdir($this->project . 'podatki' . DS . 'slike');
        file_put_contents($this->project . 'podatki' . DS . 'karta1.png', 'png');
        file_put_contents($this->project . 'podatki' . DS . 'tloris pritličja.jpg', 'jpg');
        file_put_contents($this->project . 'podatki' . DS . 'slike' . DS . 'detajl.png', 'png');
        file_put_contents($this->project . 'podatki' . DS . 'opis.txt', 'txt');
        file_put_contents($this->project . 'skrivno.png', 'png');
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->removeFolder($this->project);
        parent::tearDown();
    }

    /**
     * Rekurzivno odstrani začasno mapo
     *
     * @param string $folder Mapa
     * @return void
     */
    private function removeFolder(string $folder): void
    {
        if (!is_dir($folder)) {
            return;
        }
        foreach ((array)scandir($folder) as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $folder . DS . $item;
            is_dir($path) ? $this->removeFolder($path) : unlink($path);
        }
        rmdir($folder);
    }

    /**
     * Razreši slike s poskusnim naslovom `slika:{ime}`
     *
     * @param string $html HTML
     * @param bool $strict Strogo preverjanje
     * @return string
     */
    private function resolve(string $html, bool $strict = false): string
    {
        return TechnicalReport::resolveImages(
            $html,
            $this->project . 'podatki',
            fn(string $fileName): string => 'slika:' . $fileName,
            $strict
        );
    }

    /**
     * Starejše oznake slik postanejo imena datotek, glava `use` izgine
     *
     * @return void
     */
    public function testFromLegacyConvertsImageTags(): void
    {
        $text = "<?php\n    use App\\Core\\App;\n?>\n# Poročilo\n\n" .
            "<img src=\"<?= App::url('/project-image/hrup/karta1.png', true) ?>\" width=\"420\">\n" .
            "<img src=\"<?= App::url('/project-image/pures/P1/foto.jpg', true) ?>\">\n" .
            "<img src=\"<?= App::projectUrl('TestniPrimer.png', \$projectId) ?>\">\n";

        $result = TechnicalReport::fromLegacy($text);

        $this->assertStringNotContainsString('<?', $result);
        $this->assertStringStartsWith('# Poročilo', $result);
        $this->assertStringContainsString('<img src="karta1.png" width="420">', $result);
        $this->assertStringContainsString('<img src="foto.jpg">', $result);
        $this->assertStringContainsString('<img src="TestniPrimer.png">', $result);
    }

    /**
     * Poročilo se prebere kot podatek: PHP koda se ne izvede, ampak je poročilo zavrnjeno
     *
     * @return void
     */
    public function testReadRejectsOtherPhpCode(): void
    {
        $file = $this->project . 'podatki' . DS . 'tehnicnoPorocilo.md';
        file_put_contents($file, "# Poročilo\n<?php file_put_contents('" . addslashes($this->project) . "pwn', 'x'); ?>\n");

        try {
            TechnicalReport::read($file);
            $this->fail('Poročilo s PHP kodo mora biti zavrnjeno.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('PHP kodo', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->project . 'pwn');
    }

    /**
     * Brez datoteke je poročilo prazno; starejše poročilo se prebere pretvorjeno
     *
     * @return void
     */
    public function testReadMissingAndLegacyReport(): void
    {
        $file = $this->project . 'podatki' . DS . 'tehnicnoPorocilo.md';
        $this->assertSame('', TechnicalReport::read($file));

        file_put_contents($file, "<?php\nuse App\\Core\\App;\n?>\n![Karta](<?= App::url('/project-image/hrup/karta1.png', true) ?>)\n");
        $this->assertSame("![Karta](karta1.png)\n", TechnicalReport::read($file));
    }

    /**
     * Ime datoteke iz Markdowna in HTML se razreši; ime s presledkom tudi
     *
     * @return void
     */
    public function testResolvesProjectImages(): void
    {
        $html = MarkdownExtra::defaultTransform(
            "![Karta hrupa](karta1.png)\n\n<img src='tloris%20pritličja.jpg' alt=\"Tloris\" width=\"300\">\n"
        );

        $result = $this->resolve($html, true);

        $this->assertStringContainsString('src="slika:karta1.png"', $result);
        $this->assertStringContainsString('alt="Karta hrupa"', $result);
        $this->assertStringContainsString('src="slika:tloris pritličja.jpg"', $result);
        $this->assertStringContainsString('width="300"', $result);
    }

    /**
     * Naslovi zunaj mape podatki niso dovoljeni
     *
     * @return array<string, array{0: string}>
     */
    public static function rejectedSources(): array
    {
        return [
            'nadrejena mapa' => ['../skrivno.png'],
            'podmapa' => ['slike/detajl.png'],
            'absolutna pot' => ['/etc/passwd.png'],
            'windows pot' => ['C:\\Windows\\win.png'],
            'http' => ['http://example.com/a.png'],
            'file' => ['file:///etc/a.png'],
            'data' => ['data:image/png;base64,AAAA'],
            'kodirana nadrejena mapa' => ['%2e%2e%2fskrivno.png'],
            'neobstoječa' => ['ni.png'],
            'ni slika' => ['opis.txt'],
            'prazen' => [''],
        ];
    }

    /**
     * Neveljaven naslov ustavi strog izris
     *
     * @dataProvider rejectedSources
     * @param string $src Naslov slike
     * @return void
     */
    public function testRejectsSourcesOutsideProjectData(string $src): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolve('<p><img src="' . $src . '" alt="x"></p>', true);
    }

    /**
     * Pri spletnem prikazu neveljavno sliko nadomesti ubežana oznaka
     *
     * @return void
     */
    public function testLenientModeShowsEscapedPlaceholder(): void
    {
        $result = $this->resolve('<p><img src="http://example.com/<b>x.png" alt="x"></p>');

        $this->assertStringNotContainsString('<img', $result);
        $this->assertStringNotContainsString('<b>', $result);
        $this->assertStringContainsString('class="slika-ni-na-voljo"', $result);
    }

    /**
     * Drugi atribut src bi obšel preverjanje prvega
     *
     * @return void
     */
    public function testDuplicateSrcIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolve('<img src="karta1.png" src="http://example.com/a.png">', true);
    }

    /**
     * Atributi dogodkov se odstranijo z dovoljene slike
     *
     * @return void
     */
    public function testEventHandlersAreRemoved(): void
    {
        $result = $this->resolve('<img src="karta1.png" onerror="alert(1)" ONLOAD=x alt="ok">', true);

        $this->assertStringNotContainsStringIgnoringCase('onerror', $result);
        $this->assertStringNotContainsStringIgnoringCase('onload', $result);
        $this->assertStringContainsString('src="slika:karta1.png"', $result);
        $this->assertStringContainsString('alt="ok"', $result);
    }

    /**
     * Srcset ni dovoljen, ker bi naložil drug vir
     *
     * @return void
     */
    public function testSrcsetIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->resolve('<img src="karta1.png" srcset="http://example.com/a.png 2x">', true);
    }
}
