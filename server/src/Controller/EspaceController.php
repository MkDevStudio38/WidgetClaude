<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repository\ApiTokenRepository;
use App\Repository\GithubReleveRepository;
use App\Repository\PageRepository;
use App\Repository\UsageRepository;
use App\Service\ApkStore;
use App\Service\AuthService;
use App\Service\GithubDispatcher;
use App\Service\ReleveLauncher;
use App\Service\SecretBox;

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
        private readonly GithubReleveRepository $releves,
        private readonly SecretBox $box,
        private readonly GithubDispatcher $github,
        private readonly ReleveLauncher $launcher,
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
        $this->usage->delete((int) $user['id'], (string) $request->input('provider', ''), $profile);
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

    /**
     * Enregistre (ou remplace le jeton d'un) relevé programmé, après avoir vérifié l'accès auprès de GitHub.
     *
     * @param array<string, mixed> $user
     */
    public function saveReleve(Request $request, array $user): Response
    {
        $userId = (int) $user['id'];
        $repo = trim((string) $request->input('repo', ''));
        $repo = (string) preg_replace('#^https?://github\.com/|\.git$|/+$#', '', $repo);
        $workflow = basename(trim((string) $request->input('workflow', '')) ?: 'releve.yml');
        $token = trim((string) $request->input('github_token', ''));
        $this->session->set('espace_releve_old', ['repo' => $repo, 'workflow' => $workflow]);

        $errors = [];
        if (!GithubDispatcher::validRepo($repo)) {
            $errors['releve_repo'] = 'Indique le dépôt sous la forme « compte/nom-du-depot ».';
        }
        if (!GithubDispatcher::validWorkflow($workflow)) {
            $errors['releve_workflow'] = 'Indique le nom du fichier du workflow, par exemple « releve.yml ».';
        }
        if (!GithubDispatcher::validToken($token)) {
            $errors['releve_token'] = 'Colle un jeton GitHub (il commence par « github_pat_ »).';
        }
        $exists = false;
        foreach ($this->releves->forUser($userId) as $row) {
            $exists = $exists || (strcasecmp($row['repo'], $repo) === 0 && $row['workflow'] === $workflow);
        }
        if ($errors === [] && !$exists && $this->releves->countForUser($userId) >= GithubReleveRepository::MAX_PER_USER) {
            $errors['releve_repo'] = 'Tu as atteint ' . GithubReleveRepository::MAX_PER_USER . ' relevés. Supprime ceux qui ne servent plus.';
        }
        if ($errors === []) {
            $check = $this->github->check($repo, $workflow, $token);
            if (!$check['ok']) {
                $errors['releve_token'] = $check['message'];
            }
        }
        if ($errors !== []) {
            $this->session->set('espace_errors', $errors);

            return Response::redirect('/#releve');
        }

        $this->releves->save($userId, $repo, $workflow, $check['ref'], $this->box->encrypt($token), '…' . substr($token, -4));
        $this->session->pull('espace_releve_old');
        $this->session->flash('success', "Relevé enregistré : le site lancera « {$workflow} » de {$repo} toutes les 30 minutes.");

        return Response::redirect('/#releve');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, string> $params
     */
    public function launchReleve(Request $request, array $user, array $params): Response
    {
        $row = $this->releves->find((int) $user['id'], (int) $params['id']);
        if ($row !== null) {
            $ok = $this->launcher->launch($row);
            $this->session->flash($ok ? 'success' : 'error', $ok
                ? 'Relevé lancé. Les chiffres arrivent en général en moins de 2 minutes.'
                : 'Le lancement a échoué : voir le détail dans la liste des relevés.');
        }

        return Response::redirect('/#releve');
    }

    /**
     * @param array<string, mixed> $user
     * @param array<string, string> $params
     */
    public function deleteReleve(Request $request, array $user, array $params): Response
    {
        $this->releves->delete((int) $user['id'], (int) $params['id']);
        $this->session->flash('success', 'Relevé supprimé : le site ne le lancera plus. Pense à supprimer aussi le jeton sur GitHub.');

        return Response::redirect('/#releve');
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
            'releves' => $this->releves->forUser($userId),
            'releveOld' => $this->session->pull('espace_releve_old', []),
        ]));
    }
}
