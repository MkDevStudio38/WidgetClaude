-- Schéma initial du relais Widget Claude

CREATE TABLE users (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(255) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name  VARCHAR(100) NOT NULL,
  is_admin      TINYINT(1) NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Réglages globaux modifiables dans l'administration (logo, favicon…)
CREATE TABLE app_settings (
  name  VARCHAR(100) PRIMARY KEY,
  value JSON NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Invitations : seul moyen de créer un compte
CREATE TABLE invitations (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  email      VARCHAR(255) NULL,
  created_by BIGINT UNSIGNED NULL,
  expires_at DATETIME NOT NULL,
  used_by    BIGINT UNSIGNED NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_invitations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_invitations_user    FOREIGN KEY (used_by)    REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  used_at    DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_password_resets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(255) NOT NULL,
  ip           VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_login_attempts_email (email, attempted_at),
  KEY idx_login_attempts_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Connexion persistante (« Rester connecté ») : cookie « sélecteur:validateur », empreinte SHA-256 du validateur
CREATE TABLE remember_tokens (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        BIGINT UNSIGNED NOT NULL,
  selector       CHAR(24) NOT NULL UNIQUE,
  validator_hash CHAR(64) NOT NULL,
  expires_at     DATETIME NOT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at   DATETIME NULL,
  KEY idx_remember_user (user_id),
  KEY idx_remember_expires (expires_at),
  CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Jetons d'accès à l'API (script de status line et application Android). Empreinte SHA-256 seulement.
CREATE TABLE api_tokens (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT UNSIGNED NOT NULL,
  name         VARCHAR(60) NOT NULL,
  token_hash   CHAR(64) NOT NULL UNIQUE,
  token_hint   VARCHAR(12) NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  KEY idx_api_tokens_user (user_id),
  CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dernier état connu de chaque abonnement Claude (une ligne par compte et par profil, écrasée à chaque envoi)
CREATE TABLE usage_snapshots (
  user_id             BIGINT UNSIGNED NOT NULL,
  profile             VARCHAR(40) NOT NULL,
  five_hour_pct       DECIMAL(5,2) NULL,
  five_hour_resets_at DATETIME NULL,
  seven_day_pct       DECIMAL(5,2) NULL,
  seven_day_resets_at DATETIME NULL,
  session_cost_usd    DECIMAL(10,4) NULL,
  context_tokens      INT UNSIGNED NULL,
  model               VARCHAR(100) NULL,
  client_version      VARCHAR(30) NULL,
  received_at         DATETIME NOT NULL,
  PRIMARY KEY (user_id, profile),
  CONSTRAINT fk_usage_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Textes des pages, modifiables dans l'administration
CREATE TABLE pages (
  slug       VARCHAR(40) PRIMARY KEY,
  title      VARCHAR(120) NOT NULL,
  body       TEXT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO pages (slug, title, body) VALUES
  ('accueil', 'Widget Claude', 'Suis tes seuils Claude (5 heures et hebdomadaire) depuis l''écran d''accueil de ton téléphone Android.\n\nL''accès se fait sur invitation. Si tu as reçu un lien, ouvre-le pour créer ton compte.'),
  ('installation', 'Mise en place', 'Trois étapes : créer un jeton, installer le script de status line de Claude Code sur ton ordinateur, puis saisir l''adresse du site et un jeton dans l''application Android.\n\nLes pourcentages sont envoyés par Claude Code à chaque réponse. L''usage fait sur claude.ai ou l''application mobile apparaît à la réponse suivante de Claude Code.');
