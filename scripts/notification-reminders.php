<?php
if (PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/app/bootstrap.php';
Services\Notifications::reminders();
echo "Notification reminders checked.\n";
