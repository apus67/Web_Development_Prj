<?php
function upgradeDuplicates(PDO $db): void {
    $q=$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_reports' AND COLUMN_NAME='recurrence_of_incident_id'");
    if(!$q->fetchColumn())$db->exec('ALTER TABLE incident_reports ADD recurrence_of_incident_id INT NULL');
    $q=$db->query("SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='incident_reports' AND COLUMN_NAME='recurrence_of_incident_id' AND REFERENCED_TABLE_NAME='incidents'");
    if(!$q->fetchColumn())$db->exec('ALTER TABLE incident_reports ADD CONSTRAINT report_recurrence_fk FOREIGN KEY (recurrence_of_incident_id) REFERENCES incidents(id)');
    $db->exec(file_get_contents(dirname(__DIR__).'/database/duplicates.sql'));
}

