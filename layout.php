<?php
/**
 * Layout bersama bergaya dashboard.
 * Pemakaian di halaman lain:
 *   require 'config.php'; require 'layout.php';
 *   layout_start('Judul Halaman', 'kunci_menu', 'Subjudul');
 *   ... isi halaman ...
 *   layout_end();
 */
date_default_timezone_set('Asia/Jakarta');

function layout_flash($type, $msg){ $_SESSION['flash'] = ['type' => $type, 'msg' => $msg]; }

function layout_menu(){
  return [
    // [href, ikon, label, khusus admin]
    'dashboard' => ['index.php',      'bi-grid-1x2',               'Dashboard',     false],
    'masuk'     => ['stok_masuk.php', 'bi-box-arrow-in-down',      'Barang Masuk',  true],
    'keluar'    => ['ambil.php',      'bi-box-arrow-up',           'Barang Keluar', false],
    'barang'    => ['barang.php',     'bi-tags',                   'Kelola Barang', true],
    'laporan'   => ['laporan.php',    'bi-file-earmark-bar-graph', 'Laporan',       true],
  ];
}

function layout_nav($active, $low){
  $isAdmin = ($_SESSION['user']['role'] ?? '') === 'admin';
  echo '<div class="nav-label">Menu</div><nav class="nav-list">';
  foreach (layout_menu() as $key => [$href, $ico, $lbl, $adminOnly]) {
    if ($adminOnly && !$isAdmin) continue;
    echo '<a href="'.$href.'" class="nav-item'.($key === $active ? ' active' : '').'"><i class="bi '.$ico.'"></i><span>'.$lbl.'</span></a>';
  }
  echo '</nav><div class="nav-label mt-4">Akun</div><nav class="nav-list">';
  echo '<a href="logout.php" class="nav-item"><i class="bi bi-box-arrow-right"></i><span>Keluar</span></a></nav>';
  if ($isAdmin) {
    echo '<div class="side-card mt-auto"><div class="side-card-ico"><i class="bi bi-exclamation-triangle"></i></div>';
    if ($low > 0) {
      echo '<h6>Butuh Restock</h6><p>'.$low.' barang stoknya menipis atau kritis.</p><a href="stok_masuk.php" class="btn-side">Catat Barang Masuk</a>';
    } else {
      echo '<h6>Stok Aman</h6><p>Semua barang masih di atas batas minimum.</p><a href="laporan.php" class="btn-side">Lihat Laporan</a>';
    }
    echo '</div>';
  } else {
    echo '<div class="side-card mt-auto"><div class="side-card-ico"><i class="bi bi-box-arrow-up"></i></div>';
    echo '<h6>Catat Pengambilan</h6><p>Setiap barang yang diambil harus dicatat agar stok tetap akurat.</p><a href="ambil.php" class="btn-side">Catat Barang Keluar</a>';
    echo '</div>';
  }
}

function layout_start($title, $active = '', $sub = ''){
  global $pdo;
  $user = $_SESSION['user'] ?? ['name' => '', 'role' => ''];
  $low  = (int)$pdo->query("SELECT COUNT(*) FROM items WHERE stock <= min_stock")->fetchColumn();
  $flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
  ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · Stok Gudang MBG</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  :root{
    --bg:#e7e4e4; --card:#fff; --ink:#0f1f17; --muted:#7b8680; --line:#eceeed;
    --g900:#06411f; --g800:#0a5a2c; --g600:#0a8f45; --g500:#0fb860; --g100:#dff5e8;
    --red:#e11d48; --red-soft:#ffe6ec; --amber:#d97706; --amber-soft:#fff3d9; --radius:22px;
  }
  *{box-sizing:border-box}
  body{font-family:'Plus Jakarta Sans',system-ui,sans-serif;background:var(--bg);color:var(--ink);min-height:100vh;}
  .shell{display:flex;gap:20px;padding:20px;max-width:1680px;margin:0 auto;}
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
  /* height:auto — kartu tidak boleh memanjang setinggi layar dan mendorong konten berikutnya ke bawah lipatan */
  .cardx{background:var(--card);border-radius:var(--radius);padding:22px 24px;height:auto;}
  .head{display:flex;justify-content:space-between;align-items:flex-start;gap:.5rem;margin-bottom:1rem;}
  .head h2{font-size:1.15rem;font-weight:800;letter-spacing:-.01em;margin:0;}
  .head small{color:var(--muted);font-size:.8rem;display:block;margin-top:2px;}
  .tag{font-weight:700;font-size:.72rem;padding:.3rem .65rem;border-radius:99px;display:inline-block;}
  .tag.in{background:var(--g100);color:var(--g800);} .tag.out{background:var(--red-soft);color:var(--red);}
  .tag.warn{background:var(--amber-soft);color:var(--amber);} .tag.crit{background:var(--red-soft);color:var(--red);}
  .muted{color:var(--muted);}
  .table-clean{margin:0;}
  .table-clean th{font-size:.7rem;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700;border-bottom:1px solid var(--line);padding:.6rem .8rem;white-space:nowrap;background:transparent;}
  .table-clean td{padding:.8rem;border-color:var(--line);vertical-align:middle;font-size:.88rem;}
  .table-clean tr:last-child td{border-bottom:0;}
  .empty{padding:2rem 1rem;text-align:center;color:var(--muted);}
  .empty i{font-size:2rem;display:block;opacity:.45;margin-bottom:.3rem;}
  .flabel{font-size:.8rem;font-weight:700;color:#2b3a32;margin-bottom:.4rem;display:block;}
  .finput{border:1.5px solid #e3e8e5;border-radius:13px;padding:.75rem .95rem;font-size:.93rem;background:#fafcfb;width:100%;}
  .finput:focus{border-color:var(--g500);box-shadow:0 0 0 4px rgba(15,184,96,.14);background:#fff;outline:0;}
  .btn-main{background:var(--g900);color:#fff;border:0;border-radius:13px;padding:.85rem 1.2rem;font-weight:700;font-size:.95rem;width:100%;transition:.15s;}
  .btn-main:hover{background:var(--g800);color:#fff;box-shadow:0 8px 18px rgba(6,65,31,.25);}
  .btn-main.red{background:var(--red);} .btn-main.red:hover{background:#be123c;}
  .toast-msg{border-radius:16px;padding:.9rem 1.1rem;display:flex;gap:.7rem;align-items:center;font-weight:600;font-size:.9rem;margin-bottom:16px;}
  .toast-msg.success{background:var(--g100);color:#14532d;} .toast-msg.error{background:var(--red-soft);color:#9f1239;}
  .mobile-top{display:none;}
  @media (max-width:991.98px){
    .sidebar{display:none;} .shell{padding:12px;display:block;}
    .mobile-top{display:flex;align-items:center;justify-content:space-between;background:#fff;border-radius:18px;padding:10px 14px;margin-bottom:14px;}
    .page-head h1{font-size:1.4rem;}
  }
  .offcanvas-body{display:flex;flex-direction:column;}
  footer{color:#6b7570;font-size:.78rem;text-align:center;margin:22px 0 4px;}
</style>
</head>
<body>
<div class="shell">
  <aside class="sidebar">
    <div class="brand"><div class="brand-logo"><i class="bi bi-box-seam"></i></div><div><b>Stok MBG</b><small>SPPG Tanah Merah</small></div></div>
    <?php layout_nav($active, $low); ?>
  </aside>
  <div class="content">
    <div class="mobile-top">
      <div class="brand p-0"><div class="brand-logo" style="width:38px;height:38px;font-size:1.1rem"><i class="bi bi-box-seam"></i></div><div><b style="font-size:1rem">Stok MBG</b></div></div>
      <button class="btn btn-light" data-bs-toggle="offcanvas" data-bs-target="#menuMobile"><i class="bi bi-list fs-4"></i></button>
    </div>
    <div class="offcanvas offcanvas-start" tabindex="-1" id="menuMobile" style="width:280px">
      <div class="offcanvas-header">
        <div class="brand p-0"><div class="brand-logo"><i class="bi bi-box-seam"></i></div><div><b>Stok MBG</b><small>SPPG Tanah Merah</small></div></div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
      </div>
      <div class="offcanvas-body"><?php layout_nav($active, $low); ?></div>
    </div>

    <div class="page-head">
      <div><h1><?= e($title) ?></h1><?php if ($sub): ?><div class="sub"><?= e($sub) ?></div><?php endif; ?></div>
      <div class="user-chip">
        <a href="index.php" class="circle-btn" title="Dashboard"><i class="bi bi-house"></i></a>
        <div class="who">
          <div class="av"><?= e(strtoupper(substr($user['name'] ?? 'U', 0, 1))) ?></div>
          <div><div class="nm"><?= e($user['name'] ?? '') ?></div><div class="rl"><?= e($user['role'] ?? '') ?></div></div>
        </div>
      </div>
    </div>

    <?php if ($flash): ?>
      <div class="toast-msg <?= e($flash['type']) ?>"><i class="bi <?= $flash['type'] === 'success' ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i><?= e($flash['msg']) ?></div>
    <?php endif; ?>
<?php
}

function layout_end(){
  ?>
    <footer>© <?= date('Y') ?> Stok Gudang MBG · SPPG Tanah Merah</footer>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}
