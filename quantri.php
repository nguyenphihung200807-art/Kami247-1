<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Hồ sơ quản trị viên (chỉ quản trị). Đọc hồ sơ theo idQuanTri, sửa họ tên, email, số điện thoại (mã và tên đăng nhập chỉ đọc).
 * Đây cũng là trang chủ của khu quản trị, có menu tới các trang quản lý.
 */
/**
 * quantri.php — Hồ sơ quản trị viên (bản PHP của html/quantri.html)
 *
 * Chức năng:
 *   1. Bắt buộc đăng nhập quản trị (quantri_dangnhap.php) + bắt buộc vai_tro = 'quan_tri'
 *   2. Đọc hồ sơ từ bảng nguoi_dung theo $_SESSION['idQuanTri']
 *   3. Cập nhật ho_ten / gmail / so_dien_thoai (ma, ten_dang_nhap là chỉ đọc)
 *
 * Ràng buộc CSDL được kiểm tra lại ở PHP trước khi ghi:
 *   - gmail: chữ thường, có '@', <= 254 ký tự, UNIQUE
 *   - so_dien_thoai: ^\+[1-9][0-9]{7,14}$, UNIQUE, NOT NULL
 *   - ho_ten: rỗng thì lưu NULL (CHECK yêu cầu TRIM > 0 nếu khác NULL)
 */
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/kami247.php';

$tt = new ketnoi;
$db = $tt->db;

/* ---------- 1. Chặn truy cập khi chưa đăng nhập quản trị ---------- */
// Phiên quản trị tách riêng khỏi phiên khách hàng: chỉ quantri_dangnhap.php tạo $_SESSION['idQuanTri'].
if (empty($_SESSION['idQuanTri'])) {
    header('Location: quantri_dangnhap.php');
    exit();
}

$userId = (int) $_SESSION['idQuanTri'];

/* ---------- 2. Đọc hồ sơ ---------- */
function doc_ho_so(mysqli $db, int $ma): ?array
{
    $stmt = $db->prepare(
        "SELECT ma, ten_dang_nhap, ho_ten, gmail, so_dien_thoai,
                mat_khau_bam, vai_tro, dang_hoat_dong
           FROM nguoi_dung
          WHERE ma = ?
          LIMIT 1"
    );
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}

$user = doc_ho_so($db, $userId);

if (!$user) {
    // Tài khoản trong session không còn trong CSDL
    unset($_SESSION['idQuanTri'], $_SESSION['ten_quan_tri'], $_SESSION['ho_ten_quan_tri'], $_SESSION['csrf_quantri']);
    header('Location: quantri_dangnhap.php');
    exit();
}

/* ---------- 3. Chặn người dùng thường ---------- */
if ($user['vai_tro'] !== 'quan_tri') {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8">'
       . '<title>Không có quyền - KAMI247</title>'
       . '<link rel="stylesheet" href="css/site.css"></head><body>'
       . '<div class="khung" style="padding:40px 0">'
       . '<h1>403 — Không có quyền truy cập</h1>'
       . '<p>Tài khoản <strong>' . htmlspecialchars($user['ten_dang_nhap']) . '</strong> '
       . 'không phải quản trị viên.</p>'
       . '<p><a class="nut" href="trangchu.php">Về trang chủ</a></p>'
       . '</div></body></html>';
    exit();
}

/* ---------- 4. Xử lý lưu hồ sơ ---------- */
$loi = '';
$thong_bao = '';

if (empty($_SESSION['csrf_quantri'])) {
    $_SESSION['csrf_quantri'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['luu_ho_so'])) {

    $token = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf_quantri'], $token)) {
        $loi = 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.';
    } else {
        $ho_ten = trim($_POST['ho_ten'] ?? '');
        $gmail  = strtolower(trim($_POST['gmail'] ?? ''));
        $sdt    = trim($_POST['so_dien_thoai'] ?? '');

        // --- ho_ten: cho phép rỗng (lưu NULL), tối đa 120 ký tự ---
        if ($ho_ten === '') {
            $ho_ten_luu = null;
        } elseif (mb_strlen($ho_ten, 'UTF-8') > 120) {
            $loi = 'Họ và tên tối đa 120 ký tự.';
        } else {
            $ho_ten_luu = $ho_ten;
        }

        // --- gmail ---
        if ($loi === '') {
            if ($gmail === '') {
                $loi = 'Email không được để trống.';
            } elseif (mb_strlen($gmail, 'UTF-8') > 254) {
                $loi = 'Email tối đa 254 ký tự.';
            } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
                $loi = 'Email không đúng định dạng.';
            }
        }

        // --- so_dien_thoai: bắt buộc, định dạng quốc tế ---
        if ($loi === '') {
            if ($sdt === '') {
                $loi = 'Số điện thoại không được để trống.';
            } elseif (!preg_match('/^\+[1-9][0-9]{7,14}$/', $sdt)) {
                $loi = 'Số điện thoại phải theo định dạng quốc tế, ví dụ +84912345678.';
            }
        }

        // --- kiểm tra trùng gmail / số điện thoại với tài khoản khác ---
        if ($loi === '') {
            $stmt = $db->prepare(
                "SELECT ma, gmail, so_dien_thoai
                   FROM nguoi_dung
                  WHERE ma <> ? AND (gmail = ? OR so_dien_thoai = ?)
                  LIMIT 2"
            );
            if ($stmt) {
                $stmt->bind_param('iss', $userId, $gmail, $sdt);
                $stmt->execute();
                $trung = $stmt->get_result();
                while ($r = $trung->fetch_assoc()) {
                    if ($r['gmail'] === $gmail) {
                        $loi = 'Email này đã được tài khoản khác sử dụng.';
                    }
                    if ($r['so_dien_thoai'] === $sdt) {
                        $loi = 'Số điện thoại này đã được tài khoản khác sử dụng.';
                    }
                }
                $stmt->close();
            }
        }

        // --- ghi CSDL ---
        if ($loi === '') {
            $stmt = $db->prepare(
                "UPDATE nguoi_dung
                    SET ho_ten = ?, gmail = ?, so_dien_thoai = ?
                  WHERE ma = ?"
            );
            if (!$stmt) {
                $loi = 'Không chuẩn bị được câu lệnh cập nhật: ' . htmlspecialchars($db->error);
            } else {
                $stmt->bind_param('sssi', $ho_ten_luu, $gmail, $sdt, $userId);

                if ($stmt->execute()) {
                    $thong_bao = 'Đã lưu hồ sơ quản trị viên.';
                    $_SESSION['ho_ten_quan_tri'] = $ho_ten_luu;
                    $user = doc_ho_so($db, $userId); // nạp lại dữ liệu mới
                } elseif ($db->errno === 1062) {
                    $loi = 'Email hoặc số điện thoại đã tồn tại trong hệ thống.';
                } else {
                    $loi = 'Lưu thất bại: ' . htmlspecialchars($stmt->error);
                }
                $stmt->close();
            }
        }

        // Giữ lại giá trị người dùng vừa nhập khi có lỗi
        if ($loi !== '') {
            $user['ho_ten']        = $ho_ten;
            $user['gmail']         = $gmail;
            $user['so_dien_thoai'] = $sdt;
        }
    }
}

/* ---------- 5. Nhãn hiển thị ---------- */
$nhan_vai_tro = [
    'quan_tri'   => 'Quản trị viên',
    'khach_hang' => 'Khách hàng',
];
$vai_tro_hien_thi = $nhan_vai_tro[$user['vai_tro']] ?? $user['vai_tro'];
$trang_thai_hien_thi = ((int) $user['dang_hoat_dong'] === 1) ? 'Đang hoạt động' : 'Chưa kích hoạt';
$chu_viet_tat = mb_strtoupper(mb_substr($user['ten_dang_nhap'], 0, 2, 'UTF-8'), 'UTF-8');
$ten_hien_thi = $user['ho_ten'] !== null && $user['ho_ten'] !== ''
    ? $user['ho_ten']
    : $user['ten_dang_nhap'];
?>
<!DOCTYPE html>
<html lang="vi">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hồ sơ quản trị viên - KAMI247</title>
    <link rel="stylesheet" href="css/site.css">
    <link rel="stylesheet" href="css/quantri.css">
  </head>
  <body>
    <div class="thanh-thong-bao">
      <div class="khung">Một chút ngon lành mỗi ngày
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div class="dau-trang">
      <div class="khung">
        <a class="thuong-hieu" href="trangchu.php">kami<span>247</span><small>TIỆM NHỎ CỦA BẠN</small></a>
        <div class="lien-ket-dau">
          <a href="trangchu.php#san-pham">Khám phá cửa hàng</a>
          <a href="quantri_dangnhap.php?logout=1">Đăng xuất (<?= htmlspecialchars($user['ten_dang_nhap']) ?>)</a>
          <a class="gio-hang" href="dathang.php#gio-hang">Giỏ hàng</a>
        </div>
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div id="noi-dung" class="khung">
      <div class="tieu-de-trang">
        <p class="dong-nho">KAMI247 / QUẢN TRỊ CỬA HÀNG</p>
        <h1>Hồ sơ quản trị viên</h1>
        <p>Quản lý thông tin cá nhân. Chọn mục bên trái để mở trang quản lý tương ứng.</p>
      </div>

      <?php if ($loi !== ''): ?>
        <p style="color:#a94442;background:#f2dede;border:1px solid #ebccd1;padding:10px 14px;border-radius:4px;">
          <?= htmlspecialchars($loi) ?>
        </p>
      <?php endif; ?>

      <?php if ($thong_bao !== ''): ?>
        <p style="color:#3c763d;background:#dff0d8;border:1px solid #d6e9c6;padding:10px 14px;border-radius:4px;">
          <?= htmlspecialchars($thong_bao) ?>
        </p>
      <?php endif; ?>

      <p class="ghi-chu">Thông tin lấy trực tiếp từ bảng <code>nguoi_dung</code>. Mã người dùng và tên đăng nhập không sửa được.</p>

      <div class="cot-menu" id="dieu-huong">
        <div class="menu-quan-tri">
          <p class="chu-viet-tat"><?= htmlspecialchars($chu_viet_tat) ?></p>
          <h2><?= htmlspecialchars($ten_hien_thi) ?></h2>
          <p><?= htmlspecialchars($user['ten_dang_nhap']) ?></p><p class="nhan"><?= htmlspecialchars($vai_tro_hien_thi) ?></p>
          <a class="dang-chon" href="quantri.php">Hồ sơ cá nhân</a>
          <a href="quanlysanpham.php">Quản lý sản phẩm</a>
          <a href="quanlydanhmuc.php">Quản lý danh mục</a>
          <a href="quanlydonhang.php">Quản lý đơn hàng</a>
          <a href="quanlynguoidung.php">Quản lý người dùng</a>
          <a href="trangchu.php">&larr; Về cửa hàng</a>
          <a href="quantri_dangnhap.php?logout=1">Đăng xuất quản trị</a>
        </div>
      </div>

      <div class="cot-quan-tri">
        <div class="hop" id="ho-so-quan-tri">
          <p class="dong-nho">HỒ SƠ CÁ NHÂN</p>
          <h2>Thông tin quản trị viên</h2>
          <p><strong>Vai trò:</strong> <?= htmlspecialchars($vai_tro_hien_thi) ?> &nbsp; · &nbsp; <strong>Trạng thái:</strong> <?= htmlspecialchars($trang_thai_hien_thi) ?></p>
          <p class="ghi-chu">
            <?php if ($user['mat_khau_bam'] === null): ?>
              Tài khoản chưa có mật khẩu đăng nhập. Mật khẩu băm không được hiển thị hoặc chỉnh sửa trực tiếp trên hồ sơ.
            <?php else: ?>
              Mật khẩu băm không được hiển thị hoặc chỉnh sửa trực tiếp trên hồ sơ.
            <?php endif; ?>
          </p>
          <form action="quantri.php#ho-so-quan-tri" method="post">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_quantri']) ?>">
            <div class="truong"><label for="qt-ma">Mã người dùng</label><input class="o-nhap" id="qt-ma" name="ma" type="text" value="<?= htmlspecialchars((string) $user['ma']) ?>" maxlength="20" readonly></div>
            <div class="truong"><label for="qt-login">Tên đăng nhập</label><input class="o-nhap" id="qt-login" name="ten_dang_nhap" type="text" value="<?= htmlspecialchars($user['ten_dang_nhap']) ?>" maxlength="50" readonly></div>
            <div class="truong"><label for="qt-ten">Họ và tên</label><input class="o-nhap" id="qt-ten" name="ho_ten" type="text" value="<?= htmlspecialchars((string) $user['ho_ten']) ?>" maxlength="120"></div>
            <div class="truong"><label for="qt-email">Email</label><input class="o-nhap" id="qt-email" name="gmail" type="text" value="<?= htmlspecialchars($user['gmail']) ?>" maxlength="254" required></div>
            <div class="truong"><label for="qt-dien-thoai">Số điện thoại</label><input class="o-nhap" id="qt-dien-thoai" name="so_dien_thoai" type="text" value="<?= htmlspecialchars($user['so_dien_thoai']) ?>" maxlength="16" placeholder="+84912345678" required></div>
            <p><small>Số điện thoại dùng định dạng quốc tế, ví dụ +84912345678. Email dùng chữ thường.</small></p>
            <input class="nut" name="luu_ho_so" type="submit" value="Lưu hồ sơ"> <input class="nut-phu" type="reset" value="Nhập lại">
          </form>
        </div>
      </div>
      <div class="ngat-dong"></div>
    </div>
    <div class="chan-trang">
      <div class="khung">
        <div class="cot-chan">
          <p class="ten-chan">kami247</p>
          <p>Món quen, vị mới.<br>Một góc nhỏ cho những điều ngon lành.</p>
        </div>
        <div class="cot-chan">
          <h2>Khám phá</h2><a href="trangchu.php#san-pham">Danh mục sản phẩm</a><a href="dathang.php">Giỏ hàng &amp; đặt hàng</a><a href="taikhoan.php">Hồ sơ người dùng</a>
        </div>
        <div class="cot-chan">
          <h2>KAMI247</h2><a href="dangnhap.php">Đăng nhập</a><a href="dangky.php">Tạo tài khoản</a><a href="quantri.php">Hồ sơ quản trị viên</a>
        </div>
        <div class="ngat-dong"></div>
        <div class="dong-ban-quyen">
          <p>KAMI247 · Bài thực hành HTML &amp; CSS &amp; PHP</p>
          <p>Sản phẩm, giá và đơn hàng là dữ liệu minh họa.</p>
        </div>
      </div>
    </div>
  </body>
</html>
