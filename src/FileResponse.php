<?php

declare(strict_types=1);

namespace Gemvc\Response\File;

use Gemvc\Response\Contracts\DocumentableResponseInterface;
use Gemvc\Response\Contracts\ResponseDocSpec;
use Gemvc\Response\Contracts\ResponseInterface;

/**
 * Binary / file download & inline streaming HTTP response for GEMVC.
 *
 * - Classic SAPIs (Apache, Nginx PHP-FPM, FrankenPHP): streams in 8 KB chunks without loading large files into RAM.
 * - OpenSwoole: uses zero-copy `$response->sendfile($path)`.
 */
class FileResponse implements ResponseInterface, DocumentableResponseInterface
{
    private const CHUNK_SIZE = 8192;

    private string $filePath;
    private int $statusCode;
    /** @var array<string, string|list<string>> */
    private array $headers;

    /**
     * @param string $filePath Absolute or readable path to the file on disk
     * @param string|null $downloadName Filename presented to the client (defaults to basename)
     * @param 'attachment'|'inline' $disposition Content-Disposition mode
     * @param string|null $contentType Explicit MIME type (auto-detected via `finfo` if omitted)
     * @param int $statusCode HTTP status code
     * @param array<string, string|list<string>> $headers Additional headers
     */
    public function __construct(
        string $filePath,
        ?string $downloadName = null,
        string $disposition = 'attachment',
        ?string $contentType = null,
        int $statusCode = 200,
        array $headers = [],
    ) {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \InvalidArgumentException("File does not exist or is not readable: {$filePath}");
        }

        $this->filePath = $filePath;
        $this->statusCode = $statusCode;

        $resolvedMime = $contentType ?? self::detectMimeType($filePath);
        $safeName = self::sanitizeFilename($downloadName ?? basename($filePath));
        $fileSize = filesize($filePath);

        $baseHeaders = [
            'Content-Type' => $resolvedMime,
            'Content-Disposition' => sprintf('%s; filename="%s"', $disposition, $safeName),
        ];
        if (is_int($fileSize)) {
            $baseHeaders['Content-Length'] = (string) $fileSize;
        }

        $this->headers = array_merge($baseHeaders, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function download(string $filePath, ?string $downloadName = null, ?string $contentType = null, array $headers = []): self
    {
        return new self($filePath, $downloadName, 'attachment', $contentType, 200, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function inline(string $filePath, ?string $downloadName = null, ?string $contentType = null, array $headers = []): self
    {
        return new self($filePath, $downloadName, 'inline', $contentType, 200, $headers);
    }

    /**
     * @param string|list<string> $value
     */
    public function withHeader(string $name, string|array $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getContentType(): string
    {
        $ct = $this->headers['Content-Type'] ?? self::mediaType();
        return is_string($ct) ? $ct : self::mediaType();
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function show(): void
    {
        http_response_code($this->statusCode);
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    header("{$name}: {$single}", false);
                }
            } else {
                header("{$name}: {$value}", true);
            }
        }

        $handle = fopen($this->filePath, 'rb');
        if ($handle === false) {
            return;
        }

        try {
            while (!feof($handle)) {
                $chunk = fread($handle, self::CHUNK_SIZE);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            }
        } finally {
            fclose($handle);
        }
    }

    public function showSwoole(object $response): void
    {
        foreach ($this->headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $single) {
                    // @phpstan-ignore-next-line
                    $response->header($name, $single);
                }
            } else {
                // @phpstan-ignore-next-line
                $response->header($name, $value);
            }
        }
        // @phpstan-ignore-next-line
        $response->status($this->statusCode);
        // @phpstan-ignore-next-line
        $response->sendfile($this->filePath);
    }

    public static function mediaType(): string
    {
        return 'application/octet-stream';
    }

    public static function documentExample(mixed $example, int $statusCode = 200): ResponseDocSpec
    {
        $filename = 'download.bin';
        $mediaType = self::mediaType();
        if (is_array($example)) {
            if (isset($example['filename']) && is_string($example['filename']) && $example['filename'] !== '') {
                $filename = self::sanitizeFilename($example['filename']);
            }
            if (isset($example['content_type']) && is_string($example['content_type']) && $example['content_type'] !== '') {
                $mediaType = $example['content_type'];
            }
        }

        return new ResponseDocSpec(
            mediaType: $mediaType,
            syntaxHint: ResponseDocSpec::SYNTAX_BINARY,
            exampleBody: "Binary file stream ({$filename})",
            statusCode: $statusCode,
            headers: ['Content-Disposition' => "attachment; filename=\"{$filename}\""],
            isStreaming: false,
            isBinary: true,
        );
    }

    private static function detectMimeType(string $filePath): string
    {
        if (function_exists('mime_content_type')) {
            $detected = @mime_content_type($filePath);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }

        return self::mediaType();
    }

    private static function sanitizeFilename(string $filename): string
    {
        $clean = str_replace(["\r", "\n", '"', '\\', '/'], '_', $filename);
        return $clean !== '' ? $clean : 'download.bin';
    }
}
