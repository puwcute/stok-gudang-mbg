<?php
require 'config.php';
require_login();
date_default_timezone_set('Asia/Jakarta');

$user    = $_SESSION['user'];
$isAdmin = ($user['role'] ?? '') === 'admin';

/* ---------- Helper ---------- */
function fmt($v){
  $s = number_format((float)$v, 2, ',', '.');
  return rtrim(rtrim($s, '0'), ',');
}
$BLN_PENDEK = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$BLN_PANJANG = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$HARI = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

function tgl_id($ts){
  global $BLN_PENDEK;
  $t = strtotime($ts);
  return date('d', $t).' '.$BLN_PENDEK[(int)date('n', $t)-1].' '.date('Y', $t).', '.date('H:i', $t);
}
function tgl_panjang($d){
  global $BLN_PANJANG, $HARI;
  $t = strtotime($d);
  return $HARI[(int)date('w', $t)].', '.date('j', $t).' '.$BLN_PANJANG[(int)date('n', $t)-1].' '.date('Y', $t);
}
function valid_date($s){
  $d = DateTime::createFromFormat('Y-m-d', (string)$s);
  return $d && $d->format('Y-m-d') === $s ? $s : null;
}
function pct_badge($cur, $prev){
  if ($prev > 0) {
    $p = round(($cur - $prev) / $prev * 100);
    return [($p >= 0 ? '+' : '').$p.'%', $p >= 0 ? 'pos' : 'neg'];
  }
  return $cur > 0 ? ['Baru', 'pos'] : ['0%', 'neu'];
}
function qs($arr){ return 'index.php?'.http_build_query(array_filter($arr, fn($v) => $v !== null && $v !== '')); }

/* ---------- Parameter kalender ---------- */
$today = date('Y-m-d');
$sel   = valid_date($_GET['tgl'] ?? '');
$ym    = $_GET['m'] ?? '';
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ym)) $ym = $sel ? substr($sel, 0, 7) : date('Y-m');
$calStart = $ym.'-01';
$calEnd   = date('Y-m-d', strtotime("$calStart +1 month"));
$prevYm   = date('Y-m', strtotime("$calStart -1 month"));
$nextYm   = date('Y-m', strtotime("$calStart +1 month"));

/* ---------- Data utama ---------- */
$totalJenis = (int)$pdo->query("SELECT COUNT(*) FROM items")->fetchColumn();
$jenisBulanIni = (int)$pdo->query("SELECT COUNT(*) FROM items WHERE created_at >= DATE_FORMAT(CURDATE(),'%Y-%m-01')")->fetchColumn();

$sumDay = function($type, $offset) use ($pdo){
  $st = $pdo->prepare("SELECT COALESCE(SUM(quantity),0) FROM stock_movements WHERE type=? AND DATE(movement_time)=DATE_SUB(CURDATE(), INTERVAL ? DAY)");
  $st->execute([$type, $offset]);
  return (float)$st->fetchColumn();
};
$masukHari  = $sumDay('masuk', 0);  $masukKemarin  = $sumDay('masuk', 1);
$keluarHari = $sumDay('keluar', 0); $keluarKemarin = $sumDay('keluar', 1);
[$bMasukTxt, $bMasukCls]   = pct_badge($masukHari, $masukKemarin);
[$bKeluarTxt, $bKeluarCls] = pct_badge($keluarHari, $keluarKemarin);

$items = $pdo->query("
  SELECT i.*, c.name AS category
  FROM items i LEFT JOIN categories c ON c.id = i.category_id
  ORDER BY i.name
")->fetchAll();

$lowItems = []; $status = ['Aman' => 0, 'Menipis' => 0, 'Kritis' => 0];
foreach ($items as &$it) {
  $min = (float)$it['min_stock']; $st = (float)$it['stock'];
  $ratio = $min > 0 ? $st / $min : 2;
  if ($st <= 0 || $ratio <= 0.5) $it['status'] = 'Kritis';
  elseif ($ratio <= 1)           $it['status'] = 'Menipis';
  else                           $it['status'] = 'Aman';
  $status[$it['status']]++;
  if ($it['status'] !== 'Aman') $lowItems[] = $it;
}
unset($it);
usort($lowItems, fn($a, $b) => ($a['stock'] / max($a['min_stock'], 0.01)) <=> ($b['stock'] / max($b['min_stock'], 0.01)));
$jumlahLow = count($lowItems);

/* ---------- Grafik pergerakan ---------- */
// 6 bulan terakhir
$labels6 = []; $keys6 = [];
for ($i = 5; $i >= 0; $i--) {
  $t = strtotime(date('Y-m-01')." -$i months");
  $keys6[] = date('Y-m', $t);
  $labels6[] = $BLN_PENDEK[(int)date('n', $t)-1];
}
$m6 = array_fill_keys($keys6, ['masuk' => 0, 'keluar' => 0]);
$rows = $pdo->query("
  SELECT DATE_FORMAT(movement_time,'%Y-%m') ym, type, SUM(quantity) q
  FROM stock_movements
  WHERE movement_time >= DATE_SUB(DATE_FORMAT(CURDATE(),'%Y-%m-01'), INTERVAL 5 MONTH)
  GROUP BY ym, type
")->fetchAll();
foreach ($rows as $r) if (isset($m6[$r['ym']])) $m6[$r['ym']][$r['type']] = (float)$r['q'];

// 14 hari terakhir
$labels14 = []; $keys14 = [];
for ($i = 13; $i >= 0; $i--) {
  $t = strtotime("-$i days");
  $keys14[] = date('Y-m-d', $t);
  $labels14[] = date('j', $t).' '.$BLN_PENDEK[(int)date('n', $t)-1];
}
$d14 = array_fill_keys($keys14, ['masuk' => 0, 'keluar' => 0]);
$rows = $pdo->query("
  SELECT DATE(movement_time) d, type, SUM(quantity) q
  FROM stock_movements
  WHERE movement_time >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
  GROUP BY d, type
")->fetchAll();
foreach ($rows as $r) if (isset($d14[$r['d']])) $d14[$r['d']][$r['type']] = (float)$r['q'];

$chartData = [
  'bulan' => [
    'labels' => $labels6,
    'masuk'  => array_column($m6, 'masuk'),
    'keluar' => array_column($m6, 'keluar'),
  ],
  'hari' => [
    'labels' => $labels14,
    'masuk'  => array_column($d14, 'masuk'),
    'keluar' => array_column($d14, 'keluar'),
  ],
  'status' => array_values($status),
];

/* ---------- Pemakaian per divisi (bulan ini) ---------- */
$divisi = $pdo->query("
  SELECT d.name, COUNT(m.id) cnt
  FROM divisions d
  LEFT JOIN stock_movements m ON m.division_id = d.id AND m.type='keluar'
        AND m.movement_time >= DATE_FORMAT(CURDATE(),'%Y-%m-01')
  GROUP BY d.id, d.name
  ORDER BY cnt DESC, d.name
")->fetchAll();
$totalDiv = array_sum(array_column($divisi, 'cnt'));
$maxDiv   = max(array_merge([1], array_column($divisi, 'cnt')));

/* ---------- Kalender ---------- */
$st = $pdo->prepare("
  SELECT DATE(movement_time) d, SUM(type='masuk') masuk, SUM(type='keluar') keluar
  FROM stock_movements
  WHERE movement_time >= ? AND movement_time < ?
  GROUP BY d
");
$st->execute([$calStart, $calEnd]);
$events = [];
foreach ($st->fetchAll() as $r) $events[$r['d']] = $r;

$firstDow  = (int)date('N', strtotime($calStart)); // 1=Senin
$daysInMon = (int)date('t', strtotime($calStart));
$calTitle  = $BLN_PANJANG[(int)date('n', strtotime($calStart))-1].' '.date('Y', strtotime($calStart));

/* ---------- Riwayat ---------- */
$base = "
  SELECT m.*, i.name AS item_name, i.unit, d.name AS division_name, u.name AS user_name
  FROM stock_movements m
  JOIN items i ON i.id = m.item_id
  JOIN users u ON u.id = m.user_id
  LEFT JOIN divisions d ON d.id = m.division_id
";
if ($sel) {
  $q = $pdo->prepare($base." WHERE DATE(m.movement_time)=? ORDER BY m.movement_time DESC, m.id DESC LIMIT 100");
  $q->execute([$sel]);
  $history = $q->fetchAll();
} else {
  $history = $pdo->query($base." ORDER BY m.movement_time DESC, m.id DESC LIMIT 10")->fetchAll();
}

/* ---------- Sapaan ---------- */
$jam = (int)date('H');
$sapaan = $jam < 11 ? 'Selamat pagi' : ($jam < 15 ? 'Selamat siang' : ($jam < 18 ? 'Selamat sore' : 'Selamat malam'));
$namaDepan = explode(' ', trim($user['name'] ?? 'Pengguna'))[0];

/* ---------- Navigasi (dipakai di sidebar & offcanvas) ---------- */
function render_nav($jumlahLow){
  $isAdmin = ($_SESSION['user']['role'] ?? '') === 'admin';
  $menu = [
    // [href, ikon, label, aktif, khusus admin]
    ['index.php',      'bi-grid-1x2',          'Dashboard',     true,  false],
    ['stok_masuk.php', 'bi-box-arrow-in-down', 'Barang Masuk',  false, true],
    ['ambil.php',      'bi-box-arrow-up',      'Barang Keluar', false, false],
    ['barang.php',     'bi-tags',              'Kelola Barang', false, true],
    ['laporan.php',    'bi-file-earmark-bar-graph', 'Laporan',  false, true],
  ];
  echo '<div class="nav-label">Menu</div><nav class="nav-list">';
  foreach ($menu as [$href, $ico, $lbl, $act, $adminOnly]) {
    if ($adminOnly && !$isAdmin) continue;
    echo '<a href="'.$href.'" class="nav-item'.($act ? ' active' : '').'"><i class="bi '.$ico.'"></i><span>'.$lbl.'</span></a>';
  }
  echo '</nav><div class="nav-label mt-4">Akun</div><nav class="nav-list">';
  echo '<a href="logout.php" class="nav-item"><i class="bi bi-box-arrow-right"></i><span>Keluar</span></a></nav>';
  echo '<div class="side-card mt-auto">';
  if ($isAdmin) {
    echo '<div class="side-card-ico"><i class="bi bi-exclamation-triangle"></i></div>';
    if ($jumlahLow > 0) {
      echo '<h6>Butuh Restock</h6><p>'.$jumlahLow.' barang stoknya menipis atau kritis.</p>';
      echo '<a href="stok_masuk.php" class="btn-side">Catat Barang Masuk</a>';
    } else {
      echo '<h6>Stok Aman</h6><p>Semua barang masih di atas batas minimum.</p>';
      echo '<a href="laporan.php" class="btn-side">Lihat Laporan</a>';
    }
  } else {
    echo '<div class="side-card-ico"><i class="bi bi-box-arrow-up"></i></div>';
    echo '<h6>Catat Pengambilan</h6><p>Setiap barang yang diambil harus dicatat agar stok tetap akurat.</p>';
    echo '<a href="ambil.php" class="btn-side">Catat Barang Keluar</a>';
  }
  echo '</div>';
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard · Stok Gudang MBG</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  :root{
    --bg:#e7e4e4; --card:#fff; --ink:#0f1f17; --muted:#7b8680; --line:#eceeed;
    --g900:#06411f; --g800:#0a5a2c; --g600:#0a8f45; --g500:#0fb860; --g100:#dff5e8;
    --lime:#4be31b; --red:#e11d48; --red-soft:#ffe6ec; --amber:#d97706; --amber-soft:#fff3d9;
    --radius:22px;
  }
  *{box-sizing:border-box}
  body{font-family:'Plus Jakarta Sans',system-ui,sans-serif;background:var(--bg);color:var(--ink);min-height:100vh;}
  .shell{display:flex;gap:20px;padding:20px;max-width:1680px;margin:0 auto;}
  /* Sidebar */
  .sidebar{width:250px;flex:none;background:#fff;border-radius:26px;padding:24px 18px;display:flex;flex-direction:column;position:sticky;top:20px;height:calc(100vh - 40px);overflow:auto;}
  .brand{display:flex;align-items:center;gap:.8rem;padding:0 6px 22px;}
  .brand-logo{width:46px;height:46px;border-radius:12px;background:var(--g900);color:#fff;display:grid;place-items:center;font-size:1.35rem;flex:none;}
  .brand b{font-size:1.15rem;font-weight:800;letter-spacing:-.02em;line-height:1.1;display:block;}
  .brand small{color:var(--muted);font-size:.72rem;font-weight:500;}
  .nav-label{font-size:.72rem;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);padding:0 10px;margin:6px 0 8px;font-weight:600;}
  .nav-list{display:flex;flex-direction:column;gap:4px;}
  .nav-item{display:flex;align-items:center;gap:.8rem;padding:.7rem .9rem;border-radius:13px;color:#2b3a32;text-decoration:none;font-weight:500;font-size:.93rem;transition:.15s;}
  .nav-item i{font-size:1.1rem;}
  .nav-item:hover{background:#f1f5f2;color:var(--g900);}
  .nav-item.active{background:var(--g900);color:#fff;box-shadow:0 8px 18px rgba(6,65,31,.28);}
  .side-card{background:radial-gradient(120% 120% at 0% 0%,#14301f 0%,#08130d 70%);color:#fff;border-radius:18px;padding:18px;margin-top:24px;}
  .side-card-ico{width:34px;height:34px;border-radius:9px;background:rgba(255,255,255,.1);display:grid;place-items:center;margin-bottom:.8rem;color:#7dffb0;}
  .side-card h6{font-weight:700;font-size:1.05rem;margin:0 0 .3rem;}
  .side-card p{font-size:.78rem;color:#b8c7be;margin:0 0 .9rem;}
  .btn-side{display:block;text-align:center;background:var(--g800);color:#fff;text-decoration:none;font-weight:600;font-size:.85rem;padding:.65rem;border-radius:11px;}
  .btn-side:hover{background:var(--g600);color:#fff;}

  /* Konten */
  .content{flex:1;min-width:0;}
  .page-head{display:flex;justify-content:space-between;align-items:center;gap:1rem;margin:6px 4px 20px;flex-wrap:wrap;}
  .page-head h1{font-size:1.7rem;font-weight:800;letter-spacing:-.02em;margin:0;}
  .page-head .sub{color:#3b4a42;font-weight:500;font-size:.92rem;}
  .user-chip{display:flex;align-items:center;gap:.7rem;}
  .circle-btn{width:42px;height:42px;border-radius:50%;background:#fff;display:grid;place-items:center;color:#2b3a32;text-decoration:none;position:relative;}
  .circle-btn .dot{position:absolute;top:10px;right:11px;width:8px;height:8px;border-radius:50%;background:var(--red);border:2px solid #fff;}
  .user-chip .who{background:#fff;border-radius:99px;padding:5px 16px 5px 6px;display:flex;align-items:center;gap:.65rem;}
  .user-chip .av{width:38px;height:38px;border-radius:50%;background:var(--g100);color:var(--g800);display:grid;place-items:center;font-weight:800;}
  .user-chip .nm{font-weight:700;font-size:.85rem;line-height:1.15;}
  .user-chip .rl{font-size:.7rem;color:var(--muted);text-transform:capitalize;}

  .cardx{background:var(--card);border-radius:var(--radius);padding:20px 22px;height:100%;}
  .head{display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;margin-bottom:.9rem;}
  .head h2{font-size:1.15rem;font-weight:800;letter-spacing:-.01em;margin:0;}
  .head small{color:var(--muted);font-size:.8rem;display:block;margin-top:2px;}
  .select-pill{border:0;background:transparent;font-weight:600;font-size:.82rem;color:#3b4a42;cursor:pointer;}

  /* Banner */
  .banner{background:linear-gradient(120deg,var(--g900),#0b6b34);color:#fff;border-radius:var(--radius);padding:22px 26px;display:flex;align-items:center;gap:1.4rem;position:relative;overflow:hidden;}
  .banner::after{content:"";position:absolute;right:-40px;top:-60px;width:220px;height:220px;border-radius:50%;background:rgba(255,255,255,.07);}
  .banner::before{content:"";position:absolute;right:80px;bottom:-70px;width:150px;height:150px;border-radius:50%;background:rgba(255,255,255,.06);}
  .banner h3{font-weight:800;font-size:1.25rem;margin:0 0 .3rem;}
  .banner p{margin:0 0 .5rem;color:#d3efe0;font-size:.9rem;max-width:520px;}
  .banner a{color:#fff;font-weight:600;font-size:.85rem;}
  .banner .big{font-size:3.2rem;line-height:1;margin-left:auto;position:relative;z-index:1;opacity:.95;}

  /* Stat */
  .stat{border-radius:var(--radius);padding:18px 20px;background:#fff;position:relative;overflow:hidden;height:100%;}
  .stat::after{content:"";position:absolute;right:-10px;top:10px;width:130px;height:100px;opacity:.5;
    background-image:radial-gradient(#e8ecea 2px,transparent 2.5px);background-size:16px 16px;}
  .stat.dark{background:var(--g900);color:#fff;}
  .stat.dark::after{background-image:radial-gradient(rgba(255,255,255,.12) 2px,transparent 2.5px);}
  .stat .top{display:flex;justify-content:space-between;align-items:flex-start;position:relative;z-index:1;}
  .stat .ico{width:46px;height:46px;border-radius:14px;background:#ececec;display:grid;place-items:center;font-size:1.3rem;color:#3b4a42;}
  .stat.dark .ico{background:#fff;color:var(--g900);}
  .pill{font-size:.74rem;font-weight:700;padding:.28rem .65rem;border-radius:99px;}
  .pill.pos{background:var(--lime);color:#0b3a14;}
  .pill.neg{background:#ef1b1b;color:#fff;}
  .pill.neu{background:#e9ece9;color:#55625a;}
  .stat .lbl{margin-top:.7rem;font-size:.82rem;font-weight:500;color:#55625a;position:relative;z-index:1;}
  .stat.dark .lbl{color:#cfe8d9;}
  .stat .row2{display:flex;align-items:flex-end;gap:.8rem;position:relative;z-index:1;}
  .stat .num{font-size:2.1rem;font-weight:800;letter-spacing:-.03em;line-height:1.1;}
  .stat .vs{font-size:.68rem;color:#6a766f;line-height:1.2;padding-bottom:.4rem;}
  .stat.dark .vs{color:#bfdccb;}

  /* Tabel */
  .table-clean{margin:0;}
  .table-clean th{font-size:.7rem;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700;border-bottom:1px solid var(--line);padding:.6rem .8rem;white-space:nowrap;background:transparent;}
  .table-clean td{padding:.8rem;border-color:var(--line);vertical-align:middle;font-size:.88rem;}
  .table-clean tr:last-child td{border-bottom:0;}
  .tag{font-weight:700;font-size:.72rem;padding:.3rem .65rem;border-radius:99px;display:inline-block;}
  .tag.in{background:var(--g100);color:var(--g800);}
  .tag.out{background:var(--red-soft);color:var(--red);}
  .tag.warn{background:var(--amber-soft);color:var(--amber);}
  .tag.crit{background:var(--red-soft);color:var(--red);}
  .muted{color:var(--muted);}
  .empty{padding:2rem 1rem;text-align:center;color:var(--muted);}
  .empty i{font-size:2rem;display:block;opacity:.45;margin-bottom:.3rem;}
  .chart-box{position:relative;height:300px;}
  .legend{display:flex;gap:1rem;font-size:.75rem;color:#55625a;margin-bottom:.4rem;}
  .legend i{display:inline-block;width:9px;height:9px;border-radius:50%;margin-right:.35rem;}

  .bar{height:7px;border-radius:99px;background:#edf0ee;overflow:hidden;margin-top:.4rem;}
  .bar>div{height:100%;border-radius:99px;}

  /* Kalender */
  .cal-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.8rem;}
  .cal-head b{font-size:1rem;}
  .cal-nav{width:30px;height:30px;border-radius:50%;display:grid;place-items:center;color:#3b4a42;text-decoration:none;background:#f3f5f4;}
  .cal-nav:hover{background:var(--g100);color:var(--g900);}
  .cal-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px;text-align:center;}
  .cal-dow{font-size:.62rem;color:#a2aba6;font-weight:600;letter-spacing:.04em;padding-bottom:4px;}
  .cal-day{display:flex;flex-direction:column;align-items:center;justify-content:center;height:40px;border-radius:50%;text-decoration:none;color:#2b3a32;font-size:.82rem;font-weight:500;aspect-ratio:1;margin:0 auto;width:100%;max-width:40px;}
  .cal-day:hover{background:#f1f5f2;}
  .cal-day.today{background:var(--g100);color:var(--g900);font-weight:800;}
  .cal-day.sel{background:var(--g900);color:#fff;font-weight:700;}
  .dots{display:flex;gap:3px;height:5px;margin-top:2px;}
  .dots i{width:5px;height:5px;border-radius:50%;display:block;}
  .dots .m{background:var(--g500);} .dots .k{background:var(--red);}
  .cal-day.sel .dots .m{background:#7dffb0;}
  .cal-legend{display:flex;gap:1rem;font-size:.72rem;color:var(--muted);margin-top:.8rem;}
  .cal-legend i{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:.35rem;}

  /* Bubble */
  .bubbles{position:relative;width:170px;height:150px;flex:none;}
  .bubble{position:absolute;border-radius:50%;display:grid;place-items:center;color:#fff;font-weight:700;border:3px solid #fff;}
  .div-list{flex:1;min-width:0;}
  .div-row{margin-bottom:.7rem;}
  .div-row .t{display:flex;justify-content:space-between;font-size:.8rem;font-weight:600;}
  .div-row .t span:last-child{color:var(--muted);font-weight:500;}

  .mobile-top{display:none;}
  @media (max-width:991.98px){
    .sidebar{display:none;}
    .shell{padding:12px;display:block;}
    .mobile-top{display:flex;align-items:center;justify-content:space-between;background:#fff;border-radius:18px;padding:10px 14px;margin-bottom:14px;}
    .page-head h1{font-size:1.4rem;}
    .banner .big{display:none;}
    .chart-box{height:260px;}
  }
  .offcanvas-body{display:flex;flex-direction:column;}
  footer{color:#6b7570;font-size:.78rem;text-align:center;margin:22px 0 4px;}
</style>
</head>
<body>

<div class="shell">

  <!-- Sidebar desktop -->
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-logo"><i class="bi bi-box-seam"></i></div>
      <div><b>Stok MBG</b><small>SPPG Tanah Merah</small></div>
    </div>
    <?php render_nav($jumlahLow); ?>
  </aside>

  <!-- Konten -->
  <div class="content">

    <!-- Topbar mobile -->
    <div class="mobile-top">
      <div class="brand p-0">
        <div class="brand-logo" style="width:38px;height:38px;font-size:1.1rem"><i class="bi bi-box-seam"></i></div>
        <div><b style="font-size:1rem">Stok MBG</b></div>
      </div>
      <button class="btn btn-light" data-bs-toggle="offcanvas" data-bs-target="#menuMobile"><i class="bi bi-list fs-4"></i></button>
    </div>
    <div class="offcanvas offcanvas-start" tabindex="-1" id="menuMobile" style="width:280px">
      <div class="offcanvas-header">
        <div class="brand p-0">
          <div class="brand-logo"><i class="bi bi-box-seam"></i></div>
          <div><b>Stok MBG</b><small>SPPG Tanah Merah</small></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
      </div>
      <div class="offcanvas-body"><?php render_nav($jumlahLow); ?></div>
    </div>

    <!-- Header halaman -->
    <div class="page-head">
      <div>
        <h1>Dashboard Stok</h1>
        <div class="sub"><?= e(tgl_panjang($today)) ?></div>
      </div>
      <div class="user-chip">
        <a href="#stok-menipis" class="circle-btn" title="Stok menipis"><i class="bi bi-bell"></i><?php if ($jumlahLow): ?><span class="dot"></span><?php endif; ?></a>
        <div class="who">
          <div class="av"><?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?></div>
          <div><div class="nm"><?= e($user['name'] ?? '') ?></div><div class="rl"><?= e($user['role'] ?? '') ?></div></div>
        </div>
      </div>
    </div>

    <div class="row g-3">
      <!-- ============ Kolom kiri ============ -->
      <div class="col-xl-8">
        <div class="row g-3">

          <!-- Banner sapaan -->
          <div class="col-12">
            <div class="banner">
              <div style="position:relative;z-index:1">
                <h3><?= e($sapaan) ?>, <?= e($namaDepan) ?>!</h3>
                <?php if ($jumlahLow): ?>
                  <p>Hari ini ada <b><?= $jumlahLow ?> barang</b> yang stoknya menipis atau kritis. Yuk segera cek dan lakukan restock.</p>
                  <a href="#stok-menipis">Lihat daftar barang &rarr;</a>
                <?php else: ?>
                  <p>Semua stok barang dalam kondisi aman. Jangan lupa catat setiap barang yang masuk dan keluar.</p>
                  <a href="<?= $isAdmin ? 'stok_masuk.php' : 'ambil.php' ?>"><?= $isAdmin ? 'Catat barang masuk' : 'Catat pengambilan' ?> &rarr;</a>
                <?php endif; ?>
              </div>
              <div class="big"><i class="bi bi-clipboard-check"></i></div>
            </div>
          </div>

          <!-- Kartu statistik -->
          <div class="col-sm-6">
            <div class="stat dark">
              <div class="top">
                <div class="ico"><i class="bi bi-boxes"></i></div>
                <span class="pill pos">+<?= $jenisBulanIni ?> bulan ini</span>
              </div>
              <div class="lbl">Jenis Barang</div>
              <div class="row2"><div class="num"><?= $totalJenis ?></div><div class="vs">Terdaftar di<br>gudang</div></div>
            </div>
          </div>
          <div class="col-sm-6">
            <div class="stat">
              <div class="top">
                <div class="ico"><i class="bi bi-exclamation-octagon"></i></div>
                <span class="pill <?= $jumlahLow ? 'neg' : 'pos' ?>"><?= $jumlahLow ? 'Perlu restock' : 'Aman' ?></span>
              </div>
              <div class="lbl">Stok Menipis</div>
              <div class="row2"><div class="num"><?= $jumlahLow ?></div><div class="vs">Barang di bawah<br>batas minimum</div></div>
            </div>
          </div>
          <div class="col-sm-6">
            <div class="stat">
              <div class="top">
                <div class="ico"><i class="bi bi-box-arrow-in-down"></i></div>
                <span class="pill <?= $bMasukCls ?>"><?= $bMasukTxt ?></span>
              </div>
              <div class="lbl">Barang Masuk Hari Ini</div>
              <div class="row2"><div class="num"><?= fmt($masukHari) ?></div><div class="vs">Dibanding<br>kemarin</div></div>
            </div>
          </div>
          <div class="col-sm-6">
            <div class="stat">
              <div class="top">
                <div class="ico"><i class="bi bi-box-arrow-up"></i></div>
                <span class="pill <?= $bKeluarCls ?>"><?= $bKeluarTxt ?></span>
              </div>
              <div class="lbl">Barang Keluar Hari Ini</div>
              <div class="row2"><div class="num"><?= fmt($keluarHari) ?></div><div class="vs">Dibanding<br>kemarin</div></div>
            </div>
          </div>

          <!-- Grafik -->
          <div class="col-12">
            <div class="cardx">
              <div class="head">
                <div><h2>Pergerakan Stok</h2><small>Total barang masuk dan keluar</small></div>
                <select id="rentang" class="select-pill">
                  <option value="bulan">6 bulan terakhir</option>
                  <option value="hari">14 hari terakhir</option>
                </select>
              </div>
              <div class="legend">
                <span><i style="background:var(--g500)"></i>Masuk</span>
                <span><i style="background:var(--g900)"></i>Keluar</span>
              </div>
              <div class="chart-box"><canvas id="chartGerak"></canvas></div>
            </div>
          </div>

          <!-- Stok menipis -->
          <div class="col-12" id="stok-menipis">
            <div class="cardx">
              <div class="head"><div><h2>Barang Perlu Restock</h2><small>Stok di bawah atau sama dengan batas minimum</small></div>
                <?php if ($isAdmin): ?><a href="stok_masuk.php" class="btn btn-sm text-white fw-semibold" style="background:var(--g900);border-radius:10px">+ Barang Masuk</a><?php endif; ?></div>
              <?php if ($lowItems): ?>
              <div class="table-responsive">
                <table class="table table-clean">
                  <thead><tr><th>Kode</th><th>Barang</th><th>Kategori</th><th class="text-end">Stok</th><th class="text-end">Minimum</th><th>Status</th></tr></thead>
                  <tbody>
                  <?php foreach ($lowItems as $it): ?>
                    <tr>
                      <td class="muted"><?= e($it['code']) ?></td>
                      <td class="fw-semibold"><?= e($it['name']) ?></td>
                      <td><?= e($it['category'] ?: '—') ?></td>
                      <td class="text-end fw-bold"><?= fmt($it['stock']) ?> <span class="muted fw-normal"><?= e($it['unit']) ?></span></td>
                      <td class="text-end muted"><?= fmt($it['min_stock']) ?></td>
                      <td><span class="tag <?= $it['status'] === 'Kritis' ? 'crit' : 'warn' ?>"><?= e($it['status']) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <?php else: ?>
                <div class="empty"><i class="bi bi-check-circle"></i>Tidak ada barang yang perlu restock.</div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Riwayat -->
          <div class="col-12">
            <div class="cardx">
              <div class="head">
                <div>
                  <h2><?= $sel ? 'Transaksi '.e(tgl_panjang($sel)) : 'Riwayat Terakhir' ?></h2>
                  <small><?= $sel ? count($history).' transaksi pada tanggal ini' : '10 transaksi terbaru' ?></small>
                </div>
                <?php if ($sel): ?><a href="<?= e(qs(['m' => $ym])) ?>" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px">Tampilkan terbaru</a><?php endif; ?>
              </div>
              <?php if ($history): ?>
              <div class="table-responsive">
                <table class="table table-clean">
                  <thead><tr><th>Waktu</th><th>Barang</th><th>Jenis</th><th class="text-end">Jumlah</th><th>Divisi</th><th>Oleh</th><th>Catatan</th></tr></thead>
                  <tbody>
                  <?php foreach ($history as $h): $in = $h['type'] === 'masuk'; ?>
                    <tr>
                      <td class="muted text-nowrap"><?= e(tgl_id($h['movement_time'])) ?></td>
                      <td class="fw-semibold"><?= e($h['item_name']) ?></td>
                      <td><span class="tag <?= $in ? 'in' : 'out' ?>"><?= $in ? 'Masuk' : 'Keluar' ?></span></td>
                      <td class="text-end fw-bold" style="color:<?= $in ? 'var(--g600)' : 'var(--red)' ?>"><?= $in ? '+' : '−' ?><?= fmt($h['quantity']) ?> <span class="muted fw-normal"><?= e($h['unit']) ?></span></td>
                      <td><?= e($h['division_name'] ?: '—') ?></td>
                      <td><?= e($h['user_name']) ?></td>
                      <td class="muted"><?= e($h['note'] ?: '—') ?></td>
                    </tr>
                  <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <?php else: ?>
                <div class="empty"><i class="bi bi-inbox"></i><?= $sel ? 'Tidak ada transaksi pada tanggal ini.' : 'Belum ada transaksi.' ?></div>
              <?php endif; ?>
            </div>
          </div>

        </div>
      </div>

      <!-- ============ Kolom kanan ============ -->
      <div class="col-xl-4">
        <div class="row g-3">

          <!-- Kalender -->
          <div class="col-md-6 col-xl-12">
            <div class="cardx">
              <div class="head"><div><h2>Kalender</h2><small>Klik tanggal untuk melihat transaksi</small></div></div>
              <div class="cal-head">
                <a class="cal-nav" href="<?= e(qs(['m' => $prevYm, 'tgl' => $sel])) ?>"><i class="bi bi-chevron-left"></i></a>
                <b><?= e($calTitle) ?></b>
                <a class="cal-nav" href="<?= e(qs(['m' => $nextYm, 'tgl' => $sel])) ?>"><i class="bi bi-chevron-right"></i></a>
              </div>
              <div class="cal-grid">
                <?php foreach (['SEN','SEL','RAB','KAM','JUM','SAB','MIN'] as $dn): ?><div class="cal-dow"><?= $dn ?></div><?php endforeach; ?>
                <?php for ($i = 1; $i < $firstDow; $i++): ?><div></div><?php endfor; ?>
                <?php for ($d = 1; $d <= $daysInMon; $d++):
                  $date = sprintf('%s-%02d', $ym, $d);
                  $ev = $events[$date] ?? null;
                  $cls = ($date === $today ? ' today' : '').($date === $sel ? ' sel' : '');
                ?>
                  <a class="cal-day<?= $cls ?>" href="<?= e(qs(['m' => $ym, 'tgl' => $date])) ?>">
                    <?= $d ?>
                    <span class="dots"><?php if ($ev && $ev['masuk'] > 0): ?><i class="m"></i><?php endif; ?><?php if ($ev && $ev['keluar'] > 0): ?><i class="k"></i><?php endif; ?></span>
                  </a>
                <?php endfor; ?>
              </div>
              <div class="cal-legend">
                <span><i style="background:var(--g500)"></i>Ada barang masuk</span>
                <span><i style="background:var(--red)"></i>Ada barang keluar</span>
              </div>
            </div>
          </div>

          <!-- Status stok -->
          <div class="col-md-6 col-xl-12">
            <div class="cardx">
              <div class="head"><div><h2>Status Stok</h2><small>Kondisi seluruh barang</small></div></div>
              <?php if ($totalJenis): ?>
                <div style="height:200px;position:relative"><canvas id="chartStatus"></canvas></div>
                <div class="mt-3">
                  <?php
                    $sc = ['Aman' => ['var(--g500)', 'in'], 'Menipis' => ['#f59e0b', 'warn'], 'Kritis' => ['var(--red)', 'crit']];
                    foreach ($status as $nm => $n):
                      $p = $totalJenis ? round($n / $totalJenis * 100) : 0;
                  ?>
                    <div class="d-flex justify-content-between align-items-center py-1" style="font-size:.88rem">
                      <span><i class="bi bi-circle-fill me-2" style="color:<?= $sc[$nm][0] ?>;font-size:.6rem"></i><?= $nm ?></span>
                      <span class="d-flex align-items-center gap-3"><b><?= $n ?> barang</b><span class="tag <?= $sc[$nm][1] ?>"><?= $p ?>%</span></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php else: ?>
                <div class="empty"><i class="bi bi-box"></i>Belum ada data barang.</div>
              <?php endif; ?>
            </div>
          </div>

          <!-- Divisi -->
          <div class="col-12">
            <div class="cardx">
              <div class="head"><div><h2>Pemakaian Divisi</h2><small>Jumlah pengambilan bulan ini</small></div></div>
              <div class="d-flex align-items-center gap-3 flex-wrap flex-sm-nowrap">
                <div class="bubbles">
                  <?php
                    $pos = [[0, 20], [88, 0], [84, 70]];
                    $cols = ['var(--g900)', 'var(--g600)', 'var(--g500)'];
                    for ($i = 0; $i < 3; $i++):
                      $cnt = $divisi[$i]['cnt'] ?? 0;
                      $share = $totalDiv ? $cnt / $totalDiv : 0;
                      $size = (int)round(54 + $share * 76);
                  ?>
                    <div class="bubble" style="width:<?= $size ?>px;height:<?= $size ?>px;left:<?= $pos[$i][0] ?>px;top:<?= $pos[$i][1] ?>px;background:<?= $cols[$i] ?>;font-size:<?= $i === 0 ? '1.05rem' : '.85rem' ?>;z-index:<?= 3 - $i ?>"><?= round($share * 100) ?>%</div>
                  <?php endfor; ?>
                </div>
                <div class="div-list">
                  <?php foreach ($divisi as $dv): ?>
                    <div class="div-row">
                      <div class="t"><span><?= e($dv['name']) ?></span><span><?= (int)$dv['cnt'] ?>×</span></div>
                      <div class="bar"><div style="width:<?= max(3, round($dv['cnt'] / $maxDiv * 100)) ?>%;background:var(--g600)"></div></div>
                    </div>
                  <?php endforeach; ?>
                  <?php if (!$divisi): ?><div class="muted small">Belum ada data divisi.</div><?php endif; ?>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>

    <footer>© <?= date('Y') ?> Stok Gudang MBG · SPPG Tanah Merah</footer>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
const DATA = <?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
Chart.defaults.font.family = "'Plus Jakarta Sans', sans-serif";
Chart.defaults.color = '#7b8680';

// Grafik batang masuk vs keluar
const ctx = document.getElementById('chartGerak');
let gerak;
function drawGerak(key){
  const d = DATA[key];
  if (gerak) gerak.destroy();
  gerak = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: d.labels,
      datasets: [
        { label: 'Masuk',  data: d.masuk,  backgroundColor: '#0fb860', borderRadius: 20, borderSkipped: false, barPercentage: .8, categoryPercentage: .7 },
        { label: 'Keluar', data: d.keluar, backgroundColor: '#06411f', borderRadius: 20, borderSkipped: false, barPercentage: .8, categoryPercentage: .7 }
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false }, tooltip: { backgroundColor: '#06411f', padding: 10, cornerRadius: 10 } },
      scales: {
        x: { grid: { display: false }, border: { display: false } },
        y: { beginAtZero: true, border: { display: false }, grid: { color: '#f0f2f1' }, ticks: { precision: 0 } }
      }
    }
  });
}
drawGerak('bulan');
document.getElementById('rentang').addEventListener('change', e => drawGerak(e.target.value));

// Pie status stok
const st = document.getElementById('chartStatus');
if (st) {
  new Chart(st, {
    type: 'pie',
    data: {
      labels: ['Aman', 'Menipis', 'Kritis'],
      datasets: [{ data: DATA.status, backgroundColor: ['#0fb860', '#f59e0b', '#e11d48'], borderColor: '#fff', borderWidth: 3 }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
  });
}
</script>
</body>
</html>