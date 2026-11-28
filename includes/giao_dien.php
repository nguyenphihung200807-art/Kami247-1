<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Khung giao diện chung của trang khách. Gồm hằng số GD_* (tên cửa hàng, phí giao, nút hành động),
 * hàm tiện ích gd_e (thoát HTML), gd_tien (định dạng tiền), gd_db (kết nối dùng chung), gd_khach, gd_danh_muc,
 * gd_dau (in đầu trang, menu), gd_cuoi (in chân trang), gd_the_mon (thẻ món), gd_script_them_gio (JS thêm giỏ bằng AJAX).
 */
/**
 * includes/giao_dien.php — Khung giao diện dùng chung cho các trang khách hàng.
 *
 * Thiết kế theo tasteskill 2.5.1 (design-taste-frontend), bộ kit ở assets/ (system.css, motion, layout).
 * Lần chia bài (ghi lại để các trang dựng đúng một hệ thống):
 *   loại trang: product (site-kind other) — cửa hàng giao tận nơi, không có cửa hàng để khách tới
 *   bảng màu: mint-pink-accounts — nền trắng ngà #f8f8f8, chữ #0a0a0a, màu nhấn xanh lá #1f6b3a
 *             (xanh lá của logo và nút cũ của KAMI247; nền gần trắng để ảnh món ăn mang màu)
 *   kiểu chữ: Hanken Grotesk 400/500 (có bộ chữ tiếng Việt)
 *   nav: nav-cards · footer: footer-columns · close: close-word · rhythm: brand-band
 *   nút: solid · dấu: dots · bo góc: soft · moment trang chủ: photo-chapters
 *
 * Dùng:
 *   require_once __DIR__ . '/includes/giao_dien.php';
 *   gd_dau(['tieu_de' => '...', 'mo_ta' => '...', 'trang' => 'danh-muc', 'kieu' => 'app']);
 *   ... nội dung trong <main id="top"> ...
 *   gd_cuoi(['kieu' => 'app']);
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/kami247.php';

const GD_TEN = 'kami247';
const GD_HANH_DONG = 'Chọn món';            // hành động chính: cùng một chữ ở nav, hero, phần kết và thanh dưới điện thoại
const GD_HANH_DONG_LINK = 'danhmuc.php';
const GD_PHI_GIAO = 15000;

function gd_e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function gd_tien($n): string
{
    return number_format((float)$n, 0, ',', '.') . ' ₫';
}

/** Một kết nối CSDL cho cả trang (utf8mb4). */
function gd_db(): mysqli
{
    static $db = null;
    if ($db === null) {
        $k = new ketnoi;
        $db = $k->db;
        $db->set_charset('utf8mb4');
    }
    return $db;
}

function gd_so_luong_gio(): int
{
    $n = 0;
    foreach (($_SESSION['gio_hang'] ?? []) as $mon) {
        $n += (int)($mon['so_luong'] ?? 0);
    }
    return $n;
}

/** Khách đang đăng nhập (phiên khách hàng, không phải phiên quản trị). */
function gd_khach(): ?array
{
    if (empty($_SESSION['idUser'])) {
        return null;
    }
    return [
        'ma'  => (int)$_SESSION['idUser'],
        'ten' => (string)($_SESSION['ho_ten'] ?? $_SESSION['hoten'] ?? $_SESSION['user_name'] ?? $_SESSION['username'] ?? ''),
        'ten_dang_nhap' => (string)($_SESSION['user_name'] ?? $_SESSION['username'] ?? ''),
    ];
}

/** Danh mục có món đang bán, kèm ảnh đầu tiên và giá thấp nhất (cho thẻ ảnh của thanh menu). */
function gd_danh_muc(): array
{
    static $ds = null;
    if ($ds !== null) {
        return $ds;
    }
    $ds = [];
    $kq = gd_db()->query(
        "SELECT dm.ma, dm.ten, COUNT(sp.ma) AS so_mon, MIN(sp.gia_ban) AS gia_tu,
                SUBSTRING_INDEX(GROUP_CONCAT(sp.duong_dan_anh ORDER BY sp.ma SEPARATOR '|'), '|', 1) AS anh
           FROM danh_muc dm JOIN san_pham sp ON sp.ma_danh_muc = dm.ma AND sp.dang_hoat_dong = 1
          GROUP BY dm.ma, dm.ten ORDER BY dm.ma"
    );
    if ($kq) {
        $ds = $kq->fetch_all(MYSQLI_ASSOC);
    }
    return $ds;
}

/**
 * srcset cho ảnh có bản lớn đặt cạnh (x.jpg và x-2000.jpg, cùng ảnh Unsplash, khung 4:3):
 * trình duyệt chọn bản vừa khung hiển thị, nên ảnh không bị phóng to (photo-upscale).
 * Ảnh không có bản lớn (ví dụ ảnh quản trị tải lên) trả về chuỗi rỗng.
 */
function gd_srcset(?string $duong_dan, string $sizes = '100vw'): string
{
    static $rong = [];
    if (!$duong_dan || !preg_match('/\.jpg$/', $duong_dan)) {
        return '';
    }
    $goc = __DIR__ . '/../' . $duong_dan;
    $lon = preg_replace('/\.jpg$/', '-2000.jpg', $duong_dan);
    if (!is_file($goc) || !is_file(__DIR__ . '/../' . $lon)) {
        return '';
    }
    if (!isset($rong[$duong_dan])) {
        $kt = @getimagesize($goc);
        $rong[$duong_dan] = $kt ? (int)$kt[0] : 720;
    }
    return ' srcset="' . gd_e($duong_dan) . ' ' . $rong[$duong_dan] . 'w, ' . gd_e($lon) . ' 2000w" sizes="' . gd_e($sizes) . '"';
}

/** Dòng ghi nguồn ảnh (một dòng ở chân trang, mở ra danh sách). */
function gd_nguon_anh(): array
{
    $tep = __DIR__ . '/../assets/anh-web/nguon-anh.json';
    $ds = is_file($tep) ? json_decode((string)file_get_contents($tep), true) : [];
    return is_array($ds) ? $ds : [];
}

function gd_dau(array $o): void
{
    $tieu_de = (string)($o['tieu_de'] ?? 'KAMI247');
    $mo_ta   = (string)($o['mo_ta'] ?? 'Mì, cơm nắm, nước uống, snack và kem, đặt trên web và giao tận nơi.');
    $trang   = (string)($o['trang'] ?? '');
    $kieu    = (string)($o['kieu'] ?? 'app');
    $them    = (string)($o['them_head'] ?? '');
    $khach   = gd_khach();
    $so_gio  = gd_so_luong_gio();
    $dm      = array_slice(gd_danh_muc(), 0, 4);
    $cards   = count($dm) >= 3 ? $dm : [];
    $hien_tai = fn(string $k) => $trang === $k ? ' aria-current="page"' : '';
    ?>
<!DOCTYPE html>
<html lang="vi" data-type="product" data-radius="soft" data-buttons="solid" data-motion data-kieu="<?= gd_e($kieu) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= gd_e($tieu_de) ?></title>
<meta name="description" content="<?= gd_e($mo_ta) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= gd_e($tieu_de) ?>">
<meta property="og:description" content="<?= gd_e($mo_ta) ?>">
<meta property="og:image" content="assets/anh-web/cua-hang.jpg">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<meta name="theme-color" content="#f8f8f8">
<meta name="site-kind" content="other">
<meta name="page-type" content="product">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:wght@400..700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/system.css">
<link rel="stylesheet" href="assets/ui/cards.css">
<link rel="stylesheet" href="assets/motion/motion.css">
<link rel="stylesheet" href="assets/layout/layout.css">
<style>
:root {
  --p-bg: #f8f8f8; --p-surface: #eeeeee; --p-ink: #0a0a0a; --p-muted: #6a6a6a;
  /* màu nhấn #1f6b3a của bảng màu được làm đậm một bậc (#1a5c32, gần xanh của logo KAMI247) để chữ trắng
     trên dải màu thương hiệu đạt 7:1 (copy.md / system.md: chữ đọc trên dải thương hiệu 7:1) */
  --p-accent: #1a5c32; --p-accent-ink: #ffffff; --p-action: #1a5c32; --p-action-ink: #ffffff;
  --p-inv-bg: #0a0a0a; --p-inv-surface: #1b1b1b; --p-inv-ink: #f8f8f8; --p-inv-muted: #9e9e9e;
  --p-inv-accent: #1a5c32; --p-inv-accent-ink: #ffffff; --p-inv-action: #1a5c32; --p-inv-action-ink: #ffffff;
  --font-display: "Hanken Grotesk", system-ui, sans-serif;
  --font-text: "Hanken Grotesk", system-ui, sans-serif;
  --display-weight: 400;
  --display-tracking: -0.03em;
  --display-tracking-xl: -0.038em;
}
</style>
<link rel="stylesheet" href="css/kami.css">
<script>document.documentElement.classList.add('m-enter');setTimeout(()=>document.documentElement.classList.add('m-enter-done'),700)</script>
<?= $them ?>
</head>
<body>
<header class="nav">
  <div class="wrap nav__bar">
    <a class="skip-link" href="#top">Bỏ qua, tới nội dung</a>
    <a class="nav__logo" href="trangchu.php"><span class="mark" data-mark="dots" aria-hidden="true"></span><?= gd_e(GD_TEN) ?></a>
    <nav class="nav__links" aria-label="Chính">
      <div class="nav__item">
        <a class="nav__link" href="danhmuc.php"<?= $hien_tai('danh-muc') ?>>Danh mục<?php if ($cards): ?> <svg class="chev" viewBox="0 0 12 12" aria-hidden="true"><path d="M3 4.5l3 3 3-3" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg><?php endif; ?></a>
        <?php if ($cards): ?>
        <div class="nav__menu">
          <div class="wrap grid">
            <?php foreach ($cards as $c): ?>
            <a class="menu-card span-3" href="danhmuc.php?ma=<?= (int)$c['ma'] ?>">
              <div class="panel"><img class="frame__img" src="<?= gd_e($c['anh'] ?: 'assets/anh-web/cua-hang.jpg') ?>" alt="<?= gd_e($c['ten']) ?>" loading="lazy"></div>
              <span class="t-card"><?= gd_e($c['ten']) ?></span>
              <span class="t-small muted"><?= (int)$c['so_mon'] ?> món, từ <?= gd_tien($c['gia_tu']) ?></span>
            </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
      <div class="nav__item"><a class="nav__link" href="trangchu.php#mon-moi"<?= $hien_tai('mon-moi') ?>>Món mới</a></div>
      <div class="nav__item"><a class="nav__link" href="dathang.php"<?= $hien_tai('gio-hang') ?>>Giỏ hàng<span class="dem-gio" data-dem-gio><?= $so_gio > 0 ? ' · ' . $so_gio : '' ?></span></a></div>
      <div class="nav__item"><a class="nav__link" href="taikhoan.php"<?= $hien_tai('tai-khoan') ?>><?= $khach ? 'Tài khoản' : 'Đăng nhập' ?></a></div>
    </nav>
    <div class="nav__actions">
      <a class="btn btn--primary" href="<?= gd_e(GD_HANH_DONG_LINK) ?>"><?= gd_e(GD_HANH_DONG) ?></a>
    </div>
    <button class="nav__toggle" type="button" aria-expanded="false" aria-label="Mở menu">
      <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true"><path d="M2 5h14M2 13h14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
    </button>
  </div>
</header>
<main id="top">
    <?php
}

function gd_cuoi(array $o = []): void
{
    $kieu  = (string)($o['kieu'] ?? 'app');
    $khach = gd_khach();
    $nguon = gd_nguon_anh();
    $nam   = date('Y');
    ?>
</main>
<?php if ($kieu === 'landing'): ?>
<footer class="footer closing g2m" id="lien-he" aria-labelledby="close-h">
  <div class="wrap">
    <div class="closing__cta close--word">
      <div class="section-head--split">
        <div><h2 id="close-h">Chọn món cho bữa tiếp theo</h2><p class="t-lead">Phí giao <?= gd_tien(GD_PHI_GIAO) ?> một đơn, trả tiền khi nhận hàng.</p></div>
        <a class="btn btn--primary" href="<?= gd_e(GD_HANH_DONG_LINK) ?>"><?= gd_e(GD_HANH_DONG) ?><svg class="m-arrow" viewBox="0 0 12 12" aria-hidden="true"><path class="m-arrow__stem" d="M1 6h8"/><path class="m-arrow__head" d="M4.5 2.5 8 6l-3.5 3.5"/></svg></a>
      </div>
      <p class="close__word" aria-hidden="true"><?= gd_e(GD_TEN) ?></p>
    </div>
    <?php gd_chan_trang_links($khach, $nguon, $nam); ?>
  </div>
</footer>
<?php else: ?>
<footer class="footer chan-gon" id="lien-he">
  <div class="wrap">
    <?php gd_chan_trang_links($khach, $nguon, $nam); ?>
  </div>
</footer>
<?php endif; ?>
<nav class="actionbar" aria-label="Thao tác nhanh">
  <a class="btn btn--primary" href="<?= gd_e(GD_HANH_DONG_LINK) ?>"><?= gd_e(GD_HANH_DONG) ?></a>
</nav>
<script type="module" src="assets/system.js"></script>
<script type="module" src="assets/motion/motion.js"></script>
<script type="module" src="assets/layout/layout.js"></script>
</body>
</html>
    <?php
}

function gd_chan_trang_links(?array $khach, array $nguon, string $nam): void
{
    ?>
    <div class="closing__links">
      <div class="grid">
        <div class="footer__brand stack-4">
          <a class="nav__logo" href="trangchu.php"><span class="mark" data-mark="dots" aria-hidden="true"></span><?= gd_e(GD_TEN) ?></a>
          <p class="footer__lede">Mì, cơm nắm, nước uống, snack và kem, đặt trên web và giao tận nơi.</p>
        </div>
        <div class="span-2 footer__col"><h3>Mua sắm</h3><ul>
          <li><a href="danhmuc.php">Tất cả món</a></li>
          <li><a href="trangchu.php#mon-moi">Món mới</a></li>
          <li><a href="dathang.php">Giỏ hàng</a></li>
        </ul></div>
        <div class="span-2 footer__col"><h3>Tài khoản</h3><ul>
          <?php if ($khach): ?>
          <li><a href="taikhoan.php">Tổng quan</a></li>
          <li><a href="taikhoan.php?muc=don-hang">Đơn hàng</a></li>
          <li><a href="dangnhap.php?logout=1">Đăng xuất</a></li>
          <?php else: ?>
          <li><a href="dangnhap.php">Đăng nhập</a></li>
          <li><a href="dangky.php">Tạo tài khoản</a></li>
          <?php endif; ?>
        </ul></div>
      </div>
      <div class="footer__legal">
        <span>&copy; <?= gd_e($nam) ?> KAMI247</span>
        <div class="socials"></div>
        <?php if ($nguon): ?>
        <details class="credits"><summary>Ảnh qua Unsplash</summary>
          <p>Ảnh của <?= gd_e(implode(', ', array_unique(array_map(fn($a) => (string)($a['author'] ?? ''), $nguon)))) ?> trên Unsplash, theo <a class="link" href="https://unsplash.com/license" rel="noopener">giấy phép Unsplash</a>.</p>
        </details>
        <?php endif; ?>
      </div>
    </div>
    <?php
}

/** Thẻ một món (dùng ở trang chủ, danh mục, chi tiết). */
function gd_the_mon(array $sp): void
{
    $link = 'chitietsanpham.php?sp=' . rawurlencode((string)$sp['duong_dan']);
    $co_giam = $sp['gia_truoc_giam'] !== null && (float)$sp['gia_truoc_giam'] > (float)$sp['gia_ban'];
    ?>
    <article class="the-mon card">
      <a class="the-mon__anh" href="<?= gd_e($link) ?>" tabindex="-1" aria-hidden="true">
        <?php $anh_the = $sp['duong_dan_anh'] ?: 'assets/anh-web/cua-hang.jpg'; ?>
        <img src="<?= gd_e($anh_the) ?>"<?= gd_srcset($anh_the, '(min-width: 1024px) 25vw, 50vw') ?> alt="" loading="lazy" width="720" height="540">
      </a>
      <div class="the-mon__than">
        <h3 class="the-mon__ten"><a href="<?= gd_e($link) ?>"><?= gd_e($sp['ten']) ?></a></h3>
        <p class="the-mon__quy-cach"><?= gd_e($sp['quy_cach'] ?? '') ?></p>
        <p class="the-mon__gia"><span><?= gd_tien($sp['gia_ban']) ?></span><?php if ($co_giam): ?> <s><?= gd_tien($sp['gia_truoc_giam']) ?></s><?php endif; ?></p>
        <form class="the-mon__mua" action="them_gio_hang.php" method="post" data-them-gio>
          <input type="hidden" name="ma_sp" value="<?= gd_e($sp['duong_dan']) ?>">
          <input type="hidden" name="ten_sp" value="<?= gd_e($sp['ten']) ?>">
          <input type="hidden" name="so_luong" value="1">
          <button class="btn btn--secondary btn--sm" type="submit">Thêm vào giỏ</button>
        </form>
      </div>
    </article>
    <?php
}

/** Script nhỏ: thêm vào giỏ không tải lại trang (lỗi mạng thì gửi form bình thường). */
function gd_script_them_gio(): string
{
    return <<<'JS'
<div class="bao-gio" id="bao-gio" role="status" aria-live="polite"></div>
<script>
document.addEventListener('submit', function (e) {
  var form = e.target.closest('form[data-them-gio]');
  if (!form) return;
  e.preventDefault();
  var data = new FormData(form); data.append('ajax', '1'); data.append('action', 'them');
  if (e.submitter && e.submitter.name) data.append(e.submitter.name, e.submitter.value);
  fetch('them_gio_hang.php', { method: 'POST', body: data })
    .then(function (r) { return r.json(); })
    .then(function (kq) {
      if (!kq || !kq.success) { form.submit(); return; }
      if (e.submitter && e.submitter.name === 'mua_ngay') { location.href = 'dathang.php'; return; }
      document.querySelectorAll('[data-dem-gio]').forEach(function (el) { el.textContent = kq.tong_so_luong > 0 ? ' · ' + kq.tong_so_luong : ''; });
      var bao = document.getElementById('bao-gio');
      var ten = (form.querySelector('[name="ten_sp"]') || {}).value || 'món';
      var sl = (form.querySelector('[name="so_luong"]') || {}).value || 1;
      bao.textContent = 'Đã thêm ' + sl + ' × ' + ten + ' vào giỏ.';
      bao.classList.add('hien');
      clearTimeout(window.__baoGio);
      window.__baoGio = setTimeout(function () { bao.classList.remove('hien'); }, 2600);
    })
    .catch(function () { form.submit(); });
});
</script>
JS;
}
