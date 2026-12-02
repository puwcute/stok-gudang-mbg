<?php
require 'config.php';
require_admin();
require 'layout.php';

function fmt_qty($v){ return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','); }

/* ---------- Aksi ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'tambah') {
    $code      = trim($_POST['code'] ?? '');
    $name      = trim($_POST['name'] ?? '');
    $unit      = trim($_POST['unit'] ?? '');
    if ($unit === '__lain') { $unit = trim($_POST['unit_lain'] ?? ''); }
    $cat_id    = (int)($_POST['category_id'] ?? 0);
    $stock     = $_POST['stock'] ?? '';
    $min_stock = $_POST['min_stock'] ?? '';

    $st = $pdo->prepare('SELECT id FROM items WHERE code = ?');
    $st->execute([$code]);
    $dupe = $st->fetchColumn();

    if ($code === '' || $name === '' || $unit === '') {
      layout_flash('error', 'Kode, nama, dan satuan barang wajib diisi.');
    } elseif (mb_strlen($code) > 30 || mb_strlen($name) > 150 || mb_strlen($unit) > 30) {
      layout_flash('error', 'Panjang kode/nama/satuan melebihi batas.');
    } elseif (!is_numeric($stock) || !is_numeric($min_stock) || (float)$stock < 0 || (float)$min_stock < 0) {
      layout_flash('error', 'Stok awal dan stok minimum harus berupa angka 0 atau lebih.');
    } elseif ($dupe) {
      layout_flash('error', 'Kode "'.$code.'" sudah dipakai barang lain.');
    } else {
      try {
        $cat = $cat_id > 0 ? $cat_id : null;
        $pdo->prepare('INSERT INTO items (code, name, category_id, unit, stock, min_stock) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$code, $name, $cat, $unit, (float)$stock, (float)$min_stock]);
        layout_flash('success', 'Barang "'.$name.'" berhasil ditambahkan.');
      } catch (Exception $ex) {
        layout_flash('error', 'Gagal menyimpan barang: '.$ex->getMessage());
      }
    }
  }

  if ($action === 'hapus') {
    $id = (int)($_POST['id'] ?? 0);
    $st = $pdo->prepare('SELECT name FROM items WHERE id = ?');
    $st->execute([$id]);
    $name = $st->fetchColumn();

    if (!$name) {
      layout_flash('error', 'Barang tidak ditemukan.');
    } else {
      try {
        $pdo->prepare('DELETE FROM items WHERE id = ?')->execute([$id]);
        layout_flash('success', 'Barang "'.$name.'" beserta riwayat transaksinya dihapus.');
      } catch (Exception $ex) {
        layout_flash('error', 'Barang tidak bisa dihapus karena masih dipakai data lain.');
      }
    }
  }

  header('Location: barang.php'); exit;
}

/* ---------- Data ---------- */
$items = $pdo->query("
  SELECT i.*, c.name AS category_name,
         (SELECT COUNT(*) FROM stock_movements m WHERE m.item_id = i.id) AS trx
  FROM items i
  LEFT JOIN categories c ON c.id = i.category_id
  ORDER BY i.name
")->fetchAll();
$cats = $pdo->query('SELECT * FROM categories ORDER BY name')->fetchAll();

/* Pilihan satuan dikelompokkan agar mudah dicari */
$unitGroups = [
  'Berat & volume' => ['kg','gram','liter','ml'],
  'Kemasan'        => ['botol','pack','dus','karton','karung','kaleng','sachet','rim'],
  'Hitungan'       => ['pcs','buah','ikat','lusin'],
];
$unitUsed = $pdo->query('SELECT DISTINCT unit FROM items WHERE unit <> \'\'')->fetchAll(PDO::FETCH_COLUMN);
$unitKnown = array_merge(...array_values($unitGroups));
$unitExtra = array_values(array_diff(array_unique($unitUsed), $unitKnown));
natcasesort($unitExtra);

// Keterangan singkat + kelas warna agar tiap kategori mudah dibedakan.
function cat_desc($name){
  $n = mb_strtolower((string)$name);
  if (strpos($n, 'baku') !== false)        return 'bahan utama masakan';
  if (strpos($n, 'operasional') !== false) return 'perlengkapan harian';
  return 'lainnya';
}
function cat_class($name){
  $n = mb_strtolower((string)$name);
  if (strpos($n, 'baku') !== false)        return 'cat-baku';
  if (strpos($n, 'operasional') !== false) return 'cat-ops';
  return 'cat-other';
}

$lowCount = 0;
foreach ($items as $i) if ((float)$i['stock'] <= (float)$i['min_stock']) $lowCount++;

layout_start('Kelola Barang', 'barang', 'Tambah dan hapus data barang gudang');
?>
<style>
  .stat-row{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:16px;}
  .stat-mini{background:#fff;border-radius:18px;padding:14px 16px;}
  .stat-mini .k{font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);font-weight:700;}
  .stat-mini .v{font-size:1.4rem;font-weight:800;letter-spacing:-.02em;line-height:1.2;}
  .stat-mini.warn .v{color:var(--amber);}
  .stat-mini.crit .v{color:var(--red);}
  .grid-form{display:grid;grid-template-columns:1fr 1.45fr 1.2fr 1fr 1fr 1fr auto;gap:12px;align-items:end;}
  .grid-form .cell .flabel{margin-bottom:.35rem;}
  .grid-form .btn-main{width:auto;padding:.78rem 1.15rem;white-space:nowrap;}
  .unit-custom{display:flex;gap:6px;align-items:center;}
  .unit-custom .finput{flex:1;min-width:0;}
  .unit-back{flex:0 0 38px;width:38px;height:44px;border:1.5px solid #e3e8e5;border-radius:13px;background:#fafcfb;color:#4a5850;display:grid;place-items:center;font-size:.95rem;}
  .unit-back:hover{background:var(--g100);border-color:#cfe6d9;color:var(--g900);}
  .table-clean td .unit{color:var(--muted);font-weight:500;}
  .btn-del{background:#fff;border:1.5px solid #f0d3da;color:var(--red);border-radius:10px;padding:.35rem .7rem;font-size:.78rem;font-weight:700;transition:.15s;}
  .btn-del:hover{background:var(--red);border-color:var(--red);color:#fff;}
  .status{font-weight:700;font-size:.72rem;padding:.3rem .7rem;border-radius:99px;display:inline-block;white-space:nowrap;}
  .status.ok{background:var(--g100);color:var(--g800);}
  .status.warn{background:var(--amber-soft);color:var(--amber);}
  .status.crit{background:var(--red-soft);color:var(--red);}
  .cell-nowrap{white-space:nowrap;}
  .hint{display:block;font-size:.72rem;color:var(--muted);line-height:1.4;margin-top:.35rem;}
  .cat{font-weight:700;font-size:.72rem;padding:.25rem .65rem;border-radius:99px;display:inline-block;white-space:nowrap;}
  .cat-baku{background:#e7f6ec;color:#0f6b3b;}
  .cat-ops{background:#eef2ff;color:#3b4ba8;}
  .cat-other{background:#f1f5f2;color:#66756c;}
  @media (max-width:1399.98px){ .grid-form{grid-template-columns:repeat(3,1fr);} }
  @media (max-width:767.98px){ .grid-form{grid-template-columns:1fr 1fr;} .stat-row{grid-template-columns:1fr;} }
</style>

<div class="stat-row">
  <div class="stat-mini"><div class="k">Jenis barang</div><div class="v"><?= count($items) ?></div></div>
  <div class="stat-mini <?= $lowCount ? 'warn' : '' ?>"><div class="k">Stok menipis</div><div class="v"><?= $lowCount ?></div></div>
  <div class="stat-mini"><div class="k">Kategori</div><div class="v"><?= count($cats) ?></div></div>
</div>

<div class="cardx mb-3">
  <div class="head"><div><h2>Tambah Barang</h2><small>Stok awal akan tercatat sebagai stok tersedia</small></div>
    <div style="width:44px;height:44px;border-radius:13px;background:var(--g100);color:var(--g800);display:grid;place-items:center;font-size:1.3rem"><i class="bi bi-plus-lg"></i></div></div>

  <form method="post" autocomplete="off" class="grid-form">
    <input type="hidden" name="action" value="tambah">
    <div class="cell">
      <label class="flabel" for="code">Kode</label>
      <input class="finput" id="code" name="code" maxlength="30" placeholder="BB001" required>
    </div>
    <div class="cell">
      <label class="flabel" for="name">Nama barang</label>
      <input class="finput" id="name" name="name" maxlength="150" placeholder="Beras premium" required>
    </div>
    <div class="cell">
      <label class="flabel" for="cat">Kategori</label>
      <select class="finput" id="cat" name="category_id">
        <option value="">Tanpa kategori</option>
        <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?> — <?= e(cat_desc($c['name'])) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="cell">
      <label class="flabel" for="unit">Satuan</label>
      <select class="finput" id="unit" name="unit" required>
        <option value="">— Pilih —</option>
        <?php foreach ($unitGroups as $gl => $glist): ?>
          <optgroup label="<?= e($gl) ?>">
            <?php foreach ($glist as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
        <?php if ($unitExtra): ?>
          <optgroup label="Satuan tersimpan">
            <?php foreach ($unitExtra as $u): ?><option value="<?= e($u) ?>"><?= e($u) ?></option><?php endforeach; ?>
          </optgroup>
        <?php endif; ?>
        <option value="__lain">Lainnya — ketik sendiri…</option>
      </select>
      <div class="unit-custom d-none" id="unitCustom">
        <input class="finput" id="unit_lain" name="unit_lain" maxlength="30" placeholder="Satuan">
        <button type="button" class="unit-back" id="unitBack" title="Kembali ke daftar satuan" aria-label="Kembali ke daftar satuan"><i class="bi bi-arrow-counterclockwise"></i></button>
      </div>
    </div>
    <div class="cell">
      <label class="flabel" for="stock">Stok awal</label>
      <input type="number" step="0.01" min="0" class="finput" id="stock" name="stock" placeholder="0" required>
    </div>
    <div class="cell">
      <label class="flabel" for="min_stock">Minimum</label>
      <input type="number" step="0.01" min="0" class="finput" id="min_stock" name="min_stock" placeholder="5" required>
    </div>
    <button class="btn-main"><i class="bi bi-plus-circle me-1"></i> Tambah</button>
  </form>
  <small class="hint">Bahan Baku: bahan utama masakan (beras, minyak goreng). Bahan Operasional: perlengkapan harian (sabun, kantong plastik).</small>
</div>

<div class="cardx">
  <div class="head">
    <div><h2>Daftar Barang</h2><small><?= count($items) ?> barang terdaftar</small></div>
    <a href="stok_masuk.php" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px">Catat barang masuk</a>
  </div>

  <?php if ($items): ?>
  <div class="table-responsive">
    <table class="table table-clean">
      <thead><tr>
        <th>Kode</th><th>Nama</th><th>Kategori</th>
        <th class="text-end">Stok</th><th class="text-end">Minimum</th>
        <th>Status</th><th>Transaksi</th><th class="text-end">Aksi</th>
      </tr></thead>
      <tbody>
      <?php foreach ($items as $i):
        $stock = (float)$i['stock']; $min = (float)$i['min_stock'];
        $ratio = $min > 0 ? $stock / $min : 2;
        if ($stock <= 0 || $ratio <= .5) { $cls = 'crit'; $txt = 'Kritis'; }
        elseif ($ratio <= 1)             { $cls = 'warn'; $txt = 'Menipis'; }
        else                             { $cls = 'ok';   $txt = 'Aman'; }
        $label = $i['trx'] > 0
          ? 'Hapus “'.$i['name'].'”? Riwayat '.$i['trx'].' transaksi barang ini juga ikut terhapus.'
          : 'Hapus barang “'.$i['name'].'”?';
      ?>
        <tr>
          <td class="cell-nowrap"><span class="tag" style="background:#f1f5f2;color:#2b3a32"><?= e($i['code']) ?></span></td>
          <td class="fw-semibold"><?= e($i['name']) ?></td>
          <td><?php if ($i['category_name']): ?><span class="cat <?= cat_class($i['category_name']) ?>"><?= e($i['category_name']) ?></span><?php else: ?><span class="muted">—</span><?php endif; ?></td>
          <td class="text-end fw-bold"><?= e(fmt_qty($i['stock'])) ?> <span class="unit fw-normal"><?= e($i['unit']) ?></span></td>
          <td class="text-end muted"><?= e(fmt_qty($i['min_stock'])) ?></td>
          <td><span class="status <?= $cls ?>"><?= $txt ?></span></td>
          <td class="muted"><?= (int)$i['trx'] ?>×</td>
          <td class="text-end">
            <form method="post" onsubmit="return confirm('<?= e($label) ?>')" style="display:inline">
              <input type="hidden" name="action" value="hapus">
              <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
              <button class="btn-del"><i class="bi bi-trash3"></i> Hapus</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <div class="empty"><i class="bi bi-box"></i>Belum ada barang. Tambahkan barang pertama di form atas.</div>
  <?php endif; ?>
</div>

<script>
(function(){
  const sel = document.getElementById('unit');
  const box = document.getElementById('unitCustom');
  const inp = document.getElementById('unit_lain');
  const back = document.getElementById('unitBack');
  if (!sel || !box || !inp || !back) return;

  sel.addEventListener('change', function(){
    if (sel.value === '__lain') {
      sel.classList.add('d-none');
      box.classList.remove('d-none');
      inp.required = true;
      inp.focus();
    }
  });

  back.addEventListener('click', function(){
    inp.value = '';
    inp.required = false;
    box.classList.add('d-none');
    sel.classList.remove('d-none');
    sel.value = '';
    sel.focus();
  });
})();
</script>
<?php layout_end(); ?>
