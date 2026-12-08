<?php

declare(strict_types=1);

namespace Gemvc\Response\File\Tests\Unit;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;
use Gemvc\Response\File\FileResponse;
use PHPUnit\Framework\TestCase;

final class FileResponseTest extends TestCase
{
    private string $tempFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempFile = tempnam(sys_get_temp_dir(), 'gemvc_file_resp_') ?: sys_get_temp_dir() . '/gemvc_file_resp.txt';
        file_put_contents($this->tempFile, 'Hello GEMVC FileResponse!');
    }

    protected function tearDown(): void
    {
        if ($this->tempFile !== '' && is_file($this->tempFile)) {
            @unlink($this->tempFile);
        }
        parent::tearDown();
    }

    public function testDownloadHeadersAndSwooleSendfile(): void
    {
        $response = FileResponse::download($this->tempFile, 'report.txt', 'text/plain');

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertInstanceOf(DocumentableResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('text/plain', $response->getContentType());
        $this->assertSame('attachment; filename="report.txt"', $response->getHeaders()['Content-Disposition']);
        $this->assertSame('25', $response->getHeaders()['Content-Length']);

        $capture = new class {
            public int $status = 0;
            public string $sentFile = '';
            /** @var array<string, string> */
            public array $headers = [];
            public function header(string $k, string $v): void { $this->headers[$k] = $v; }
            public function status(int $c): void { $this->status = $c; }
            public function sendfile(string $path): void { $this->sentFile = $path; }
        };

        $response->showSwoole($capture);
        $this->assertSame(200, $capture->status);
        $this->assertSame($this->tempFile, $capture->sentFile);
    }

    public function testThrowsOnMissingFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FileResponse::download('/nonexistent/gemvc-file-12345.pdf');
    }

    public function testDocumentExampleMarksBinarySpec(): void
    {
        $spec = FileResponse::documentExample(['filename' => 'invoice.pdf', 'content_type' => 'application/pdf']);

        $this->assertSame('application/pdf', $spec->mediaType);
        $this->assertSame(ResponseDocSpec::SYNTAX_BINARY, $spec->syntaxHint);
        $this->assertTrue($spec->isBinary);
        $this->assertFalse($spec->isStreaming);
        $this->assertSame('attachment; filename="invoice.pdf"', $spec->headers['Content-Disposition']);
    }
}
