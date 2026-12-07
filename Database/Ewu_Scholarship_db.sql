DROP DATABASE IF EXISTS ewu_scholarship_db;
CREATE DATABASE ewu_scholarship_db;
USE ewu_scholarship_db;

CREATE TABLE STUDENT (
    student_id INT AUTO_INCREMENT PRIMARY KEY,
    student_code VARCHAR(20) NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    department VARCHAR(50) NOT NULL,
    batch VARCHAR(20) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE SEMESTER_RECORD (
    record_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    semester_code VARCHAR(20) NOT NULL,
    cgpa DECIMAL(3,2) NOT NULL,
    completed_credits DECIMAL(5,1) NOT NULL,
    academic_status VARCHAR(20) NOT NULL DEFAULT 'REGULAR',
    CONSTRAINT chk_cgpa CHECK (cgpa >= 0.00 AND cgpa <= 4.00),
    CONSTRAINT chk_credits CHECK (completed_credits >= 0.0),
    CONSTRAINT chk_acad_status CHECK (academic_status IN ('REGULAR', 'PROBATION', 'SUSPENDED')),
    CONSTRAINT uq_student_semester UNIQUE (student_id, semester_code),
    CONSTRAINT fk_sem_student FOREIGN KEY (student_id)
        REFERENCES STUDENT(student_id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE SCHOLARSHIP_SCHEME (
    scheme_id INT AUTO_INCREMENT PRIMARY KEY,
    scheme_name VARCHAR(120) NOT NULL UNIQUE,
    min_cgpa DECIMAL(3,2) NOT NULL,
    min_credits DECIMAL(5,1) NOT NULL,
    waiver_percentage DECIMAL(5,2) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT chk_min_cgpa CHECK (min_cgpa >= 0.00 AND min_cgpa <= 4.00),
    CONSTRAINT chk_min_credits CHECK (min_credits >= 0.0),
    CONSTRAINT chk_waiver_pct CHECK (waiver_percentage > 0.00 AND waiver_percentage <= 100.00),
    CONSTRAINT chk_is_active CHECK (is_active IN (0, 1))
);

CREATE TABLE USER_ACCOUNT (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL,
    student_id INT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT chk_user_role CHECK (role IN ('ADMIN', 'OFFICER', 'STUDENT')),
    CONSTRAINT uq_user_student UNIQUE (student_id),
    CONSTRAINT fk_user_student FOREIGN KEY (student_id)
        REFERENCES STUDENT(student_id)
        ON DELETE SET NULL ON UPDATE CASCADE
);

CREATE TABLE APPLICATION (
    application_id INT AUTO_INCREMENT PRIMARY KEY,
    student_id INT NOT NULL,
    scheme_id INT NOT NULL,
    record_id INT NOT NULL,
    apply_date DATE NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    remarks VARCHAR(255) NULL,
    CONSTRAINT chk_app_status CHECK (status IN ('PENDING', 'APPROVED', 'REJECTED')),
    CONSTRAINT fk_app_student FOREIGN KEY (student_id)
        REFERENCES STUDENT(student_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_app_scheme FOREIGN KEY (scheme_id)
        REFERENCES SCHOLARSHIP_SCHEME(scheme_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_app_record FOREIGN KEY (record_id)
        REFERENCES SEMESTER_RECORD(record_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
);

CREATE TABLE WAIVER_GRANT (
    grant_id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL UNIQUE,
    tuition_fee DECIMAL(10,2) NOT NULL,
    waiver_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_payable DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    grant_status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    granted_date DATE NULL,
    CONSTRAINT chk_tuition_fee CHECK (tuition_fee > 0.00),
    CONSTRAINT chk_waiver_amt CHECK (waiver_amount >= 0.00),
    CONSTRAINT chk_net_payable CHECK (net_payable >= 0.00),
    CONSTRAINT chk_grant_status CHECK (grant_status IN ('PENDING', 'GRANTED', 'CANCELLED')),
    CONSTRAINT fk_grant_app FOREIGN KEY (application_id)
        REFERENCES APPLICATION(application_id)
        ON DELETE CASCADE ON UPDATE CASCADE
);

DELIMITER $$

CREATE TRIGGER trg_before_application_insert
BEFORE INSERT ON APPLICATION
FOR EACH ROW
BEGIN
    DECLARE v_cgpa DECIMAL(3,2);
    DECLARE v_credits DECIMAL(5,1);
    DECLARE v_acad_status VARCHAR(20);
    DECLARE v_sem_code VARCHAR(20);
    DECLARE v_min_cgpa DECIMAL(3,2);
    DECLARE v_min_credits DECIMAL(5,1);
    DECLARE v_is_active TINYINT(1);
    DECLARE v_dup_count INT DEFAULT 0;

    SELECT cgpa, completed_credits, academic_status, semester_code
    INTO v_cgpa, v_credits, v_acad_status, v_sem_code
    FROM SEMESTER_RECORD
    WHERE record_id = NEW.record_id AND student_id = NEW.student_id;

    IF v_cgpa IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Invalid semester record for this student.';
    END IF;

    IF v_acad_status = 'SUSPENDED' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Suspended students cannot apply for scholarships or waivers.';
    END IF;

    SELECT min_cgpa, min_credits, is_active
    INTO v_min_cgpa, v_min_credits, v_is_active
    FROM SCHOLARSHIP_SCHEME
    WHERE scheme_id = NEW.scheme_id;

    IF v_is_active = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Selected scholarship scheme is currently inactive.';
    END IF;

    IF v_cgpa < v_min_cgpa OR v_credits < v_min_credits THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Student does not meet minimum CGPA or completed credit requirement.';
    END IF;

    SELECT COUNT(*)
    INTO v_dup_count
    FROM APPLICATION a
    JOIN SEMESTER_RECORD sr ON a.record_id = sr.record_id
    WHERE a.student_id = NEW.student_id
      AND a.scheme_id = NEW.scheme_id
      AND sr.semester_code = v_sem_code
      AND a.status <> 'REJECTED';

    IF v_dup_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Duplicate application: already applied for this scheme in this semester.';
    END IF;
END$$

CREATE TRIGGER trg_before_grant_insert
BEFORE INSERT ON WAIVER_GRANT
FOR EACH ROW
BEGIN
    DECLARE v_app_status VARCHAR(20);
    DECLARE v_waiver_pct DECIMAL(5,2);

    SELECT a.status, s.waiver_percentage
    INTO v_app_status, v_waiver_pct
    FROM APPLICATION a
    JOIN SCHOLARSHIP_SCHEME s ON a.scheme_id = s.scheme_id
    WHERE a.application_id = NEW.application_id;

    IF v_app_status IS NULL THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Referenced application does not exist.';
    END IF;

    IF v_app_status <> 'APPROVED' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cannot grant waiver unless the application is APPROVED.';
    END IF;

    IF NEW.waiver_amount = 0.00 AND NEW.net_payable = 0.00 THEN
        SET NEW.waiver_amount = ROUND(NEW.tuition_fee * (v_waiver_pct / 100.00), 2);
        SET NEW.net_payable = ROUND(NEW.tuition_fee - NEW.waiver_amount, 2);
    END IF;

    IF NEW.net_payable < 0.00 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Net payable amount cannot be negative.';
    END IF;
END$$

CREATE PROCEDURE sp_process_waiver_grant(
    IN p_application_id INT,
    IN p_tuition_fee DECIMAL(10,2),
    IN p_granted_date DATE
)
BEGIN
    DECLARE v_waiver_pct DECIMAL(5,2);
    DECLARE v_waiver_amt DECIMAL(10,2);
    DECLARE v_net_pay DECIMAL(10,2);

    UPDATE APPLICATION
    SET status = 'APPROVED',
        remarks = 'Approved and processed via waiver grant procedure'
    WHERE application_id = p_application_id;

    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Application ID not found.';
    END IF;

    SELECT s.waiver_percentage
    INTO v_waiver_pct
    FROM APPLICATION a
    JOIN SCHOLARSHIP_SCHEME s ON a.scheme_id = s.scheme_id
    WHERE a.application_id = p_application_id;

    SET v_waiver_amt = ROUND(p_tuition_fee * (v_waiver_pct / 100.00), 2);
    SET v_net_pay = ROUND(p_tuition_fee - v_waiver_amt, 2);

    INSERT INTO WAIVER_GRANT (
        application_id, tuition_fee, waiver_amount, net_payable, grant_status, granted_date
    )
    VALUES (
        p_application_id, p_tuition_fee, v_waiver_amt, v_net_pay, 'GRANTED', p_granted_date
    )
    ON DUPLICATE KEY UPDATE
        tuition_fee = p_tuition_fee,
        waiver_amount = v_waiver_amt,
        net_payable = v_net_pay,
        grant_status = 'GRANTED',
        granted_date = p_granted_date;
END$$

DELIMITER ;

INSERT INTO STUDENT (student_code, full_name, department, batch, email) VALUES
('2023-1-60-011', 'Tanvir Ahmed', 'CSE', '2023-1', 'tanvir.cse@ewubd.edu'),
('2023-1-60-024', 'Nusrat Jahan', 'CSE', '2023-1', 'nusrat.cse@ewubd.edu'),
('2022-3-10-008', 'Rafiul Islam', 'BBA', '2022-3', 'rafiul.bba@ewubd.edu'),
('2023-2-20-019', 'Mahia Rahman', 'ECE', '2023-2', 'mahia.ece@ewubd.edu'),
('2022-2-60-045', 'Sabbir Hossain', 'CSE', '2022-2', 'sabbir.cse@ewubd.edu'),
('2023-3-40-012', 'Farhana Akter', 'ENG', '2023-3', 'farhana.eng@ewubd.edu');

INSERT INTO SEMESTER_RECORD (student_id, semester_code, cgpa, completed_credits, academic_status) VALUES
(1, 'Fall2026', 3.85, 66.0, 'REGULAR'),
(2, 'Fall2026', 3.62, 54.0, 'REGULAR'),
(3, 'Fall2026', 3.45, 72.0, 'REGULAR'),
(4, 'Fall2026', 3.78, 45.0, 'REGULAR'),
(5, 'Fall2026', 3.10, 84.0, 'PROBATION'),
(6, 'Fall2026', 3.91, 36.0, 'REGULAR');

INSERT INTO SCHOLARSHIP_SCHEME (scheme_name, min_cgpa, min_credits, waiver_percentage, is_active) VALUES
('Merit Top-Tier Waiver', 3.80, 30.0, 50.00, 1),
('Academic Excellence Grant', 3.50, 24.0, 25.00, 1),
('Need-Based Financial Aid', 3.00, 15.0, 40.00, 1),
('Dean Honors Support', 3.70, 45.0, 35.00, 1),
('Legacy Alumni Grant', 3.40, 30.0, 20.00, 0);

INSERT INTO USER_ACCOUNT (username, password_hash, role, student_id, is_active) VALUES
('admin', SHA2('Admin@123', 256), 'ADMIN', NULL, 1),
('officer1', SHA2('Officer@123', 256), 'OFFICER', NULL, 1),
('tanvir', SHA2('Student@123', 256), 'STUDENT', 1, 1),
('nusrat', SHA2('Student@123', 256), 'STUDENT', 2, 1),
('rafiul', SHA2('Student@123', 256), 'STUDENT', 3, 1),
('mahia', SHA2('Student@123', 256), 'STUDENT', 4, 1);

INSERT INTO APPLICATION (student_id, scheme_id, record_id, apply_date, status, remarks) VALUES
(1, 1, 1, '2026-10-05', 'PENDING', 'CGPA 3.85 submitted'),
(2, 2, 2, '2026-10-06', 'PENDING', 'CGPA 3.62 submitted'),
(3, 3, 3, '2026-10-07', 'PENDING', 'Financial Aid Request'),
(4, 4, 4, '2026-10-08', 'PENDING', 'Dean Honors Request'),
(1, 2, 1, '2026-10-09', 'PENDING', 'Secondary Merit check'),
(2, 3, 2, '2026-10-10', 'PENDING', 'Financial Aid check'),
(4, 2, 4, '2026-10-11', 'PENDING', 'Academic Grant check'),
(1, 4, 1, '2026-10-12', 'PENDING', 'Dean Honors check'),
(4, 3, 4, '2026-10-13', 'PENDING', 'Need-based Aid check'),
(1, 3, 1, '2026-10-14', 'PENDING', 'Additional Aid check');

CALL sp_process_waiver_grant(1, 55000.00, '2026-10-20');
CALL sp_process_waiver_grant(2, 52000.00, '2026-10-20');
CALL sp_process_waiver_grant(3, 50000.00, '2026-10-21');
CALL sp_process_waiver_grant(4, 48000.00, '2026-10-21');