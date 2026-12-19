<?php
function upgradeRepairReview(PDO $db): void {
    $db->exec("SET time_zone='+07:00'");
    $status=$db->query("SHOW COLUMNS FROM incidents LIKE 'status'")->fetch();
    if (!str_contains($status['Type'],"'CLOSED'"))
        $db->exec("ALTER TABLE incidents MODIFY status ENUM('PENDING_ASSIGNMENT','ASSIGNED','IN_PROGRESS','RESOLVED','CLOSED') NOT NULL DEFAULT 'PENDING_ASSIGNMENT'");
    if ($db->query("SHOW COLUMNS FROM histories LIKE 'actor_id'")->fetch()['Null']==='NO')
        $db->exec("ALTER TABLE histories MODIFY actor_id INT NULL");
    if (!$db->query("SHOW COLUMNS FROM incidents LIKE 'review_due_at'")->fetch())
        $db->exec("ALTER TABLE incidents ADD COLUMN review_due_at DATETIME NULL");
    if (!$db->query("SHOW COLUMNS FROM incidents LIKE 'needs_review'")->fetch())
        $db->exec("ALTER TABLE incidents ADD COLUMN needs_review BOOLEAN NOT NULL DEFAULT 0");
    if (!$db->query("SHOW COLUMNS FROM incidents LIKE 'reopen_count'")->fetch())
        $db->exec("ALTER TABLE incidents ADD COLUMN reopen_count INT UNSIGNED NOT NULL DEFAULT 0");
    if (!$db->query("SHOW COLUMNS FROM incident_resolutions LIKE 'rating'")->fetch())
        $db->exec("ALTER TABLE incident_resolutions ADD COLUMN rating TINYINT UNSIGNED NULL CHECK (rating BETWEEN 1 AND 5)");
    if (!$db->query("SHOW COLUMNS FROM incident_resolutions LIKE 'reopen_reason'")->fetch())
        $db->exec("ALTER TABLE incident_resolutions ADD COLUMN reopen_reason TEXT NULL");
    if (!$db->query("SHOW COLUMNS FROM media LIKE 'feedback_resolution_id'")->fetch())
        $db->exec("ALTER TABLE media ADD COLUMN feedback_resolution_id INT NULL");
    if (!$db->query("SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='media' AND COLUMN_NAME='feedback_resolution_id' AND REFERENCED_TABLE_NAME='incident_resolutions'")->fetch())
        $db->exec("ALTER TABLE media ADD FOREIGN KEY(feedback_resolution_id) REFERENCES incident_resolutions(id)");
    // Give existing repairs a full review period from upgrade, without resetting it on reruns.
    $db->exec("UPDATE incidents SET review_due_at=DATE_ADD(NOW(),INTERVAL ".Services\RepairReview::DAYS." DAY),updated_at=updated_at
        WHERE status='RESOLVED' AND needs_review=0 AND review_due_at IS NULL");
}
