<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Session;
use App\Repository\InvitationRepository;
use App\Repository\LoginAttemptRepository;
use App\Repository\PasswordResetRepository;
use App\Repository\RememberTokenRepository;
use App\Repository\UserRepository;

/**
 * Inscription, connexion, déconnexion et réinitialisation du mot de passe.
 */
final class AuthService
{
    public const MIN_PASSWORD_LENGTH = 10;
    public const MAX_ATTEMPTS_PER_EMAIL = 5;
    public const MAX_ATTEMPTS_PER_IP = 20;
    public const ATTEMPT_WINDOW_MINUTES = 15;
    public const RESET_VALID_MINUTES = 60;
    public const REMEMBER_COOKIE = 'widgetclaude_remember';
    public const REMEMBER_DAYS = 30;

    private const SESSION_USER_KEY = 'user_id';

    public function __construct(
        private readonly UserRepository $users,
        private readonly LoginAttemptRepository $attempts,
        private readonly PasswordResetRepository $resets,
        private readonly InvitationRepository $invitations,
        private readonly Session $session,
        private readonly Mailer $mailer,
        private readonly string $appUrl,
        private readonly ?RememberTokenRepository $remember = null,
    ) {
    }

    /**
     * Cookie « Rester connecté » à poser (valeur + date d'expiration) ou à effacer (valeur vide)
     * sur la prochaine réponse. App se charge de l'ajouter à la réponse.
     *
     * @var array{value: string, expires: int}|null
     */
    private ?array $pendingRememberCookie = null;

    /** @return array{value: string, expires: int}|null */
    public function takeRememberCookie(): ?array
    {
        $cookie = $this->pendingRememberCookie;
        $this->pendingRememberCookie = null;

        return $cookie;
    }

    /**
     * Reconnecte automatiquement grâce au cookie « Rester connecté » quand la session a expiré.
     * Un cookie invalide ou expiré est effacé.
     */
    public function resumeFromRememberCookie(?string $cookie): void
    {
        if ($cookie === null || $cookie === '' || $this->remember === null || $this->currentUserId() !== null) {
            return;
        }

        $userId = $this->remember->consume($cookie, self::REMEMBER_DAYS);
        if ($userId === null || $this->users->findById($userId) === null) {
            $this->forgetRememberCookie();

            return;
        }

        $this->logIn($userId);
        // Prolonge aussi le cookie côté navigateur (durée glissante).
        $this->pendingRememberCookie = ['value' => $cookie, 'expires' => time() + self::REMEMBER_DAYS * 86400];
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Peut-on afficher le formulaire d'inscription avec ce jeton d'invitation ?
     */
    public function canRegister(string $invitationToken): bool
    {
        return $this->invitations->findValid($invitationToken) !== null;
    }

    /** Email imposé par l'invitation, s'il y en a un. */
    public function invitedEmail(string $invitationToken): ?string
    {
        $email = $this->invitations->findValid($invitationToken)['email'] ?? null;

        return is_string($email) && $email !== '' ? $email : null;
    }

    /**
     * L'inscription se fait uniquement sur invitation : une invitation valide est obligatoire.
     *
     * @return array<string, string> erreurs par champ (vide si l'inscription a réussi)
     */
    public function register(
        string $email,
        string $displayName,
        string $password,
        string $confirmation,
        string $invitationToken = '',
    ): array {
        $email = self::normalizeEmail($email);
        $displayName = trim($displayName);
        $invitation = $this->invitations->findValid($invitationToken);

        if ($invitation === null) {
            return ['invitation' => "L'inscription se fait sur invitation. Ce lien d'invitation est invalide ou a expiré."];
        }

        $errors = [];
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 255) {
            $errors['email'] = 'Saisis une adresse email valide.';
        } elseif (!empty($invitation['email'])
            && self::normalizeEmail((string) $invitation['email']) !== $email) {
            $errors['email'] = 'Cette invitation est réservée à une autre adresse email.';
        }
        if ($displayName === '' || mb_strlen($displayName) > 100) {
            $errors['display_name'] = 'Indique un nom de 1 à 100 caractères.';
        }
        $errors += $this->validatePassword($password, $confirmation);

        if (!isset($errors['email']) && $this->users->findByEmail($email) !== null) {
            $errors['email'] = 'Un compte existe déjà avec cette adresse. Connecte-toi ou réinitialise ton mot de passe.';
        }
        if ($errors !== []) {
            return $errors;
        }

        $userId = $this->users->create($email, $displayName, password_hash($password, PASSWORD_DEFAULT));
        $this->invitations->markUsed((int) $invitation['id'], $userId);
        $this->logIn($userId);

        return [];
    }

    /**
     * @return string|null message d'erreur, ou null si la connexion a réussi
     */
    public function attempt(string $email, string $password, string $ip, bool $remember = false): ?string
    {
        $email = self::normalizeEmail($email);

        if ($this->attempts->countForEmail($email, self::ATTEMPT_WINDOW_MINUTES) >= self::MAX_ATTEMPTS_PER_EMAIL
            || $this->attempts->countForIp($ip, self::ATTEMPT_WINDOW_MINUTES) >= self::MAX_ATTEMPTS_PER_IP) {
            return sprintf(
                'Trop de tentatives. Réessaie dans %d minutes ou réinitialise ton mot de passe.',
                self::ATTEMPT_WINDOW_MINUTES,
            );
        }

        $user = $this->users->findByEmail($email);
        // Même vérification (et même durée) que l'email existe ou non.
        $hash = $user['password_hash'] ?? self::dummyHash();
        if ($user === null || !password_verify($password, (string) $hash)) {
            $this->attempts->record($email, $ip);

            return 'Email ou mot de passe incorrect.';
        }

        if (password_needs_rehash((string) $hash, PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash((int) $user['id'], password_hash($password, PASSWORD_DEFAULT));
        }

        $this->attempts->clearForEmail($email);
        $this->logIn((int) $user['id']);
        if ($remember && $this->remember !== null) {
            $this->pendingRememberCookie = [
                'value' => $this->remember->create((int) $user['id'], self::REMEMBER_DAYS),
                'expires' => time() + self::REMEMBER_DAYS * 86400,
            ];
        }

        return null;
    }

    /** @param string|null $rememberCookie cookie « Rester connecté » de cet appareil, à invalider */
    public function logOut(?string $rememberCookie = null): void
    {
        if ($rememberCookie !== null && $rememberCookie !== '') {
            $this->remember?->delete($rememberCookie);
            $this->forgetRememberCookie();
        }
        $this->session->clear();
        $this->session->regenerate();
    }

    public function currentUserId(): ?int
    {
        $id = $this->session->get(self::SESSION_USER_KEY);

        return is_int($id) ? $id : null;
    }

    /** @return array<string, mixed>|null */
    public function currentUser(): ?array
    {
        $id = $this->currentUserId();

        return $id === null ? null : $this->users->findById($id);
    }

    /**
     * Envoie un lien de réinitialisation si un compte existe.
     * Ne révèle jamais si l'adresse est inscrite.
     */
    public function requestPasswordReset(string $email): void
    {
        $user = $this->users->findByEmail(self::normalizeEmail($email));
        if ($user === null) {
            return;
        }

        $token = $this->resets->create((int) $user['id'], self::RESET_VALID_MINUTES);
        $link = rtrim($this->appUrl, '/') . '/reinitialiser?token=' . $token;

        $this->mailer->send(
            (string) $user['email'],
            'Réinitialisation de ton mot de passe Widget Claude',
            "Bonjour {$user['display_name']},\n\n"
            . "Pour choisir un nouveau mot de passe, ouvre ce lien (valable 1 heure) :\n{$link}\n\n"
            . "Si tu n'es pas à l'origine de cette demande, ignore simplement cet email.\n\nWidget Claude",
        );
    }

    public function isResetTokenValid(string $token): bool
    {
        return $token !== '' && $this->resets->findValidUserId($token) !== null;
    }

    /**
     * @return array<string, string> erreurs par champ (vide si le mot de passe a été changé)
     */
    public function resetPassword(string $token, string $password, string $confirmation): array
    {
        $userId = $token === '' ? null : $this->resets->findValidUserId($token);
        if ($userId === null) {
            return ['token' => 'Ce lien a expiré ou a déjà servi. Demande un nouveau lien.'];
        }

        $errors = $this->validatePassword($password, $confirmation);
        if ($errors !== []) {
            return $errors;
        }

        $this->users->updatePasswordHash($userId, password_hash($password, PASSWORD_DEFAULT));
        $this->resets->markUsed($token);
        // Nouveau mot de passe : les appareils restés connectés doivent se reconnecter.
        $this->remember?->deleteForUser($userId);
        $this->forgetRememberCookie();
        $user = $this->users->findById($userId);
        if ($user !== null) {
            $this->attempts->clearForEmail((string) $user['email']);
        }
        $this->logIn($userId);

        return [];
    }

    /**
     * Changement du mot de passe depuis le profil : le mot de passe actuel est demandé.
     * Les autres appareils restés connectés doivent ensuite se reconnecter.
     *
     * @return array<string, string> erreurs par champ (vide si le mot de passe a été changé)
     */
    public function changePassword(int $userId, string $current, string $password, string $confirmation): array
    {
        $user = $this->users->findById($userId);
        if ($user === null || !password_verify($current, (string) $user['password_hash'])) {
            return ['current_password' => 'Le mot de passe actuel est incorrect.'];
        }
        $errors = $this->validatePassword($password, $confirmation);
        if ($errors === [] && $password === $current) {
            $errors['password'] = "Choisis un mot de passe différent de l'actuel.";
        }
        if ($errors !== []) {
            return $errors;
        }

        $this->users->updatePasswordHash($userId, password_hash($password, PASSWORD_DEFAULT));
        $this->remember?->deleteForUser($userId);
        $this->forgetRememberCookie();
        $this->logIn($userId);

        return [];
    }

    /** @return array<string, string> */
    private function validatePassword(string $password, string $confirmation): array
    {
        $errors = [];
        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $errors['password'] = sprintf('Choisis un mot de passe d\'au moins %d caractères.', self::MIN_PASSWORD_LENGTH);
        } elseif (strlen($password) > 72 && PASSWORD_DEFAULT === PASSWORD_BCRYPT) {
            $errors['password'] = 'Choisis un mot de passe de 72 caractères au maximum.';
        }
        if ($password !== $confirmation) {
            $errors['password_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
        }

        return $errors;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    }

    private function forgetRememberCookie(): void
    {
        $this->pendingRememberCookie = ['value' => '', 'expires' => time() - 3600];
    }

    private function logIn(int $userId): void
    {
        $this->session->regenerate();
        $this->session->set(self::SESSION_USER_KEY, $userId);
    }
}
