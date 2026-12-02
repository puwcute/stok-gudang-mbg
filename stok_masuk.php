<?php
require 'config.php';
require_admin();
require 'layout.php';

// ID user yang sedang login (dibutuhkan kolom user_id NOT NULL)
function current_user_id($pdo){
  if (!empty($_SESSION['user']['id'])) return (int)$_SESSION['user']['id'];
  if (!empty($_SESSION['user']['username'])) {
    $st = $pdo->prepare('SELECT id FROM users WHERE username=?');
    $st->execute([$_SESSION['user']['username']]);
    $id = $st->fetchColumn();
    if ($id) return (int)$id;
  }
  return null;
}

/* ---------- Simpan ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $item_id = (int)($_POST['item_id'] ?? 0);
  $qty     = (float)($_POST['quantity'] ?? 0);
  $note    = trim($_POST['note'] ?? '');
  $uid     = current_user_id($pdo);

  $st = $pdo->prepare('SELECT * FROM items WHERE id=?');
  $st->execute([$item_id]);
  $item = $st->fetch();

  if (!$uid) {
    layout_flash('error', 'Sesi login tidak valid. Silakan keluar lalu login kembali.');
  } elseif (!$item) {
    layout_flash('error', 'Barang tidak ditemukan.');
  } elseif ($qty <= 0) {
    layout_flash('error', 'Jumlah harus lebih dari 0.');
  } else {
    try {
      $pdo->beginTransaction();
      $pdo->prepare('UPDATE items SET stock = stock + ? WHERE id = ?')->execute([$qty, $item_id]);
      $pdo->prepare("INSERT INTO stock_movements (item_id, user_id, division_id, type, quantity, note, movement_time)
                     VALUES (?, ?, NULL, 'masuk', ?, ?, NOW())")
          ->execute([$item_id, $uid, $qty, $note !== '' ? $note : null]);
      $pdo->commit();
      layout_flash('success', 'Berhasil mencatat '.fmt_qty($qty).' '.$item['unit'].' '.$item['name'].' masuk.');
    } catch (Exception $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      layout_flash('error', 'Gagal menyimpan: '.$ex->getMessage());
    }
  }
  header('Location: stok_masuk.php'); exit;
}

function fmt_qty($v){ return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','); }

/* ---------- Data ---------- */
$items = $pdo->query("
  SELECT i.*, c.name AS category
  FROM items i LEFT JOIN categories c ON c.id = i.category_id
  ORDER BY i.name
")->fetchAll();

$low = array_values(array_filter($items, fn($i) => (float)$i['stock'] <= (float)$i['min_stock']));
$preselect = (int)($_GET['item'] ?? 0);

$recent = $pdo->query("
  SELECT m.*, i.name AS item_name, i.unit, u.name AS user_name
  FROM stock_movements m
  JOIN items i ON i.id = m.item_id
  JOIN users u ON u.id = m.user_id
  WHERE m.type = 'masuk'
  ORDER BY m.movement_time DESC, m.id DESC
  LIMIT 10
")->fetchAll();

$BLN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$tgl = function($ts) use ($BLN){ $t = strtotime($ts); return date('d', $t).' '.$BLN[(int)date('n', $t)-1].' '.date('Y, H:i', $t); };

layout_start('Barang Masuk', 'masuk', 'Catat stok yang datang ke gudang');
?>
<style>
  .info-box{background:#f5f8f6;border-radius:16px;padding:14px 16px;display:none;margin-bottom:1rem;}
  .info-box.show{display:block;}
  .info-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;text-align:center;}
  .info-grid .v{font-weight:800;font-size:1.15rem;letter-spacing:-.01em;}
  .info-grid .l{font-size:.7rem;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:.04em;}
  .preview{margin-top:12px;padding-top:12px;border-top:1px dashed #d8dfdb;font-size:.85rem;display:flex;justify-content:space-between;align-items:center;}
  .chip{display:inline-flex;align-items:center;gap:.4rem;background:var(--amber-soft);color:var(--amber);border-radius:99px;padding:.35rem .8rem;font-size:.78rem;font-weight:700;text-decoration:none;margin:0 .35rem .45rem 0;}
  .chip:hover{background:#ffe8b8;color:#b45309;}
  .chip.crit{background:var(--red-soft);color:var(--red);}
  .input-unit{position:relative;}
  .input-unit .unit{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--muted);font-weight:600;font-size:.85rem;pointer-events:none;}
</style>

<div class="row g-3">
  <!-- Form -->
  <div class="col-xl-5">
    <div class="cardx">
      <div class="head"><div><h2>Catat Barang Masuk</h2><small>Stok akan otomatis bertambah</small></div>
        <div style="width:44px;height:44px;border-radius:13px;background:var(--g100);color:var(--g800);display:grid;place-items:center;font-size:1.3rem"><i class="bi bi-box-arrow-in-down"></i></div></div>

      <?php if ($low): ?>
        <div class="mb-3">
          <span class="flabel">Perlu restock — klik untuk memilih cepat</span>
          <?php foreach ($low as $l): $crit = (float)$l['stock'] <= 0 || (float)$l['stock'] <= (float)$l['min_stock'] * 0.5; ?>
            <a href="stok_masuk.php?item=<?= (int)$l['id'] ?>" class="chip <?= $crit ? 'crit' : '' ?>"><i class="bi bi-exclamation-circle"></i><?= e($l['name']) ?></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div class="mb-3">
          <label class="flabel" for="item">Barang</label>
          <select class="finput" name="item_id" id="item" required>
            <option value="">Pilih barang…</option>
            <?php foreach ($items as $i): ?>
              <option value="<?= (int)$i['id'] ?>"
                data-stock="<?= e($i['stock']) ?>" data-min="<?= e($i['min_stock']) ?>" data-unit="<?= e($i['unit']) ?>"
                <?= $preselect === (int)$i['id'] ? 'selected' : '' ?>>
                <?= e($i['code']) ?> · <?= e($i['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="info-box" id="info">
          <div class="info-grid">
            <div><div class="v" id="iStock">0</div><div class="l">Stok saat ini</div></div>
            <div><div class="v" id="iMin">0</div><div class="l">Minimum</div></div>
            <div><div class="v" id="iStatus">-</div><div class="l">Status</div></div>
          </div>
          <div class="preview"><span class="muted">Stok setelah ditambah</span><b id="iAfter" style="font-size:1rem">—</b></div>
        </div>

        <div class="mb-3">
          <label class="flabel" for="qty">Jumlah masuk</label>
          <div class="input-unit">
            <input type="number" step="0.01" min="0.01" class="finput" name="quantity" id="qty" placeholder="0" required>
            <span class="unit" id="unit"></span>
          </div>
        </div>

        <div class="mb-4">
          <label class="flabel" for="note">Supplier / keterangan <span class="muted fw-normal">(opsional)</span></label>
          <input class="finput" name="note" id="note" maxlength="255" placeholder="Contoh: Pasar Induk, nota #123">
        </div>

        <button class="btn-main"><i class="bi bi-check2-circle me-1"></i> Simpan Barang Masuk</button>
      </form>
    </div>
  </div>

  <!-- Riwayat -->
  <div class="col-xl-7">
    <div class="cardx">
      <div class="head"><div><h2>Barang Masuk Terakhir</h2><small>10 pencatatan terbaru</small></div>
        <a href="laporan.php" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px">Lihat laporan</a></div>
      <?php if ($recent): ?>
      <div class="table-responsive">
        <table class="table table-clean">
          <thead><tr><th>Waktu</th><th>Barang</th><th class="text-end">Jumlah</th><th>Keterangan</th><th>Oleh</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td class="muted text-nowrap"><?= e($tgl($r['movement_time'])) ?></td>
              <td class="fw-semibold"><?= e($r['item_name']) ?></td>
              <td class="text-end fw-bold" style="color:var(--g600)">+<?= e(fmt_qty($r['quantity'])) ?> <span class="muted fw-normal"><?= e($r['unit']) ?></span></td>
              <td class="muted"><?= e($r['note'] ?: '—') ?></td>
              <td><?= e($r['user_name']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <div class="empty"><i class="bi bi-inbox"></i>Belum ada barang masuk yang tercatat.</div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
const sel = document.getElementById('item'), qty = document.getElementById('qty');
const info = document.getElementById('info');
const nf = n => (+n).toLocaleString('id-ID', {maximumFractionDigits: 2});
function update(){
  const o = sel.options[sel.selectedIndex];
  if (!o || !o.value) { info.classList.remove('show'); document.getElementById('unit').textContent = ''; return; }
  const stock = parseFloat(o.dataset.stock), min = parseFloat(o.dataset.min), unit = o.dataset.unit;
  const add = parseFloat(qty.value) || 0;
  info.classList.add('show');
  document.getElementById('unit').textContent = unit;
  document.getElementById('iStock').textContent = nf(stock) + ' ' + unit;
  document.getElementById('iMin').textContent = nf(min);
  const ratio = min > 0 ? stock / min : 2;
  const s = document.getElementById('iStatus');
  if (stock <= 0 || ratio <= .5) { s.textContent = 'Kritis';  s.style.color = 'var(--red)'; }
  else if (ratio <= 1)           { s.textContent = 'Menipis'; s.style.color = 'var(--amber)'; }
  else                           { s.textContent = 'Aman';    s.style.color = 'var(--g600)'; }
  document.getElementById('iAfter').textContent = add > 0 ? nf(stock + add) + ' ' + unit : '—';
}
sel.addEventListener('change', update);
qty.addEventListener('input', update);
update();
</script>
<?php layout_end(); ?>