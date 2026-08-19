<?php

declare(strict_types=1);

namespace Intranet\Core\Session;

use Intranet\Core\Config\Config;
use RuntimeException;

final class SecureSessionManager
{
    public function __construct(
        private readonly Config $config,
        private readonly DatabaseSessionHandler $handler,
        private readonly SessionStoreInterface $session,
    ) {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $key = $this->config->requireString('app.key');
        if (strlen($this->decodeKey($key)) < 32) {
            throw new RuntimeException('APP_KEY must contain at least 32 bytes.');
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        session_name((string) $this->config->get('session.name', 'intranet_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => (bool) $this->config->get('session.secure', true),
            'httponly' => true,
            'samesite' => (string) $this->config->get('session.same_site', 'Lax'),
        ]);
        session_set_save_handler($this->handler, true);
        session_start();

        $now = time();
        $createdAt = (int) $this->session->get('_created_at', $now);
        if (!$this->session->get('_created_at')) {
            $this->session->put('_created_at', $now);
            $this->session->put('_last_regenerated_at', $now);
        }
        if ($now - $createdAt > (int) $this->config->get('session.absolute_lifetime', 43_200)) {
            $this->session->invalidate();
            session_start();
            $this->session->put('_created_at', $now);
            $this->session->put('_last_regenerated_at', $now);
            return;
        }
        $lastRegeneration = (int) $this->session->get('_last_regenerated_at', $now);
        if ($now - $lastRegeneration >= (int) $this->config->get('session.regenerate_interval', 900)) {
            $this->session->regenerate();
            $this->session->put('_last_regenerated_at', $now);
        }
    }

    private function decodeKey(string $key): string
    {
        if (str_starts_with($key, 'base64:')) {
            return base64_decode(substr($key, 7), true) ?: '';
        }
        return $key;
    }
}
