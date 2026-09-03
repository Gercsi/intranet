<?php

declare (strict_types=1);
namespace Intranet\Modules\Booking\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\View\ViewRenderer;
use Intranet\Modules\Booking\Repositories\BookingRepository;
use Intranet\Modules\Booking\Services\BookingService;
final class BookingController
{
    public function __construct(private readonly BookingRepository $repo, private readonly BookingService $service, private readonly Authorizer $authorizer, private readonly AuthContext $auth, private readonly ViewRenderer $views, private readonly UrlGenerator $urls)
    {
    }
    public function index(Request $r): Response
    {
        if (!$this->authorizer->canAny('booking.view')) {
            return $this->forbidden();
        }
        $search = trim((string) $r->input('q', ''));
        return Response::html($this->views->render('booking/index', ['resources' => $this->repo->visibleResources($this->auth->id() ?? 0, $search), 'bookings' => $this->repo->ownBookings($this->auth->id() ?? 0), 'search' => $search, 'message' => (string) $r->input('message', '')]));
    }
    public function show(Request $r): Response
    {
        if (!$this->authorizer->canAny('booking.view')) {
            return $this->forbidden();
        }
        $resource = $this->repo->visibleResource($this->id($r), $this->auth->id() ?? 0);
        if (!$resource) {
            return $this->notFound();
        }
        $date = (string) $r->input('date', (new DateTimeImmutable('tomorrow', new DateTimeZone((string) $resource['timezone'])))->format('Y-m-d'));
        $duration = (int) $r->input('duration', (int) $resource['minimum_duration_minutes']);
        try {
            $slots = $this->service->slots((int) $resource['id'], $this->auth->id() ?? 0, $date, $duration);
        } catch (\Throwable $e) {
            $slots = [];
        }
        return Response::html($this->views->render('booking/show', ['resource' => $resource, 'date' => $date, 'duration' => $duration, 'slots' => $slots, 'fields' => $this->repo->fields((int) $resource['id'])]));
    }
    public function create(Request $r): Response
    {
        try {
            $ids = $this->service->create($this->id($r), $r->all());
            return $this->back('/booking', count($ids) . ' foglalás létrehozva.');
        } catch (\Throwable $e) {
            return $this->error($e, '/booking/resources/' . $this->id($r));
        }
    }
    public function cancel(Request $r): Response
    {
        try {
            $this->service->cancel($this->id($r), (string) $r->input('reason', ''));
            return $this->back('/booking', 'Foglalás lemondva.');
        } catch (\Throwable $e) {
            return $this->error($e, '/booking');
        }
    }
    public function waitlist(Request $r): Response
    {
        try {
            $this->service->joinWaitlist($this->id($r), $r->all());
            return $this->back('/booking', 'Várólista-igény rögzítve.');
        } catch (\Throwable $e) {
            return $this->error($e, '/booking/resources/' . $this->id($r));
        }
    }
    public function calendar(Request $r): Response
    {
        if (!$this->authorizer->canAny('booking.view')) {
            return $this->forbidden();
        }
        $mode = in_array($r->input('view'), ['day', 'week', 'month'], true) ? (string) $r->input('view') : 'month';
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $r->input('date', gmdate('Y-m-d')), new DateTimeZone('UTC')) ?: new DateTimeImmutable('today', new DateTimeZone('UTC'));
        if ($mode === 'day') {
            $from = $date;
            $to = $date->modify('+1 day');
        } elseif ($mode === 'week') {
            $from = $date->modify('monday this week');
            $to = $from->modify('+7 days');
        } else {
            $from = $date->modify('first day of this month');
            $to = $from->modify('first day of next month');
        }
        $all = $this->authorizer->canAny('booking.view_all') && !empty($r->input('all'));
        $rows = $this->repo->calendarBookings($this->auth->id() ?? 0, $from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s'), (int) $r->input('resource_id') ?: null, $all);
        return Response::html($this->views->render('booking/calendar', ['rows' => $rows, 'mode' => $mode, 'date' => $date, 'from' => $from, 'to' => $to, 'resources' => $this->repo->visibleResources($this->auth->id() ?? 0), 'selectedResource' => (int) $r->input('resource_id'), 'all' => $all]));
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
    private function notFound(): Response
    {
        return Response::html($this->views->render('errors/404'), 404);
    }
    private function error(\Throwable $e, string $back): Response
    {
        return Response::html($this->views->render('errors/operation', ['details' => $e->getMessage(), 'backUrl' => $this->urls->to($back)]), $e->getMessage() === '403' ? 403 : 422);
    }
}