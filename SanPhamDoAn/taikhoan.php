<?php
require_once __DIR__ . '/includes/auth.php';
yeuCauVaiTro('ADMIN');
$pageTitle = 'Quản lý tài khoản & Phân quyền - NovaHM';

$loi = '';

// Khoá / Mở khoá tài khoản trên bảng nhan_vien
if (isset($_GET['khoa']) || isset($_GET['mokhoa'])) {
    $id = (int)($_GET['khoa'] ?? $_GET['mokhoa']);
    $trangThaiMoi = isset($_GET['khoa']) ? 'Khoá' : 'Hoạt động';
    if ($id === (int)$currentUser['id'] && $trangThaiMoi === 'Khoá') {
        header('Location: taikhoan.php?err=selflock');
        exit;
    }
    $pdo->prepare("UPDATE nhan_vien SET trang_thai = :tt WHERE id = :id")->execute([':tt' => $trangThaiMoi, ':id' => $id]);
    ghiNhatKy($pdo, 'UPDATE', 'nhan_vien', $id, "Chuyển trạng thái tài khoản: $trangThaiMoi");
    header('Location: taikhoan.php?msg=updated');
    exit;
}

// Đổi vai trò phân quyền
if (isset($_POST['doi_vai_tro_id'])) {
    $id    = (int)$_POST['doi_vai_tro_id'];
    $id_vt = (int)$_POST['id_vai_tro'];
    if ($id === (int)$currentUser['id']) {
        header('Location: taikhoan.php?err=selfrole');
        exit;
    }
    $pdo->prepare("UPDATE nhan_vien SET id_vai_tro = :vt WHERE id = :id")
        ->execute([':vt' => $id_vt, ':id' => $id]);
    ghiNhatKy($pdo, 'UPDATE', 'nhan_vien', $id, "Cập nhật vai trò ID=$id_vt");
    header('Location: taikhoan.php?msg=role_updated');
    exit;
}

// Đặt lại mật khẩu
if (isset($_POST['reset_id'])) {
    $id = (int)$_POST['reset_id'];
    $mkMoi = trim($_POST['mk_moi'] ?? '');
    if (strlen($mkMoi) < 6) {
        $loi = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
    } else {
        $pdo->prepare("UPDATE nhan_vien SET mat_khau_hash = :h WHERE id = :id")
            ->execute([':h' => password_hash($mkMoi, PASSWORD_BCRYPT), ':id' => $id]);
        ghiNhatKy($pdo, 'UPDATE', 'nhan_vien', $id, 'Đặt lại mật khẩu');
        header('Location: taikhoan.php?msg=reset');
        exit;
    }
}

$dsTaiKhoan = $pdo->query("
    SELECT nv.id, nv.ma_nv, nv.ho_ten, nv.email, nv.trang_thai, nv.id_vai_tro,
           nv.lan_dang_nhap_cuoi, vt.ten_vai_tro, pb.ten_phong_ban
    FROM nhan_vien nv
    JOIN vai_tro vt ON vt.id = nv.id_vai_tro
    LEFT JOIN phong_ban pb ON pb.id = nv.id_phong_ban
    ORDER BY nv.id ASC
")->fetchAll();

$dsVaiTro = $pdo->query("SELECT id, ten_vai_tro FROM vai_tro ORDER BY id")->fetchAll();

function badgeTaiKhoan($tt) {
    return $tt === 'Hoạt động'
        ? '<span class="badge badge-success">Hoạt động</span>'
        : '<span class="badge" style="background-color:#fef2f2;color:#ef4444;">Khoá</span>';
}

require __DIR__ . '/includes/header.php';
?>
            <section class="data-section">
                <div class="section-header">
                    <h3>Quản lý tài khoản & Phân quyền vai trò</h3>
                </div>

                <?php if (isset($_GET['msg'])):
                    $mmap = [
                        'updated'      => 'Đã cập nhật trạng thái tài khoản.',
                        'role_updated' => 'Đã cập nhật vai trò phân quyền.',
                        'reset'        => 'Đã đặt lại mật khẩu thành công.'
                    ];
                ?>
                    <p style="background:#d1fae5;color:#059669;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= $mmap[$_GET['msg']] ?? '' ?></p>
                <?php endif; ?>
                <?php if (isset($_GET['err'])):
                    $emap = [
                        'selflock' => 'Không thể tự khoá tài khoản đang đăng nhập.',
                        'selfrole' => 'Không thể tự thay đổi vai trò của tài khoản đang đăng nhập.'
                    ];
                ?>
                    <p style="background:#fef2f2;color:#ef4444;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= $emap[$_GET['err']] ?? '' ?></p>
                <?php endif; ?>
                <?php if ($loi): ?>
                    <p style="background:#fef2f2;color:#ef4444;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= htmlspecialchars($loi) ?></p>
                <?php endif; ?>

                <table class="data-table">
                    <thead>
                        <tr><th>Mã NV</th><th>Họ và tên</th><th>Phòng ban</th><th>Email đăng nhập</th><th>Vai trò hệ thống</th><th>Đăng nhập cuối</th><th>Trạng thái</th><th>Thao tác</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($dsTaiKhoan as $tk): ?>
                        <tr>
                            <td><?= htmlspecialchars($tk['ma_nv']) ?></td>
                            <td><?= htmlspecialchars($tk['ho_ten']) ?></td>
                            <td><?= htmlspecialchars($tk['ten_phong_ban'] ?? '--') ?></td>
                            <td><?= htmlspecialchars($tk['email']) ?></td>
                            <td>
                                <form action="taikhoan.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="doi_vai_tro_id" value="<?= $tk['id'] ?>">
                                    <select name="id_vai_tro" onchange="this.form.submit()" style="padding:5px 8px;border:1px solid #cbd5e1;border-radius:6px;font-size:13px;">
                                        <?php foreach ($dsVaiTro as $vt): ?>
                                            <option value="<?= $vt['id'] ?>" <?= (int)$tk['id_vai_tro'] === (int)$vt['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($vt['ten_vai_tro']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </form>
                            </td>
                            <td><?= $tk['lan_dang_nhap_cuoi'] ? date('d/m/Y H:i', strtotime($tk['lan_dang_nhap_cuoi'])) : '--' ?></td>
                            <td><?= badgeTaiKhoan($tk['trang_thai']) ?></td>
                            <td style="white-space:nowrap;">
                                <button type="button" onclick="document.getElementById('reset-<?= $tk['id'] ?>').style.display='flex'"
                                        style="border:none;background:none;color:#3b82f6;cursor:pointer;margin-right:8px;" title="Đặt lại mật khẩu">
                                    <i class="fa-solid fa-key"></i>
                                </button>
                                <?php if ($tk['trang_thai'] === 'Hoạt động'): ?>
                                <a href="taikhoan.php?khoa=<?= $tk['id'] ?>" style="color:#f59e0b;margin-right:8px;" title="Khoá tài khoản"
                                   onclick="return confirm('Khoá tài khoản này?');"><i class="fa-solid fa-lock"></i></a>
                                <?php else: ?>
                                <a href="taikhoan.php?mokhoa=<?= $tk['id'] ?>" style="color:#10b981;margin-right:8px;" title="Mở khoá"><i class="fa-solid fa-lock-open"></i></a>
                                <?php endif; ?>

                                <div id="reset-<?= $tk['id'] ?>" style="display:none;align-items:center;gap:6px;margin-top:8px;">
                                    <form action="taikhoan.php" method="POST" style="display:flex;gap:6px;">
                                        <input type="hidden" name="reset_id" value="<?= $tk['id'] ?>">
                                        <input type="text" name="mk_moi" placeholder="Mật khẩu mới" required style="padding:4px 8px;border:1px solid #cbd5e1;border-radius:4px;font-size:13px;">
                                        <button type="submit" class="btn-primary" style="padding:4px 10px;font-size:13px;">Lưu</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
<?php require __DIR__ . '/includes/footer.php'; ?>