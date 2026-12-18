-- Relevés programmés lancés par le site : dépôt GitHub de chaque compte et jeton GitHub chiffré
-- (droit « Actions » sur ce seul dépôt). Le jeton d'abonnement Claude reste dans les secrets GitHub.
CREATE TABLE github_releves (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        BIGINT UNSIGNED NOT NULL,
  repo           VARCHAR(140) NOT NULL,
  workflow       VARCHAR(100) NOT NULL,
  ref            VARCHAR(100) NOT NULL,
  token_enc      TEXT NOT NULL,
  token_hint     VARCHAR(12) NOT NULL,
  last_run_at    DATETIME NULL,
  last_ok_at     DATETIME NULL,
  last_status    VARCHAR(255) NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_github_releves (user_id, repo, workflow),
  CONSTRAINT fk_github_releves_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
