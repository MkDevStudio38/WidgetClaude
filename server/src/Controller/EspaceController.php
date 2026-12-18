<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repository\ApiTokenRepository;
use App\Repository\PageRepository;
use App\Repository\UsageRepository;
use App\Service\ApkStore;
use App\Service\AuthService;

/**
 * Espace de l'utilisateur connecté : consommation par profil, jetons d'accès, mise en place, mot de passe.
 */
final class EspaceController
{
    public function __construct(
        private readonly View $view,
        private readonly Session $session,
        private readonly AuthService $auth,
        private readonly ApiTokenRepository $tokens,
        private readonly UsageRepository $usage,
        private readonly PageRepository $pages,
        private readonly string $appUrl,
        private readonly ApkStore $apk,
    ) {
    }

    /** @param array<string, mixed> $user */
    public function index(Request $request, array $user): Response
    {
        return $this->page($user, $this->session->pull('espace_errors', []));
    }

    /** @param array<string, mixed> $user */
    public function createToken(Request $request, array $user): Response
    {
        $userId = (int) $user['id'];
        $name = trim((string) $request->input('name', ''));
        if ($name === '' || mb_strlen($name) > 60) {
            $this->session->set('espace_errors', ['token_name' => 'Donne un nom de 1 à 60 caractères, par exemple « PC bureau » ou « Téléphone ».']);

            return Response::redirect('/#jetons');
        }
        if ($this->tokens->countForUser($userId) >= ApiTokenRepository::MAX_PER_USER) {
            $this->session->set('espace_errors', ['token_name' => 'Tu as atteint ' . ApiTokenRepository::MAX_PER_USER . ' jetons. Supprime ceux qui ne servent plus.']);

            return Response::redirect('/#jetons');
        }
        $this->session->set('espace_new_token', ['name' => $name, 'value' => $this->tokens->create($userId, $name)]);
        $this->session->flash('success', 'Jeton créé. Copie-le maintenant : il ne sera plus affiché.');

        return Response::redirect('/#jetons');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, string> $params
     */
    public function deleteToken(Request $request, array $user, array $params): Response
    {
        $this->tokens->delete((int) $user['id'], (int) $params['id']);
        $this->session->flash('success', 'Jeton supprimé. Les appareils qui l\'utilisaient ne peuvent plus accéder au site.');

        return Response::redirect('/#jetons');
    }

    /** @param array<string, mixed> $user */
    public function deleteProfile(Request $request, array $user): Response
    {
        $profile = (string) $request->input('profile', '');
        $this->usage->delete((int) $user['id'], $profile);
        $this->session->flash('success', "Le profil « {$profile} » est supprimé. Il reviendra au prochain envoi du script s'il est encore installé.");

        return Response::redirect('/');
    }

    /**
     * Téléchargement de l'APK, réservé aux comptes connectés.
     *
     * @param array<string, mixed> $user
     */
    public function downloadApk(Request $request, array $user): Response
    {
        $path = $this->apk->path();
        if ($path === null) {
            return Response::html($this->view->render('error', [
                'title' => 'Application indisponible',
                'message' => "L'application n'a pas encore été déposée sur le site. Elle le sera au prochain déploiement.",
            ]), 404);
        }

        return Response::file($path, ApkStore::CONTENT_TYPE, ApkStore::FILE);
    }

    /** @param array<string, mixed> $user */
    public function updatePassword(Request $request, array $user): Response
    {
        $errors = $this->auth->changePassword(
            (int) $user['id'],
            (string) $request->input('current_password', ''),
            (string) $request->input('password', ''),
            (string) $request->input('password_confirmation', ''),
        );
        if ($errors !== []) {
            $this->session->set('espace_errors', $errors);

            return Response::redirect('/#mot-de-passe');
        }
        $this->session->flash('success', 'Ton mot de passe a été changé. Tes autres appareils devront se reconnecter.');

        return Response::redirect('/');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, string> $errors
     */
    private function page(array $user, array $errors): Response
    {
        $userId = (int) $user['id'];

        return Response::html($this->view->render('espace/index', [
            'title' => 'Ma consommation',
            'profiles' => array_map([UsageRepository::class, 'toApi'], $this->usage->forUser($userId)),
            'tokens' => $this->tokens->forUser($userId),
            'newToken' => $this->session->pull('espace_new_token'),
            'errors' => $errors,
            'guide' => $this->pages->find('installation'),
            'appUrl' => rtrim($this->appUrl, '/'),
            'apk' => $this->apk->info(),
        ]));
    }
}
