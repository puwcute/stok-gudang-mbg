<?php
require 'config.php';
require_admin(); // laporan khusus admin
require 'layout.php';

function fmt_qty($v){ return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','); }

/* ---------- Filter ---------- */
$from = trim($_GET['from'] ?? '');
$to   = trim($_GET['to'] ?? '');
$type = $_GET['type'] ?? '';
$div  = (int)($_GET['division'] ?? 0);
$q    = trim($_GET['q'] ?? '');

$valid = fn($d) => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
if ($from !== '' && !$valid($from)) $from = '';
if ($to   !== '' && !$valid($to))   $to   = '';
if (!in_array($type, ['masuk', 'keluar'], true)) $type = '';

$where = ['1=1'];
$args  = [];
if ($from !== '') { $where[] = 'sm.movement_time >= ?'; $args[] = $from.' 00:00:00'; }
if ($to   !== '') { $where[] = 'sm.movement_time <= ?'; $args[] = $to.' 23:59:59'; }
if ($type !== '') { $where[] = 'sm.type = ?';           $args[] = $type; }
if ($div  > 0)    { $where[] = 'sm.division_id = ?';    $args[] = $div; }
if ($q    !== '') { $where[] = '(i.name LIKE ? OR i.code LIKE ? OR sm.note LIKE ?)';
                    $args[] = "%$q%"; $args[] = "%$q%"; $args[] = "%$q%"; }
$whereSql = implode(' AND ', $where);

$st = $pdo->prepare("
  SELECT sm.*, i.name AS item_name, i.code AS item_code, i.unit,
         u.name AS user_name, d.name AS division_name,
         c.name AS category_name
  FROM stock_movements sm
  JOIN items i ON i.id = sm.item_id
  JOIN users u ON u.id = sm.user_id
  LEFT JOIN divisions d ON d.id = sm.division_id
  LEFT JOIN categories c ON c.id = i.category_id
  WHERE $whereSql
  ORDER BY sm.movement_time DESC, sm.id DESC
");
$st->execute($args);
$rows = $st->fetchAll();

/* ---------- Data pendukung export ---------- */
$divisions = $pdo->query('SELECT * FROM divisions ORDER BY name')->fetchAll();
$labelDiv = '';
if ($div > 0) { foreach ($divisions as $d) { if ((int)$d['id'] === $div) { $labelDiv = $d['name']; break; } } }

$userName = $_SESSION['user']['name'] ?? 'Administrator';
$printedAt = date('d/m/Y H:i');
$periodeTxt = ($from !== '' || $to !== '')
  ? (($from !== '' ? date('d/m/Y', strtotime($from)) : 'awal') . ' – ' . ($to !== '' ? date('d/m/Y', strtotime($to)) : 'sekarang'))
  : 'Semua tanggal';
$filterTxt = [];
if ($type !== '')   { $filterTxt[] = 'Jenis: '.($type === 'masuk' ? 'Masuk' : 'Keluar'); }
if ($labelDiv !== '') { $filterTxt[] = 'Divisi: '.$labelDiv; }
if ($q !== '')      { $filterTxt[] = 'Pencarian: "'.$q.'"'; }
$filterTxt = $filterTxt ? implode(' · ', $filterTxt) : 'Tanpa filter tambahan';

$inCount = $outCount = 0;
foreach ($rows as $r) { $r['type'] === 'masuk' ? $inCount++ : $outCount++; }

$exportUrl = 'laporan.php?'.http_build_query(array_filter([
  'from' => $from, 'to' => $to, 'type' => $type,
  'division' => $div > 0 ? $div : '', 'q' => $q, 'export' => 'xlsx',
], fn($v) => $v !== '' && $v !== null));
$exportCsvUrl = 'laporan.php?'.http_build_query(array_filter([
  'from' => $from, 'to' => $to, 'type' => $type,
  'division' => $div > 0 ? $div : '', 'q' => $q, 'export' => 'csv',
], fn($v) => $v !== '' && $v !== null));

/* ---------- Export Excel (.xlsx) ---------- */
if (($_GET['export'] ?? '') === 'xlsx') {
  require 'excel_export.php';

  $headers = [
    ['label' => 'Waktu',        'type' => 'center'],
    ['label' => 'Kode Barang',  'type' => 'center'],
    ['label' => 'Nama Barang',  'type' => 'text'],
    ['label' => 'Kategori',     'type' => 'text'],
    ['label' => 'Jenis',        'type' => 'center'],
    ['label' => 'Jumlah',       'type' => 'signed'],
    ['label' => 'Satuan',       'type' => 'center'],
    ['label' => 'Divisi',       'type' => 'text'],
    ['label' => 'Petugas',      'type' => 'text'],
    ['label' => 'Catatan',      'type' => 'text'],
  ];

  $data = [];
  foreach ($rows as $r) {
    $qty = (float)$r['quantity'];
    $data[] = [
      date('d/m/Y H:i', strtotime($r['movement_time'])),
      $r['item_code'],
      $r['item_name'],
      $r['category_name'] ?: 'Tanpa kategori',
      $r['type'] === 'masuk' ? 'Masuk' : 'Keluar',
      $r['type'] === 'masuk' ? $qty : -$qty,
      $r['unit'],
      $r['division_name'] ?: '-',
      $r['user_name'],
      $r['note'] ?: '-',
    ];
  }

  $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
  $ok = xlsx_write(
    $tmp,
    'Laporan Stok',
    'LAPORAN MUTASI STOK',
    [
      'SPPG Tanah Merah · Sistem Stok Gudang MBG',
      'Periode: '.$periodeTxt.'   |   Filter: '.$filterTxt,
      'Dicetak: '.$printedAt.' WIB   |   Oleh: '.$userName,
    ],
    $headers,
    [18, 14, 30, 20, 10, 12, 10, 16, 20, 34],
    $data,
    [
      ['label' => 'Jumlah transaksi', 'value' => count($rows)],
      ['label' => 'Transaksi masuk',  'value' => $inCount],
      ['label' => 'Transaksi keluar', 'value' => $outCount],
    ]
  );

  if (!$ok) {
    @unlink($tmp);
    layout_flash('error', 'Export Excel gagal dibuat. Coba export CSV sebagai alternatif.');
  } else {
    $file = 'laporan-stok-'.date('Ymd-His').'.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="'.$file.'"');
    header('Content-Length: '.filesize($tmp));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    readfile($tmp);
    @unlink($tmp);
    exit;
  }
}

/* ---------- Export CSV (mengikuti filter aktif) ---------- */
if (($_GET['export'] ?? '') === 'csv') {
  $file = 'laporan-stok-'.date('Ymd-His').'.csv';
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="'.$file.'"');
  header('Cache-Control: no-store, no-cache, must-revalidate');
  header('Pragma: no-cache');

  $out = fopen('php://output', 'w');
  fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
  fputcsv($out, ['Waktu', 'Kode Barang', 'Nama Barang', 'Kategori', 'Jenis', 'Jumlah', 'Satuan', 'Divisi', 'Petugas', 'Catatan'], ';');
  foreach ($rows as $r) {
    fputcsv($out, [
      date('d/m/Y H:i', strtotime($r['movement_time'])),
      $r['item_code'],
      $r['item_name'],
      $r['category_name'] ?: 'Tanpa kategori',
      $r['type'] === 'masuk' ? 'Masuk' : 'Keluar',
      ($r['type'] === 'masuk' ? '' : '-').fmt_qty($r['quantity']),
      $r['unit'],
      $r['division_name'] ?: '-',
      $r['user_name'],
      $r['note'] ?: '-',
    ], ';');
  }
  fclose($out);
  exit;
}

$BLN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$tgl = function($ts) use ($BLN){ $t = strtotime($ts); return date('d', $t).' '.$BLN[(int)date('n', $t)-1].' '.date('Y, H:i', $t); };

$filtered = ($from !== '' || $to !== '' || $type !== '' || $div > 0 || $q !== '');
$totalAll = (int)$pdo->query('SELECT COUNT(*) FROM stock_movements')->fetchColumn();
$now = date('H:i:s');

layout_start('Laporan', 'laporan', 'Riwayat mutasi stok masuk dan keluar');
?>
<style>
  .filters{display:grid;grid-template-columns:repeat(4,1fr) auto;gap:12px;align-items:end;}
  .filters .btn-main{width:auto;padding:.78rem 1.15rem;white-space:nowrap;}
  .stat-row{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px;}
  .stat-mini{background:#fff;border-radius:18px;padding:14px 16px;}
  .stat-mini .k{font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700;}
  .stat-mini .v{font-size:1.4rem;font-weight:800;letter-spacing:-.02em;line-height:1.2;}
  .stat-mini .v.in{color:var(--g600);} .stat-mini .v.out{color:var(--red);}
  .reset-link{font-size:.8rem;font-weight:600;color:var(--muted);text-decoration:none;margin-left:8px;}
  .reset-link:hover{color:var(--g800);}
  .cell-nowrap{white-space:nowrap;}
  .active-filters{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin-top:.75rem;font-size:.78rem;}
  .active-filters .lbl{color:var(--muted);font-weight:600;}
  .active-filters .chip{background:#eef4f0;color:#14432b;border-radius:999px;padding:.2rem .6rem;font-weight:600;}
  .live-line{display:flex;align-items:center;gap:.45rem;font-size:.78rem;color:var(--muted);margin-top:1rem;}
  .live-dot{width:8px;height:8px;border-radius:50%;background:var(--g500);box-shadow:0 0 0 0 rgba(15,184,96,.55);animation:pulse 2s infinite;}
  @keyframes pulse{70%{box-shadow:0 0 0 7px rgba(15,184,96,0)}100%{box-shadow:0 0 0 0 rgba(15,184,96,0)}}
  @media (prefers-reduced-motion:reduce){.live-dot{animation:none}}
  @media (max-width:991.98px){ .filters{grid-template-columns:1fr 1fr;} .stat-row{grid-template-columns:1fr;} }
</style>

<div class="cardx mb-3">
  <div class="head"><div><h2>Filter Laporan</h2><small>Kosongkan tanggal untuk menampilkan semua riwayat</small></div>
    <div class="d-flex gap-2">
      <a href="index.php" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px">Dashboard</a>
      <a href="<?= e($exportCsvUrl) ?>" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px" title="File CSV, cocok untuk diolah ulang">
        <i class="bi bi-filetype-csv me-1"></i>CSV
      </a>
      <a href="<?= e($exportUrl) ?>" class="btn btn-sm fw-semibold" style="border-radius:10px;background:var(--g900);color:#fff" title="File Excel siap cetak">
        <i class="bi bi-file-earmark-excel me-1"></i>Export Excel
      </a>
    </div>
  </div>

  <form method="get" class="filters">
    <div>
      <label class="flabel" for="from">Dari tanggal</label>
      <input type="date" class="finput" id="from" name="from" value="<?= e($from) ?>">
    </div>
    <div>
      <label class="flabel" for="to">Sampai tanggal</label>
      <input type="date" class="finput" id="to" name="to" value="<?= e($to) ?>">
    </div>
    <div>
      <label class="flabel" for="type">Jenis</label>
      <select class="finput" id="type" name="type">
        <option value="">Semua jenis</option>
        <option value="masuk"  <?= $type === 'masuk'  ? 'selected' : '' ?>>Barang masuk</option>
        <option value="keluar" <?= $type === 'keluar' ? 'selected' : '' ?>>Barang keluar</option>
      </select>
    </div>
    <div>
      <label class="flabel" for="division">Divisi</label>
      <select class="finput" id="division" name="division">
        <option value="">Semua divisi</option>
        <?php foreach ($divisions as $d): ?>
          <option value="<?= (int)$d['id'] ?>" <?= $div === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="flabel" for="q">Cari</label>
      <div style="display:flex;gap:8px">
        <input class="finput" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama barang / kode">
        <button class="btn-main"><i class="bi bi-search"></i></button>
      </div>
    </div>
  </form>
  <?php if ($filtered): ?>
    <a href="laporan.php" class="reset-link"><i class="bi bi-x-circle"></i> Reset filter</a>
  <?php endif; ?>
  <?php if ($filtered): ?>
    <div class="active-filters">
      <span class="lbl">Filter aktif:</span>
      <?php if ($from !== ''): ?><span class="chip">Dari <?= e(date('d/m/Y', strtotime($from))) ?></span><?php endif; ?>
      <?php if ($to !== ''): ?><span class="chip">Sampai <?= e(date('d/m/Y', strtotime($to))) ?></span><?php endif; ?>
      <?php if ($type !== ''): ?><span class="chip"><?= $type === 'masuk' ? 'Barang masuk' : 'Barang keluar' ?></span><?php endif; ?>
      <?php if ($div > 0): ?><span class="chip">Divisi <?= e($labelDiv ?: '#'.$div) ?></span><?php endif; ?>
      <?php if ($q !== ''): ?><span class="chip">Cari “<?= e($q) ?>”</span><?php endif; ?>
    </div>
  <?php endif; ?>
  <div class="live-line"><span class="live-dot"></span>Data langsung dari database · diperbarui <?= e($now) ?> WIB · halaman menyegar sendiri tiap 30 detik</div>
</div>

<div class="stat-row">
  <div class="stat-mini"><div class="k">Total transaksi</div><div class="v"><?= count($rows) ?></div></div>
  <div class="stat-mini"><div class="k">Barang masuk</div><div class="v in"><?= $inCount ?></div></div>
  <div class="stat-mini"><div class="k">Barang keluar</div><div class="v out"><?= $outCount ?></div></div>
</div>

<div class="cardx">
  <div class="head"><div><h2>Mutasi Stok</h2>
    <small><?= $filtered ? 'Hasil sesuai filter' : 'Seluruh riwayat transaksi' ?> · <?= count($rows) ?> baris</small></div></div>

  <?php if ($rows): ?>
  <div class="table-responsive">
    <table class="table table-clean">
      <thead><tr>
        <th>Waktu</th><th>Barang</th><th>Jenis</th><th class="text-end">Jumlah</th>
        <th>Divisi</th><th>Oleh</th><th>Catatan</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $in = $r['type'] === 'masuk'; ?>
        <tr>
          <td class="muted cell-nowrap"><?= e($tgl($r['movement_time'])) ?></td>
          <td>
            <div class="fw-semibold"><?= e($r['item_name']) ?></div>
            <div class="muted" style="font-size:.75rem"><?= e($r['item_code']) ?></div>
          </td>
          <td><span class="tag <?= $in ? 'in' : 'out' ?>"><i class="bi <?= $in ? 'bi-arrow-down-left' : 'bi-arrow-up-right' ?> me-1"></i><?= $in ? 'Masuk' : 'Keluar' ?></span></td>
          <td class="text-end fw-bold" style="color:<?= $in ? 'var(--g600)' : 'var(--red)' ?>">
            <?= $in ? '+' : '−' ?><?= e(fmt_qty($r['quantity'])) ?> <span class="muted fw-normal"><?= e($r['unit']) ?></span>
          </td>
          <td><?= e($r['division_name'] ?: '—') ?></td>
          <td><?= e($r['user_name']) ?></td>
          <td class="muted"><?= e($r['note'] ?: '—') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty"><i class="bi bi-file-earmark-bar-graph"></i>
      <?php if ($filtered && $totalAll > 0): ?>
        Tidak ada transaksi yang cocok dengan filter di atas.<br>
        <span class="muted">Ada <b><?= $totalAll ?> transaksi</b> tercatat di luar filter tersebut.</span>
        <div style="margin-top:.6rem"><a href="laporan.php" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px"><i class="bi bi-arrow-counterclockwise me-1"></i>Reset filter</a></div>
      <?php elseif ($totalAll > 0): ?>
        Belum ada transaksi yang cocok.
      <?php else: ?>
        Belum ada mutasi stok yang tercatat sama sekali.
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<?php layout_end(); ?>
<script>
// Segarkan laporan otomatis agar transaksi baru langsung terlihat,
// tanpa mengganggu saat pengguna sedang mengisi filter atau memilih teks.
(function () {
  const skip = 'input, select, textarea';
  setInterval(function () {
    if (document.hidden) return;
    const el = document.activeElement;
    if (el && el.matches(skip)) return;
    if (String(window.getSelection()).length) return;
    location.reload();
  }, 30000);
})();
</script>
