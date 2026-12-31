-- ============================================================
--  NOVAHM - HỆ THỐNG QUẢN LÝ NHÂN SỰ
--  FILE CƠ SỞ DỮ LIỆU ĐẦY ĐỦ (ĐÃ GỘP TÀI KHOẢN VÀO NHÂN VIÊN,
--  PHÂN QUYỀN THỰC TẾ & ĐẦY ĐỦ DỮ LIỆU MẪU: ĐÚNG GIỜ, ĐI MUỘN,
--  VỀ SỚM, VẮNG MẶT, NGHỈ PHÉP, TĂNG CA, LƯƠNG, KPI)
--  Charset: utf8mb4 (Hỗ trợ tiếng Việt có dấu đầy đủ)
-- ============================================================

DROP DATABASE IF EXISTS novahm_db;
CREATE DATABASE novahm_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE novahm_db;

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- 1. NHÓM DANH MỤC DÙNG CHUNG & PHÂN QUYỀN (RBAC)
-- ============================================================

/* 1.1 Phòng ban */
CREATE TABLE phong_ban (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    ma_phong_ban    VARCHAR(20)  NOT NULL UNIQUE,
    ten_phong_ban   VARCHAR(100) NOT NULL,
    truong_phong_id INT NULL,
    mo_ta           VARCHAR(255),
    ngay_tao        DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

/* 1.2 Chức vụ */
CREATE TABLE chuc_vu (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    ten_chuc_vu VARCHAR(100) NOT NULL UNIQUE,
    cap_bac     TINYINT DEFAULT 1,
    mo_ta       VARCHAR(255)
) ENGINE=InnoDB;

/* 1.3 Vai trò hệ thống */
CREATE TABLE vai_tro (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    ma_vai_tro  VARCHAR(30) NOT NULL UNIQUE,
    ten_vai_tro VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

/* 1.4 Quyền hạn & Bảng phân quyền vai_tro_quyen */
CREATE TABLE quyen_han (
    id       INT AUTO_INCREMENT PRIMARY KEY,
    ma_quyen VARCHAR(50) NOT NULL UNIQUE,
    mo_ta    VARCHAR(150)
) ENGINE=InnoDB;

CREATE TABLE vai_tro_quyen (
    id_vai_tro INT NOT NULL,
    id_quyen   INT NOT NULL,
    PRIMARY KEY (id_vai_tro, id_quyen),
    FOREIGN KEY (id_vai_tro) REFERENCES vai_tro(id) ON DELETE CASCADE,
    FOREIGN KEY (id_quyen) REFERENCES quyen_han(id) ON DELETE CASCADE
) ENGINE=InnoDB;

/* 1.5 Loại phép */
CREATE TABLE loai_phep (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    ten_loai_phep    VARCHAR(50) NOT NULL UNIQUE,
    huong_luong      BOOLEAN DEFAULT TRUE,
    tru_vao_quy_phep BOOLEAN DEFAULT TRUE
) ENGINE=InnoDB;

-- ============================================================
-- 2. NHÂN VIÊN & HỢP ĐỒNG (ĐÃ GỘP BẢNG NGUOI_DUNG VÀO NHAN_VIEN)
-- ============================================================

CREATE TABLE nhan_vien (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    ma_nv               VARCHAR(20) NOT NULL UNIQUE,
    ho_ten              VARCHAR(100) NOT NULL,
    ngay_sinh           DATE NULL,
    gioi_tinh           ENUM('Nam','Nữ','Khác') DEFAULT 'Nam',
    cccd                VARCHAR(20) NULL,
    dia_chi             VARCHAR(255) NULL,
    sdt                 VARCHAR(20) NULL,
    email               VARCHAR(100) NOT NULL UNIQUE,
    mat_khau_hash       VARCHAR(255) NOT NULL,
    id_vai_tro          INT NOT NULL DEFAULT 5,
    trang_thai          ENUM('Hoạt động','Khoá') DEFAULT 'Hoạt động',
    lan_dang_nhap_cuoi  DATETIME NULL,
    token_reset_mk      VARCHAR(255) NULL,
    token_het_han       DATETIME NULL,
    id_phong_ban        INT NULL,
    id_chuc_vu          INT NULL,
    ngay_vao_lam        DATE NULL,
    ngay_nghi_viec      DATE NULL,
    trang_thai_lam_viec ENUM('Thử việc','Chính thức','Nghỉ việc') DEFAULT 'Thử việc',
    anh_dai_dien        VARCHAR(255) NULL,
    ngay_tao            DATETIME DEFAULT CURRENT_TIMESTAMP,
    ngay_cap_nhat       DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (id_phong_ban) REFERENCES phong_ban(id) ON DELETE SET NULL,
    FOREIGN KEY (id_chuc_vu) REFERENCES chuc_vu(id) ON DELETE SET NULL,
    FOREIGN KEY (id_vai_tro) REFERENCES vai_tro(id)
) ENGINE=InnoDB;

ALTER TABLE phong_ban
    ADD CONSTRAINT fk_phongban_truongphong
    FOREIGN KEY (truong_phong_id) REFERENCES nhan_vien(id) ON DELETE SET NULL;

/* Tài liệu đính kèm nhân viên */
CREATE TABLE tai_lieu_nhan_vien (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_nv          INT NOT NULL,
    ten_tai_lieu   VARCHAR(150) NOT NULL,
    loai_tai_lieu  VARCHAR(50),
    duong_dan_file VARCHAR(255) NOT NULL,
    ngay_tai_len   DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

/* Hợp đồng lao động */
CREATE TABLE hop_dong_lao_dong (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    ma_hd         VARCHAR(30) NOT NULL UNIQUE,
    id_nv         INT NOT NULL,
    loai_hop_dong VARCHAR(100) NOT NULL,
    ngay_bat_dau  DATE NOT NULL,
    ngay_ket_thuc DATE NULL,
    muc_luong_hd  DECIMAL(15,2) NULL,
    file_dinh_kem VARCHAR(255) NULL,
    trang_thai    ENUM('Còn hiệu lực','Sắp hết hạn','Hết hạn','Đã chấm dứt') DEFAULT 'Còn hiệu lực',
    ngay_tao      DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 3. CHẤM CÔNG & CHỐT BẢNG CÔNG
-- ============================================================

/* Thiết bị chấm công */
CREATE TABLE thiet_bi_cham_cong (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    ten_thiet_bi VARCHAR(100) NOT NULL,
    vi_tri       VARCHAR(150),
    trang_thai   ENUM('Hoạt động','Bảo trì','Ngưng dùng') DEFAULT 'Hoạt động'
) ENGINE=InnoDB;

/* Lịch sử quét thẻ / vân tay */
CREATE TABLE lich_su_ra_vao (
    id           BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_nv        INT NOT NULL,
    thoi_gian    DATETIME NOT NULL,
    loai_su_kien ENUM('Check-in','Check-out') NOT NULL,
    id_thiet_bi  INT NULL,
    trang_thai   ENUM('Hợp lệ','Muộn','Bất thường') DEFAULT 'Hợp lệ',
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE,
    FOREIGN KEY (id_thiet_bi) REFERENCES thiet_bi_cham_cong(id) ON DELETE SET NULL,
    INDEX idx_lichsu_nv_thoigian (id_nv, thoi_gian)
) ENGINE=InnoDB;

/* Bảng chấm công ngày (Đúng giờ, Đi muộn, Về sớm, Vắng mặt, Nghỉ phép) */
CREATE TABLE bang_cham_cong_ngay (
    id          BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_nv       INT NOT NULL,
    ngay        DATE NOT NULL,
    gio_vao     TIME NULL,
    gio_ra      TIME NULL,
    so_gio_lam  DECIMAL(4,2) DEFAULT 0,
    so_phut_tre INT DEFAULT 0,
    trang_thai  ENUM('Đúng giờ','Đi muộn','Về sớm','Vắng mặt','Nghỉ phép') DEFAULT 'Vắng mặt',
    ghi_chu     VARCHAR(255) NULL,
    UNIQUE KEY uq_nv_ngay (id_nv, ngay),
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

/* Chốt bảng công tháng */
CREATE TABLE chot_bang_cong (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    thang         TINYINT NOT NULL,
    nam           SMALLINT NOT NULL,
    id_nguoi_chot INT NOT NULL,
    ngay_chot     DATETIME DEFAULT CURRENT_TIMESTAMP,
    ghi_chu       VARCHAR(255) NULL,
    UNIQUE KEY uq_thang_nam (thang, nam),
    FOREIGN KEY (id_nguoi_chot) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

/* Tăng ca */
CREATE TABLE tang_ca (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_nv          INT NOT NULL,
    ngay           DATE NOT NULL,
    so_gio         DECIMAL(4,2) NOT NULL,
    he_so_luong    DECIMAL(3,2) DEFAULT 1.50,
    ly_do          VARCHAR(255) NULL,
    trang_thai     ENUM('Chờ duyệt','Đã duyệt','Từ chối') DEFAULT 'Chờ duyệt',
    id_nguoi_duyet INT NULL,
    ngay_duyet     DATETIME NULL,
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE,
    FOREIGN KEY (id_nguoi_duyet) REFERENCES nhan_vien(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- 4. TÍNH LƯƠNG & CẤU HÌNH LƯƠNG
-- ============================================================

/* Cấu hình lương */
CREATE TABLE cau_hinh_luong (
    id                 INT AUTO_INCREMENT PRIMARY KEY,
    so_ngay_cong_chuan INT DEFAULT 22,
    luong_co_so        DECIMAL(15,2) DEFAULT 1800000,
    phu_cap_an_trua    DECIMAL(15,2) DEFAULT 730000,
    phu_cap_di_lai     DECIMAL(15,2) DEFAULT 500000,
    ty_le_bhxh         DECIMAL(5,2) DEFAULT 8.00,
    ty_le_bhyt         DECIMAL(5,2) DEFAULT 1.50,
    ty_le_bhtn         DECIMAL(5,2) DEFAULT 1.00,
    muc_phat_di_muon   DECIMAL(15,2) DEFAULT 10000,
    ngay_ap_dung       DATE NOT NULL,
    ngay_tao           DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

/* Bảng lương tháng */
CREATE TABLE bang_luong_thang (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    id_nv             INT NOT NULL,
    thang             TINYINT NOT NULL,
    nam               SMALLINT NOT NULL,
    luong_co_ban      DECIMAL(15,2) NOT NULL,
    ngay_cong_thuc_te DECIMAL(4,1) DEFAULT 0,
    ngay_cong_chuan   DECIMAL(4,1) DEFAULT 22,
    tong_phu_cap      DECIMAL(15,2) DEFAULT 0,
    tong_khau_tru     DECIMAL(15,2) DEFAULT 0,
    thuc_linh         DECIMAL(15,2) DEFAULT 0,
    trang_thai        ENUM('Chờ duyệt','Đã duyệt','Đã thanh toán') DEFAULT 'Chờ duyệt',
    id_nguoi_duyet    INT NULL,
    ngay_duyet        DATETIME NULL,
    ngay_tao          DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nv_thang_nam (id_nv, thang, nam),
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE,
    FOREIGN KEY (id_nguoi_duyet) REFERENCES nhan_vien(id) ON DELETE SET NULL
) ENGINE=InnoDB;

/* Chi tiết phụ cấp */
CREATE TABLE chi_tiet_phu_cap (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    id_bang_luong INT NOT NULL,
    ten_phu_cap   VARCHAR(100) NOT NULL,
    so_tien       DECIMAL(15,2) NOT NULL,
    FOREIGN KEY (id_bang_luong) REFERENCES bang_luong_thang(id) ON DELETE CASCADE
) ENGINE=InnoDB;

/* Chi tiết khấu trừ */
CREATE TABLE chi_tiet_khau_tru (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    id_bang_luong INT NOT NULL,
    ten_khoan_tru VARCHAR(100) NOT NULL,
    so_tien       DECIMAL(15,2) NOT NULL,
    ghi_chu       VARCHAR(255) NULL,
    FOREIGN KEY (id_bang_luong) REFERENCES bang_luong_thang(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 5. NGHỈ PHÉP, ĐƠN TỪ KHÁC (ĐI MUỘN / TĂNG CA) & KPI
-- ============================================================

/* Đơn nghỉ phép */
CREATE TABLE don_nghi_phep (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_nv          INT NOT NULL,
    id_loai_phep   INT NOT NULL,
    tu_ngay        DATE NOT NULL,
    den_ngay       DATE NOT NULL,
    so_ngay        DECIMAL(3,1) NOT NULL,
    ly_do          VARCHAR(255) NULL,
    trang_thai     ENUM('Chờ duyệt','Đã duyệt','Từ chối') DEFAULT 'Chờ duyệt',
    id_nguoi_duyet INT NULL,
    ngay_duyet     DATETIME NULL,
    ghi_chu_duyet  VARCHAR(255) NULL,
    ngay_tao       DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE,
    FOREIGN KEY (id_loai_phep) REFERENCES loai_phep(id),
    FOREIGN KEY (id_nguoi_duyet) REFERENCES nhan_vien(id) ON DELETE SET NULL
) ENGINE=InnoDB;

/* Quỹ phép năm */
CREATE TABLE quy_phep_nam (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    id_nv      INT NOT NULL,
    nam        SMALLINT NOT NULL,
    tong_phep  DECIMAL(4,1) DEFAULT 12,
    da_su_dung DECIMAL(4,1) DEFAULT 0,
    con_lai    DECIMAL(4,1) GENERATED ALWAYS AS (tong_phep - da_su_dung) STORED,
    UNIQUE KEY uq_nv_nam (id_nv, nam),
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

/* Đơn từ khác: Giải trình đi muộn & Đăng ký tăng ca */
CREATE TABLE don_tu_khac (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    id_nv          INT NOT NULL,
    loai_don       ENUM('Giải trình đi muộn','Đăng ký tăng ca') NOT NULL,
    ngay           DATE NOT NULL,
    gio_bat_dau    TIME NULL,
    gio_ket_thuc   TIME NULL,
    ly_do          VARCHAR(255) NULL,
    trang_thai     ENUM('Chờ duyệt','Đã duyệt','Từ chối') DEFAULT 'Chờ duyệt',
    id_nguoi_duyet INT NULL,
    ngay_duyet     DATETIME NULL,
    ngay_tao       DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE,
    FOREIGN KEY (id_nguoi_duyet) REFERENCES nhan_vien(id) ON DELETE SET NULL
) ENGINE=InnoDB;

/* Đánh giá KPI */
CREATE TABLE danh_gia_kpi (
    id                INT AUTO_INCREMENT PRIMARY KEY,
    id_nv             INT NOT NULL,
    id_nguoi_danh_gia INT NOT NULL,
    ky_danh_gia       VARCHAR(20) NOT NULL,
    diem_kpi          DECIMAL(5,2) NULL,
    nhan_xet          TEXT NULL,
    ngay_tao          DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_nv_ky (id_nv, ky_danh_gia),
    FOREIGN KEY (id_nv) REFERENCES nhan_vien(id) ON DELETE CASCADE,
    FOREIGN KEY (id_nguoi_danh_gia) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- 6. CẤU HÌNH HỆ THỐNG, THÔNG BÁO & NHẬT KÝ HOẠT ĐỘNG
-- ============================================================

CREATE TABLE cau_hinh_he_thong (
    id                         INT AUTO_INCREMENT PRIMARY KEY,
    gio_vao_chuan              TIME DEFAULT '08:00:00',
    gio_ra_chuan               TIME DEFAULT '17:00:00',
    so_phut_cho_phep_tre       INT DEFAULT 0,
    so_ngay_phep_mac_dinh      DECIMAL(4,1) DEFAULT 12,
    so_ngay_phep_toi_da_chuyen DECIMAL(4,1) DEFAULT 5,
    ngay_ap_dung               DATE DEFAULT (CURRENT_DATE),
    id_nguoi_cap_nhat          INT NULL,
    FOREIGN KEY (id_nguoi_cap_nhat) REFERENCES nhan_vien(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE thong_bao (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    id_nguoi_dung INT NOT NULL,
    tieu_de       VARCHAR(150) NOT NULL,
    noi_dung      VARCHAR(500) NULL,
    lien_ket      VARCHAR(255) NULL,
    da_doc        BOOLEAN DEFAULT FALSE,
    ngay_tao      DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nguoi_dung) REFERENCES nhan_vien(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE nhat_ky_hoat_dong (
    id            BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_nguoi_dung INT NULL,
    hanh_dong     VARCHAR(50) NOT NULL,
    doi_tuong     VARCHAR(50) NOT NULL,
    id_doi_tuong  INT NULL,
    chi_tiet      TEXT NULL,
    dia_chi_ip    VARCHAR(45) NULL,
    thoi_gian     DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_nguoi_dung) REFERENCES nhan_vien(id) ON DELETE SET NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- 7. TRIGGER TỰ ĐỘNG TRỪ PHÉP & TÍNH PHÚT ĐI TRỄ
-- ============================================================

DELIMITER $$

/* Trigger 1: Khi đơn nghỉ phép chuyển sang 'Đã duyệt' -> tự cộng vào da_su_dung của quy_phep_nam */
CREATE TRIGGER trg_don_phep_sau_khi_duyet
AFTER UPDATE ON don_nghi_phep
FOR EACH ROW
BEGIN
    IF NEW.trang_thai = 'Đã duyệt' AND OLD.trang_thai <> 'Đã duyệt' THEN
        UPDATE quy_phep_nam
        SET da_su_dung = da_su_dung + NEW.so_ngay
        WHERE id_nv = NEW.id_nv AND nam = YEAR(NEW.tu_ngay);
    END IF;
END$$

/* Trigger 2: Tự tính số giờ làm, số phút đi trễ và phân loại trạng thái khi thêm mới chấm công */
CREATE TRIGGER trg_tinh_gio_lam_truoc_khi_luu
BEFORE INSERT ON bang_cham_cong_ngay
FOR EACH ROW
BEGIN
    DECLARE v_gio_vao_chuan TIME DEFAULT '08:00:00';
    DECLARE v_gio_ra_chuan  TIME DEFAULT '17:00:00';
    DECLARE v_phut_du_di    INT  DEFAULT 0;

    SELECT COALESCE(gio_vao_chuan, '08:00:00'),
           COALESCE(gio_ra_chuan, '17:00:00'),
           COALESCE(so_phut_cho_phep_tre, 0)
    INTO v_gio_vao_chuan, v_gio_ra_chuan, v_phut_du_di
    FROM cau_hinh_he_thong
    ORDER BY ngay_ap_dung DESC, id DESC LIMIT 1;

    IF NEW.gio_vao IS NOT NULL AND NEW.gio_ra IS NOT NULL THEN
        SET NEW.so_gio_lam = ROUND(TIME_TO_SEC(TIMEDIFF(NEW.gio_ra, NEW.gio_vao)) / 3600, 2);
    END IF;

    IF NEW.gio_vao IS NOT NULL THEN
        IF TIME_TO_SEC(TIMEDIFF(NEW.gio_vao, v_gio_vao_chuan)) / 60 > v_phut_du_di THEN
            SET NEW.so_phut_tre = ROUND(TIME_TO_SEC(TIMEDIFF(NEW.gio_vao, v_gio_vao_chuan)) / 60);
            SET NEW.trang_thai  = 'Đi muộn';
        ELSEIF NEW.gio_ra IS NOT NULL AND NEW.gio_ra < v_gio_ra_chuan AND NEW.trang_thai = 'Về sớm' THEN
            SET NEW.so_phut_tre = 0;
            SET NEW.trang_thai  = 'Về sớm';
        ELSE
            SET NEW.so_phut_tre = 0;
            SET NEW.trang_thai  = 'Đúng giờ';
        END IF;
    ELSE
        SET NEW.so_gio_lam  = 0;
        SET NEW.so_phut_tre = 0;
        IF NEW.trang_thai IS NULL OR NEW.trang_thai NOT IN ('Nghỉ phép', 'Vắng mặt') THEN
            SET NEW.trang_thai = 'Vắng mặt';
        END IF;
    END IF;
END$$

DELIMITER ;

-- ============================================================
-- 8. DỮ LIỆU MẪU ĐẦY ĐỦ CHO TẤT CẢ CÁC BẢNG
-- ============================================================

/* 8.1 Vai trò & Quyền hạn */
INSERT INTO vai_tro (id, ma_vai_tro, ten_vai_tro) VALUES
(1, 'ADMIN', 'Quản trị viên'),
(2, 'HR', 'Nhân viên Hành chính - Nhân sự tổng hợp'),
(3, 'KETOAN', 'Kế toán'),
(4, 'TRUONGPHONG', 'Trưởng phòng'),
(5, 'NHANVIEN', 'Nhân viên');

INSERT INTO quyen_han (id, ma_quyen, mo_ta) VALUES
(1, 'NHANVIEN_XEM', 'Xem danh sách nhân viên'),
(2, 'NHANVIEN_SUA', 'Thêm/sửa/xoá nhân viên và hợp đồng'),
(3, 'CHAMCONG_XEM', 'Xem bảng chấm công'),
(4, 'CHAMCONG_SUA', 'Chỉnh sửa giờ chấm công và chốt bảng công'),
(5, 'CHAMCONG_MOKHOA', 'Mở khoá bảng công đã chốt'),
(6, 'LUONG_XEM', 'Xem bảng lương'),
(7, 'LUONG_DUYET', 'Tính lương và duyệt bảng lương'),
(8, 'PHEP_DUYET', 'Duyệt đơn nghỉ phép và đơn từ khác'),
(9, 'CAUHINH_SUA', 'Sửa cấu hình lương hệ thống');

INSERT INTO vai_tro_quyen (id_vai_tro, id_quyen)
SELECT vt.id, qh.id FROM vai_tro vt JOIN quyen_han qh
  ON qh.ma_quyen IN ('CHAMCONG_XEM','CHAMCONG_MOKHOA')
WHERE vt.ma_vai_tro = 'ADMIN';

INSERT INTO vai_tro_quyen (id_vai_tro, id_quyen)
SELECT vt.id, qh.id FROM vai_tro vt JOIN quyen_han qh
  ON qh.ma_quyen IN ('NHANVIEN_XEM','NHANVIEN_SUA','CHAMCONG_XEM','CHAMCONG_SUA')
WHERE vt.ma_vai_tro = 'HR';

INSERT INTO vai_tro_quyen (id_vai_tro, id_quyen)
SELECT vt.id, qh.id FROM vai_tro vt JOIN quyen_han qh
  ON qh.ma_quyen IN ('CHAMCONG_XEM','LUONG_XEM','LUONG_DUYET','CAUHINH_SUA')
WHERE vt.ma_vai_tro = 'KETOAN';

INSERT INTO vai_tro_quyen (id_vai_tro, id_quyen)
SELECT vt.id, qh.id FROM vai_tro vt JOIN quyen_han qh
  ON qh.ma_quyen IN ('NHANVIEN_XEM','PHEP_DUYET')
WHERE vt.ma_vai_tro = 'TRUONGPHONG';

/* 8.2 Phòng ban, Chức vụ, Loại phép, Thiết bị chấm công */
INSERT INTO phong_ban (id, ma_phong_ban, ten_phong_ban, mo_ta) VALUES
(1, 'KT', 'Kỹ thuật', 'Phát triển phần mềm, vận hành hệ thống và hạ tầng CNTT'),
(2, 'NS', 'Nhân sự', 'Hành chính nhân sự, tuyển dụng, chấm công và chế độ phúc lợi'),
(3, 'KETOAN', 'Kế toán', 'Quản lý tài chính, kế toán tiền lương và bảo hiểm'),
(4, 'KD', 'Kinh doanh', 'Phát triển thị trường, tư vấn khách hàng và bán hàng');

INSERT INTO chuc_vu (id, ten_chuc_vu, cap_bac, mo_ta) VALUES
(1, 'Trưởng phòng Kỹ thuật', 3, 'Quản lý chung phòng Kỹ thuật'),
(2, 'Chuyên viên Nhân sự (HR)', 2, 'Phụ trách hồ sơ, hợp đồng và bảng công'),
(3, 'Kế toán tiền lương', 2, 'Phụ trách tính lương, phụ cấp và BHXH'),
(4, 'Quản trị hệ thống (IT Admin)', 3, 'Quản trị tài khoản, phân quyền và cấu hình hệ thống'),
(5, 'Lập trình viên Senior', 2, 'Phát triển Backend/Frontend hệ thống'),
(6, 'Chuyên viên Kiểm thử (QA/Tester)', 1, 'Kiểm thử chất lượng phần mềm'),
(7, 'Chuyên viên Kinh doanh', 1, 'Tư vấn và chăm sóc khách hàng doanh nghiệp'),
(8, 'Thực tập sinh Lập trình', 1, 'Hỗ trợ phát triển module giao diện');

INSERT INTO loai_phep (id, ten_loai_phep, huong_luong, tru_vao_quy_phep) VALUES
(1, 'Phép năm', TRUE, TRUE),
(2, 'Nghỉ ốm', TRUE, FALSE),
(3, 'Nghỉ không lương', FALSE, FALSE),
(4, 'Nghỉ việc riêng có hưởng lương (Hiếu/Hỷ)', TRUE, FALSE);

INSERT INTO thiet_bi_cham_cong (id, ten_thiet_bi, vi_tri, trang_thai) VALUES
(1, 'Cổng chính (Máy vân tay A1)', 'Sảnh tầng 1 - Tòa nhà chính', 'Hoạt động'),
(2, 'Cổng phụ (Máy thẻ từ A2)', 'Lối vào khu văn phòng tầng 2', 'Hoạt động'),
(3, 'Máy nhận diện khuôn mặt B1', 'Phòng Kỹ thuật tầng 3', 'Bảo trì');

/* 8.3 Danh sách 9 Nhân viên kiêm Tài khoản đăng nhập (Mật khẩu mặc định: 123456) */
INSERT INTO nhan_vien (id, ma_nv, ho_ten, ngay_sinh, gioi_tinh, cccd, dia_chi, sdt, email, mat_khau_hash, id_vai_tro, trang_thai, id_phong_ban, id_chuc_vu, ngay_vao_lam, trang_thai_lam_viec) VALUES
(1, 'NV000', 'Quản trị viên hệ thống', '1995-04-12', 'Nam', '092095001122', 'Ninh Kiều, Cần Thơ', '0901000111', 'admin@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 1, 'Hoạt động', 1, 4, '2023-01-10', 'Chính thức'),
(2, 'NV001', 'Nguyễn Văn A', '1993-08-20', 'Nam', '092093002233', 'Cái Răng, Cần Thơ', '0912345678', 'nguyenvana@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 4, 'Hoạt động', 1, 1, '2023-03-01', 'Chính thức'),
(3, 'NV002', 'Trần Thị B', '1997-05-15', 'Nữ', '092197003344', 'Ninh Kiều, Cần Thơ', '0987654321', 'tranthib@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 2, 'Hoạt động', 2, 2, '2023-06-01', 'Chính thức'),
(4, 'NV003', 'Lê Hoàng C', '1994-11-02', 'Nam', '092094004455', 'Bình Thủy, Cần Thơ', '0933111222', 'lehoangc@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 3, 'Hoạt động', 3, 3, '2023-06-15', 'Chính thức'),
(5, 'NV004', 'Phạm Minh D', '1999-02-18', 'Nam', '092099005566', 'Ninh Kiều, Cần Thơ', '0944555666', 'phamminhd@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 5, 'Hoạt động', 1, 5, '2024-01-15', 'Chính thức'),
(6, 'NV005', 'Võ Thị Ngọc E', '2001-09-25', 'Nữ', '092201006677', 'Ô Môn, Cần Thơ', '0977888999', 'vothingoce@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 5, 'Hoạt động', 1, 6, '2024-07-01', 'Chính thức'),
(7, 'NV006', 'Đặng Quốc F', '2002-12-10', 'Nam', '092202007788', 'Cái Răng, Cần Thơ', '0966222333', 'dangquocf@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 5, 'Hoạt động', 4, 7, '2025-02-01', 'Chính thức'),
(8, 'NV007', 'Hoàng Thảo G', '2004-03-30', 'Nữ', '092204008899', 'Ninh Kiều, Cần Thơ', '0919888777', 'hoangthaog@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 5, 'Hoạt động', 1, 8, '2026-09-15', 'Thử việc'),
(9, 'NV008', 'Bùi Trọng H', '1998-07-07', 'Nam', '092098009900', 'Bình Thủy, Cần Thơ', '0908777666', 'buitrongh@novacompany.vn', '$2y$10$abcdefghijklmnopqrstuuxD0vCwu/f2ahNVJLL35ZYA2xuiRyPH6', 5, 'Khoá', 4, 7, '2023-09-01', 'Nghỉ việc');

/* Gán Trưởng phòng cho các phòng ban */
UPDATE phong_ban SET truong_phong_id = 2 WHERE id IN (1, 4);
UPDATE phong_ban SET truong_phong_id = 3 WHERE id = 2;
UPDATE phong_ban SET truong_phong_id = 4 WHERE id = 3;

/* 8.4 Hợp đồng lao động */
INSERT INTO hop_dong_lao_dong (ma_hd, id_nv, loai_hop_dong, ngay_bat_dau, ngay_ket_thuc, muc_luong_hd, trang_thai) VALUES
('HD-2023-001', 1, 'Không xác định thời hạn', '2023-01-10', NULL, 16000000, 'Còn hiệu lực'),
('HD-2023-002', 2, 'Không xác định thời hạn', '2023-03-01', NULL, 22000000, 'Còn hiệu lực'),
('HD-2023-003', 3, 'Không xác định thời hạn', '2023-06-01', NULL, 14000000, 'Còn hiệu lực'),
('HD-2023-004', 4, 'Không xác định thời hạn', '2023-06-15', NULL, 18000000, 'Còn hiệu lực'),
('HD-2025-005', 5, 'Xác định thời hạn (12 tháng)', '2025-11-20', DATE_ADD(CURDATE(), INTERVAL 15 DAY), 16500000, 'Sắp hết hạn'),
('HD-2025-006', 6, 'Xác định thời hạn (12 tháng)', '2025-07-01', '2027-06-30', 12500000, 'Còn hiệu lực'),
('HD-2025-007', 7, 'Xác định thời hạn (12 tháng)', '2025-02-01', '2027-01-31', 11000000, 'Còn hiệu lực'),
('HD-2026-008', 8, 'Thử việc (2 tháng)', DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_ADD(CURDATE(), INTERVAL 20 DAY), 8500000, 'Sắp hết hạn'),
('HD-2023-009', 9, 'Xác định thời hạn (12 tháng)', '2023-09-01', '2024-08-31', 10500000, 'Đã chấm dứt');

/* 8.5 Cấu hình hệ thống & Cấu hình lương */
INSERT INTO cau_hinh_he_thong (gio_vao_chuan, gio_ra_chuan, so_phut_cho_phep_tre, so_ngay_phep_mac_dinh, so_ngay_phep_toi_da_chuyen, id_nguoi_cap_nhat) VALUES
('08:00:00', '17:00:00', 0, 12.0, 5.0, 1);

INSERT INTO cau_hinh_luong (so_ngay_cong_chuan, luong_co_so, phu_cap_an_trua, phu_cap_di_lai, ty_le_bhxh, ty_le_bhyt, ty_le_bhtn, muc_phat_di_muon, ngay_ap_dung) VALUES
(22, 1800000, 730000, 500000, 8.00, 1.50, 1.00, 10000, '2026-01-01');

/* 8.6 Quỹ phép năm */
INSERT INTO quy_phep_nam (id_nv, nam, tong_phep, da_su_dung) VALUES
(1, YEAR(CURDATE()), 12.0, 1.0),
(2, YEAR(CURDATE()), 14.0, 2.0),
(3, YEAR(CURDATE()), 12.0, 4.0),
(4, YEAR(CURDATE()), 14.0, 11.0),
(5, YEAR(CURDATE()), 12.0, 9.0),
(6, YEAR(CURDATE()), 12.0, 12.0),
(7, YEAR(CURDATE()), 12.0, 3.0),
(8, YEAR(CURDATE()), 2.0,  0.0);

/* 8.7 Bảng chấm công ngày (Đầy đủ Đúng giờ, Đi muộn, Về sớm, Vắng mặt, Nghỉ phép) */

-- Ngày hôm nay (CURDATE())
INSERT INTO bang_cham_cong_ngay (id_nv, ngay, gio_vao, gio_ra, trang_thai, ghi_chu) VALUES
(1, CURDATE(), '07:50:00', '17:05:00', 'Đúng giờ', 'Trực hệ thống ca sáng'),
(2, CURDATE(), '07:55:00', '17:15:00', 'Đúng giờ', NULL),
(3, CURDATE(), '07:58:00', '17:02:00', 'Đúng giờ', NULL),
(4, CURDATE(), '08:25:00', '17:10:00', 'Đi muộn', 'Kẹt xe ngã tư cầu Hưng Lợi (trễ 25 phút)'),
(5, CURDATE(), '08:40:00', '17:30:00', 'Đi muộn', 'Xe hỏng lốp dọc đường (đã gửi đơn giải trình)'),
(6, CURDATE(), '07:56:00', '15:45:00', 'Về sớm',  'Xin về sớm đón con ốm'),
(7, CURDATE(), NULL,       NULL,       'Vắng mặt', 'Vắng không lý do'),
(8, CURDATE(), NULL,       NULL,       'Nghỉ phép', 'Nghỉ phép có đơn xin trước');

-- Ngày hôm qua (CURDATE() - 1 DAY)
INSERT INTO bang_cham_cong_ngay (id_nv, ngay, gio_vao, gio_ra, trang_thai, ghi_chu) VALUES
(1, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:52:00', '17:00:00', 'Đúng giờ', NULL),
(2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:55:00', '17:10:00', 'Đúng giờ', NULL),
(3, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '08:18:00', '17:05:00', 'Đi muộn', 'Trời mưa lớn ngập đường (trễ 18 phút)'),
(4, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:59:00', '17:00:00', 'Đúng giờ', NULL),
(5, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:55:00', '17:05:00', 'Đúng giờ', NULL),
(6, DATE_SUB(CURDATE(), INTERVAL 1 DAY), NULL,       NULL,       'Nghỉ phép', 'Nghỉ ốm có giấy khám bệnh'),
(7, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '08:32:00', '17:00:00', 'Đi muộn', 'Đi gặp khách hàng về trễ'),
(8, DATE_SUB(CURDATE(), INTERVAL 1 DAY), '07:50:00', '17:00:00', 'Đúng giờ', NULL);

-- 2 ngày trước (CURDATE() - 2 DAY)
INSERT INTO bang_cham_cong_ngay (id_nv, ngay, gio_vao, gio_ra, trang_thai, ghi_chu) VALUES
(1, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:55:00', '17:05:00', 'Đúng giờ', NULL),
(2, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '08:15:00', '17:30:00', 'Đi muộn', 'Họp giao ban đầu giờ bên đối tác'),
(3, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:54:00', '17:02:00', 'Đúng giờ', NULL),
(4, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:57:00', '17:05:00', 'Đúng giờ', NULL),
(5, DATE_SUB(CURDATE(), INTERVAL 2 DAY), NULL,       NULL,       'Vắng mặt', 'Quên chấm công cả ngày'),
(6, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:58:00', '17:00:00', 'Đúng giờ', NULL),
(7, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '07:56:00', '16:10:00', 'Về sớm', 'Ra ngoài gặp khách hàng sớm'),
(8, DATE_SUB(CURDATE(), INTERVAL 2 DAY), '08:22:00', '17:00:00', 'Đi muộn', 'Trễ xe buýt');

-- 3 ngày trước (CURDATE() - 3 DAY)
INSERT INTO bang_cham_cong_ngay (id_nv, ngay, gio_vao, gio_ra, trang_thai, ghi_chu) VALUES
(1, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:50:00', '17:00:00', 'Đúng giờ', NULL),
(2, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:55:00', '17:05:00', 'Đúng giờ', NULL),
(3, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:58:00', '17:00:00', 'Đúng giờ', NULL),
(4, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:55:00', '17:02:00', 'Đúng giờ', NULL),
(5, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '08:12:00', '17:15:00', 'Đi muộn', 'Trễ 12 phút'),
(6, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:53:00', '17:00:00', 'Đúng giờ', NULL),
(7, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:59:00', '17:00:00', 'Đúng giờ', NULL),
(8, DATE_SUB(CURDATE(), INTERVAL 3 DAY), '07:55:00', '17:00:00', 'Đúng giờ', NULL);

-- Dữ liệu chấm công mẫu trong tháng 10/2026 (Tháng đã chốt công)
INSERT INTO bang_cham_cong_ngay (id_nv, ngay, gio_vao, gio_ra, trang_thai, ghi_chu) VALUES
(1, '2026-10-26', '07:55:00', '17:05:00', 'Đúng giờ', NULL),
(2, '2026-10-26', '07:58:00', '17:10:00', 'Đúng giờ', NULL),
(3, '2026-10-26', '07:52:00', '17:00:00', 'Đúng giờ', NULL),
(4, '2026-10-26', '08:20:00', '17:05:00', 'Đi muộn', 'Đi muộn 20 phút'),
(5, '2026-10-26', '08:30:00', '17:15:00', 'Đi muộn', 'Đi muộn 30 phút'),
(6, '2026-10-26', NULL,       NULL,       'Nghỉ phép', 'Nghỉ phép năm'),
(7, '2026-10-26', NULL,       NULL,       'Vắng mặt', 'Vắng không phép'),
(8, '2026-10-26', '07:56:00', '17:00:00', 'Đúng giờ', NULL);

/* 8.8 Lịch sử quét thẻ / vân tay (lich_su_ra_vao) */
INSERT INTO lich_su_ra_vao (id_nv, thoi_gian, loai_su_kien, id_thiet_bi, trang_thai) VALUES
(1, CONCAT(CURDATE(), ' 07:50:12'), 'Check-in',  1, 'Hợp lệ'),
(2, CONCAT(CURDATE(), ' 07:55:04'), 'Check-in',  1, 'Hợp lệ'),
(3, CONCAT(CURDATE(), ' 07:58:20'), 'Check-in',  2, 'Hợp lệ'),
(4, CONCAT(CURDATE(), ' 08:25:10'), 'Check-in',  1, 'Muộn'),
(5, CONCAT(CURDATE(), ' 08:40:05'), 'Check-in',  1, 'Muộn'),
(6, CONCAT(CURDATE(), ' 07:56:33'), 'Check-in',  2, 'Hợp lệ'),
(6, CONCAT(CURDATE(), ' 15:45:18'), 'Check-out', 2, 'Bất thường'),
(1, CONCAT(CURDATE(), ' 17:05:40'), 'Check-out', 1, 'Hợp lệ'),
(2, CONCAT(CURDATE(), ' 17:15:09'), 'Check-out', 1, 'Hợp lệ'),
(3, CONCAT(CURDATE(), ' 17:02:51'), 'Check-out', 2, 'Hợp lệ'),
(4, CONCAT(CURDATE(), ' 17:10:22'), 'Check-out', 1, 'Hợp lệ'),
(5, CONCAT(CURDATE(), ' 17:30:00'), 'Check-out', 1, 'Hợp lệ');

/* 8.9 Chốt bảng công tháng 10/2026 */
INSERT INTO chot_bang_cong (thang, nam, id_nguoi_chot, ngay_chot, ghi_chu) VALUES
(10, 2026, 3, '2026-10-31 17:30:00', 'Nhân sự đã đối soát và chốt bảng công tháng 10/2026');

/* 8.10 Bảng lương tháng 10/2026 */
INSERT INTO bang_luong_thang (id, id_nv, thang, nam, luong_co_ban, ngay_cong_thuc_te, ngay_cong_chuan, tong_phu_cap, tong_khau_tru, thuc_linh, trang_thai, id_nguoi_duyet, ngay_duyet) VALUES
(1, 1, 10, 2026, 16000000, 22.0, 22.0, 1230000, 1680000, 15550000, 'Đã thanh toán', 4, '2026-11-02 09:00:00'),
(2, 2, 10, 2026, 22000000, 22.0, 22.0, 1230000, 2310000, 20920000, 'Đã thanh toán', 4, '2026-11-02 09:05:00'),
(3, 3, 10, 2026, 14000000, 22.0, 22.0, 1230000, 1470000, 13760000, 'Đã thanh toán', 4, '2026-11-02 09:10:00'),
(4, 4, 10, 2026, 18000000, 21.5, 22.0, 1230000, 2090000, 16730909, 'Đã duyệt',      4, '2026-11-02 09:15:00'),
(5, 5, 10, 2026, 16500000, 21.0, 22.0, 1230000, 2032500, 14947500, 'Đã duyệt',      4, '2026-11-02 09:20:00'),
(6, 6, 10, 2026, 12500000, 20.0, 22.0, 1230000, 1312500, 11281136, 'Đã duyệt',      4, '2026-11-02 09:25:00'),
(7, 7, 10, 2026, 11000000, 19.0, 22.0, 1230000, 1405000,  9325000, 'Chờ duyệt',     NULL, NULL),
(8, 8, 10, 2026,  8500000, 21.0, 22.0, 1230000,  220000,  9123636, 'Chờ duyệt',     NULL, NULL);

/* 8.11 Đơn nghỉ phép */
INSERT INTO don_nghi_phep (id_nv, id_loai_phep, tu_ngay, den_ngay, so_ngay, ly_do, trang_thai, id_nguoi_duyet, ngay_duyet) VALUES
(5, 1, DATE_ADD(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), 2.0, 'Xin nghỉ phép năm về quê có việc gia đình', 'Chờ duyệt', NULL, NULL),
(7, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY), 1.0, 'Đi khám sức khỏe định kỳ tại bệnh viện', 'Chờ duyệt', NULL, NULL),
(8, 3, CURDATE(), CURDATE(), 1.0, 'Bận bảo vệ báo cáo tiến độ đồ án ở trường', 'Chờ duyệt', NULL, NULL),
(6, 2, DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY), 1.0, 'Bị sốt siêu vi, có giấy nghỉ hưởng BHXH', 'Đã duyệt', 2, NOW()),
(3, 1, '2026-10-15', '2026-10-16', 2.0, 'Nghỉ phép cá nhân đã lên kế hoạch trước', 'Đã duyệt', 2, '2026-10-12 10:00:00'),
(6, 1, '2026-10-28', '2026-10-30', 3.0, 'Xin nghỉ phép đi du lịch nhưng trùng lịch release dự án', 'Từ chối', 2, '2026-10-25 14:30:00');

/* 8.12 Đơn từ khác: Giải trình đi muộn & Đăng ký tăng ca */
INSERT INTO don_tu_khac (id_nv, loai_don, ngay, gio_bat_dau, gio_ket_thuc, ly_do, trang_thai, id_nguoi_duyet, ngay_duyet) VALUES
(5, 'Giải trình đi muộn', CURDATE(), '08:00:00', '08:40:00', 'Xe bị thủng lốp trên đường đi làm, có ảnh chụp xác nhận', 'Chờ duyệt', NULL, NULL),
(4, 'Giải trình đi muộn', CURDATE(), '08:00:00', '08:25:00', 'Kẹt xe nghiêm trọng tại cầu Hưng Lợi giờ cao điểm', 'Chờ duyệt', NULL, NULL),
(5, 'Đăng ký tăng ca',    CURDATE(), '17:30:00', '20:30:00', 'Tăng ca hoàn thiện chức năng chốt bảng công và phân quyền RBAC', 'Chờ duyệt', NULL, NULL),
(3, 'Giải trình đi muộn', DATE_SUB(CURDATE(), INTERVAL 1 DAY), '08:00:00', '08:18:00', 'Mưa lớn ngập đường Nguyễn Văn Cừ', 'Đã duyệt', 2, NOW()),
(6, 'Đăng ký tăng ca',    DATE_SUB(CURDATE(), INTERVAL 2 DAY), '17:30:00', '19:30:00', 'Kiểm thử hồi quy trước khi bàn giao bản phát hành', 'Đã duyệt', 2, NOW()),
(7, 'Giải trình đi muộn', DATE_SUB(CURDATE(), INTERVAL 1 DAY), '08:00:00', '08:32:00', 'Ngủ dậy muộn do quên đặt báo thức', 'Từ chối', 2, NOW());

/* 8.13 Đánh giá KPI các kỳ */
INSERT INTO danh_gia_kpi (id_nv, id_nguoi_danh_gia, ky_danh_gia, diem_kpi, nhan_xet) VALUES
(2, 1, '2026-Q3', 95.0, 'Quản lý phòng Kỹ thuật tốt, đảm bảo tiến độ tất cả các dự án trọng điểm'),
(3, 2, '2026-Q3', 92.5, 'Thực hiện chấm công, đối soát công và quản lý hồ sơ nhân sự rất chính xác'),
(4, 2, '2026-Q3', 91.0, 'Tính lương đúng hạn, cẩn thận trong việc đối chiếu bảo hiểm và phụ cấp'),
(5, 2, '2026-Q3', 88.5, 'Code sạch, xử lý tốt các yêu cầu phân quyền và tối ưu truy vấn MySQL'),
(6, 2, '2026-Q3', 86.0, 'Kiểm thử kỹ lưỡng, phát hiện sớm nhiều lỗi logic biên'),
(7, 2, '2026-Q3', 79.0, 'Đạt chỉ tiêu doanh số nhưng cần khắc phục tình trạng đi làm muộn'),
(8, 2, '2026-Q3', 84.0, 'Thực tập sinh tiếp thu nhanh, tích cực hỗ trợ nhóm phát triển giao diện');

/* 8.14 Nhật ký hoạt động mẫu */
INSERT INTO nhat_ky_hoat_dong (id_nguoi_dung, hanh_dong, doi_tuong, id_doi_tuong, chi_tiet, dia_chi_ip) VALUES
(1, 'UPDATE',  'cau_hinh_he_thong', 1, 'Cập nhật giờ vào chuẩn 08:00 và giờ ra chuẩn 17:00', '127.0.0.1'),
(3, 'CREATE',  'nhan_vien',         8, 'Thêm nhân viên mới Hoàng Thảo G kèm khởi tạo tài khoản đăng nhập', '127.0.0.1'),
(3, 'CHOT',    'chot_bang_cong',    1, 'Chốt bảng công tháng 10/2026', '127.0.0.1'),
(4, 'CREATE',  'bang_luong_thang',  NULL, 'Tính lương tự động tháng 10/2026 cho toàn bộ nhân viên', '127.0.0.1'),
(4, 'APPROVE', 'bang_luong_thang',  1, 'Duyệt phiếu lương tháng 10/2026', '127.0.0.1'),
(2, 'APPROVE', 'don_nghi_phep',     4, 'Duyệt đơn nghỉ ốm cho nhân viên Võ Thị Ngọc E', '127.0.0.1'),
(2, 'APPROVE', 'don_tu_khac',       4, 'Duyệt đơn giải trình đi muộn cho nhân viên Trần Thị B', '127.0.0.1');

-- ============================================================
-- 9. VIEW THỐNG KÊ DASHBOARD & CẢNH BÁO HỢP ĐỒNG SẮP HẾT HẠN
-- ============================================================

CREATE VIEW vw_thong_ke_tong_quan AS
SELECT
    (SELECT COUNT(*) FROM nhan_vien WHERE trang_thai_lam_viec <> 'Nghỉ việc') AS tong_nhan_vien,
    (SELECT COUNT(*) FROM bang_cham_cong_ngay WHERE ngay = CURDATE() AND gio_vao IS NOT NULL) AS cham_cong_hom_nay,
    (SELECT COALESCE(SUM(thuc_linh),0) FROM bang_luong_thang WHERE thang = MONTH(CURDATE()) AND nam = YEAR(CURDATE())) AS quy_luong_thang_nay,
    (SELECT COUNT(*) FROM don_nghi_phep WHERE trang_thai = 'Chờ duyệt') AS don_phep_cho_duyet;

CREATE VIEW vw_hop_dong_sap_het_han AS
SELECT hd.ma_hd, nv.ma_nv, nv.ho_ten, hd.ngay_ket_thuc,
       DATEDIFF(hd.ngay_ket_thuc, CURDATE()) AS so_ngay_con_lai
FROM hop_dong_lao_dong hd
JOIN nhan_vien nv ON nv.id = hd.id_nv
WHERE hd.ngay_ket_thuc IS NOT NULL
  AND hd.ngay_ket_thuc >= CURDATE()
  AND hd.ngay_ket_thuc <= DATE_ADD(CURDATE(), INTERVAL 30 DAY);