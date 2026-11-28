<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Hai việc trong một file. POST: kiểm tra dữ liệu giao hàng, rồi luuDonHang() ghi đơn trong một giao dịch
 * (don_hang, chi_tiet_don_hang, thong_tin_giao_hang), giá lấy lại từ san_pham chứ không tin session. Thành công thì
 * lưu tóm tắt vào session, xóa giỏ và chuyển hướng sang chính trang này (GET) để hiện đơn vừa đặt (mẫu PRG).
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Lỗi được phép hiện cho khách (khác với lỗi CSDL, vốn chỉ ghi vào log).
class LoiDatHang extends Exception {}

/**
 * Lưu một đơn hàng vào CSDL trong MỘT giao dịch:
 * don_hang + chi_tiet_don_hang + thong_tin_giao_hang.
 * Lỗi ở bất kỳ bước nào thì hủy toàn bộ (rollback) và ném ngoại lệ.
 * Giá, tên, mã hàng lấy lại từ bảng san_pham, không tin giá trong session.
 */
function luuDonHang(mysqli $conn, int $ma_nguoi_dung, array $gio_hang, array $nhan_hang, int $phi_giao_hang): array
{
    // Gom giỏ hàng theo mã sản phẩm trong CSDL (UNIQUE ma_don + ma_san_pham).
    $stmt_sp = $conn->prepare(
        "SELECT ma, ma_hang, ten, quy_cach, duong_dan_anh, gia_ban
         FROM san_pham
         WHERE (duong_dan = ? OR ma_hang = ?) AND dang_hoat_dong = 1
         LIMIT 1"
    );
    $dong_hang = [];
    foreach ($gio_hang as $ma_sp => $item) {
        $ma_sp = (string)($item['ma_sp'] ?? $ma_sp);
        $stmt_sp->bind_param('ss', $ma_sp, $ma_sp);
        $stmt_sp->execute();
        $sp = $stmt_sp->get_result()->fetch_assoc();
        if (!$sp) {
            throw new LoiDatHang('Sản phẩm "' . ($item['ten'] ?? $ma_sp) . '" hiện không còn bán. Vui lòng xóa khỏi giỏ hàng.');
        }
        $ma = (int)$sp['ma'];
        if (!isset($dong_hang[$ma])) {
            $sp['so_luong'] = 0;
            $dong_hang[$ma] = $sp;
        }
        $dong_hang[$ma]['so_luong'] += max(1, (int)($item['so_luong'] ?? 1));
        if ($dong_hang[$ma]['so_luong'] > 999) {
            throw new LoiDatHang('Mỗi sản phẩm chỉ đặt tối đa 999 phần.');
        }
    }
    $stmt_sp->close();

    $tien_hang = 0;
    foreach ($dong_hang as $sp) {
        $tien_hang += (int)$sp['gia_ban'] * $sp['so_luong'];
    }

    $ma_don_hang = 'KM-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $ghi_chu = ($nhan_hang['ghi_chu'] === '') ? null : $nhan_hang['ghi_chu'];

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare(
            "INSERT INTO don_hang (ma_don_hang, ma_nguoi_dung, trang_thai, tien_hang, phi_giao_hang,
                                   phuong_thuc_thanh_toan, trang_thai_thanh_toan, ghi_chu_khach_hang)
             VALUES (?, ?, 'cho_xac_nhan', ?, ?, ?, 'chua_thanh_toan', ?)"
        );
        $stmt->bind_param('siiiss', $ma_don_hang, $ma_nguoi_dung, $tien_hang, $phi_giao_hang,
            $nhan_hang['phuong_thuc'], $ghi_chu);
        $stmt->execute();
        $ma_don = (int)$conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO chi_tiet_don_hang (ma_don, ma_san_pham, ma_hang_luc_dat, ten_san_pham_luc_dat,
                                            quy_cach, duong_dan_anh, don_gia, so_luong)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($dong_hang as $ma => $sp) {
            $don_gia = (int)$sp['gia_ban'];
            $so_luong = $sp['so_luong'];
            $stmt->bind_param('iissssii', $ma_don, $ma, $sp['ma_hang'], $sp['ten'],
                $sp['quy_cach'], $sp['duong_dan_anh'], $don_gia, $so_luong);
            $stmt->execute();
        }
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO thong_tin_giao_hang (ma_don, ten_nguoi_nhan, so_dien_thoai_nguoi_nhan, dia_chi_giao_hang)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->bind_param('isss', $ma_don, $nhan_hang['ten'], $nhan_hang['sdt'], $nhan_hang['dia_chi']);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }

    $items = [];
    foreach ($dong_hang as $sp) {
        $items[] = ['ten' => $sp['ten'], 'gia' => (int)$sp['gia_ban'], 'so_luong' => $sp['so_luong']];
    }

    return [
        'ma_don_hang' => $ma_don_hang,
        'items' => $items,
        'tien_hang' => $tien_hang,
    ];
}

// Gửi form đặt hàng từ dathang.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $gio_hang = $_SESSION['gio_hang'] ?? [];
    $ma_nguoi_dung = (int)($_SESSION['idUser'] ?? 0);

    $nhan_hang = [
        'ten' => trim((string)($_POST['ten_nguoi_nhan'] ?? '')),
        'sdt' => trim((string)($_POST['so_dien_thoai_nguoi_nhan'] ?? '')),
        'dia_chi' => trim((string)($_POST['dia_chi_giao_hang'] ?? '')),
        'ghi_chu' => trim((string)($_POST['ghi_chu_khach_hang'] ?? '')),
        'phuong_thuc' => (string)($_POST['phuong_thuc_thanh_toan'] ?? 'thu_khi_nhan'),
    ];

    // Số Việt Nam dạng 0xxxxxxxxx được đổi sang +84xxxxxxxxx; bỏ khoảng trắng, dấu chấm, gạch.
    $sdt = preg_replace('/[\s.\-()]/', '', $nhan_hang['sdt']);
    if (preg_match('/^0[1-9][0-9]{8,9}$/', $sdt)) {
        $sdt = '+84' . substr($sdt, 1);
    }
    $nhan_hang['sdt'] = $sdt;

    $loi = '';
    if ($ma_nguoi_dung <= 0) {
        $_SESSION['thong_bao_dang_nhap'] = 'Vui lòng đăng nhập để đặt hàng. Giỏ hàng của bạn vẫn được giữ.';
        header('Location: dangnhap.php');
        exit;
    } elseif (empty($gio_hang)) {
        $loi = 'Giỏ hàng đang trống. Vui lòng chọn món trước khi đặt hàng.';
    } elseif ($nhan_hang['ten'] === '' || mb_strlen($nhan_hang['ten']) > 120) {
        $loi = 'Vui lòng nhập họ tên người nhận (tối đa 120 ký tự).';
    } elseif (!preg_match('/^\+[1-9][0-9]{7,14}$/', $nhan_hang['sdt'])) {
        $loi = 'Số điện thoại không hợp lệ. Nhập dạng 0901234567 hoặc +84901234567.';
    } elseif ($nhan_hang['dia_chi'] === '' || mb_strlen($nhan_hang['dia_chi']) > 500) {
        $loi = 'Vui lòng nhập địa chỉ nhận hàng (tối đa 500 ký tự).';
    } elseif (mb_strlen($nhan_hang['ghi_chu']) > 1000) {
        $loi = 'Ghi chú tối đa 1000 ký tự.';
    } elseif (!in_array($nhan_hang['phuong_thuc'], ['thu_khi_nhan'], true)) {
        $loi = 'Phương thức thanh toán không hợp lệ.';
    }

    if ($loi === '') {
        require_once __DIR__ . '/includes/kami247.php';
        $ketnoi = new ketnoi();
        $conn = $ketnoi->db;
        $conn->set_charset('utf8mb4');

        $phi_giao_hang = 15000;
        // Bật ngoại lệ cho mysqli để không lỗi nào bị bỏ qua âm thầm.
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        try {
            $ket_qua = luuDonHang($conn, $ma_nguoi_dung, $gio_hang, $nhan_hang, $phi_giao_hang);
        } catch (LoiDatHang $e) {
            $loi = $e->getMessage();
        } catch (Throwable $e) {
            error_log('KAMI247 dat hang that bai: ' . $e->getMessage());
            $loi = 'Không lưu được đơn hàng do lỗi hệ thống. Vui lòng thử lại sau.';
        }
        mysqli_report(MYSQLI_REPORT_OFF);
    }

    if ($loi !== '') {
        // Quay lại trang đặt hàng, giữ nguyên thông tin đã nhập.
        $_SESSION['loi_dat_hang'] = $loi;
        $_SESSION['du_lieu_dat_hang'] = $nhan_hang;
        header('Location: dathang.php#xac-nhan');
        exit;
    }

    $_SESSION['don_hang_vua_dat'] = [
        'ma_don_hang' => $ket_qua['ma_don_hang'],
        'ngay_dat' => date('d/m/Y H:i'),
        'ten_nguoi_nhan' => $nhan_hang['ten'],
        'so_dien_thoai' => $nhan_hang['sdt'],
        'dia_chi' => $nhan_hang['dia_chi'],
        'ghi_chu' => $nhan_hang['ghi_chu'],
        'phuong_thuc' => 'Thanh toán khi nhận hàng (COD)',
        'items' => $ket_qua['items'],
        'tien_hang' => $ket_qua['tien_hang'],
        'phi_giao_hang' => $phi_giao_hang,
        'tong_thanh_toan' => $ket_qua['tien_hang'] + $phi_giao_hang,
    ];

    // Chỉ xóa giỏ khi đơn đã lưu xong; chuyển hướng để F5 không gửi lại đơn.
    $_SESSION['gio_hang'] = [];
    unset($_SESSION['du_lieu_dat_hang']);
    header('Location: dathangthanhcong.php');
    exit;
}

$don_hang = $_SESSION['don_hang_vua_dat'] ?? null;
require_once __DIR__ . '/includes/giao_dien.php';

gd_dau([
    'tieu_de' => $don_hang ? 'Đã đặt đơn ' . $don_hang['ma_don_hang'] . ': KAMI247' : 'Đặt hàng: KAMI247',
    'mo_ta'   => 'Xác nhận đơn hàng tại KAMI247.',
    'trang'   => 'gio-hang',
]);
?>
  <div class="app"><div class="wrap">
<?php if ($don_hang): ?>
    <div class="app__head">
      <nav class="duong-dan-trang" aria-label="Vị trí"><a href="trangchu.php">Trang chủ</a><span aria-hidden="true">/</span><span aria-current="page">Đặt hàng xong</span></nav>
      <h1>Đã nhận đơn <?= gd_e($don_hang['ma_don_hang']) ?></h1>
      <p>Đơn đang chờ cửa hàng xác nhận. Bạn theo dõi trạng thái giao trong trang tài khoản.</p>
    </div>
    <div class="dat-hang">
      <section class="dat-hang__gio hop-nd" aria-labelledby="mon-h">
        <h2 id="mon-h">Các món đã đặt</h2>
        <?php foreach ($don_hang['items'] as $item): ?>
        <div class="dong-don" style="grid-template-columns: minmax(0, 1fr) auto">
          <div><?= gd_e($item['ten']) ?><small><?= (int)$item['so_luong'] ?> × <?= gd_tien($item['gia']) ?></small></div>
          <div class="tien"><?= gd_tien($item['gia'] * $item['so_luong']) ?></div>
        </div>
        <?php endforeach; ?>
        <div class="tong-tien">
          <div><span>Tiền hàng</span><span><?= gd_tien($don_hang['tien_hang']) ?></span></div>
          <div><span>Phí giao</span><span><?= gd_tien($don_hang['phi_giao_hang']) ?></span></div>
          <div><span>Tổng thanh toán</span><span><?= gd_tien($don_hang['tong_thanh_toan']) ?></span></div>
        </div>
      </section>
      <section class="dat-hang__form hop-nd" aria-labelledby="giao-h">
        <h2 id="giao-h">Giao tới</h2>
        <dl class="cap-tt" style="grid-template-columns: 1fr">
          <div><dt>Người nhận</dt><dd><?= gd_e($don_hang['ten_nguoi_nhan']) ?></dd></div>
          <div><dt>Điện thoại</dt><dd><?= gd_e($don_hang['so_dien_thoai']) ?></dd></div>
          <div><dt>Địa chỉ</dt><dd><?= gd_e($don_hang['dia_chi']) ?></dd></div>
          <div><dt>Cách trả tiền</dt><dd><?= gd_e($don_hang['phuong_thuc']) ?></dd></div>
          <?php if (!empty($don_hang['ghi_chu'])): ?><div><dt>Ghi chú</dt><dd><?= gd_e($don_hang['ghi_chu']) ?></dd></div><?php endif; ?>
          <div><dt>Đặt lúc</dt><dd><?= gd_e($don_hang['ngay_dat']) ?></dd></div>
        </dl>
        <div class="btn-row" style="margin-top: var(--s-6)">
          <a class="btn btn--primary" href="taikhoan.php?don=<?= rawurlencode($don_hang['ma_don_hang']) ?>">Xem trạng thái đơn</a>
          <a class="btn btn--secondary" href="danhmuc.php"><?= gd_e(GD_HANH_DONG) ?></a>
        </div>
      </section>
    </div>
<?php else: ?>
    <div class="trong app__head">
      <h1>Chưa có đơn mới</h1>
      <p>Đơn bạn vừa đặt sẽ hiện ở đây. Các đơn cũ nằm trong trang tài khoản.</p>
      <div class="btn-row"><a class="btn btn--primary" href="danhmuc.php"><?= gd_e(GD_HANH_DONG) ?></a><a class="btn btn--secondary" href="taikhoan.php?muc=don-hang">Xem đơn hàng</a></div>
    </div>
<?php endif; ?>
  </div></div>
<?php
gd_cuoi();
