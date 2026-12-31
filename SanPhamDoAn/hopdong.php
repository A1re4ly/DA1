<?php
require_once __DIR__ . '/includes/auth.php';
yeuCauQuyen('NHANVIEN_SUA');  // Admin (nếu được cấp quyền) + Nhân sự tổng hợp
require_once __DIR__ . '/includes/pdf_hopdong.php';

$pageTitle = 'Hợp đồng lao động - NovaHM';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Tải PDF hợp đồng đã ký (phải chạy trước header.php)
if (isset($_GET['download_pdf'])) {
    $idPdf = (int)$_GET['download_pdf'];
    $s = $pdo->prepare("SELECT ma_hd, file_pdf_da_ky FROM hop_dong_lao_dong WHERE id = :id AND trang_thai_ky = 'Đã ký'");
    $s->execute([':id' => $idPdf]);
    $rowPdf = $s->fetch();
    if ($rowPdf && !empty($rowPdf['file_pdf_da_ky'])) {
        xuatPdfHopDongAnToan($rowPdf['file_pdf_da_ky'], $rowPdf['ma_hd']);
    }
    http_response_code(404);
    exit('Không tìm thấy tệp PDF đã ký cho hợp đồng này.');
}

$loi    = '';
$moForm = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $loi = 'Phiên thao tác không hợp lệ (CSRF). Vui lòng tải lại trang và thử lại.';
    } else {
        $action = $_POST['action'] ?? 'luu';

        // 1. Xoá hợp đồng (chỉ cho phép khi Nháp hoặc Từ chối)
        if ($action === 'xoa') {
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("DELETE FROM hop_dong_lao_dong WHERE id = :id AND trang_thai_ky IN ('Nháp','Từ chối')");
            $stmt->execute([':id' => $id]);
            if ($stmt->rowCount() === 1) {
                ghiNhatKy($pdo, 'DELETE', 'hop_dong_lao_dong', $id, 'Xoá hợp đồng');
                header('Location: hopdong.php?msg=deleted');
                exit;
            }
            header('Location: hopdong.php?err=locked');
            exit;
        }

        // 2. Gửi ký cho nhân viên
        if ($action === 'gui_ky') {
            $id = (int)($_POST['id'] ?? 0);
            $s = $pdo->prepare("SELECT id, ma_hd, id_nv, noi_dung_hd, trang_thai_ky FROM hop_dong_lao_dong WHERE id = :id");
            $s->execute([':id' => $id]);
            $hd = $s->fetch();

            if (!$hd) {
                header('Location: hopdong.php?err=not_found');
                exit;
            }
            if (!in_array($hd['trang_thai_ky'], ['Nháp', 'Từ chối'], true)) {
                header('Location: hopdong.php?err=locked');
                exit;
            }
            if (trim((string)$hd['noi_dung_hd']) === '') {
                header('Location: hopdong.php?sua=' . $id . '&err=empty_content#formHopDong');
                exit;
            }

            $upd = $pdo->prepare("
                UPDATE hop_dong_lao_dong
                SET trang_thai_ky = 'Chờ ký',
                    ngay_gui_ky = NOW(),
                    ly_do_tu_choi = NULL
                WHERE id = :id AND trang_thai_ky IN ('Nháp','Từ chối')
            ");
            $upd->execute([':id' => $id]);

            if ($upd->rowCount() === 1) {
                ghiNhatKy($pdo, 'GUI_KY', 'hop_dong_lao_dong', $id, "Gửi ký hợp đồng {$hd['ma_hd']}");
                try {
                    $pdo->prepare("
                        INSERT INTO thong_bao (id_nguoi_dung, tieu_de, noi_dung, lien_ket)
                        VALUES (:uid, :td, :nd, :lk)
                    ")->execute([
                        ':uid' => $hd['id_nv'],
                        ':td'  => 'Hợp đồng chờ ký điện tử',
                        ':nd'  => "Hợp đồng {$hd['ma_hd']} đã được gửi tới bạn. Vui lòng xem nội dung và ký điện tử.",
                        ':lk'  => 'hopdong_canhan.php?id=' . $id,
                    ]);
                } catch (Throwable $e) {
                    error_log('[hopdong thong_bao] ' . $e->getMessage());
                }
            }
            header('Location: hopdong.php?msg=sent');
            exit;
        }

        // 3. Thêm mới / Cập nhật hợp đồng (chỉ sửa được khi Nháp hoặc Từ chối)
        if ($action === 'luu') {
            $id        = (int)($_POST['id'] ?? 0);
            $ma_hd     = trim($_POST['ma_hd'] ?? '');
            $id_nv     = (int)($_POST['id_nv'] ?? 0);
            $loai      = trim($_POST['loai_hop_dong'] ?? '');
            $batDau    = $_POST['ngay_bat_dau'] ?? '';
            $ketThuc   = trim($_POST['ngay_ket_thuc'] ?? '') !== '' ? $_POST['ngay_ket_thuc'] : null;
            $mucLuongRaw = trim($_POST['muc_luong_hd'] ?? '');
            $mucLuong  = $mucLuongRaw !== '' ? (float)$mucLuongRaw : null;
            $noiDungHd = trim($_POST['noi_dung_hd'] ?? '');

            $moForm = true;

            if ($ma_hd === '' || !$id_nv || $loai === '' || $batDau === '') {
                $loi = 'Vui lòng điền đầy đủ mã hợp đồng, nhân viên, loại hợp đồng và ngày bắt đầu.';
            } elseif ($ketThuc !== null && strtotime($ketThuc) < strtotime($batDau)) {
                $loi = 'Ngày hết hạn phải sau hoặc bằng ngày bắt đầu.';
            } elseif ($mucLuong !== null && $mucLuong < 0) {
                $loi = 'Mức lương hợp đồng không được âm.';
            } else {
                $trangThai = 'Còn hiệu lực';
                if ($ketThuc !== null) {
                    $con = (strtotime($ketThuc) - time()) / 86400;
                    if ($con < 0) $trangThai = 'Hết hạn';
                    elseif ($con <= 30) $trangThai = 'Sắp hết hạn';
                }

                try {
                    if ($id > 0) {
                        $chk = $pdo->prepare("SELECT trang_thai_ky FROM hop_dong_lao_dong WHERE id = :id");
                        $chk->execute([':id' => $id]);
                        $ttKyHienTai = $chk->fetchColumn();

                        if ($ttKyHienTai === false) {
                            $loi = 'Không tìm thấy hợp đồng cần sửa.';
                            $moForm = false;
                        } elseif (!in_array($ttKyHienTai, ['Nháp', 'Từ chối'], true)) {
                            $loi = 'Hợp đồng đang chờ ký hoặc đã ký, không thể chỉnh sửa.';
                            $moForm = false;
                        } else {
                            $stmt = $pdo->prepare("
                                UPDATE hop_dong_lao_dong
                                SET ma_hd = :ma_hd, id_nv = :id_nv, loai_hop_dong = :loai,
                                    ngay_bat_dau = :bd, ngay_ket_thuc = :kt, muc_luong_hd = :luong,
                                    noi_dung_hd = :nd, trang_thai = :tt
                                WHERE id = :id AND trang_thai_ky IN ('Nháp','Từ chối')
                            ");
                            $stmt->execute([
                                ':ma_hd' => $ma_hd, ':id_nv' => $id_nv, ':loai' => $loai,
                                ':bd' => $batDau, ':kt' => $ketThuc, ':luong' => $mucLuong,
                                ':nd' => $noiDungHd, ':tt' => $trangThai, ':id' => $id,
                            ]);
                            ghiNhatKy($pdo, 'UPDATE', 'hop_dong_lao_dong', $id, "Cập nhật hợp đồng $ma_hd");
                            header('Location: hopdong.php?msg=updated');
                            exit;
                        }
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO hop_dong_lao_dong
                                (ma_hd, id_nv, loai_hop_dong, ngay_bat_dau, ngay_ket_thuc, muc_luong_hd, noi_dung_hd, trang_thai, trang_thai_ky)
                            VALUES
                                (:ma_hd, :id_nv, :loai, :bd, :kt, :luong, :nd, :tt, 'Nháp')
                        ");
                        $stmt->execute([
                            ':ma_hd' => $ma_hd, ':id_nv' => $id_nv, ':loai' => $loai,
                            ':bd' => $batDau, ':kt' => $ketThuc, ':luong' => $mucLuong,
                            ':nd' => $noiDungHd, ':tt' => $trangThai,
                        ]);
                        ghiNhatKy($pdo, 'CREATE', 'hop_dong_lao_dong', (int)$pdo->lastInsertId(), "Tạo hợp đồng nháp $ma_hd");
                        header('Location: hopdong.php?msg=saved');
                        exit;
                    }
                } catch (PDOException $e) {
                    $isDup = (($e->errorInfo[1] ?? 0) === 1062) || str_contains($e->getMessage(), 'Duplicate');
                    $loi = $isDup
                        ? 'Mã hợp đồng này đã tồn tại.'
                        : 'Lỗi khi lưu: ' . $e->getMessage();
                }
            }
        }
    }
}

$dangSua = null;
if (isset($_GET['sua'])) {
    $s = $pdo->prepare("SELECT * FROM hop_dong_lao_dong WHERE id = :id");
    $s->execute([':id' => (int)$_GET['sua']]);
    $rowSua = $s->fetch();
    if ($rowSua) {
        if (in_array($rowSua['trang_thai_ky'], ['Nháp', 'Từ chối'], true)) {
            $dangSua = $rowSua;
            $moForm  = true;
        } else {
            $loi = 'Hợp đồng này đang chờ ký hoặc đã ký, không thể chỉnh sửa.';
        }
    }
}

$dsHopDong = $pdo->query("
    SELECT hd.id, hd.ma_hd, hd.loai_hop_dong, hd.ngay_bat_dau, hd.ngay_ket_thuc,
           hd.trang_thai, hd.trang_thai_ky, hd.noi_dung_hd, hd.ly_do_tu_choi,
           hd.ngay_nv_ky, hd.file_pdf_da_ky,
           nv.ma_nv, nv.ho_ten
    FROM hop_dong_lao_dong hd
    JOIN nhan_vien nv ON nv.id = hd.id_nv
    ORDER BY hd.id DESC
")->fetchAll();

$dsNhanVienChon = $pdo->query("SELECT id, ma_nv, ho_ten FROM nhan_vien ORDER BY ho_ten")->fetchAll();

function badgeHopDong($tt) {
    $map = ['Còn hiệu lực' => 'badge-success', 'Sắp hết hạn' => 'badge-warning'];
    if (isset($map[$tt])) {
        return '<span class="badge ' . $map[$tt] . '">' . htmlspecialchars($tt, ENT_QUOTES, 'UTF-8') . '</span>';
    }
    return '<span class="badge" style="background-color:#fef2f2;color:#ef4444;">' . htmlspecialchars($tt, ENT_QUOTES, 'UTF-8') . '</span>';
}

function badgeTrangThaiKy($tt) {
    if ($tt === 'Đã ký')  return '<span class="badge badge-success">Đã ký</span>';
    if ($tt === 'Chờ ký') return '<span class="badge badge-warning">Chờ ký</span>';
    if ($tt === 'Từ chối') return '<span class="badge" style="background-color:#fef2f2;color:#ef4444;">Từ chối</span>';
    return '<span class="badge" style="background-color:#f1f5f9;color:#475569;">Nháp</span>';
}

require __DIR__ . '/includes/header.php';
?>
            <section class="data-section">
                <div class="section-header">
                    <h3>Quản lý hợp đồng lao động</h3>
                    <button type="button" class="btn-primary" onclick="document.getElementById('formHopDong').style.display='block'">+ Tạo hợp đồng mới</button>
                </div>

                <?php if (isset($_GET['msg'])):
                    $mmap = [
                        'saved'   => 'Đã tạo hợp đồng nháp mới. Bạn có thể bấm "Gửi ký" khi nội dung đã hoàn thiện.',
                        'updated' => 'Đã cập nhật hợp đồng.',
                        'sent'    => 'Đã gửi hợp đồng chờ nhân viên ký điện tử.',
                        'deleted' => 'Đã xoá hợp đồng.',
                    ];
                    if (isset($mmap[$_GET['msg']])):
                ?>
                    <p style="background:#d1fae5;color:#059669;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= htmlspecialchars($mmap[$_GET['msg']], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; endif; ?>

                <?php if (isset($_GET['err'])):
                    $emap = [
                        'locked'        => 'Không thể sửa, gửi hoặc xoá hợp đồng đang chờ ký hoặc đã ký.',
                        'empty_content' => 'Vui lòng nhập nội dung điều khoản hợp đồng và lưu trước khi bấm "Gửi ký".',
                        'not_found'     => 'Không tìm thấy hợp đồng.',
                    ];
                    if (isset($emap[$_GET['err']])):
                ?>
                    <p style="background:#fef2f2;color:#ef4444;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= htmlspecialchars($emap[$_GET['err']], ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; endif; ?>

                <?php if ($loi): ?>
                    <p style="background:#fef2f2;color:#ef4444;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>

                <div id="formHopDong" style="display:<?= $moForm ? 'block' : 'none' ?>; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:20px; margin-bottom:20px;">
                    <h4 style="margin:0 0 14px;color:#0f172a;"><?= $dangSua ? 'Cập nhật hợp đồng ' . htmlspecialchars($dangSua['ma_hd'], ENT_QUOTES, 'UTF-8') : 'Tạo hợp đồng lao động mới' ?></h4>
                    <form action="hopdong.php" method="POST" style="display:grid; grid-template-columns: repeat(3,1fr); gap:14px; align-items:end;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="luu">
                        <input type="hidden" name="id" value="<?= (int)($dangSua['id'] ?? 0) ?>">

                        <div>
                            <label style="font-size:13px;font-weight:600;color:#334155;">Mã hợp đồng *</label><br>
                            <input type="text" name="ma_hd" placeholder="HD-2026-010" value="<?= htmlspecialchars($dangSua['ma_hd'] ?? ($_POST['ma_hd'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                        </div>
                        <div>
                            <label style="font-size:13px;font-weight:600;color:#334155;">Nhân viên *</label><br>
                            <?php $nvChon = $dangSua['id_nv'] ?? ($_POST['id_nv'] ?? ''); ?>
                            <select name="id_nv" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                                <option value="">-- Chọn nhân viên --</option>
                                <?php foreach ($dsNhanVienChon as $nv): ?>
                                <option value="<?= (int)$nv['id'] ?>" <?= (string)$nvChon !== '' && (int)$nvChon === (int)$nv['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($nv['ma_nv'] . ' - ' . $nv['ho_ten'], ENT_QUOTES, 'UTF-8') ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label style="font-size:13px;font-weight:600;color:#334155;">Loại hợp đồng *</label><br>
                            <input type="text" name="loai_hop_dong" placeholder="Thử việc (2 tháng)" value="<?= htmlspecialchars($dangSua['loai_hop_dong'] ?? ($_POST['loai_hop_dong'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                        </div>
                        <div>
                            <label style="font-size:13px;font-weight:600;color:#334155;">Ngày bắt đầu *</label><br>
                            <input type="date" name="ngay_bat_dau" value="<?= htmlspecialchars($dangSua['ngay_bat_dau'] ?? ($_POST['ngay_bat_dau'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                        </div>
                        <div>
                            <label style="font-size:13px;font-weight:600;color:#334155;">Ngày hết hạn (trống nếu vô thời hạn)</label><br>
                            <input type="date" name="ngay_ket_thuc" value="<?= htmlspecialchars($dangSua['ngay_ket_thuc'] ?? ($_POST['ngay_ket_thuc'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                        </div>
                        <div>
                            <label style="font-size:13px;font-weight:600;color:#334155;">Mức lương HĐ (VNĐ/tháng)</label><br>
                            <input type="number" min="0" step="1000" name="muc_luong_hd" placeholder="Ví dụ: 15000000" value="<?= htmlspecialchars($dangSua['muc_luong_hd'] ?? ($_POST['muc_luong_hd'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;">
                        </div>

                        <div style="grid-column: span 3;">
                            <label style="font-size:13px;font-weight:600;color:#334155;">Nội dung / Điều khoản hợp đồng</label><br>
                            <textarea name="noi_dung_hd" rows="8" placeholder="Nhập các điều khoản: công việc &amp; địa điểm làm việc, thời giờ làm việc, chế độ lương thưởng &amp; bảo hiểm, quyền và nghĩa vụ của hai bên..." style="width:100%;padding:10px 12px;border:1px solid #cbd5e1;border-radius:6px;font-family:inherit;font-size:14px;resize:vertical;"><?= htmlspecialchars($dangSua['noi_dung_hd'] ?? ($_POST['noi_dung_hd'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
                            <small style="color:#64748b;font-size:12px;">Bắt buộc phải có nội dung trước khi bấm "Gửi ký" cho nhân viên.</small>
                        </div>

                        <div style="grid-column: span 3; display:flex; gap:10px; justify-content:flex-end;">
                            <a href="hopdong.php" style="background:#94a3b8;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;font-size:14px;">Huỷ</a>
                            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> Lưu hợp đồng</button>
                        </div>
                    </form>
                </div>

                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Mã HĐ</th><th>Nhân viên</th><th>Loại hợp đồng</th>
                            <th>Hiệu lực</th><th>TT hợp đồng</th><th>Ký điện tử</th><th>Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dsHopDong)): ?>
                        <tr><td colspan="7" style="text-align:center;color:#94a3b8;">Chưa có hợp đồng nào</td></tr>
                        <?php endif; ?>
                        <?php foreach ($dsHopDong as $hd):
                            $cfGui = htmlspecialchars(json_encode("Gửi hợp đồng {$hd['ma_hd']} cho nhân viên ký?", JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                            $cfXoa = htmlspecialchars(json_encode("Xoá hợp đồng {$hd['ma_hd']}?", JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($hd['ma_hd'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td>
                                <div><?= htmlspecialchars($hd['ho_ten'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:12px;color:#64748b;"><?= htmlspecialchars($hd['ma_nv'], ENT_QUOTES, 'UTF-8') ?></div>
                            </td>
                            <td><?= htmlspecialchars($hd['loai_hop_dong'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td style="font-size:13px;">
                                <?= date('d/m/Y', strtotime($hd['ngay_bat_dau'])) ?>
                                → <?= $hd['ngay_ket_thuc'] ? date('d/m/Y', strtotime($hd['ngay_ket_thuc'])) : 'Vô thời hạn' ?>
                            </td>
                            <td><?= badgeHopDong($hd['trang_thai']) ?></td>
                            <td>
                                <?= badgeTrangThaiKy($hd['trang_thai_ky']) ?>
                                <?php if ($hd['trang_thai_ky'] === 'Từ chối' && !empty($hd['ly_do_tu_choi'])): ?>
                                    <div style="font-size:12px;color:#ef4444;margin-top:4px;max-width:200px;">
                                        Lý do: <?= htmlspecialchars($hd['ly_do_tu_choi'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                <?php elseif ($hd['trang_thai_ky'] === 'Đã ký' && !empty($hd['ngay_nv_ky'])): ?>
                                    <div style="font-size:11px;color:#64748b;margin-top:3px;">
                                        <?= date('H:i d/m/Y', strtotime($hd['ngay_nv_ky'])) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if (in_array($hd['trang_thai_ky'], ['Nháp', 'Từ chối'], true)): ?>
                                    <a href="hopdong.php?sua=<?= (int)$hd['id'] ?>#formHopDong" style="color:#3b82f6;margin-right:8px;" title="Sửa / Nhập nội dung">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <form action="hopdong.php" method="POST" style="display:inline;" onsubmit="return confirm(<?= $cfGui ?>);">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="gui_ky">
                                        <input type="hidden" name="id" value="<?= (int)$hd['id'] ?>">
                                        <button type="submit" class="btn-primary" style="padding:5px 10px;font-size:12px;margin-right:6px;" title="Gửi ký">
                                            <i class="fa-solid fa-paper-plane"></i> Gửi ký
                                        </button>
                                    </form>
                                    <form action="hopdong.php" method="POST" style="display:inline;" onsubmit="return confirm(<?= $cfXoa ?>);">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="action" value="xoa">
                                        <input type="hidden" name="id" value="<?= (int)$hd['id'] ?>">
                                        <button type="submit" style="border:none;background:none;color:#ef4444;cursor:pointer;" title="Xoá">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php elseif ($hd['trang_thai_ky'] === 'Đã ký' && !empty($hd['file_pdf_da_ky'])): ?>
                                    <a href="hopdong.php?download_pdf=<?= (int)$hd['id'] ?>" class="btn-primary" style="background:#10b981;text-decoration:none;padding:5px 10px;font-size:12px;" title="Tải PDF đã ký">
                                        <i class="fa-solid fa-file-pdf"></i> Tải PDF
                                    </a>
                                <?php else: ?>
                                    <span style="font-size:12px;color:#94a3b8;"><i class="fa-solid fa-clock"></i> Đang chờ NV ký</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
<?php require __DIR__ . '/includes/footer.php'; ?>