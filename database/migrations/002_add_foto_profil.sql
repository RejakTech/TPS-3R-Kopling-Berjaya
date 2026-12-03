-- =========================================
-- MIGRATION: MENAMBAHKAN FOTO PROFIL WARGA
-- =========================================
ALTER TABLE users
ADD COLUMN foto_profil VARCHAR(255) NULL DEFAULT NULL
AFTER alamat;
