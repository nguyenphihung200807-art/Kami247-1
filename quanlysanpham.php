<?php

ob_start();
require_once __DIR__ . '/includes/quantri_chung.php';
[$db, $admin] = qt_bao_ve();

const SP_MOI_TRANG = 12;
const SP_KHOA_LOC  = ['q', 'danh_muc', 'trang_thai', 'trang'];
const SP_ANH_TOI_DA = 2 * 1024 * 1024; // 2 MB

/* ---------- Hàm phụ ---------- */

/** "Mì cay hải sản" -> "mi-cay-hai-san" */
function sp_tao_duong_dan(string $ten): string
{
    $bang = [
        'a' => 'àáạảãâầấậẩẫăằắặẳẵ', 'e' => 'èéẹẻẽêềếệểễ', 'i' => 'ìíịỉĩ',
        'o' => 'òóọỏõôồốộổỗơờớợởỡ', 'u' => 'ùúụủũưừứựửữ', 'y' => 'ỳýỵỷỹ', 'd' => 'đ',
    ];
    $thay = [];
    foreach ($bang as $khong_dau => $co_dau) {
        foreach (preg_split('//u', $co_dau, -1, PREG_SPLIT_NO_EMPTY) as $c) {
            $thay[$c] = $khong_dau;
        }
    }
    $s = strtr(mb_strtolower($ten, 'UTF-8'), $thay);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return substr($s, 0, 150);
}

/** Các ảnh có sẵn để chọn (thư mục ảnh mẫu và thư mục ảnh tải lên). */
function sp_danh_sach_anh(): array
{
    $ds = [];
    foreach (['assets/anh-web', 'assets/san-pham'] as $thu_muc) {
        $tep = glob(__DIR__ . '/' . $thu_muc . '/*.{jpg,jpeg,png,webp,gif}', GLOB_BRACE) ?: [];
        foreach ($tep as $f) {
            $ds[] = $thu_muc . '/' . basename($f);
        }
    }
    sort($ds);
    return $ds;
}

/** Lưu ảnh tải lên; trả về đường dẫn tương đối, hoặc null nếu không chọn tệp. */
function sp_tai_anh($tep): ?string
{
    if (!is_array($tep) || ($tep['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($tep['error'] !== UPLOAD_ERR_OK) {
        $quá_lớn = in_array($tep['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        throw new LoiNhapLieu($quá_lớn ? 'Ảnh quá lớn (tối đa 2 MB).' : 'Tải ảnh lên thất bại, vui lòng thử lại.');
    }
    if ($tep['size'] > SP_ANH_TOI_DA) {
        throw new LoiNhapLieu('Ảnh quá lớn (tối đa 2 MB).');
    }
    if (!is_uploaded_file($tep['tmp_name'])) {
        throw new LoiNhapLieu('Tệp tải lên không hợp lệ.');
    }
    $thong_tin = @getimagesize($tep['tmp_name']);
    $duoi = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];
    if (!$thong_tin || !isset($duoi[$thong_tin[2]])) {
        throw new LoiNhapLieu('Chỉ nhận ảnh JPG, PNG, WEBP hoặc GIF.');
    }
    $thu_muc = __DIR__ . '/assets/san-pham';
    if (!is_dir($thu_muc) && !mkdir($thu_muc, 0755, true)) {
        throw new LoiNhapLieu('Không tạo được thư mục lưu ảnh.');
    }
    $ten_tep = 'sp-' . bin2hex(random_bytes(8)) . '.' . $duoi[$thong_tin[2]];
    if (!move_uploaded_file($tep['tmp_name'], $thu_muc . '/' . $ten_tep)) {
        throw new LoiNhapLieu('Không lưu được ảnh lên máy chủ.');
    }
    return 'assets/san-pham/' . $ten_tep;
}

function sp_lay_theo_ma(mysqli $db, int $ma): ?array
{
    $stmt = $db->prepare("SELECT * FROM san_pham WHERE ma = ? LIMIT 1");
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

/* ---------- Dữ liệu dùng chung ---------- */
$danh_muc = $db->query("SELECT ma, ten FROM danh_muc ORDER BY ma")->fetch_all(MYSQLI_ASSOC);
$ma_danh_muc_hop_le = array_map('intval', array_column($danh_muc, 'ma'));
$ds_anh = sp_danh_sach_anh();

$loi_form = [];
$form     = null;
$che_do   = '';
$ma_sua   = 0;

/* ---------- Xử lý thao tác (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qs_quay_lai = qt_loc_quay_lai(SP_KHOA_LOC);
    $quay_lai = 'quanlysanpham.php' . ($qs_quay_lai !== '' ? '?' . $qs_quay_lai : '');

    if (!qt_csrf_hop_le()) {
        qt_bao('loi', 'Phiên làm việc đã hết hạn, vui lòng thử lại.');
        qt_chuyen($quay_lai);
    }

    $hanh_dong = qt_chuoi($_POST, 'hanh_dong');
    $ma = (int)($_POST['ma'] ?? 0);

    try {
        if ($hanh_dong === 'doi_trang_thai') {
            $stmt = $db->prepare("UPDATE san_pham SET dang_hoat_dong = 1 - dang_hoat_dong WHERE ma = ?");
            $stmt->bind_param('i', $ma);
            $stmt->execute();
            $stmt->close();
            $sp = sp_lay_theo_ma($db, $ma);
            if ($sp) {
                qt_bao('ok', ((int)$sp['dang_hoat_dong'] === 1 ? 'Đã mở bán lại: ' : 'Đã ngừng bán: ') . $sp['ten']);
            } else {
                qt_bao('loi', 'Không tìm thấy sản phẩm.');
            }
            qt_chuyen($quay_lai);
        }

        if ($hanh_dong === 'xoa') {
            $sp = sp_lay_theo_ma($db, $ma);
            if (!$sp) {
                qt_bao('loi', 'Không tìm thấy sản phẩm.');
                qt_chuyen($quay_lai);
            }
            $db->begin_transaction();
            try {
                $stmt = $db->prepare("SELECT COUNT(*) FROM chi_tiet_don_hang WHERE ma_san_pham = ?");
                $stmt->bind_param('i', $ma);
                $stmt->execute();
                $so_don = (int)$stmt->get_result()->fetch_row()[0];
                $stmt->close();

                if ($so_don > 0) {
                    $db->rollback();
                    qt_bao('loi', 'Không xóa được "' . $sp['ten'] . '" vì đã có trong ' . $so_don . ' dòng đơn hàng. Hãy chọn "Ngừng bán" để giữ lịch sử.');
                } else {
                    $stmt = $db->prepare("DELETE FROM chi_tiet_gio_hang WHERE ma_san_pham = ?");
                    $stmt->bind_param('i', $ma);
                    $stmt->execute();
                    $stmt->close();
                    $stmt = $db->prepare("DELETE FROM san_pham WHERE ma = ?");
                    $stmt->bind_param('i', $ma);
                    $stmt->execute();
                    $stmt->close();
                    $db->commit();
                    qt_bao('ok', 'Đã xóa sản phẩm: ' . $sp['ten']);
                }
            } catch (Throwable $e) {
                $db->rollback();
                throw $e;
            }
            qt_chuyen($quay_lai);
        }

        if ($hanh_dong === 'luu') {
            $cu = null;
            if ($ma > 0) {
                $cu = sp_lay_theo_ma($db, $ma);
                if (!$cu) {
                    qt_bao('loi', 'Không tìm thấy sản phẩm cần sửa.');
                    qt_chuyen($quay_lai);
                }
            }

            $form = [
                'ma_hang'        => qt_chuoi($_POST, 'ma_hang'),
                'duong_dan'      => strtolower(qt_chuoi($_POST, 'duong_dan')),
                'ten'            => qt_chuoi($_POST, 'ten'),
                'ma_danh_muc'    => (int)($_POST['ma_danh_muc'] ?? 0),
                'quy_cach'       => qt_chuoi($_POST, 'quy_cach'),
                'mo_ta'          => qt_chuoi($_POST, 'mo_ta'),
                'gia_ban'        => qt_chuoi($_POST, 'gia_ban'),
                'gia_truoc_giam' => qt_chuoi($_POST, 'gia_truoc_giam'),
                'so_luong_ton'   => qt_chuoi($_POST, 'so_luong_ton'),
                'dang_hoat_dong' => (qt_chuoi($_POST, 'dang_hoat_dong') === '0') ? 0 : 1,
                'anh_chon'       => qt_chuoi($_POST, 'anh_chon'),
                'duong_dan_anh'  => $cu['duong_dan_anh'] ?? null,
            ];
            $che_do = $ma > 0 ? 'sua' : 'them';
            $ma_sua = $ma;

            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $form['ma_hang'])) {
                $loi_form[] = 'Mã hàng gồm 1–64 ký tự: chữ, số, dấu chấm, gạch dưới hoặc gạch ngang (không có khoảng trắng).';
            }
            if ($form['ten'] === '' || mb_strlen($form['ten'], 'UTF-8') > 200) {
                $loi_form[] = 'Tên sản phẩm bắt buộc, tối đa 200 ký tự.';
            }
            if ($form['duong_dan'] === '') {
                $form['duong_dan'] = sp_tao_duong_dan($form['ten']);
            }
            if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $form['duong_dan']) || strlen($form['duong_dan']) > 150) {
                $loi_form[] = 'Đường dẫn chỉ gồm chữ thường không dấu, số và dấu gạch ngang (ví dụ: mi-cay-hai-san).';
            }
            if (!in_array($form['ma_danh_muc'], $ma_danh_muc_hop_le, true)) {
                $loi_form[] = 'Vui lòng chọn danh mục.';
            }
            if (mb_strlen($form['quy_cach'], 'UTF-8') > 60) {
                $loi_form[] = 'Quy cách tối đa 60 ký tự.';
            }
            if (mb_strlen($form['mo_ta'], 'UTF-8') > 5000) {
                $loi_form[] = 'Mô tả tối đa 5000 ký tự.';
            }
            $gia = qt_doc_so($form['gia_ban'], 999999999999);
            if ($gia === null) {
                $loi_form[] = 'Giá bán phải là số nguyên không âm (VNĐ).';
            }
            $gia_cu = null;
            if ($form['gia_truoc_giam'] !== '') {
                $gia_cu = qt_doc_so($form['gia_truoc_giam'], 999999999999);
                if ($gia_cu === null) {
                    $loi_form[] = 'Giá trước giảm phải là số nguyên không âm, hoặc để trống.';
                } elseif ($gia !== null && $gia_cu < $gia) {
                    $loi_form[] = 'Giá trước giảm không được nhỏ hơn giá bán.';
                }
            }
            $ton = qt_doc_so($form['so_luong_ton'] === '' ? '0' : $form['so_luong_ton'], 2147483647);
            if ($ton === null) {
                $loi_form[] = 'Số lượng tồn kho phải là số nguyên không âm.';
            }
            if ($form['anh_chon'] !== '' && !in_array($form['anh_chon'], $ds_anh, true)) {
                $loi_form[] = 'Ảnh đã chọn không hợp lệ.';
            }

            if (!$loi_form) {
                try {
                    $anh_moi = sp_tai_anh($_FILES['tep_anh'] ?? null);
                } catch (LoiNhapLieu $e) {
                    $loi_form[] = $e->getMessage();
                    $anh_moi = null;
                }
            }

            if (!$loi_form) {
                $anh = $anh_moi ?? ($form['anh_chon'] !== '' ? $form['anh_chon'] : ($cu['duong_dan_anh'] ?? null));
                $quy_cach = $form['quy_cach'] === '' ? null : $form['quy_cach'];
                $mo_ta = $form['mo_ta'] === '' ? null : $form['mo_ta'];
                try {
                    if ($ma > 0) {
                        $stmt = $db->prepare(
                            "UPDATE san_pham SET ma_danh_muc = ?, ma_hang = ?, duong_dan = ?, ten = ?, mo_ta = ?,
                                    quy_cach = ?, gia_ban = ?, gia_truoc_giam = ?, so_luong_ton = ?,
                                    duong_dan_anh = ?, dang_hoat_dong = ?
                              WHERE ma = ?"
                        );
                        $stmt->bind_param('isssssiiisii', $form['ma_danh_muc'], $form['ma_hang'], $form['duong_dan'],
                            $form['ten'], $mo_ta, $quy_cach, $gia, $gia_cu, $ton, $anh, $form['dang_hoat_dong'], $ma);
                    } else {
                        $stmt = $db->prepare(
                            "INSERT INTO san_pham (ma_danh_muc, ma_hang, duong_dan, ten, mo_ta, quy_cach,
                                                   gia_ban, gia_truoc_giam, so_luong_ton, duong_dan_anh, dang_hoat_dong)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                        );
                        $stmt->bind_param('isssssiiisi', $form['ma_danh_muc'], $form['ma_hang'], $form['duong_dan'],
                            $form['ten'], $mo_ta, $quy_cach, $gia, $gia_cu, $ton, $anh, $form['dang_hoat_dong']);
                    }
                    $stmt->execute();
                    $stmt->close();
                    qt_bao('ok', ($ma > 0 ? 'Đã lưu thay đổi: ' : 'Đã thêm sản phẩm: ') . $form['ten']);
                    qt_chuyen($quay_lai);
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) {
                        $loi_form[] = (strpos($e->getMessage(), 'duy_nhat_san_pham_1') !== false)
                            ? 'Mã hàng này đã có sản phẩm khác sử dụng.'
                            : 'Đường dẫn này đã có sản phẩm khác sử dụng.';
                    } else {
                        error_log('KAMI247 luu san pham: ' . $e->getMessage());
                        $loi_form[] = 'Lỗi hệ thống khi lưu sản phẩm.';
                    }
                }
            }
            // Có lỗi: hiển thị lại form kèm dữ liệu vừa nhập (không chuyển trang).
        }
    } catch (mysqli_sql_exception $e) {
        error_log('KAMI247 quan ly san pham: ' . $e->getMessage());
        qt_bao('loi', 'Lỗi hệ thống, thao tác chưa được thực hiện.');
        qt_chuyen($quay_lai);
    }
}

/* ---------- Chế độ hiển thị form (GET) ---------- */
if ($che_do === '') {
    if (isset($_GET['them'])) {
        $che_do = 'them';
    } elseif (isset($_GET['sua'])) {
        $ma_sua = (int)$_GET['sua'];
        $cu = sp_lay_theo_ma($db, $ma_sua);
        if ($cu) {
            $che_do = 'sua';
            $form = $cu;
            $form['anh_chon'] = '';
            $form['gia_truoc_giam'] = $cu['gia_truoc_giam'] === null ? '' : (string)(int)$cu['gia_truoc_giam'];
            $form['gia_ban'] = (string)(int)$cu['gia_ban'];
            $form['so_luong_ton'] = (string)(int)$cu['so_luong_ton'];
            $form['mo_ta'] = (string)$cu['mo_ta'];
            $form['quy_cach'] = (string)$cu['quy_cach'];
        } else {
            qt_bao('loi', 'Không tìm thấy sản phẩm cần sửa.');
            qt_chuyen('quanlysanpham.php');
        }
    }
}
if ($che_do === 'them' && $form === null) {
    $form = [
        'ma_hang' => '', 'duong_dan' => '', 'ten' => '', 'ma_danh_muc' => (int)($danh_muc[0]['ma'] ?? 0),
        'quy_cach' => '', 'mo_ta' => '', 'gia_ban' => '', 'gia_truoc_giam' => '', 'so_luong_ton' => '0',
        'dang_hoat_dong' => 1, 'anh_chon' => '', 'duong_dan_anh' => null,
    ];
}

/* ---------- Danh sách + bộ lọc ---------- */
$loc = qt_loc_tu_get(['q', 'danh_muc', 'trang_thai']);
$q = $loc['q'] ?? '';
$loc_dm = (int)($loc['danh_muc'] ?? 0);
$loc_tt = $loc['trang_thai'] ?? '';
if (!in_array($loc_tt, ['', '1', '0', 'het'], true)) {
    $loc_tt = '';
    unset($loc['trang_thai']);
}
$trang = max(1, (int)qt_chuoi($_GET, 'trang'));

$dieu_kien = ['1 = 1'];
$kieu = '';
$tham_so = [];
if ($q !== '') {
    $dieu_kien[] = '(sp.ten LIKE ? OR sp.ma_hang LIKE ? OR sp.duong_dan LIKE ?)';
    $kieu .= 'sss';
    $like = qt_like($q);
    array_push($tham_so, $like, $like, $like);
}
if ($loc_dm > 0) {
    $dieu_kien[] = 'sp.ma_danh_muc = ?';
    $kieu .= 'i';
    $tham_so[] = $loc_dm;
}
if ($loc_tt === '1' || $loc_tt === '0') {
    $dieu_kien[] = 'sp.dang_hoat_dong = ?';
    $kieu .= 'i';
    $tham_so[] = (int)$loc_tt;
} elseif ($loc_tt === 'het') {
    $dieu_kien[] = 'sp.so_luong_ton = 0';
}
$where = implode(' AND ', $dieu_kien);

$stmt = $db->prepare("SELECT COUNT(*) FROM san_pham sp WHERE $where");
if ($kieu !== '') {
    $stmt->bind_param($kieu, ...$tham_so);
}
$stmt->execute();
$tong_loc = (int)$stmt->get_result()->fetch_row()[0];
$stmt->close();

$so_trang = max(1, (int)ceil($tong_loc / SP_MOI_TRANG));
$trang = min($trang, $so_trang);
$offset = ($trang - 1) * SP_MOI_TRANG;

$stmt = $db->prepare(
    "SELECT sp.*, dm.ten AS ten_danh_muc
       FROM san_pham sp JOIN danh_muc dm ON dm.ma = sp.ma_danh_muc
      WHERE $where ORDER BY sp.ma DESC LIMIT ? OFFSET ?"
);
$kieu_ds = $kieu . 'ii';
$tham_so_ds = array_merge($tham_so, [SP_MOI_TRANG, $offset]);
$stmt->bind_param($kieu_ds, ...$tham_so_ds);
$stmt->execute();
$san_pham = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$thong_ke = $db->query(
    "SELECT COUNT(*) AS tong, COALESCE(SUM(dang_hoat_dong = 1), 0) AS dang_ban,
            COALESCE(SUM(so_luong_ton = 0), 0) AS het_hang
       FROM san_pham"
)->fetch_assoc();

$loc_trang = $loc;                       // bộ lọc hiện tại (không gồm trang)
$loc_va_trang = $loc + ($trang > 1 ? ['trang' => (string)$trang] : []);
$quay_lai_hien_tai = http_build_query($loc_va_trang);

/* ---------- Hiển thị ---------- */
qt_dau_trang('Quản lý sản phẩm', 'Xem, tìm kiếm, thêm, sửa, ngừng bán và xóa sản phẩm của cửa hàng.', 'san-pham', $admin);
?>
        <div class="thong-ke">
          <div class="o-thong-ke"><p>Tổng sản phẩm</p><strong><?= (int)$thong_ke['tong'] ?></strong></div>
          <div class="o-thong-ke"><p>Đang bán</p><strong><?= (int)$thong_ke['dang_ban'] ?></strong></div>
          <div class="o-thong-ke"><p>Hết hàng (tồn kho 0)</p><strong><?= (int)$thong_ke['het_hang'] ?></strong></div>
          <div class="ngat-dong"></div>
        </div>

<?php if ($che_do !== ''): ?>
        <div class="hop" id="form-san-pham">
          <p class="dong-nho">THÔNG TIN SẢN PHẨM</p>
          <h2><?= $che_do === 'sua' ? 'Sửa sản phẩm' : 'Thêm sản phẩm' ?></h2>
          <?php qt_in_loi_form($loi_form); ?>
          <form action="quanlysanpham.php" method="post" enctype="multipart/form-data">
            <?= qt_csrf_input() ?>
            <input type="hidden" name="hanh_dong" value="luu">
            <input type="hidden" name="ma" value="<?= $che_do === 'sua' ? (int)$ma_sua : 0 ?>">
            <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">

            <div class="truong">
              <label for="sp-ma-hang">Mã hàng (SKU)</label>
              <input class="o-nhap" id="sp-ma-hang" name="ma_hang" type="text" maxlength="64" autocomplete="off" required value="<?= qt_e($form['ma_hang']) ?>">
            </div>
            <div class="truong">
              <label for="sp-ten">Tên sản phẩm</label>
              <input class="o-nhap" id="sp-ten" name="ten" type="text" maxlength="200" autocomplete="off" required value="<?= qt_e($form['ten']) ?>">
            </div>
            <div class="truong">
              <label for="sp-duong-dan">Đường dẫn sản phẩm</label>
              <input class="o-nhap" id="sp-duong-dan" name="duong_dan" type="text" maxlength="150" autocomplete="off" value="<?= qt_e($form['duong_dan']) ?>">
              <p class="ghi-chu-nho">Để trống để tự tạo từ tên. Chỉ gồm chữ thường không dấu, số và dấu gạch ngang. Giỏ hàng dùng đường dẫn này để nhận diện món, nên hạn chế đổi sau khi đã bán.</p>
            </div>
            <div class="truong">
              <label for="sp-danh-muc">Danh mục</label>
              <select id="sp-danh-muc" name="ma_danh_muc">
                <?php foreach ($danh_muc as $dm): ?>
                  <option value="<?= (int)$dm['ma'] ?>"<?= (int)$form['ma_danh_muc'] === (int)$dm['ma'] ? ' selected' : '' ?>><?= qt_e($dm['ten']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="truong">
              <label for="sp-gia">Giá bán (VNĐ)</label>
              <input class="o-nhap" id="sp-gia" name="gia_ban" type="text" inputmode="numeric" maxlength="15" autocomplete="off" required value="<?= qt_e($form['gia_ban']) ?>">
            </div>
            <div class="truong">
              <label for="sp-gia-cu">Giá trước giảm (VNĐ, không bắt buộc)</label>
              <input class="o-nhap" id="sp-gia-cu" name="gia_truoc_giam" type="text" inputmode="numeric" maxlength="15" autocomplete="off" value="<?= qt_e($form['gia_truoc_giam']) ?>">
            </div>
            <div class="truong">
              <label for="sp-ton">Số lượng tồn kho</label>
              <input class="o-nhap" id="sp-ton" name="so_luong_ton" type="text" inputmode="numeric" maxlength="10" autocomplete="off" value="<?= qt_e($form['so_luong_ton']) ?>">
            </div>
            <div class="truong">
              <label for="sp-quy-cach">Quy cách</label>
              <input class="o-nhap" id="sp-quy-cach" name="quy_cach" type="text" maxlength="60" autocomplete="off" value="<?= qt_e($form['quy_cach']) ?>">
            </div>
            <div class="truong">
              <label for="sp-mo-ta">Mô tả sản phẩm</label>
              <textarea id="sp-mo-ta" name="mo_ta" rows="4" cols="30" maxlength="5000"><?= qt_e($form['mo_ta']) ?></textarea>
            </div>
            <div class="truong">
              <label for="sp-anh-chon">Ảnh sản phẩm</label>
              <?php if (!empty($form['duong_dan_anh'])): ?>
                <img class="anh-xem-truoc" src="<?= qt_e($form['duong_dan_anh']) ?>" alt="Ảnh hiện tại">
                <p class="ghi-chu-nho">Ảnh hiện tại: <?= qt_e($form['duong_dan_anh']) ?></p>
              <?php endif; ?>
              <select id="sp-anh-chon" name="anh_chon">
                <option value="">— Giữ nguyên / không chọn ảnh có sẵn —</option>
                <?php foreach ($ds_anh as $a): ?>
                  <option value="<?= qt_e($a) ?>"<?= $form['anh_chon'] === $a ? ' selected' : '' ?>><?= qt_e($a) ?></option>
                <?php endforeach; ?>
              </select>
              <p class="ghi-chu-nho">Hoặc tải ảnh mới lên (JPG, PNG, WEBP, GIF, tối đa 2 MB). Nếu có tải ảnh mới thì ảnh mới được dùng.</p>
              <input class="tep-anh" id="sp-tep-anh" type="file" name="tep_anh" accept="image/jpeg,image/png,image/webp,image/gif">
            </div>
            <div class="truong">
              <label for="sp-hoat-dong">Trạng thái bán</label>
              <select id="sp-hoat-dong" name="dang_hoat_dong">
                <option value="1"<?= (int)$form['dang_hoat_dong'] === 1 ? ' selected' : '' ?>>Đang bán</option>
                <option value="0"<?= (int)$form['dang_hoat_dong'] === 0 ? ' selected' : '' ?>>Ngừng bán</option>
              </select>
            </div>
            <button class="nut" type="submit"><?= $che_do === 'sua' ? 'Lưu thay đổi' : 'Thêm sản phẩm' ?></button>
            <a class="nut-phu" href="quanlysanpham.php<?= $quay_lai_hien_tai !== '' ? '?' . qt_e($quay_lai_hien_tai) : '' ?>">Hủy</a>
          </form>
        </div>
<?php endif; ?>

        <div class="hop" id="danh-sach-san-pham">
          <div class="dau-hop">
            <h2>Danh sách sản phẩm</h2>
            <a class="nut" href="quanlysanpham.php?<?= qt_e(http_build_query($loc_va_trang + ['them' => '1'])) ?>#form-san-pham">+ Thêm sản phẩm</a>
            <div class="ngat-dong"></div>
          </div>

          <form class="bo-loc-qt" method="get" action="quanlysanpham.php">
            <div class="o-loc rong">
              <label for="loc-q">Tìm theo tên, mã hàng, đường dẫn</label>
              <input class="o-nhap" id="loc-q" name="q" type="text" maxlength="100" value="<?= qt_e($q) ?>">
            </div>
            <div class="o-loc">
              <label for="loc-dm">Danh mục</label>
              <select id="loc-dm" name="danh_muc">
                <option value="">Tất cả</option>
                <?php foreach ($danh_muc as $dm): ?>
                  <option value="<?= (int)$dm['ma'] ?>"<?= $loc_dm === (int)$dm['ma'] ? ' selected' : '' ?>><?= qt_e($dm['ten']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="o-loc">
              <label for="loc-tt">Trạng thái</label>
              <select id="loc-tt" name="trang_thai">
                <option value="">Tất cả</option>
                <option value="1"<?= $loc_tt === '1' ? ' selected' : '' ?>>Đang bán</option>
                <option value="0"<?= $loc_tt === '0' ? ' selected' : '' ?>>Ngừng bán</option>
                <option value="het"<?= $loc_tt === 'het' ? ' selected' : '' ?>>Hết hàng (tồn kho 0)</option>
              </select>
            </div>
            <button class="nut" type="submit">Lọc</button>
            <a class="nut-phu" href="quanlysanpham.php">Xóa lọc</a>
          </form>

          <div class="cuon-bang">
            <table>
              <caption><?= $tong_loc ?> sản phẩm<?= ($q !== '' || $loc_dm > 0 || $loc_tt !== '') ? ' khớp bộ lọc' : '' ?> · trang <?= $trang ?>/<?= $so_trang ?></caption>
              <thead>
                <tr><th>Sản phẩm</th><th>Danh mục</th><th>Giá bán</th><th>Tồn kho</th><th>Trạng thái</th><th>Thao tác</th></tr>
              </thead>
              <tbody>
              <?php if (!$san_pham): ?>
                <tr><td colspan="6">Không có sản phẩm nào phù hợp.</td></tr>
              <?php endif; ?>
              <?php foreach ($san_pham as $sp): ?>
                <tr>
                  <td>
                    <div class="san-pham-bang"><img src="<?= qt_e($sp['duong_dan_anh'] ?: 'assets/anh-web/mi-nuoc.jpg') ?>" alt="">
                      <div><strong><?= qt_e($sp['ten']) ?></strong><small><?= qt_e($sp['ma_hang']) ?> · <?= qt_e($sp['duong_dan']) ?></small></div>
                      <div class="ngat-dong"></div>
                    </div>
                  </td>
                  <td><?= qt_e($sp['ten_danh_muc']) ?></td>
                  <td class="tien"><?= qt_tien($sp['gia_ban']) ?></td>
                  <td><?= (int)$sp['so_luong_ton'] ?><?= (int)$sp['so_luong_ton'] === 0 ? ' ' . qt_nhan('het_hang', 'Hết hàng') : '' ?></td>
                  <td><?= (int)$sp['dang_hoat_dong'] === 1 ? qt_nhan('dang_ban', 'Đang bán') : qt_nhan('ngung_ban', 'Ngừng bán') ?></td>
                  <td class="hanh-dong-qt">
                    <a class="nut-nho" href="quanlysanpham.php?<?= qt_e(http_build_query($loc_va_trang + ['sua' => (string)(int)$sp['ma']])) ?>#form-san-pham">Sửa</a>
                    <form method="post" action="quanlysanpham.php">
                      <?= qt_csrf_input() ?>
                      <input type="hidden" name="hanh_dong" value="doi_trang_thai">
                      <input type="hidden" name="ma" value="<?= (int)$sp['ma'] ?>">
                      <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">
                      <button class="nut-nho" type="submit"><?= (int)$sp['dang_hoat_dong'] === 1 ? 'Ngừng bán' : 'Mở bán' ?></button>
                    </form>
                    <form method="post" action="quanlysanpham.php" onsubmit="return confirm('Xóa vĩnh viễn sản phẩm này? Không thể hoàn tác.');">
                      <?= qt_csrf_input() ?>
                      <input type="hidden" name="hanh_dong" value="xoa">
                      <input type="hidden" name="ma" value="<?= (int)$sp['ma'] ?>">
                      <input type="hidden" name="quay_lai" value="<?= qt_e($quay_lai_hien_tai) ?>">
                      <button class="nut-nho nguy-hiem" type="submit">Xóa</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= qt_phan_trang($tong_loc, $trang, SP_MOI_TRANG, 'quanlysanpham.php', $loc_trang) ?>
        </div>
<?php
qt_chan_trang();
