<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

const HD_STORAGE_ROOT = __DIR__ . '/../storage';
const HD_PDF_DIR      = HD_STORAGE_ROOT . '/hopdong';
const HD_SIG_DIR      = HD_STORAGE_ROOT . '/chuky';

function damBaoThuMucLuuTru(): void
{
    foreach ([HD_STORAGE_ROOT, HD_PDF_DIR, HD_SIG_DIR] as $dir) {
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Không thể tạo thư mục lưu trữ: ' . $dir);
        }
    }

    $htaccess = HD_STORAGE_ROOT . '/.htaccess';
    if (!is_file($htaccess)) {
        file_put_contents(
            $htaccess,
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
        );
    }
}

/**
 * Sinh file PDF hợp đồng lao động đã ký và trả về filename, full_path, sha256.
 * $hd cần gồm các cột từ hop_dong_lao_dong JOIN nhan_vien LEFT JOIN phong_ban, chuc_vu.
 */
function taoPdfHopDongDaKy(array $hd, string $sigPngPath, string $signedAt, string $ipAddress = ''): array
{
    damBaoThuMucLuuTru();

    if (!is_file($sigPngPath)) {
        throw new RuntimeException('Không tìm thấy tệp ảnh chữ ký.');
    }

    $sigBase64  = base64_encode((string)file_get_contents($sigPngPath));
    $sigDataUri = 'data:image/png;base64,' . $sigBase64;

    $e = static fn($v): string => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    $orDash = static fn($v) => ($v !== null && $v !== '') ? $v : '--';

    $hdId      = (int)($hd['id'] ?? 0);
    $maHd      = $e($hd['ma_hd'] ?? ('HD-' . $hdId));
    $loaiHd    = $e($hd['loai_hop_dong'] ?? '');
    $maNv      = $e($hd['ma_nv'] ?? '');
    $hoTen     = $e($hd['ho_ten'] ?? '');
    $ngaySinh  = !empty($hd['ngay_sinh']) ? date('d/m/Y', strtotime((string)$hd['ngay_sinh'])) : '--';
    $cccd      = $e($orDash($hd['cccd'] ?? null));
    $diaChi    = $e($orDash($hd['dia_chi'] ?? null));
    $sdt       = $e($orDash($hd['sdt'] ?? null));
    $phongBan  = $e($orDash($hd['ten_phong_ban'] ?? null));
    $chucVu    = $e($orDash($hd['ten_chuc_vu'] ?? null));
    $ngayBD    = !empty($hd['ngay_bat_dau']) ? date('d/m/Y', strtotime((string)$hd['ngay_bat_dau'])) : '--';
    $ngayKT    = !empty($hd['ngay_ket_thuc']) ? date('d/m/Y', strtotime((string)$hd['ngay_ket_thuc'])) : 'Không xác định thời hạn';
    $mucLuong  = (isset($hd['muc_luong_hd']) && $hd['muc_luong_hd'] !== null && $hd['muc_luong_hd'] !== '')
        ? number_format((float)$hd['muc_luong_hd'], 0, ',', '.') . ' VNĐ/tháng'
        : 'Theo thoả thuận trong nội dung hợp đồng';
    $noiDung   = nl2br($e($hd['noi_dung_hd'] ?? ''));
    $thoiGian  = date('H:i:s d/m/Y', strtotime($signedAt));
    $ipText    = $e($ipAddress);

    $html = <<<HTML
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <style>
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 11.5px;
            line-height: 1.55;
            color: #0f172a;
            margin: 20px 26px;
        }
        .quoc-hieu { text-align: center; margin-bottom: 16px; }
        .quoc-hieu .tieu-de { font-size: 16px; font-weight: bold; margin: 12px 0 4px; text-transform: uppercase; }
        .section-title { font-weight: bold; font-size: 12px; margin: 12px 0 6px; text-transform: uppercase; color: #1e293b; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .info-table td { padding: 3px 6px 3px 0; vertical-align: top; width: 50%; }
        .noi-dung { text-align: justify; margin: 10px 0 20px; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        .sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 6px 10px; }
        .sig-img { max-width: 190px; max-height: 80px; margin: 8px auto; display: block; }
        .footer-note { font-size: 9.5px; color: #64748b; margin-top: 24px; border-top: 1px solid #cbd5e1; padding-top: 8px; }
    </style>
</head>
<body>
    <div class="quoc-hieu">
        <div><strong>CỘNG HÒA XÃ HỘI CHỦ NGHĨA VIỆT NAM</strong></div>
        <div>Độc lập - Tự do - Hạnh phúc</div>
        <div class="tieu-de">HỢP ĐỒNG LAO ĐỘNG ĐIỆN TỬ</div>
        <div>Số hợp đồng: <strong>{$maHd}</strong></div>
    </div>

    <div class="section-title">I. Thông tin người lao động (Bên B)</div>
    <table class="info-table">
        <tr>
            <td><strong>Họ và tên:</strong> {$hoTen}</td>
            <td><strong>Mã nhân viên:</strong> {$maNv}</td>
        </tr>
        <tr>
            <td><strong>Ngày sinh:</strong> {$ngaySinh}</td>
            <td><strong>Số CCCD:</strong> {$cccd}</td>
        </tr>
        <tr>
            <td><strong>Phòng ban:</strong> {$phongBan}</td>
            <td><strong>Chức vụ:</strong> {$chucVu}</td>
        </tr>
        <tr>
            <td><strong>Số điện thoại:</strong> {$sdt}</td>
            <td><strong>Địa chỉ:</strong> {$diaChi}</td>
        </tr>
    </table>

    <div class="section-title">II. Thông tin chung hợp đồng</div>
    <table class="info-table">
        <tr>
            <td><strong>Loại hợp đồng:</strong> {$loaiHd}</td>
            <td><strong>Mức lương HĐ:</strong> {$mucLuong}</td>
        </tr>
        <tr>
            <td><strong>Ngày bắt đầu:</strong> {$ngayBD}</td>
            <td><strong>Ngày kết thúc:</strong> {$ngayKT}</td>
        </tr>
    </table>

    <div class="section-title">III. Nội dung &amp; điều khoản</div>
    <div class="noi-dung">{$noiDung}</div>

    <table class="sign-table">
        <tr>
            <td>
                <strong>ĐẠI DIỆN NGƯỜI SỬ DỤNG LAO ĐỘNG</strong><br>
                <span style="font-size:10px;color:#64748b;">(Bên A - NovaHM)</span>
            </td>
            <td>
                <strong>NGƯỜI LAO ĐỘNG</strong><br>
                <span style="font-size:10px;color:#64748b;">(Bên B - Đã ký điện tử)</span><br>
                <img class="sig-img" src="{$sigDataUri}" alt="Chữ ký nhân viên">
                <div><strong>{$hoTen}</strong></div>
                <div style="font-size:9.5px;color:#475569;">Thời gian ký: {$thoiGian}</div>
            </td>
        </tr>
    </table>

    <div class="footer-note">
        Tài liệu được phát hành và ký điện tử nội bộ trên hệ thống quản lý nhân sự NovaHM. Địa chỉ IP xác nhận ký: {$ipText}.
    </div>
</body>
</html>
HTML;

    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isRemoteEnabled', false);
    $options->set('isPhpEnabled', false);
    $options->set('isHtml5ParserEnabled', true);

    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $safeMaHd = preg_replace('/[^A-Za-z0-9_-]/', '_', (string)($hd['ma_hd'] ?? ('HD_' . $hdId)));
    $filename = sprintf('%s_%s_%s.pdf', $safeMaHd, date('Ymd_His'), bin2hex(random_bytes(4)));
    $fullPath = HD_PDF_DIR . DIRECTORY_SEPARATOR . $filename;

    if (file_put_contents($fullPath, $dompdf->output()) === false) {
        throw new RuntimeException('Không thể ghi tệp PDF xuống ổ đĩa.');
    }

    $sha256 = hash_file('sha256', $fullPath);
    if ($sha256 === false) {
        throw new RuntimeException('Không thể tính mã toàn vẹn SHA-256.');
    }

    return [
        'filename'  => $filename,
        'full_path' => $fullPath,
        'sha256'    => $sha256,
    ];
}

/**
 * Tải PDF an toàn qua PHP (chống Path Traversal).
 */
function xuatPdfHopDongAnToan(string $filename, string $maHd = ''): void
{
    $safeName = basename($filename);
    $baseDir  = realpath(HD_PDF_DIR);
    $target   = realpath(HD_PDF_DIR . DIRECTORY_SEPARATOR . $safeName);

    if (
        $baseDir === false ||
        $target === false ||
        strpos($target, rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0 ||
        !is_file($target)
    ) {
        http_response_code(404);
        exit('Tệp PDF hợp đồng không tồn tại.');
    }

    $downloadName = $maHd !== ''
        ? preg_replace('/[^A-Za-z0-9_-]/', '_', $maHd) . '_da_ky.pdf'
        : $safeName;

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Content-Length: ' . filesize($target));
    header('X-Content-Type-Options: nosniff');
    readfile($target);
    exit;
}