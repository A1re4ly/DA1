<?php
require_once __DIR__ . '/includes/auth.php';
yeuCauCoHoSoNhanVien();
require_once __DIR__ . '/includes/pdf_hopdong.php';

$pageTitle = 'Hợp đồng của tôi - NovaHM';
$idNv      = (int)$currentUser['id_nv'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Tải PDF hợp đồng đã ký (chạy trước header.php, bắt buộc đúng chủ sở hữu)
if (isset($_GET['download'])) {
    $idPdf = (int)$_GET['download'];
    $s = $pdo->prepare("
        SELECT ma_hd, file_pdf_da_ky
        FROM hop_dong_lao_dong
        WHERE id = :id AND id_nv = :nv AND trang_thai_ky = 'Đã ký'
    ");
    $s->execute([':id' => $idPdf, ':nv' => $idNv]);
    $rowPdf = $s->fetch();
    if ($rowPdf && !empty($rowPdf['file_pdf_da_ky'])) {
        xuatPdfHopDongAnToan($rowPdf['file_pdf_da_ky'], $rowPdf['ma_hd']);
    }
    http_response_code(404);
    exit('Không tìm thấy tệp PDF hoặc bạn không có quyền truy cập.');
}

$loi = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        $loi = 'Phiên thao tác không hợp lệ (CSRF). Vui lòng tải lại trang.';
    } else {
        $action = $_POST['action'] ?? '';
        $hdId   = (int)($_POST['id_hd'] ?? 0);
        $ip     = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua     = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

        $s = $pdo->prepare("
            SELECT hd.*, nv.ma_nv, nv.ho_ten, nv.ngay_sinh, nv.cccd, nv.dia_chi, nv.sdt,
                   pb.ten_phong_ban, cv.ten_chuc_vu
            FROM hop_dong_lao_dong hd
            JOIN nhan_vien nv ON nv.id = hd.id_nv
            LEFT JOIN phong_ban pb ON pb.id = nv.id_phong_ban
            LEFT JOIN chuc_vu cv ON cv.id = nv.id_chuc_vu
            WHERE hd.id = :id AND hd.id_nv = :nv AND hd.trang_thai_ky = 'Chờ ký'
        ");
        $s->execute([':id' => $hdId, ':nv' => $idNv]);
        $hd = $s->fetch();

        if (!$hd) {
            $loi = 'Hợp đồng không tồn tại, không thuộc về bạn hoặc không ở trạng thái chờ ký.';
        } elseif ($action === 'reject') {
            $lyDoRaw = trim($_POST['ly_do_tu_choi'] ?? '');
            $lyDo    = function_exists('mb_substr') ? mb_substr($lyDoRaw, 0, 1000) : substr($lyDoRaw, 0, 1000);

            if ($lyDo === '') {
                $loi = 'Vui lòng nhập lý do từ chối để bộ phận Nhân sự điều chỉnh.';
            } else {
                $upd = $pdo->prepare("
                    UPDATE hop_dong_lao_dong
                    SET trang_thai_ky = 'Từ chối', ly_do_tu_choi = :ld
                    WHERE id = :id AND id_nv = :nv AND trang_thai_ky = 'Chờ ký'
                ");
                $upd->execute([':ld' => $lyDo, ':id' => $hdId, ':nv' => $idNv]);
                if ($upd->rowCount() === 1) {
                    ghiNhatKy($pdo, 'TU_CHOI_KY', 'hop_dong_lao_dong', $hdId, "Từ chối ký HĐ {$hd['ma_hd']}: $lyDo");
                }
                header("Location: hopdong_canhan.php?id=$hdId&msg=rejected");
                exit;
            }
        } elseif ($action === 'sign') {
            $dongY  = isset($_POST['dong_y']);
            $sigB64 = $_POST['signature_data'] ?? '';

            if (!$dongY) {
                $loi = 'Vui lòng tích chọn đồng ý với các điều khoản hợp đồng trước khi ký.';
            } elseif (!preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $sigB64, $m)) {
                $loi = 'Dữ liệu chữ ký không hợp lệ. Vui lòng vẽ lại chữ ký vào khung.';
            } else {
                $pngBinary = base64_decode($m[1], true);
                $imgInfo   = ($pngBinary !== false && strlen($pngBinary) <= 1048576)
                    ? @getimagesizefromstring($pngBinary)
                    : false;

                if ($imgInfo === false || ($imgInfo['mime'] ?? '') !== 'image/png' || ($imgInfo[0] ?? 0) < 1 || ($imgInfo[1] ?? 0) < 1) {
                    $loi = 'Ảnh chữ ký PNG không hợp lệ hoặc vượt quá 1 MB.';
                } else {
                    damBaoThuMucLuuTru();
                    $sigFilename = sprintf('sig_hd%d_nv%d_%s.png', $hdId, $idNv, bin2hex(random_bytes(5)));
                    $sigFullPath = HD_SIG_DIR . DIRECTORY_SEPARATOR . $sigFilename;
                    $pdfFullPath = null;

                    try {
                        if (file_put_contents($sigFullPath, $pngBinary) === false) {
                            throw new RuntimeException('Không thể lưu ảnh chữ ký.');
                        }

                        $signedAt = (new DateTimeImmutable('now', new DateTimeZone('Asia/Ho_Chi_Minh')))->format('Y-m-d H:i:s');

                        $pdfRes      = taoPdfHopDongDaKy($hd, $sigFullPath, $signedAt, $ip);
                        $pdfFullPath = $pdfRes['full_path'];

                        $pdo->beginTransaction();

                        $pdo->prepare("
                            INSERT INTO hop_dong_chu_ky
                                (id_hd, id_nv, vai_tro, duong_dan_chu_ky, dia_chi_ip, user_agent, thoi_gian_ky)
                            VALUES
                                (:hd, :nv, 'NV', :path, :ip, :ua, :tg)
                        ")->execute([
                            ':hd'   => $hdId,
                            ':nv'   => $idNv,
                            ':path' => $sigFilename,
                            ':ip'   => $ip,
                            ':ua'   => $ua,
                            ':tg'   => $signedAt,
                        ]);

                        $updHd = $pdo->prepare("
                            UPDATE hop_dong_lao_dong
                            SET trang_thai_ky = 'Đã ký',
                                ngay_nv_ky = :tg,
                                file_pdf_da_ky = :pdf,
                                hash_pdf_da_ky = :hash
                            WHERE id = :id AND id_nv = :nv AND trang_thai_ky = 'Chờ ký'
                        ");
                        $updHd->execute([
                            ':tg'   => $signedAt,
                            ':pdf'  => $pdfRes['filename'],
                            ':hash' => $pdfRes['sha256'],
                            ':id'   => $hdId,
                            ':nv'   => $idNv,
                        ]);

                        if ($updHd->rowCount() !== 1) {
                            throw new RuntimeException('Trạng thái hợp đồng đã thay đổi trước đó.');
                        }

                        ghiNhatKy($pdo, 'KY_HD', 'hop_dong_lao_dong', $hdId, "Ký điện tử HĐ {$hd['ma_hd']} | SHA-256: {$pdfRes['sha256']}");

                        $pdo->commit();
                        header("Location: hopdong_canhan.php?id=$hdId&msg=signed");
                        exit;
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        if (is_file($sigFullPath)) {
                            @unlink($sigFullPath);
                        }
                        if ($pdfFullPath && is_file($pdfFullPath)) {
                            @unlink($pdfFullPath);
                        }
                        error_log('[hopdong_canhan] ' . $e->getMessage());
                        $loi = 'Có lỗi khi xử lý chữ ký hoặc xuất PDF. Vui lòng thử lại sau.';
                    }
                }
            }
        }
    }
}

$stmtList = $pdo->prepare("
    SELECT id, ma_hd, loai_hop_dong, ngay_bat_dau, ngay_ket_thuc,
           trang_thai_ky, ngay_gui_ky, ngay_nv_ky, file_pdf_da_ky
    FROM hop_dong_lao_dong
    WHERE id_nv = :nv AND trang_thai_ky IN ('Chờ ký','Đã ký','Từ chối')
    ORDER BY id DESC
");
$stmtList->execute([':nv' => $idNv]);
$dsHopDong = $stmtList->fetchAll();

$chiTietHd = null;
if (isset($_GET['id'])) {
    $sCt = $pdo->prepare("
        SELECT hd.*, nv.ma_nv, nv.ho_ten, nv.cccd, nv.dia_chi, nv.sdt,
               pb.ten_phong_ban, cv.ten_chuc_vu
        FROM hop_dong_lao_dong hd
        JOIN nhan_vien nv ON nv.id = hd.id_nv
        LEFT JOIN phong_ban pb ON pb.id = nv.id_phong_ban
        LEFT JOIN chuc_vu cv ON cv.id = nv.id_chuc_vu
        WHERE hd.id = :id AND hd.id_nv = :nv AND hd.trang_thai_ky IN ('Chờ ký','Đã ký','Từ chối')
    ");
    $sCt->execute([':id' => (int)$_GET['id'], ':nv' => $idNv]);
    $chiTietHd = $sCt->fetch() ?: null;
}

function badgeKyCN($tt) {
    if ($tt === 'Đã ký')  return '<span class="badge badge-success">Đã ký</span>';
    if ($tt === 'Chờ ký') return '<span class="badge badge-warning">Chờ bạn ký</span>';
    return '<span class="badge" style="background-color:#fef2f2;color:#ef4444;">Đã từ chối</span>';
}

$extraStyle = '<style>
    .hd-meta { display:grid; grid-template-columns: repeat(2, 1fr); gap: 10px 24px; margin-bottom: 16px; font-size: 14px; }
    .hd-content-box { background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:18px; max-height:380px; overflow-y:auto; line-height:1.65; font-size:14px; color:#1e293b; margin-bottom:20px; }
    .sig-canvas { border:1px dashed #64748b; border-radius:8px; background:#fff; max-width:100%; height:auto; touch-action:none; cursor:crosshair; }
</style>';

require __DIR__ . '/includes/header.php';
?>
            <section class="data-section" style="margin-bottom:24px;">
                <div class="section-header">
                    <h3>Hợp đồng lao động của tôi</h3>
                </div>

                <?php if (isset($_GET['msg']) && $_GET['msg'] === 'signed'): ?>
                    <p style="background:#d1fae5;color:#059669;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;">Ký hợp đồng thành công! Bạn đã có thể tải bản PDF đã ký.</p>
                <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'rejected'): ?>
                    <p style="background:#fef3c7;color:#92400e;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;">Đã gửi yêu cầu từ chối kèm lý do cho bộ phận Nhân sự.</p>
                <?php endif; ?>

                <?php if ($loi): ?>
                    <p style="background:#fef2f2;color:#ef4444;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:14px;"><?= htmlspecialchars($loi, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>

                <table class="data-table">
                    <thead>
                        <tr><th>Mã HĐ</th><th>Loại hợp đồng</th><th>Ngày gửi ký</th><th>Ngày đã ký</th><th>Trạng thái ký</th><th>Thao tác</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($dsHopDong)): ?>
                        <tr><td colspan="6" style="text-align:center;color:#94a3b8;">Bạn chưa có hợp đồng nào được gửi ký</td></tr>
                        <?php endif; ?>
                        <?php foreach ($dsHopDong as $row): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['ma_hd'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                            <td><?= htmlspecialchars($row['loai_hop_dong'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= !empty($row['ngay_gui_ky']) ? date('H:i d/m/Y', strtotime($row['ngay_gui_ky'])) : '--' ?></td>
                            <td><?= !empty($row['ngay_nv_ky']) ? date('H:i d/m/Y', strtotime($row['ngay_nv_ky'])) : '--' ?></td>
                            <td><?= badgeKyCN($row['trang_thai_ky']) ?></td>
                            <td style="white-space:nowrap;">
                                <a href="hopdong_canhan.php?id=<?= (int)$row['id'] ?>" style="color:#3b82f6;margin-right:10px;text-decoration:none;font-size:13px;">
                                    <i class="fa-solid fa-eye"></i> <?= $row['trang_thai_ky'] === 'Chờ ký' ? 'Xem &amp; Ký' : 'Xem' ?>
                                </a>
                                <?php if ($row['trang_thai_ky'] === 'Đã ký' && !empty($row['file_pdf_da_ky'])): ?>
                                    <a href="hopdong_canhan.php?download=<?= (int)$row['id'] ?>" class="btn-primary" style="background:#10b981;text-decoration:none;padding:5px 10px;font-size:12px;">
                                        <i class="fa-solid fa-file-pdf"></i> Tải PDF
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>

            <?php if ($chiTietHd): ?>
            <section class="data-section">
                <div class="section-header">
                    <h3>Chi tiết hợp đồng <?= htmlspecialchars($chiTietHd['ma_hd'], ENT_QUOTES, 'UTF-8') ?></h3>
                    <?= badgeKyCN($chiTietHd['trang_thai_ky']) ?>
                </div>

                <div class="hd-meta">
                    <div><strong>Người lao động:</strong> <?= htmlspecialchars($chiTietHd['ho_ten'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($chiTietHd['ma_nv'], ENT_QUOTES, 'UTF-8') ?>)</div>
                    <div><strong>Phòng ban / Chức vụ:</strong> <?= htmlspecialchars((($chiTietHd['ten_phong_ban'] ?? '') !== '' ? $chiTietHd['ten_phong_ban'] : '--') . ' · ' . (($chiTietHd['ten_chuc_vu'] ?? '') !== '' ? $chiTietHd['ten_chuc_vu'] : '--'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div><strong>Loại hợp đồng:</strong> <?= htmlspecialchars($chiTietHd['loai_hop_dong'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div><strong>Hiệu lực:</strong> <?= !empty($chiTietHd['ngay_bat_dau']) ? date('d/m/Y', strtotime($chiTietHd['ngay_bat_dau'])) : '--' ?> → <?= !empty($chiTietHd['ngay_ket_thuc']) ? date('d/m/Y', strtotime($chiTietHd['ngay_ket_thuc'])) : 'Vô thời hạn' ?></div>
                    <div><strong>Mức lương HĐ:</strong> <?= ($chiTietHd['muc_luong_hd'] ?? null) !== null && $chiTietHd['muc_luong_hd'] !== '' ? number_format((float)$chiTietHd['muc_luong_hd'], 0, ',', '.') . ' VNĐ/tháng' : 'Theo thoả thuận' ?></div>
                    <div><strong>Số CCCD:</strong> <?= htmlspecialchars(($chiTietHd['cccd'] ?? '') !== '' ? $chiTietHd['cccd'] : '--', ENT_QUOTES, 'UTF-8') ?></div>
                </div>

                <div class="hd-content-box">
                    <?= nl2br(htmlspecialchars((string)($chiTietHd['noi_dung_hd'] ?? ''), ENT_QUOTES, 'UTF-8')) ?>
                </div>

                <?php if ($chiTietHd['trang_thai_ky'] === 'Đã ký'): ?>
                    <div style="background:#d1fae5;color:#065f46;padding:14px 16px;border-radius:8px;font-size:14px;">
                        <div><strong>Đã ký lúc:</strong> <?= !empty($chiTietHd['ngay_nv_ky']) ? date('H:i:s d/m/Y', strtotime($chiTietHd['ngay_nv_ky'])) : '--' ?></div>
                        <div style="margin-top:4px;word-break:break-all;"><strong>Mã toàn vẹn (SHA-256):</strong> <code><?= htmlspecialchars((string)($chiTietHd['hash_pdf_da_ky'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code></div>
                        <?php if (!empty($chiTietHd['file_pdf_da_ky'])): ?>
                        <a href="hopdong_canhan.php?download=<?= (int)$chiTietHd['id'] ?>" class="btn-primary" style="background:#059669;text-decoration:none;display:inline-block;margin-top:10px;font-size:13px;">
                            <i class="fa-solid fa-file-pdf"></i> Tải hợp đồng PDF đã ký
                        </a>
                        <?php endif; ?>
                    </div>
                <?php elseif ($chiTietHd['trang_thai_ky'] === 'Từ chối'): ?>
                    <div style="background:#fef2f2;color:#991b1b;padding:14px 16px;border-radius:8px;font-size:14px;">
                        <strong>Bạn đã từ chối ký hợp đồng này.</strong><br>
                        Lý do: <?= htmlspecialchars((string)($chiTietHd['ly_do_tu_choi'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php elseif ($chiTietHd['trang_thai_ky'] === 'Chờ ký'): ?>
                    <form action="hopdong_canhan.php?id=<?= (int)$chiTietHd['id'] ?>" method="POST" id="signForm" style="margin-bottom:24px;">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="sign">
                        <input type="hidden" name="id_hd" value="<?= (int)$chiTietHd['id'] ?>">
                        <input type="hidden" name="signature_data" id="signatureData">

                        <label style="display:block;font-weight:600;font-size:14px;color:#0f172a;margin-bottom:8px;">
                            Vẽ chữ ký của bạn vào khung bên dưới:
                        </label>
                        <canvas id="sigCanvas" width="520" height="180" class="sig-canvas"></canvas>
                        <div style="margin:8px 0 14px;">
                            <button type="button" id="clearSig" style="padding:6px 12px;border:1px solid #cbd5e1;border-radius:6px;background:#fff;cursor:pointer;font-size:13px;">
                                <i class="fa-solid fa-eraser"></i> Xoá chữ ký
                            </button>
                        </div>

                        <label style="display:flex;align-items:center;gap:8px;font-size:14px;margin-bottom:14px;cursor:pointer;">
                            <input type="checkbox" name="dong_y" value="1" required>
                            <span>Tôi đã đọc kỹ và đồng ý với toàn bộ điều khoản trong hợp đồng lao động này.</span>
                        </label>

                        <button type="submit" class="btn-primary" style="background:#10b981;">
                            <i class="fa-solid fa-signature"></i> Ký hợp đồng
                        </button>
                    </form>

                    <div style="border-top:1px solid #e2e8f0;padding-top:18px;">
                        <form action="hopdong_canhan.php?id=<?= (int)$chiTietHd['id'] ?>" method="POST" onsubmit="return confirm('Xác nhận từ chối ký hợp đồng này?');">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="action" value="reject">
                            <input type="hidden" name="id_hd" value="<?= (int)$chiTietHd['id'] ?>">

                            <label style="display:block;font-weight:600;font-size:14px;color:#334155;margin-bottom:6px;">
                                Nếu có sai sót thông tin, bạn có thể từ chối ký (kèm lý do):
                            </label>
                            <textarea name="ly_do_tu_choi" rows="2" maxlength="1000" required placeholder="Ví dụ: Sai mức lương thỏa thuận, sai ngày bắt đầu..." style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:6px;margin-bottom:10px;font-family:inherit;font-size:14px;"></textarea>
                            <button type="submit" style="background:#ef4444;color:#fff;border:none;padding:8px 16px;border-radius:6px;cursor:pointer;font-size:13px;">
                                <i class="fa-solid fa-xmark"></i> Từ chối ký
                            </button>
                        </form>
                    </div>

                    <script>
                    (function () {
                        const canvas   = document.getElementById('sigCanvas');
                        const form     = document.getElementById('signForm');
                        const clearBtn = document.getElementById('clearSig');
                        const sigInput = document.getElementById('signatureData');
                        if (!canvas || !form) return;

                        const ctx = canvas.getContext('2d');
                        ctx.lineWidth   = 2.2;
                        ctx.lineCap     = 'round';
                        ctx.lineJoin    = 'round';
                        ctx.strokeStyle = '#0f172a';

                        let drawing   = false;
                        let hasStroke = false;

                        function getPos(e) {
                            const rect   = canvas.getBoundingClientRect();
                            const scaleX = canvas.width / rect.width;
                            const scaleY = canvas.height / rect.height;
                            return {
                                x: (e.clientX - rect.left) * scaleX,
                                y: (e.clientY - rect.top) * scaleY
                            };
                        }

                        function startDraw(e) {
                            e.preventDefault();
                            drawing = true;
                            const pos = getPos(e);
                            ctx.beginPath();
                            ctx.moveTo(pos.x, pos.y);
                            if (canvas.setPointerCapture && e.pointerId !== undefined) {
                                canvas.setPointerCapture(e.pointerId);
                            }
                        }

                        function moveDraw(e) {
                            if (!drawing) return;
                            e.preventDefault();
                            const pos = getPos(e);
                            ctx.lineTo(pos.x, pos.y);
                            ctx.stroke();
                            hasStroke = true;
                        }

                        function endDraw(e) {
                            if (!drawing) return;
                            drawing = false;
                            if (canvas.releasePointerCapture && e.pointerId !== undefined) {
                                try { canvas.releasePointerCapture(e.pointerId); } catch (_) {}
                            }
                        }

                        canvas.addEventListener('pointerdown', startDraw);
                        canvas.addEventListener('pointermove', moveDraw);
                        canvas.addEventListener('pointerup', endDraw);
                        canvas.addEventListener('pointercancel', endDraw);

                        clearBtn.addEventListener('click', function () {
                            ctx.clearRect(0, 0, canvas.width, canvas.height);
                            hasStroke = false;
                            sigInput.value = '';
                        });

                        form.addEventListener('submit', function (e) {
                            if (!hasStroke) {
                                e.preventDefault();
                                alert('Vui lòng vẽ chữ ký vào khung trước khi bấm "Ký hợp đồng".');
                                return;
                            }
                            sigInput.value = canvas.toDataURL('image/png');
                        });
                    })();
                    </script>
                <?php endif; ?>
            </section>
            <?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>