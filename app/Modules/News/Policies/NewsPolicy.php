<?php

declare(strict_types=1);

namespace Intranet\Modules\News\Policies;

use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Authorization\Authorizer;
use Intranet\Core\Authorization\PermissionScope;
use Intranet\Modules\News\Entities\News;

final class NewsPolicy
{
    public function __construct(private readonly AuthContext $auth, private readonly Authorizer $authorizer)
    {
    }

    public function canCreate(?int $organizationalUnitId): bool
    {
        return $this->authorizer->can('news.create', new PermissionScope($organizationalUnitId));
    }

    public function canEdit(News $news): bool
    {
        $scope = new PermissionScope($news->ownerOrganizationalUnitId, $news->authorUserId);
        return $this->authorizer->can('news.edit', $scope)
            || ($this->auth->id() === $news->authorUserId && $this->authorizer->can('news.edit_own', $scope));
    }

    public function canSubmit(News $news): bool
    {
        return $this->canEdit($news) && $this->authorizer->can('news.submit_for_approval', new PermissionScope($news->ownerOrganizationalUnitId));
    }

    public function canApprove(News $news): bool
    {
        return $this->authorizer->can('news.approve', new PermissionScope($news->ownerOrganizationalUnitId));
    }

    public function canPublish(News $news): bool
    {
        return $this->authorizer->can('news.publish', new PermissionScope($news->ownerOrganizationalUnitId));
    }

    public function canArchive(News $news): bool
    {
        return $this->authorizer->can('news.archive', new PermissionScope($news->ownerOrganizationalUnitId));
    }

    public function canPublishPublic(?int $organizationalUnitId = null): bool
    {
        return $this->authorizer->can('news.publish_public', new PermissionScope($organizationalUnitId));
    }

    public function canViewReports(News $news): bool
    {
        return $this->authorizer->can('news.view_reports', new PermissionScope($news->ownerOrganizationalUnitId));
    }

    public function hasGlobalPermission(string $permission): bool
    {
        return $this->authorizer->can($permission, new PermissionScope(null));
    }
}
