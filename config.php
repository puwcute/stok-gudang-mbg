<?php
session_start();
// Semua halaman harus selalu menampilkan data terbaru, bukan salinan dari cache browser.
if (!headers_sent()) {
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
  header('Expires: 0');
}

// ============================================================
// PENGATURAN DATABASE
// ------------------------------------------------------------
// A. Untuk di komputer sendiri (XAMPP/Laragon)
$dbHostLocal = '127.0.0.1';
$dbNameLocal = 'stok-gudang-mbg'; // sesuaikan dengan nama database di MySQL lokal
$dbUserLocal = 'root';
$dbPassLocal = '';

// B. Untuk hosting InfinityFree
//    Ambil dari vPanel > MySQL Databases setelah database dibuat:
//    - Hostname  : contoh sql105.infinityfree.com
//    - Database  : contoh if0_39123456_stok_mbg
//    - Username  : contoh if0_39123456
//    - Password  : password yang kamu buat saat membuat database
$dbHostOnline = 'sqlXXX.infinityfree.com';
$dbNameOnline = 'if0_XXXXXXXX_stok_mbg';
$dbUserOnline = 'if0_XXXXXXXX';
$dbPassOnline = 'GANTI-DENGAN-PASSWORD-DATABASE';

$hostName = strtolower($_SERVER['HTTP_HOST'] ?? '');
$isLocal  = PHP_SAPI === 'cli'
  || $hostName === ''
  || strpos($hostName, 'localhost') === 0
  || strpos($hostName, '127.0.0.1') === 0
  || strpos($hostName, '192.168.') === 0;

if ($isLocal) {
  $host = $dbHostLocal; $dbname = $dbNameLocal; $user = $dbUserLocal; $pass = $dbPassLocal;
} else {
  $host = $dbHostOnline; $dbname = $dbNameOnline; $user = $dbUserOnline; $pass = $dbPassOnline;
}

try {
  $pdo=new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4",$user,$pass,[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC
  ]);
} catch (Exception $e) { die('Koneksi database gagal: '.$e->getMessage()); }
function e($v){ return htmlspecialchars((string)$v, ENT_QUOTES,'UTF-8'); }
function require_login(){ if(empty($_SESSION['user'])){ header('Location: login.php'); exit; } }
function require_admin(){ require_login(); if(($_SESSION['user']['role'] ?? '')!=='admin'){ header('Location: index.php'); exit; } }
