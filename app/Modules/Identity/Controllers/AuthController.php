<?php

declare(strict_types=1);

namespace Intranet\Modules\Identity\Controllers;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\AuthenticationManager;
use Intranet\Core\Auth\LocalCredentials;
use Intranet\Core\Auth\SessionAuthenticator;
use Intranet\Core\Http\Request;
use Intranet\Core\Http\Response;
use Intranet\Core\Http\UrlGenerator;
use Intranet\Core\Validation\Validator;
use Intranet\Core\View\ViewRenderer;

final class AuthController
{
    public function __construct(
        private readonly AuthenticationManager $authentication,
        private readonly SessionAuthenticator $sessionAuth,
        private readonly AuthContext $auth,
        private readonly Validator $validator,
        private readonly ViewRenderer $views,
        private readonly UrlGenerator $urls,
        private readonly AuditLogger $audit,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
            return Response::redirect($this->urls->to('/'));
        }
        return Response::html($this->views->render('auth/login', [], 'layouts/minimal'));
    }

    public function login(Request $request): Response
    {
        $data = ['identifier' => $request->input('identifier'), 'password' => $request->input('password')];
        $validation = $this->validator->validate($data, [
            'identifier' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:4096'],
        ]);
        if (!$validation->isValid()) {
            return Response::html($this->views->render('auth/login', [
                'errors' => $validation->errors(),
                'identifier' => is_string($data['identifier']) ? $data['identifier'] : '',
            ], 'layouts/minimal'), 422);
        }

        $result = $this->authentication->authenticate('local', new LocalCredentials(
            trim((string) $data['identifier']),
            (string) $data['password'],
            $request->ipAddress(),
        ));
        $this->audit->record(
            $result->succeeded ? 'auth.login_succeeded' : 'auth.login_failed',
            $result->identity?->id,
            'user',
            $result->identity === null ? null : (string) $result->identity->id,
            metadata: ['provider' => 'local', 'reason' => $result->reason],
            requestId: (string) $request->attribute('request_id'),
            ipAddress: $request->ipAddress(),
            userAgent: $request->header('user-agent'),
        );
        if (!$result->succeeded || $result->identity === null) {
            $status = $result->reason === 'rate_limited' ? 429 : 422;
            return Response::html($this->views->render('auth/login', [
                'loginError' => 'auth.invalid_credentials',
                'identifier' => (string) $data['identifier'],
            ], 'layouts/minimal'), $status);
        }
        $this->sessionAuth->login($result->identity);
        return Response::redirect($this->urls->to('/'));
    }

    public function logout(Request $request): Response
    {
        $userId = $this->auth->id();
        $this->audit->record('auth.logout', $userId, 'user', $userId === null ? null : (string) $userId,
            requestId: (string) $request->attribute('request_id'), ipAddress: $request->ipAddress(), userAgent: $request->header('user-agent'));
        $this->sessionAuth->logout();
        return Response::redirect($this->urls->to('/login'));
    }
}
