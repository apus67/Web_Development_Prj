<?php
function upgradeGroupApproval(PDO $db):void {
    $type=$db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_reports' AND COLUMN_NAME='status'")->fetchColumn();
    if(!is_string($type))throw new RuntimeException('Missing incident_reports.status');
    if(!str_contains($type,"'DUPLICATE'"))$db->exec("ALTER TABLE incident_reports MODIFY status ENUM('PENDING','APPROVED','REJECTED','CANCELLED','DUPLICATE') NOT NULL DEFAULT 'PENDING'");
    $q=$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_reports' AND COLUMN_NAME='duplicate_of_report_id'");
    if(!$q->fetchColumn())$db->exec('ALTER TABLE incident_reports ADD duplicate_of_report_id INT NULL');
    $q=$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_reports' AND COLUMN_NAME='duplicate_of_report_id' AND REFERENCED_TABLE_NAME='incident_reports'");
    if(!$q->fetchColumn())$db->exec('ALTER TABLE incident_reports ADD CONSTRAINT grouped_report_parent_fk FOREIGN KEY (duplicate_of_report_id) REFERENCES incident_reports(id)');
}

