<?php

declare(strict_types=1);

namespace Intranet\Core\Assets;

final class AssetVerifier
{
    /** @return list<string> */
    public static function required(): array
    {
        return [
            'assets/vendor/bootstrap/css/bootstrap.min.css',
            'assets/vendor/bootstrap/js/bootstrap.bundle.min.js',
            'assets/vendor/datatables/jquery-3.7.1.min.js',
            'assets/vendor/datatables/dataTables-3.0.2.min.js',
            'assets/vendor/datatables/dataTables.bootstrap5-3.0.2.min.js',
            'assets/vendor/datatables/dataTables.bootstrap5-3.0.2.min.css',
            'assets/vendor/datatables/dataTables.responsive-4.0.2.min.js',
            'assets/vendor/datatables/responsive.bootstrap5-4.0.2.min.js',
            'assets/vendor/datatables/responsive.bootstrap5-4.0.2.min.css',
            'assets/vendor/chartjs/chart.umd.min.js',
            'assets/css/app.css',
            'assets/js/app.js',
            'assets/js/admin-tables.js',
            'assets/js/searchable-multiselect.js',
            'assets/js/survey-picker.js',
            'assets/js/training-player.js',
            'assets/js/training-editor.js',
        ];
    }

    /** @return list<string> */
    public function missing(string $publicPath): array
    {
        $missing = [];
        foreach (self::required() as $relative) {
            $file = rtrim($publicPath, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (!is_file($file) || filesize($file) === 0) { $missing[] = $relative; }
        }
        return $missing;
    }
}
