<?php

namespace Tests\Feature;

use App\Console\Commands\CacheGameImages;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCase;

class CacheGameImagesCommandTest extends TestCase
{
    #[Test]
    public function it_reads_a_valid_image_response_stream_only_once(): void
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
            true
        );
        $bytes = $png . str_repeat("\0", 512);
        $response = new Response(200, ['Content-Type' => 'image/png'], $bytes);

        $method = new ReflectionMethod(CacheGameImages::class, 'validatedImageBytes');
        $result = $method->invoke(new CacheGameImages(), $response);

        $this->assertSame($bytes, $result);
        $this->assertSame('', $response->getBody()->getContents());
    }

    #[Test]
    public function it_exposes_the_missing_catalog_assets_filter(): void
    {
        $command = new CacheGameImages();

        $this->assertTrue($command->getDefinition()->hasOption('missing'));

        $method = new ReflectionMethod(CacheGameImages::class, 'missingCatalogTitleIdsQuery');
        $sql = $method->invoke($command)->toSql();

        $this->assertStringContainsString('`g`.`status` = ?', $sql);
        $this->assertStringContainsString('rows_with_image = 0 OR rows_with_banner = 0', $sql);
        $this->assertStringContainsString("REGEXP '^[0-9A-F]{16}$'", $sql);
    }
}
