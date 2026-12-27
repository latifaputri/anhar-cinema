<?php
// Memulai sesi & memanggil koneksi database PDO ($pdo)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . "/includes/auth.php";
requireLogin();

$pageTitle = 'Pilih Kursi — Anhar Cinema';

// Ambil ID jadwal dari URL (?showtime_id=...), default ke 0 kalau tidak ada
$showtimeId = isset($_GET['showtime_id']) ? (int)$_GET['showtime_id'] : 0;

// Wadah pesan feedback ke user (error / sukses)
$errorMsg = '';
$successBookingCode = '';

// Ambil detail jadwal + film + studio (termasuk rows_count & cols_count agar dinamis)
$showtimeStmt = $pdo->prepare(
    "SELECT s.id, s.show_date, s.show_time, s.price,
            f.title AS film_title, f.genre, f.duration_minutes,
            st.name AS studio_name, st.rows_count, st.cols_count
     FROM showtimes s
     JOIN films f ON f.id = s.film_id
     JOIN studios st ON st.id = s.studio_id
     WHERE s.id = :showtime_id
     LIMIT 1"
);
$showtimeStmt->execute([':showtime_id' => $showtimeId]);
$showtime = $showtimeStmt->fetch();

// Siapkan daftar label baris (A, B, C, ...) dan daftar kursi valid dari tabel studios
$rows = [];
$cols = 0;
$validSeats = [];

if ($showtime) {
    $rowCount = max(1, min(26, (int)$showtime['rows_count']));
    $cols = max(1, (int)$showtime['cols_count']);

    for ($i = 0; $i < $rowCount; $i++) {
        $rowLabel = chr(ord('A') + $i);
        $rows[] = $rowLabel;
        for ($c = 1; $c <= $cols; $c++) {
            $validSeats[] = $rowLabel . $c;
        }
    }
} else {
    $errorMsg = 'Jadwal tayang tidak ditemukan. Coba buka dengan parameter ?showtime_id=1 setelah data jadwal tersedia.';
}

// Helper: lepaskan kunci kursi dari pesanan pending yang sudah melewati batas waktu (expires_at)
function releaseExpiredSeats(PDO $pdo, int $showtimeId): void
{
    // Hapus kursi milik pesanan pending yang kedaluwarsa agar UNIQUE KEY (showtime_id, seat_code) bisa dipakai lagi
    $delSeats = $pdo->prepare(
        "DELETE bs
         FROM booking_seats bs
         JOIN bookings b ON b.id = bs.booking_id
         WHERE b.showtime_id = :showtime_id
           AND b.status = 'pending'
           AND b.expires_at <= NOW()"
    );
    $delSeats->execute([':showtime_id' => $showtimeId]);

    // Ubah status pesanan tersebut menjadi 'expired'
    $expireBookings = $pdo->prepare(
        "UPDATE bookings
         SET status = 'expired'
         WHERE showtime_id = :showtime_id
           AND status = 'pending'
           AND expires_at <= NOW()"
    );
    $expireBookings->execute([':showtime_id' => $showtimeId]);
}

// Proses saat user menekan tombol "Lanjut ke Checkout"
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $showtime) {
    // Ambil daftar kursi yang dipilih user (array seperti ['A1', 'A2'])
    $rawSeats = $_POST['seats'] ?? [];
    $selectedSeats = is_array($rawSeats)
        ? array_values(array_unique(array_map('trim', $rawSeats)))
        : [];

    // Validasi 1: minimal 1 kursi harus dipilih
    if (empty($selectedSeats)) {
        $errorMsg = 'Pilih minimal 1 kursi terlebih dahulu.';
    } else {
        // Validasi 2 (server-side): pastikan semua kode kursi memang ada di denah studio ini
        $invalidSeats = array_diff($selectedSeats, $validSeats);
        if (!empty($invalidSeats)) {
            $errorMsg = 'Kode kursi tidak valid untuk studio ini: ' . implode(', ', $invalidSeats) . '.';
        } else {
            try {
                // Mulai transaksi agar pelepasan kursi expired, pengecekan, & insert booking bersifat atomik
                $pdo->beginTransaction();

                // 1. Bersihkan kursi dari pesanan pending yang sudah kedaluwarsa
                releaseExpiredSeats($pdo, $showtimeId);

                // 2. Cek apakah ada kursi yang sudah terpesan (LOCK baris dengan FOR UPDATE)
                $placeholders = implode(',', array_fill(0, count($selectedSeats), '?'));
                $checkSql = "SELECT bs.seat_code
                             FROM booking_seats bs
                             JOIN bookings b ON b.id = bs.booking_id
                             WHERE bs.showtime_id = ?
                               AND (b.status = 'paid' OR (b.status = 'pending' AND b.expires_at > NOW()))
                               AND bs.seat_code IN ($placeholders)
                             FOR UPDATE";
                $checkStmt = $pdo->prepare($checkSql);
                $checkStmt->execute(array_merge([$showtimeId], $selectedSeats));
                $takenSeats = $checkStmt->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($takenSeats)) {
                    $pdo->rollBack();
                    $errorMsg = 'Kursi berikut baru saja terisi: ' . implode(', ', $takenSeats) . '. Silakan pilih ulang.';
                } else {
                    // 3. Hitung total harga di server (jangan pernah percaya total harga dari browser)
                    $totalPrice = count($selectedSeats) * (float)$showtime['price'];

                    // 4. Buat kode booking unik: ANH-YYMMDD-XXXXXX
                    $bookingCode = 'ANH-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

                   $userId = $_SESSION['user']['id'];

                    // 5. Simpan header pesanan ke tabel bookings (batas waktu bayar 15 menit)
                    $insertBooking = $pdo->prepare(
                        "INSERT INTO bookings (booking_code, user_id, showtime_id, total_price, status, expires_at, created_at)
                         VALUES (:code, :user_id, :showtime_id, :total_price, 'pending', DATE_ADD(NOW(), INTERVAL 15 MINUTE), NOW())"
                    );
                    $insertBooking->execute([
                        ':code'        => $bookingCode,
                        ':user_id'     => $userId,
                        ':showtime_id' => $showtimeId,
                        ':total_price' => $totalPrice,
                    ]);
                    $bookingId = (int)$pdo->lastInsertId();

                    // 6. Simpan setiap kursi terpilih ke booking_seats sesuai skema (tanpa kolom price, wajib showtime_id)
                    $insertSeat = $pdo->prepare(
                        "INSERT INTO booking_seats (booking_id, showtime_id, seat_code)
                         VALUES (:booking_id, :showtime_id, :seat_code)"
                    );
                    foreach ($selectedSeats as $seatCode) {
                        $insertSeat->execute([
                            ':booking_id'  => $bookingId,
                            ':showtime_id' => $showtimeId,
                            ':seat_code'   => $seatCode,
                        ]);
                    }

                    // 7. Komit transaksi jika seluruh kursi aman tersimpan
                    $pdo->commit();
                    $successBookingCode = $bookingCode;

                    // Arahkan ke checkout.php (akan kita bangun pada Tahap 3)
                    header('Location: checkout.php?code=' . urlencode($bookingCode));
                    exit;
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                // Bedakan error duplikat kursi (SQLSTATE 23000) dengan error lain supaya mudah di-debug
                if ($e->getCode() === '23000') {
                    $errorMsg = 'Kursi yang dipilih baru saja diambil pengguna lain atau akun belum tersedia. Silakan coba lagi.';
                } else {
                    $errorMsg = 'Terjadi kesalahan saat menyimpan pesanan. Silakan coba lagi.';
                }
            }
        }
    }
}

// Ambil daftar kursi yang masih aktif terkunci (paid atau pending belum expired)
$bookedSeats = [];
if ($showtime) {
    releaseExpiredSeats($pdo, $showtimeId);

    $bookedStmt = $pdo->prepare(
        "SELECT bs.seat_code
         FROM booking_seats bs
         JOIN bookings b ON b.id = bs.booking_id
         WHERE bs.showtime_id = :showtime_id
           AND (b.status = 'paid' OR (b.status = 'pending' AND b.expires_at > NOW()))"
    );
    $bookedStmt->execute([':showtime_id' => $showtimeId]);
    $bookedSeats = $bookedStmt->fetchAll(PDO::FETCH_COLUMN);
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section" style="padding-top: 120px;">
  <div class="section-header">
    <div>
      <h2>Pilih Kursi Studio</h2>
      <p>Pilih kursi yang tersedia, batas waktu pembayaran 15 menit setelah checkout.</p>
    </div>
    <a href="index.php">← Kembali ke Beranda</a>
  </div>

  <?php if ($errorMsg !== ''): ?>
    <div class="alert-box">
      <?= htmlspecialchars($errorMsg) ?>
    </div>
  <?php endif; ?>

  <?php if ($successBookingCode !== ''): ?>
    <div class="alert-box success">
      Booking berhasil dibuat: <strong><?= htmlspecialchars($successBookingCode) ?></strong>
    </div>
  <?php endif; ?>

  <?php if ($showtime): ?>
    <!-- Ringkasan film, studio, jadwal, dan harga -->
    <div class="seat-summary-card">
      <div>
        <div class="film-meta">
          <?= htmlspecialchars($showtime['studio_name']) ?> (<?= count($rows) ?>×<?= $cols ?> kursi) • <?= htmlspecialchars($showtime['genre']) ?>
        </div>
        <h3><?= htmlspecialchars($showtime['film_title']) ?></h3>
        <p style="color:var(--text-muted);font-size:0.9rem;">
          <?= htmlspecialchars($showtime['show_date']) ?> • <?= htmlspecialchars(substr($showtime['show_time'], 0, 5)) ?> WIB
        </p>
      </div>
      <div style="text-align:right;">
        <div class="film-meta">Harga per Kursi</div>
        <div class="seat-price-tag">
          Rp <?= number_format((float)$showtime['price'], 0, ',', '.') ?>
        </div>
      </div>
    </div>

    <form method="POST" id="seatForm">
      <!-- Indikator layar bioskop -->
      <div class="screen-bar">LAYAR BIOSKOP</div>

      <!-- Grid kursi interaktif (ukuran dinamis mengikuti tabel studios) -->
      <div class="seat-grid-wrap">
        <div class="seat-grid">
          <?php foreach ($rows as $row): ?>
            <div class="seat-row">
              <span class="seat-row-label"><?= htmlspecialchars($row) ?></span>
              <?php for ($c = 1; $c <= $cols; $c++): ?>
                <?php
                  $code = $row . $c;
                  $isBooked = in_array($code, $bookedSeats, true);
                ?>
                <label class="seat-label <?= $isBooked ? 'booked' : '' ?>">
                  <input
                    type="checkbox"
                    name="seats[]"
                    value="<?= htmlspecialchars($code) ?>"
                    <?= $isBooked ? 'disabled' : '' ?>
                    class="seat-checkbox"
                  >
                  <span
                    class="seat-box <?= $isBooked ? 'is-booked' : '' ?>"
                    data-code="<?= htmlspecialchars($code) ?>"
                    data-price="<?= (float)$showtime['price'] ?>"
                  >
                    <?= htmlspecialchars($code) ?>
                  </span>
                </label>
              <?php endfor; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Legenda status kursi -->
      <div class="seat-legend">
        <span class="legend-item"><span class="legend-dot"></span> Tersedia</span>
        <span class="legend-item"><span class="legend-dot selected"></span> Terpilih</span>
        <span class="legend-item"><span class="legend-dot booked"></span> Terisi</span>
      </div>

      <!-- Ringkasan pilihan & tombol submit -->
      <div class="seat-summary-card">
        <div>
          <div style="font-size:0.85rem;color:var(--text-muted);">
            Kursi terpilih: <strong id="selectedList" style="color:var(--text-main);">-</strong>
          </div>
          <div class="seat-price-tag">
            Total: <span id="totalPrice">Rp 0</span>
          </div>
        </div>
        <button type="submit" class="nav-cta seat-checkout-btn">
          Lanjut ke Checkout →
        </button>
      </div>
    </form>
  <?php endif; ?>
</section>

<script>
// Mengatur visual kursi terpilih & menghitung total harga secara real-time di browser
const checkboxes = document.querySelectorAll('.seat-checkbox');
const listEl = document.getElementById('selectedList');
const totalEl = document.getElementById('totalPrice');

function updateSummary() {
  const selected = [];
  let total = 0;

  checkboxes.forEach((input) => {
    const box = input.nextElementSibling;
    if (!box || input.disabled) return;

    if (input.checked) {
      selected.push(box.dataset.code);
      total += parseFloat(box.dataset.price || 0);
      box.classList.add('is-selected');
    } else {
      box.classList.remove('is-selected');
    }
  });

  if (listEl) listEl.textContent = selected.length ? selected.join(', ') : '-';
  if (totalEl) totalEl.textContent = 'Rp ' + total.toLocaleString('id-ID');
}

// Pakai event 'change' pada checkbox agar tidak terjadi double-toggle dengan <label>
checkboxes.forEach((input) => {
  input.addEventListener('change', updateSummary);
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
