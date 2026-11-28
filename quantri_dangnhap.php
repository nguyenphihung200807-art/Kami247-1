<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Đăng nhập quản trị. Chỉ tài khoản có vai_tro = quan_tri và đang hoạt động mới vào được.
 * Thành công thì đặt $_SESSION[idQuanTri] (phiên riêng, khác idUser của khách). ?logout=1 chỉ xóa phiên quản trị.
 */
/**
 * quantri_dangnhap.php — Đăng nhập dành riêng cho quản trị viên.
 *
 * - Chỉ tài khoản có vai_tro = 'quan_tri' đăng nhập được ở đây.
 * - Phiên quản trị dùng khóa riêng ($_SESSION['idQuanTri']), không lẫn với
 *   phiên mua hàng của khách ($_SESSION['idUser']).
 * - Đăng xuất: quantri_dangnhap.php?logout=1 (chỉ xóa phiên quản trị).
 */
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/kami247.php';
$tt = new ketnoi;
$loi = '';
$thong_bao = '';

// Đăng xuất quản trị: giữ nguyên giỏ hàng và đăng nhập khách (nếu có).
if (isset($_GET['logout'])) {
    unset($_SESSION['idQuanTri'], $_SESSION['ten_quan_tri'], $_SESSION['ho_ten_quan_tri'], $_SESSION['csrf_quantri']);
    header('Location: quantri_dangnhap.php');
    exit();
}

// Đã đăng nhập quản trị thì vào thẳng trang quản trị.
if (!empty($_SESSION['idQuanTri'])) {
    header('Location: quantri.php');
    exit();
}

if (isset($_SESSION['thong_bao_quan_tri'])) {
    $thong_bao = (string)$_SESSION['thong_bao_quan_tri'];
    unset($_SESSION['thong_bao_quan_tri']);
}

if (isset($_POST['dangnhap_quantri'])) {
    $user = trim((string)($_POST['ten_dang_nhap'] ?? ''));
    $pass = (string)($_POST['mat_khau'] ?? '');

    if ($user === '' || $pass === '') {
        $loi = 'Vui lòng nhập Tên đăng nhập và Mật khẩu!';
    } else {
        $kq = $tt->XuLyDangNhap($user);
        $row = ($kq && $kq->num_rows > 0) ? $kq->fetch_assoc() : null;

        // Dùng một thông báo chung để không tiết lộ tên nào tồn tại hay có phải quản trị hay không.
        if (!$row || $row['vai_tro'] !== 'quan_tri' || !password_verify($pass, (string)$row['mat_khau_bam'])) {
            $loi = 'Tên đăng nhập hoặc mật khẩu quản trị không đúng!';
        } elseif ((int)$row['dang_hoat_dong'] === 0) {
            $loi = 'Tài khoản quản trị này đang bị khóa!';
        } else {
            session_regenerate_id(true);
            $_SESSION['idQuanTri']       = (int)$row['ma'];
            $_SESSION['ten_quan_tri']    = $row['ten_dang_nhap'];
            $_SESSION['ho_ten_quan_tri'] = $row['ho_ten'];
            header('Location: quantri.php');
            exit();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập quản trị - KAMI247</title>
    <link rel="stylesheet" href="css/site.css">
    <link rel="stylesheet" href="css/dangnhap.css">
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
        <div class="lien-ket-dau"><a href="trangchu.php#san-pham">Về cửa hàng</a><a href="dangnhap.php">Đăng nhập khách hàng</a>
        </div>
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div id="noi-dung" class="khung">
      <div class="duong-dan"><a href="trangchu.php">Trang chủ</a> / Đăng nhập quản trị
      </div>
      <div class="bo-cuc-tai-khoan">
        <div class="cot-trai-auth">
          <div class="gioi-thieu-tai-khoan">
            <p class="dong-nho">KHU VỰC QUẢN TRỊ</p>
            <h2>Quản lý<br>cửa hàng<br><em>KAMI247.</em></h2><img src="assets/anh-web/cua-hang.jpg" alt="Cửa hàng KAMI247">
            <p>Chỉ dành cho quản trị viên được cấp quyền.</p>
          </div>
        </div>
        <div class="cot-phai-auth">
          <div class="hop-form">
            <p class="dong-nho">QUẢN TRỊ VIÊN KAMI247</p>
            <h1>Đăng nhập quản trị</h1>
            <p>Dùng tài khoản quản trị để vào trang quản lý.</p>

            <?php if ($loi !== ''): ?>
                <p style="color: #d9534f; font-weight: bold; margin-bottom: 15px; background-color: #f2dede; padding: 10px; border-radius: 4px; border: 1px solid #ebccd1;">
                    <?= htmlspecialchars($loi) ?>
                </p>
            <?php endif; ?>

            <?php if ($thong_bao !== ''): ?>
                <p style="color: #3c763d; font-weight: bold; margin-bottom: 15px; background-color: #dff0d8; padding: 10px; border-radius: 4px; border: 1px solid #d6e9c6;">
                    <?= htmlspecialchars($thong_bao) ?>
                </p>
            <?php endif; ?>

            <form action="quantri_dangnhap.php" method="POST" id="dangnhap-quantri">
              <div class="truong">
                <label for="ten-dang-nhap">Tên đăng nhập</label>
                <input class="o-nhap" id="ten-dang-nhap" type="text" value="<?= isset($_POST['ten_dang_nhap']) ? htmlspecialchars((string)$_POST['ten_dang_nhap']) : '' ?>" maxlength="50" autocomplete="off" name="ten_dang_nhap" required>
              </div>
              <div class="truong">
                <label for="mat-khau">Mật khẩu</label>
                <input class="o-nhap" id="mat-khau" type="password" value="" maxlength="120" autocomplete="off" name="mat_khau" required>
              </div>
              <input class="nut nut-tat" name="dangnhap_quantri" type="submit" value="Đăng nhập quản trị">
              <input class="nut-phu" name="reset" type="reset" value="Nhập lại">
            </form>
            <p class="chuyen-trang">Chưa có tài khoản quản trị? <a href="quantri_dangky.php">Đăng ký quản trị</a></p>
            <p class="chuyen-trang">Bạn là khách hàng? <a href="dangnhap.php">Đăng nhập tại đây</a></p>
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
