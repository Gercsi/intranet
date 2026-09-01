<?php

declare(strict_types=1);

namespace Intranet\Core\Mail;

use Intranet\Core\Config\Config;

final readonly class MailConfiguration
{
    public function __construct(
        public string $transport,
        public string $host,
        public int $port,
        public string $username,
        public string $password,
        public string $encryption,
        public string $fromAddress,
        public string $fromName,
        public int $timeout,
        public int $batchSize,
        public int $maxAttempts,
    ) {}

    public static function fromConfig(Config $config): self
    {
        return new self(
            strtolower((string) $config->get('mail.transport', '')),
            (string) $config->get('mail.host', ''),
            (int) $config->get('mail.port', 587),
            (string) $config->get('mail.username', ''),
            (string) $config->get('mail.password', ''),
            strtolower((string) $config->get('mail.encryption', 'tls')),
            (string) $config->get('mail.from_address', ''),
            (string) $config->get('mail.from_name', 'Intranet'),
            max(3, (int) $config->get('mail.timeout', 15)),
            max(1, min(200, (int) $config->get('mail.batch_size', 25))),
            max(1, min(10, (int) $config->get('mail.max_attempts', 5))),
        );
    }

    public function configured(): bool
    {
        return $this->transport === 'smtp'
            && $this->host !== ''
            && $this->port > 0
            && filter_var($this->fromAddress, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** @return array<string, scalar> */
    public function publicSummary(): array
    {
        return [
            'configured' => $this->configured(),
            'transport' => $this->transport,
            'host' => $this->host,
            'port' => $this->port,
            'encryption' => $this->encryption,
            'from_address' => $this->fromAddress,
            'from_name' => $this->fromName,
        ];
    }
}
