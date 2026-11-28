<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Hàm dùng chung cho toàn bộ trang quản trị: qt_bao_ve() (kiểm tra quyền và mở kết nối, bật báo lỗi exception),
 * CSRF (qt_csrf, qt_csrf_input, qt_csrf_hop_le), flash message (qt_bao, qt_in_bao), đọc tham số an toàn (qt_chuoi, qt_doc_so),
 * lọc và phân trang (qt_loc_tu_get, qt_phan_trang), khung đầu và chân trang quản trị (qt_dau_trang, qt_chan_trang).
 */
/**
 * includes/quantri_chung.php — Dùng chung cho các trang quản lý
 * (quanlysanpham.php, quanlydonhang.php, quanlynguoidung.php).
 *
 * Gồm: bảo vệ trang (chỉ quản trị đăng nhập ở quantri_dangnhap.php), CSRF,
 * thông báo sau thao tác, nhãn trạng thái, phân trang và khung giao diện.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/kami247.php';

/** Lỗi do người nhập sai: hiện nguyên văn cho quản trị viên. */
class LoiNhapLieu extends Exception
{
}

const QT_TRANG_THAI_DON = [
    'cho_xac_nhan'  => 'Chờ xác nhận',
    'da_xac_nhan'   => 'Đã xác nhận',
    'dang_dong_goi' => 'Đang đóng gói',
    'dang_giao'     => 'Đang giao',
    'da_giao'       => 'Đã giao',
    'da_huy'        => 'Đã hủy',
];
const QT_TRANG_THAI_TT = [
    'chua_thanh_toan' => 'Chưa thanh toán',
    'da_thanh_toan'   => 'Đã thanh toán',
    'da_hoan_tien'    => 'Đã hoàn tiền',
];
const QT_PHUONG_THUC = [
    'thu_khi_nhan' => 'Thanh toán khi nhận hàng (COD)',
    'chuyen_khoan' => 'Chuyển khoản ngân hàng',
];

function qt_e($v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function qt_chuyen(string $url): void
{
    header('Location: ' . $url);
    exit();
}

/**
 * Chặn người chưa đăng nhập quản trị. Trả về [kết nối CSDL, hồ sơ quản trị viên].
 */
function qt_bao_ve(): array
{
    $tt = new ketnoi;
    $db = $tt->db;
    $db->set_charset('utf8mb4');
    // Từ đây mọi lỗi SQL ném mysqli_sql_exception để không bị bỏ qua âm thầm.
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $ma = (int)($_SESSION['idQuanTri'] ?? 0);
    if ($ma <= 0) {
        qt_chuyen('quantri_dangnhap.php');
    }

    $stmt = $db->prepare(
        "SELECT ma, ten_dang_nhap, ho_ten, vai_tro, dang_hoat_dong
           FROM nguoi_dung WHERE ma = ? LIMIT 1"
    );
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $u = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$u || $u['vai_tro'] !== 'quan_tri' || (int)$u['dang_hoat_dong'] !== 1) {
        unset($_SESSION['idQuanTri'], $_SESSION['ten_quan_tri'], $_SESSION['ho_ten_quan_tri'], $_SESSION['csrf_quantri']);
        qt_chuyen('quantri_dangnhap.php');
    }

    return [$db, $u];
}

/* ---------- CSRF ---------- */
function qt_csrf(): string
{
    if (empty($_SESSION['csrf_quantri'])) {
        $_SESSION['csrf_quantri'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_quantri'];
}

function qt_csrf_input(): string
{
    return '<input type="hidden" name="csrf" value="' . qt_e(qt_csrf()) . '">';
}

function qt_csrf_hop_le(): bool
{
    $t = $_POST['csrf'] ?? '';
    return is_string($t) && $t !== '' && hash_equals(qt_csrf(), $t);
}

/* ---------- Thông báo (flash) ---------- */
function qt_bao(string $loai, string $noi_dung): void
{
    $_SESSION['qt_flash'][] = ['loai' => $loai, 'nd' => $noi_dung];
}

function qt_in_bao(): void
{
    foreach ($_SESSION['qt_flash'] ?? [] as $b) {
        $lop = ($b['loai'] === 'loi') ? ' loi' : '';
        echo '<div class="thong-bao-qt' . $lop . '" role="status">' . qt_e($b['nd']) . '</div>';
    }
    unset($_SESSION['qt_flash']);
}

function qt_in_loi_form(array $ds): void
{
    if (!$ds) {
        return;
    }
    echo '<div class="thong-bao-qt loi" role="alert"><strong>Chưa lưu được:</strong><ul>';
    foreach ($ds as $l) {
        echo '<li>' . qt_e($l) . '</li>';
    }
    echo '</ul></div>';
}

/* ---------- Định dạng ---------- */
function qt_tien($n): string
{
    return number_format((float)$n, 0, ',', '.') . ' ₫';
}

function qt_ngay($s): string
{
    if ($s === null || $s === '') {
        return '—';
    }
    $t = strtotime((string)$s);
    return $t ? date('d/m/Y H:i', $t) : '—';
}

function qt_nhan(string $khoa, string $nhan): string
{
    return '<span class="nhan ' . qt_e(str_replace('_', '-', $khoa)) . '">' . qt_e($nhan) . '</span>';
}

function qt_nhan_don(string $tt): string
{
    return qt_nhan($tt, QT_TRANG_THAI_DON[$tt] ?? $tt);
}

function qt_nhan_thanh_toan(string $tt): string
{
    return qt_nhan($tt, QT_TRANG_THAI_TT[$tt] ?? $tt);
}

/** Chỉ nhận chuỗi từ $_GET / $_POST (bỏ qua dạng mảng ?q[]=...). */
function qt_chuoi(array $nguon, string $khoa): string
{
    $v = $nguon[$khoa] ?? '';
    return is_string($v) ? trim($v) : '';
}

/** Đọc số nguyên không âm; chấp nhận dấu chấm/phẩy/khoảng trắng ngăn cách. */
function qt_doc_so(string $s, int $toi_da): ?int
{
    $s = str_replace([' ', '.', ','], '', trim($s));
    if (!preg_match('/^[0-9]{1,15}$/', $s)) {
        return null;
    }
    $v = (int)$s;
    return ($v <= $toi_da) ? $v : null;
}

/** LIKE an toàn: thoát %, _ và \ trong từ khóa. */
function qt_like(string $tu_khoa): string
{
    return '%' . addcslashes($tu_khoa, '%_\\') . '%';
}

/**
 * Số điện thoại được lưu dạng quốc tế (+84...). Nếu người tìm gõ "0901234567"
 * thì đổi thành "+84901234567" để vẫn khớp; không phải số VN thì trả lại nguyên văn.
 */
function qt_sdt_de_tim(string $s): string
{
    $gon = preg_replace('/[\s.\-()]/', '', $s);
    return preg_match('/^0[1-9][0-9]{7,9}$/', (string)$gon) ? '+84' . substr($gon, 1) : $s;
}

/* ---------- Giữ bộ lọc khi chuyển trang / quay lại ---------- */
function qt_loc_tu_get(array $khoa_cho_phep): array
{
    $kq = [];
    foreach ($khoa_cho_phep as $k) {
        $v = qt_chuoi($_GET, $k);
        if ($v !== '') {
            $kq[$k] = $v;
        }
    }
    return $kq;
}

/** Địa chỉ quay lại sau POST: lấy từ trường ẩn quay_lai, chỉ giữ khóa hợp lệ. */
function qt_loc_quay_lai(array $khoa_cho_phep): string
{
    $thô = $_POST['quay_lai'] ?? '';
    if (!is_string($thô) || $thô === '') {
        return '';
    }
    parse_str($thô, $mang);
    $kq = [];
    foreach ($khoa_cho_phep as $k) {
        if (isset($mang[$k]) && is_string($mang[$k]) && $mang[$k] !== '') {
            $kq[$k] = $mang[$k];
        }
    }
    return http_build_query($kq);
}

function qt_phan_trang(int $tong, int $trang, int $moi_trang, string $tep, array $tham_so): string
{
    $so_trang = max(1, (int)ceil($tong / $moi_trang));
    if ($so_trang <= 1) {
        return '';
    }
    $hien = [];
    for ($i = 1; $i <= $so_trang; $i++) {
        if ($i === 1 || $i === $so_trang || abs($i - $trang) <= 2) {
            $hien[] = $i;
        }
    }
    $html = '<nav class="phan-trang" aria-label="Phân trang">';
    $truoc = 0;
    foreach ($hien as $i) {
        if ($truoc && $i - $truoc > 1) {
            $html .= '<span class="cach">…</span>';
        }
        if ($i === $trang) {
            $html .= '<span class="hien-tai">' . $i . '</span>';
        } else {
            $qs = http_build_query(array_merge($tham_so, ['trang' => $i]));
            $html .= '<a href="' . qt_e($tep . '?' . $qs) . '">' . $i . '</a>';
        }
        $truoc = $i;
    }
    return $html . '</nav>';
}

/* ---------- Khung giao diện ---------- */
function qt_dau_trang(string $tieu_de, string $mo_ta, string $muc, array $u): void
{
    $ten = trim((string)($u['ho_ten'] ?? '')) !== '' ? (string)$u['ho_ten'] : (string)$u['ten_dang_nhap'];
    $chu = '';
    foreach (array_slice(preg_split('/\s+/u', trim($ten)) ?: [], 0, 2) as $tu) {
        $chu .= mb_strtoupper(mb_substr($tu, 0, 1, 'UTF-8'), 'UTF-8');
    }
    $menu = [
        'ho-so'     => ['quantri.php', 'Hồ sơ cá nhân'],
        'san-pham'  => ['quanlysanpham.php', 'Quản lý sản phẩm'],
        'danh-muc'  => ['quanlydanhmuc.php', 'Quản lý danh mục'],
        'don-hang'  => ['quanlydonhang.php', 'Quản lý đơn hàng'],
        'nguoi-dung' => ['quanlynguoidung.php', 'Quản lý người dùng'],
    ];
    ?>
<!DOCTYPE html>
<html lang="vi">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= qt_e($tieu_de) ?> - KAMI247</title>
    <link rel="stylesheet" href="css/site.css">
    <link rel="stylesheet" href="css/quantri.css">
    <link rel="stylesheet" href="css/quanly.css">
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
          <a href="quantri_dangnhap.php?logout=1">Đăng xuất (<?= qt_e($u['ten_dang_nhap']) ?>)</a>
        </div>
        <div class="ngat-dong"></div>
      </div>
    </div>
    <div id="noi-dung" class="khung">
      <div class="tieu-de-trang">
        <p class="dong-nho">KAMI247 / QUẢN TRỊ CỬA HÀNG</p>
        <h1><?= qt_e($tieu_de) ?></h1>
        <p><?= qt_e($mo_ta) ?></p>
      </div>
      <div class="cot-menu" id="dieu-huong">
        <div class="menu-quan-tri">
          <p class="chu-viet-tat"><?= qt_e($chu) ?></p>
          <h2><?= qt_e($ten) ?></h2>
          <p><?= qt_e($u['ten_dang_nhap']) ?></p><p class="nhan">Quản trị viên</p>
          <?php foreach ($menu as $khoa => [$lien_ket, $nhan]): ?>
            <a<?= $khoa === $muc ? ' class="dang-chon"' : '' ?> href="<?= qt_e($lien_ket) ?>"><?= qt_e($nhan) ?></a>
          <?php endforeach; ?>
          <a href="trangchu.php">&larr; Về cửa hàng</a>
          <a href="quantri_dangnhap.php?logout=1">Đăng xuất quản trị</a>
        </div>
      </div>
      <div class="cot-quan-tri">
        <?php qt_in_bao(); ?>
    <?php
}

function qt_chan_trang(): void
{
    ?>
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
          <h2>Quản trị</h2><a href="quanlysanpham.php">Sản phẩm</a><a href="quanlydanhmuc.php">Danh mục</a><a href="quanlydonhang.php">Đơn hàng</a><a href="quanlynguoidung.php">Người dùng</a>
        </div>
        <div class="ngat-dong"></div>
        <div class="dong-ban-quyen">
        </div>
      </div>
    </div>
  </body>
</html>
    <?php
}
