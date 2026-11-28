<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Quản lý đơn hàng (chỉ quản trị): thống kê, tìm, lọc, xem chi tiết ?xem=<mã>, cập nhật trạng thái.
 * Cập nhật chạy trong giao dịch với SELECT ... FOR UPDATE để khóa dòng đơn. Chỉ chuyển tiến theo thứ tự,
 * hủy phải có lý do, đã giao và đã hủy là trạng thái cuối. Các mốc thời gian do hệ thống ghi.
 */
/**
 * quanlydonhang.php — Quản lý đơn hàng (xem, tìm, lọc, xem chi tiết, đổi trạng thái, thanh toán, ghi chú).
 * Chỉ quản trị viên đăng nhập ở quantri_dangnhap.php mới vào được.
 *
 * Quy tắc trạng thái (khớp các ràng buộc CHECK của bảng don_hang):
 *   - Chỉ chuyển tiến: chờ xác nhận -> đã xác nhận -> đang đóng gói -> đang giao -> đã giao.
 *   - Hủy được từ mọi bước trước "đã giao", bắt buộc có lý do. "Đã giao" và "Đã hủy" là trạng thái cuối.
 *   - Các mốc thời gian (giao thành công, hủy, thanh toán) do hệ thống tự ghi.
 */
ob_start();
require_once __DIR__ . '/includes/quantri_chung.php';
[$db, $admin] = qt_bao_ve();

const DH_MOI_TRANG = 15;
const DH_KHOA_LOC  = ['q', 'trang_thai', 'thanh_toan', 'trang'];
$thu_tu_trang_thai = array_keys(QT_TRANG_THAI_DON);

/* ---------- Hàm phụ ---------- */
function dh_lay(mysqli $db, int $ma): ?array
{
    $stmt = $db->prepare(
        "SELECT d.*, n.ten_dang_nhap, n.ho_ten AS ho_ten_khach, n.gmail,
                g.ten_nguoi_nhan, g.so_dien_thoai_nguoi_nhan, g.dia_chi_giao_hang
           FROM don_hang d
           JOIN nguoi_dung n ON n.ma = d.ma_nguoi_dung
           LEFT JOIN thong_tin_giao_hang g ON g.ma_don = d.ma
          WHERE d.ma = ? LIMIT 1"
    );
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

/* ---------- Xử lý thao tác (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qs_quay_lai = qt_loc_quay_lai(DH_KHOA_LOC);
    $ma = (int)($_POST['ma'] ?? 0);
    $ve_chi_tiet = 'quanlydonhang.php?' . http_build_query(array_merge(
        $qs_quay_lai !== '' ? (function () use ($qs_quay_lai) { parse_str($qs_quay_lai, $m); return $m; })() : [],
        ['xem' => (string)$ma]
    ));
    $ve_danh_sach = 'quanlydonhang.php' . ($qs_quay_lai !== '' ? '?' . $qs_quay_lai : '');

    if (!qt_csrf_hop_le()) {
        qt_bao('loi', 'Phiên làm việc đã hết hạn, vui lòng thử lại.');
        qt_chuyen($ve_danh_sach);
    }
    if (qt_chuoi($_POST, 'hanh_dong') !== 'cap_nhat') {
        qt_chuyen($ve_danh_sach);
    }

    $moi     = qt_chuoi($_POST, 'trang_thai');
    $tt_moi  = qt_chuoi($_POST, 'trang_thai_thanh_toan');
    $ghi_chu = qt_chuoi($_POST, 'ghi_chu_quan_tri');
    $ly_do   = qt_chuoi($_POST, 'ly_do_huy');

    try {
        if (!isset(QT_TRANG_THAI_DON[$moi]) || !isset(QT_TRANG_THAI_TT[$tt_moi])) {
            throw new LoiNhapLieu('Trạng thái không hợp lệ.');
        }
        if (mb_strlen($ghi_chu, 'UTF-8') > 1000) {
            throw new LoiNhapLieu('Ghi chú xử lý tối đa 1000 ký tự.');
        }
        if (mb_strlen($ly_do, 'UTF-8') > 500) {
            throw new LoiNhapLieu('Lý do hủy tối đa 500 ký tự.');
        }

        $db->begin_transaction();
        try {
            $stmt = $db->prepare(
                "SELECT ma_don_hang, trang_thai, phuong_thuc_thanh_toan, ly_do_huy
                   FROM don_hang WHERE ma = ? FOR UPDATE"
            );
            $stmt->bind_param('i', $ma);
            $stmt->execute();
            $cu = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$cu) {
                throw new LoiNhapLieu('Không tìm thấy đơn hàng.');
            }

            $doi = ($moi !== $cu['trang_thai']);
            if ($doi) {
                if (in_array($cu['trang_thai'], ['da_giao', 'da_huy'], true)) {
                    throw new LoiNhapLieu('Đơn đã ở trạng thái cuối (' . QT_TRANG_THAI_DON[$cu['trang_thai']] . '), không đổi được trạng thái nữa.');
                }
                if ($moi === 'da_huy') {
                    if ($ly_do === '') {
                        throw new LoiNhapLieu('Cần nhập lý do khi hủy đơn.');
                    }
                } elseif (array_search($moi, $thu_tu_trang_thai, true) <= array_search($cu['trang_thai'], $thu_tu_trang_thai, true)) {
                    throw new LoiNhapLieu('Chỉ chuyển tiến trạng thái, không lùi lại. Nếu muốn dừng đơn, hãy chọn "Đã hủy".');
                }
            }

            $ly_do_luu = null;
            if ($moi === 'da_huy') {
                $ly_do_luu = $doi ? $ly_do : (string)$cu['ly_do_huy'];
            }

            // Giao thành công đơn thu tiền khi nhận: tự ghi nhận đã thanh toán.
            $tu_thanh_toan = false;
            if ($doi && $moi === 'da_giao' && $cu['phuong_thuc_thanh_toan'] === 'thu_khi_nhan' && $tt_moi === 'chua_thanh_toan') {
                $tt_moi = 'da_thanh_toan';
                $tu_thanh_toan = true;
            }
            $ghi_chu_luu = $ghi_chu === '' ? null : $ghi_chu;

            $stmt = $db->prepare(
                "UPDATE don_hang SET
                    trang_thai = ?,
                    ghi_chu_quan_tri = ?,
                    trang_thai_thanh_toan = ?,
                    thoi_diem_thanh_toan = CASE WHEN ? = 'chua_thanh_toan' THEN NULL
                                                ELSE COALESCE(thoi_diem_thanh_toan, NOW(6)) END,
                    thoi_diem_giao_thanh_cong = CASE WHEN ? = 'da_giao'
                                                     THEN COALESCE(thoi_diem_giao_thanh_cong, NOW(6)) ELSE NULL END,
                    thoi_diem_huy = CASE WHEN ? = 'da_huy'
                                         THEN COALESCE(thoi_diem_huy, NOW(6)) ELSE NULL END,
                    ly_do_huy = ?
                  WHERE ma = ?"
            );
            $stmt->bind_param('sssssssi', $moi, $ghi_chu_luu, $tt_moi, $tt_moi, $moi, $moi, $ly_do_luu, $ma);
            $stmt->execute();
            $stmt->close();
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }

        $thong_bao = 'Đã cập nhật đơn ' . $cu['ma_don_hang'] . ': ' . QT_TRANG_THAI_DON[$moi] . ' · ' . QT_TRANG_THAI_TT[$tt_moi] . '.';
        if ($tu_thanh_toan) {
            $thong_bao .= ' (Đơn thu tiền khi nhận hàng nên đã tự ghi nhận đã thanh toán.)';
        }
        qt_bao('ok', $thong_bao);
    } catch (LoiNhapLieu $e) {
        qt_bao('loi', $e->getMessage());
    } catch (mysqli_sql_exception $e) {
        error_log('KAMI247 cap nhat don hang: ' . $e->getMessage());
        qt_bao('loi', 'Lỗi hệ thống, đơn hàng chưa được cập nhật.');
    }
    qt_chuyen($ve_chi_tiet);
}

/* ---------- Chi tiết một đơn (GET ?xem=) ---------- */
$don = null;
$dong_hang = [];
$ma_xem = (int)qt_chuoi($_GET, 'xem');
if ($ma_xem > 0) {
    $don = dh_lay($db, $ma_xem);
    if (!$don) {
        qt_bao('loi', 'Không tìm thấy đơn hàng.');
        qt_chuyen('quanlydonhang.php');
    }
    $stmt = $db->prepare("SELECT * FROM chi_tiet_don_hang WHERE ma_don = ? ORDER BY ma");
    $stmt->bind_param('i', $ma_xem);
    $stmt->execute();
    $dong_hang = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

/* ---------- Danh sách + bộ lọc ---------- */
$loc = qt_loc_tu_get(['q', 'trang_thai', 'thanh_toan']);
$q = $loc['q'] ?? '';
$loc_tt = $loc['trang_thai'] ?? '';
if ($loc_tt !== '' && !isset(QT_TRANG_THAI_DON[$loc_tt])) {
    $loc_tt = '';
    unset($loc['trang_thai']);
}
$loc_thanh_toan = $loc['thanh_toan'] ?? '';
if ($loc_thanh_toan !== '' && !isset(QT_TRANG_THAI_TT[$loc_thanh_toan])) {
    $loc_thanh_toan = '';
    unset($loc['thanh_toan']);
}
$trang = max(1, (int)qt_chuoi($_GET, 'trang'));

$dieu_kien = ['1 = 1'];
$kieu = '';
$tham_so = [];
if ($q !== '') {
    $dieu_kien[] = '(d.ma_don_hang LIKE ? OR n.ten_dang_nhap LIKE ? OR g.ten_nguoi_nhan LIKE ?
                     OR g.so_dien_thoai_nguoi_nhan LIKE ? OR g.so_dien_thoai_nguoi_nhan LIKE ?)';
    $kieu .= 'sssss';
    $like = qt_like($q);
    array_push($tham_so, $like, $like, $like, $like, qt_like(qt_sdt_de_tim($q)));
}
if ($loc_tt !== '') {
    $dieu_kien[] = 'd.trang_thai = ?';
    $kieu .= 's';
    $tham_so[] = $loc_tt;
}
if ($loc_thanh_toan !== '') {
    $dieu_kien[] = 'd.trang_thai_thanh_toan = ?';
    $kieu .= 's';
    $tham_so[] = $loc_thanh_toan;
}
$where = implode(' AND ', $dieu_kien);
$tu_khoa_bang = "FROM don_hang d JOIN nguoi_dung n ON n.ma = d.ma_nguoi_dung
                 LEFT JOIN thong_tin_giao_hang g ON g.ma_don = d.ma";

$stmt = $db->prepare("SELECT COUNT(*) $tu_khoa_bang WHERE $where");
if ($kieu !== '') {
    $stmt->bind_param($kieu, ...$tham_so);
}
$stmt->execute();
$tong_loc = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

$so_trang = max(1, (int)ceil($tong_loc / DH_MOI_TRANG));
$trang = min($trang, $so_trang);
$offset = ($trang - 1) * DH_MOI_TRANG;

$stmt = $db->prepare(
    "SELECT d.ma, d.ma_don_hang, d.trang_thai, d.trang_thai_thanh_toan, d.tong_thanh_toan, d.thoi_diem_dat_hang,
            n.ten_dang_nhap, g.ten_nguoi_nhan
       $tu_khoa_bang WHERE $where ORDER BY d.ma DESC LIMIT ? OFFSET ?"
);
$tham_so_ds = array_merge($tham_so, [DH_MOI_TRANG, $offset]);
$stmt->bind_param($kieu . 'ii', ...$tham_so_ds);
$stmt->execute();
$don_hang = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$thong_ke = $db->query(
    "SELECT COUNT(*) AS tong,
            COALESCE(SUM(trang_thai = 'cho_xac_nhan'), 0) AS cho,
            COALESCE(SUM(trang_thai = 'dang_giao'), 0) AS dang_giao,
            COALESCE(SUM(CASE WHEN trang_thai = 'da_giao' THEN tong_thanh_toan END), 0) AS doanh_thu
       FROM don_hang"
)->fetch_assoc();

$loc_va_trang = $loc + ($trang > 1 ? ['trang' => (string)$trang] : []);
$quay_lai_hien_tai = http_build_query($loc_va_trang);

/* ---------- Hiển thị ---------- */
qt_dau_trang('Quản lý đơn hàng', 'Xem chi tiết đơn, cập nhật trạng thái xử lý và thanh toán.', 'don-hang', $admin);
?>
        <div class="thong-ke">
          <div class="o-thong-ke"><p>Tổng số đơn</p><strong><?= (int)$thong_ke['tong'] ?></strong></div>
          <div class="o-thong-ke"><p>Chờ xác nhận</p><strong><?= (int)$thong_ke['cho'] ?></strong></div>
          <div class="o-thong-ke"><p>Đang giao</p><strong><?= (int)$thong_ke['dang_giao'] ?></strong></div>
          <div class="o-thong-ke"><p>Doanh thu (đơn đã giao)</p><strong><?= qt_tien($thong_ke['doanh_thu']) ?></strong></div>
          <div class="ngat-dong"></div>
        </div>

<?php if ($don): ?>
<?php
    $trang_thai_cuoi = in_array($don['trang_thai'], ['da_giao', 'da_huy'], true);
    $vi_tri_hien_tai = array_search($don['trang_thai'], $thu_tu_trang_thai, true);
    $tien_hang_xem = (float)$don['tien_hang'];
?>
        <div class="hop chi-tiet-don" id="chi-tiet-don">
          <p class="dong-nho">CHI TIẾT ĐƠN HÀNG</p>
          <h2><?= qt_e($don['ma_don_hang']) ?></h2>
          <p><?= qt_e(qt_ngay($don['thoi_diem_dat_hang'])) ?> · <?= qt_nhan_don($don['trang_thai']) ?> · <?= qt_nhan_thanh_toan($don['trang_thai_thanh_toan']) ?></p>

          <div class="cap-thong-tin">
            <p><strong>Khách hàng:</strong> <a href="quanlynguoidung.php?xem=<?= (int)$don['ma_nguoi_dung'] ?>"><?= qt_e($don['ten_dang_nhap']) ?></a><?= $don['ho_ten_khach'] ? ' (' . qt_e($don['ho_ten_khach']) . ')' : '' ?></p>
            <p><strong>Người nhận:</strong> <?= qt_e($don['ten_nguoi_nhan'] ?? '— chưa có thông tin —') ?></p>
            <p><strong>Điện thoại nhận hàng:</strong> <?= qt_e($don['so_dien_thoai_nguoi_nhan'] ?? '—') ?></p>
            <p><strong>Địa chỉ giao:</strong> <?= qt_e($don['dia_chi_giao_hang'] ?? '—') ?></p>
            <p><strong>Phương thức thanh toán:</strong> <?= qt_e(QT_PHUONG_THUC[$don['phuong_thuc_thanh_toan']] ?? $don['phuong_thuc_thanh_toan']) ?></p>
            <p><strong>Ghi chú của khách:</strong> <?= qt_e($don['ghi_chu_khach_hang'] ?? '—') ?></p>
            <p><strong>Thời điểm thanh toán:</strong> <?= qt_e(qt_ngay($don['thoi_diem_thanh_toan'])) ?></p>
            <p><strong>Giao thành công lúc:</strong> <?= qt_e(qt_ngay($don['thoi_diem_giao_thanh_cong'])) ?></p>
            <?php if ($don['trang_thai'] === 'da_huy'): ?>
              <p><strong>Hủy lúc:</strong> <?= qt_e(qt_ngay($don['thoi_diem_huy'])) ?></p>
              <p><strong>Lý do hủy:</strong> <?= qt_e($don['ly_do_huy']) ?></p>
            <?php endif; ?>
          </div>

          <h2 style="margin-top:22px">Sản phẩm trong đơn</h2>
          <div class="cuon-bang">
            <table>
              <thead><tr><th>Sản phẩm</th><th>Đơn giá</th><th>Số lượng</th><th>Thành tiền</th></tr></thead>
              <tbody>
              <?php if (!$dong_hang): ?>
                <tr><td colspan="4">Đơn này chưa có dòng sản phẩm nào.</td></tr>
              <?php endif; ?>
              <?php foreach ($dong_hang as $c): ?>
                <tr>
                  <td>
                    <div class="san-pham-bang"><img src="<?= qt_e($c['duong_dan_anh'] ?: 'assets/anh-web/mi-nuoc.jpg') ?>" alt="">
                      <div><strong><?= qt_e($c['ten_san_pham_luc_dat']) ?></strong><small><?= qt_e($c['ma_hang_luc_dat']) ?><?= $c['quy_cach'] ? ' · ' . qt_e($c['quy_cach']) : '' ?></small></div>
                      <div class="ngat-dong"></div>
                    </div>
                  </td>
                  <td class="tien"><?= qt_tien($c['don_gia']) ?></td>
                  <td><?= (int)$c['so_luong'] ?></td>
                  <td class="tien"><?= qt_tien($c['thanh_tien']) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="dong-tien">Tiền hàng <strong><?= qt_tien($don['tien_hang']) ?></strong></p>
          <p class="dong-tien">Phí giao hàng <strong><?= qt_tien($don['phi_giao_hang']) ?></strong></p>
          <?php if ((float)$don['tien_giam_gia'] > 0): ?>
            <p class="dong-tien">Giảm giá <strong>−<?= qt_tien($don['tien_giam_gia']) ?></strong></p>
          <?php endif; ?>
          <p class="dong-tien tong-tien">Tổng thanh toán <strong><?= qt_tien($don['tong_thanh_toan']) ?></strong></p>
        </div>

        <div class="hop" id="cap-nhat-don">
          <h2>Cập nhật đơn hàng</h2>
          <form action="quanlydonhang.php" method="post">
            <?= qt_csrf_input() ?>
            <input type="hidden" name="hanh_dong" value="cap_nhat">
            <input type="hidden" name="ma" value="<?= (int)$don['ma'] ?>">
            <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">
            <div class="truong">
              <label for="dh-trang-thai">Trạng thái đơn</label>
              <select id="dh-trang-thai" name="trang_thai"<?= $trang_thai_cuoi ? ' disabled' : '' ?>>
                <?php foreach (QT_TRANG_THAI_DON as $khoa => $nhan): ?>
                  <?php
                    $vi_tri = array_search($khoa, $thu_tu_trang_thai, true);
                    $duoc_chon = ($khoa === $don['trang_thai']) || (!$trang_thai_cuoi && ($vi_tri > $vi_tri_hien_tai || $khoa === 'da_huy'));
                    if (!$duoc_chon) { continue; }
                  ?>
                  <option value="<?= qt_e($khoa) ?>"<?= $khoa === $don['trang_thai'] ? ' selected' : '' ?>><?= qt_e($nhan) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($trang_thai_cuoi): ?>
                <input type="hidden" name="trang_thai" value="<?= qt_e($don['trang_thai']) ?>">
                <p class="ghi-chu-nho">Đơn đã ở trạng thái cuối nên không đổi được trạng thái. Bạn vẫn sửa được thanh toán và ghi chú.</p>
              <?php else: ?>
                <p class="ghi-chu-nho">Chỉ chuyển tiến, hoặc hủy đơn. Thời điểm giao thành công / hủy do hệ thống tự ghi.</p>
              <?php endif; ?>
            </div>
            <?php if (!$trang_thai_cuoi): ?>
            <div class="truong">
              <label for="dh-ly-do-huy">Lý do hủy (bắt buộc khi chọn "Đã hủy")</label>
              <textarea id="dh-ly-do-huy" name="ly_do_huy" rows="3" cols="30" maxlength="500"></textarea>
            </div>
            <?php else: ?>
              <input type="hidden" name="ly_do_huy" value="">
            <?php endif; ?>
            <div class="truong">
              <label for="dh-thanh-toan">Trạng thái thanh toán</label>
              <select id="dh-thanh-toan" name="trang_thai_thanh_toan">
                <?php foreach (QT_TRANG_THAI_TT as $khoa => $nhan): ?>
                  <option value="<?= qt_e($khoa) ?>"<?= $khoa === $don['trang_thai_thanh_toan'] ? ' selected' : '' ?>><?= qt_e($nhan) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="ghi-chu-nho">Đơn thu tiền khi nhận hàng sẽ tự được ghi nhận "Đã thanh toán" khi bạn chuyển sang "Đã giao".</p>
            </div>
            <div class="truong">
              <label for="dh-ghi-chu">Ghi chú xử lý (chỉ quản trị thấy)</label>
              <textarea id="dh-ghi-chu" name="ghi_chu_quan_tri" rows="4" cols="30" maxlength="1000"><?= qt_e($don['ghi_chu_quan_tri'] ?? '') ?></textarea>
            </div>
            <button class="nut" type="submit">Cập nhật</button>
            <a class="nut-phu" href="quanlydonhang.php<?= $quay_lai_hien_tai !== '' ? '?' . qt_e($quay_lai_hien_tai) : '' ?>">Về danh sách</a>
          </form>
        </div>
<?php endif; ?>

        <div class="hop" id="danh-sach-don">
          <h2>Danh sách đơn hàng</h2>
          <form class="bo-loc-qt" method="get" action="quanlydonhang.php">
            <div class="o-loc rong">
              <label for="loc-q">Tìm theo mã đơn, tên đăng nhập, người nhận, điện thoại</label>
              <input class="o-nhap" id="loc-q" name="q" type="text" maxlength="100" value="<?= qt_e($q) ?>">
            </div>
            <div class="o-loc">
              <label for="loc-tt">Trạng thái đơn</label>
              <select id="loc-tt" name="trang_thai">
                <option value="">Tất cả</option>
                <?php foreach (QT_TRANG_THAI_DON as $khoa => $nhan): ?>
                  <option value="<?= qt_e($khoa) ?>"<?= $loc_tt === $khoa ? ' selected' : '' ?>><?= qt_e($nhan) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="o-loc">
              <label for="loc-thanh-toan">Thanh toán</label>
              <select id="loc-thanh-toan" name="thanh_toan">
                <option value="">Tất cả</option>
                <?php foreach (QT_TRANG_THAI_TT as $khoa => $nhan): ?>
                  <option value="<?= qt_e($khoa) ?>"<?= $loc_thanh_toan === $khoa ? ' selected' : '' ?>><?= qt_e($nhan) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button class="nut" type="submit">Lọc</button>
            <a class="nut-phu" href="quanlydonhang.php">Xóa lọc</a>
          </form>

          <div class="cuon-bang">
            <table>
              <caption><?= $tong_loc ?> đơn hàng<?= ($q !== '' || $loc_tt !== '' || $loc_thanh_toan !== '') ? ' khớp bộ lọc' : '' ?> · trang <?= $trang ?>/<?= $so_trang ?></caption>
              <thead>
                <tr><th>Mã đơn</th><th>Ngày đặt</th><th>Khách / người nhận</th><th>Trạng thái</th><th>Thanh toán</th><th>Tổng tiền</th><th></th></tr>
              </thead>
              <tbody>
              <?php if (!$don_hang): ?>
                <tr><td colspan="7">Không có đơn hàng nào phù hợp.</td></tr>
              <?php endif; ?>
              <?php foreach ($don_hang as $d): ?>
                <tr>
                  <td><?= qt_e($d['ma_don_hang']) ?></td>
                  <td><?= qt_e(qt_ngay($d['thoi_diem_dat_hang'])) ?></td>
                  <td><?= qt_e($d['ten_dang_nhap']) ?><?= $d['ten_nguoi_nhan'] ? '<br><small>' . qt_e($d['ten_nguoi_nhan']) . '</small>' : '' ?></td>
                  <td><?= qt_nhan_don($d['trang_thai']) ?></td>
                  <td><?= qt_nhan_thanh_toan($d['trang_thai_thanh_toan']) ?></td>
                  <td class="tien"><?= qt_tien($d['tong_thanh_toan']) ?></td>
                  <td><a href="quanlydonhang.php?<?= qt_e(http_build_query($loc_va_trang + ['xem' => (string)(int)$d['ma']])) ?>#chi-tiet-don">Xem đơn</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= qt_phan_trang($tong_loc, $trang, DH_MOI_TRANG, 'quanlydonhang.php', $loc) ?>
        </div>
<?php
qt_chan_trang();
