<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Services;

use HTMLPurifier;
use HTMLPurifier_Config;

final class NewsContentSanitizer
{
    private HTMLPurifier $purifier;

    public function __construct(string $cachePath)
    {
        if (!is_dir($cachePath)) {
            if (!mkdir($cachePath, 0775, true) && !is_dir($cachePath)) {
                throw new \RuntimeException('Unable to create the HTML purifier cache directory.');
            }
        }
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Core.Encoding', 'UTF-8');
        $config->set('Cache.SerializerPath', $cachePath);
        $config->set('HTML.Allowed', 'p,br,strong,em,u,s,h2,h3,h4,ul,ol,li,blockquote,a[href|title|rel],table,thead,tbody,tr,th,td,hr,code,pre');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
        $config->set('Attr.AllowedFrameTargets', []);
        $config->set('HTML.Nofollow', true);
        $config->set('HTML.TargetBlank', false);
        $this->purifier = new HTMLPurifier($config);
    }

    public function sanitize(string $html): string
    {
        return trim($this->purifier->purify($html));
    }
}
