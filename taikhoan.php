<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Trang tài khoản khách. Bắt buộc đăng nhập (idUser). Mục qua ?muc=: tong-quan, don-hang (có loc), ho-so, mat-khau.
 * Chi tiết một đơn qua ?don=<mã>, chỉ xem được đơn của chính mình (điều kiện ma_nguoi_dung trong câu SQL).
 * Các thao tác POST (luu_ho_so, doi_mat_khau, huy_don, dat_lai) đều kiểm tra mã CSRF. Hủy đơn chỉ được khi đơn còn Chờ xác nhận.
 */
/**
 * taikhoan.php — Trang tài khoản của khách hàng.
 *   ?muc=tong-quan (mặc định) · ?muc=don-hang [&loc=dang-xu-ly|da-giao|da-huy] · ?don=<mã đơn>
 *   ?muc=ho-so · ?muc=mat-khau
 * Thao tác (POST, có CSRF): luu_ho_so, doi_mat_khau, huy_don (khi đơn còn "Chờ xác nhận"), dat_lai.
 */
require_once __DIR__ . '/includes/giao_dien.php';

if (empty($_SESSION['idUser'])) {
    $_SESSION['thong_bao_dang_nhap'] = 'Vui lòng đăng nhập để xem tài khoản của bạn.';
    header('Location: dangnhap.php');
    exit;
}

$db = gd_db();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$ma_kh = (int)$_SESSION['idUser'];

const TK_TRANG_THAI = [
    'cho_xac_nhan'  => 'Chờ xác nhận',
    'da_xac_nhan'   => 'Đã xác nhận',
    'dang_dong_goi' => 'Đang đóng gói',
    'dang_giao'     => 'Đang giao',
    'da_giao'       => 'Đã giao',
    'da_huy'        => 'Đã hủy',
];
const TK_THANH_TOAN = ['chua_thanh_toan' => 'Chưa thanh toán', 'da_thanh_toan' => 'Đã thanh toán', 'da_hoan_tien' => 'Đã hoàn tiền'];
const TK_PTTT = ['thu_khi_nhan' => 'Trả khi nhận hàng', 'chuyen_khoan' => 'Chuyển khoản'];

function tk_nhan(string $khoa, array $bang): string
{
    return '<span class="nhan-tt ' . gd_e(str_replace('_', '-', $khoa)) . '">' . gd_e($bang[$khoa] ?? $khoa) . '</span>';
}

function tk_ngay(?string $s): string
{
    return $s ? date('d/m/Y H:i', strtotime($s)) : '—';
}

function tk_nguoi_dung(mysqli $db, int $ma): ?array
{
    $stmt = $db->prepare("SELECT ma, ten_dang_nhap, ho_ten, gmail, so_dien_thoai, mat_khau_bam, vai_tro, dang_hoat_dong FROM nguoi_dung WHERE ma = ? LIMIT 1");
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

function tk_don(mysqli $db, int $ma_kh, string $ma_don): ?array
{
    $stmt = $db->prepare(
        "SELECT d.*, g.ten_nguoi_nhan, g.so_dien_thoai_nguoi_nhan, g.dia_chi_giao_hang
           FROM don_hang d LEFT JOIN thong_tin_giao_hang g ON g.ma_don = d.ma
          WHERE d.ma_don_hang = ? AND d.ma_nguoi_dung = ? LIMIT 1"
    );
    $stmt->bind_param('si', $ma_don, $ma_kh);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

$nd = tk_nguoi_dung($db, $ma_kh);
if (!$nd || (int)$nd['dang_hoat_dong'] !== 1 || $nd['vai_tro'] !== 'khach_hang') {
    // tài khoản bị xóa, bị khóa hoặc là quản trị: thoát phiên khách
    unset($_SESSION['idUser'], $_SESSION['username'], $_SESSION['user_name'], $_SESSION['hoten'], $_SESSION['ho_ten'], $_SESSION['vaitro']);
    $_SESSION['thong_bao_dang_nhap'] = 'Phiên đăng nhập đã hết. Vui lòng đăng nhập lại.';
    header('Location: dangnhap.php');
    exit;
}

if (empty($_SESSION['csrf_khach'])) {
    $_SESSION['csrf_khach'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['csrf_khach'];
$o_csrf = '<input type="hidden" name="csrf" value="' . gd_e($csrf) . '">';

$muc = is_string($_GET['muc'] ?? null) ? $_GET['muc'] : 'tong-quan';
$ma_don_xem = is_string($_GET['don'] ?? null) ? trim($_GET['don']) : '';
if ($ma_don_xem !== '') {
    $muc = 'don-hang';
}
if (!in_array($muc, ['tong-quan', 'don-hang', 'ho-so', 'mat-khau'], true)) {
    $muc = 'tong-quan';
}

$loi = [];
$bao_ok = $_SESSION['tk_bao'] ?? '';
unset($_SESSION['tk_bao']);
$form_hs = ['ho_ten' => (string)$nd['ho_ten'], 'gmail' => (string)$nd['gmail'], 'so_dien_thoai' => (string)$nd['so_dien_thoai']];

/* ---------------------------------------------------------------- thao tác */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = $_POST['csrf'] ?? '';
    $hanh_dong = is_string($_POST['hanh_dong'] ?? null) ? $_POST['hanh_dong'] : '';
    if (!is_string($t) || !hash_equals($csrf, $t)) {
        $loi[] = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } elseif ($hanh_dong === 'luu_ho_so') {
        $muc = 'ho-so';
        $form_hs = [
            'ho_ten'        => trim((string)($_POST['ho_ten'] ?? '')),
            'gmail'         => strtolower(trim((string)($_POST['gmail'] ?? ''))),
            'so_dien_thoai' => trim((string)($_POST['so_dien_thoai'] ?? '')),
        ];
        $sdt = preg_replace('/[\s.\-()]/', '', $form_hs['so_dien_thoai']);
        if (preg_match('/^0[1-9][0-9]{8,9}$/', $sdt)) {
            $sdt = '+84' . substr($sdt, 1);
        }
        $form_hs['so_dien_thoai'] = $sdt;
        if (mb_strlen($form_hs['ho_ten'], 'UTF-8') > 120) {
            $loi[] = 'Họ và tên tối đa 120 ký tự.';
        }
        if (!filter_var($form_hs['gmail'], FILTER_VALIDATE_EMAIL) || strlen($form_hs['gmail']) > 254) {
            $loi[] = 'Email chưa đúng. Ví dụ: ten@gmail.com.';
        }
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $sdt)) {
            $loi[] = 'Số điện thoại chưa đúng. Nhập dạng 0901234567 hoặc +84901234567.';
        }
        if (!$loi) {
            $ho_ten = $form_hs['ho_ten'] === '' ? null : $form_hs['ho_ten'];
            try {
                $stmt = $db->prepare("UPDATE nguoi_dung SET ho_ten = ?, gmail = ?, so_dien_thoai = ? WHERE ma = ?");
                $stmt->bind_param('sssi', $ho_ten, $form_hs['gmail'], $sdt, $ma_kh);
                $stmt->execute();
                $stmt->close();
                $_SESSION['ho_ten'] = $_SESSION['hoten'] = $ho_ten;
                $_SESSION['tk_bao'] = 'Đã lưu hồ sơ.';
                header('Location: taikhoan.php?muc=ho-so');
                exit;
            } catch (mysqli_sql_exception $e) {
                if ($e->getCode() !== 1062) {
                    throw $e;
                }
                $loi[] = strpos($e->getMessage(), 'duy_nhat_nguoi_dung_2') !== false
                    ? 'Email này đã có tài khoản khác dùng.'
                    : 'Số điện thoại này đã có tài khoản khác dùng.';
            }
        }
    } elseif ($hanh_dong === 'doi_mat_khau') {
        $muc = 'mat-khau';
        $cu = (string)($_POST['mat_khau_cu'] ?? '');
        $moi = (string)($_POST['mat_khau_moi'] ?? '');
        $lai = (string)($_POST['nhap_lai'] ?? '');
        if (!password_verify($cu, (string)$nd['mat_khau_bam'])) {
            $loi[] = 'Mật khẩu hiện tại chưa đúng.';
        } elseif (strlen($moi) < 8) {
            $loi[] = 'Mật khẩu mới cần ít nhất 8 ký tự.';
        } elseif ($moi !== $lai) {
            $loi[] = 'Hai lần nhập mật khẩu mới chưa giống nhau.';
        } elseif (password_verify($moi, (string)$nd['mat_khau_bam'])) {
            $loi[] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        } else {
            $bam = password_hash($moi, PASSWORD_BCRYPT);
            $stmt = $db->prepare("UPDATE nguoi_dung SET mat_khau_bam = ? WHERE ma = ?");
            $stmt->bind_param('si', $bam, $ma_kh);
            $stmt->execute();
            $stmt->close();
            session_regenerate_id(true);
            $_SESSION['tk_bao'] = 'Đã đổi mật khẩu. Lần sau hãy đăng nhập bằng mật khẩu mới.';
            header('Location: taikhoan.php?muc=mat-khau');
            exit;
        }
    } elseif ($hanh_dong === 'huy_don') {
        $ma_don = trim((string)($_POST['ma_don_hang'] ?? ''));
        $ly_do = trim((string)($_POST['ly_do'] ?? ''));
        $ly_do = $ly_do === '' ? 'Khách tự hủy trên web' : 'Khách hủy: ' . $ly_do;
        if (mb_strlen($ly_do, 'UTF-8') > 500) {
            $ly_do = mb_substr($ly_do, 0, 500, 'UTF-8');
        }
        $stmt = $db->prepare(
            "UPDATE don_hang SET trang_thai = 'da_huy', thoi_diem_huy = NOW(6), ly_do_huy = ?
              WHERE ma_don_hang = ? AND ma_nguoi_dung = ? AND trang_thai = 'cho_xac_nhan'"
        );
        $stmt->bind_param('ssi', $ly_do, $ma_don, $ma_kh);
        $stmt->execute();
        $doi = $stmt->affected_rows;
        $stmt->close();
        $_SESSION['tk_bao'] = $doi ? 'Đã hủy đơn ' . $ma_don . '.' : '';
        if (!$doi) {
            $_SESSION['tk_bao_loi'] = 'Đơn này không còn hủy được (cửa hàng đã xác nhận). Hãy liên hệ cửa hàng nếu cần.';
        }
        header('Location: taikhoan.php?don=' . rawurlencode($ma_don));
        exit;
    } elseif ($hanh_dong === 'dat_lai') {
        $ma_don = trim((string)($_POST['ma_don_hang'] ?? ''));
        $don = tk_don($db, $ma_kh, $ma_don);
        $them = 0;
        if ($don) {
            $stmt = $db->prepare(
                "SELECT c.so_luong, sp.duong_dan, sp.ten, sp.gia_ban, sp.quy_cach, sp.duong_dan_anh
                   FROM chi_tiet_don_hang c JOIN san_pham sp ON sp.ma = c.ma_san_pham AND sp.dang_hoat_dong = 1
                  WHERE c.ma_don = ?"
            );
            $stmt->bind_param('i', $don['ma']);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
                $k = $r['duong_dan'];
                if (isset($_SESSION['gio_hang'][$k])) {
                    $_SESSION['gio_hang'][$k]['so_luong'] += (int)$r['so_luong'];
                } else {
                    $_SESSION['gio_hang'][$k] = ['ma_sp' => $k, 'ten' => $r['ten'], 'gia' => (int)$r['gia_ban'], 'quy_cach' => $r['quy_cach'],
                                                 'anh' => $r['duong_dan_anh'] ?: 'assets/anh-web/cua-hang.jpg', 'so_luong' => (int)$r['so_luong']];
                }
                $them++;
            }
            $stmt->close();
        }
        if ($them) {
            header('Location: dathang.php');
        } else {
            $_SESSION['tk_bao_loi'] = 'Các món trong đơn này đã ngừng bán nên không thêm lại vào giỏ được.';
            header('Location: taikhoan.php?don=' . rawurlencode($ma_don));
        }
        exit;
    }
}
$bao_loi = $_SESSION['tk_bao_loi'] ?? '';
unset($_SESSION['tk_bao_loi']);
if ($bao_loi !== '') {
    $loi[] = $bao_loi;
}

/* ---------------------------------------------------------------- dữ liệu */
$stmt = $db->prepare(
    "SELECT COUNT(*) AS tong,
            COALESCE(SUM(trang_thai IN ('cho_xac_nhan','da_xac_nhan','dang_dong_goi','dang_giao')), 0) AS dang_xu_ly,
            COALESCE(SUM(CASE WHEN trang_thai = 'da_giao' THEN tong_thanh_toan END), 0) AS da_chi
       FROM don_hang WHERE ma_nguoi_dung = ?"
);
$stmt->bind_param('i', $ma_kh);
$stmt->execute();
$so = $stmt->get_result()->fetch_assoc();
$stmt->close();

$loc = is_string($_GET['loc'] ?? null) ? $_GET['loc'] : '';
$dieu_kien_loc = [
    'dang-xu-ly' => "AND d.trang_thai IN ('cho_xac_nhan','da_xac_nhan','dang_dong_goi','dang_giao')",
    'da-giao'    => "AND d.trang_thai = 'da_giao'",
    'da-huy'     => "AND d.trang_thai = 'da_huy'",
];
if (!isset($dieu_kien_loc[$loc])) {
    $loc = '';
}
$gioi_han = $muc === 'tong-quan' ? 3 : 100;
$stmt = $db->prepare(
    "SELECT d.ma, d.ma_don_hang, d.trang_thai, d.trang_thai_thanh_toan, d.tong_thanh_toan, d.thoi_diem_dat_hang,
            (SELECT COALESCE(SUM(c.so_luong), 0) FROM chi_tiet_don_hang c WHERE c.ma_don = d.ma) AS so_mon,
            (SELECT GROUP_CONCAT(c.ten_san_pham_luc_dat ORDER BY c.ma SEPARATOR ', ') FROM chi_tiet_don_hang c WHERE c.ma_don = d.ma) AS ten_mon
       FROM don_hang d WHERE d.ma_nguoi_dung = ? " . ($muc === 'don-hang' ? ($dieu_kien_loc[$loc] ?? '') : '') . "
      ORDER BY d.ma DESC LIMIT " . $gioi_han
);
$stmt->bind_param('i', $ma_kh);
$stmt->execute();
$ds_don = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$don = null;
$dong_don = [];
if ($ma_don_xem !== '') {
    $don = tk_don($db, $ma_kh, $ma_don_xem);
    if ($don) {
        $stmt = $db->prepare(
            "SELECT c.*, sp.duong_dan, sp.dang_hoat_dong FROM chi_tiet_don_hang c
               LEFT JOIN san_pham sp ON sp.ma = c.ma_san_pham WHERE c.ma_don = ? ORDER BY c.ma"
        );
        $stmt->bind_param('i', $don['ma']);
        $stmt->execute();
        $dong_don = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $loi[] = 'Không tìm thấy đơn ' . $ma_don_xem . ' trong tài khoản của bạn.';
    }
}

$ten_hien = trim((string)$nd['ho_ten']) !== '' ? (string)$nd['ho_ten'] : (string)$nd['ten_dang_nhap'];
$tieu_de = ['tong-quan' => 'Tài khoản', 'don-hang' => $don ? 'Đơn ' . $don['ma_don_hang'] : 'Đơn hàng', 'ho-so' => 'Hồ sơ', 'mat-khau' => 'Đổi mật khẩu'][$muc];

gd_dau([
    'tieu_de' => $tieu_de . ': tài khoản KAMI247',
    'mo_ta'   => 'Đơn hàng, hồ sơ và mật khẩu của bạn tại KAMI247.',
    'trang'   => 'tai-khoan',
]);

$menu = [
    'tong-quan' => ['taikhoan.php', 'Tổng quan'],
    'don-hang'  => ['taikhoan.php?muc=don-hang', 'Đơn hàng'],
    'ho-so'     => ['taikhoan.php?muc=ho-so', 'Hồ sơ'],
    'mat-khau'  => ['taikhoan.php?muc=mat-khau', 'Mật khẩu'],
];

/** Một dòng đơn trong danh sách. */
$in_don = function (array $d): void {
    $ten = (string)$d['ten_mon'];
    if (mb_strlen($ten, 'UTF-8') > 70) {
        $ten = mb_substr($ten, 0, 68, 'UTF-8') . '…';
    }
    ?>
    <li>
      <div class="ds-don__ma"><a href="taikhoan.php?don=<?= rawurlencode($d['ma_don_hang']) ?>"><?= gd_e($d['ma_don_hang']) ?></a><small><?= gd_e(tk_ngay($d['thoi_diem_dat_hang'])) ?> · <?= (int)$d['so_mon'] ?> món</small></div>
      <div class="ds-don__mon muted"><?= gd_e($ten) ?></div>
      <div class="ds-don__tt"><?= tk_nhan($d['trang_thai'], TK_TRANG_THAI) ?></div>
      <div class="ds-don__tien"><?= gd_tien($d['tong_thanh_toan']) ?></div>
    </li>
    <?php
};
?>
  <div class="app"><div class="wrap">
    <div class="app__head">
      <nav class="duong-dan-trang" aria-label="Vị trí"><a href="trangchu.php">Trang chủ</a><span aria-hidden="true">/</span><?php if ($muc === 'tong-quan'): ?><span aria-current="page">Tài khoản</span><?php else: ?><a href="taikhoan.php">Tài khoản</a><span aria-hidden="true">/</span><?php if ($don): ?><a href="taikhoan.php?muc=don-hang">Đơn hàng</a><span aria-hidden="true">/</span><?php endif; ?><span aria-current="page"><?= gd_e($tieu_de) ?></span><?php endif; ?></nav>
      <h1><?= $muc === 'tong-quan' ? 'Chào, ' . gd_e($ten_hien) : gd_e($tieu_de) ?></h1>
    </div>

    <div class="tk">
      <nav class="tk__menu" aria-label="Tài khoản">
        <div class="tk__ban"><strong><?= gd_e($ten_hien) ?></strong><span><?= gd_e($nd['ten_dang_nhap']) ?></span></div>
        <?php foreach ($menu as $k => [$href, $nhan]): ?>
          <a href="<?= gd_e($href) ?>"<?= $k === $muc ? ' aria-current="page"' : '' ?>><?= gd_e($nhan) ?></a>
        <?php endforeach; ?>
        <a href="dangnhap.php?logout=1">Đăng xuất</a>
      </nav>

      <div class="tk__nd">
        <?php if ($bao_ok !== ''): ?><p class="thong-bao ok" role="status"><?= gd_e($bao_ok) ?></p><?php endif; ?>
        <?php if ($loi): ?><div class="thong-bao loi" role="alert"><?php foreach ($loi as $l): ?><p><?= gd_e($l) ?></p><?php endforeach; ?></div><?php endif; ?>

<?php if ($muc === 'tong-quan'): ?>
        <dl class="so-lieu">
          <div><dt>Tổng số đơn</dt><dd><?= (int)$so['tong'] ?></dd></div>
          <div><dt>Đang xử lý</dt><dd><?= (int)$so['dang_xu_ly'] ?></dd></div>
          <div><dt>Đã nhận (đơn đã giao)</dt><dd><?= gd_tien($so['da_chi']) ?></dd></div>
        </dl>
        <section class="hop-nd" aria-labelledby="gan-day-h">
          <div class="mon-moi__head" style="margin-bottom: var(--s-4)"><h2 id="gan-day-h" style="font: var(--display-weight) var(--t-h3)/1.2 var(--font-display)">Đơn gần đây</h2><?php if ($ds_don): ?><a class="link" href="taikhoan.php?muc=don-hang">Xem tất cả đơn</a><?php endif; ?></div>
          <?php if ($ds_don): ?>
            <ul class="ds-don"><?php foreach ($ds_don as $d) { $in_don($d); } ?></ul>
          <?php else: ?>
            <p class="muted">Bạn chưa có đơn nào. Đơn bạn đặt sẽ hiện ở đây cùng trạng thái giao hàng.</p>
            <p style="margin-top: var(--s-4)"><a class="btn btn--primary" href="danhmuc.php"><?= gd_e(GD_HANH_DONG) ?></a></p>
          <?php endif; ?>
        </section>
        <section class="hop-nd" aria-labelledby="ho-so-h">
          <h2 id="ho-so-h">Hồ sơ</h2>
          <dl class="cap-tt">
            <div><dt>Họ và tên</dt><dd><?= gd_e($nd['ho_ten'] ?: 'Chưa có') ?></dd></div>
            <div><dt>Tên đăng nhập</dt><dd><?= gd_e($nd['ten_dang_nhap']) ?></dd></div>
            <div><dt>Email</dt><dd><?= gd_e($nd['gmail']) ?></dd></div>
            <div><dt>Số điện thoại</dt><dd><?= gd_e($nd['so_dien_thoai']) ?></dd></div>
          </dl>
          <p style="margin-top: var(--s-5)"><a class="link" href="taikhoan.php?muc=ho-so">Sửa hồ sơ</a></p>
        </section>

<?php elseif ($muc === 'don-hang' && $don): ?>
        <?php
          $buoc = ['cho_xac_nhan', 'da_xac_nhan', 'dang_dong_goi', 'dang_giao', 'da_giao'];
          $vi_tri = array_search($don['trang_thai'], $buoc, true);
        ?>
        <section class="hop-nd" aria-labelledby="don-h">
          <div class="mon-moi__head" style="margin-bottom: var(--s-3)">
            <h2 id="don-h" style="font: var(--display-weight) var(--t-h3)/1.2 var(--font-display)">Đơn <?= gd_e($don['ma_don_hang']) ?></h2>
            <div><?= tk_nhan($don['trang_thai'], TK_TRANG_THAI) ?> <?= tk_nhan($don['trang_thai_thanh_toan'], TK_THANH_TOAN) ?></div>
          </div>
          <p class="muted">Đặt lúc <?= gd_e(tk_ngay($don['thoi_diem_dat_hang'])) ?></p>
          <?php if ($don['trang_thai'] === 'da_huy'): ?>
            <p class="thong-bao loi" style="margin-top: var(--s-4)">Đơn đã hủy lúc <?= gd_e(tk_ngay($don['thoi_diem_huy'])) ?>. <?= gd_e($don['ly_do_huy']) ?></p>
          <?php else: ?>
            <ol class="moc-don" aria-label="Tiến trình đơn">
              <?php foreach ($buoc as $i => $b): ?>
                <li class="<?= $vi_tri !== false && $i <= $vi_tri ? 'xong' : '' ?>"<?= $i === $vi_tri ? ' aria-current="step"' : '' ?>><?= gd_e(TK_TRANG_THAI[$b]) ?></li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>

          <div>
            <?php foreach ($dong_don as $c): ?>
            <div class="dong-don">
              <img src="<?= gd_e($c['duong_dan_anh'] ?: 'assets/anh-web/cua-hang.jpg') ?>" alt="" width="64" height="48" loading="lazy">
              <div><?php if (!empty($c['duong_dan']) && (int)$c['dang_hoat_dong'] === 1): ?><a class="link" href="chitietsanpham.php?sp=<?= rawurlencode($c['duong_dan']) ?>"><?= gd_e($c['ten_san_pham_luc_dat']) ?></a><?php else: ?><?= gd_e($c['ten_san_pham_luc_dat']) ?><?php endif; ?>
                <small><?= gd_e($c['quy_cach'] ?? '') ?><?= $c['quy_cach'] ? ' · ' : '' ?><?= (int)$c['so_luong'] ?> × <?= gd_tien($c['don_gia']) ?></small></div>
              <div class="tien"><?= gd_tien($c['thanh_tien']) ?></div>
            </div>
            <?php endforeach; ?>
          </div>
          <div class="tong-tien">
            <div><span>Tiền hàng</span><span><?= gd_tien($don['tien_hang']) ?></span></div>
            <div><span>Phí giao</span><span><?= gd_tien($don['phi_giao_hang']) ?></span></div>
            <?php if ((float)$don['tien_giam_gia'] > 0): ?><div><span>Giảm giá</span><span>−<?= gd_tien($don['tien_giam_gia']) ?></span></div><?php endif; ?>
            <div><span>Tổng thanh toán</span><span><?= gd_tien($don['tong_thanh_toan']) ?></span></div>
          </div>
        </section>

        <section class="hop-nd" aria-labelledby="giao-h">
          <h2 id="giao-h">Giao hàng và thanh toán</h2>
          <dl class="cap-tt">
            <div><dt>Người nhận</dt><dd><?= gd_e($don['ten_nguoi_nhan'] ?? '—') ?></dd></div>
            <div><dt>Điện thoại</dt><dd><?= gd_e($don['so_dien_thoai_nguoi_nhan'] ?? '—') ?></dd></div>
            <div><dt>Địa chỉ</dt><dd><?= gd_e($don['dia_chi_giao_hang'] ?? '—') ?></dd></div>
            <div><dt>Cách trả tiền</dt><dd><?= gd_e(TK_PTTT[$don['phuong_thuc_thanh_toan']] ?? $don['phuong_thuc_thanh_toan']) ?></dd></div>
            <?php if (!empty($don['ghi_chu_khach_hang'])): ?><div><dt>Ghi chú của bạn</dt><dd><?= gd_e($don['ghi_chu_khach_hang']) ?></dd></div><?php endif; ?>
            <?php if (!empty($don['thoi_diem_giao_thanh_cong'])): ?><div><dt>Giao xong lúc</dt><dd><?= gd_e(tk_ngay($don['thoi_diem_giao_thanh_cong'])) ?></dd></div><?php endif; ?>
          </dl>
        </section>

        <div class="btn-row">
          <form method="post" action="taikhoan.php" style="display:inline"><?= $o_csrf ?><input type="hidden" name="hanh_dong" value="dat_lai"><input type="hidden" name="ma_don_hang" value="<?= gd_e($don['ma_don_hang']) ?>"><button class="btn btn--primary" type="submit">Đặt lại các món này</button></form>
          <a class="btn btn--secondary" href="taikhoan.php?muc=don-hang">Về danh sách đơn</a>
        </div>
        <?php if ($don['trang_thai'] === 'cho_xac_nhan'): ?>
        <form class="hop-nd form" method="post" action="taikhoan.php" data-fix="{n} ô cần sửa." onsubmit="return confirm('Hủy đơn <?= gd_e($don['ma_don_hang']) ?>?');">
          <?= $o_csrf ?><input type="hidden" name="hanh_dong" value="huy_don"><input type="hidden" name="ma_don_hang" value="<?= gd_e($don['ma_don_hang']) ?>">
          <p style="grid-column: 1 / -1"><strong>Hủy đơn này</strong><br><span class="muted">Đơn còn hủy được khi cửa hàng chưa xác nhận.</span></p>
          <div class="field field--full"><label for="ly-do">Lý do (không bắt buộc)</label><input id="ly-do" name="ly_do" type="text" maxlength="200"></div>
          <div class="btn-row"><button class="btn btn--secondary" type="submit">Hủy đơn</button></div>
        </form>
        <?php endif; ?>

<?php elseif ($muc === 'don-hang'): ?>
        <nav class="chip-dm" aria-label="Lọc đơn">
          <a href="taikhoan.php?muc=don-hang"<?= $loc === '' ? ' aria-current="page"' : '' ?>>Tất cả</a>
          <a href="taikhoan.php?muc=don-hang&amp;loc=dang-xu-ly"<?= $loc === 'dang-xu-ly' ? ' aria-current="page"' : '' ?>>Đang xử lý</a>
          <a href="taikhoan.php?muc=don-hang&amp;loc=da-giao"<?= $loc === 'da-giao' ? ' aria-current="page"' : '' ?>>Đã giao</a>
          <a href="taikhoan.php?muc=don-hang&amp;loc=da-huy"<?= $loc === 'da-huy' ? ' aria-current="page"' : '' ?>>Đã hủy</a>
        </nav>
        <section class="hop-nd" aria-label="Danh sách đơn">
          <?php if ($ds_don): ?>
            <ul class="ds-don"><?php foreach ($ds_don as $d) { $in_don($d); } ?></ul>
          <?php else: ?>
            <p class="muted"><?= $loc === '' ? 'Bạn chưa có đơn nào.' : 'Không có đơn nào ở mục này.' ?></p>
            <?php if ($loc === ''): ?><p style="margin-top: var(--s-4)"><a class="btn btn--primary" href="danhmuc.php"><?= gd_e(GD_HANH_DONG) ?></a></p><?php endif; ?>
          <?php endif; ?>
        </section>

<?php elseif ($muc === 'ho-so'): ?>
        <form class="hop-nd form" method="post" action="taikhoan.php?muc=ho-so" data-fix="{n} ô cần sửa.">
          <?= $o_csrf ?><input type="hidden" name="hanh_dong" value="luu_ho_so">
          <div class="field field--full"><label for="tk-ten-dn">Tên đăng nhập</label><input id="tk-ten-dn" type="text" value="<?= gd_e($nd['ten_dang_nhap']) ?>" readonly><span class="goi-y">Tên đăng nhập không đổi được.</span></div>
          <div class="field field--full"><label for="tk-ho-ten">Họ và tên</label><input id="tk-ho-ten" name="ho_ten" type="text" maxlength="120" autocomplete="name" value="<?= gd_e($form_hs['ho_ten']) ?>"></div>
          <div class="field"><label for="tk-email">Email</label><input id="tk-email" name="gmail" type="email" maxlength="254" autocomplete="email" required value="<?= gd_e($form_hs['gmail']) ?>" data-error="Nhập email có dấu @, ví dụ ten@gmail.com."></div>
          <div class="field"><label for="tk-sdt">Số điện thoại</label><input id="tk-sdt" name="so_dien_thoai" type="tel" maxlength="20" autocomplete="tel" required value="<?= gd_e($form_hs['so_dien_thoai']) ?>" data-error="Nhập số điện thoại, ví dụ 0901234567."><span class="goi-y">0901234567 hoặc +84901234567.</span></div>
          <div class="btn-row"><button class="btn btn--primary" type="submit">Lưu hồ sơ</button></div>
          <p class="form__status" data-form-status></p>
        </form>

<?php elseif ($muc === 'mat-khau'): ?>
        <form class="hop-nd form" method="post" action="taikhoan.php?muc=mat-khau" data-fix="{n} ô cần sửa.">
          <?= $o_csrf ?><input type="hidden" name="hanh_dong" value="doi_mat_khau">
          <input type="text" name="username" value="<?= gd_e($nd['ten_dang_nhap']) ?>" autocomplete="username" hidden>
          <div class="field field--full"><label for="mk-cu">Mật khẩu hiện tại</label><input id="mk-cu" name="mat_khau_cu" type="password" autocomplete="current-password" required data-error="Nhập mật khẩu bạn đang dùng."></div>
          <div class="field"><label for="mk-moi">Mật khẩu mới</label><input id="mk-moi" name="mat_khau_moi" type="password" autocomplete="new-password" minlength="8" required data-error="Mật khẩu mới cần ít nhất 8 ký tự."><span class="goi-y">Ít nhất 8 ký tự.</span></div>
          <div class="field"><label for="mk-lai">Nhập lại mật khẩu mới</label><input id="mk-lai" name="nhap_lai" type="password" autocomplete="new-password" minlength="8" required data-error="Nhập lại mật khẩu mới."></div>
          <div class="btn-row"><button class="btn btn--primary" type="submit">Đổi mật khẩu</button></div>
          <p class="form__status" data-form-status></p>
        </form>
<?php endif; ?>
      </div>
    </div>
  </div></div>
<?php
gd_cuoi();
