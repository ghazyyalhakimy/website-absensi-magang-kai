<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');

if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

function database(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: (defined('DB_HOST') ? DB_HOST : '127.0.0.1');
    $name = getenv('DB_NAME') ?: (defined('DB_NAME') ? DB_NAME : 'kai_absensi');
    $user = getenv('DB_USER') ?: (defined('DB_USER') ? DB_USER : 'root');
    $password = getenv('DB_PASSWORD') ?: (defined('DB_PASSWORD') ? DB_PASSWORD : '');
    $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";

    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function divisions(): array
{
    return [
        'Sumber Daya Manusia',
        'Keuangan & Akuntansi',
        'Sarana (Lokomotif/KA)',
        'Prasarana (Jalan Rel)',
        'Operasi & Perjalanan KA',
        'Angkutan Barang',
        'Teknologi Informasi',
        'Pengamanan (Security)',
        'Aset & Umum',
        'Lainnya',
    ];
}
