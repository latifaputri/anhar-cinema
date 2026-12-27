<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$pageTitle   = $pageTitle ?? 'Anhar Cinema';
// Kosong ('') untuk halaman root, '../' untuk halaman di dalam subfolder (auth/, admin/)
$basePath    = $basePath ?? '';
$currentUser = $_SESSION['user'] ?? null;

// Cache busting: angka versi berubah otomatis setiap app.css disimpan
$cssFile    = __DIR__ . '/../assets/css/app.css';
$cssVersion = file_exists($cssFile) ? filemtime($cssFile) : '1';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle) ?></title>
  <link rel="stylesheet" href="<?= htmlspecialchars($basePath) ?>assets/css/app.css?v=<?= $cssVersion ?>">
</head>
<body>

<div class="navbar-wrap">
  <header class="navbar">
    <a href="<?= htmlspecialchars($basePath) ?>index.php" class="brand">
      <span class="brand-dot"></span>
      ANHAR
      <span>CINEMA</span>
    </a>

    <nav class="nav-links">
      <a href="<?= htmlspecialchars($basePath) ?>index.php#now-showing">Sedang Tayang</a>
      <a href="<?= htmlspecialchars($basePath) ?>index.php#coming-soon">Akan Datang</a>
      <a href="<?= htmlspecialchars($basePath) ?>jadwal.php">Jadwal</a>
      <a href="<?= htmlspecialchars($basePath) ?>riwayat.php">Riwayat</a>
      <?php if ($currentUser && ($currentUser['role'] ?? '') === 'admin'): ?>
        <a href="<?= htmlspecialchars($basePath) ?>admin/dashboard.php">Admin</a>
      <?php endif; ?>
    </nav>

    <?php if ($currentUser): ?>
      <div style="display:flex;align-items:center;gap:12px;">
        <span style="font-size:0.84rem;color:var(--text-muted);">
          Halo, <strong style="color:var(--text-main);"><?= htmlspecialchars($currentUser['name']) ?></strong>
        </span>
        <a href="<?= htmlspecialchars($basePath) ?>auth/logout.php" class="nav-cta">Keluar</a>
      </div>
    <?php else: ?>
      <a href="<?= htmlspecialchars($basePath) ?>auth/login.php" class="nav-cta">Masuk</a>
    <?php endif; ?>
  </header>
</div>