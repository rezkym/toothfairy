-- Dijalankan otomatis oleh image MySQL HANYA saat volume data masih kosong (inisialisasi pertama).
-- Membuat database terpisah untuk automated test (Pest) agar data development tidak terhapus.
CREATE DATABASE IF NOT EXISTS toothfairy_poli_gigi_testing
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

GRANT ALL PRIVILEGES ON toothfairy_poli_gigi_testing.* TO 'toothfairy'@'%';
