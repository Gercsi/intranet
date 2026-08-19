<?php

declare(strict_types=1);

namespace Intranet\Core\Http;

final class Request
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $files
     */
    public function __construct(
        private readonly string $method,
        private readonly string $path,
        private readonly array $headers = [],
        private readonly array $query = [],
        private readonly array $body = [],
        private readonly array $attributes = [],
        private readonly string $ipAddress = '',
        private readonly array $files = [],
    ) {
    }

    public static function fromGlobals(string $basePath = ''): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if ($basePath !== '' && str_starts_with($uriPath, $basePath)) {
            $uriPath = substr($uriPath, strlen($basePath)) ?: '/';
        }
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] = (string) $value;
            }
        }
        $body = $_POST;
        $contentType = $headers['content-type'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input') ?: '', true);
            $body = is_array($decoded) ? $decoded : [];
        }

        return new self($method, '/' . ltrim($uriPath, '/'), $headers, $_GET, $body, [], (string) ($_SERVER['REMOTE_ADDR'] ?? ''), $_FILES);
    }

    public function method(): string { return $this->method; }
    public function path(): string { return $this->path; }
    public function ipAddress(): string { return $this->ipAddress; }
    public function header(string $name, ?string $default = null): ?string { return $this->headers[strtolower($name)] ?? $default; }
    public function input(string $key, mixed $default = null): mixed { return $this->body[$key] ?? $this->query[$key] ?? $default; }
    /** @return array<string, mixed> */
    public function all(): array { return array_merge($this->query, $this->body); }
    public function attribute(string $key, mixed $default = null): mixed { return $this->attributes[$key] ?? $default; }

    /** @return list<UploadedFile> */
    public function uploadedFiles(string $key): array
    {
        $file = $this->files[$key] ?? null;
        if (!is_array($file) || !isset($file['name'], $file['tmp_name'], $file['size'], $file['error'])) {
            return [];
        }
        if (!is_array($file['name'])) {
            return [new UploadedFile((string) $file['name'], (string) $file['tmp_name'], (int) $file['size'], (int) $file['error'])];
        }
        $result = [];
        foreach ($file['name'] as $index => $name) {
            $result[] = new UploadedFile(
                (string) $name,
                (string) ($file['tmp_name'][$index] ?? ''),
                (int) ($file['size'][$index] ?? 0),
                (int) ($file['error'][$index] ?? UPLOAD_ERR_NO_FILE),
            );
        }
        return $result;
    }

    public function withAttribute(string $key, mixed $value): self
    {
        $attributes = $this->attributes;
        $attributes[$key] = $value;
        return new self($this->method, $this->path, $this->headers, $this->query, $this->body, $attributes, $this->ipAddress, $this->files);
    }
}
