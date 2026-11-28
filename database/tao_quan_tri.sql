-- KAMI247 — Tạo tài khoản quản trị viên mẫu để đăng nhập vào quantri.php
-- Chạy SAU khi đã import kami247.sql
--
--   Tên đăng nhập : quantri_mau
--   Mật khẩu      : Admin@123
--   Vai trò       : quan_tri
--   Trạng thái    : 1 (đang hoạt động)
--
-- Mật khẩu băm bên dưới là bcrypt (password_hash, PASSWORD_DEFAULT) — 60 ký tự,
-- thoả CHECK kiem_tra_nguoi_dung_7. Hãy đổi mật khẩu sau lần đăng nhập đầu tiên.

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE kami247;

INSERT INTO nguoi_dung
    (ten_dang_nhap, ho_ten, gmail, so_dien_thoai, mat_khau_bam, vai_tro, dang_hoat_dong)
VALUES
    ('quantri_mau',
     'Quản trị viên mẫu',
     'quantri@example.com',
     '+84912345678',
     '$2y$10$SdhEKvCGJR4TPUr3x5ZQau4xGXl/ew8X/qDEcqhpAZOU5zP4vAiUG',
     'quan_tri',
     1)
ON DUPLICATE KEY UPDATE
    ho_ten         = VALUES(ho_ten),
    mat_khau_bam   = VALUES(mat_khau_bam),
    vai_tro        = VALUES(vai_tro),
    dang_hoat_dong = VALUES(dang_hoat_dong);

SELECT ma, ten_dang_nhap, ho_ten, gmail, so_dien_thoai, vai_tro, dang_hoat_dong
FROM nguoi_dung
WHERE ten_dang_nhap = 'quantri_mau';
