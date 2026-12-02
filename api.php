<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'httponly' => true,
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    'samesite' => 'Lax',
]);
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function request_data(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);

    if (!is_array($data)) {
        respond(['message' => 'Permintaan tidak valid.'], 400);
    }

    return $data;
}

function require_user(): string
{
    $nim = $_SESSION['nim'] ?? null;
    if (!is_string($nim) || $nim === '') {
        respond(['message' => 'Silakan masuk kembali.'], 401);
    }

    return $nim;
}

function require_csrf(): void
{
    $expected = $_SESSION['csrf'] ?? '';
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

    if (!is_string($expected) || $expected === '' || !is_string($provided)
        || !hash_equals($expected, $provided)) {
        respond(['message' => 'Sesi tidak valid. Muat ulang halaman lalu coba lagi.'], 403);
    }
}

function user_state(PDO $pdo, string $nim): array
{
    $userQuery = $pdo->prepare('SELECT nim, nama, divisi FROM users WHERE nim = ?');
    $userQuery->execute([$nim]);
    $user = $userQuery->fetch();

    if (!$user) {
        unset($_SESSION['nim']);
        respond(['message' => 'Akun tidak ditemukan. Silakan masuk kembali.'], 401);
    }

    $recordQuery = $pdo->prepare(
        'SELECT attendance_date, checkin, checkout, status, note
         FROM attendance WHERE user_nim = ? ORDER BY attendance_date DESC'
    );
    $recordQuery->execute([$nim]);
    $records = array_map(static function (array $row): array {
        return [
            'tgl' => $row['attendance_date'],
            'masuk' => $row['checkin'] ? substr($row['checkin'], 0, 5) : null,
            'pulang' => $row['checkout'] ? substr($row['checkout'], 0, 5) : null,
            'status' => $row['status'],
            'ket' => $row['note'],
        ];
    }, $recordQuery->fetchAll());

    if (!isset($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    return [
        'authenticated' => true,
        'user' => $user,
        'records' => $records,
        'csrfToken' => $_SESSION['csrf'],
    ];
}

try {
    $expectedProxyToken = defined('KAI_PROXY_TOKEN') ? KAI_PROXY_TOKEN : (getenv('KAI_PROXY_TOKEN') ?: '');
    $providedProxyToken = $_SERVER['HTTP_X_KAI_PROXY_TOKEN'] ?? '';
    if (!is_string($expectedProxyToken) || $expectedProxyToken === '') {
        respond(['message' => 'API belum dikonfigurasi.'], 503);
    }
    if (!is_string($providedProxyToken) || !hash_equals($expectedProxyToken, $providedProxyToken)) {
        respond(['message' => 'Akses ditolak.'], 403);
    }

    $pdo = database();
    $action = $_GET['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method === 'GET' && $action === 'me') {
        if (!isset($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        $nim = $_SESSION['nim'] ?? null;
        if (!is_string($nim) || $nim === '') {
            respond(['authenticated' => false, 'csrfToken' => $_SESSION['csrf']]);
        }
        respond(user_state($pdo, $nim));
    }

    if ($method !== 'POST') {
        respond(['message' => 'Metode permintaan tidak didukung.'], 405);
    }

    $data = request_data();
    require_csrf();

    if ($action === 'register') {
        $nim = trim((string)($data['nim'] ?? ''));
        $nama = trim((string)($data['nama'] ?? ''));
        $divisi = (string)($data['divisi'] ?? '');
        $password = (string)($data['password'] ?? '');

        if (!preg_match('/^\d{5,15}$/', $nim)) {
            respond(['message' => 'NIM harus berupa angka (5–15 digit).'], 422);
        }
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 150) {
            respond(['message' => 'Nama lengkap harus terdiri dari 3–150 karakter.'], 422);
        }
        if (strlen($password) < 6) {
            respond(['message' => 'Password minimal 6 karakter.'], 422);
        }
        if (!in_array($divisi, divisions(), true)) {
            respond(['message' => 'Divisi tidak valid.'], 422);
        }

        $insert = $pdo->prepare(
            'INSERT INTO users (nim, nama, divisi, password_hash) VALUES (?, ?, ?, ?)'
        );
        try {
            $insert->execute([$nim, $nama, $divisi, password_hash($password, PASSWORD_DEFAULT)]);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23000') {
                respond(['message' => 'NIM sudah terdaftar. Silakan masuk.'], 409);
            }
            throw $exception;
        }

        respond(['message' => 'Registrasi berhasil! Silakan masuk.'], 201);
    }

    if ($action === 'login') {
        $nim = trim((string)($data['nim'] ?? ''));
        $password = (string)($data['password'] ?? '');
        $query = $pdo->prepare('SELECT nim, password_hash FROM users WHERE nim = ?');
        $query->execute([$nim]);
        $user = $query->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(['message' => 'NIM atau password salah.'], 401);
        }

        session_regenerate_id(true);
        $_SESSION['nim'] = $user['nim'];
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        respond(user_state($pdo, $user['nim']));
    }

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        respond(['message' => 'Anda telah keluar.']);
    }

    $nim = require_user();

    if ($action === 'profile') {
        $nama = trim((string)($data['nama'] ?? ''));
        $divisi = (string)($data['divisi'] ?? '');
        $password = (string)($data['password'] ?? '');

        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 150) {
            respond(['message' => 'Nama harus terdiri dari 3–150 karakter.'], 422);
        }
        if (!in_array($divisi, divisions(), true)) {
            respond(['message' => 'Divisi tidak valid.'], 422);
        }
        if ($password !== '' && strlen($password) < 6) {
            respond(['message' => 'Password baru minimal 6 karakter.'], 422);
        }

        if ($password !== '') {
            $update = $pdo->prepare(
                'UPDATE users SET nama = ?, divisi = ?, password_hash = ? WHERE nim = ?'
            );
            $update->execute([$nama, $divisi, password_hash($password, PASSWORD_DEFAULT), $nim]);
        } else {
            $update = $pdo->prepare('UPDATE users SET nama = ?, divisi = ? WHERE nim = ?');
            $update->execute([$nama, $divisi, $nim]);
        }

        respond(user_state($pdo, $nim));
    }

    if ($action === 'leave') {
        $date = (string)($data['tanggal'] ?? '');
        $kind = (string)($data['jenis'] ?? '');
        $note = trim((string)($data['keterangan'] ?? ''));
        $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);

        if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date
            || !in_array($kind, ['Izin', 'Sakit'], true) || mb_strlen($note) < 3) {
            respond(['message' => 'Lengkapi tanggal, jenis, dan keterangan dengan benar.'], 422);
        }

        try {
            $insert = $pdo->prepare(
                'INSERT INTO attendance (user_nim, attendance_date, status, note)
                 VALUES (?, ?, ?, ?)'
            );
            $insert->execute([$nim, $date, $kind, $note]);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23000') {
                respond(['message' => 'Sudah ada catatan di tanggal tersebut.'], 409);
            }
            throw $exception;
        }

        respond(user_state($pdo, $nim));
    }

    if ($action === 'attendance') {
        $qr = strtoupper(trim((string)($data['qr'] ?? '')));
        $mode = (string)($data['mode'] ?? '');
        $expectedQr = $mode === 'masuk' ? 'KAI-D2-MASUK' : ($mode === 'pulang' ? 'KAI-D2-PULANG' : '');

        if ($expectedQr === '' || !str_starts_with($qr, $expectedQr)) {
            respond(['message' => 'QR tidak valid untuk jenis absensi ini.'], 422);
        }

        $today = date('Y-m-d');
        $time = date('H:i:s');
        $pdo->beginTransaction();
        try {
            $query = $pdo->prepare(
                'SELECT id, checkin, checkout FROM attendance
                 WHERE user_nim = ? AND attendance_date = ? FOR UPDATE'
            );
            $query->execute([$nim, $today]);
            $record = $query->fetch();

            if ($mode === 'masuk') {
                if ($record) {
                    $pdo->rollBack();
                    respond(['message' => 'Anda sudah memiliki catatan absensi hari ini.'], 409);
                }

                $status = date('H:i') > '08:00' ? 'Terlambat' : 'Hadir';
                $insert = $pdo->prepare(
                    'INSERT INTO attendance (user_nim, attendance_date, checkin, status)
                     VALUES (?, ?, ?, ?)'
                );
                $insert->execute([$nim, $today, $time, $status]);
            } else {
                if (!$record || !$record['checkin']) {
                    $pdo->rollBack();
                    respond(['message' => 'Anda belum absen masuk hari ini.'], 409);
                }
                if ($record['checkout']) {
                    $pdo->rollBack();
                    respond(['message' => 'Anda sudah absen pulang hari ini.'], 409);
                }
                $update = $pdo->prepare('UPDATE attendance SET checkout = ? WHERE id = ?');
                $update->execute([$time, $record['id']]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }

        respond(user_state($pdo, $nim));
    }

    respond(['message' => 'Aksi tidak dikenali.'], 404);
} catch (Throwable $exception) {
    error_log((string)$exception);
    respond(['message' => 'Terjadi kesalahan server. Periksa konfigurasi PHP dan database.'], 500);
}
