<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Trang cũ "sản phẩm theo loại", đã gộp vào danhmuc.php. Chuyển hướng 301 sang danhmuc.php và đổi
 * tham số ma_loai thành ma, giữ q và sap_xep, để các link cũ vẫn mở đúng nhóm.
 */
/**
 * sanphamtheoloai.php — Trang cũ "sản phẩm theo loại", nay gộp vào danhmuc.php.
 * Giữ lại để link cũ (?ma_loai=, ?q=, ?sap_xep=) vẫn mở đúng nhóm.
 */
$tham_so = [];
$ma = filter_input(INPUT_GET, 'ma_loai', FILTER_VALIDATE_INT);
if ($ma && $ma > 0) {
    $tham_so['ma'] = $ma;
}
foreach (['q', 'sap_xep'] as $k) {
    if (is_string($_GET[$k] ?? null) && $_GET[$k] !== '') {
        $tham_so[$k] = $_GET[$k];
    }
}
header('Location: danhmuc.php' . ($tham_so ? '?' . http_build_query($tham_so) : ''), true, 301);
exit;
