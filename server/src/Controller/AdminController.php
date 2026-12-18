<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Repository\AppSettingsRepository;
use App\Repository\InvitationRepository;
use App\Repository\PageRepository;
use App\Repository\UserRepository;
use App\Service\Mailer;
use App\Service\MediaException;
use App\Service\MediaStore;

/**
 * Administration : invitations (seul moyen de créer un compte), comptes, textes des pages, logo et favicon.
 * Accessible uniquement aux comptes administrateurs (contrôle fait dans App).
 */
final class AdminController
{
    public const INVITATION_VALID_DAYS = 14;
    private const MAX_TITLE_LENGTH = 120;
    private const MAX_BODY_LENGTH = 20000;

    public function __construct(
        private readonly View $view,
        private readonly Session $session,
        private readonly AppSettingsRepository $settings,
        private readonly InvitationRepository $invitations,
        private readonly UserRepository $users,
        private readonly PageRepository $pages,
        private readonly Mailer $mailer,
        private readonly string $appUrl,
        private readonly MediaStore $media,
    ) {
    }

    /** @param array<string, mixed> $admin */
    public function index(Request $request, array $admin): Response
    {
        return Response::html($this->view->render('admin/index', [
            'title' => 'Administration',
            'invitations' => $this->invitations->recent(),
            'users' => $this->users->all(),
            'pages' => $this->pages->all(),
            'newLink' => $this->session->pull('admin_new_invitation_link'),
            'errors' => $this->session->pull('admin_errors', []),
            'logo' => $this->settings->get('logo'),
            'favicon' => $this->settings->get('favicon'),
            'adminId' => (int) $admin['id'],
        ]));
    }

    /** @param array<string, mixed> $admin */
    public function createInvitation(Request $request, array $admin): Response
    {
        $email = mb_strtolower(trim((string) $request->input('email', '')));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->session->set('admin_errors', ['invitation_email' => 'Saisis une adresse email valide, ou laisse le champ vide.']);

            return Response::redirect('/admin#invitations');
        }

        $token = $this->invitations->create($email === '' ? null : $email, (int) $admin['id'], self::INVITATION_VALID_DAYS);
        $link = rtrim($this->appUrl, '/') . '/inscription?invitation=' . $token;
        $this->session->set('admin_new_invitation_link', $link);

        if ($email !== '' && $request->input('send_email') === '1') {
            try {
                $this->mailer->send(
                    $email,
                    'Invitation à Widget Claude',
                    "Bonjour,\n\n{$admin['display_name']} t'invite à créer ton compte sur Widget Claude, "
                    . "pour suivre tes seuils Claude (5 heures et hebdomadaire) sur ton téléphone.\n\n"
                    . 'Crée ton compte avec ce lien (valable ' . self::INVITATION_VALID_DAYS . " jours) :\n{$link}\n\nWidget Claude",
                );
                $this->session->flash('success', "L'invitation a été envoyée à {$email}.");
            } catch (\RuntimeException $e) {
                error_log($e->getMessage());
                $this->session->flash('error', "L'email n'a pas pu être envoyé. Copie le lien ci-dessous et transmets-le toi-même.");
            }
        } else {
            $this->session->flash('success', "L'invitation est créée. Copie le lien ci-dessous et transmets-le.");
        }

        return Response::redirect('/admin#invitations');
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, string> $params
     */
    public function deleteInvitation(Request $request, array $admin, array $params): Response
    {
        $this->invitations->delete((int) $params['id']);
        $this->session->flash('success', "L'invitation est supprimée.");

        return Response::redirect('/admin#invitations');
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, string> $params
     */
    public function deleteUser(Request $request, array $admin, array $params): Response
    {
        $id = (int) $params['id'];
        $user = $this->users->findById($id);
        if ($user === null || $id === (int) $admin['id']) {
            $this->session->flash('error', 'Tu ne peux pas supprimer ton propre compte.');

            return Response::redirect('/admin#comptes');
        }
        if ($request->input('confirm_email') !== $user['email']) {
            $this->session->set('admin_errors', ['delete_' . $id => "Recopie l'adresse {$user['email']} pour confirmer."]);

            return Response::redirect('/admin#comptes');
        }
        $this->users->delete($id);
        $this->session->flash('success', "Le compte {$user['email']} et ses jetons sont supprimés.");

        return Response::redirect('/admin#comptes');
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, string> $params
     */
    public function updatePage(Request $request, array $admin, array $params): Response
    {
        $slug = $params['slug'];
        if ($this->pages->find($slug) === null) {
            return Response::redirect('/admin#pages');
        }
        $title = trim((string) $request->input('title', ''));
        $body = trim(str_replace("\r\n", "\n", (string) $request->input('body', '')));
        $errors = [];
        if ($title === '' || mb_strlen($title) > self::MAX_TITLE_LENGTH) {
            $errors['page_title_' . $slug] = 'Donne un titre de 1 à ' . self::MAX_TITLE_LENGTH . ' caractères.';
        }
        if (mb_strlen($body) > self::MAX_BODY_LENGTH) {
            $errors['page_body_' . $slug] = 'Le texte est trop long (' . self::MAX_BODY_LENGTH . ' caractères au maximum).';
        }
        if ($errors !== []) {
            $this->session->set('admin_errors', $errors);

            return Response::redirect('/admin#page-' . $slug);
        }
        $this->pages->update($slug, $title, $body);
        $this->session->flash('success', "La page « {$title} » est enregistrée.");

        return Response::redirect('/admin#page-' . $slug);
    }

    /**
     * Logo ou favicon du site : envoi d'une image, ou retour à celui par défaut.
     *
     * @param array<string, mixed> $admin
     */
    public function updateBrandImage(Request $request, array $admin, string $kind): Response
    {
        $label = $kind === MediaStore::KIND_LOGO ? 'Le logo' : 'Le favicon';
        $previous = $this->settings->get($kind);

        if ($request->input('action') === 'defaut') {
            $this->settings->set($kind, null);
            $this->media->delete(is_string($previous) ? $previous : null);
            $this->session->flash('success', $label . ' par défaut est de retour.');

            return Response::redirect('/admin#apparence');
        }

        $file = $request->file($kind);
        try {
            if ($file === null) {
                throw new MediaException('Choisis une image sur ton appareil.');
            }
            $name = $this->media->store($file, $kind);
        } catch (MediaException $e) {
            $this->session->set('admin_errors', [$kind => $e->getMessage()]);

            return Response::redirect('/admin#apparence');
        }
        $this->settings->set($kind, $name);
        $this->media->delete(is_string($previous) ? $previous : null);
        $this->session->flash('success', $label . ' a été mis à jour.');

        return Response::redirect('/admin#apparence');
    }

    /**
     * Sert le logo ou le favicon en cours (pages publiques comprises).
     *
     * @param array<string, string> $params
     */
    public function brandImage(Request $request, string $kind, array $params): Response
    {
        if ($this->settings->get($kind) !== $params['name']) {
            return new Response('Image introuvable.', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return $this->media->response($params['name'], false);
    }
}
