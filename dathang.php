<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Giỏ hàng và form thông tin giao hàng. Đọc $_SESSION[gio_hang] để tính tiền hàng, phí giao (GD_PHI_GIAO) và tổng.
 * Nếu khách đã đăng nhập thì điền sẵn họ tên và số điện thoại từ hồ sơ. Lỗi từ lần gửi trước được hiện một lần rồi xóa khỏi session.
 * Form gửi POST tới dathangthanhcong.php để lưu đơn.
 */
/**
 * dathang.php — Giỏ hàng và thông tin đặt hàng (gửi sang dathangthanhcong.php để lưu đơn).
 */
require_once __DIR__ . '/includes/giao_dien.php';

// Giỏ hàng bắt đầu rỗng; chỉ có món khi khách tự thêm vào.
if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

$gio_hang = $_SESSION['gio_hang'];
$tong_so_luong = 0;
$tien_hang = 0;
foreach ($gio_hang as $item) {
    $tong_so_luong += $item['so_luong'];
    $tien_hang += $item['gia'] * $item['so_luong'];
}
$phi_giao_hang = !empty($gio_hang) ? GD_PHI_GIAO : 0;
$tong_thanh_toan = $tien_hang + $phi_giao_hang;

$khach = gd_khach();
$da_dang_nhap = $khach !== null;
$sdt_ho_so = '';
if ($da_dang_nhap) {
    $stmt = gd_db()->prepare("SELECT ho_ten, so_dien_thoai FROM nguoi_dung WHERE ma = ? LIMIT 1");
    $stmt->bind_param('i', $khach['ma']);
    $stmt->execute();
    $hs = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
    $sdt_ho_so = (string)($hs['so_dien_thoai'] ?? '');
}

// Lỗi và dữ liệu đã nhập do dathangthanhcong.php gửi lại (chỉ hiện một lần).
$loi_dat_hang = $_SESSION['loi_dat_hang'] ?? '';
$du_lieu = $_SESSION['du_lieu_dat_hang'] ?? [];
unset($_SESSION['loi_dat_hang'], $_SESSION['du_lieu_dat_hang']);
$gia_tri_ten = $du_lieu['ten'] ?? ($_SESSION['ho_ten'] ?? ($_SESSION['hoten'] ?? ''));
$gia_tri_sdt = $du_lieu['sdt'] ?? $sdt_ho_so;
$gia_tri_dia_chi = $du_lieu['dia_chi'] ?? '';
$gia_tri_ghi_chu = $du_lieu['ghi_chu'] ?? '';
$gia_tri_pttt = $du_lieu['phuong_thuc'] ?? 'thu_khi_nhan';

gd_dau([
    'tieu_de' => 'Giỏ hàng (' . $tong_so_luong . ' món): KAMI247',
    'mo_ta'   => 'Xem lại các món đã chọn và điền thông tin giao hàng.',
    'trang'   => 'gio-hang',
]);
?>
  <div class="app"><div class="wrap">
    <div class="app__head">
      <nav class="duong-dan-trang" aria-label="Vị trí"><a href="trangchu.php">Trang chủ</a><span aria-hidden="true">/</span><span aria-current="page">Giỏ hàng</span></nav>
      <h1>Giỏ hàng<?= $tong_so_luong ? ' · ' . $tong_so_luong . ' món' : '' ?></h1>
    </div>

    <?php if (empty($gio_hang)): ?>
      <div class="trong">
        <h2>Giỏ hàng đang trống</h2>
        <p>Chọn món ở danh mục, món sẽ nằm ở đây cho tới khi bạn đặt hàng.</p>
        <a class="btn btn--primary" href="danhmuc.php"><?= gd_e(GD_HANH_DONG) ?></a>
      </div>
    <?php else: ?>
    <?php if ($loi_dat_hang !== ''): ?>
      <p class="thong-bao loi" role="alert"><strong>Chưa đặt được hàng:</strong> <?= gd_e($loi_dat_hang) ?></p>
    <?php endif; ?>

    <div class="dat-hang" id="gio-hang">
      <section class="dat-hang__gio" aria-labelledby="mon-h">
        <div class="hop-nd">
          <div class="mon-moi__head" style="margin-bottom: var(--s-4)">
            <h2 id="mon-h" style="font: var(--display-weight) var(--t-h3)/1.2 var(--font-display)">Các món đã chọn</h2>
            <a class="link-xoa" href="them_gio_hang.php?action=xoa_tat_ca" onclick="return confirm('Xóa toàn bộ giỏ hàng?')">Xóa hết giỏ</a>
          </div>
          <?php foreach ($gio_hang as $ma_sp => $item):
              $thanh_tien = $item['gia'] * $item['so_luong'];
              $link = 'chitietsanpham.php?sp=' . rawurlencode((string)$ma_sp);
          ?>
          <div class="dong-gio">
            <a href="<?= gd_e($link) ?>" tabindex="-1" aria-hidden="true"><img src="<?= gd_e($item['anh']) ?>" alt="" width="96" height="72" loading="lazy"></a>
            <div>
              <h3><a href="<?= gd_e($link) ?>"><?= gd_e($item['ten']) ?></a></h3>
              <small><?= gd_e($item['quy_cach'] ?? '') ?><?= !empty($item['quy_cach']) ? ' · ' : '' ?><?= gd_tien($item['gia']) ?> một phần</small>
              <div class="sl-gio">
                <a href="them_gio_hang.php?action=cap_nhat&amp;ma_sp=<?= urlencode($ma_sp) ?>&amp;so_luong=<?= $item['so_luong'] - 1 ?>" aria-label="Bớt một <?= gd_e($item['ten']) ?>">−</a>
                <span aria-label="Số lượng"><?= (int)$item['so_luong'] ?></span>
                <a href="them_gio_hang.php?action=cap_nhat&amp;ma_sp=<?= urlencode($ma_sp) ?>&amp;so_luong=<?= $item['so_luong'] + 1 ?>" aria-label="Thêm một <?= gd_e($item['ten']) ?>">+</a>
              </div>
            </div>
            <div class="tien">
              <span><?= gd_tien($thanh_tien) ?></span>
              <a class="link-xoa" href="them_gio_hang.php?action=xoa&amp;ma_sp=<?= urlencode($ma_sp) ?>" onclick="return confirm('Bỏ món này khỏi giỏ?')">Bỏ món</a>
            </div>
          </div>
          <?php endforeach; ?>
          <div class="tong-tien">
            <div><span>Tiền hàng</span><span><?= gd_tien($tien_hang) ?></span></div>
            <div><span>Phí giao</span><span><?= gd_tien($phi_giao_hang) ?></span></div>
            <div><span>Tổng thanh toán</span><span><?= gd_tien($tong_thanh_toan) ?></span></div>
          </div>
          <p style="margin-top: var(--s-5)"><a class="link" href="danhmuc.php">Chọn thêm món</a></p>
        </div>
      </section>

      <section class="dat-hang__form" aria-labelledby="giao-h" id="xac-nhan">
        <?php if (!$da_dang_nhap): ?>
        <div class="hop-nd">
          <h2 id="giao-h">Đăng nhập để đặt hàng</h2>
          <p class="muted">Đơn được lưu vào tài khoản để bạn theo dõi trạng thái giao. Giỏ hàng vẫn giữ nguyên sau khi đăng nhập.</p>
          <div class="btn-row" style="margin-top: var(--s-5)"><a class="btn btn--primary" href="dangnhap.php">Đăng nhập để đặt hàng</a><a class="btn btn--secondary" href="dangky.php">Tạo tài khoản</a></div>
        </div>
        <?php else: ?>
        <form class="hop-nd form" action="dathangthanhcong.php" method="post" data-fix="{n} ô cần sửa.">
          <h2 id="giao-h" style="grid-column: 1 / -1; font: var(--display-weight) var(--t-h3)/1.2 var(--font-display)">Thông tin giao hàng</h2>
          <div class="field field--full">
            <label for="nguoi-nhan">Người nhận</label>
            <input id="nguoi-nhan" name="ten_nguoi_nhan" type="text" maxlength="120" autocomplete="name" required value="<?= gd_e($gia_tri_ten) ?>" data-error="Nhập họ tên người nhận.">
          </div>
          <div class="field field--full">
            <label for="so-dien-thoai">Số điện thoại</label>
            <input id="so-dien-thoai" name="so_dien_thoai_nguoi_nhan" type="tel" maxlength="20" autocomplete="tel" required value="<?= gd_e($gia_tri_sdt) ?>" data-error="Nhập số điện thoại, ví dụ 0901234567.">
            <span class="goi-y">0901234567 hoặc +84901234567.</span>
          </div>
          <div class="field field--full">
            <label for="dia-chi">Địa chỉ nhận hàng</label>
            <textarea id="dia-chi" name="dia_chi_giao_hang" rows="3" maxlength="500" autocomplete="street-address" required data-error="Nhập số nhà, đường, phường hoặc xã."><?= gd_e($gia_tri_dia_chi) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="ghi-chu">Ghi chú cho đơn (không bắt buộc)</label>
            <textarea id="ghi-chu" name="ghi_chu_khach_hang" rows="2" maxlength="1000"><?= gd_e($gia_tri_ghi_chu) ?></textarea>
          </div>
          <div class="field field--full">
            <input type="hidden" name="phuong_thuc_thanh_toan" value="thu_khi_nhan">
            <p class="muted" style="margin:0"><strong>Cách trả tiền:</strong> trả tiền khi nhận hàng.</p>
          </div>
          <div class="btn-row"><button class="btn btn--primary" type="submit">Đặt hàng · <?= gd_tien($tong_thanh_toan) ?></button></div>
          <p class="form__status" data-form-status></p>
        </form>
        <?php endif; ?>
      </section>
    </div>
    <?php endif; ?>
  </div></div>
<?php
gd_cuoi();
