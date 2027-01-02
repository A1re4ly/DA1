<?php
/**
 * BACKEND AI AGENT - NovaHM (Function Calling + Xác nhận hành động + Tối ưu tốc độ)
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ai_config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Phương thức không hợp lệ']);
    exit;
}

// Hỗ trợ cả JSON (chuẩn mới) và form-urlencoded (tương thích ngược)
$rawBody = file_get_contents('php://input');
$input   = json_decode($rawBody, true);
if (!is_array($input)) {
    $input = $_POST;
}

$action     = $input['action'] ?? 'chat';
$vaiTro     = $currentUser['vai_tro'] ?? 'NHANVIEN';
$idNv       = $currentUser['id_nv'] ?? null;
$phongBanQL = $currentUser['phong_ban_quan_ly'] ?? [];

function dinhDangTien($so): string {
    return number_format((float)$so, 0, ',', '.') . ' VNĐ';
}

function kiemTraNgayHopLe(string $ngay): bool {
    $d = DateTime::createFromFormat('Y-m-d', $ngay);
    return $d && $d->format('Y-m-d') === $ngay;
}

try {
    // =========================================================================
    // NHÁNH A: THỰC THI HÀNH ĐỘNG SAU KHI NGƯỜI DÙNG BẤM "XÁC NHẬN" TRÊN THẺ
    // =========================================================================
    if ($action === 'confirm_create_leave') {
        if (!$idNv) {
            echo json_encode(['error' => 'Tài khoản này chưa liên kết hồ sơ nhân viên để tạo đơn nghỉ phép.']);
            exit;
        }

        $tuNgay  = trim($input['tu_ngay'] ?? '');
        $denNgay = trim($input['den_ngay'] ?? '');
        $idLoai  = (int)($input['id_loai_phep'] ?? 0);
        $lyDo    = trim($input['ly_do'] ?? '');

        if (!kiemTraNgayHopLe($tuNgay) || !kiemTraNgayHopLe($denNgay) || strtotime($denNgay) < strtotime($tuNgay)) {
            echo json_encode(['error' => 'Khoảng thời gian nghỉ không hợp lệ.']);
            exit;
        }

        $stmtLoai = $pdo->prepare("SELECT id, ten_loai_phep FROM loai_phep WHERE id = ?");
        $stmtLoai->execute([$idLoai]);
        $loai = $stmtLoai->fetch(PDO::FETCH_ASSOC);
        if (!$loai) {
            $loai = $pdo->query("SELECT id, ten_loai_phep FROM loai_phep ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        }

        $soNgay = (int)round((strtotime($denNgay) - strtotime($tuNgay)) / 86400) + 1;

        $stmt = $pdo->prepare("
            INSERT INTO don_nghi_phep (id_nv, id_loai_phep, tu_ngay, den_ngay, so_ngay, ly_do, trang_thai)
            VALUES (:nv, :loai, :tu, :den, :so_ngay, :ly_do, 'Chờ duyệt')
        ");
        $stmt->execute([
            ':nv'      => $idNv,
            ':loai'    => $loai['id'],
            ':tu'      => $tuNgay,
            ':den'     => $denNgay,
            ':so_ngay' => $soNgay,
            ':ly_do'   => $lyDo !== '' ? $lyDo : 'Xin nghỉ phép',
        ]);
        $newId = (int)$pdo->lastInsertId();

        ghiNhatKy($pdo, 'THEM', 'don_nghi_phep', $newId, "Tạo đơn nghỉ phép #{$newId} qua Trợ lý AI ({$tuNgay} -> {$denNgay})");

        echo json_encode([
            'reply' => "✅ Đã gửi đơn #{$newId} ({$loai['ten_loai_phep']}) từ {$tuNgay} đến {$denNgay} ({$soNgay} ngày). Trạng thái: Chờ duyệt."
        ]);
        exit;
    }

    if ($action === 'confirm_approve_leave') {
        if (!in_array($vaiTro, ['ADMIN', 'TRUONGPHONG'], true)) {
            echo json_encode(['error' => 'Bạn không có quyền duyệt hoặc từ chối đơn nghỉ phép.']);
            exit;
        }

        $idDon  = (int)($input['id_don'] ?? 0);
        $ketQua = $input['ket_qua'] ?? '';
        if ($idDon <= 0 || !in_array($ketQua, ['Đã duyệt', 'Từ chối'], true)) {
            echo json_encode(['error' => 'Thông tin xét duyệt không hợp lệ.']);
            exit;
        }

        // Kiểm tra lại đơn & phạm vi phòng ban ở phía server (chống giả mạo request)
        $stmt = $pdo->prepare("
            SELECT dnp.id, dnp.trang_thai, dnp.so_ngay, nv.ho_ten, nv.id_phong_ban
            FROM don_nghi_phep dnp
            JOIN nhan_vien nv ON nv.id = dnp.id_nv
            WHERE dnp.id = ?
        ");
        $stmt->execute([$idDon]);
        $don = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$don) {
            echo json_encode(['error' => "Không tìm thấy đơn nghỉ phép #{$idDon}."]);
            exit;
        }
        if ($don['trang_thai'] !== 'Chờ duyệt') {
            echo json_encode(['error' => "Đơn #{$idDon} đã ở trạng thái '{$don['trang_thai']}', không thể thao tác lại."]);
            exit;
        }
        if ($vaiTro === 'TRUONGPHONG' && !in_array((int)$don['id_phong_ban'], array_map('intval', $phongBanQL), true)) {
            echo json_encode(['error' => 'Bạn chỉ được duyệt đơn của nhân viên thuộc phòng ban mình quản lý.']);
            exit;
        }

        // Trigger AFTER UPDATE trong MySQL sẽ tự cộng dồn da_su_dung trong quy_phep_nam khi trang_thai = 'Đã duyệt'
        $upd = $pdo->prepare("
            UPDATE don_nghi_phep
            SET trang_thai = :tt, id_nguoi_duyet = :duyet, ngay_duyet = NOW()
            WHERE id = :id AND trang_thai = 'Chờ duyệt'
        ");
        $upd->execute([
            ':tt'    => $ketQua,
            ':duyet' => $idNv,
            ':id'    => $idDon,
        ]);

        ghiNhatKy($pdo, 'DUYET', 'don_nghi_phep', $idDon, "Trợ lý AI: {$ketQua} đơn #{$idDon} của {$don['ho_ten']}");

        $icon = $ketQua === 'Đã duyệt' ? '✅' : '❌';
        echo json_encode([
            'reply' => "{$icon} Đã chuyển trạng thái đơn #{$idDon} của {$don['ho_ten']} sang: {$ketQua}."
        ]);
        exit;
    }

    // =========================================================================
    // NHÁNH B: NHẬN CÂU CHAT & GỌI GEMINI AGENT (FUNCTION CALLING SIÊU NHẸ)
    // =========================================================================
    $cauHoi = trim($input['cau_hoi'] ?? '');
    if ($cauHoi === '') {
        echo json_encode(['error' => 'Vui lòng nhập câu hỏi']);
        exit;
    }

    $today = date('Y-m-d');
    $year  = (int)date('Y');
    $month = (int)date('n');

    // Lấy nhanh danh mục loại phép (~3-5 dòng) để AI map tên chuẩn
    $dsLoaiPhep   = $pdo->query("SELECT id, ten_loai_phep FROM loai_phep ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $loaiPhepText = implode(', ', array_map(fn($r) => "{$r['id']}:{$r['ten_loai_phep']}", $dsLoaiPhep));

    // Khai báo Tools động theo đúng vai trò (RBAC)
    $tools = [
        [
            'name' => 'tra_cuu_quy_phep',
            'description' => 'Tra cứu số ngày phép năm (tổng, đã dùng, còn lại) và các đơn nghỉ phép gần đây của bản thân hoặc của nhân viên trong phạm vi quản lý.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'nam'     => ['type' => 'INTEGER', 'description' => "Năm cần tra cứu, mặc định {$year}"],
                    'tu_khoa' => ['type' => 'STRING',  'description' => 'Tên hoặc mã NV nếu quản lý muốn tra cứu người khác; bỏ trống nếu hỏi cho bản thân'],
                ],
            ],
        ],
        [
            'name' => 'tra_cuu_luong',
            'description' => 'Tra cứu bảng lương, lương cơ bản, phụ cấp, khấu trừ, thực lĩnh theo tháng/năm.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'thang'   => ['type' => 'INTEGER', 'description' => 'Tháng (1-12), bỏ trống để lấy các tháng gần nhất'],
                    'nam'     => ['type' => 'INTEGER', 'description' => "Năm, mặc định {$year}"],
                    'tu_khoa' => ['type' => 'STRING',  'description' => 'Chỉ dành cho Kế toán: tên/mã NV cần xem hoặc "tat_ca" để xem tổng quan tháng'],
                ],
            ],
        ],
        [
            'name' => 'tra_cuu_cham_cong',
            'description' => 'Tra cứu chấm công, ngày công, giờ vào/ra, đi muộn theo tháng/năm hoặc hôm nay.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'thang'   => ['type' => 'INTEGER', 'description' => "Tháng (1-12), mặc định {$month}"],
                    'nam'     => ['type' => 'INTEGER', 'description' => "Năm, mặc định {$year}"],
                    'hom_nay' => ['type' => 'BOOLEAN', 'description' => 'True nếu hỏi tình hình chấm công hôm nay'],
                ],
            ],
        ],
        [
            'name' => 'tra_cuu_kpi',
            'description' => 'Tra cứu điểm đánh giá hiệu suất (KPI) và nhận xét.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'tu_khoa' => ['type' => 'STRING', 'description' => 'Tên/mã NV nếu quản lý muốn xem KPI người khác; bỏ trống để xem của bản thân'],
                ],
            ],
        ],
        [
            'name' => 'tao_don_nghi_phep',
            'description' => 'Tạo bản nháp đơn xin nghỉ phép để người dùng bấm xác nhận khi họ muốn xin nghỉ phép, nghỉ ốm, nghỉ việc riêng.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'tu_ngay'   => ['type' => 'STRING', 'description' => 'Ngày bắt đầu nghỉ định dạng YYYY-MM-DD'],
                    'den_ngay'  => ['type' => 'STRING', 'description' => 'Ngày kết thúc nghỉ định dạng YYYY-MM-DD (nếu nghỉ 1 ngày thì bằng tu_ngay)'],
                    'loai_phep' => ['type' => 'STRING', 'description' => "Tên loại phép gần nhất trong danh sách: {$loaiPhepText}"],
                    'ly_do'     => ['type' => 'STRING', 'description' => 'Lý do xin nghỉ'],
                ],
                'required' => ['tu_ngay', 'den_ngay', 'ly_do'],
            ],
        ],
    ];

    // Chỉ cấp công cụ tra cứu nhân sự cho vai trò quản lý
    if (in_array($vaiTro, ['ADMIN', 'HR', 'TRUONGPHONG'], true)) {
        $tools[] = [
            'name' => 'tra_cuu_nhan_vien',
            'description' => 'Tra cứu hồ sơ, phòng ban, chức vụ, SĐT, trạng thái của nhân viên theo tên hoặc mã NV.',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'tu_khoa' => ['type' => 'STRING', 'description' => 'Tên hoặc mã NV cần tìm; để trống để liệt kê danh sách tóm tắt'],
                ],
            ],
        ];
    }

    // Chỉ cấp công cụ duyệt đơn cho Trưởng phòng & Admin
    if (in_array($vaiTro, ['ADMIN', 'TRUONGPHONG'], true)) {
        $tools[] = [
            'name' => 'duyet_don_nghi_phep',
            'description' => 'Chuẩn bị thao tác duyệt hoặc từ chối một đơn nghỉ phép đang chờ duyệt (hoặc liệt kê đơn chờ duyệt nếu người dùng chưa chỉ định cụ thể).',
            'parameters' => [
                'type' => 'OBJECT',
                'properties' => [
                    'id_don'        => ['type' => 'INTEGER', 'description' => 'Mã ID đơn nghỉ phép (nếu người dùng nêu rõ)'],
                    'ten_nhan_vien' => ['type' => 'STRING',  'description' => 'Tên hoặc mã nhân viên có đơn cần duyệt'],
                    'ket_qua'       => ['type' => 'STRING',  'description' => 'Giá trị "Đã duyệt", "Từ chối", hoặc "xem_danh_sach" nếu chỉ muốn xem đơn chờ duyệt'],
                ],
                'required' => ['ket_qua'],
            ],
        ];
    }

    $systemPrompt = <<<PROMPT
Bạn là Trợ lý AI Agent của hệ thống quản lý nhân sự NovaHM.
Hôm nay là: {$today} (dùng để quy đổi "hôm nay", "ngày mai", "thứ 2 tới" sang YYYY-MM-DD).
Người đang đăng nhập: {$currentUser['ten']} (Vai trò: {$vaiTro}).

Quy tắc:
- Khi người dùng hỏi số liệu (phép, lương, chấm công, KPI, nhân viên) hoặc yêu cầu hành động (xin nghỉ phép, duyệt đơn), BẮT BUỘC gọi công cụ (function) phù hợp, KHÔNG tự bịa dữ liệu.
- Nếu câu hỏi chỉ là chào hỏi hoặc hỏi cách sử dụng hệ thống, trả lời trực tiếp ngắn gọn bằng tiếng Việt.
- Nếu người dùng muốn xin nghỉ nhưng chưa nói rõ ngày nghỉ, hãy hỏi lại ngắn gọn trước khi gọi tool.
PROMPT;

    $model = defined('GEMINI_MODEL') && GEMINI_MODEL !== '' ? GEMINI_MODEL : 'gemini-2.5-flash';

    $genConfig = [
        'maxOutputTokens' => 500,
        'temperature'     => 0.1,
    ];
    // Chỉ tắt thinking trên dòng gemini-2.5-flash để phản hồi nhanh (tránh lỗi 400 nếu dùng 2.5-pro)
    if (strpos($model, '2.5-flash') !== false) {
        $genConfig['thinkingConfig'] = ['thinkingBudget' => 0];
    }

    $payload = [
        'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
        'contents' => [[
            'role'  => 'user',
            'parts' => [['text' => $cauHoi]],
        ]],
        'tools'            => [['functionDeclarations' => $tools]],
        'generationConfig' => $genConfig,
    ];

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . GEMINI_API_KEY,
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_IPRESOLVE      => CURL_IPRESOLVE_V4,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => 0,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        echo json_encode(['error' => 'Lỗi kết nối Gemini API: ' . $curlErr]);
        exit;
    }

    $data = json_decode($response, true);
    if ($httpCode !== 200) {
        $msg = $data['error']['message'] ?? 'Không rõ nguyên nhân';
        echo json_encode(['error' => "Gemini API báo lỗi ({$httpCode}): {$msg}"]);
        exit;
    }

    $parts     = $data['candidates'][0]['content']['parts'] ?? [];
    $funcCall  = null;
    $textReply = '';
    foreach ($parts as $p) {
        if (isset($p['functionCall'])) {
            $funcCall = $p['functionCall'];
            break;
        }
        if (isset($p['text'])) {
            $textReply .= $p['text'];
        }
    }

    ghiNhatKy($pdo, 'AI_QUERY', 'chatbot', null, mb_substr($cauHoi, 0, 200));

    // Nếu AI chỉ trả lời văn bản thường
    if (!$funcCall) {
        echo json_encode(['reply' => $textReply !== '' ? $textReply : 'Mình chưa rõ ý bạn, bạn nói cụ thể hơn nhé.']);
        exit;
    }

    // =========================================================================
    // NHÁNH C: THỰC THI TOOL MÀ AI ĐÃ CHỌN (CHỈ CHẠY ĐÚNG 1 CÂU SQL)
    // =========================================================================
    $fnName = $funcCall['name'];
    $args   = $funcCall['args'] ?? [];

    // 1. TOOL: TRA CỨU QUỸ PHÉP
    if ($fnName === 'tra_cuu_quy_phep') {
        $nam    = (int)($args['nam'] ?? $year);
        $tuKhoa = trim($args['tu_khoa'] ?? '');

        if ($tuKhoa !== '' && in_array($vaiTro, ['HR', 'ADMIN', 'TRUONGPHONG'], true)) {
            $sql = "SELECT nv.ma_nv, nv.ho_ten, qp.tong_phep, qp.da_su_dung, qp.con_lai
                    FROM quy_phep_nam qp JOIN nhan_vien nv ON nv.id = qp.id_nv
                    WHERE qp.nam = ? AND (nv.ho_ten LIKE ? OR nv.ma_nv LIKE ?)";
            $params = [$nam, "%{$tuKhoa}%", "%{$tuKhoa}%"];

            if ($vaiTro === 'TRUONGPHONG') {
                if (empty($phongBanQL)) {
                    echo json_encode(['reply' => 'Bạn chưa được gán quản lý phòng ban nào.']);
                    exit;
                }
                $ph = implode(',', array_fill(0, count($phongBanQL), '?'));
                $sql .= " AND nv.id_phong_ban IN ({$ph})";
                $params = array_merge($params, $phongBanQL);
            }
            $sql .= " LIMIT 10";
            $s = $pdo->prepare($sql);
            $s->execute($params);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) {
                echo json_encode(['reply' => "Không tìm thấy quỹ phép năm {$nam} khớp với '{$tuKhoa}' trong phạm vi quyền của bạn."]);
                exit;
            }
            $lines = ["Quỹ phép năm {$nam}:"];
            foreach ($rows as $r) {
                $lines[] = "• {$r['ma_nv']} - {$r['ho_ten']}: Tổng {$r['tong_phep']}, đã dùng {$r['da_su_dung']}, còn lại {$r['con_lai']} ngày.";
            }
            echo json_encode(['reply' => implode("\n", $lines)]);
            exit;
        }

        // Mặc định: Quỹ phép cá nhân
        $s = $pdo->prepare("SELECT tong_phep, da_su_dung, con_lai FROM quy_phep_nam WHERE id_nv = ? AND nam = ?");
        $s->execute([$idNv, $nam]);
        $row = $s->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            echo json_encode(['reply' => "Chưa có dữ liệu quỹ phép năm {$nam} của bạn."]);
            exit;
        }
        echo json_encode([
            'reply' => "Quỹ phép năm {$nam} của bạn:\n• Tổng phép: {$row['tong_phep']} ngày\n• Đã sử dụng: {$row['da_su_dung']} ngày\n• Còn lại: {$row['con_lai']} ngày"
        ]);
        exit;
    }

    // 2. TOOL: TRA CỨU LƯƠNG
    if ($fnName === 'tra_cuu_luong') {
        $thang  = !empty($args['thang']) ? (int)$args['thang'] : null;
        $nam    = !empty($args['nam']) ? (int)$args['nam'] : $year;
        $tuKhoa = trim($args['tu_khoa'] ?? '');

        // Kế toán xem lương toàn công ty hoặc tìm nhân viên
        if ($vaiTro === 'KETOAN' && $tuKhoa !== '') {
            $t = $thang ?? $month;
            $sql = "SELECT nv.ma_nv, nv.ho_ten, bl.ngay_cong_thuc_te, bl.thuc_linh, bl.trang_thai
                    FROM bang_luong_thang bl JOIN nhan_vien nv ON nv.id = bl.id_nv
                    WHERE bl.thang = ? AND bl.nam = ?";
            $params = [$t, $nam];
            if (mb_strtolower($tuKhoa, 'UTF-8') !== 'tat_ca') {
                $sql .= " AND (nv.ho_ten LIKE ? OR nv.ma_nv LIKE ?)";
                $params[] = "%{$tuKhoa}%";
                $params[] = "%{$tuKhoa}%";
            }
            $sql .= " ORDER BY nv.ma_nv LIMIT 15";
            $s = $pdo->prepare($sql);
            $s->execute($params);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) {
                echo json_encode(['reply' => "Chưa có dữ liệu bảng lương tháng {$t}/{$nam} phù hợp."]);
                exit;
            }
            $lines = ["Bảng lương tháng {$t}/{$nam}:"];
            foreach ($rows as $r) {
                $lines[] = "• {$r['ma_nv']} - {$r['ho_ten']}: Thực lĩnh " . dinhDangTien($r['thuc_linh']) . " ({$r['ngay_cong_thuc_te']} công | {$r['trang_thai']})";
            }
            echo json_encode(['reply' => implode("\n", $lines)]);
            exit;
        }

        // Mặc định: Lương cá nhân
        $sql = "SELECT thang, nam, luong_co_ban, ngay_cong_thuc_te, tong_phu_cap, tong_khau_tru, thuc_linh, trang_thai
                FROM bang_luong_thang WHERE id_nv = ?";
        $params = [$idNv];
        if ($thang) {
            $sql .= " AND thang = ? AND nam = ?";
            $params[] = $thang;
            $params[] = $nam;
        }
        $sql .= " ORDER BY nam DESC, thang DESC LIMIT 3";
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            echo json_encode(['reply' => 'Chưa có dữ liệu phiếu lương cho kỳ bạn yêu cầu.']);
            exit;
        }
        $lines = [];
        foreach ($rows as $r) {
            $lines[] = "Phiếu lương tháng {$r['thang']}/{$r['nam']} ({$r['trang_thai']}):\n"
                     . "• Lương cơ bản: " . dinhDangTien($r['luong_co_ban']) . "\n"
                     . "• Ngày công thực tế: {$r['ngay_cong_thuc_te']}\n"
                     . "• Phụ cấp: " . dinhDangTien($r['tong_phu_cap']) . " | Khấu trừ: " . dinhDangTien($r['tong_khau_tru']) . "\n"
                     . "• Thực lĩnh: " . dinhDangTien($r['thuc_linh']);
        }
        echo json_encode(['reply' => implode("\n\n", $lines)]);
        exit;
    }

    // 3. TOOL: TRA CỨU CHẤM CÔNG
    if ($fnName === 'tra_cuu_cham_cong') {
        $homNay = !empty($args['hom_nay']);
        $thang  = !empty($args['thang']) ? (int)$args['thang'] : $month;
        $nam    = !empty($args['nam']) ? (int)$args['nam'] : $year;

        if ($homNay && in_array($vaiTro, ['HR', 'KETOAN', 'ADMIN'], true)) {
            $rows = $pdo->query("
                SELECT nv.ma_nv, nv.ho_ten, bc.gio_vao, bc.gio_ra, bc.trang_thai
                FROM bang_cham_cong_ngay bc JOIN nhan_vien nv ON nv.id = bc.id_nv
                WHERE bc.ngay = CURDATE() ORDER BY nv.ma_nv LIMIT 20
            ")->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) {
                echo json_encode(['reply' => "Hôm nay ({$today}) chưa có dữ liệu chấm công nào."]);
                exit;
            }
            $lines = ["Chấm công công ty hôm nay ({$today}):"];
            foreach ($rows as $r) {
                $lines[] = "• {$r['ma_nv']} - {$r['ho_ten']}: Vào " . ($r['gio_vao'] ?? '--') . " / Ra " . ($r['gio_ra'] ?? '--') . " ({$r['trang_thai']})";
            }
            echo json_encode(['reply' => implode("\n", $lines)]);
            exit;
        }

        // Mặc định: Chấm công cá nhân trong tháng
        $s = $pdo->prepare("
            SELECT ngay, gio_vao, gio_ra, so_phut_tre, trang_thai
            FROM bang_cham_cong_ngay
            WHERE id_nv = ? AND MONTH(ngay) = ? AND YEAR(ngay) = ?
            ORDER BY ngay DESC
        ");
        $s->execute([$idNv, $thang, $nam]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            echo json_encode(['reply' => "Bạn chưa có dữ liệu chấm công trong tháng {$thang}/{$nam}."]);
            exit;
        }
        $tongNgay    = count($rows);
        $soLanTre    = count(array_filter($rows, fn($r) => $r['trang_thai'] === 'Đi muộn'));
        $tongPhutTre = array_sum(array_column($rows, 'so_phut_tre'));

        $lines = [
            "Tổng hợp chấm công tháng {$thang}/{$nam} của bạn:",
            "• Tổng ngày có chấm công: {$tongNgay} ngày",
            "• Số lần đi muộn: {$soLanTre} lần (tổng {$tongPhutTre} phút)",
            "5 ngày gần nhất:",
        ];
        foreach (array_slice($rows, 0, 5) as $r) {
            $lines[] = "• {$r['ngay']}: Vào " . ($r['gio_vao'] ?? '--') . " - Ra " . ($r['gio_ra'] ?? '--') . " ({$r['trang_thai']})";
        }
        echo json_encode(['reply' => implode("\n", $lines)]);
        exit;
    }

    // 4. TOOL: TRA CỨU KPI
    if ($fnName === 'tra_cuu_kpi') {
        $tuKhoa = trim($args['tu_khoa'] ?? '');

        if ($tuKhoa !== '' && in_array($vaiTro, ['ADMIN', 'HR', 'TRUONGPHONG'], true)) {
            $sql = "SELECT nv.ma_nv, nv.ho_ten, kpi.ky_danh_gia, kpi.diem_kpi, kpi.nhan_xet
                    FROM danh_gia_kpi kpi JOIN nhan_vien nv ON nv.id = kpi.id_nv
                    WHERE (nv.ho_ten LIKE ? OR nv.ma_nv LIKE ?)";
            $params = ["%{$tuKhoa}%", "%{$tuKhoa}%"];
            if ($vaiTro === 'TRUONGPHONG') {
                if (empty($phongBanQL)) {
                    echo json_encode(['reply' => 'Bạn chưa được gán phòng ban quản lý.']);
                    exit;
                }
                $ph = implode(',', array_fill(0, count($phongBanQL), '?'));
                $sql .= " AND nv.id_phong_ban IN ({$ph})";
                $params = array_merge($params, $phongBanQL);
            }
            $sql .= " ORDER BY kpi.ky_danh_gia DESC LIMIT 8";
            $s = $pdo->prepare($sql);
            $s->execute($params);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);

            if (!$rows) {
                echo json_encode(['reply' => "Không tìm thấy kết quả KPI cho '{$tuKhoa}'."]);
                exit;
            }
            $lines = ["Kết quả KPI khớp với '{$tuKhoa}':"];
            foreach ($rows as $r) {
                $lines[] = "• {$r['ma_nv']} - {$r['ho_ten']} ({$r['ky_danh_gia']}): {$r['diem_kpi']} điểm — {$r['nhan_xet']}";
            }
            echo json_encode(['reply' => implode("\n", $lines)]);
            exit;
        }

        $s = $pdo->prepare("SELECT ky_danh_gia, diem_kpi, nhan_xet FROM danh_gia_kpi WHERE id_nv = ? ORDER BY ky_danh_gia DESC LIMIT 5");
        $s->execute([$idNv]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            echo json_encode(['reply' => 'Bạn chưa có dữ liệu đánh giá KPI nào.']);
            exit;
        }
        $lines = ["Lịch sử đánh giá KPI của bạn:"];
        foreach ($rows as $r) {
            $lines[] = "• Kỳ {$r['ky_danh_gia']}: {$r['diem_kpi']} điểm — Nhận xét: " . ($r['nhan_xet'] ?: 'Không có');
        }
        echo json_encode(['reply' => implode("\n", $lines)]);
        exit;
    }

    // 5. TOOL: TRA CỨU NHÂN VIÊN (CHỈ QUẢN LÝ)
    if ($fnName === 'tra_cuu_nhan_vien' && in_array($vaiTro, ['ADMIN', 'HR', 'TRUONGPHONG'], true)) {
        $tuKhoa = trim($args['tu_khoa'] ?? '');
        $sql = "SELECT nv.ma_nv, nv.ho_ten, nv.sdt, nv.email, nv.trang_thai_lam_viec,
                       pb.ten_phong_ban, cv.ten_chuc_vu
                FROM nhan_vien nv
                LEFT JOIN phong_ban pb ON pb.id = nv.id_phong_ban
                LEFT JOIN chuc_vu cv ON cv.id = nv.id_chuc_vu
                WHERE 1=1";
        $params = [];

        if ($tuKhoa !== '') {
            $sql .= " AND (nv.ho_ten LIKE ? OR nv.ma_nv LIKE ?)";
            $params[] = "%{$tuKhoa}%";
            $params[] = "%{$tuKhoa}%";
        }
        if ($vaiTro === 'TRUONGPHONG') {
            if (empty($phongBanQL)) {
                echo json_encode(['reply' => 'Bạn chưa được gán phòng ban quản lý.']);
                exit;
            }
            $ph = implode(',', array_fill(0, count($phongBanQL), '?'));
            $sql .= " AND nv.id_phong_ban IN ({$ph})";
            $params = array_merge($params, $phongBanQL);
        }
        $sql .= " ORDER BY nv.ma_nv LIMIT 10";
        $s = $pdo->prepare($sql);
        $s->execute($params);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            echo json_encode(['reply' => "Không tìm thấy nhân viên nào khớp với '{$tuKhoa}'."]);
            exit;
        }
        $lines = ["Thông tin nhân viên:"];
        foreach ($rows as $r) {
            $lines[] = "• {$r['ma_nv']} - {$r['ho_ten']} | {$r['ten_chuc_vu']} ({$r['ten_phong_ban']}) | {$r['trang_thai_lam_viec']} | SĐT: " . ($r['sdt'] ?: '--');
        }
        echo json_encode(['reply' => implode("\n", $lines)]);
        exit;
    }

    // 6. ACTION TOOL: TẠO ĐƠN NGHỈ PHÉP (TRẢ VỀ THẺ XÁC NHẬN)
    if ($fnName === 'tao_don_nghi_phep') {
        $tuNgay  = trim($args['tu_ngay'] ?? $today);
        $denNgay = trim($args['den_ngay'] ?? $tuNgay);
        $loaiStr = trim($args['loai_phep'] ?? 'Phép năm');
        $lyDo    = trim($args['ly_do'] ?? 'Việc cá nhân');

        if (!kiemTraNgayHopLe($tuNgay) || !kiemTraNgayHopLe($denNgay) || strtotime($denNgay) < strtotime($tuNgay)) {
            echo json_encode(['reply' => 'Ngày nghỉ chưa hợp lệ. Bạn vui lòng nêu rõ ngày bắt đầu và kết thúc nhé (VD: nghỉ từ 15/12 đến 16/12).']);
            exit;
        }

        // Khớp loại phép trong DB
        $matchedLoai = $dsLoaiPhep[0] ?? ['id' => 1, 'ten_loai_phep' => 'Phép năm'];
        foreach ($dsLoaiPhep as $lp) {
            if (mb_stripos($lp['ten_loai_phep'], $loaiStr, 0, 'UTF-8') !== false ||
                mb_stripos($loaiStr, $lp['ten_loai_phep'], 0, 'UTF-8') !== false) {
                $matchedLoai = $lp;
                break;
            }
        }
        $soNgay = (int)round((strtotime($denNgay) - strtotime($tuNgay)) / 86400) + 1;

        echo json_encode([
            'reply' => 'Mình đã soạn sẵn đơn xin nghỉ phép cho bạn. Hãy kiểm tra và bấm xác nhận bên dưới nhé:',
            'proposal' => [
                'type'    => 'create_leave',
                'title'   => 'Xác nhận gửi đơn nghỉ phép',
                'details' => [
                    'Loại phép' => $matchedLoai['ten_loai_phep'],
                    'Thời gian' => "{$tuNgay} đến {$denNgay} ({$soNgay} ngày)",
                    'Lý do'     => $lyDo,
                ],
                'payload' => [
                    'action'       => 'confirm_create_leave',
                    'id_loai_phep' => (int)$matchedLoai['id'],
                    'tu_ngay'      => $tuNgay,
                    'den_ngay'     => $denNgay,
                    'ly_do'        => $lyDo,
                ],
            ],
        ]);
        exit;
    }

    // 7. ACTION TOOL: DUYỆT / TỪ CHỐI ĐƠN NGHỈ PHÉP (CHỈ TRƯỞNG PHÒNG & ADMIN)
    if ($fnName === 'duyet_don_nghi_phep' && in_array($vaiTro, ['ADMIN', 'TRUONGPHONG'], true)) {
        $idDon  = !empty($args['id_don']) ? (int)$args['id_don'] : null;
        $tenNv  = trim($args['ten_nhan_vien'] ?? '');
        $ketQua = trim($args['ket_qua'] ?? 'xem_danh_sach');

        $sql = "SELECT dnp.id, nv.ma_nv, nv.ho_ten, lp.ten_loai_phep, dnp.tu_ngay, dnp.den_ngay, dnp.so_ngay, dnp.ly_do
                FROM don_nghi_phep dnp
                JOIN nhan_vien nv ON nv.id = dnp.id_nv
                JOIN loai_phep lp ON lp.id = dnp.id_loai_phep
                WHERE dnp.trang_thai = 'Chờ duyệt'";
        $params = [];

        if ($vaiTro === 'TRUONGPHONG') {
            if (empty($phongBanQL)) {
                echo json_encode(['reply' => 'Bạn chưa được gán phòng ban quản lý.']);
                exit;
            }
            $ph = implode(',', array_fill(0, count($phongBanQL), '?'));
            $sql .= " AND nv.id_phong_ban IN ({$ph})";
            $params = array_merge($params, $phongBanQL);
        }

        if ($idDon) {
            $sql .= " AND dnp.id = ?";
            $params[] = $idDon;
        } elseif ($tenNv !== '') {
            $sql .= " AND (nv.ho_ten LIKE ? OR nv.ma_nv LIKE ?)";
            $params[] = "%{$tenNv}%";
            $params[] = "%{$tenNv}%";
        }
        $sql .= " ORDER BY dnp.ngay_tao DESC LIMIT 5";

        $s = $pdo->prepare($sql);
        $s->execute($params);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);

        if (!$rows) {
            echo json_encode(['reply' => 'Hiện không có đơn nghỉ phép nào đang chờ duyệt phù hợp yêu cầu.']);
            exit;
        }

        // Nếu chỉ xem danh sách hoặc có nhiều đơn cần chọn
        if (!in_array($ketQua, ['Đã duyệt', 'Từ chối'], true) || (!$idDon && $tenNv === '' && count($rows) > 1)) {
            $lines = ["Các đơn nghỉ phép đang chờ duyệt:"];
            foreach ($rows as $r) {
                $lines[] = "• Đơn #{$r['id']} - {$r['ho_ten']} ({$r['ten_loai_phep']}): {$r['tu_ngay']} → {$r['den_ngay']} ({$r['so_ngay']} ngày) | Lý do: {$r['ly_do']}";
            }
            $lines[] = "\nBạn có thể nhắn: \"Duyệt đơn #{$rows[0]['id']}\" để xác nhận nhanh.";
            echo json_encode(['reply' => implode("\n", $lines)]);
            exit;
        }

        $don = $rows[0];
        echo json_encode([
            'reply' => "Mình đã tìm thấy đơn chờ duyệt của {$don['ho_ten']}. Vui lòng xác nhận thao tác bên dưới:",
            'proposal' => [
                'type'    => 'approve_leave',
                'title'   => "Xác nhận: {$ketQua} đơn #{$don['id']}",
                'details' => [
                    'Nhân viên' => "{$don['ma_nv']} - {$don['ho_ten']}",
                    'Loại phép' => $don['ten_loai_phep'],
                    'Thời gian' => "{$don['tu_ngay']} đến {$don['den_ngay']} ({$don['so_ngay']} ngày)",
                    'Lý do'     => $don['ly_do'] ?: '--',
                ],
                'payload' => [
                    'action'  => 'confirm_approve_leave',
                    'id_don'  => (int)$don['id'],
                    'ket_qua' => $ketQua,
                ],
            ],
        ]);
        exit;
    }

    echo json_encode(['reply' => 'Hành động này không nằm trong phạm vi quyền hạn của tài khoản hiện tại.']);

} catch (Exception $e) {
    echo json_encode(['error' => 'Lỗi hệ thống: ' . $e->getMessage()]);
}