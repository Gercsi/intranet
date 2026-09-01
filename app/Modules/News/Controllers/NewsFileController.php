<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Modules\News\Policies\NewsPolicy;
use Intranet\Modules\News\Repositories\NewsFileRepository;
use Intranet\Modules\News\Repositories\NewsRepository;
use Intranet\Modules\News\Services\NewsFileStorage;

final class NewsFileController
{
    public function __construct(
        private readonly NewsFileRepository $files,
        private readonly NewsRepository $news,
        private readonly NewsPolicy $policy,
        private readonly NewsFileStorage $storage,
        private readonly AuthContext $auth,
        private readonly Authorizer $authorizer,
    ) {
    }

    public function download(Request $request): Response
    {
        $vars = $request->attribute('route_vars', []); $fileId = (int) ($vars['id'] ?? 0);
        $userId = $this->auth->id();
        if ($userId === null) { return Response::html('403', 403); }
        $file = $this->files->findForVisibleNews($fileId, $userId);
        if ($file === null) {
            $candidate = $this->files->findForManagedNews($fileId);
            $managedNews = $candidate === null ? null : $this->news->find((int) $candidate['news_id']);
            if ($candidate === null || $managedNews === null || (!$this->policy->canEdit($managedNews) && !$this->policy->canPublish($managedNews) && !$this->policy->canApprove($managedNews))) {
                return Response::html('404', 404);
            }
            $file = $candidate;
        }
        $path = $this->storage->absolutePath($file);
        $name = str_replace(["\r", "\n", '"'], '', (string) $file['original_name']);
        $disposition = (in_array($file['purpose'],['featured','video'],true) && (str_starts_with((string) $file['mime_type'], 'image/')||str_starts_with((string)$file['mime_type'],'video/'))) ? 'inline' : 'attachment';
        return (new Response(file_get_contents($path) ?: '', 200, [
            'Content-Type' => (string) $file['mime_type'],
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => $disposition . '; filename="' . $name . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]));
    }
}
