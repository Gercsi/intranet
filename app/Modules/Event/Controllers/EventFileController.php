<?php

declare(strict_types=1);

namespace Intranet\Modules\Event\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Modules\Event\Policies\EventPolicy;
use Intranet\Modules\Event\Repositories\EventFileRepository;
use Intranet\Modules\Event\Repositories\EventRepository;
use Intranet\Modules\Event\Services\EventFileStorage;

final class EventFileController
{
    public function __construct(
        private readonly EventFileRepository $files,
        private readonly EventRepository $events,
        private readonly EventPolicy $policy,
        private readonly EventFileStorage $storage,
        private readonly AuthContext $auth,
    ) {}

    public function download(Request $request): Response
    {
        $vars = $request->attribute('route_vars', []); $file = $this->files->find((int) ($vars['id'] ?? 0));
        $user = $this->auth->id();
        if ($file === null || $user === null) { return Response::html('404', 404); }
        $event = $this->events->visible((int) $file['event_id'], $user);
        if ($event === null) {
            $managed = $this->events->find((int) $file['event_id']);
            if ($managed === null || (!$this->policy->canEdit($managed) && !$this->policy->canApprove($managed) && !$this->policy->canPublish($managed))) {
                return Response::html('404', 404);
            }
        }
        $path = $this->storage->absolutePath($file);
        $name = str_replace(["\r", "\n", '"'], '', (string) $file['original_name']);
        $inline = $file['purpose'] === 'featured' && str_starts_with((string) $file['mime_type'], 'image/');
        return new Response(file_get_contents($path) ?: '', 200, [
            'Content-Type' => (string) $file['mime_type'], 'Content-Length' => (string) filesize($path),
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
