<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Trang "Tất cả món" và trang từng nhóm. Tham số GET: ma (nhóm), q (tìm theo tên, mô tả, mã hàng),
 * sap_xep (moi_nhat, gia_tang, gia_giam, ten_az). Câu SQL được ghép từ điều kiện, còn giá trị đi qua prepared statement.
 * Lưu ý: cột ma_hang dùng bảng mã ascii nên phải CONVERT sang utf8mb4 khi LIKE, nếu không tìm chữ có dấu sẽ lỗi 1267.
 */
/**
 * danhmuc.php — Tất cả món, lọc theo nhóm (?ma=), tìm (?q=) và sắp xếp (?sap_xep=).
 * Trang cửa hàng (khung ứng dụng): một lưới thẻ món, cùng kiểu thẻ với trang chủ và trang chi tiết.
 */
require_once __DIR__ . '/includes/giao_dien.php';

$db = gd_db();

$kq = $db->query(
    "SELECT dm.ma, dm.ten, COUNT(sp.ma) AS so_mon
       FROM danh_muc dm LEFT JOIN san_pham sp ON sp.ma_danh_muc = dm.ma AND sp.dang_hoat_dong = 1
      GROUP BY dm.ma, dm.ten ORDER BY dm.ma"
);
$danh_muc = $kq ? $kq->fetch_all(MYSQLI_ASSOC) : [];
$tong_tat_ca = array_sum(array_map(fn($d) => (int)$d['so_mon'], $danh_muc));

$ma = filter_input(INPUT_GET, 'ma', FILTER_VALIDATE_INT);
$ma = ($ma && $ma > 0) ? $ma : 0;
$dm_chon = null;
foreach ($danh_muc as $d) {
    if ((int)$d['ma'] === $ma) {
        $dm_chon = $d;
    }
}
$tu_khoa = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$sap_xep = is_string($_GET['sap_xep'] ?? null) ? $_GET['sap_xep'] : 'moi_nhat';
$thu_tu = [
    'moi_nhat' => ['sp.ma DESC', 'Mới nhất'],
    'gia_tang' => ['sp.gia_ban ASC, sp.ten ASC', 'Giá thấp đến cao'],
    'gia_giam' => ['sp.gia_ban DESC, sp.ten ASC', 'Giá cao đến thấp'],
    'ten_az'   => ['sp.ten ASC', 'Tên A đến Z'],
];
if (!isset($thu_tu[$sap_xep])) {
    $sap_xep = 'moi_nhat';
}

$sql = "SELECT sp.ma, sp.ma_danh_muc, sp.duong_dan, sp.ten, sp.quy_cach, sp.gia_ban, sp.gia_truoc_giam, sp.duong_dan_anh
          FROM san_pham sp WHERE sp.dang_hoat_dong = 1";
$kieu = '';
$tham_so = [];
if ($dm_chon) {
    $sql .= ' AND sp.ma_danh_muc = ?';
    $kieu .= 'i';
    $tham_so[] = $ma;
}
if ($tu_khoa !== '') {
    // ma_hang lưu bảng mã ascii; đổi sang utf8mb4 để so sánh được với từ khóa có dấu (tránh lỗi 1267).
    $sql .= ' AND (sp.ten LIKE ? OR sp.mo_ta LIKE ? OR CONVERT(sp.ma_hang USING utf8mb4) LIKE ?)';
    $like = '%' . addcslashes($tu_khoa, '%_\\') . '%';
    $kieu .= 'sss';
    array_push($tham_so, $like, $like, $like);
}
$sql .= ' ORDER BY ' . $thu_tu[$sap_xep][0];
$stmt = $db->prepare($sql);
if ($kieu !== '') {
    $stmt->bind_param($kieu, ...$tham_so);
}
$stmt->execute();
$san_pham = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$tieu_de_nhom = $dm_chon ? $dm_chon['ten'] : 'Tất cả món';
$giu = fn(array $them) => http_build_query(array_filter(array_merge(['ma' => $ma ?: null, 'q' => $tu_khoa ?: null, 'sap_xep' => $sap_xep !== 'moi_nhat' ? $sap_xep : null], $them), fn($v) => $v !== null && $v !== ''));
$so_nhom = count(array_filter($danh_muc, fn($d) => (int)$d['so_mon'] > 0));

gd_dau([
    'tieu_de' => $tieu_de_nhom . ': ' . count($san_pham) . ' món tại KAMI247',
    'mo_ta'   => ($dm_chon ? $dm_chon['ten'] . ' tại KAMI247: ' : 'Tất cả món tại KAMI247: ') . count($san_pham) . ' món, đặt trên web và giao tận nơi.',
    'trang'   => 'danh-muc',
]);
?>
  <div class="app"><div class="wrap">
    <div class="app__head">
      <nav class="duong-dan-trang" aria-label="Vị trí"><a href="trangchu.php">Trang chủ</a><span aria-hidden="true">/</span><?php if ($dm_chon): ?><a href="danhmuc.php">Danh mục</a><span aria-hidden="true">/</span><span aria-current="page"><?= gd_e($dm_chon['ten']) ?></span><?php else: ?><span aria-current="page">Danh mục</span><?php endif; ?></nav>
      <h1><?= gd_e($tieu_de_nhom) ?></h1>
      <p><?= $dm_chon ? (int)$dm_chon['so_mon'] . ' món trong nhóm này.' : $tong_tat_ca . ' món trong ' . $so_nhom . ' nhóm.' ?> Bấm vào món để xem quy cách và giá, hoặc thêm thẳng vào giỏ.</p>
    </div>

    <div class="bo-loc">
      <nav class="chip-dm" aria-label="Nhóm món">
        <a href="danhmuc.php<?= ($q = $giu(['ma' => null])) !== '' ? '?' . gd_e($q) : '' ?>"<?= !$dm_chon ? ' aria-current="page"' : '' ?>>Tất cả<small><?= (int)$tong_tat_ca ?></small></a>
        <?php foreach ($danh_muc as $d): if ((int)$d['so_mon'] === 0) { continue; } ?>
          <a href="danhmuc.php?<?= gd_e($giu(['ma' => (int)$d['ma']])) ?>"<?= $dm_chon && (int)$d['ma'] === $ma ? ' aria-current="page"' : '' ?>><?= gd_e($d['ten']) ?><small><?= (int)$d['so_mon'] ?></small></a>
        <?php endforeach; ?>
      </nav>
      <form method="get" action="danhmuc.php" role="search">
        <?php if ($dm_chon): ?><input type="hidden" name="ma" value="<?= (int)$ma ?>"><?php endif; ?>
        <div class="field">
          <label for="tim">Tìm món</label>
          <input id="tim" name="q" type="search" maxlength="100" value="<?= gd_e($tu_khoa) ?>" placeholder="Tên món hoặc mã hàng">
        </div>
        <div class="field field--sap-xep">
          <label for="sap-xep">Sắp xếp</label>
          <select id="sap-xep" name="sap_xep" onchange="this.form.submit()">
            <?php foreach ($thu_tu as $k => [, $nhan]): ?>
              <option value="<?= gd_e($k) ?>"<?= $k === $sap_xep ? ' selected' : '' ?>><?= gd_e($nhan) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn--secondary" type="submit">Tìm món</button>
      </form>
    </div>

    <?php if ($tu_khoa !== ''): ?>
      <p class="ket-qua"><?= count($san_pham) ?> món khớp “<?= gd_e($tu_khoa) ?>”. <a class="link" href="danhmuc.php<?= ($q = $giu(['q' => null])) !== '' ? '?' . gd_e($q) : '' ?>">Bỏ tìm kiếm</a></p>
    <?php endif; ?>

    <?php if ($san_pham): ?>
      <div class="luoi-mon">
        <?php foreach ($san_pham as $sp) { gd_the_mon($sp); } ?>
      </div>
    <?php else: ?>
      <div class="trong">
        <h2>Không có món nào khớp</h2>
        <p>Thử từ khóa ngắn hơn, hoặc xem tất cả món.</p>
        <a class="btn btn--secondary" href="danhmuc.php">Xem tất cả món</a>
      </div>
    <?php endif; ?>
  </div></div>
<?php
echo gd_script_them_gio();
gd_cuoi();
