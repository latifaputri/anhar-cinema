<?php
// Memastikan session selalu aktif sebelum membaca/menulis $_SESSION
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Mengambil data user yang sedang login 
function currentUser(): ?array
{
    return $_SESSION['user'] ?? null;
}

// Cek apakah sudah login
function isLoggedIn(): bool
{
    return currentUser() !== null;
}

// Cek apakah user yang login memiliki role 'admin'
function isAdmin(): bool
{
    return (currentUser()['role'] ?? '') === 'admin';
}

// Wajib login: kalau belum, arahkan ke halaman login
function requireLogin(string $basePath = ''): void
{
    if (!isLoggedIn()) {
        // Simpan halaman tujuan agar setelah login user kembali ke sini
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        if ($requestUri !== '' && $requestUri[0] === '/' && strpos($requestUri, '//') !== 0) {
            $_SESSION['after_login'] = $requestUri;
        }
        header('Location: ' . $basePath . 'auth/login.php');
        exit;
    }
}

// Wajib admin: kalau belum login diarahkan ke login, kalau bukan admin ditolak (403)
function requireAdmin(string $basePath = '../'): void
{
    requireLogin($basePath);
    if (!isAdmin()) {
        http_response_code(403);
        die('Akses ditolak. Halaman ini khusus Admin.');
    }
}