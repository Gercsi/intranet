<?php

declare(strict_types=1);

namespace Intranet\Core\I18n;

use Intranet\Core\Session\SessionStoreInterface;

final class Translator
{
    /** @var array<string, array<string, string>> */
    private array $catalogues = [];

    public function __construct(
        private readonly string $languagePath,
        private readonly SessionStoreInterface $session,
        private readonly string $defaultLocale = 'hu',
        private readonly string $fallbackLocale = 'en',
    ) {
    }

    public function locale(): string
    {
        $locale = $this->session->get('locale', $this->defaultLocale);
        return in_array($locale, ['hu', 'en'], true) ? $locale : $this->defaultLocale;
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, ['hu', 'en'], true)) {
            $this->session->put('locale', $locale);
        }
    }

    /** @param array<string, scalar> $parameters */
    public function trans(string $key, array $parameters = []): string
    {
        $message = $this->catalogue($this->locale())[$key] ?? $this->catalogue($this->fallbackLocale)[$key] ?? $key;
        foreach ($parameters as $name => $value) {
            $message = str_replace(':' . $name, (string) $value, $message);
        }
        return $message;
    }

    /** @return array<string, string> */
    private function catalogue(string $locale): array
    {
        if (!isset($this->catalogues[$locale])) {
            $file = $this->languagePath . DIRECTORY_SEPARATOR . $locale . '.php';
            $catalogue = is_file($file) ? require $file : [];
            $this->catalogues[$locale] = is_array($catalogue) ? $catalogue : [];
        }
        return $this->catalogues[$locale];
    }
}
