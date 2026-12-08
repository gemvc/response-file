# gemvc/response-file

File download and inline binary streaming HTTP response package for [GEMVC](https://gemvc.de), implementing [`gemvc/response-contracts`](https://github.com/gemvc/response-contracts).

- **Apache / Nginx PHP-FPM / FrankenPHP**: streams in 8 KB chunks without loading large files into memory.
- **OpenSwoole**: uses zero-copy `$response->sendfile($path)`.
- **Auto-Documentation**: implements `DocumentableResponseInterface` with `isBinary: true` and `Content-Disposition`.

## Installation

```bash
composer require gemvc/response-file
```

## Usage

```php
use Gemvc\Response\File\FileResponse;

public function invoice(): FileResponse
{
    return FileResponse::download('/storage/invoices/42.pdf', 'invoice-42.pdf', 'application/pdf');
}
```

## License

MIT
