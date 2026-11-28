<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Đăng nhập khách hàng. ?logout=1 để đăng xuất (xóa phiên, hủy session). Khi POST: XuLyDangNhap(),
 * chặn tài khoản bị khóa và tài khoản quản trị (phải đăng nhập ở quantri_dangnhap.php), password_verify() để so mật khẩu,
 * thành công thì đặt $_SESSION[idUser] và chuyển sang trangchu.php.
 */
ob_start();
session_start();
require_once 'includes/kami247.php';
$tt = new ketnoi;
$loi = "";
$thong_bao = "";

// Đăng xuất: dangnhap.php?logout=1
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: dangnhap.php');
    exit();
}

if (isset($_SESSION['thong_bao_dang_nhap'])) {
    $thong_bao = $_SESSION['thong_bao_dang_nhap'];
    unset($_SESSION['thong_bao_dang_nhap']); 
}

if (isset($_POST['dangnhap'])) {
    $user = trim($_POST['ten_dang_nhap']);
    $pass = $_POST['mat_khau'];

    if (empty($user) || empty($pass)) {
        $loi = "Vui lòng nhập Tên đăng nhập và Mật khẩu!";
    } else {
        $kq = $tt->XuLyDangNhap($user);

        if ($kq && mysqli_num_rows($kq) > 0) {
            $row = $kq->fetch_assoc();

            if ($row['dang_hoat_dong'] == 0) {
                $loi = "Tài khoản của bạn hiện đang bị khóa!";
            } elseif ($row['vai_tro'] === 'quan_tri' && password_verify($pass, $row['mat_khau_bam'])) {
                // Tài khoản quản trị không đăng nhập ở trang khách hàng.
                $loi = "Đây là tài khoản quản trị. Vui lòng đăng nhập tại trang Đăng nhập quản trị!";
            } elseif (password_verify($pass, $row['mat_khau_bam'])) {
                // Mật khẩu đúng -> Tạo Session và chuyển hướng
                $_SESSION['idUser']    = $row['ma'];
                $_SESSION['username']  = $row['ten_dang_nhap'];
                $_SESSION['user_name'] = $row['ten_dang_nhap'];
                $_SESSION['hoten']     = $row['ho_ten'];
                $_SESSION['ho_ten']    = $row['ho_ten'];
                $_SESSION['vaitro']    = $row['vai_tro'];

                header("Location: trangchu.php");
                exit();
            } else {
                $loi = "Mật khẩu không chính xác!";
            }
        } else {
            // NẾU FALSE (Không tìm thấy tài khoản):
            $loi = "Tên đăng nhập không tồn tại!";
        }
    }
}
require_once __DIR__ . '/includes/giao_dien.php';
gd_dau([
    'tieu_de' => 'Đăng nhập: KAMI247',
    'mo_ta'   => 'Đăng nhập tài khoản KAMI247 để đặt món và theo dõi đơn hàng.',
    'trang'   => 'tai-khoan',
]);
?>
  <div class="app"><div class="wrap">
    <div class="xac-thuc">
      <figure class="xac-thuc__anh"><img src="assets/anh-web/mi-nuoc.jpg" alt="Tô mì nước nóng" width="720" height="540" data-source="client" data-subject="mì nước"></figure>
      <div class="xac-thuc__form">
        <div class="app__head" style="margin:0">
          <h1>Đăng nhập</h1>
          <p>Dùng tài khoản KAMI247 để đặt món và xem trạng thái đơn.</p>
        </div>
        <?php if (!empty($loi)): ?><p class="thong-bao loi" role="alert" style="margin:0"><?= gd_e($loi) ?></p><?php endif; ?>
        <?php if (!empty($thong_bao)): ?><p class="thong-bao ok" role="status" style="margin:0"><?= gd_e($thong_bao) ?></p><?php endif; ?>
        <form class="form" action="dangnhap.php" method="POST" data-fix="{n} ô cần sửa.">
          <div class="field">
            <label for="ten-dang-nhap">Tên đăng nhập</label>
            <input id="ten-dang-nhap" name="ten_dang_nhap" type="text" maxlength="50" autocomplete="username" required value="<?= isset($_POST['ten_dang_nhap']) ? gd_e($_POST['ten_dang_nhap']) : '' ?>" data-error="Nhập tên đăng nhập.">
          </div>
          <div class="field">
            <label for="mat-khau">Mật khẩu</label>
            <input id="mat-khau" name="mat_khau" type="password" maxlength="120" autocomplete="current-password" required data-error="Nhập mật khẩu.">
          </div>
          <div class="btn-row"><button class="btn btn--primary" type="submit" name="dangnhap" value="1">Đăng nhập</button></div>
          <p class="form__status" data-form-status></p>
        </form>
        <p class="xac-thuc__chuyen">Chưa có tài khoản? <a href="dangky.php">Tạo tài khoản</a></p>
        <p class="goi-y">Quản trị viên đăng nhập tại <a class="link" href="quantri_dangnhap.php">trang quản trị</a>.</p>
      </div>
    </div>
  </div></div>
<?php
gd_cuoi();
