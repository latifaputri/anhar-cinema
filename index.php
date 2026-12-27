<?php
// Judul tab browser (dipakai di includes/header.php)
$pageTitle = 'Anhar Cinema — Pesan Tiket Bioskop';

// Koneksi database PDO ke MariaDB anhar_cinema
require_once __DIR__ . '/config/database.php';

// Ambil maksimal 8 film yang sedang tayang
$nowShowing = $pdo->query(
    "SELECT id, title, genre, duration_minutes, poster_url
     FROM films
     WHERE status = 'now_showing'
     ORDER BY id DESC
     LIMIT 8"
)->fetchAll();

// Ambil maksimal 8 film yang akan datang
$comingSoon = $pdo->query(
    "SELECT id, title, genre, duration_minutes, poster_url
     FROM films
     WHERE status = 'coming_soon'
     ORDER BY id DESC
     LIMIT 8"
)->fetchAll();

// Ambil total jumlah film sebenarnya untuk statistik Hero (tanpa terpotong LIMIT 8)
$totalNowShowing = (int)$pdo->query("SELECT COUNT(*) FROM films WHERE status = 'now_showing'")->fetchColumn();
$totalComingSoon = (int)$pdo->query("SELECT COUNT(*) FROM films WHERE status = 'coming_soon'")->fetchColumn();

// Jadikan film pertama dari now_showing sebagai Spotlight di sisi kanan Hero
$featured = $nowShowing[0] ?? null;

// Memanggil pembuka HTML + navbar floating pill + assets/css/app.css
require_once __DIR__ . '/includes/header.php';
?>

<!-- ===== HERO SPLIT 2 KOLOM: Headline di kiri, Spotlight film di kanan ===== -->
<section class="hero">
  <div>
    <span class="hero-badge">● Sistem Pemesanan Tiket Real-Time</span>
    <h1>Nonton film favorit, <span>pilih kursi</span> tanpa drama.</h1>
    <p class="hero-desc">
      Cek jadwal terbaru, amankan kursi studio pilihanmu dengan proteksi anti bentrok, dan simpan e-ticket langsung dari satu halaman.
    </p>

    <div class="hero-actions">
      <a href="#now-showing" class="btn-primary">Jelajahi Film →</a>
      <a href="jadwal.php" class="btn-ghost">Lihat Jadwal Hari Ini</a>
    </div>

    <!-- Statistik ringkas jumlah film dari database -->
    <div class="hero-stats">
      <div class="stat-item">
        <strong><?= $totalNowShowing ?></strong>
        <span>Sedang Tayang</span>
      </div>
      <div class="stat-item">
        <strong><?= $totalComingSoon ?></strong>
        <span>Segera Hadir</span>
      </div>
      <div class="stat-item">
        <strong>100%</strong>
        <span>Anti Double-Booking</span>
      </div>
    </div>
  </div>

  <!-- Kolom kanan: Kartu Spotlight film unggulan -->
  <aside class="hero-spotlight">
    <?php if ($featured && !empty($featured['poster_url'])): ?>
      <div class="spotlight-poster">
        <span class="spotlight-tag">Sedang Ramai</span>
        <img
          src="<?= htmlspecialchars($featured['poster_url']) ?>"
          alt="<?= htmlspecialchars($featured['title']) ?>"
          style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;"
        >
      </div>
    <?php else: ?>
      <div class="spotlight-poster">
        <span class="spotlight-tag">Featured</span>
        <div style="font-size:0.9rem;color:#e4e4e7;">
          Tambahkan poster film di tabel <code>films</code> untuk tampil di spotlight.
        </div>
      </div>
    <?php endif; ?>

    <div class="spotlight-info">
      <div>
        <h3><?= $featured ? htmlspecialchars($featured['title']) : 'Anhar Premiere' ?></h3>
        <p>
          <?= $featured
            ? htmlspecialchars($featured['genre']) . ' • ' . (int)$featured['duration_minutes'] . ' mnt'
            : 'Pengalaman bioskop modern' ?>
        </p>
      </div>
      <a href="<?= $featured ? 'detail.php?id=' . (int)$featured['id'] : '#now-showing' ?>" class="nav-cta">
        Pesan
      </a>
    </div>
  </aside>
</section>

<!-- ===== SECTION 1: Sedang Tayang ===== -->
<section class="section" id="now-showing">
  <div class="section-header">
    <div>
      <h2>Sedang Tayang</h2>
      <p>Pilih film yang ingin kamu tonton hari ini.</p>
    </div>
    <a href="jadwal.php">Semua jadwal →</a>
  </div>

  <?php if (empty($nowShowing)): ?>
    <p class="empty-state">Belum ada film yang sedang tayang. Tambahkan data ke tabel <code>films</code> di phpMyAdmin.</p>
  <?php else: ?>
    <div class="film-grid">
      <?php foreach ($nowShowing as $film): ?>
        <article class="film-card">
          <div class="film-poster-wrap">
            <span class="film-badge"><?= htmlspecialchars($film['genre']) ?></span>
            <?php if (!empty($film['poster_url'])): ?>
              <img src="<?= htmlspecialchars($film['poster_url']) ?>" alt="<?= htmlspecialchars($film['title']) ?>" class="film-poster">
            <?php else: ?>
              <div class="film-poster"></div>
            <?php endif; ?>
          </div>
          <div class="film-body">
            <div class="film-meta"><?= (int)$film['duration_minutes'] ?> menit</div>
            <h3 class="film-title"><?= htmlspecialchars($film['title']) ?></h3>
            <a href="detail.php?id=<?= (int)$film['id'] ?>" class="film-btn">Pilih Jadwal</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- ===== SECTION 2: Akan Datang ===== -->
<section class="section" id="coming-soon">
  <div class="section-header">
    <div>
      <h2>Akan Datang</h2>
      <p>Daftar film yang segera tayang di studio.</p>
    </div>
    <a href="jadwal.php">Cek jadwal →</a>
  </div>

  <?php if (empty($comingSoon)): ?>
    <p class="empty-state">Belum ada film yang akan datang saat ini.</p>
  <?php else: ?>
    <div class="film-grid">
      <?php foreach ($comingSoon as $film): ?>
        <article class="film-card">
          <div class="film-poster-wrap">
            <span class="film-badge"><?= htmlspecialchars($film['genre']) ?></span>
            <?php if (!empty($film['poster_url'])): ?>
              <img src="<?= htmlspecialchars($film['poster_url']) ?>" alt="<?= htmlspecialchars($film['title']) ?>" class="film-poster">
            <?php else: ?>
              <div class="film-poster"></div>
            <?php endif; ?>
          </div>
          <div class="film-body">
            <div class="film-meta"><?= (int)$film['duration_minutes'] ?> menit</div>
            <h3 class="film-title"><?= htmlspecialchars($film['title']) ?></h3>
            <a href="detail.php?id=<?= (int)$film['id'] ?>" class="film-btn">Detail Film</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php
// Memanggil footer bawah + penutup tag </body> dan </html>
require_once __DIR__ . '/includes/footer.php';
?>