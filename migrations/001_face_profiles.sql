CREATE TABLE IF NOT EXISTS presensi_face_profiles (
  employee_id INT(11) NOT NULL PRIMARY KEY,
  descriptors MEDIUMTEXT NOT NULL,
  model_version VARCHAR(50) NOT NULL DEFAULT 'face-api.js-0.22.2',
  consent_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  CONSTRAINT presensi_face_employee FOREIGN KEY (employee_id) REFERENCES pegawai(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS presensi_face_audit (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NULL,
  event VARCHAR(30) NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB;
