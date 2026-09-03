<?php

declare(strict_types=1);

namespace Intranet\Core\Theme;

final class ThemeCatalog
{
    public const DEFAULT = 'ace';

    /** @return array<string,array{name:string,description:string,colors:array<string,string>,dark:string}> */
    public static function all(): array
    {
        return [
            'ace' => ['name' => 'ACE Corporate', 'description' => 'A jelenlegi Aeroplex vállalati arculat.', 'dark' => '#003B55', 'colors' => ['primary' => '#00567C', 'accent' => '#E2231A', 'surface' => '#FFFFFF', 'background' => '#F3F5F7', 'text' => '#17212B']],
            'horizon' => ['name' => 'Horizon', 'description' => 'Letisztult, közösségi fókuszú kék–korall megjelenés.', 'dark' => '#162B4D', 'colors' => ['primary' => '#176B87', 'accent' => '#E45B4F', 'surface' => '#FFFFFF', 'background' => '#F2F6F8', 'text' => '#172538']],
            'meadow' => ['name' => 'Meadow', 'description' => 'Barátságos, emberközpontú zöld–türkiz felület.', 'dark' => '#183F3A', 'colors' => ['primary' => '#247A6B', 'accent' => '#D28A2D', 'surface' => '#FFFFFF', 'background' => '#F3F7F4', 'text' => '#1B2C29']],
            'nova' => ['name' => 'Nova', 'description' => 'Modern, digitális karakterű indigó–lila téma.', 'dark' => '#27234F', 'colors' => ['primary' => '#5651B7', 'accent' => '#B34783', 'surface' => '#FFFFFF', 'background' => '#F5F4FA', 'text' => '#242238']],
        ];
    }

    public static function valid(string $code): bool
    {
        return array_key_exists($code, self::all());
    }
}
