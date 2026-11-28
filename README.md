# KAMI247 — Cấu trúc dự án

```
kami247/
├── index.php              # Điểm vào, chuyển hướng sang trangchu.php
├── trangchu.php           # Trang chủ (PHP, lấy dữ liệu từ CSDL)
├── dangnhap.php           # Đăng nhập khách hàng (tài khoản quản trị không đăng nhập ở đây)
├── dangky.php             # Đăng ký khách hàng
├── dathang.php            # Giỏ hàng & đặt hàng
├── dathangthanhcong.php   # Xác nhận đặt hàng thành công
├── taikhoan.php           # Hồ sơ người dùng
├── danhmuc.php            # Danh mục sản phẩm (lọc, tìm, sắp xếp)
├── them_gio_hang.php      # Xử lý thêm/sửa/xóa giỏ hàng (AJAX + redirect)
│
├── quantri_dangnhap.php   # Đăng nhập quản trị (riêng, phiên riêng $_SESSION['idQuanTri'])
├── quantri_dangky.php     # Đăng ký quản trị (cần mã mời trong includes/quantri_cauhinh.php)
├── quantri.php            # Hồ sơ quản trị viên
├── quanlysanpham.php      # Quản lý sản phẩm: xem, tìm, thêm, sửa, ngừng bán, xóa, tải ảnh
├── quanlydanhmuc.php      # Quản lý danh mục: xem, thêm, đổi tên, xóa (khi chưa có sản phẩm)
├── quanlydonhang.php      # Quản lý đơn hàng: chi tiết, đổi trạng thái, thanh toán, ghi chú
├── quanlynguoidung.php    # Quản lý người dùng: xem, sửa, đổi vai trò, khóa/mở, xóa
│
├── includes/
│   ├── kami247.php        # Lớp ketnoi: kết nối CSDL + các hàm xử lý
│   ├── quantri_chung.php  # Dùng chung cho các trang quản lý: bảo vệ, CSRF, giao diện, phân trang
│   └── quantri_cauhinh.php # Mã mời đăng ký quản trị (đổi/để rỗng để tắt đăng ký)
│
├── css/                   # Toàn bộ stylesheet
│   ├── site.css           # Style dùng chung
│   ├── trangchu.css
│   ├── dangnhap.css
│   ├── dangky.css
│   ├── dathang.css
│   ├── dathangthanhcong.css
│   ├── taikhoan.css
│   ├── quantri.css
│   ├── quanlysanpham.css
│   ├── quanlydonhang.css
│   └── quanlynguoidung.css
│
├── html/                  # Giao diện mẫu tĩnh (prototype, không chạy PHP)
│   ├── trangchu.html
│   ├── dangnhap.html
│   ├── dangky.html
│   ├── dathang.html
│   ├── dathangthanhcong.html
│   ├── taikhoan.html
│   ├── quantri.html
│   ├── quanlysanpham.html
│   ├── quanlydonhang.html
│   └── quanlynguoidung.html
│
├── assets/                # Ảnh, icon SVG, favicon
│   └── anh-web/           # Ảnh JPG dùng trong trang
│
└── database/
    ├── kami247.sql        # Script tạo CSDL + dữ liệu mẫu
    └── tao_quan_tri.sql   # Tạo tài khoản quản trị mẫu (quantri_mau / Admin@123)
```

## Quy ước đường dẫn

- Các trang PHP nằm ở thư mục gốc → CSS: `css/…`, include: `includes/kami247.php`, ảnh: `assets/…`
- Các trang HTML mẫu nằm trong `html/` → CSS: `../css/…`, ảnh: `../assets/…`, link sang PHP: `../ten-trang.php`
- Link giữa các trang PHP với nhau giữ nguyên dạng tương đối (`dangnhap.php`, `dathang.php#gio-hang`).

## Chạy dự án

1. Import `database/kami247.sql` vào MySQL (tên CSDL: `kami247`).
2. Import `database/tao_quan_tri.sql` để có tài khoản quản trị mẫu.
3. Kiểm tra thông tin kết nối trong `includes/kami247.php` (host/user/pass).
4. Đặt thư mục này vào `htdocs` (XAMPP) và mở `http://localhost/kami247/`.

Tài khoản quản trị mẫu: `quantri_mau` / `Admin@123` — đăng nhập tại `quantri_dangnhap.php`
(hãy đổi mật khẩu này trước khi đưa lên mạng).

## Ghi chú

- Khách hàng và quản trị viên có luồng đăng nhập/đăng ký riêng và phiên riêng: khách dùng
  `$_SESSION['idUser']`, quản trị dùng `$_SESSION['idQuanTri']`. Đăng nhập quản trị không làm
  khách "đăng nhập" phía cửa hàng và ngược lại.
- Các trang `quantri*.php` và `quanly*.php` chặn người chưa đăng nhập quản trị (về `quantri_dangnhap.php`),
  kiểm tra lại vai trò/trạng thái trong CSDL ở mỗi lần tải, và mọi thao tác ghi đều có CSRF.
- Quản lý đơn hàng chỉ cho chuyển tiến trạng thái hoặc hủy (cần lý do); "Đã giao" và "Đã hủy" là
  trạng thái cuối. Đặt hàng hiện không trừ tồn kho nên hủy đơn không hoàn tồn kho.
- Ảnh sản phẩm tải lên được lưu ở `assets/san-pham/` (tối đa 2 MB; JPG, PNG, WEBP, GIF).
- Trang chủ `trangchu.php` lấy danh mục và sản phẩm **đang bán** từ CSDL: thêm, sửa, ngừng bán sản phẩm
  hoặc đổi danh mục ở trang quản trị là trang chủ đổi theo ngay. Danh mục chưa có sản phẩm đang bán thì
  không hiện. 5 danh mục gốc giữ mã neo cũ (`#mi`, `#nuoc`, `#com`, `#snack`, `#kem`), danh mục khác dùng `#dm-<mã>`.
  Thanh danh mục ở `dathang.php` và `dathangthanhcong.php` vẫn là 5 link viết sẵn.
- Thư mục `html/` là bản mẫu giao diện tĩnh, không chạy PHP và không dùng dữ liệu thật.
