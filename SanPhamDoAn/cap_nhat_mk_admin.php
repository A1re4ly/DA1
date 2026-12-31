<?php
require_once __DIR__ . '/includes/db.php';

$emailAdmin = 'admin@novacompany.vn';
$mkMoi      = '123456';
$hash       = password_hash($mkMoi, PASSWORD_BCRYPT);

$stmt = $pdo->prepare("UPDATE nhan_vien SET mat_khau_hash = :hash WHERE email = :email");
$stmt->execute([':hash' => $hash, ':email' => $emailAdmin]);

if ($stmt->rowCount() > 0) {
    echo "<p style='font-family:sans-serif;color:#059669'>Đã cập nhật mật khẩu cho $emailAdmin thành '$mkMoi' trên bảng nhan_vien. Hãy xoá file cap_nhat_mk_admin.php rồi đăng nhập tại login.php.</p>";
} else {
    echo "<p style='font-family:sans-serif;color:#ef4444'>Không tìm thấy tài khoản $emailAdmin trong bảng nhan_vien.</p>";
}