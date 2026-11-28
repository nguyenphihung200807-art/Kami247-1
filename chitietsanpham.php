<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Trang chi tiết một món: ?sp=<đường dẫn>. Kiểm tra đường dẫn đúng mẫu, lấy món đang bán bằng prepared statement.
 * Không có thì trả 404 và hiện thông báo. Có thì hiện ảnh, giá, quy cách, form số lượng gửi tới them_gio_hang.php,
 * và gợi ý các món cùng danh mục ở cuối trang.
 */
/**
 * chitietsanpham.php?sp=<duong_dan> — Trang chi tiết một món.
 * Ảnh lớn bên trái, tên, giá, quy cách, chọn số lượng, Thêm vào giỏ / Mua ngay bên phải;
 * mô tả và thông số bên dưới; các món cùng nhóm ở cuối.
 */
require_once __DIR__ . '/includes/giao_dien.php';

$db = gd_db();
$slug = is_string($_GET['sp'] ?? null) ? trim($_GET['sp']) : '';
$sp = null;
if ($slug !== '' && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
    $stmt = $db->prepare(
        "SELECT sp.*, dm.ten AS ten_danh_muc
           FROM san_pham sp JOIN danh_muc dm ON dm.ma = sp.ma_danh_muc
          WHERE sp.duong_dan = ? AND sp.dang_hoat_dong = 1 LIMIT 1"
    );
    $stmt->bind_param('s', $slug);
    $stmt->execute();
    $sp = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
}

if (!$sp) {
    http_response_code(404);
    gd_dau(['tieu_de' => 'Không tìm thấy món: KAMI247', 'mo_ta' => 'Món này không còn bán hoặc đường dẫn không đúng.', 'trang' => 'danh-muc']);
    ?>
  <div class="app"><div class="wrap">
    <div class="trong app__head">
      <h1>Không tìm thấy món này</h1>
      <p>Món có thể đã ngừng bán, hoặc đường dẫn bị gõ sai.</p>
      <a class="btn btn--primary" href="danhmuc.php">Xem tất cả món</a>
    </div>
  </div></div>
    <?php
    gd_cuoi();
    exit;
}

$stmt = $db->prepare(
    "SELECT ma, ma_danh_muc, duong_dan, ten, quy_cach, gia_ban, gia_truoc_giam, duong_dan_anh
       FROM san_pham WHERE ma_danh_muc = ? AND ma <> ? AND dang_hoat_dong = 1 ORDER BY ma LIMIT 4"
);
$stmt->bind_param('ii', $sp['ma_danh_muc'], $sp['ma']);
$stmt->execute();
$cung_nhom = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$co_giam = $sp['gia_truoc_giam'] !== null && (float)$sp['gia_truoc_giam'] > (float)$sp['gia_ban'];
$phan_tram = $co_giam ? (int)round((1 - (float)$sp['gia_ban'] / (float)$sp['gia_truoc_giam']) * 100) : 0;
$mo_ta = trim((string)($sp['mo_ta'] ?? ''));
$tieu_de = $sp['ten'] . ($sp['quy_cach'] ? ', ' . mb_strtolower($sp['quy_cach'], 'UTF-8') : '') . ': ' . gd_tien($sp['gia_ban']) . ' tại KAMI247';

gd_dau([
    'tieu_de' => $tieu_de,
    'mo_ta'   => $sp['ten'] . ' (' . ($sp['quy_cach'] ?: $sp['ten_danh_muc']) . ') giá ' . gd_tien($sp['gia_ban']) . ', đặt trên web, giao tận nơi với phí ' . gd_tien(GD_PHI_GIAO) . ' một đơn.',
    'trang'   => 'danh-muc',
]);
?>
  <div class="app"><div class="wrap">
    <nav class="duong-dan-trang" aria-label="Vị trí">
      <a href="trangchu.php">Trang chủ</a><span aria-hidden="true">/</span>
      <a href="danhmuc.php">Danh mục</a><span aria-hidden="true">/</span>
      <a href="danhmuc.php?ma=<?= (int)$sp['ma_danh_muc'] ?>"><?= gd_e($sp['ten_danh_muc']) ?></a><span aria-hidden="true">/</span>
      <span aria-current="page"><?= gd_e($sp['ten']) ?></span>
    </nav>

    <div class="ct-mon" style="margin-top: var(--s-6)">
      <figure class="ct-mon__anh">
        <img src="<?= gd_e($sp['duong_dan_anh'] ?: 'assets/anh-web/cua-hang.jpg') ?>"<?= gd_srcset($sp['duong_dan_anh'] ?: 'assets/anh-web/cua-hang.jpg', '(min-width: 1024px) 60vw, 100vw') ?> alt="<?= gd_e($sp['ten']) ?>" width="720" height="540" fetchpriority="high" data-source="client" data-subject="<?= gd_e($sp['ten']) ?>">
      </figure>

      <div class="ct-mon__thong-tin">
        <p><a class="link" href="danhmuc.php?ma=<?= (int)$sp['ma_danh_muc'] ?>"><?= gd_e($sp['ten_danh_muc']) ?></a></p>
        <h1><?= gd_e($sp['ten']) ?></h1>
        <?php if (!empty($sp['quy_cach'])): ?><p class="muted"><?= gd_e($sp['quy_cach']) ?></p><?php endif; ?>
        <p class="ct-mon__gia"><?= gd_tien($sp['gia_ban']) ?><?php if ($co_giam): ?> <s class="gia-cu"><?= gd_tien($sp['gia_truoc_giam']) ?></s> <span class="nhan-tt da-giao">Giảm <?= $phan_tram ?>%</span><?php endif; ?></p>

        <form class="mua-mon" action="them_gio_hang.php" method="post" data-them-gio>
          <input type="hidden" name="ma_sp" value="<?= gd_e($sp['duong_dan']) ?>">
          <input type="hidden" name="ten_sp" value="<?= gd_e($sp['ten']) ?>">
          <div class="field">
            <label for="so-luong">Số lượng</label>
            <div class="chon-sl">
              <button type="button" data-sl="-1" aria-label="Bớt một">−</button>
              <input id="so-luong" name="so_luong" type="number" inputmode="numeric" min="1" max="99" value="1">
              <button type="button" data-sl="1" aria-label="Thêm một">+</button>
            </div>
          </div>
          <div class="btn-row">
            <button class="btn btn--primary" type="submit" name="mua_ngay" value="1">Mua ngay</button>
            <button class="btn btn--secondary" type="submit">Thêm vào giỏ</button>
          </div>
          <p class="goi-y">Phí giao <?= gd_tien(GD_PHI_GIAO) ?> một đơn. Trả tiền khi nhận hàng.</p>
        </form>

        <ul class="rows">
          <li><span class="rows__name">Mã hàng</span><span class="rows__value"><?= gd_e($sp['ma_hang']) ?></span></li>
          <?php if (!empty($sp['quy_cach'])): ?><li><span class="rows__name">Quy cách</span><span class="rows__value"><?= gd_e($sp['quy_cach']) ?></span></li><?php endif; ?>
          <li><span class="rows__name">Nhóm</span><span class="rows__value"><?= gd_e($sp['ten_danh_muc']) ?></span></li>
        </ul>
      </div>
    </div>

    <?php if ($mo_ta !== ''): ?>
    <section class="khoi" aria-labelledby="mo-ta-h" style="margin-top: var(--s-8)">
      <h2 id="mo-ta-h">Về món này</h2>
      <div class="ct-mon__mo-ta">
        <?php foreach (preg_split('/\R{2,}/', $mo_ta) as $doan): ?>
          <p><?= nl2br(gd_e($doan)) ?></p>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cung_nhom): ?>
    <section class="khoi" aria-labelledby="cung-nhom-h" style="margin-top: var(--s-9)">
      <div class="mon-moi__head" style="margin-bottom: var(--s-6)">
        <h2 id="cung-nhom-h" style="font: var(--display-weight) var(--t-h3)/1.2 var(--font-display); letter-spacing: var(--display-tracking)">Cùng nhóm <?= gd_e(mb_strtolower($sp['ten_danh_muc'], 'UTF-8')) ?></h2>
        <a class="link" href="danhmuc.php?ma=<?= (int)$sp['ma_danh_muc'] ?>">Xem cả nhóm</a>
      </div>
      <div class="luoi-mon">
        <?php foreach ($cung_nhom as $m) { gd_the_mon($m); } ?>
      </div>
    </section>
    <?php endif; ?>
  </div></div>
<script>
document.querySelectorAll('[data-sl]').forEach(function (b) {
  b.addEventListener('click', function () {
    var o = document.getElementById('so-luong');
    var v = (parseInt(o.value, 10) || 1) + parseInt(b.dataset.sl, 10);
    o.value = Math.min(99, Math.max(1, v));
  });
});
</script>
<?php
echo gd_script_them_gio();
gd_cuoi();
