<?php
declare(strict_types=1);

namespace App\Test\Lib;

use App\Lib\Charts\Chart;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('gd')]
final class ChartTest extends TestCase
{
    public function testKonstantnaSerijaObPrazniSeriji(): void
    {
        $chart = new Chart([
            'category' => [0, 1, 2],
            'series' => [[null, null, null], [0, 0, 0]],
        ], ['seriesColor' => ['808080', 'ff00a0']]);

        $image = imagecreatefromstring($chart->draw());
        $this->assertInstanceOf(\GdImage::class, $image);
        $this->assertSame(0xff00a0, imagecolorat($image, 200, 285));
    }

    public function testBrezVrednosti(): void
    {
        $chart = new Chart(['category' => [0, 1], 'series' => [[null, null]]]);

        $this->expectException(\InvalidArgumentException::class);
        $chart->draw();
    }
}
