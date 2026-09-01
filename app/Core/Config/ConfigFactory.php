<?php

declare(strict_types=1);

namespace Intranet\Core\Config;

final class ConfigFactory
{
    public static function fromEnvironment(string $basePath): Config
    {
        $env = static function (string $key, mixed $default = null): mixed {
            if (array_key_exists($key, $_ENV)) {
                return $_ENV[$key];
            }
            if (array_key_exists($key, $_SERVER)) {
                return $_SERVER[$key];
            }
            $processValue = getenv($key);
            return $processValue === false ? $default : $processValue;
        };
        $bool = static fn (mixed $value): bool => filter_var($value, FILTER_VALIDATE_BOOL);

        return new Config([
            'app' => [
                'base_path' => rtrim((string) $env('APP_BASE_PATH', ''), '/'),
                'base_dir' => $basePath,
                'debug' => $bool($env('APP_DEBUG', false)),
                'env' => (string) $env('APP_ENV', 'production'),
                'fallback_locale' => (string) $env('APP_FALLBACK_LOCALE', 'en'),
                'key' => (string) $env('APP_KEY', ''),
                'locale' => (string) $env('APP_LOCALE', 'hu'),
                'timezone' => (string) $env('APP_TIMEZONE', 'Europe/Budapest'),
                'url' => rtrim((string) $env('APP_URL', 'http://localhost'), '/'),
            ],
            'database' => [
                'charset' => (string) $env('DB_CHARSET', 'utf8mb4'),
                'database' => (string) $env('DB_DATABASE', ''),
                'host' => (string) $env('DB_HOST', '127.0.0.1'),
                'password' => (string) $env('DB_PASSWORD', ''),
                'port' => (int) $env('DB_PORT', 3306),
                'username' => (string) $env('DB_USERNAME', ''),
            ],
            'session' => [
                'absolute_lifetime' => (int) $env('SESSION_ABSOLUTE_LIFETIME_MINUTES', 720) * 60,
                'lifetime' => (int) $env('SESSION_LIFETIME_MINUTES', 120) * 60,
                'name' => (string) $env('SESSION_NAME', 'intranet_session'),
                'regenerate_interval' => (int) $env('SESSION_REGENERATE_MINUTES', 15) * 60,
                'same_site' => (string) $env('SESSION_SAME_SITE', 'Lax'),
                'secure' => $bool($env('SESSION_SECURE_COOKIE', true)),
            ],
            'security' => [
                'login_max_attempts' => (int) $env('LOGIN_MAX_ATTEMPTS', 5),
                'login_window' => (int) $env('LOGIN_WINDOW_MINUTES', 15) * 60,
            ],
            'logging' => ['level' => (string) $env('LOG_LEVEL', 'warning')],
            'upload' => [
                'max_bytes' => (int) $env('UPLOAD_MAX_BYTES', 10_485_760),
                'path' => (string) $env('UPLOAD_PATH', 'storage/private/uploads'),
            ],
            'mail' => [
                'transport' => (string) $env('MAIL_TRANSPORT', ''),
                'host' => (string) $env('SMTP_HOST', ''),
                'port' => (int) $env('SMTP_PORT', 587),
                'username' => (string) $env('SMTP_USERNAME', ''),
                'password' => (string) $env('SMTP_PASSWORD', ''),
                'encryption' => strtolower((string) $env('SMTP_ENCRYPTION', 'tls')),
                'from_address' => (string) $env('MAIL_FROM_ADDRESS', ''),
                'from_name' => (string) $env('MAIL_FROM_NAME', 'Intranet'),
                'timeout' => (int) $env('SMTP_TIMEOUT_SECONDS', 15),
                'batch_size' => (int) $env('MAIL_BATCH_SIZE', 25),
                'max_attempts' => (int) $env('MAIL_MAX_ATTEMPTS', 5),
            ],
        ]);
    }
}
