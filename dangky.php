<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Đăng ký khách hàng. Khi POST: làm sạch dữ liệu (email chữ thường, số điện thoại đổi sang +84...),
 * kiểm tra định dạng, KiemTraTrung() để chặn trùng tên đăng nhập/email/số điện thoại, băm mật khẩu bcrypt,
 * rồi XuLyDangKy() (includes/kami247.php) ghi vào nguoi_dung với vai_tro = khach_hang. Xong thì chuyển sang dangnhap.php.
 */
ob_start();
session_start();
require_once 'includes/kami247.php';
$tt = new ketnoi;
$loi ="";
$thong_bao = "";

if (isset($_POST['dangky'])) {
    $user = trim($_POST['ten_dang_nhap']);
    $hoten = trim($_POST['ho_ten']);
    $gmail = strtolower(trim($_POST['gmail']));
    // Số Việt Nam dạng 0901234567 được đổi sang +84901234567 (giống trang đặt hàng và trang tài khoản).
    $sdt = preg_replace('/[\s.\-()]/', '', trim((string)$_POST['so_dien_thoai']));
    if (preg_match('/^0[1-9][0-9]{8,9}$/', $sdt)) {
        $sdt = '+84' . substr($sdt, 1);
    }
    $pass = $_POST['mat_khau'];
    $nhap_lai = $_POST['nhap_lai_mat_khau'];

    if (empty($user) || empty($gmail) || empty($sdt) || empty($pass)) {
        $loi = "Vui lòng điền đầy đủ các trường bắt buộc!";
    } elseif (!preg_match('/^[a-z0-9_.-]{3,50}$/', $user)) {
        $loi = "Tên đăng nhập từ 3–50 ký tự, chỉ gồm chữ thường không dấu, số, '.', '_' hoặc '-'!";
    } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
        $loi = "Định dạng Email không hợp lệ!";
    } elseif (!preg_match('/^[+][1-9][0-9]{7,14}$/', $sdt)) {
        $loi = "Số điện thoại chưa đúng. Nhập dạng 0901234567 hoặc +84901234567.";
    } elseif ($pass !== $nhap_lai) {
        $loi = "Mật khẩu nhập lại không trùng khớp!";
    } else {
        // 3. Kiểm tra trùng lặp thông tin trong CSDL
        $kq = $tt->KiemTraTrung($user, $gmail, $sdt);

        if ($kq && mysqli_num_rows($kq) > 0) {
            $row = $kq->fetch_assoc();
            if ($row['ten_dang_nhap'] === $user) {
                $loi = "Tên đăng nhập đã được sử dụng!";
            } elseif (strtolower($row['gmail']) === $gmail) {
                $loi = "Địa chỉ Email đã được đăng ký!";
            } else {
                $loi = "Số điện thoại đã được đăng ký!";
            }
        } else {
            // 4. Mã hóa mật khẩu an toàn với Bcrypt
            $pass_bam = password_hash($pass, PASSWORD_BCRYPT);

            // 5. Gọi hàm thêm người dùng mới vào CSDL
            $kq = $tt->XuLyDangKy($user, $hoten, $gmail, $sdt, $pass_bam);

            if ($kq) {
                $_SESSION['thong_bao_dang_nhap'] = "Tạo tài khoản thành công! Vui lòng đăng nhập.";
                header("Location: dangnhap.php");
                exit();
            } else {
                $loi = "Đăng ký thất bại do lỗi hệ thống CSDL!";
            }
        }
    }
}
require_once __DIR__ . '/includes/giao_dien.php';
gd_dau([
    'tieu_de' => 'Tạo tài khoản: KAMI247',
    'mo_ta'   => 'Tạo tài khoản KAMI247 để đặt món, lưu địa chỉ và theo dõi đơn hàng.',
    'trang'   => 'tai-khoan',
]);
?>
  <div class="app"><div class="wrap">
    <div class="xac-thuc">
      <figure class="xac-thuc__anh"><img src="assets/anh-web/tra-dao.jpg" alt="Ly trà đào có đá" width="720" height="540" data-source="client" data-subject="trà đào"></figure>
      <div class="xac-thuc__form">
        <div class="app__head" style="margin:0">
          <h1>Tạo tài khoản</h1>
          <p>Tài khoản dùng để đặt món và xem lại các đơn đã đặt.</p>
        </div>
        <?php if (!empty($loi)): ?><p class="thong-bao loi" role="alert" style="margin:0"><?= gd_e($loi) ?></p><?php endif; ?>
        <form class="form" action="dangky.php" method="POST" data-fix="{n} ô cần sửa." style="grid-template-columns: repeat(2, minmax(0, 1fr))">
          <div class="field field--full">
            <label for="ten-dang-nhap">Tên đăng nhập</label>
            <input id="ten-dang-nhap" name="ten_dang_nhap" type="text" maxlength="50" autocomplete="username" required pattern="[a-z0-9_.\-]{3,50}" value="<?= isset($_POST['ten_dang_nhap']) ? gd_e($_POST['ten_dang_nhap']) : '' ?>" data-error="3 tới 50 ký tự: chữ thường không dấu, số, dấu chấm, gạch dưới hoặc gạch ngang.">
            <span class="goi-y">Chữ thường không dấu, số, dấu chấm, gạch dưới hoặc gạch ngang.</span>
          </div>
          <div class="field field--full">
            <label for="ho-ten">Họ và tên</label>
            <input id="ho-ten" name="ho_ten" type="text" maxlength="120" autocomplete="name" value="<?= isset($_POST['ho_ten']) ? gd_e($_POST['ho_ten']) : '' ?>">
          </div>
          <div class="field">
            <label for="email">Email</label>
            <input id="email" name="gmail" type="email" maxlength="254" autocomplete="email" required value="<?= isset($_POST['gmail']) ? gd_e($_POST['gmail']) : '' ?>" data-error="Nhập email có dấu @, ví dụ ten@gmail.com.">
          </div>
          <div class="field">
            <label for="dien-thoai">Số điện thoại</label>
            <input id="dien-thoai" name="so_dien_thoai" type="tel" maxlength="20" autocomplete="tel" required value="<?= isset($_POST['so_dien_thoai']) ? gd_e($_POST['so_dien_thoai']) : '' ?>" data-error="Nhập số điện thoại, ví dụ 0901234567.">
            <span class="goi-y">0901234567 hoặc +84901234567.</span>
          </div>
          <div class="field">
            <label for="mat-khau">Mật khẩu</label>
            <input id="mat-khau" name="mat_khau" type="password" maxlength="120" autocomplete="new-password" required data-error="Nhập mật khẩu.">
          </div>
          <div class="field">
            <label for="nhap-lai">Nhập lại mật khẩu</label>
            <input id="nhap-lai" name="nhap_lai_mat_khau" type="password" maxlength="120" autocomplete="new-password" required data-error="Nhập lại mật khẩu.">
          </div>
          <div class="btn-row"><button class="btn btn--primary" type="submit" name="dangky" value="1">Tạo tài khoản</button></div>
          <p class="form__status" data-form-status></p>
        </form>
        <p class="xac-thuc__chuyen">Đã có tài khoản? <a href="dangnhap.php">Đăng nhập</a></p>
      </div>
    </div>
  </div></div>
<?php
gd_cuoi();
