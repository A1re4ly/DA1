<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

const VAI_TRO_QUAN_TRI = ['ADMIN', 'HR', 'KETOAN', 'TRUONGPHONG'];

$currentUser = [
    'id'                => $_SESSION['user_id'],
    'ten'               => $_SESSION['user_name'] ?? 'Người dùng',
    'vai_tro'           => $_SESSION['user_role'] ?? 'NHANVIEN',
    'id_nv'             => $_SESSION['id_nv']     ?? $_SESSION['user_id'],
    'la_admin'          => in_array($_SESSION['user_role'] ?? 'NHANVIEN', VAI_TRO_QUAN_TRI, true),
    'quyen'             => [],
    'phong_ban_quan_ly' => [],
];

// Nạp danh sách quyền hạn thực tế từ bảng vai_tro_quyen cho MỌI vai trò (kể cả ADMIN)
try {
    $s = $pdo->prepare("
        SELECT qh.ma_quyen
        FROM vai_tro_quyen vq
        JOIN quyen_han qh ON qh.id = vq.id_quyen
        JOIN vai_tro vt   ON vt.id = vq.id_vai_tro
        WHERE vt.ma_vai_tro = :vt
    ");
    $s->execute([':vt' => $currentUser['vai_tro']]);
    $currentUser['quyen'] = $s->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $currentUser['quyen'] = [];
}

if ($currentUser['vai_tro'] === 'TRUONGPHONG' && !empty($currentUser['id_nv'])) {
    try {
        $s = $pdo->prepare("SELECT id FROM phong_ban WHERE truong_phong_id = :id");
        $s->execute([':id' => $currentUser['id_nv']]);
        $currentUser['phong_ban_quan_ly'] = $s->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        $currentUser['phong_ban_quan_ly'] = [];
    }
}

function laVaiTro(...$dsVaiTro) {
    global $currentUser;
    return in_array($currentUser['vai_tro'] ?? '', $dsVaiTro, true);
}

/** Kiểm tra đúng quyền trong bảng vai_tro_quyen (Admin không còn full quyền mặc định) */
function coQuyen($maQuyen) {
    global $currentUser;
    return in_array($maQuyen, $currentUser['quyen'] ?? [], true);
}

function yeuCauVaiTro(...$dsVaiTroChoPhep) {
    global $currentUser;
    if (!laVaiTro(...$dsVaiTroChoPhep)) {
        $trangVe = $currentUser['la_admin'] ? 'index.php' : 'trangcanhan.php';
        header("Location: $trangVe?err=noaccess");
        exit;
    }
}

function yeuCauQuyen($maQuyen) {
    global $currentUser;
    if (!coQuyen($maQuyen)) {
        $trangVe = $currentUser['la_admin'] ? 'index.php' : 'trangcanhan.php';
        header("Location: $trangVe?err=noaccess");
        exit;
    }
}

function yeuCauQuanTri() {
    global $currentUser;
    if (!$currentUser['la_admin']) {
        header('Location: trangcanhan.php?err=noaccess');
        exit;
    }
}

function yeuCauCoHoSoNhanVien() {
    global $currentUser;
    if (empty($currentUser['id_nv'])) {
        header('Location: index.php?err=noprofile');
        exit;
    }
}

function formatTien($so) {
    return number_format((float)$so, 0, ',', '.') . ' đ';
}

function thongTinChotThang(PDO $pdo, $thang, $nam) {
    try {
        $s = $pdo->prepare("
            SELECT cbc.*, nv.email AS email_nguoi_chot,
                   COALESCE(nv.ho_ten, 'Nhân sự') AS ten_nguoi_chot
            FROM chot_bang_cong cbc
            LEFT JOIN nhan_vien nv ON nv.id = cbc.id_nguoi_chot
            WHERE cbc.thang = :t AND cbc.nam = :n
        ");
        $s->execute([':t' => $thang, ':n' => $nam]);
        return $s->fetch() ?: null;
    } catch (Exception $e) {
        return null;
    }
}

function thangDaChot(PDO $pdo, $thang, $nam) {
    return thongTinChotThang($pdo, $thang, $nam) !== null;
}

function ghiNhatKy(PDO $pdo, $hanhDong, $doiTuong, $idDoiTuong = null, $chiTiet = '') {
    global $currentUser;
    $stmt = $pdo->prepare("INSERT INTO nhat_ky_hoat_dong (id_nguoi_dung, hanh_dong, doi_tuong, id_doi_tuong, chi_tiet, dia_chi_ip)
                            VALUES (:uid, :hd, :dt, :id, :ct, :ip)");
    $stmt->execute([
        ':uid' => $currentUser['id'] ?? null,
        ':hd'  => $hanhDong,
        ':dt'  => $doiTuong,
        ':id'  => $idDoiTuong,
        ':ct'  => $chiTiet,
        ':ip'  => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
}