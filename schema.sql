-- Tabelas do analytics (MySQL 8). Idempotente: pode rodar num banco que já as tenha.
-- Em instalação nova, o site vem antes das contas: analytics_sites.cliente_id é opcional,
-- e a conta aponta para o site por analytics_clientes.site_id.

CREATE TABLE IF NOT EXISTS analytics_clientes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  ativo TINYINT(1) DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  site_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- token guarda o SHA-256 do token de sessão, nunca o token.
CREATE TABLE IF NOT EXISTS analytics_sessoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT UNSIGNED NOT NULL,
  token CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_an_sess_exp (expires_at),
  FOREIGN KEY (cliente_id) REFERENCES analytics_clientes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS analytics_sites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cliente_id INT UNSIGNED NULL,
  nome VARCHAR(120) NOT NULL,
  site_key CHAR(32) NOT NULL UNIQUE,
  dominio VARCHAR(150),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (cliente_id) REFERENCES analytics_clientes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS analytics_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  visitor_id CHAR(32) NOT NULL,
  tipo ENUM('pageview','whatsapp_click','checkout_click','video_play','scroll','page_time') NOT NULL,
  label VARCHAR(60),
  path VARCHAR(255),
  referrer VARCHAR(255),
  utm_source VARCHAR(80),
  utm_medium VARCHAR(80),
  utm_campaign VARCHAR(120),
  device ENUM('mobile','desktop','other') DEFAULT 'other',
  meta JSON,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_an_ev_main (site_id, tipo, created_at),
  INDEX idx_an_ev_date (site_id, created_at),
  FOREIGN KEY (site_id) REFERENCES analytics_sites(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Falhas de login para o limite de tentativas (o login também cria esta tabela sozinho).
CREATE TABLE IF NOT EXISTS analytics_login_falhas (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email (email, created_at),
  INDEX idx_ip (ip, created_at)
);
