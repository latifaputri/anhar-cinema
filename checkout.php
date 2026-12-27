<?php
// Panggil koneksi database PDO dan helper autentikasi
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

// Halaman checkout wajib login agar tidak ada orang luar mengakses pesanan orang lain
requireLogin();

$pageTitle = 'Checkout & Pembayaran — Anhar Cinema';
$userId    = (int)currentUser()['id'];

// Ambil kode booking dari URL (?code=ANH-...)
$bookingCode = trim($_GET['code'] ?? '');

$errorMsg   = '';
$successMsg = '';

// Daftar metode pembayaran yang diizinkan (whitelist agar tidak bisa dimanipulasi user)
$allowedMethods = [
    'Transfer Bank BCA',
    'Transfer Bank Mandiri',
    'QRIS',
    'E-Wallet (Dana / OVO / GoPay)',
];

// Label status dalam bahasa Indonesia
$statusLabels = [
    'pending'   => 'Menunggu Bayar',
    'paid'      => 'Lunas',
    'cancelled' => 'Batal',
    'expired'   => 'Kedaluwarsa',
];

// Helper: ambil detail pesanan milik user saat ini (hitung sisa detik langsung dari MySQL)
function fetchBooking(PDO $pdo, string $code, int $userId): ?array
{
    $sql = "SELECT b.*,
                   GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), b.expires_at)) AS remaining_seconds,
                   s.show_date, s.show_time, s.price,
                   f.id AS film_id, f.title AS film_title, f.genre, f.duration_minutes,
                   st.name AS studio_name
            FROM bookings b
            JOIN showtimes s ON s.id = b.showtime_id
            JOIN films f ON f.id = s.film_id
            JOIN studios st ON st.id = s.studio_id
            WHERE b.booking_code = :code
              AND b.user_id = :user_id
            LIMIT 1";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':code'    => $code,
        ':user_id' => $userId,
    ]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// Helper: lepaskan kunci kursi & ubah status pesanan menjadi expired atau cancelled
function releaseBookingSeats(PDO $pdo, int $bookingId, string $newStatus): void
{
    $pdo->beginTransaction();

    // Hapus kursi dari booking_seats agar UNIQUE KEY (showtime_id, seat_code) bisa dipakai ulang
    $delSeats = $pdo->prepare('DELETE FROM booking_seats WHERE booking_id = :id');
    $delSeats->execute([':id' => $bookingId]);

    // Ubah status pesanan di tabel bookings
    $updBooking = $pdo->prepare('UPDATE bookings SET status = :status WHERE id = :id');
    $updBooking->execute([
        ':status' => $newStatus,
        ':id'     => $bookingId,
    ]);

    $pdo->commit();
}

// Ambil data pesanan dari database
$booking = ($bookingCode !== '') ? fetchBooking($pdo, $bookingCode, $userId) : null;

// Jika pesanan masih pending tapi sisa waktunya sudah habis, otomatis ubah jadi expired
if ($booking && $booking['status'] === 'pending' && (int)$booking['remaining_seconds'] <= 0) {
    releaseBookingSeats($pdo, (int)$booking['id'], 'expired');
    $booking = fetchBooking($pdo, $bookingCode, $userId);
}

// Proses aksi POST (submit pembayaran atau batalkan pesanan)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $booking) {
    $action = $_POST['action'] ?? '';

    // --- AKSI 1: Pelanggan membatalkan pesanan pending ---
    if ($action === 'cancel') {
        if ($booking['status'] !== 'pending') {
            $errorMsg = 'Hanya pesanan berstatus Menunggu Bayar yang dapat dibatalkan.';
        } else {
            releaseBookingSeats($pdo, (int)$booking['id'], 'cancelled');
            $booking = fetchBooking($pdo, $bookingCode, $userId);
            $successMsg = 'Pesanan berhasil dibatalkan dan kursi telah dilepaskan.';
        }
    }

    // --- AKSI 2: Pelanggan mengirim metode & bukti pembayaran ---
    if ($action === 'pay') {
        if ($booking['status'] !== 'pending' || (int)$booking['remaining_seconds'] <= 0) {
            $errorMsg = 'Pesanan ini tidak dapat dibayar karena sudah kedaluwarsa atau diproses.';
        } else {
            $method = trim($_POST['method'] ?? '');

            // Validasi 1: metode harus ada dalam daftar whitelist
            if (!in_array($method, $allowedMethods, true)) {
                $errorMsg = 'Pilih metode pembayaran yang valid.';
            } elseif (empty($_FILES['proof']) || $_FILES['proof']['error'] !== UPLOAD_ERR_OK) {
                $errorMsg = 'Wajib unggah bukti pembayaran (JPG, PNG, atau WebP, maks. 2 MB).';
            } else {
                $file = $_FILES['proof'];

                // Validasi 2: batas ukuran file maksimal 2 MB
                if ($file['size'] > 2 * 1024 * 1024) {
                    $errorMsg = 'Ukuran file terlalu besar. Maksimal 2 MB.';
                } else {
                    // Validasi 3: cek MIME type ASLI dari isi file (bukan dari ekstensi nama file)
                    $finfo    = finfo_open(FILEINFO_MIME_TYPE);
                    $mimeType = finfo_file($finfo, $file['tmp_name']);
                    finfo_close($finfo);

                    $mimeToExt = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                    ];

                    if (!isset($mimeToExt[$mimeType])) {
                        $errorMsg = 'Format file harus JPG, PNG, atau WebP.';
                    } else {
                        // Pastikan folder tujuan upload sudah tersedia
                        $uploadDir = __DIR__ . '/uploads/payments';
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }

                        // Buat nama file acak agar tidak menimpa file lain & aman dari path traversal
                        $fileName   = 'proof-' . (int)$booking['id'] . '-' . bin2hex(random_bytes(6)) . '.' . $mimeToExt[$mimeType];
                        $targetPath = $uploadDir . '/' . $fileName;
                        $proofUrl   = 'uploads/payments/' . $fileName;

                        if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
                            $errorMsg = 'Gagal menyimpan file bukti pembayaran. Coba lagi.';
                        } else {
                            // Simpan / perbarui data di tabel payments (booking_id bersifat UNIQUE)
                            $payStmt = $pdo->prepare(
                                "INSERT INTO payments (booking_id, method, proof_url, paid_at)
                                 VALUES (:booking_id, :method, :proof_url, NOW())
                                 ON DUPLICATE KEY UPDATE
                                     method    = VALUES(method),
                                     proof_url = VALUES(proof_url),
                                     paid_at   = NOW()"
                            );
                            $payStmt->execute([
                                ':booking_id' => (int)$booking['id'],
                                ':method'     => $method,
                                ':proof_url'  => $proofUrl,
                            ]);

                            $successMsg = 'Bukti pembayaran terkirim! Silakan tunggu konfirmasi admin untuk penerbitan E-Ticket.';
                        }
                    }
                }
            }
        }
    }
}

// Ambil daftar kode kursi & data pembayaran terbaru (jika sudah ada)
$seats   = [];
$payment = null;
if ($booking) {
    $seatStmt = $pdo->prepare(
        'SELECT seat_code FROM booking_seats WHERE booking_id = :id ORDER BY seat_code ASC'
    );
    $seatStmt->execute([':id' => (int)$booking['id']]);
    $seats = $seatStmt->fetchAll(PDO::FETCH_COLUMN);

    $payStmt = $pdo->prepare('SELECT * FROM payments WHERE booking_id = :id LIMIT 1');
    $payStmt->execute([':id' => (int)$booking['id']]);
    $payment = $payStmt->fetch() ?: null;
}

// Panggil template header HTML & navbar
require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 120px;">
  <div class="section-header">
    <div>
      <h2>Checkout & Pembayaran</h2>
      <p>Selesaikan pembayaran sebelum batas waktu berakhir agar kursi tetap aman.</p>
    </div>
    <a href="riwayat.php">Lihat Riwayat →</a>
  </div>

  <?php if ($errorMsg !== ''): ?>
    <div class="alert-box"><?= htmlspecialchars($errorMsg) ?></div>
  <?php endif; ?>

  <?php if ($successMsg !== ''): ?>
    <div class="alert-box success"><?= htmlspecialchars($successMsg) ?></div>
  <?php endif; ?>

  <?php if (!$booking): ?>
    <div class="alert-box">
      Pesanan tidak ditemukan atau bukan milik akun kamu.
      <a href="riwayat.php" style="color:var(--accent-soft);text-decoration:underline;margin-left:6px;">Cek Riwayat Pesanan</a>
    </div>
  <?php else: ?>
    <div class="checkout-grid">
      <!-- Kolom Kiri: Rincian Pesanan -->
      <div class="panel-card">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:16px;">
          <h3 style="margin-bottom:0;">Rincian Pemesanan</h3>
          <span class="status-badge status-<?= htmlspecialchars($booking['status']) ?>">
            <?= htmlspecialchars($statusLabels[$booking['status']] ?? $booking['status']) ?>
          </span>
        </div>

        <div class="info-row">
          <span class="info-label">Kode Booking</span>
          <span class="info-value" style="color:var(--accent-soft);"><?= htmlspecialchars($booking['booking_code']) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Film</span>
          <span class="info-value"><?= htmlspecialchars($booking['film_title']) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Studio</span>
          <span class="info-value"><?= htmlspecialchars($booking['studio_name']) ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Jadwal</span>
          <span class="info-value">
            <?= htmlspecialchars(date('d M Y', strtotime($booking['show_date']))) ?> • <?= htmlspecialchars(substr($booking['show_time'], 0, 5)) ?> WIB
          </span>
        </div>
        <div class="info-row">
          <span class="info-label">Kursi</span>
          <span class="info-value"><?= !empty($seats) ? htmlspecialchars(implode(', ', $seats)) : '(Sudah dilepas)' ?></span>
        </div>
        <div class="info-row">
          <span class="info-label">Total Bayar</span>
          <span class="info-value" style="font-size:1.15rem;color:var(--accent-soft);">
            Rp <?= number_format((float)$booking['total_price'], 0, ',', '.') ?>
          </span>
        </div>

        <!-- Preview bukti pembayaran jika sudah diunggah -->
        <?php if ($payment): ?>
          <div style="margin-top:20px;padding-top:16px;border-top:1px solid var(--border-soft);">
            <div style="font-size:0.86rem;color:var(--text-muted);margin-bottom:4px;">
              Bukti Pembayaran Terkirim • <strong style="color:var(--text-main);"><?= htmlspecialchars($payment['method']) ?></strong>
            </div>
            <?php if (!empty($payment['proof_url'])): ?>
              <img src="<?= htmlspecialchars($payment['proof_url']) ?>" alt="Bukti pembayaran" class="proof-preview">
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Kolom Kanan: Timer + Form Pembayaran -->
      <div class="panel-card">
        <h3>Pembayaran</h3>

        <?php if ($booking['status'] === 'pending'): ?>
          <!-- Kotak hitung mundur batas waktu pembayaran -->
          <div class="countdown-box">
            <span style="font-size:0.84rem;color:var(--text-muted);">Sisa waktu bayar</span>
            <span class="countdown-timer" id="countdownTimer" data-seconds="<?= (int)$booking['remaining_seconds'] ?>">--:--</span>
          </div>

          <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="pay">

            <div class="form-group">
              <label for="method">Metode Pembayaran</label>
              <select name="method" id="method" class="form-input" required>
                <option value="">-- Pilih Metode --</option>
                <?php foreach ($allowedMethods as $m): ?>
                  <option value="<?= htmlspecialchars($m) ?>" <?= ($payment && $payment['method'] === $m) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label for="proof">Upload Bukti Transfer (JPG/PNG/WebP, maks. 2 MB)</label>
              <input type="file" name="proof" id="proof" class="form-input" accept="image/jpeg,image/png,image/webp" required>
            </div>

            <button type="submit" class="btn-primary auth-submit">
              <?= $payment ? 'Kirim Ulang Bukti Bayar' : 'Kirim Bukti Pembayaran' ?>
            </button>
          </form>

          <!-- Tombol batalkan pesanan -->
          <form method="POST" style="margin-top:12px;" onsubmit="return confirm('Yakin ingin membatalkan pesanan ini? Kursi akan dilepaskan.');">
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="btn-sm danger" style="width:100%;">Batalkan Pesanan</button>
          </form>

        <?php elseif ($booking['status'] === 'paid'): ?>
          <p style="color:#34d399;font-size:0.94rem;margin-bottom:16px;">
            Pembayaran sudah dikonfirmasi! E-Ticket kamu sudah siap digunakan.
          </p>
          <a href="ticket.php?code=<?= urlencode($booking['booking_code']) ?>" class="btn-primary" style="display:block;text-align:center;">
            Lihat E-Ticket & QR Code
          </a>

        <?php else: ?>
          <p style="color:var(--text-muted);font-size:0.92rem;margin-bottom:16px;">
            Pesanan ini berstatus <strong><?= htmlspecialchars($statusLabels[$booking['status']] ?? $booking['status']) ?></strong> dan tidak dapat dibayar lagi.
          </p>
          <a href="seats.php?showtime_id=<?= (int)$booking['showtime_id'] ?>" class="btn-primary" style="display:block;text-align:center;">
            Pesan Ulang Kursi
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<script>
// Hitung mundur batas waktu bayar secara real-time di browser
const timerEl = document.getElementById('countdownTimer');
if (timerEl) {
  let remaining = parseInt(timerEl.dataset.seconds || '0', 10);

  function renderTimer() {
    if (remaining <= 0) {
      timerEl.textContent = '00:00';
      // Muat ulang halaman agar status di database ikut diperbarui ke expired
      window.location.reload();
      return;
    }
    const mins = String(Math.floor(remaining / 60)).padStart(2, '0');
    const secs = String(remaining % 60).padStart(2, '0');
    timerEl.textContent = `${mins}:${secs}`;
    remaining -= 1;
  }

  renderTimer();
  setInterval(renderTimer, 1000);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>