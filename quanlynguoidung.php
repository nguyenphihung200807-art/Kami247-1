<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Quản lý người dùng (chỉ quản trị): tìm, lọc, sửa hồ sơ và vai trò, khóa/mở, xóa.
 * Có các chốt an toàn: không tự khóa mình, không khóa hay xóa quản trị viên cuối cùng, không xóa tài khoản đã có đơn.
 */
/**
 * quanlynguoidung.php — Quản lý người dùng (xem, tìm, lọc, sửa hồ sơ/vai trò, khóa/mở, xóa).
 * Chỉ quản trị viên đăng nhập ở quantri_dangnhap.php mới vào được.
 */
ob_start();
require_once __DIR__ . '/includes/quantri_chung.php';
[$db, $admin] = qt_bao_ve();

const ND_MOI_TRANG = 15;
const ND_KHOA_LOC  = ['q', 'vai_tro', 'trang_thai', 'trang'];
$ma_tu_minh = (int)$admin['ma'];

/* ---------- Hàm phụ ---------- */
function nd_lay(mysqli $db, int $ma): ?array
{
    $stmt = $db->prepare(
        "SELECT ma, ten_dang_nhap, ho_ten, gmail, so_dien_thoai, vai_tro, dang_hoat_dong,
                (mat_khau_bam IS NOT NULL) AS co_mat_khau
           FROM nguoi_dung WHERE ma = ? LIMIT 1"
    );
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

/** Còn quản trị viên nào khác (đang hoạt động) ngoài tài khoản $ma không? */
function nd_con_quan_tri_khac(mysqli $db, int $ma): bool
{
    $stmt = $db->prepare("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'quan_tri' AND dang_hoat_dong = 1 AND ma <> ?");
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $n = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    return $n > 0;
}

function nd_so_don(mysqli $db, int $ma): int
{
    $stmt = $db->prepare("SELECT COUNT(*) FROM don_hang WHERE ma_nguoi_dung = ?");
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $n = (int)$stmt->get_result()->fetch_row()[0];
    $stmt->close();
    return $n;
}

$loi_form = [];
$form     = null;
$ma_xem   = 0;

/* ---------- Xử lý thao tác (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qs_quay_lai = qt_loc_quay_lai(ND_KHOA_LOC);
    $quay_lai = 'quanlynguoidung.php' . ($qs_quay_lai !== '' ? '?' . $qs_quay_lai : '');

    if (!qt_csrf_hop_le()) {
        qt_bao('loi', 'Phiên làm việc đã hết hạn, vui lòng thử lại.');
        qt_chuyen($quay_lai);
    }

    $hanh_dong = qt_chuoi($_POST, 'hanh_dong');
    $ma = (int)($_POST['ma'] ?? 0);
    $nd = $ma > 0 ? nd_lay($db, $ma) : null;
    if (!$nd) {
        qt_bao('loi', 'Không tìm thấy tài khoản.');
        qt_chuyen($quay_lai);
    }

    try {
        if ($hanh_dong === 'doi_trang_thai') {
            if ((int)$nd['dang_hoat_dong'] === 1) {
                if ($ma === $ma_tu_minh) {
                    qt_bao('loi', 'Bạn không thể tự khóa tài khoản của chính mình.');
                } elseif ($nd['vai_tro'] === 'quan_tri' && !nd_con_quan_tri_khac($db, $ma)) {
                    qt_bao('loi', 'Đây là quản trị viên hoạt động cuối cùng, không thể khóa.');
                } else {
                    $stmt = $db->prepare("UPDATE nguoi_dung SET dang_hoat_dong = 0 WHERE ma = ?");
                    $stmt->bind_param('i', $ma);
                    $stmt->execute();
                    $stmt->close();
                    qt_bao('ok', 'Đã khóa tài khoản: ' . $nd['ten_dang_nhap']);
                }
            } else {
                if (!(int)$nd['co_mat_khau']) {
                    qt_bao('loi', 'Tài khoản chưa có mật khẩu nên không thể kích hoạt.');
                } else {
                    $stmt = $db->prepare("UPDATE nguoi_dung SET dang_hoat_dong = 1 WHERE ma = ?");
                    $stmt->bind_param('i', $ma);
                    $stmt->execute();
                    $stmt->close();
                    qt_bao('ok', 'Đã mở khóa tài khoản: ' . $nd['ten_dang_nhap']);
                }
            }
            qt_chuyen($quay_lai);
        }

        if ($hanh_dong === 'xoa') {
            $so_don = nd_so_don($db, $ma);
            if ($ma === $ma_tu_minh) {
                qt_bao('loi', 'Bạn không thể xóa tài khoản của chính mình.');
            } elseif ($so_don > 0) {
                qt_bao('loi', 'Tài khoản đã có ' . $so_don . ' đơn hàng nên không xóa được. Hãy dùng "Khóa" để giữ lịch sử mua hàng.');
            } elseif ($nd['vai_tro'] === 'quan_tri' && (int)$nd['dang_hoat_dong'] === 1 && !nd_con_quan_tri_khac($db, $ma)) {
                qt_bao('loi', 'Đây là quản trị viên hoạt động cuối cùng, không thể xóa.');
            } else {
                $stmt = $db->prepare("DELETE FROM nguoi_dung WHERE ma = ?");
                $stmt->bind_param('i', $ma);
                $stmt->execute();
                $stmt->close();
                qt_bao('ok', 'Đã xóa tài khoản: ' . $nd['ten_dang_nhap']);
            }
            qt_chuyen($quay_lai);
        }

        if ($hanh_dong === 'luu') {
            $ma_xem = $ma;
            $form = [
                'ho_ten'        => qt_chuoi($_POST, 'ho_ten'),
                'gmail'         => strtolower(qt_chuoi($_POST, 'gmail')),
                'so_dien_thoai' => qt_chuoi($_POST, 'so_dien_thoai'),
                'vai_tro'       => qt_chuoi($_POST, 'vai_tro'),
            ];
            if (mb_strlen($form['ho_ten'], 'UTF-8') > 120) {
                $loi_form[] = 'Họ tên tối đa 120 ký tự.';
            }
            if (!filter_var($form['gmail'], FILTER_VALIDATE_EMAIL) || strlen($form['gmail']) > 254) {
                $loi_form[] = 'Email không hợp lệ.';
            }
            if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $form['so_dien_thoai'])) {
                $loi_form[] = 'Số điện thoại phải theo định dạng quốc tế, ví dụ +84912345678.';
            }
            if (!in_array($form['vai_tro'], ['khach_hang', 'quan_tri'], true)) {
                $loi_form[] = 'Vai trò không hợp lệ.';
            } elseif ($form['vai_tro'] !== $nd['vai_tro']) {
                if ($ma === $ma_tu_minh) {
                    $loi_form[] = 'Bạn không thể tự đổi vai trò của chính mình.';
                } elseif ($nd['vai_tro'] === 'quan_tri' && (int)$nd['dang_hoat_dong'] === 1 && !nd_con_quan_tri_khac($db, $ma)) {
                    $loi_form[] = 'Đây là quản trị viên hoạt động cuối cùng, không thể hạ quyền.';
                }
            }

            if (!$loi_form) {
                $ho_ten = $form['ho_ten'] === '' ? null : $form['ho_ten'];
                try {
                    $stmt = $db->prepare("UPDATE nguoi_dung SET ho_ten = ?, gmail = ?, so_dien_thoai = ?, vai_tro = ? WHERE ma = ?");
                    $stmt->bind_param('ssssi', $ho_ten, $form['gmail'], $form['so_dien_thoai'], $form['vai_tro'], $ma);
                    $stmt->execute();
                    $stmt->close();
                    qt_bao('ok', 'Đã lưu hồ sơ: ' . $nd['ten_dang_nhap']);
                    qt_chuyen('quanlynguoidung.php?xem=' . $ma);
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) {
                        $loi_form[] = (strpos($e->getMessage(), 'duy_nhat_nguoi_dung_2') !== false)
                            ? 'Email này đã được tài khoản khác sử dụng.'
                            : 'Số điện thoại này đã được tài khoản khác sử dụng.';
                    } else {
                        throw $e;
                    }
                }
            }
            // Có lỗi: hiển thị lại trang chi tiết kèm dữ liệu vừa nhập.
        }
    } catch (mysqli_sql_exception $e) {
        error_log('KAMI247 quan ly nguoi dung: ' . $e->getMessage());
        qt_bao('loi', 'Lỗi hệ thống, thao tác chưa được thực hiện.');
        qt_chuyen($quay_lai);
    }
}

/* ---------- Chi tiết một tài khoản (GET ?xem=) ---------- */
if ($ma_xem === 0) {
    $ma_xem = (int)qt_chuoi($_GET, 'xem');
}
$chi_tiet = null;
if ($ma_xem > 0) {
    $chi_tiet = nd_lay($db, $ma_xem);
    if (!$chi_tiet) {
        qt_bao('loi', 'Không tìm thấy tài khoản.');
        qt_chuyen('quanlynguoidung.php');
    }
    if ($form === null) {
        $form = [
            'ho_ten'        => (string)$chi_tiet['ho_ten'],
            'gmail'         => (string)$chi_tiet['gmail'],
            'so_dien_thoai' => (string)$chi_tiet['so_dien_thoai'],
            'vai_tro'       => $chi_tiet['vai_tro'],
        ];
    }
    $stmt = $db->prepare(
        "SELECT ma, ma_don_hang, trang_thai, trang_thai_thanh_toan, tong_thanh_toan, thoi_diem_dat_hang
           FROM don_hang WHERE ma_nguoi_dung = ? ORDER BY ma DESC LIMIT 10"
    );
    $stmt->bind_param('i', $ma_xem);
    $stmt->execute();
    $don_gan_day = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    $so_don_tk = nd_so_don($db, $ma_xem);
}

/* ---------- Danh sách + bộ lọc ---------- */
$loc = qt_loc_tu_get(['q', 'vai_tro', 'trang_thai']);
$q = $loc['q'] ?? '';
$loc_vt = $loc['vai_tro'] ?? '';
if (!in_array($loc_vt, ['', 'khach_hang', 'quan_tri'], true)) {
    $loc_vt = '';
    unset($loc['vai_tro']);
}
$loc_tt = $loc['trang_thai'] ?? '';
if (!in_array($loc_tt, ['', '1', '0'], true)) {
    $loc_tt = '';
    unset($loc['trang_thai']);
}
$trang = max(1, (int)qt_chuoi($_GET, 'trang'));

$dieu_kien = ['1 = 1'];
$kieu = '';
$tham_so = [];
if ($q !== '') {
    $dieu_kien[] = '(n.ten_dang_nhap LIKE ? OR n.ho_ten LIKE ? OR n.gmail LIKE ? OR n.so_dien_thoai LIKE ? OR n.so_dien_thoai LIKE ?)';
    $kieu .= 'sssss';
    $like = qt_like($q);
    array_push($tham_so, $like, $like, $like, $like, qt_like(qt_sdt_de_tim($q)));
}
if ($loc_vt !== '') {
    $dieu_kien[] = 'n.vai_tro = ?';
    $kieu .= 's';
    $tham_so[] = $loc_vt;
}
if ($loc_tt !== '') {
    $dieu_kien[] = 'n.dang_hoat_dong = ?';
    $kieu .= 'i';
    $tham_so[] = (int)$loc_tt;
}
$where = implode(' AND ', $dieu_kien);

$stmt = $db->prepare("SELECT COUNT(*) FROM nguoi_dung n WHERE $where");
if ($kieu !== '') {
    $stmt->bind_param($kieu, ...$tham_so);
}
$stmt->execute();
$tong_loc = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

$so_trang = max(1, (int)ceil($tong_loc / ND_MOI_TRANG));
$trang = min($trang, $so_trang);
$offset = ($trang - 1) * ND_MOI_TRANG;

$stmt = $db->prepare(
    "SELECT n.ma, n.ten_dang_nhap, n.ho_ten, n.gmail, n.so_dien_thoai, n.vai_tro, n.dang_hoat_dong,
            (SELECT COUNT(*) FROM don_hang d WHERE d.ma_nguoi_dung = n.ma) AS so_don
       FROM nguoi_dung n WHERE $where ORDER BY n.ma DESC LIMIT ? OFFSET ?"
);
$tham_so_ds = array_merge($tham_so, [ND_MOI_TRANG, $offset]);
$stmt->bind_param($kieu . 'ii', ...$tham_so_ds);
$stmt->execute();
$nguoi_dung = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$thong_ke = $db->query(
    "SELECT COUNT(*) AS tong, COALESCE(SUM(vai_tro = 'quan_tri'), 0) AS quan_tri,
            COALESCE(SUM(vai_tro = 'khach_hang'), 0) AS khach, COALESCE(SUM(dang_hoat_dong = 0), 0) AS khoa
       FROM nguoi_dung"
)->fetch_assoc();

$loc_va_trang = $loc + ($trang > 1 ? ['trang' => (string)$trang] : []);
$quay_lai_hien_tai = http_build_query($loc_va_trang);

/* ---------- Hiển thị ---------- */
qt_dau_trang('Quản lý người dùng', 'Xem hồ sơ, vai trò và trạng thái tài khoản; khóa, mở khóa hoặc xóa tài khoản.', 'nguoi-dung', $admin);
?>
        <div class="thong-ke">
          <div class="o-thong-ke"><p>Tổng tài khoản</p><strong><?= (int)$thong_ke['tong'] ?></strong></div>
          <div class="o-thong-ke"><p>Khách hàng</p><strong><?= (int)$thong_ke['khach'] ?></strong></div>
          <div class="o-thong-ke"><p>Quản trị viên</p><strong><?= (int)$thong_ke['quan_tri'] ?></strong></div>
          <div class="o-thong-ke"><p>Đã khóa / chưa kích hoạt</p><strong><?= (int)$thong_ke['khoa'] ?></strong></div>
          <div class="ngat-dong"></div>
        </div>

<?php if ($chi_tiet): ?>
        <div class="hop" id="chi-tiet-nguoi-dung">
          <p class="dong-nho">TÀI KHOẢN #<?= (int)$chi_tiet['ma'] ?></p>
          <h2><?= qt_e($chi_tiet['ten_dang_nhap']) ?>
            <?= $chi_tiet['vai_tro'] === 'quan_tri' ? qt_nhan('quan_tri', 'Quản trị viên') : '' ?>
            <?= (int)$chi_tiet['dang_hoat_dong'] === 1 ? qt_nhan('hoat_dong', 'Đang hoạt động') : qt_nhan('khoa', 'Đã khóa') ?></h2>
          <?php qt_in_loi_form($loi_form); ?>
          <div class="cap-thong-tin">
            <p><strong>Số đơn hàng:</strong> <?= (int)$so_don_tk ?></p>
          </div>
          <form action="quanlynguoidung.php" method="post">
            <?= qt_csrf_input() ?>
            <input type="hidden" name="hanh_dong" value="luu">
            <input type="hidden" name="ma" value="<?= (int)$chi_tiet['ma'] ?>">
            <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">
            <div class="truong">
              <label for="nd-ten-dang-nhap">Tên đăng nhập (không sửa được)</label>
              <input class="o-nhap" id="nd-ten-dang-nhap" type="text" value="<?= qt_e($chi_tiet['ten_dang_nhap']) ?>" readonly>
            </div>
            <div class="truong">
              <label for="nd-ho-ten">Họ tên</label>
              <input class="o-nhap" id="nd-ho-ten" name="ho_ten" type="text" maxlength="120" autocomplete="off" value="<?= qt_e($form['ho_ten']) ?>">
            </div>
            <div class="truong">
              <label for="nd-gmail">Email</label>
              <input class="o-nhap" id="nd-gmail" name="gmail" type="text" maxlength="254" autocomplete="off" required value="<?= qt_e($form['gmail']) ?>">
            </div>
            <div class="truong">
              <label for="nd-sdt">Số điện thoại</label>
              <input class="o-nhap" id="nd-sdt" name="so_dien_thoai" type="text" maxlength="16" autocomplete="off" required value="<?= qt_e($form['so_dien_thoai']) ?>" placeholder="+84901234567">
              <p class="ghi-chu-nho">Định dạng quốc tế, ví dụ +84901234567.</p>
            </div>
            <div class="truong">
              <label for="nd-vai-tro">Vai trò</label>
              <select id="nd-vai-tro" name="vai_tro"<?= (int)$chi_tiet['ma'] === $ma_tu_minh ? ' disabled' : '' ?>>
                <option value="khach_hang"<?= $form['vai_tro'] === 'khach_hang' ? ' selected' : '' ?>>Khách hàng</option>
                <option value="quan_tri"<?= $form['vai_tro'] === 'quan_tri' ? ' selected' : '' ?>>Quản trị viên</option>
              </select>
              <?php if ((int)$chi_tiet['ma'] === $ma_tu_minh): ?>
                <input type="hidden" name="vai_tro" value="<?= qt_e($chi_tiet['vai_tro']) ?>">
                <p class="ghi-chu-nho">Đây là tài khoản của bạn nên không đổi được vai trò.</p>
              <?php else: ?>
                <p class="ghi-chu-nho">Quản trị viên đăng nhập tại trang <a href="quantri_dangnhap.php">Đăng nhập quản trị</a>, không đăng nhập ở trang khách hàng.</p>
              <?php endif; ?>
            </div>
            <button class="nut" type="submit">Lưu hồ sơ</button>
            <a class="nut-phu" href="quanlynguoidung.php<?= $quay_lai_hien_tai !== '' ? '?' . qt_e($quay_lai_hien_tai) : '' ?>">Đóng</a>
          </form>

          <h2 style="margin-top:28px">Đơn hàng gần đây</h2>
          <?php if (!$don_gan_day): ?>
            <p>Tài khoản này chưa có đơn hàng.</p>
          <?php else: ?>
          <div class="cuon-bang">
            <table>
              <thead><tr><th>Mã đơn</th><th>Ngày đặt</th><th>Trạng thái</th><th>Thanh toán</th><th>Tổng tiền</th><th></th></tr></thead>
              <tbody>
              <?php foreach ($don_gan_day as $d): ?>
                <tr>
                  <td><?= qt_e($d['ma_don_hang']) ?></td>
                  <td><?= qt_e(qt_ngay($d['thoi_diem_dat_hang'])) ?></td>
                  <td><?= qt_nhan_don($d['trang_thai']) ?></td>
                  <td><?= qt_nhan_thanh_toan($d['trang_thai_thanh_toan']) ?></td>
                  <td class="tien"><?= qt_tien($d['tong_thanh_toan']) ?></td>
                  <td><a href="quanlydonhang.php?xem=<?= (int)$d['ma'] ?>">Xem đơn</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>
<?php endif; ?>

        <div class="hop" id="danh-sach-nguoi-dung">
          <h2>Danh sách người dùng</h2>
          <form class="bo-loc-qt" method="get" action="quanlynguoidung.php">
            <div class="o-loc rong">
              <label for="loc-q">Tìm theo tên đăng nhập, họ tên, email, điện thoại</label>
              <input class="o-nhap" id="loc-q" name="q" type="text" maxlength="100" value="<?= qt_e($q) ?>">
            </div>
            <div class="o-loc">
              <label for="loc-vt">Vai trò</label>
              <select id="loc-vt" name="vai_tro">
                <option value="">Tất cả</option>
                <option value="khach_hang"<?= $loc_vt === 'khach_hang' ? ' selected' : '' ?>>Khách hàng</option>
                <option value="quan_tri"<?= $loc_vt === 'quan_tri' ? ' selected' : '' ?>>Quản trị viên</option>
              </select>
            </div>
            <div class="o-loc">
              <label for="loc-tt">Trạng thái</label>
              <select id="loc-tt" name="trang_thai">
                <option value="">Tất cả</option>
                <option value="1"<?= $loc_tt === '1' ? ' selected' : '' ?>>Đang hoạt động</option>
                <option value="0"<?= $loc_tt === '0' ? ' selected' : '' ?>>Đã khóa / chưa kích hoạt</option>
              </select>
            </div>
            <button class="nut" type="submit">Lọc</button>
            <a class="nut-phu" href="quanlynguoidung.php">Xóa lọc</a>
          </form>

          <div class="cuon-bang">
            <table>
              <caption><?= $tong_loc ?> tài khoản<?= ($q !== '' || $loc_vt !== '' || $loc_tt !== '') ? ' khớp bộ lọc' : '' ?> · trang <?= $trang ?>/<?= $so_trang ?></caption>
              <thead>
                <tr><th>Mã</th><th>Tên đăng nhập</th><th>Họ tên</th><th>Email</th><th>Điện thoại</th><th>Vai trò</th><th>Trạng thái</th><th>Đơn</th><th>Thao tác</th></tr>
              </thead>
              <tbody>
              <?php if (!$nguoi_dung): ?>
                <tr><td colspan="9">Không có tài khoản nào phù hợp.</td></tr>
              <?php endif; ?>
              <?php foreach ($nguoi_dung as $n): ?>
                <tr>
                  <td><?= (int)$n['ma'] ?></td>
                  <td><?= qt_e($n['ten_dang_nhap']) ?><?= (int)$n['ma'] === $ma_tu_minh ? ' <small>(bạn)</small>' : '' ?></td>
                  <td><?= qt_e($n['ho_ten'] ?? '—') ?></td>
                  <td><?= qt_e($n['gmail']) ?></td>
                  <td><?= qt_e($n['so_dien_thoai']) ?></td>
                  <td><?= $n['vai_tro'] === 'quan_tri' ? qt_nhan('quan_tri', 'Quản trị') : qt_nhan('hoat_dong', 'Khách hàng') ?></td>
                  <td><?= (int)$n['dang_hoat_dong'] === 1 ? qt_nhan('hoat_dong', 'Hoạt động') : qt_nhan('khoa', 'Đã khóa') ?></td>
                  <td><?= (int)$n['so_don'] ?></td>
                  <td class="hanh-dong-qt">
                    <a class="nut-nho" href="quanlynguoidung.php?<?= qt_e(http_build_query($loc_va_trang + ['xem' => (string)(int)$n['ma']])) ?>#chi-tiet-nguoi-dung">Xem / sửa</a>
                    <?php if ((int)$n['ma'] !== $ma_tu_minh): ?>
                    <form method="post" action="quanlynguoidung.php">
                      <?= qt_csrf_input() ?>
                      <input type="hidden" name="hanh_dong" value="doi_trang_thai">
                      <input type="hidden" name="ma" value="<?= (int)$n['ma'] ?>">
                      <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">
                      <button class="nut-nho" type="submit"><?= (int)$n['dang_hoat_dong'] === 1 ? 'Khóa' : 'Mở khóa' ?></button>
                    </form>
                    <form method="post" action="quanlynguoidung.php" onsubmit="return confirm('Xóa vĩnh viễn tài khoản này? Chỉ xóa được tài khoản chưa có đơn hàng.');">
                      <?= qt_csrf_input() ?>
                      <input type="hidden" name="hanh_dong" value="xoa">
                      <input type="hidden" name="ma" value="<?= (int)$n['ma'] ?>">
                      <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">
                      <button class="nut-nho nguy-hiem" type="submit">Xóa</button>
                    </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= qt_phan_trang($tong_loc, $trang, ND_MOI_TRANG, 'quanlynguoidung.php', $loc) ?>
        </div>
<?php
qt_chan_trang();
