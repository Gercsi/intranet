<?php

declare(strict_types=1);

namespace Intranet\Modules\Training\Controllers;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Modules\Training\Repositories\TrainingRepository;
use Intranet\Modules\Training\Services\TrainingFileStorage;

final class TrainingFileController
{
    public function __construct(
        private readonly TrainingFileStorage $files,
        private readonly TrainingRepository $repo,
        private readonly Authorizer $authorizer,
        private readonly AuthContext $auth,
        private readonly AuditLogger $audit,
        private readonly UrlGenerator $urls,
        private readonly int $videoMaxBytes,
    ) {}

    public function upload(Request $request): Response
    {
        $courseId = $this->routeId($request, 'id');
        $lessonId = (int) $request->input('lesson_id', 0);
        $classroomId = (int) $request->input('classroom_id', 0);
        $version = null;
        if ($lessonId > 0) {
            $lesson = $this->repo->lesson($lessonId);
            $version = $lesson ? $this->repo->version((int) $lesson['course_version_id']) : null;
        } elseif ($classroomId > 0) {
            $classroom = $this->repo->classroom($classroomId);
            $version = $classroom ? $this->repo->version((int) $classroom['course_version_id']) : null;
        }
        if (!$version || (int) $version['course_id'] !== $courseId || !$this->authorizer->can('training.course.edit', new PermissionScope(organizationalUnitId: (int) $version['owner_organizational_unit_id']))) {
            return Response::html('403', 403);
        }
        try {
            $uploaded = 0;
            foreach ($request->uploadedFiles('files') as $file) {
                if ($file->error === UPLOAD_ERR_NO_FILE) continue;
                $id = $this->files->store($file, $classroomId ?: null, $lessonId ?: null, $this->auth->id() ?? 0, (string) $request->input('purpose', 'document'), $this->videoMaxBytes);
                $this->audit->record('training.file.uploaded', $this->auth->id(), 'training_file', (string) $id, metadata: ['course_id' => $courseId]);
                $uploaded++;
            }
            if ($uploaded < 1) throw new \RuntimeException('Nincs feltölthető fájl kiválasztva.');
            return Response::redirect($this->urls->to('/admin/training/'.$courseId.'/edit?message='.rawurlencode($uploaded.' fájl feltöltve.')));
        } catch (\Throwable $exception) {
            return Response::html(htmlspecialchars($exception->getMessage(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), 422);
        }
    }

    public function download(Request $request): Response
    {
        $id = $this->routeId($request, 'id');
        $file = $this->files->find($id);
        if (!$file || !$this->auth->id()) return Response::html('404', 404);
        $version = (int) ($file['lesson_version'] ?: $file['classroom_version']);
        $query = $this->repo->pdo()->prepare('SELECT 1 FROM training_enrollments e INNER JOIN training_classrooms c ON c.id=e.classroom_id WHERE e.user_id=? AND c.course_version_id=? LIMIT 1');
        $query->execute([$this->auth->id(), $version]);
        if (!$query->fetchColumn()) {
            $versionRow = $this->repo->version($version);
            if (!$versionRow || !$this->authorizer->can('training.course.view', new PermissionScope(organizationalUnitId: (int)$versionRow['owner_organizational_unit_id']))) return Response::html('404', 404);
        }
        $path = $this->files->path($file);
        $name = str_replace(["\r", "\n", '"'], '', (string) $file['original_name']);
        return new Response(file_get_contents($path) ?: '', 200, [
            'Content-Type' => (string) $file['mime_type'],
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function routeId(Request $request, string $key): int
    {
        return (int) (($request->attribute('route_vars', []))[$key] ?? 0);
    }
}
