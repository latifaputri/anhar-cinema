<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$pageTitle = 'Masuk — Anhar Cinema';
$basePath  = '../';

$errorMsg   = '';
$successMsg = isset($_GET['registered']) ? 'Akun berhasil dibuat! Silakan masuk.' : '';
$email      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $errorMsg = 'Email dan password wajib diisi.';
    } else {
        // Ambil user berdasarkan email (kolom password diambil hanya untuk diverifikasi)
        $stmt = $pdo->prepare(
            'SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        // Verifikasi hash password dengan password_verify()
        if (!$user || !password_verify($password, $user['password'])) {
            // Pesan sengaja dibuat umum agar penyerang tidak tahu mana email yang terdaftar
            $errorMsg = 'Email atau password salah.';
        } else {
            // Ganti ID session setelah login untuk mencegah serangan session fixation
            session_regenerate_id(true);

            // Simpan data penting ke session (JANGAN pernah simpan password di session)
            $_SESSION['user'] = [
                'id'    => (int)$user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ];

            // Kembalikan ke halaman sebelumnya jika ada (misal dari seats.php)
            if (!empty($_SESSION['after_login'])) {
                $target = $_SESSION['after_login'];
                unset($_SESSION['after_login']);
                header('Location: ' . $target);
                exit;
            }

            // Nanti di Tahap 5, admin bisa langsung diarahkan ke ../admin/dashboard.php
            header('Location: ../index.php');
            exit;
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-section">
  <div class="auth-card">
    <h2>Masuk</h2>
    <p class="auth-subtitle">Masuk ke akun Anhar Cinema untuk melanjutkan pemesanan.</p>

    <?php if ($successMsg !== ''): ?>
      <div class="alert-box success"><?= htmlspecialchars($successMsg) ?></div>
    <?php endif; ?>

    <?php if ($errorMsg !== ''): ?>
      <div class="alert-box"><?= htmlspecialchars($errorMsg) ?></div>
    <?php endif; ?>

    <form method="POST" action="">
      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" class="form-input" value="<?= htmlspecialchars($email) ?>" required placeholder="nama@email.com">
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" class="form-input" required placeholder="••••••">
      </div>

      <button type="submit" class="btn-primary auth-submit">Masuk</button>
    </form>

    <p class="auth-footer">
      Belum punya akun? <a href="register.php">Daftar dulu</a>
    </p>
  </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>