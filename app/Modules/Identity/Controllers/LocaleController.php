<?php

declare(strict_types=1);

namespace Intranet\Modules\Identity\Controllers;

use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\I18n\Translator;

final class LocaleController
{
    public function __construct(private readonly Translator $translator, private readonly UrlGenerator $urls)
    {
    }

    public function update(Request $request): Response
    {
        $locale = $request->input('locale');
        if (is_string($locale)) {
            $this->translator->setLocale($locale);
        }
        return Response::redirect($this->urls->to('/'));
    }
}
