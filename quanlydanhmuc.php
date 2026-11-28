<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Quản lý danh mục (chỉ quản trị): xem, thêm, đổi tên, xóa. Không xóa được danh mục còn sản phẩm
 * (lỗi 1451 từ khóa ngoại được bắt và báo cho người dùng).
 */
/**
 * quanlydanhmuc.php — Quản lý danh mục sản phẩm (xem, thêm, đổi tên, xóa).
 * Chỉ quản trị viên đăng nhập ở quantri_dangnhap.php mới vào được.
 *
 * Danh mục chỉ có mã (tự tăng) và tên (không trùng). Danh mục đang có sản phẩm
 * (kể cả sản phẩm ngừng bán) không xóa được, vì sản phẩm phải thuộc một danh mục.
 */
ob_start();
require_once __DIR__ . '/includes/quantri_chung.php';
[$db, $admin] = qt_bao_ve();

const DM_TEN_TOI_DA = 120;

/** Gọn khoảng trắng thừa: "  Kem   mát " -> "Kem mát". */
function dm_chuan_hoa_ten(string $ten): string
{
    return trim((string)preg_replace('/\s+/u', ' ', $ten));
}

function dm_kiem_tra_ten(string $ten): ?string
{
    if ($ten === '') {
        return 'Tên danh mục không được để trống.';
    }
    if (mb_strlen($ten, 'UTF-8') > DM_TEN_TOI_DA) {
        return 'Tên danh mục tối đa ' . DM_TEN_TOI_DA . ' ký tự.';
    }
    return null;
}

function dm_lay(mysqli $db, int $ma): ?array
{
    $stmt = $db->prepare(
        "SELECT dm.ma, dm.ten, COUNT(sp.ma) AS so_san_pham
           FROM danh_muc dm LEFT JOIN san_pham sp ON sp.ma_danh_muc = dm.ma
          WHERE dm.ma = ? GROUP BY dm.ma, dm.ten"
    );
    $stmt->bind_param('i', $ma);
    $stmt->execute();
    $r = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $r ?: null;
}

$loi_them = [];
$ten_them = '';
$loi_sua  = [];       // [mã danh mục => thông báo] khi đổi tên bị lỗi
$ten_sua  = [];       // [mã danh mục => tên đang nhập]

/* ---------- Xử lý thao tác (POST) ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!qt_csrf_hop_le()) {
        qt_bao('loi', 'Phiên làm việc đã hết hạn, vui lòng thử lại.');
        qt_chuyen('quanlydanhmuc.php');
    }

    $hanh_dong = qt_chuoi($_POST, 'hanh_dong');
    $ma = (int)($_POST['ma'] ?? 0);

    try {
        if ($hanh_dong === 'them') {
            $ten_them = dm_chuan_hoa_ten(qt_chuoi($_POST, 'ten'));
            if (($l = dm_kiem_tra_ten($ten_them)) !== null) {
                $loi_them[] = $l;
            } else {
                try {
                    $stmt = $db->prepare("INSERT INTO danh_muc (ten) VALUES (?)");
                    $stmt->bind_param('s', $ten_them);
                    $stmt->execute();
                    $stmt->close();
                    qt_bao('ok', 'Đã thêm danh mục: ' . $ten_them);
                    qt_chuyen('quanlydanhmuc.php');
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() !== 1062) {
                        throw $e;
                    }
                    $loi_them[] = 'Đã có danh mục tên "' . $ten_them . '" (không phân biệt hoa thường).';
                }
            }
            // Có lỗi: hiện lại form thêm kèm tên vừa nhập.
        } elseif ($hanh_dong === 'doi_ten') {
            $dm = $ma > 0 ? dm_lay($db, $ma) : null;
            if (!$dm) {
                qt_bao('loi', 'Không tìm thấy danh mục.');
                qt_chuyen('quanlydanhmuc.php');
            }
            $ten_moi = dm_chuan_hoa_ten(qt_chuoi($_POST, 'ten'));
            if (($l = dm_kiem_tra_ten($ten_moi)) !== null) {
                $loi_sua[$ma] = $l;
                $ten_sua[$ma] = $ten_moi;
            } elseif ($ten_moi === $dm['ten']) {
                qt_bao('ok', 'Tên danh mục không thay đổi.');
                qt_chuyen('quanlydanhmuc.php');
            } else {
                try {
                    $stmt = $db->prepare("UPDATE danh_muc SET ten = ? WHERE ma = ?");
                    $stmt->bind_param('si', $ten_moi, $ma);
                    $stmt->execute();
                    $stmt->close();
                    qt_bao('ok', 'Đã đổi tên danh mục "' . $dm['ten'] . '" thành "' . $ten_moi . '".');
                    qt_chuyen('quanlydanhmuc.php');
                } catch (mysqli_sql_exception $e) {
                    if ($e->getCode() !== 1062) {
                        throw $e;
                    }
                    $loi_sua[$ma] = 'Đã có danh mục khác tên "' . $ten_moi . '".';
                    $ten_sua[$ma] = $ten_moi;
                }
            }
        } elseif ($hanh_dong === 'xoa') {
            $dm = $ma > 0 ? dm_lay($db, $ma) : null;
            if (!$dm) {
                qt_bao('loi', 'Không tìm thấy danh mục.');
            } elseif ((int)$dm['so_san_pham'] > 0) {
                qt_bao('loi', 'Không xóa được "' . $dm['ten'] . '" vì còn ' . (int)$dm['so_san_pham'] . ' sản phẩm thuộc danh mục này. Hãy chuyển các sản phẩm sang danh mục khác trước.');
            } else {
                $stmt = $db->prepare("DELETE FROM danh_muc WHERE ma = ?");
                $stmt->bind_param('i', $ma);
                $stmt->execute();
                $stmt->close();
                qt_bao('ok', 'Đã xóa danh mục: ' . $dm['ten']);
            }
            qt_chuyen('quanlydanhmuc.php');
        } else {
            qt_chuyen('quanlydanhmuc.php');
        }
    } catch (mysqli_sql_exception $e) {
        // 1451: còn sản phẩm được thêm vào danh mục ngay trước khi xóa.
        if ($e->getCode() === 1451) {
            qt_bao('loi', 'Không xóa được vì danh mục vừa có sản phẩm. Vui lòng kiểm tra lại.');
        } else {
            error_log('KAMI247 quan ly danh muc: ' . $e->getMessage());
            qt_bao('loi', 'Lỗi hệ thống, thao tác chưa được thực hiện.');
        }
        qt_chuyen('quanlydanhmuc.php');
    }
}

/* ---------- Dữ liệu hiển thị ---------- */
$danh_muc = $db->query(
    "SELECT dm.ma, dm.ten, COUNT(sp.ma) AS so_san_pham,
            COALESCE(SUM(sp.dang_hoat_dong = 1), 0) AS dang_ban
       FROM danh_muc dm LEFT JOIN san_pham sp ON sp.ma_danh_muc = dm.ma
      GROUP BY dm.ma, dm.ten ORDER BY dm.ma"
)->fetch_all(MYSQLI_ASSOC);
$tong_san_pham = array_sum(array_map(fn($d) => (int)$d['so_san_pham'], $danh_muc));

qt_dau_trang('Quản lý danh mục', 'Thêm, đổi tên và xóa các nhóm sản phẩm của cửa hàng.', 'danh-muc', $admin);
?>
        <div class="thong-ke">
          <div class="o-thong-ke"><p>Số danh mục</p><strong><?= count($danh_muc) ?></strong></div>
          <div class="o-thong-ke"><p>Tổng sản phẩm</p><strong><?= (int)$tong_san_pham ?></strong></div>
          <div class="ngat-dong"></div>
        </div>

        <div class="hop" id="them-danh-muc">
          <p class="dong-nho">DANH MỤC MỚI</p>
          <h2>Thêm danh mục</h2>
          <?php qt_in_loi_form($loi_them); ?>
          <form action="quanlydanhmuc.php" method="post">
            <?= qt_csrf_input() ?>
            <input type="hidden" name="hanh_dong" value="them">
            <div class="truong">
              <label for="dm-ten-moi">Tên danh mục</label>
              <input class="o-nhap" id="dm-ten-moi" name="ten" type="text" maxlength="<?= DM_TEN_TOI_DA ?>" autocomplete="off" required value="<?= qt_e($ten_them) ?>" placeholder="Ví dụ: Bánh mì &amp; xôi">
              <p class="ghi-chu-nho">Không trùng với danh mục đã có. Danh mục mới hiện ngay ở trang <a href="danhmuc.php">Danh mục sản phẩm</a> của cửa hàng; trang chủ có các mục được dựng sẵn nên không tự thêm mục mới.</p>
            </div>
            <button class="nut" type="submit">Thêm danh mục</button>
          </form>
        </div>

        <div class="hop" id="danh-sach-danh-muc">
          <h2>Danh sách danh mục</h2>
          <div class="cuon-bang">
            <table>
              <caption><?= count($danh_muc) ?> danh mục</caption>
              <thead>
                <tr><th>Mã</th><th>Tên danh mục (sửa rồi bấm Lưu tên)</th><th>Sản phẩm</th><th>Thao tác</th></tr>
              </thead>
              <tbody>
              <?php if (!$danh_muc): ?>
                <tr><td colspan="4">Chưa có danh mục nào.</td></tr>
              <?php endif; ?>
              <?php foreach ($danh_muc as $d): ?>
                <?php $ma_d = (int)$d['ma']; ?>
                <tr>
                  <td><?= $ma_d ?></td>
                  <td>
                    <form class="form-dong" method="post" action="quanlydanhmuc.php">
                      <?= qt_csrf_input() ?>
                      <input type="hidden" name="hanh_dong" value="doi_ten">
                      <input type="hidden" name="ma" value="<?= $ma_d ?>">
                      <label class="an-nhan" for="dm-ten-<?= $ma_d ?>">Tên danh mục <?= $ma_d ?></label>
                      <input class="o-nhap o-nhap-dong" id="dm-ten-<?= $ma_d ?>" name="ten" type="text" maxlength="<?= DM_TEN_TOI_DA ?>" autocomplete="off" required value="<?= qt_e($ten_sua[$ma_d] ?? $d['ten']) ?>">
                      <button class="nut-nho" type="submit">Lưu tên</button>
                    </form>
                    <?php if (isset($loi_sua[$ma_d])): ?>
                      <p class="ghi-chu-nho" style="color:#a94442" role="alert"><?= qt_e($loi_sua[$ma_d]) ?></p>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?= (int)$d['so_san_pham'] ?> <small>(<?= (int)$d['dang_ban'] ?> đang bán)</small>
                  </td>
                  <td class="hanh-dong-qt">
                    <a class="nut-nho" href="quanlysanpham.php?danh_muc=<?= $ma_d ?>">Xem sản phẩm</a>
                    <a class="nut-nho" href="danhmuc.php?ma=<?= $ma_d ?>">Xem trên cửa hàng</a>
                    <form method="post" action="quanlydanhmuc.php" onsubmit="return confirm('Xóa danh mục này? Không thể hoàn tác.');">
                      <?= qt_csrf_input() ?>
                      <input type="hidden" name="hanh_dong" value="xoa">
                      <input type="hidden" name="ma" value="<?= $ma_d ?>">
                      <button class="nut-nho nguy-hiem" type="submit">Xóa</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="ghi-chu-nho">Danh mục còn sản phẩm (kể cả sản phẩm ngừng bán) không xóa được. Đổi danh mục của sản phẩm ở trang <a href="quanlysanpham.php">Quản lý sản phẩm</a>.</p>
        </div>
<?php
qt_chan_trang();
