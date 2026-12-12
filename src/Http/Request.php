<?php

declare(strict_types=1);

namespace Devixa\License\Http;

use Devixa\License\Env;

final class Request
{
    public array $params = [];

    private ?array $json = null;

    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $files = [],
        public readonly string $remoteAddr = '127.0.0.1',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $k => $v) {
            if (str_starts_with($k, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = (string) $v;
            }
        }
        // Apache/CGI hides Authorization unless .htaccess passes it on (REDIRECT_ after a rewrite).
        if (! isset($headers['authorization']) && ! empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $k => $h) {
            if (isset($_SERVER[$k])) {
                $headers[$h] = (string) $_SERVER[$k];
            }
        }
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        // Hosts without rewrites: https://license.devixa.de/index.php/api/v1/activate works too.
        $path = preg_replace('#^/index\.php(?=/|$)#', '', $path) ?: '/';

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            '/'.trim(rawurldecode($path), '/'),
            $_GET,
            $_POST,
            $headers,
            (string) file_get_contents('php://input'),
            $_FILES,
            (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
        );
    }

    public function header(string $name, string $default = ''): string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** JSON body, or form fields. */
    public function input(string $key, mixed $default = null): mixed
    {
        if ($this->json === null) {
            $decoded = str_contains($this->header('content-type'), 'json') ? json_decode($this->body, true) : null;
            $this->json = is_array($decoded) ? $decoded : [];
        }

        return $this->json[$key] ?? $this->post[$key] ?? $default;
    }

    public function str(string $key, string $default = ''): string
    {
        $v = $this->input($key, $default);

        return is_scalar($v) ? trim((string) $v) : $default;
    }

    public function bearer(): string
    {
        $h = $this->header('authorization');

        return preg_match('/^Bearer\s+(\S+)$/i', $h, $m) ? $m[1] : '';
    }

    /** Client IP; X-Forwarded-For is trusted only from TRUSTED_PROXIES (e.g. "127.0.0.1"). */
    public function ip(): string
    {
        $trusted = array_filter(array_map('trim', explode(',', (string) Env::get('TRUSTED_PROXIES', ''))));
        if (in_array($this->remoteAddr, $trusted, true) && ($xff = $this->header('x-forwarded-for')) !== '') {
            return trim(explode(',', $xff)[0]);
        }

        return $this->remoteAddr;
    }
}
