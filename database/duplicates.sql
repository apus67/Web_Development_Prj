CREATE TABLE IF NOT EXISTS report_confirmations (
 id INT AUTO_INCREMENT PRIMARY KEY,
 report_id INT NOT NULL,
 student_id INT NOT NULL,
 observed_at DATETIME NULL,
 relative_to_repair VARCHAR(6) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY confirmation_owner (report_id,student_id),
 FOREIGN KEY (report_id) REFERENCES incident_reports(id),
 FOREIGN KEY (student_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS report_embeddings (
 report_id INT PRIMARY KEY,
 model_version VARCHAR(190) NOT NULL,
 content_hash CHAR(64) NOT NULL,
 vector_json LONGTEXT NOT NULL,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (report_id) REFERENCES incident_reports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

