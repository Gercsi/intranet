<?php

declare(strict_types=1);

namespace Intranet\Modules\Identity\Controllers;

use Intranet\Core\Audit\AuditLogger;
use Intranet\Core\Auth\AuthContext;
use Intranet\Core\Auth\AuthenticationManager;
use Intranet\Core\Auth\LocalCredentials;
use Intranet\Core\Auth\SessionAuthenticator;
use Intranet\Core\Auth\UserIdentity;
use Intranet\Core\Auth\UserRepository;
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
        private readonly UserRepository $users,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
                return Response::redirect($this->urls->to($this->auth->user()?->mustChangePassword ? '/password/change' : '/portal'));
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
        return Response::redirect($this->urls->to($result->identity->mustChangePassword ? '/password/change' : '/portal'));
    }

    public function showPasswordChange(Request $request): Response
    {
        if (!$this->auth->check()) {
            return Response::redirect($this->urls->to('/login'));
        }
        if (!$this->auth->user()?->mustChangePassword) {
            return Response::redirect($this->urls->to('/portal'));
        }
        return Response::html($this->views->render('auth/change-password', [], 'layouts/minimal'));
    }

    public function changePassword(Request $request): Response
    {
        $user = $this->auth->user();
        if ($user === null) {
            return Response::redirect($this->urls->to('/login'));
        }
        if (!$user->mustChangePassword) {
            return Response::redirect($this->urls->to('/portal'));
        }

        $password = (string) $request->input('password', '');
        $confirmation = (string) $request->input('password_confirmation', '');
        $errors = [];
        if (mb_strlen($password) < 14 || preg_match('/[a-z]/', $password) !== 1 || preg_match('/[A-Z]/', $password) !== 1 || preg_match('/\d/', $password) !== 1 || preg_match('/[^A-Za-z0-9]/', $password) !== 1) {
            $errors['password'][] = 'Legalább 14 karakteres, kis- és nagybetűt, számot és speciális karaktert tartalmazó jelszó szükséges.';
        }
        if (!hash_equals($password, $confirmation)) {
            $errors['password_confirmation'][] = 'A két jelszó nem egyezik.';
        }
        if ($errors !== []) {
            return Response::html($this->views->render('auth/change-password', ['errors' => $errors], 'layouts/minimal'), 422);
        }

        $this->users->completeForcedPasswordChange($user->id, password_hash($password, PASSWORD_ARGON2ID));
        $identity = new UserIdentity($user->id, $user->username, $user->displayName, $user->email, $user->locale, false);
        $this->sessionAuth->login($identity);
        $this->audit->record(
            'auth.password_changed', $user->id, 'user', (string) $user->id,
            oldValues: ['must_change_password' => true], newValues: ['must_change_password' => false],
            requestId: (string) $request->attribute('request_id'), ipAddress: $request->ipAddress(), userAgent: $request->header('user-agent'),
        );
        return Response::redirect($this->urls->to('/portal'));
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
