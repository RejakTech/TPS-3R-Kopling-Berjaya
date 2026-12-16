-- Fitur lupa password (aman dijalankan lebih dari sekali)
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS email VARCHAR(150) NULL UNIQUE;

CREATE TABLE IF NOT EXISTS password_resets (
  user_id INT NOT NULL PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  kedaluwarsa DATETIME NOT NULL,
  dibuat DATETIME NOT NULL
);