-- Suivi de plusieurs IA : un même nom de profil peut exister une fois par IA.
-- Les lignes existantes viennent toutes de Claude.
ALTER TABLE usage_snapshots
  ADD COLUMN provider VARCHAR(20) NOT NULL DEFAULT 'claude' AFTER user_id,
  DROP PRIMARY KEY,
  ADD PRIMARY KEY (user_id, provider, profile);
