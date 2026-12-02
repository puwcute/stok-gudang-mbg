<?php
require 'config.php';
require_login();
require 'layout.php';

/* ---------- Simpan ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $item_id     = (int)($_POST['item_id'] ?? 0);
  $division_id = (int)($_POST['division_id'] ?? 0);
  $qty         = (float)($_POST['quantity'] ?? 0);
  $note        = trim($_POST['note'] ?? '');
  $uid         = (int)($_SESSION['user']['id'] ?? 0);

  $st = $pdo->prepare('SELECT * FROM items WHERE id=?');
  $st->execute([$item_id]);
  $item = $st->fetch();

  $st = $pdo->prepare('SELECT name FROM divisions WHERE id=?');
  $st->execute([$division_id]);
  $division = $st->fetchColumn();

  if (!$uid) {
    layout_flash('error', 'Sesi login tidak valid. Silakan keluar lalu login kembali.');
  } elseif (!$item) {
    layout_flash('error', 'Barang tidak ditemukan.');
  } elseif (!$division) {
    layout_flash('error', 'Divisi pengambil wajib dipilih.');
  } elseif ($qty <= 0) {
    layout_flash('error', 'Jumlah harus lebih dari 0.');
  } elseif ($qty > (float)$item['stock']) {
    layout_flash('error', 'Stok tidak cukup. Sisa stok '.fmt_qty($item['stock']).' '.$item['unit'].'.');
  } else {
    try {
      $pdo->beginTransaction();
      $pdo->prepare('UPDATE items SET stock = stock - ? WHERE id = ?')->execute([$qty, $item_id]);
      $pdo->prepare("INSERT INTO stock_movements (item_id, user_id, division_id, type, quantity, note, movement_time)
                     VALUES (?, ?, ?, 'keluar', ?, ?, NOW())")
          ->execute([$item_id, $uid, $division_id, $qty, $note !== '' ? $note : null]);
      $pdo->commit();
      layout_flash('success', 'Berhasil mencatat '.fmt_qty($qty).' '.$item['unit'].' '.$item['name'].' keluar ke divisi '.$division.'.');
    } catch (Exception $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      layout_flash('error', 'Gagal menyimpan: '.$ex->getMessage());
    }
  }
  header('Location: ambil.php'); exit;
}

function fmt_qty($v){ return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ','); }

/* ---------- Data ---------- */
$items = $pdo->query("
  SELECT i.*, c.name AS category
  FROM items i LEFT JOIN categories c ON c.id = i.category_id
  ORDER BY i.name
")->fetchAll();

$divisions = $pdo->query('SELECT * FROM divisions ORDER BY name')->fetchAll();
$preselect = (int)($_GET['item'] ?? 0);

$recent = $pdo->query("
  SELECT m.*, i.name AS item_name, i.unit, u.name AS user_name, d.name AS division_name
  FROM stock_movements m
  JOIN items i ON i.id = m.item_id
  JOIN users u ON u.id = m.user_id
  LEFT JOIN divisions d ON d.id = m.division_id
  WHERE m.type = 'keluar'
  ORDER BY m.movement_time DESC, m.id DESC
  LIMIT 10
")->fetchAll();

$BLN = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
$tgl = function($ts) use ($BLN){ $t = strtotime($ts); return date('d', $t).' '.$BLN[(int)date('n', $t)-1].' '.date('Y, H:i', $t); };

layout_start('Barang Keluar', 'keluar', 'Catat barang yang diambil divisi');
?>
<style>
  .info-box{background:#f5f8f6;border-radius:16px;padding:14px 16px;display:none;margin-bottom:1rem;}
  .info-box.show{display:block;}
  .info-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;text-align:center;}
  .info-grid .v{font-weight:800;font-size:1.15rem;letter-spacing:-.01em;}
  .info-grid .l{font-size:.7rem;color:var(--muted);font-weight:600;text-transform:uppercase;letter-spacing:.04em;}
  .preview{margin-top:12px;padding-top:12px;border-top:1px dashed #d8dfdb;font-size:.85rem;display:flex;justify-content:space-between;align-items:center;}
  .input-unit{position:relative;}
  .input-unit .unit{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--muted);font-weight:600;font-size:.85rem;pointer-events:none;}
  .qty-hint{font-size:.78rem;color:var(--muted);margin-top:.35rem;display:block;}
  .qty-hint.over{color:var(--red);font-weight:600;}
  .finput.is-over{border-color:var(--red);box-shadow:0 0 0 4px rgba(225,29,72,.12);}
</style>

<div class="row g-3">
  <!-- Form -->
  <div class="col-xl-5">
    <div class="cardx">
      <div class="head"><div><h2>Catat Barang Keluar</h2><small>Stok akan otomatis berkurang</small></div>
        <div style="width:44px;height:44px;border-radius:13px;background:var(--red-soft);color:var(--red);display:grid;place-items:center;font-size:1.3rem"><i class="bi bi-box-arrow-up"></i></div></div>

      <form method="post" autocomplete="off" id="outForm">
        <div class="mb-3">
          <label class="flabel" for="item">Barang yang diambil</label>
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
            <div><div class="v" id="iStock">0</div><div class="l">Stok tersedia</div></div>
            <div><div class="v" id="iMin">0</div><div class="l">Minimum</div></div>
            <div><div class="v" id="iStatus">-</div><div class="l">Status</div></div>
          </div>
          <div class="preview"><span class="muted">Sisa setelah diambil</span><b id="iAfter" style="font-size:1rem">—</b></div>
        </div>

        <div class="mb-3">
          <label class="flabel" for="qty">Jumlah keluar</label>
          <div class="input-unit">
            <input type="number" step="0.01" min="0.01" class="finput" name="quantity" id="qty" placeholder="0" required>
            <span class="unit" id="unit"></span>
          </div>
          <small class="qty-hint" id="qtyHint"></small>
        </div>

        <div class="mb-3">
          <label class="flabel" for="division">Divisi pengambil</label>
          <select class="finput" name="division_id" id="division" required>
            <option value="">Pilih divisi…</option>
            <?php foreach ($divisions as $d): ?>
              <option value="<?= (int)$d['id'] ?>" <?= $preselect && ($_GET['div'] ?? '') == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-4">
          <label class="flabel" for="note">Keperluan / catatan <span class="muted fw-normal">(opsional)</span></label>
          <input class="finput" name="note" id="note" maxlength="255" placeholder="Contoh: kebutuhan dapur hari ini">
        </div>

        <button class="btn-main red" id="submitBtn"><i class="bi bi-check2-circle me-1"></i> Simpan Barang Keluar</button>
      </form>
    </div>
  </div>

  <!-- Riwayat -->
  <div class="col-xl-7">
    <div class="cardx">
      <div class="head"><div><h2>Barang Keluar Terakhir</h2><small>10 pencatatan terbaru</small></div>
        <a href="laporan.php" class="btn btn-sm btn-light fw-semibold" style="border-radius:10px">Lihat laporan</a></div>
      <?php if ($recent): ?>
      <div class="table-responsive">
        <table class="table table-clean">
          <thead><tr><th>Waktu</th><th>Barang</th><th class="text-end">Jumlah</th><th>Divisi</th><th>Keterangan</th><th>Oleh</th></tr></thead>
          <tbody>
          <?php foreach ($recent as $r): ?>
            <tr>
              <td class="muted text-nowrap"><?= e($tgl($r['movement_time'])) ?></td>
              <td class="fw-semibold"><?= e($r['item_name']) ?></td>
              <td class="text-end fw-bold" style="color:var(--red)">−<?= e(fmt_qty($r['quantity'])) ?> <span class="muted fw-normal"><?= e($r['unit']) ?></span></td>
              <td><?= e($r['division_name'] ?: '—') ?></td>
              <td class="muted"><?= e($r['note'] ?: '—') ?></td>
              <td><?= e($r['user_name']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <div class="empty"><i class="bi bi-inbox"></i>Belum ada barang keluar yang tercatat.</div>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
const sel = document.getElementById('item'), qty = document.getElementById('qty');
const info = document.getElementById('info');
const hint = document.getElementById('qtyHint');
const nf = n => (+n).toLocaleString('id-ID', {maximumFractionDigits: 2});

function update(){
  const o = sel.options[sel.selectedIndex];
  const add = parseFloat(qty.value) || 0;

  if (!o || !o.value) {
    info.classList.remove('show');
    document.getElementById('unit').textContent = '';
    hint.textContent = '';
    qty.classList.remove('is-over');
    return;
  }

  const stock = parseFloat(o.dataset.stock), min = parseFloat(o.dataset.min), unit = o.dataset.unit;
  info.classList.add('show');
  document.getElementById('unit').textContent = unit;
  document.getElementById('iStock').textContent = nf(stock) + ' ' + unit;
  document.getElementById('iMin').textContent = nf(min);

  const ratio = min > 0 ? stock / min : 2;
  const s = document.getElementById('iStatus');
  if (stock <= 0 || ratio <= .5) { s.textContent = 'Kritis';  s.style.color = 'var(--red)'; }
  else if (ratio <= 1)           { s.textContent = 'Menipis'; s.style.color = 'var(--amber)'; }
  else                           { s.textContent = 'Aman';    s.style.color = 'var(--g600)'; }

  const over = add > stock;
  qty.max = stock;
  qty.classList.toggle('is-over', over);
  hint.classList.toggle('over', over);
  hint.textContent = over
    ? 'Jumlah melebihi stok. Maksimal ' + nf(stock) + ' ' + unit + '.'
    : 'Maksimal ' + nf(stock) + ' ' + unit;

  document.getElementById('iAfter').textContent = add > 0
    ? (over ? 'Stok tidak cukup' : nf(stock - add) + ' ' + unit)
    : '—';
}

sel.addEventListener('change', update);
qty.addEventListener('input', update);
update();
</script>
<?php layout_end(); ?>
