<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Kalau sudah melakukan login, tidak perlu daftar lagi
if (isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Daftar Akun — Anhar Cinema';
$basePath  = '../';

$errorMsg = '';
$name     = '';
$email    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name            = trim($_POST['name'] ?? '');
    $email           = strtolower(trim($_POST['email'] ?? ''));
    $password        = $_POST['password'] ?? '';
    $passwordConfirm = $_POST['password_confirm'] ?? '';

    // Validasi input di sisi server
    if ($name === '' || $email === '' || $password === '') {
        $errorMsg = 'Semua kolom wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Format email tidak valid.';
    } elseif (strlen($password) < 8) {
        $errorMsg = 'Password minimal 8 karakter.';
    } elseif ($password !== $passwordConfirm) {
        $errorMsg = 'Konfirmasi password tidak sama.';
    } else {
        try {
            // Cek apakah email sudah dipakai
            $cekStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $cekStmt->execute([':email' => $email]);

            if ($cekStmt->fetch()) {
                $errorMsg = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
            } else {
                // Hash password pakai bcrypt sebelum disimpan ke database
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                // Role SELALU dipaksa 'customer' di server (jangan pernah ambil dari form)
                $insertStmt = $pdo->prepare(
                    "INSERT INTO users (name, email, password, role)
                     VALUES (:name, :email, :password, 'customer')"
                );
                $insertStmt->execute([
                    ':name'     => $name,
                    ':email'    => $email,
                    ':password' => $hashedPassword,
                ]);

                // Arahkan ke halaman login dengan penanda sukses
                header('Location: login.php?registered=1');
                exit;
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errorMsg = 'Email sudah terdaftar.';
            } else {
                $errorMsg = 'Gagal mendaftar. Silakan coba lagi.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-section">
  <div class="auth-card">
    <h2>Buat Akun</h2>
    <p class="auth-subtitle">Daftar untuk memesan tiket dan menyimpan e-ticket kamu.</p>

    <?php if ($errorMsg !== ''): ?>
      <div class="alert-box"><?= htmlspecialchars($errorMsg) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <div class="form-group">
        <label for="name">Nama Lengkap</label>
        <input type="text" id="name" name="name" class="form-input" value="<?= htmlspecialchars($name) ?>" required placeholder="Contoh: Karina Yoo">
      </div>

      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-input" value="<?= htmlspecialchars($email) ?>" required placeholder="nama@email.com">
      </div>

      <div class="form-group">
        <label for="password">Password (minimal 8 karakter)</label>
        <input type="password" id="password" name="password" class="form-input" required minlength="8" placeholder="••••••">
      </div>

      <div class="form-group">
        <label for="password_confirm">Konfirmasi Password</label>
        <input type="password" id="password_confirm" name="password_confirm" class="form-input" required minlength="8" placeholder="Ulangi password">
      </div>

      <button type="submit" class="btn-primary auth-submit">Daftar Sekarang</button>
    </form>

    <p class="auth-footer">
      Sudah punya akun? <a href="login.php">Masuk di sini</a>
    </p>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>