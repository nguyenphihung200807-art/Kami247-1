<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Trang chủ. Đọc món đang bán (dang_hoat_dong = 1) từ san_pham, nhóm món có ảnh (tối đa 5 nhóm),
 * 4 món mới nhất (theo mã giảm dần) và các khối giới thiệu. Dữ liệu lấy từ CSDL nên quản trị sửa là trang đổi theo.
 * Dùng: includes/giao_dien.php (khung giao diện), gd_the_mon() (thẻ món có nút Thêm vào giỏ).
 */
/**
 * trangchu.php — Trang chủ KAMI247 (trang giới thiệu theo tasteskill 2.5.1, loại "product").
 *
 * Kế hoạch theo màn hình (1440x900):
 *   1  hero        hero--product: h1 + một dòng giá/phí giao + 2 nút; ảnh giỏ đồ ăn tràn ngang tới mép dưới
 *   3–4 nhom       moment photo-chapters (được chia): mỗi nhóm món một chương, một ảnh; 3 tới 5 chương
 *   1  mon-moi     4 món mới nhất lên kệ (thẻ món), link sang toàn bộ danh mục
 *   1  giao-nhan   dải màu thương hiệu (brand-band): phí giao, cách trả tiền, theo dõi đơn; một ảnh
 *   1  closing     close-word + footer-columns
 * Danh mục và món lấy từ CSDL: quản trị thêm, sửa, ngừng bán ở quanlysanpham.php là trang chủ đổi theo.
 */
require_once __DIR__ . '/includes/giao_dien.php';

$db = gd_db();
$kq = $db->query(
    "SELECT ma, ma_danh_muc, duong_dan, ten, quy_cach, gia_ban, gia_truoc_giam, duong_dan_anh
       FROM san_pham WHERE dang_hoat_dong = 1 ORDER BY ma"
);
$ds_san_pham = $kq ? $kq->fetch_all(MYSQLI_ASSOC) : [];
$ds_nhom = gd_danh_muc();                         // chỉ nhóm có món đang bán
$tong_mon = count($ds_san_pham);
$tong_nhom = count($ds_nhom);
$gia_thap = $ds_san_pham ? min(array_map(fn($s) => (float)$s['gia_ban'], $ds_san_pham)) : 0;

$theo_nhom = [];
foreach ($ds_san_pham as $sp) {
    $theo_nhom[(int)$sp['ma_danh_muc']][] = $sp;
}
$mon_moi = array_slice(array_reverse($ds_san_pham), 0, 4);

// photo-chapters cần 3 tới 5 chương, mỗi chương một ảnh không trùng nhau và không trùng ảnh hero.
$anh_hero = 'assets/anh-web/cua-hang.jpg';
$chuong = [];
$anh_da_dung = [$anh_hero];
foreach ($ds_nhom as $n) {
    $anh = null;
    foreach ($theo_nhom[(int)$n['ma']] ?? [] as $sp) {
        if (!empty($sp['duong_dan_anh']) && !in_array($sp['duong_dan_anh'], $anh_da_dung, true)) {
            $anh = $sp['duong_dan_anh'];
            break;
        }
    }
    if ($anh === null) {
        continue;
    }
    $anh_da_dung[] = $anh;
    $chuong[] = ['nhom' => $n, 'anh' => $anh, 'mon' => $theo_nhom[(int)$n['ma']] ?? []];
    if (count($chuong) === 5) {
        break;
    }
}
$co_chuong = count($chuong) >= 3;

// ảnh cho dải giao nhận: một ảnh chưa dùng ở trên
$anh_giao = 'assets/anh-web/nuoc-chanh.jpg';
foreach (['assets/anh-web/nuoc-chanh.jpg', 'assets/anh-web/banh-quy.jpg', 'assets/anh-web/tra-xanh.jpg', 'assets/anh-web/mi-tron.jpg'] as $a) {
    if (!in_array($a, $anh_da_dung, true) && is_file(__DIR__ . '/' . $a)) {
        $anh_giao = $a;
        break;
    }
}

$them_head = $co_chuong
    ? '<script>document.documentElement.classList.add(\'mo-js\');setTimeout(()=>document.documentElement.classList.add(\'mo-safe\'),2500)</script>'
      . '<link rel="modulepreload" href="assets/moments/moments.js"><link rel="modulepreload" href="assets/moments/lib.js">'
      . '<link rel="modulepreload" href="assets/moments/photo-chapters/moment.js">'
    : '';

gd_dau([
    'tieu_de'   => 'KAMI247: mì, cơm nắm, nước uống và kem giao tận nơi',
    'mo_ta'     => 'Đặt ' . $tong_mon . ' món đồ ăn liền, nước uống, snack và kem trên web, giá từ ' . gd_tien($gia_thap) . ', phí giao ' . gd_tien(GD_PHI_GIAO) . ' một đơn.',
    'trang'     => 'trang-chu',
    'kieu'      => 'landing',
    'them_head' => $them_head,
]);
?>
<!-- deal: hero product (film được chia ra nhưng cửa hàng không có phim) · palette mint-pink-accounts · type hanken ·
     nav-cards · footer-columns · close-word · brand-band · buttons solid · mark dots · moment photo-chapters -->
  <section class="hero hero--product" data-enter aria-labelledby="hero-h">
    <div class="wrap"><div class="hero-text hero__in">
      <div class="hero__head">
        <div>
          <h1 id="hero-h">Mì, cơm nắm, nước và kem giao tận nơi</h1>
          <p class="hero__lead"><?= (int)$tong_mon ?> món trong <?= (int)$tong_nhom ?> nhóm, giá từ <?= gd_tien($gia_thap) ?>. Phí giao <?= gd_tien(GD_PHI_GIAO) ?> một đơn; trả tiền khi nhận hàng.</p>
        </div>
        <div class="btn-row"><a class="btn btn--primary" href="<?= gd_e(GD_HANH_DONG_LINK) ?>"><?= gd_e(GD_HANH_DONG) ?></a><a class="btn btn--secondary" href="#mon-moi">Xem món mới</a></div>
      </div>
      <div class="hero__stage">
        <img src="<?= gd_e($anh_hero) ?>"<?= gd_srcset($anh_hero, '100vw') ?> alt="Giỏ đồ ăn tiện lợi: cơm hộp, cơm nắm, bánh ngọt, mì ly và một lon nước" style="--ly-pos: 50% 45%" fetchpriority="high" width="1200" height="1100" data-source="client" data-subject="giỏ đồ ăn tiện lợi">
      </div>
    </div></div>
  </section>

<?php if ($co_chuong): ?>
  <!-- photo-chapters (moments.md): mỗi nhóm món một chương, một ảnh không dùng ở chỗ khác trên trang -->
  <section class="section" id="nhom" data-moment="photo-chapters" aria-labelledby="nhom-h">
    <div class="wrap mo-ph">
      <div class="mo-ph__head">
        <h2 id="nhom-h"><?= (int)$tong_nhom ?> nhóm món, giá từ <?= gd_tien($gia_thap) ?></h2>
        <p>Mỗi nhóm một kệ: đồ ăn liền cho bữa nhanh, nước uống, cơm nắm, đồ ăn vặt và kem.</p>
      </div>
      <ol class="mo-ph__list">
        <?php foreach ($chuong as $c):
            $ten_mon = array_slice(array_map(fn($s) => $s['ten'], $c['mon']), 0, 3);
        ?>
        <li class="mo-ph__ch">
          <figure class="mo-ph__pic"><img src="<?= gd_e($c['anh']) ?>"<?= gd_srcset($c['anh'], '(min-width: 1024px) 1360px, 150vw') ?> alt="<?= gd_e($c['nhom']['ten']) ?>" width="720" height="540" loading="lazy" data-source="client" data-subject="<?= gd_e($c['nhom']['ten']) ?>"></figure>
          <h3><?= gd_e($c['nhom']['ten']) ?></h3>
          <p><?= (int)$c['nhom']['so_mon'] ?> món từ <?= gd_tien($c['nhom']['gia_tu']) ?>: <?= gd_e(implode(', ', $ten_mon)) ?>.</p>
        </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </section>
<?php endif; ?>

  <section class="section" id="mon-moi" aria-labelledby="mon-moi-h">
    <div class="wrap">
      <div class="mon-moi__head">
        <div class="section-head">
          <h2 id="mon-moi-h">Món mới lên kệ</h2>
          <p>Bốn món được thêm gần nhất. Bấm vào món để xem quy cách và giá.</p>
        </div>
        <a class="link" href="danhmuc.php">Xem tất cả <?= (int)$tong_mon ?> món</a>
      </div>
      <?php if ($mon_moi): ?>
      <div class="luoi-mon fill">
        <?php foreach ($mon_moi as $sp) { gd_the_mon($sp); } ?>
      </div>
      <?php else: ?>
      <p class="muted">Cửa hàng đang cập nhật món, vui lòng quay lại sau.</p>
      <?php endif; ?>
    </div>
  </section>

  <section class="section ground-brand g2m" id="giao-nhan" aria-labelledby="giao-nhan-h">
    <div class="wrap grid giao-nhan">
        <div class="giao-nhan__chu">
          <div class="section-head">
            <h2 id="giao-nhan-h">Giao tận nơi, phí <?= gd_tien(GD_PHI_GIAO) ?> một đơn</h2>
            <p>Đặt món trên web bằng tài khoản KAMI247, rồi theo dõi đơn trong trang tài khoản.</p>
          </div>
          <ul class="rows">
            <li><span class="rows__name">Phí giao</span><span class="rows__value"><?= gd_tien(GD_PHI_GIAO) ?> một đơn</span></li>
            <li><span class="rows__name">Trả tiền</span><span class="rows__value">Khi nhận hàng</span></li>
            <li><span class="rows__name">Đặt hàng</span><span class="rows__value">Cần tài khoản, tạo trong một phút</span></li>
          </ul>
          <p><a class="link" href="<?= gd_khach() ? 'taikhoan.php?muc=don-hang' : 'dangky.php' ?>"><?= gd_khach() ? 'Xem đơn hàng của bạn' : 'Tạo tài khoản' ?></a></p>
        </div>
        <figure class="giao-nhan__anh fill"><img src="<?= gd_e($anh_giao) ?>"<?= gd_srcset($anh_giao, '(max-width: 639px) 240vw, (max-width: 1023px) 170vw, 70vw') ?> alt="<?= gd_e(['assets/anh-web/nuoc-chanh.jpg' => 'Ly nước chanh có đá', 'assets/anh-web/banh-quy.jpg' => 'Bánh quy sô-cô-la trên đĩa', 'assets/anh-web/tra-xanh.jpg' => 'Ly trà xanh', 'assets/anh-web/mi-tron.jpg' => 'Tô mì trộn'][$anh_giao] ?? 'Món ăn của cửa hàng') ?>" width="720" height="540" loading="lazy" data-source="client" data-subject="nước uống"></figure>
    </div>
  </section>

<?php
echo gd_script_them_gio();
gd_cuoi(['kieu' => 'landing']);
