<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Controllers;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Booking\Repositories\BookingRepository;
use Intranet\Modules\Booking\Services\BookingService;
final class BookingAdminController
{
    public function __construct(private readonly BookingRepository $repo, private readonly BookingService $service, private readonly Authorizer $authorizer, private readonly AuthContext $auth, private readonly ViewRenderer $views, private readonly UrlGenerator $urls)
    {
    }
    public function index(Request $r): Response
    {
        if (!$this->hasAdmin()) {
            return $this->forbidden();
        }
        return Response::html($this->views->render('admin/booking/index', ['resources' => $this->repo->scopedResources($this->auth->id() ?? 0), 'bookings' => $this->repo->scopedBookings($this->auth->id() ?? 0), 'report' => $this->repo->report($this->auth->id() ?? 0), 'lookups' => $this->repo->lookups(), 'message' => (string) $r->input('message', '')]));
    }
    public function create(Request $r): Response
    {
        if (!$this->authorizer->canAny('booking.manage_resources')) {
            return $this->forbidden();
        }
        return $this->form(null);
    }
    public function edit(Request $r): Response
    {
        $resource = $this->repo->resource($this->id($r));
        if (!$resource || !$this->authorizer->can('booking.manage_resources', new PermissionScope(organizationalUnitId: (int) $resource['owner_organizational_unit_id']))) {
            return $this->forbidden();
        }
        return $this->form($resource);
    }
    public function save(Request $r): Response
    {
        try {
            $id = $this->service->saveResource($r->all());
            return $this->back('/admin/booking/resources/' . $id . '/edit', 'Erőforrás mentve.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function type(Request $r): Response
    {
        try {
            $this->service->saveType($r->all());
            return $this->back('/admin/booking', 'Erőforrástípus mentve.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function availability(Request $r): Response
    {
        try {
            $this->service->saveAvailability($this->id($r), $r->all());
            return $this->back('/admin/booking/resources/' . $this->id($r) . '/edit', 'Elérhetőség hozzáadva.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function override(Request $r): Response
    {
        try {
            $this->service->saveOverride($this->id($r), $r->all());
            return $this->back('/admin/booking/resources/' . $this->id($r) . '/edit', 'Kivétel hozzáadva.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function field(Request $r): Response
    {
        try {
            $this->service->saveField($this->id($r), $r->all());
            return $this->back('/admin/booking/resources/' . $this->id($r) . '/edit', 'Egyedi mező hozzáadva.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function decision(Request $r): Response
    {
        try {
            $this->service->decide($this->id($r), (string) $r->input('decision'), (string) $r->input('reason', ''));
            return $this->back('/admin/booking', 'Döntés rögzítve.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function cancel(Request $r): Response
    {
        try {
            $this->service->cancel($this->id($r), (string) $r->input('reason', 'Admin lemondás'));
            return $this->back('/admin/booking', 'Foglalás lemondva.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function status(Request $r): Response
    {
        try {
            $this->service->changeStatus($this->id($r), (string) $r->input('status'));
            return $this->back('/admin/booking', 'Foglalási státusz frissítve.');
        } catch (\Throwable $e) {
            return $this->error($e, '/admin/booking');
        }
    }
    public function csv(Request $r): Response
    {
        if (!$this->authorizer->canAny('booking.view_reports')) {
            return $this->forbidden();
        }
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, "﻿");
        fputcsv($stream, ['Erőforrás', 'Felhasználó', 'Kezdés UTC', 'Befejezés UTC', 'Mennyiség', 'Státusz', 'Szervezet'], ';');
        foreach ($this->repo->scopedBookings($this->auth->id() ?? 0) as $row) {
            fputcsv($stream, [$row['resource_name'], $row['user_name'], $row['starts_at'], $row['ends_at'], $row['quantity'], $row['status'], $row['owner_name']], ';');
        }
        rewind($stream);
        $body = stream_get_contents($stream) ?: '';
        fclose($stream);
        return new Response($body, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="booking-report.csv"', 'X-Content-Type-Options' => 'nosniff']);
    }
    private function form(?array $resource): Response
    {
        return Response::html($this->views->render('admin/booking/form', ['resource' => $resource, 'lookups' => $this->repo->lookups(), 'rules' => $resource ? $this->repo->rules((int) $resource['id']) : [], 'overrides' => $resource ? $this->repo->overrides((int) $resource['id']) : [], 'fields' => $resource ? $this->repo->fields((int) $resource['id']) : [], 'audiences' => $resource ? $this->repo->audiences((int) $resource['id']) : []]));
    }
    private function hasAdmin(): bool
    {
        return $this->authorizer->canAny('booking.manage_resources') || $this->authorizer->canAny('booking.view_all') || $this->authorizer->canAny('booking.view_reports');
    }
    private function id(Request $r): int
    {
        return (int) ($r->attribute('route_vars', [])['id'] ?? 0);
    }
    private function back(string $path, string $message): Response
    {
        return Response::redirect($this->urls->to($path . '?message=' . rawurlencode($message)));
    }
    private function forbidden(): Response
    {
        return Response::html($this->views->render('errors/403'), 403);
    }
    private function error(\Throwable $e, string $back): Response
    {
        return Response::html($this->views->render('errors/operation', ['details' => $e->getMessage(), 'backUrl' => $this->urls->to($back)]), $e->getMessage() === '403' ? 403 : 422);
    }
}
