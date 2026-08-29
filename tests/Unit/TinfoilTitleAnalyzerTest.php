<?php

namespace Tests\Unit;

use App\Services\TinfoilTitleAnalyzer;
use Tests\TestCase;

class TinfoilTitleAnalyzerTest extends TestCase
{
    public function test_it_parses_patch_build_and_cheat_data_from_tinfoil_html(): void
    {
        $html = <<<'HTML'
<!doctype html>
<html>
<body>
<div id="title">
    <h1 class="title">Example Game</h1>
    <ul class="row fields">
        <li><h4>ID</h4><div>010028600EBDA000</div></li>
        <li><h4>Version</h4><div>v4</div></li>
    </ul>
    <div>
        <h4>Patches</h4>
        <div>
            <table class="table">
                <tbody>
                    <tr><td>2025-06-10</td><td>v2</td></tr>
                    <tr><td>2025-09-30</td><td>v4</td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <div>
        <h4>Cheats</h4>
        <div>
            <table class="table">
                <tbody>
                    <tr>
                        <td>[Infinite HP]</td>
                        <td>v4</td>
                        <td>2025-10-01</td>
                        <td><ul class="cheat fixed"><li>04000000 12345678 D65F03C0</li></ul></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <div>
        <h2>Build ID's</h2>
        <div>
            <table class="fixed table">
                <tbody>
                    <tr><td>635FE25C7CB69847F41B49F19CD9AA8942BF1B50000000000000000000000000</td><td>v4</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
HTML;

        $service = app(TinfoilTitleAnalyzer::class);
        $result = $service->parseHtml($html, '010028600EBDA000', 'https://tinfoil.media/Title/010028600EBDA000');

        $this->assertTrue($result['ok']);
        $this->assertSame('Example Game', $result['title']);
        $this->assertSame('v4', $result['fields']['version'] ?? null);
        $this->assertCount(2, $result['patches']);
        $this->assertCount(1, $result['build_ids']);
        $this->assertCount(1, $result['cheats']);
        $this->assertSame('635FE25C7CB69847F41B49F19CD9AA8942BF1B50000000000000000000000000', $result['cheats'][0]['build_id']);
        $this->assertSame('635FE25C7CB69847', $result['cheats'][0]['build_id_short']);
    }
}
