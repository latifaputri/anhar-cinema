<?php
// Panggil koneksi database PDO dan helper autentikasi
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Riwayat pesanan hanya boleh dilihat oleh pengguna yang sudah login
requireLogin();

$pageTitle = 'Riwayat Pemesanan — Anhar Cinema';
$userId    = (int)currentUser()['id'];

// Otomatis kedaluwarsakan pesanan pending milik user ini yang sudah lewat batas waktu
$delExpiredSeats = $pdo->prepare(
    "DELETE bs
     FROM booking_seats bs
     JOIN bookings b ON b.id = bs.booking_id
     WHERE b.user_id = :user_id
       AND b.status = 'pending'
       AND b.expires_at <= NOW()"
);
$delExpiredSeats->execute([':user_id' => $userId]);

$updExpired = $pdo->prepare(
    "UPDATE bookings
     SET status = 'expired'
     WHERE user_id = :user_id
       AND status = 'pending'
       AND expires_at <= NOW()"
);
$updExpired->execute([':user_id' => $userId]);

// Filter status opsional dari URL (?status=pending|paid|cancelled|expired)
$allowedStatuses = ['pending', 'paid', 'cancelled', 'expired'];
$selectedStatus  = trim($_GET['status'] ?? '');
if (!in_array($selectedStatus, $allowedStatuses, true)) {
    $selectedStatus = '';
}

// Label status bahasa Indonesia
$statusLabels = [
    'pending'   => 'Menunggu Bayar',
    'paid'      => 'Lunas',
    'cancelled' => 'Batal',
    'expired'   => 'Kedaluwarsa',
];

// Query daftar pesanan milik user + daftar kursi (digabung pakai GROUP_CONCAT) + status bukti bayar
$sql = "SELECT b.id, b.booking_code, b.showtime_id, b.total_price, b.status, b.expires_at, b.created_at,
               s.show_date, s.show_time,
               f.id AS film_id, f.title AS film_title,
               st.name AS studio_name,
               GROUP_CONCAT(bs.seat_code ORDER BY bs.seat_code SEPARATOR ', ') AS seat_list,
               p.method AS payment_method,
               p.proof_url AS payment_proof
        FROM bookings b
        JOIN showtimes s ON s.id = b.showtime_id
        JOIN films f ON f.id = s.film_id
        JOIN studios st ON st.id = s.studio_id
        LEFT JOIN booking_seats bs ON bs.booking_id = b.id
        LEFT JOIN payments p ON p.booking_id = b.id
        WHERE b.user_id = :user_id";

$params = [':user_id' => $userId];

if ($selectedStatus !== '') {
    $sql .= " AND b.status = :status";
    $params[':status'] = $selectedStatus;
}

$sql .= " GROUP BY b.id ORDER BY b.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// Panggil header HTML & navbar
require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 120px;">
  <div class="section-header">
    <div>
      <h2>Riwayat Pemesanan</h2>
      <p>Pantau seluruh pesanan tiket dan status pembayaran kamu.</p>
    </div>
    <a href="jadwal.php">Pesan Tiket Baru →</a>
  </div>

  <!-- Filter status pesanan -->
  <div class="date-filter">
    <a href="riwayat.php" class="filter-pill <?= $selectedStatus === '' ? 'active' : '' ?>">Semua</a>
    <?php foreach ($statusLabels as $key => $label): ?>
      <a
        href="riwayat.php?status=<?= urlencode($key) ?>"
        class="filter-pill <?= $selectedStatus === $key ? 'active' : '' ?>"
      >
        <?= htmlspecialchars($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($bookings)): ?>
    <p class="empty-state">Belum ada pesanan pada kategori ini.</p>
  <?php else: ?>
    <div class="history-list">
      <?php foreach ($bookings as $b): ?>
        <article class="history-card">
          <div>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:6px;">
              <strong style="color:var(--accent-soft);font-size:0.9rem;">
                <?= htmlspecialchars($b['booking_code']) ?>
              </strong>
              <span class="status-badge status-<?= htmlspecialchars($b['status']) ?>">
                <?= htmlspecialchars($statusLabels[$b['status']] ?? $b['status']) ?>
              </span>
              <?php if ($b['status'] === 'pending' && !empty($b['payment_proof'])): ?>
                <span style="font-size:0.74rem;color:#34d399;">• Bukti terkirim, menunggu admin</span>
              <?php endif; ?>
            </div>

            <h3 style="font-family:'Space Grotesk',sans-serif;font-size:1.15rem;margin-bottom:4px;">
              <?= htmlspecialchars($b['film_title']) ?>
            </h3>

            <div class="film-meta" style="margin-bottom:0;">
              <?= htmlspecialchars($b['studio_name']) ?> •
              <?= htmlspecialchars(date('d M Y', strtotime($b['show_date']))) ?> •
              <?= htmlspecialchars(substr($b['show_time'], 0, 5)) ?> WIB
              <?php if (!empty($b['seat_list'])): ?>
                • Kursi: <strong style="color:var(--text-main);"><?= htmlspecialchars($b['seat_list']) ?></strong>
              <?php endif; ?>
            </div>
          </div>

          <div class="history-actions">
            <div style="text-align:right;margin-right:8px;">
              <div style="font-size:0.75rem;color:var(--text-muted);">Total</div>
              <strong style="font-family:'Space Grotesk',sans-serif;font-size:1.05rem;">
                Rp <?= number_format((float)$b['total_price'], 0, ',', '.') ?>
              </strong>
            </div>

            <?php if ($b['status'] === 'pending'): ?>
              <a href="checkout.php?code=<?= urlencode($b['booking_code']) ?>" class="btn-sm primary">
                Lanjutkan Bayar
              </a>
            <?php elseif ($b['status'] === 'paid'): ?>
              <!-- ticket.php akan dibuat di Tahap 4 -->
              <a href="ticket.php?code=<?= urlencode($b['booking_code']) ?>" class="btn-sm primary">
                E-Ticket
              </a>
              <a href="detail.php?id=<?= (int)$b['film_id'] ?>#ulasan" class="btn-sm">
                Beri Ulasan
              </a>
            <?php else: ?>
              <a href="seats.php?showtime_id=<?= (int)$b['showtime_id'] ?>" class="btn-sm">
                Pesan Ulang
              </a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>