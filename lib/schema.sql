-- Previsto Cantieri - schema database (MySQL 5.7+ / MariaDB 10.2+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS utenti (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  nome VARCHAR(120) NOT NULL DEFAULT '',
  email VARCHAR(160) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL,
  ruolo ENUM('admin','operatore','lettura') NOT NULL DEFAULT 'lettura',
  attivo TINYINT(1) NOT NULL DEFAULT 1,
  cambio_password TINYINT(1) NOT NULL DEFAULT 0,
  creato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultimo_accesso DATETIME NULL,
  UNIQUE KEY uk_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clienti (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ragione_sociale VARCHAR(200) NOT NULL,
  partita_iva VARCHAR(20) NOT NULL DEFAULT '',
  codice_fiscale VARCHAR(20) NOT NULL DEFAULT '',
  indirizzo VARCHAR(200) NOT NULL DEFAULT '',
  cap VARCHAR(10) NOT NULL DEFAULT '',
  citta VARCHAR(100) NOT NULL DEFAULT '',
  provincia VARCHAR(4) NOT NULL DEFAULT '',
  email VARCHAR(160) NOT NULL DEFAULT '',
  pec VARCHAR(160) NOT NULL DEFAULT '',
  telefono VARCHAR(40) NOT NULL DEFAULT '',
  codice_sdi VARCHAR(10) NOT NULL DEFAULT '',
  referente VARCHAR(120) NOT NULL DEFAULT '',
  note TEXT NULL,
  attivo TINYINT(1) NOT NULL DEFAULT 1,
  versione INT NOT NULL DEFAULT 1,
  aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
  KEY k_ragione (ragione_sociale)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cantieri (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_riga INT NOT NULL,
  cliente_id INT NOT NULL,
  nome VARCHAR(200) NOT NULL,
  inizio DATE NULL,
  fine DATE NULL,
  gestione_festivi VARCHAR(40) NOT NULL DEFAULT 'Previsto',
  ore TEXT NOT NULL,
  versione INT NOT NULL DEFAULT 1,
  aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
  UNIQUE KEY uk_cant_riga (id_riga),
  KEY k_cliente (cliente_id),
  CONSTRAINT fk_cant_cliente FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assunzioni (
  id INT AUTO_INCREMENT PRIMARY KEY,
  id_riga INT NOT NULL,
  cantiere_id INT NOT NULL,
  dipendente VARCHAR(160) NOT NULL,
  cantiere_testo VARCHAR(200) NOT NULL DEFAULT '',
  inizio DATE NULL,
  fine DATE NULL,
  ore TEXT NOT NULL,
  aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
  UNIQUE KEY uk_ass_riga (id_riga),
  KEY k_cantiere (cantiere_id),
  CONSTRAINT fk_ass_cantiere FOREIGN KEY (cantiere_id) REFERENCES cantieri(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS festivi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  data DATE NOT NULL,
  descrizione VARCHAR(160) NOT NULL DEFAULT '',
  chiave_cantiere VARCHAR(120) NOT NULL DEFAULT '',
  KEY k_data (data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tentativi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  username VARCHAR(60) NOT NULL DEFAULT '',
  ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_ip_ts (ip, ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS registro (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ts DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  utente VARCHAR(60) NOT NULL DEFAULT '',
  azione VARCHAR(40) NOT NULL,
  dettaglio VARCHAR(255) NOT NULL DEFAULT '',
  KEY k_ts (ts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attivita_extra (
  id INT AUTO_INCREMENT PRIMARY KEY,
  anno SMALLINT NOT NULL,
  mese TINYINT NOT NULL,
  cliente_id INT NULL,
  cantiere VARCHAR(200) NOT NULL DEFAULT '',
  dipendente VARCHAR(160) NOT NULL,
  ore TEXT NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  aggiornato DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  aggiornato_da VARCHAR(60) NOT NULL DEFAULT '',
  KEY k_periodo (anno, mese),
  CONSTRAINT fk_extra_cliente FOREIGN KEY (cliente_id) REFERENCES clienti(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
