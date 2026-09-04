<?php

declare(strict_types=1);

namespace Intranet\Core\View;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\I18n\Translator;
use Intranet\Core\I18n\DateTimeFormatter;
use Intranet\Core\Security\CsrfTokenManager;
use Intranet\Core\Security\Escaper;
use Intranet\Core\Theme\ThemeCatalog;
use Intranet\Core\Theme\ThemeService;
use RuntimeException;

final class ViewRenderer
{
    public function __construct(
        private readonly string $viewPath,
        private readonly Escaper $escaper,
        private readonly Translator $translator,
        private readonly UrlGenerator $urls,
        private readonly CsrfTokenManager $csrf,
        private readonly AuthContext $auth,
        private readonly ?Authorizer $authorizer = null,
        private readonly ?DateTimeFormatter $dateTimeFormatter = null,
        private readonly ?ThemeService $themeService = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public function render(string $view, array $data = [], string $layout = 'layouts/app'): string
    {
        $viewFile = $this->file($view);
        $e = fn (mixed $value): string => $this->escaper->html($value);
        $t = fn (string $key, array $parameters = []): string => $this->translator->trans($key, $parameters);
        $url = fn (string $path): string => $this->urls->to($path);
        $csrfToken = fn (): string => $this->csrf->token();
        $currentUser = $this->auth->user();
        $can = fn (string $permission): bool => $this->authorizer?->can($permission) ?? false;
        $canAny = fn (string $permission): bool => $this->authorizer?->canAny($permission) ?? false;
        $formatter = $this->dateTimeFormatter ?? new DateTimeFormatter();
        $dateTime = fn (?string $value): string => $formatter->dateTime($value);
        $dateOnly = fn (?string $value): string => $formatter->date($value);
        $timeOnly = fn (?string $value): string => $formatter->time($value);
        $dateTimeInput = fn (?string $value): string => $formatter->input($value);
        $locale = $this->translator->locale();
        $uiTheme = $this->themeService?->active() ?? ThemeCatalog::DEFAULT;
        $uiThemeDefinition = ThemeCatalog::all()[$uiTheme] ?? ThemeCatalog::all()[ThemeCatalog::DEFAULT];
        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        // Views and the layout execute in the same method scope. A view-local loop
        // variable (for example `$t`) must not be able to replace a layout helper.
        $e = fn (mixed $value): string => $this->escaper->html($value);
        $t = fn (string $key, array $parameters = []): string => $this->translator->trans($key, $parameters);
        $url = fn (string $path): string => $this->urls->to($path);
        $csrfToken = fn (): string => $this->csrf->token();
        $currentUser = $this->auth->user();
        $can = fn (string $permission): bool => $this->authorizer?->can($permission) ?? false;
        $canAny = fn (string $permission): bool => $this->authorizer?->canAny($permission) ?? false;
        $dateTime = fn (?string $value): string => $formatter->dateTime($value);
        $dateOnly = fn (?string $value): string => $formatter->date($value);
        $timeOnly = fn (?string $value): string => $formatter->time($value);
        $dateTimeInput = fn (?string $value): string => $formatter->input($value);
        $locale = $this->translator->locale();
        $uiTheme = $this->themeService?->active() ?? ThemeCatalog::DEFAULT;
        $uiThemeDefinition = ThemeCatalog::all()[$uiTheme] ?? ThemeCatalog::all()[ThemeCatalog::DEFAULT];

        ob_start();
        require $this->file($layout);
        return (string) ob_get_clean();
    }

    private function file(string $view): string
    {
        $file = $this->viewPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $view) . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("View not found: {$view}");
        }
        return $file;
    }
}
