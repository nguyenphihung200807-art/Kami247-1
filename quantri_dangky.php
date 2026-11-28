<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Đăng ký quản trị viên. Chỉ mở khi quantri_cauhinh.php có mã mời; người đăng ký phải nhập đúng mã (so bằng hash_equals).
 * Tài khoản tạo ra có vai_tro = quan_tri, dùng cùng cách kiểm tra và băm mật khẩu như đăng ký khách.
 */
/**
 * quantri_dangky.php — Đăng ký tài khoản quản trị viên.
 *
 * Không mở công khai: người đăng ký phải nhập đúng "mã mời quản trị"
 * khai báo trong includes/quantri_cauhinh.php.
 */
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/kami247.php';
$tt = new ketnoi;
$loi = '';

$cau_hinh = require __DIR__ . '/includes/quantri_cauhinh.php';
$ma_moi_dung = is_array($cau_hinh) ? (string)($cau_hinh['ma_moi'] ?? '') : '';
$dang_ky_mo = ($ma_moi_dung !== '');

if (isset($_POST['dangky_quantri'])) {
    $ma_moi   = trim((string)($_POST['ma_moi'] ?? ''));
    $user     = trim((string)($_POST['ten_dang_nhap'] ?? ''));
    $hoten    = trim((string)($_POST['ho_ten'] ?? ''));
    $gmail    = strtolower(trim((string)($_POST['gmail'] ?? '')));
    $sdt      = trim((string)($_POST['so_dien_thoai'] ?? ''));
    $pass     = (string)($_POST['mat_khau'] ?? '');
    $nhap_lai = (string)($_POST['nhap_lai_mat_khau'] ?? '');

    if (!$dang_ky_mo) {
        $loi = 'Đăng ký quản trị hiện đang tắt. Vui lòng liên hệ người quản lý hệ thống.';
    } elseif (!hash_equals($ma_moi_dung, $ma_moi)) {
        usleep(700000); // làm chậm việc đoán mã
        $loi = 'Mã mời quản trị không đúng!';
    } elseif ($user === '' || $gmail === '' || $sdt === '' || $pass === '') {
        $loi = 'Vui lòng điền đầy đủ các trường bắt buộc!';
    } elseif (!preg_match('/^[a-z0-9_.-]{3,50}$/', $user)) {
        $loi = "Tên đăng nhập từ 3–50 ký tự, chỉ gồm chữ thường không dấu, số, '.', '_' hoặc '-'!";
    } elseif (mb_strlen($hoten) > 120) {
        $loi = 'Họ và tên tối đa 120 ký tự!';
    } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL) || strlen($gmail) > 254) {
        $loi = 'Định dạng Email không hợp lệ!';
    } elseif (!preg_match('/^[+][1-9][0-9]{7,14}$/', $sdt)) {
        $loi = 'Số điện thoại phải thuộc định dạng quốc tế (VD: +84901234567)!';
    } elseif (strlen($pass) < 8) {
        $loi = 'Mật khẩu quản trị phải có ít nhất 8 ký tự!';
    } elseif ($pass !== $nhap_lai) {
        $loi = 'Mật khẩu nhập lại không trùng khớp!';
    } else {
        $kq = $tt->KiemTraTrung($user, $gmail, $sdt);

        if ($kq && $kq->num_rows > 0) {
            $row = $kq->fetch_assoc();
            if ($row['ten_dang_nhap'] === $user) {
                $loi = 'Tên đăng nhập đã được sử dụng!';
            } elseif (strtolower($row['gmail']) === $gmail) {
                $loi = 'Địa chỉ Email đã được đăng ký!';
            } else {
                $loi = 'Số điện thoại đã được đăng ký!';
            }
        } else {
            $pass_bam = password_hash($pass, PASSWORD_BCRYPT);
            if ($tt->XuLyDangKyQuanTri($user, $hoten, $gmail, $sdt, $pass_bam)) {
                $_SESSION['thong_bao_quan_tri'] = 'Tạo tài khoản quản trị thành công! Vui lòng đăng nhập.';
                header('Location: quantri_dangnhap.php');
                exit();
            }
            $loi = 'Đăng ký thất bại do lỗi hệ thống CSDL!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng ký quản trị - KAMI247</title>
    <link rel="stylesheet" href="css/site.css">
    <link rel="stylesheet" href="css/dangky.css">
  </head>
  <body>
    <div class="thanh-thong-bao">
      <div class="khung">Khu vực dành cho quản trị viên
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div class="dau-trang">
      <div class="khung">
        <a class="thuong-hieu" href="trangchu.php">kami<span>247</span><small>TIỆM NHỎ CỦA BẠN</small></a>
        <div class="lien-ket-dau"><a href="trangchu.php#san-pham">Về cửa hàng</a><a href="quantri_dangnhap.php">Đăng nhập quản trị</a>
        </div>
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div id="noi-dung" class="khung">
      <div class="duong-dan"><a href="trangchu.php">Trang chủ</a> / Đăng ký quản trị
      </div>
      <div class="bo-cuc-tai-khoan">
        <div class="cot-trai-auth">
          <div class="gioi-thieu-tai-khoan">
            <p class="dong-nho">KHU VỰC QUẢN TRỊ</p>
            <h2>Cùng quản lý<br>cửa hàng<br><em>KAMI247.</em></h2><img src="assets/anh-web/cua-hang.jpg" alt="Cửa hàng KAMI247">
            <p>Cần mã mời từ người quản lý hệ thống.</p>
          </div>
        </div>
        <div class="cot-phai-auth">
          <div class="hop-form">
            <p class="dong-nho">QUẢN TRỊ VIÊN KAMI247</p>
            <h1>Đăng ký quản trị viên</h1>
            <p>Điền thông tin và mã mời để tạo tài khoản quản trị.</p>

            <?php if (!$dang_ky_mo): ?>
                <p style="color: #8a6d3b; font-weight: bold; margin-bottom: 15px; background-color: #fcf8e3; padding: 10px; border-radius: 4px; border: 1px solid #faebcc;">
                    Đăng ký quản trị hiện đang tắt.
                </p>
            <?php endif; ?>

            <?php if ($loi !== ''): ?>
                <p style="color: #d9534f; font-weight: bold; margin-bottom: 15px; background-color: #f2dede; padding: 10px; border-radius: 4px; border: 1px solid #ebccd1;">
                    <?= htmlspecialchars($loi) ?>
                </p>
            <?php endif; ?>

            <form action="quantri_dangky.php" method="POST" id="dangky-quantri">
              <div class="truong">
                <label for="ma-moi">Mã mời quản trị</label>
                <input class="o-nhap" id="ma-moi" type="password" value="" maxlength="100" autocomplete="off" name="ma_moi" required>
              </div>
              <div class="truong">
                <label for="ten-dang-nhap">Tên đăng nhập</label><p><small>3–50 ký tự: chữ thường không dấu, số, dấu chấm, gạch dưới hoặc gạch ngang.</small></p>
                <input class="o-nhap" id="ten-dang-nhap" type="text" value="<?= isset($_POST['ten_dang_nhap']) ? htmlspecialchars((string)$_POST['ten_dang_nhap']) : '' ?>" maxlength="50" autocomplete="off" name="ten_dang_nhap" required>
              </div>
              <div class="truong">
                <label for="ho-ten">Họ và tên</label>
                <input class="o-nhap" id="ho-ten" type="text" value="<?= isset($_POST['ho_ten']) ? htmlspecialchars((string)$_POST['ho_ten']) : '' ?>" maxlength="120" autocomplete="off" name="ho_ten">
              </div>
              <div class="truong">
                <label for="email">Email</label>
                <input class="o-nhap" id="email" type="text" value="<?= isset($_POST['gmail']) ? htmlspecialchars((string)$_POST['gmail']) : '' ?>" maxlength="254" autocomplete="off" name="gmail" required>
              </div>
              <div class="truong">
                <label for="dien-thoai">Số điện thoại</label><p><small>Dùng định dạng quốc tế, ví dụ +84901234567.</small></p>
                <input class="o-nhap" id="dien-thoai" type="text" value="<?= isset($_POST['so_dien_thoai']) ? htmlspecialchars((string)$_POST['so_dien_thoai']) : '' ?>" maxlength="16" autocomplete="off" name="so_dien_thoai" required>
              </div>
              <div class="truong">
                <label for="mat-khau">Mật khẩu</label><p><small>Tối thiểu 8 ký tự.</small></p>
                <input class="o-nhap" id="mat-khau" type="password" value="" maxlength="120" autocomplete="off" name="mat_khau" required>
              </div>
              <div class="truong">
                <label for="nhap-lai">Nhập lại mật khẩu</label>
                <input class="o-nhap" id="nhap-lai" type="password" value="" maxlength="120" autocomplete="off" name="nhap_lai_mat_khau" required>
              </div>
              <input class="nut nut-tat" name="dangky_quantri" type="submit" value="Tạo tài khoản quản trị">
              <input class="nut-phu" name="reset" type="reset" value="Nhập lại">
            </form>
            <p class="chuyen-trang">Đã có tài khoản quản trị? <a href="quantri_dangnhap.php">Đăng nhập quản trị</a></p>
            <p class="chuyen-trang">Bạn là khách hàng? <a href="dangky.php">Đăng ký tại đây</a></p>
          </div>
        </div>
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div class="chan-trang">
      <div class="khung">
        <div class="cot-chan">
          <p class="ten-chan">kami247</p>
          <p>Món quen, vị mới.<br>Một góc nhỏ cho những điều ngon lành.</p>
        </div>
        <div class="cot-chan">
          <h2>Khách hàng</h2><a href="dangnhap.php">Đăng nhập</a><a href="dangky.php">Tạo tài khoản</a>
        </div>
        <div class="cot-chan">
          <h2>Quản trị</h2><a href="quantri_dangnhap.php">Đăng nhập quản trị</a><a href="quantri_dangky.php">Đăng ký quản trị</a>
        </div>
        <div class="ngat-dong"></div>
        <div class="dong-ban-quyen">
        </div>
      </div>
    </div>
  </body>
</html>
