-- Data contoh awal (seed) untuk database anhar_cinema
-- Jalankan file ini di phpMyAdmin SETELAH database.sql berhasil di-import.
-- Aman dijalankan pada tabel yang masih kosong.

USE `anhar_cinema`;

-- 1. Akun contoh (password sudah di-hash pakai bcrypt / password_hash PHP)
-- Admin    : admin@anhar.test  | password: admin123
-- Customer : budi@anhar.test   | password: user123
INSERT INTO `users` (`name`, `email`, `password`, `role`) VALUES
('Admin Anhar', 'admin@anhar.test', '$2y$10$L423SL5KORGArECe5NGOZOIB9PjaLzM.VChASvXcfvaqReJCbOZQ6', 'admin'),
('Budi Santoso', 'budi@anhar.test', '$2y$10$ZaqUAiDJ3YGFqJN3cfZQj.WSMUzac34SxhO6d1OVtUQrWTRyGkG2K', 'customer');

-- 2. Data studio (ukuran baris & kolom berbeda agar denah kursi dinamis terlihat jelas)
INSERT INTO `studios` (`name`, `rows_count`, `cols_count`) VALUES
('Studio 1 (Regular)', 6, 8),
('Studio 2 (Dolby)', 8, 10),
('Studio 3 (VIP)', 4, 6);

-- 3. Data film (3 sedang tayang, 2 akan datang)
-- poster_url dibiarkan NULL dulu agar tampil placeholder gradasi (tidak broken image).
-- Nanti bisa diisi path gambar atau lewat fitur Upload Poster di panel Admin.
INSERT INTO `films` (`title`, `genre`, `duration_minutes`, `synopsis`, `poster_url`, `status`) VALUES
('Jejak Cahaya', 'Drama', 118, 'Seorang fotografer muda kembali ke Bandung untuk menyelesaikan proyek dokumenter terakhir mendiang ayahnya.', NULL, 'now_showing'),
('Orbit Terakhir', 'Sci-Fi', 132, 'Awak stasiun luar angkasa harus mengambil keputusan sulit ketika komunikasi dengan Bumi terputus selama 72 jam.', NULL, 'now_showing'),
('Lorong Malam', 'Thriller', 104, 'Penjaga gedung tua menemukan rekaman CCTV aneh yang berulang setiap pukul 02.13 dini hari.', NULL, 'now_showing'),
('Rimba Nusantara', 'Petualangan', 125, 'Tim ekspedisi mahasiswa menelusuri hutan pedalaman untuk mendokumentasikan flora langka.', NULL, 'coming_soon'),
('Nada di Ujung Hujan', 'Romansa', 110, 'Dua musisi indie bertemu kembali dalam sebuah festival musik kecil di kota hujan.', NULL, 'coming_soon');

-- 4. Jadwal tayang (pakai CURDATE() agar selalu relevan hari ini & besok)
INSERT INTO `showtimes` (`film_id`, `studio_id`, `show_date`, `show_time`, `price`) VALUES
(1, 1, CURDATE(), '13:00:00', 40000.00),
(1, 1, CURDATE(), '16:30:00', 45000.00),
(2, 2, CURDATE(), '15:00:00', 55000.00),
(2, 2, CURDATE(), '19:30:00', 60000.00),
(3, 3, CURDATE(), '20:00:00', 75000.00),
(1, 1, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '14:00:00', 40000.00),
(2, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '18:30:00', 55000.00),
(3, 3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '21:00:00', 75000.00);
