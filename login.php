<?php
require 'config.php';

if (!empty($_SESSION['user'])) { header('Location: index.php'); exit; }

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim($_POST['username'] ?? '');
  $stmt = $pdo->prepare('SELECT * FROM users WHERE username=?');
  $stmt->execute([$username]);
  $u = $stmt->fetch();
  if ($u && password_verify($_POST['password'] ?? '', $u['password'])) {
    unset($u['password']);          // jangan simpan hash di session
    session_regenerate_id(true);
    $_SESSION['user'] = $u;
    header('Location: index.php'); exit;
  }
  $error = 'Username atau password salah.';
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#06411f">
<title>Masuk · Stok Gudang MBG</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
  :root{
    --bg:#e7e4e4; --card:#fff; --ink:#0f1f17; --ink-2:#3b4a42; --muted:#7b8680; --line:#eceeed;
    --g900:#06411f; --g800:#0a5a2c; --g600:#0a8f45; --g500:#0fb860; --g100:#dff5e8;
    --red:#e11d48; --red-soft:#ffe6ec; --radius:22px;
    --ease:cubic-bezier(.22,.8,.24,1);
  }
  *{box-sizing:border-box}
  html{-webkit-text-size-adjust:100%}
  body{
    margin:0; min-height:100vh; display:grid; place-items:center; padding:24px;
    font-family:'Plus Jakarta Sans',system-ui,-apple-system,'Segoe UI',sans-serif;
    color:var(--ink); background:var(--bg);
    -webkit-font-smoothing:antialiased; text-rendering:optimizeLegibility;
  }
  .card{
    width:100%; max-width:960px; display:grid; grid-template-columns:0.9fr 1fr;
    background:var(--card); border-radius:var(--radius); overflow:hidden;
    box-shadow:0 1px 2px rgba(15,31,23,.04), 0 24px 60px -24px rgba(6,65,31,.22);
  }

  /* ---------- Panel merek ---------- */
  .brand{
    position:relative; overflow:hidden; display:flex; flex-direction:column; gap:2rem; justify-content:space-between;
    padding:40px 36px; color:#fff; isolation:isolate;
    background:var(--g900);
  }
  /* Foto dapur sebagai latar + overlay hijau agar teks tetap terbaca */
  .brand-bg{
    position:absolute; inset:0; z-index:-2;
    background:url('assets/login-hero.jpg') center 55%/cover no-repeat;
    animation:kenburns 28s ease-in-out infinite alternate;
  }
  .brand::before{
    content:""; position:absolute; inset:0; z-index:-1; pointer-events:none;
    background:
      radial-gradient(80% 60% at 20% 85%,rgba(3,32,18,.92) 0,transparent 70%),
      linear-gradient(180deg,rgba(4,40,26,.94) 0%,rgba(6,65,31,.72) 45%,rgba(3,32,18,.95) 100%);
  }
  .brand > *:not(.brand-bg){position:relative; animation:rise .7s var(--ease) both;}
  .brand-head{display:flex; align-items:center; gap:.8rem; animation-delay:.05s;}
  .brand-body{animation-delay:.15s;}
  .brand-foot{animation-delay:.25s;}
  .brand-mark{
    width:44px; height:44px; flex:none; border-radius:12px; display:grid; place-items:center;
    background:rgba(255,255,255,.1); border:1px solid rgba(255,255,255,.16); font-size:1.2rem;
  }
  .brand-head b{display:block; font-size:1.02rem; font-weight:800; letter-spacing:-.01em; line-height:1.2;}
  .brand-head small{display:block; margin-top:2px; font-size:.76rem; font-weight:500; color:#a9cdb8;}
  .brand-body h2{margin:0 0 .7rem; font-size:1.85rem; font-weight:800; letter-spacing:-.03em; line-height:1.15;}
  .brand-body p{margin:0; font-size:.92rem; line-height:1.6; color:#c4ded0; max-width:32ch;}
  .brand-list{display:flex; flex-direction:column; gap:.85rem; margin:1.6rem 0 0; padding:0; list-style:none;}
  .brand-list li{display:flex; align-items:flex-start; gap:.7rem; font-size:.85rem; color:#dcefe4; line-height:1.45;}
  .brand-list i{color:#8fe3b0; font-size:.95rem; margin-top:1px;}
  .brand-foot{font-size:.74rem; line-height:1.5; color:#8fb3a0;}

  /* ---------- Panel form ---------- */
  .form-side{padding:48px 44px; display:flex; flex-direction:column; justify-content:center;}
  .form-side > *{animation:rise .55s var(--ease) both;}
  .form-side > *:nth-child(1){animation-delay:.12s}
  .form-side > *:nth-child(2){animation-delay:.17s}
  .form-side > *:nth-child(3){animation-delay:.22s}
  .form-side > *:nth-child(4){animation-delay:.27s}
  .form-side > *:nth-child(5){animation-delay:.32s}
  .form-side > *:nth-child(6){animation-delay:.37s}
  .badge{
    display:inline-flex; align-items:center; gap:.45rem; align-self:flex-start;
    background:var(--g100); color:var(--g800); font-weight:600; font-size:.75rem;
    padding:.35rem .7rem; border-radius:99px; margin-bottom:1.25rem;
  }
  h1{margin:0 0 .45rem; font-size:1.85rem; font-weight:800; letter-spacing:-.03em; line-height:1.15;}
  .sub{margin:0 0 1.8rem; color:var(--muted); font-size:.9rem; line-height:1.55;}
  .alert{
    display:flex; gap:.6rem; align-items:flex-start; margin-bottom:1.2rem;
    background:var(--red-soft); color:var(--red); border:1px solid #f6c9d3;
    border-radius:12px; padding:.75rem .9rem; font-size:.85rem; font-weight:600; line-height:1.4;
  }
  .alert i{margin-top:1px;}
  .flabel{display:block; font-size:.8rem; font-weight:700; color:var(--ink-2); margin-bottom:.4rem;}
  .field{position:relative; margin-bottom:1.1rem;}
  .field .lead{
    position:absolute; left:15px; top:50%; transform:translateY(-50%);
    color:#9aa7a0; font-size:1rem; pointer-events:none; transition:color .18s;
  }
  .field:focus-within .lead{color:var(--g600);}
  .finput{
    width:100%; height:48px; border:1.5px solid #e3e8e5; border-radius:13px;
    padding:0 1rem 0 2.7rem; font:500 .93rem 'Plus Jakarta Sans',sans-serif;
    color:var(--ink); background:#fafcfb;
    transition:border-color .18s, box-shadow .18s, background .18s;
  }
  .finput::placeholder{color:#a8b3ad; font-weight:400;}
  .finput:hover{border-color:#d3dbd6;}
  .finput:focus{outline:0; border-color:var(--g500); background:#fff; box-shadow:0 0 0 4px rgba(15,184,96,.14);}
  .finput.has-eye{padding-right:3rem;}
  .eye{
    position:absolute; right:6px; top:50%; transform:translateY(-50%);
    width:36px; height:36px; border:0; border-radius:9px; background:transparent;
    color:#8b978f; font-size:.95rem; cursor:pointer; display:grid; place-items:center;
    transition:background .18s, color .18s;
  }
  .eye:hover{background:#eef3f0; color:var(--g800);}
  .eye:focus-visible,.btn-main:focus-visible{outline:3px solid rgba(15,184,96,.45); outline-offset:2px;}
  .caps{
    display:none; align-items:center; gap:.4rem; margin:-.5rem 0 1rem;
    font-size:.76rem; font-weight:600; color:#8a5a00;
  }
  .caps.on{display:flex;}
  .btn-main{
    width:100%; height:50px; margin-top:.4rem; border:0; border-radius:13px; cursor:pointer;
    display:flex; align-items:center; justify-content:center; gap:.5rem;
    color:#fff; font:700 .95rem 'Plus Jakarta Sans',sans-serif;
    background:var(--g900); transition:background .18s, box-shadow .18s, transform .18s;
  }
  .btn-main:hover{background:var(--g800); box-shadow:0 10px 22px -10px rgba(6,65,31,.55);}
  .btn-main:active{transform:scale(.995);}
  .btn-main .arrow{transition:transform .2s var(--ease);}
  .btn-main:hover .arrow{transform:translateX(3px);}
  .btn-main[disabled]{cursor:progress; opacity:.85;}
  .btn-main[disabled] .arrow{display:none;}
  .spin{
    width:17px; height:17px; border-radius:50%; border:2.5px solid rgba(255,255,255,.35);
    border-top-color:#fff; animation:rot .7s linear infinite; display:none;
  }
  .btn-main.loading .spin{display:block;}
  .hint{margin:1.1rem 0 0; font-size:.78rem; line-height:1.5; color:var(--muted); text-align:center;}
  .foot{margin-top:1.8rem; padding-top:1.1rem; border-top:1px solid var(--line); font-size:.74rem; color:var(--muted); text-align:center;}
  @keyframes rot{to{transform:rotate(360deg)}}
  @keyframes rise{from{opacity:0; transform:translateY(10px)} to{opacity:1; transform:none}}
  @keyframes kenburns{from{transform:scale(1) translate3d(0,0,0)} to{transform:scale(1.08) translate3d(-1.5%,-1%,0)}}
  @media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important; transition-duration:.01ms!important;}}

  @media (max-width:820px){
    body{padding:14px;}
    .card{grid-template-columns:1fr; border-radius:18px;}
    .brand{padding:20px 22px 22px; gap:.9rem; min-height:150px; justify-content:center;}
    .brand-bg{background-position:center 45%;}
    .brand-body p,.brand-list,.brand-foot{display:none;}
    .brand-body h2{font-size:1.25rem; margin:0;}
    .form-side{padding:28px 22px 26px;}
    h1{font-size:1.55rem;}
  }
</style>
</head>
<body>
  <main class="card">

    <!-- Panel merek -->
    <section class="brand" aria-label="Identitas SPPG Tanah Merah">
      <div class="brand-bg" aria-hidden="true"></div>
      <div class="brand-head">
        <span class="brand-mark"><i class="bi bi-box-seam"></i></span>
        <span>
          <b>Stok Gudang MBG</b>
          <small>SPPG Tanah Merah</small>
        </span>
      </div>

      <div class="brand-body">
        <h2>Dapur MBG</h2>
        <p>Satu tempat untuk mencatat dan memantau seluruh stok bahan gudang dapur.</p>
        <ul class="brand-list">
          <li><i class="bi bi-check2-circle"></i><span>Catat barang masuk dan keluar dengan cepat.</span></li>
          <li><i class="bi bi-check2-circle"></i><span>Pantau stok menipis sebelum kehabisan.</span></li>
          <li><i class="bi bi-check2-circle"></i><span>Laporan pergerakan stok siap diunduh.</span></li>
        </ul>
      </div>

      <div class="brand-foot">© <?= date('Y') ?> SPPG Tanah Merah · Belitang Madang Raya</div>
    </section>

    <!-- Panel form -->
    <section class="form-side">
      <span class="badge"><i class="bi bi-shield-lock"></i> Akses terbatas</span>
      <h1>Masuk ke akun Anda</h1>
      <p class="sub">Gunakan username dan password yang diberikan admin gudang.</p>

      <?php if ($error): ?>
        <div class="alert" role="alert">
          <i class="bi bi-exclamation-circle-fill"></i>
          <span><?= e($error) ?> Periksa kembali lalu coba lagi.</span>
        </div>
      <?php endif; ?>

      <form method="post" id="loginForm" autocomplete="on">
        <label class="flabel" for="username">Username</label>
        <div class="field">
          <i class="bi bi-person lead" aria-hidden="true"></i>
          <input class="finput" id="username" name="username" value="<?= e($username) ?>"
                 placeholder="Masukkan username" required
                 autocomplete="username" autocapitalize="none" spellcheck="false"
                 <?= $error ? '' : 'autofocus' ?>>
        </div>

        <label class="flabel" for="password">Password</label>
        <div class="field">
          <i class="bi bi-lock lead" aria-hidden="true"></i>
          <input type="password" class="finput has-eye" id="password" name="password"
                 placeholder="Masukkan password" required autocomplete="current-password"
                 <?= $error ? 'autofocus' : '' ?>>
          <button type="button" class="eye" id="eye" aria-label="Tampilkan password" aria-pressed="false">
            <i class="bi bi-eye"></i>
          </button>
        </div>
        <div class="caps" id="caps" role="status"><i class="bi bi-capslock-fill"></i> Caps Lock aktif</div>

        <button class="btn-main" id="submitBtn" type="submit">
          <span class="label">Masuk</span>
          <i class="bi bi-arrow-right arrow" aria-hidden="true"></i>
          <span class="spin" aria-hidden="true"></span>
        </button>
      </form>

      <p class="hint">Lupa password? Hubungi admin gudang untuk mengatur ulang.</p>
      <div class="foot">Stok Gudang MBG · SPPG Tanah Merah</div>
    </section>
  </main>

<script>
  const pw   = document.getElementById('password');
  const eye  = document.getElementById('eye');
  const caps = document.getElementById('caps');
  const form = document.getElementById('loginForm');
  const btn  = document.getElementById('submitBtn');

  eye.addEventListener('click', () => {
    const show = pw.type === 'password';
    pw.type = show ? 'text' : 'password';
    eye.setAttribute('aria-pressed', String(show));
    eye.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    eye.innerHTML = '<i class="bi ' + (show ? 'bi-eye-slash' : 'bi-eye') + '"></i>';
  });

  pw.addEventListener('keyup', e => {
    caps.classList.toggle('on', !!(e.getModifierState && e.getModifierState('CapsLock')));
  });
  pw.addEventListener('blur', () => caps.classList.remove('on'));

  form.addEventListener('submit', () => {
    btn.classList.add('loading');
    btn.setAttribute('aria-busy', 'true');
    btn.querySelector('.label').textContent = 'Memeriksa…';
    setTimeout(() => { btn.disabled = true; }, 0);
  });

  addEventListener('pageshow', e => {
    if (!e.persisted) return;
    btn.disabled = false;
    btn.classList.remove('loading');
    btn.removeAttribute('aria-busy');
    btn.querySelector('.label').textContent = 'Masuk';
  });
</script>
</body>
</html>
