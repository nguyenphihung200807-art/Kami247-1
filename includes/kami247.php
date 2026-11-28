<?php
/*
 * GHI CHÚ CHO NGƯỜI ĐỌC
 * Lớp ketnoi: mở kết nối mysqli tới CSDL kami247 (thông tin kết nối nằm trong hàm __construct, không chia sẻ công khai).
 * Chứa các truy vấn dùng chung cho đăng nhập, kiểm tra trùng, đăng ký khách và đăng ký quản trị, đều dùng prepared statement.
 */
class ketnoi {
    public $host = "localhost";
    public $user = "root";
    public $pass = "";
    public $dbname = "kami247";
    public $db; 

    function __construct()
    {
        $this->db = new mysqli($this->host, $this->user, $this->pass, $this->dbname);

        if ($this->db->connect_error) {
            die("Kết nối CSDL thất bại: " . $this->db->connect_error);
        }

        $this->db->set_charset("utf8");
    }   
        
    function XuLyDangNhap($user) {
        $stmt = $this->db->prepare(
            "SELECT * FROM nguoi_dung WHERE ten_dang_nhap = ?"
        );
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("s", $user);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $kq = $stmt->get_result();
        $stmt->close();
        return $kq;
    }

    function KiemTraTrung($user, $gmail, $sdt) {
        $stmt = $this->db->prepare(
            "SELECT ma, ten_dang_nhap, gmail, so_dien_thoai FROM nguoi_dung 
             WHERE ten_dang_nhap = ? OR gmail = ? OR so_dien_thoai = ?"
        );
        if (!$stmt) {
            return false;
        }

        $stmt->bind_param("sss", $user, $gmail, $sdt);
        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $kq = $stmt->get_result();
        $stmt->close();
        return $kq;
    }

    function XuLyDangKy($user, $hoten, $gmail, $sdt, $pass_bam) {
        $stmt = $this->db->prepare(
            "INSERT INTO nguoi_dung (ten_dang_nhap, ho_ten, gmail, so_dien_thoai, mat_khau_bam, vai_tro, dang_hoat_dong) 
             VALUES (?, ?, ?, ?, ?, DEFAULT, 1)"
        );
        if (!$stmt) {
            return false;
        }

        $ho_ten_val = (empty($hoten) && $hoten !== '0') ? null : $hoten;
        $stmt->bind_param("sssss", $user, $ho_ten_val, $gmail, $sdt, $pass_bam);
        $kq = $stmt->execute();
        $stmt->close();
        return $kq;
    }

    // Tạo tài khoản quản trị viên (chỉ gọi từ quantri_dangky.php sau khi kiểm tra mã mời).
    function XuLyDangKyQuanTri($user, $hoten, $gmail, $sdt, $pass_bam) {
        $stmt = $this->db->prepare(
            "INSERT INTO nguoi_dung (ten_dang_nhap, ho_ten, gmail, so_dien_thoai, mat_khau_bam, vai_tro, dang_hoat_dong)
             VALUES (?, ?, ?, ?, ?, 'quan_tri', 1)"
        );
        if (!$stmt) {
            return false;
        }

        $ho_ten_val = (empty($hoten) && $hoten !== '0') ? null : $hoten;
        $stmt->bind_param("sssss", $user, $ho_ten_val, $gmail, $sdt, $pass_bam);
        $kq = $stmt->execute();
        $stmt->close();
        return $kq;
    }
}
?>
