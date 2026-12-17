<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Service\AuthService;

final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly View $view,
        private readonly Session $session,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->currentUserId() !== null) {
            return Response::redirect('/');
        }

        return $this->page('auth/login', 'Connexion', ['old' => []]);
    }

    public function login(Request $request): Response
    {
        $email = (string) $request->input('email', '');
        $remember = $request->input('remember') === '1';
        $error = $this->auth->attempt($email, (string) $request->input('password', ''), $request->ip(), $remember);

        if ($error !== null) {
            return $this->page('auth/login', 'Connexion', [
                'error' => $error,
                'old' => ['email' => $email, 'remember' => $remember ? '1' : '0'],
            ], 422);
        }

        return Response::redirect('/');
    }

    public function showRegister(Request $request): Response
    {
        if ($this->auth->currentUserId() !== null) {
            return Response::redirect('/');
        }
        $invitation = (string) $request->query('invitation', '');
        if (!$this->auth->canRegister($invitation)) {
            return $this->page('auth/registration_closed', 'Inscription sur invitation', [], 403);
        }

        return $this->registerForm($invitation, [], ['email' => $this->auth->invitedEmail($invitation) ?? '']);
    }

    public function register(Request $request): Response
    {
        $invitation = (string) $request->input('invitation', '');
        $old = [
            'email' => (string) $request->input('email', ''),
            'display_name' => (string) $request->input('display_name', ''),
        ];
        $errors = $this->auth->register(
            $old['email'],
            $old['display_name'],
            (string) $request->input('password', ''),
            (string) $request->input('password_confirmation', ''),
            $invitation,
        );

        if (isset($errors['invitation'])) {
            return $this->page('auth/registration_closed', 'Inscription sur invitation', [], 403);
        }
        if ($errors !== []) {
            return $this->registerForm($invitation, $errors, $old, 422);
        }

        $this->session->flash('success', 'Bienvenue ! Ton compte est créé. Suis les étapes de mise en place ci-dessous.');

        return Response::redirect('/');
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, string> $old
     */
    private function registerForm(string $invitation, array $errors, array $old, int $status = 200): Response
    {
        return $this->page('auth/register', 'Créer un compte', [
            'errors' => $errors,
            'old' => $old,
            'invitation' => $invitation,
            'lockedEmail' => $this->auth->invitedEmail($invitation),
        ], $status);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logOut($request->cookie(AuthService::REMEMBER_COOKIE));
        $this->session->flash('success', 'Tu es déconnecté.');

        return Response::redirect('/connexion');
    }

    public function showForgot(Request $request): Response
    {
        return $this->page('auth/forgot', 'Mot de passe oublié', ['old' => []]);
    }

    public function forgot(Request $request): Response
    {
        $this->auth->requestPasswordReset((string) $request->input('email', ''));
        $this->session->flash(
            'success',
            'Si un compte existe avec cette adresse, un email avec un lien de réinitialisation vient d\'être envoyé.',
        );

        return Response::redirect('/connexion');
    }

    public function showReset(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        if (!$this->auth->isResetTokenValid($token)) {
            return $this->page('auth/reset_invalid', 'Lien expiré', [], 410);
        }

        return $this->page('auth/reset', 'Nouveau mot de passe', ['token' => $token, 'errors' => []]);
    }

    public function reset(Request $request): Response
    {
        $token = (string) $request->input('token', '');
        $errors = $this->auth->resetPassword(
            $token,
            (string) $request->input('password', ''),
            (string) $request->input('password_confirmation', ''),
        );

        if (isset($errors['token'])) {
            return $this->page('auth/reset_invalid', 'Lien expiré', [], 410);
        }
        if ($errors !== []) {
            return $this->page('auth/reset', 'Nouveau mot de passe', ['token' => $token, 'errors' => $errors], 422);
        }

        $this->session->flash('success', 'Ton mot de passe est changé.');

        return Response::redirect('/');
    }

    /** @param array<string, mixed> $data */
    private function page(string $template, string $title, array $data, int $status = 200): Response
    {
        return Response::html($this->view->render($template, $data + ['title' => $title]), $status);
    }
}
