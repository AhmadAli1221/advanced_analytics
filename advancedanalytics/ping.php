<?php
// Define AJAX script execution so Moodle doesn't load the UI headers/footers
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');

// 1. Core Security Checks
require_login();
require_sesskey(); // Crucial: Rejects requests that don't have a valid session token

// 2. Fetch the data sent by our JavaScript
$courseid = optional_param('courseid', 0, PARAM_INT);
$pinginterval = optional_param('pinginterval', 10, PARAM_INT); // How many seconds passed?

// Security: If the JS claims more than 5 minutes passed in a single ping, cap it to 10 seconds to prevent abuse
if ($pinginterval > 300) {
    $pinginterval = 10;
}

$userid = $USER->id;
$now = time();

// 3. Database Operations
// Check if this user already has a record for this specific course (or site-wide 0)
$record = $DB->get_record('local_adv_time_spent', ['userid' => $userid, 'courseid' => $courseid]);

if ($record) {
    // They exist. Add the new seconds to their total.
    $record->timespent += $pinginterval;
    $record->lastping = $now;
    $DB->update_record('local_adv_time_spent', $record);
} else {
    // First time tracking this user in this context. Create a new row.
    $record = new stdClass();
    $record->userid = $userid;
    $record->courseid = $courseid;
    $record->timespent = $pinginterval;
    $record->lastping = $now;
    $DB->insert_record('local_adv_time_spent', $record);
}

// 4. Return the new total so the browser can log it
echo json_encode(['status' => 'success', 'new_total' => $record->timespent]);
die();