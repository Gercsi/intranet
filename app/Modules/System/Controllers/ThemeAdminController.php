<?php

declare(strict_types=1);

namespace Intranet\Modules\System\Controllers;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Theme\ThemeCatalog;
use Intranet\Core\Theme\ThemeService;
use Intranet\Core\View\ViewRenderer;

final class ThemeAdminController
{
    public function __construct(private readonly ThemeService $themes,private readonly Authorizer $authorizer,private readonly AuthContext $auth,private readonly AuditLogger $audit,private readonly ViewRenderer $views,private readonly UrlGenerator $urls) {}

    public function index(Request $request): Response
    {
        if (!$this->authorizer->canAny('theme.manage')) return $this->forbidden();
        return Response::html($this->views->render('admin/theme/index',['themes'=>ThemeCatalog::all(),'activeTheme'=>$this->themes->active(),'message'=>(string)$request->input('message','')]));
    }

    public function update(Request $request): Response
    {
        if (!$this->authorizer->canAny('theme.manage')) return $this->forbidden();
        try {
            $old = $this->themes->active();
            $theme = (string) $request->input('theme','');
            $actor = $this->auth->id() ?? throw new \RuntimeException('Authentication required.');
            $this->themes->activate($theme,$actor);
            $this->audit->record('ui.theme_changed',$actor,'system_setting','ui.theme.active',oldValues:['theme'=>$old],newValues:['theme'=>$theme]);
            return Response::redirect($this->urls->to('/admin/system/theme?message='.rawurlencode('Megjelenési téma alkalmazva.')));
        } catch (\Throwable $error) {
            return Response::html($this->views->render('errors/operation',['details'=>$error->getMessage(),'backUrl'=>$this->urls->to('/admin/system/theme')]),422);
        }
    }

    private function forbidden(): Response { return Response::html($this->views->render('errors/403'),403); }
}
