<?php

declare(strict_types=1);

namespace App;

use App\Controller\AdminController;
use App\Controller\ApiController;
use App\Controller\AuthController;
use App\Controller\EspaceController;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Core\Session;
use App\Core\View;
use App\Repository\ApiTokenRepository;
use App\Repository\GithubReleveRepository;
use App\Repository\AppSettingsRepository;
use App\Repository\InvitationRepository;
use App\Repository\LoginAttemptRepository;
use App\Repository\PageRepository;
use App\Repository\PasswordResetRepository;
use App\Repository\RememberTokenRepository;
use App\Repository\UsageRepository;
use App\Repository\UserRepository;
use App\Service\ApkStore;
use App\Service\AuthService;
use App\Service\GithubDispatcher;
use App\Service\LogMailer;
use App\Service\Mailer;
use App\Service\MediaStore;
use App\Service\ReleveLauncher;
use App\Service\SecretBox;
use App\Service\SmtpMailer;

/**
 * Assemble les dépendances, déclare les routes et traite une requête.
 */
final class App
{
    private readonly Router $router;
    private readonly View $view;
    private readonly Csrf $csrf;
    private readonly AuthService $auth;
    private readonly AppSettingsRepository $settings;
    private readonly PageRepository $pages;

    public function __construct(
        private readonly Config $config,
        Database $db,
        Session $session,
        Mailer $mailer,
        string $rootDir,
        ?GithubDispatcher $github = null,
    ) {
        $appUrl = (string) $config->get('APP_URL', 'http://localhost:8000');

        $this->csrf = new Csrf($session);
        $this->view = new View($rootDir . '/templates', ['csrf' => $this->csrf, 'session' => $session]);

        $users = new UserRepository($db);
        $this->settings = new AppSettingsRepository($db);
        $invitations = new InvitationRepository($db);
        $this->pages = new PageRepository($db);
        $tokens = new ApiTokenRepository($db);
        $usage = new UsageRepository($db);
        $this->auth = new AuthService(
            $users,
            new LoginAttemptRepository($db),
            new PasswordResetRepository($db),
            $invitations,
            $session,
            $mailer,
            $appUrl,
            new RememberTokenRepository($db),
        );

        $media = new MediaStore((string) $config->get('UPLOADS_DIR', $rootDir . '/storage/uploads'));
        $authController = new AuthController($this->auth, $this->view, $session);
        $releves = new GithubReleveRepository($db);
        $box = new SecretBox((string) $config->get('SECRET_KEY_FILE', $rootDir . '/storage/app/cle-secrets.key'));
        $github ??= new GithubDispatcher();
        $espace = new EspaceController(
            $this->view, $session, $this->auth, $tokens, $usage, $this->pages, $appUrl,
            new ApkStore((string) $config->get('APK_DIR', $rootDir . '/storage/app')),
            $releves, $box, $github, new ReleveLauncher($releves, $box, $github),
        );
        $admin = new AdminController($this->view, $session, $this->settings, $invitations, $users, $this->pages, $mailer, $appUrl, $media);
        $api = new ApiController($tokens, $usage);

        $r = $this->router = new Router();

        // Pages publiques
        $r->get('/connexion', [$authController, 'showLogin']);
        $r->post('/connexion', [$authController, 'login']);
        $r->get('/inscription', [$authController, 'showRegister']);
        $r->post('/inscription', [$authController, 'register']);
        $r->get('/mot-de-passe-oublie', [$authController, 'showForgot']);
        $r->post('/mot-de-passe-oublie', [$authController, 'forgot']);
        $r->get('/reinitialiser', [$authController, 'showReset']);
        $r->post('/reinitialiser', [$authController, 'reset']);
        $r->post('/deconnexion', [$authController, 'logout']);

        // API (jeton dans l'en-tête Authorization, sans session ni CSRF)
        $r->post('/api/v1/usage', [$api, 'push']);
        $r->get('/api/v1/usage', [$api, 'read']);

        // Accueil : espace personnel si connecté, sinon présentation
        $r->get('/', function (Request $request) use ($espace): Response {
            $user = $this->auth->currentUser();

            return $user !== null ? $espace->index($request, $user) : $this->welcome();
        });
        $r->post('/jetons', $this->requireUser([$espace, 'createToken']));
        $r->post('/jetons/{id}/supprimer', $this->requireUser([$espace, 'deleteToken']));
        $r->post('/profils/supprimer', $this->requireUser([$espace, 'deleteProfile']));
        $r->post('/mot-de-passe', $this->requireUser([$espace, 'updatePassword']));
        $r->post('/releves', $this->requireUser([$espace, 'saveReleve']));
        $r->post('/releves/{id}/lancer', $this->requireUser([$espace, 'launchReleve']));
        $r->post('/releves/{id}/supprimer', $this->requireUser([$espace, 'deleteReleve']));
        $r->get('/application/' . ApkStore::FILE, $this->requireUser([$espace, 'downloadApk']));

        // Administration
        $r->get('/admin', $this->requireAdmin([$admin, 'index']));
        $r->post('/admin/invitations', $this->requireAdmin([$admin, 'createInvitation']));
        $r->post('/admin/invitations/{id}/supprimer', $this->requireAdmin([$admin, 'deleteInvitation']));
        $r->post('/admin/comptes/{id}/supprimer', $this->requireAdmin([$admin, 'deleteUser']));
        $r->post('/admin/pages/{slug}', $this->requireAdmin([$admin, 'updatePage']));
        foreach ([MediaStore::KIND_LOGO, MediaStore::KIND_FAVICON] as $kind) {
            $r->post('/admin/' . $kind, $this->requireAdmin(fn (Request $q, array $u): Response => $admin->updateBrandImage($q, $u, $kind)));
            $r->get('/media/' . $kind . '/{name}', fn (Request $q, array $p): Response => $admin->brandImage($q, $kind, $p));
        }
    }

    public static function createMailer(Config $config, string $rootDir): Mailer
    {
        if ($config->get('MAIL_DRIVER', 'log') === 'smtp') {
            return new SmtpMailer(
                (string) $config->get('SMTP_HOST', 'smtp.hostinger.com'),
                $config->int('SMTP_PORT', 465),
                (string) $config->get('SMTP_ENCRYPTION', 'ssl'),
                (string) $config->get('SMTP_USER', ''),
                (string) $config->get('SMTP_PASSWORD', ''),
                (string) $config->get('MAIL_FROM', ''),
                (string) $config->get('MAIL_FROM_NAME', 'Widget Claude'),
            );
        }

        return new LogMailer($rootDir . '/storage/logs/mail.log');
    }

    public function handle(Request $request): Response
    {
        if (str_starts_with($request->path, '/api/')) {
            // L'API ne touche ni à la session ni au cookie « Rester connecté ».
            return $this->safely(fn (): Response => $this->router->dispatch($request), true);
        }

        $this->auth->resumeFromRememberCookie($request->cookie(AuthService::REMEMBER_COOKIE));
        $response = $this->dispatch($request);

        $cookie = $this->auth->takeRememberCookie();
        if ($cookie !== null) {
            $response = $response->withCookie(AuthService::REMEMBER_COOKIE, $cookie['value'], $cookie['expires'], $request->isSecure());
        }

        return $response;
    }

    private function dispatch(Request $request): Response
    {
        $this->view->share('currentUser', $this->auth->currentUser());
        $this->view->share('brandLogo', $this->settings->get('logo'));
        $this->view->share('brandFavicon', $this->settings->get('favicon'));

        if ($request->method === 'POST' && !$this->csrf->isValid($request->input('_csrf'))) {
            return Response::html(
                $this->view->render('error', [
                    'title' => 'Session expirée',
                    'message' => 'Ta session a expiré ou le formulaire est trop ancien. Recharge la page et réessaie.',
                ]),
                419,
            );
        }

        return $this->safely(fn (): Response => $this->router->dispatch($request), false);
    }

    private function safely(callable $run, bool $json): Response
    {
        try {
            return $run();
        } catch (\Throwable $e) {
            error_log((string) $e);
            $message = $this->config->bool('APP_DEBUG')
                ? $e->getMessage()
                : 'Une erreur inattendue est survenue. Réessaie dans un instant.';

            return $json
                ? Response::json(['ok' => false, 'error' => $message], 500)
                : Response::html($this->view->render('error', ['title' => 'Erreur', 'message' => $message]), 500);
        }
    }

    private function welcome(): Response
    {
        $page = $this->pages->find('accueil') ?? ['title' => 'Widget Claude', 'body' => ''];

        return Response::html($this->view->render('pages/accueil', ['title' => $page['title'], 'page' => $page]));
    }

    private function requireUser(callable $handler): callable
    {
        return function (Request $request, array $params) use ($handler): Response {
            $user = $this->auth->currentUser();
            if ($user === null) {
                return Response::redirect('/connexion');
            }

            return $params === [] ? $handler($request, $user) : $handler($request, $user, $params);
        };
    }

    private function requireAdmin(callable $handler): callable
    {
        return function (Request $request, array $params) use ($handler): Response {
            $user = $this->auth->currentUser();
            if ($user === null) {
                return Response::redirect('/connexion');
            }
            if ((int) $user['is_admin'] !== 1) {
                return Response::html(
                    $this->view->render('error', ['title' => 'Accès refusé', 'message' => 'Cette page est réservée aux administrateurs.']),
                    403,
                );
            }

            return $params === [] ? $handler($request, $user) : $handler($request, $user, $params);
        };
    }
}
