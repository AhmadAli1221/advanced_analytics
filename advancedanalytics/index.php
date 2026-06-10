<?php
require_once(__DIR__ . '/../../config.php');

// 1. SETUP PAGE & SECURITY
require_login();
$context = context_system::instance();

// 2. REAL RBAC (ROLE-BASED ACCESS CONTROL) EVALUATION
// We check capabilities from highest tier to lowest to determine what they see.
$is_admin   = has_capability('local/advancedanalytics:viewall', $context);
$is_manager = has_capability('local/advancedanalytics:viewdepartment', $context);
$is_learner = has_capability('local/advancedanalytics:viewown', $context);

// If they have none of these, kick them out.
if (!$is_admin && !$is_manager && !$is_learner) {
    throw new \moodle_exception('nopermissions', 'error', '', 'access analytics dashboard');
}

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/advancedanalytics/index.php'));
$PAGE->set_title(get_string('debugworkspace', 'local_advancedanalytics'));
$PAGE->set_heading('Analytics Debug Workspace');

// 3. TIME-TRAVEL FILTERING (The Time Machine)
// Default to 30 days if no filter is selected.
$timerange = optional_param('timerange', 30, PARAM_INT);
$timeend = time();
$timestart = $timeend - ($timerange * DAYSECS);

// 4. DATA EXTRACTION LOGIC (Adapting to the User's Role)
$nodepartmentstring = get_string('nodepartment', 'local_advancedanalytics');
$userdept = $USER->department;
$userid = $USER->id;

// Initialize variables to prevent undefined errors
$totalusers = $activeusers = $totalenrollments = $totalcompletions = 0;
$departments = $tracking_enabled = $tracking_disabled = [];

if ($is_admin) {
    $rolemode = "Global Executive (Admin)";
    
    // DOMAIN 1: USERS (Global)
    $totalusers  = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1');
    $activeusers = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1 AND lastaccess >= ?', [$timestart]);
    $dept_sql = "SELECT COALESCE(NULLIF(department, ''), ?) AS dept_name, COUNT(id) AS user_count
                 FROM {user} WHERE deleted = 0 AND confirmed = 1 GROUP BY COALESCE(NULLIF(department, ''), ?) ORDER BY user_count DESC";
    $departments = $DB->get_records_sql($dept_sql, [$nodepartmentstring, $nodepartmentstring]);

    // DOMAIN 2: COURSES (Global Time-Isolated)
    $totalenrollments = $DB->count_records_select('user_enrolments', 'status = 0');
    // Count completions that happened within our time frame
    $totalcompletions = $DB->count_records_select('course_completions', 'timecompleted >= ? AND timecompleted <= ?', [$timestart, $timeend]);
    
    // Courses created BEFORE the end of our time window
    $tracking_enabled  = $DB->get_records_select('course', 'enablecompletion = 1 AND timecreated <= ?', [$timeend], 'fullname ASC', 'id, fullname');
    $tracking_disabled = $DB->get_records_select('course', 'enablecompletion = 0 AND timecreated <= ?', [$timeend], 'fullname ASC', 'id, fullname');

} elseif ($is_manager) {
    $rolemode = "Department Manager (" . ($userdept ?: 'Unassigned') . ")";
    
    // DOMAIN 1: USERS (Filtered to Manager's Department)
    // Fallback: If manager has no department, they see nobody.
    $dept_param = $userdept ?: 'INVALID_DEPT'; 
    $totalusers  = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1 AND department = ?', [$dept_param]);
    $activeusers = $DB->count_records_select('user', 'deleted = 0 AND confirmed = 1 AND department = ? AND lastaccess >= ?', [$dept_param, $timestart]);
    $dept_sql = "SELECT COALESCE(NULLIF(department, ''), ?) AS dept_name, COUNT(id) AS user_count
                 FROM {user} WHERE deleted = 0 AND confirmed = 1 AND department = ? GROUP BY COALESCE(NULLIF(department, ''), ?)";
    $departments = $DB->get_records_sql($dept_sql, [$nodepartmentstring, $dept_param, $nodepartmentstring]);

    // DOMAIN 2: COURSES (Filtered by Department Users)
    $enrol_sql = "SELECT COUNT(ue.id) FROM {user_enrolments} ue JOIN {user} u ON ue.userid = u.id WHERE ue.status = 0 AND u.department = ?";
    $totalenrollments = $DB->count_records_sql($enrol_sql, [$dept_param]);
    
    $comp_sql = "SELECT COUNT(cc.id) FROM {course_completions} cc JOIN {user} u ON cc.userid = u.id 
                 WHERE cc.timecompleted >= ? AND cc.timecompleted <= ? AND u.department = ?";
    $totalcompletions = $DB->count_records_sql($comp_sql, [$timestart, $timeend, $dept_param]);

} else {
    $rolemode = "Learner (Personal View)";
    // DOMAIN 1: Single User
    $totalusers = 1;
    $activeusers = ($USER->lastaccess >= $timestart) ? 1 : 0;
    
    // DOMAIN 2: Single User Courses
    $totalenrollments = $DB->count_records('user_enrolments', ['userid' => $userid, 'status' => 0]);
    $totalcompletions = $DB->count_records_select('course_completions', 'userid = ? AND timecompleted >= ? AND timecompleted <= ?', [$userid, $timestart, $timeend]);
}


// 5. RENDER THE UI
echo $OUTPUT->header();

// Render Time-Travel Control Bar
echo html_writer::start_div('card p-3 mb-4 bg-light');
echo html_writer::tag('h5', 'Time-Travel Filter & Active Context');
echo html_writer::tag('p', "<strong>Active RBAC Resolution:</strong> " . html_writer::tag('span', $rolemode, ['class' => 'badge badge-info text-dark']));

echo html_writer::start_tag('form', ['method' => 'get', 'action' => new moodle_url('/local/advancedanalytics/index.php')]);
echo html_writer::start_tag('select', ['name' => 'timerange', 'class' => 'custom-select w-auto mr-2', 'onchange' => 'this.form.submit()']);
$options = [7 => 'Last 7 Days', 30 => 'Last 30 Days', 90 => 'Last 90 Days', 365 => 'Last Year', 3650 => 'All Time'];
foreach ($options as $val => $label) {
    $selected = ($timerange == $val) ? 'selected="selected"' : '';
    echo "<option value=\"$val\" $selected>$label</option>";
}
echo html_writer::end_tag('select');
echo html_writer::end_tag('form');
echo html_writer::end_div();


// --- RENDER DOMAIN 1: USERS ---
echo html_writer::tag('h3', 'Domain 1: User & Department Demographics', ['class' => 'mt-4 border-bottom pb-2']);
$kpitable1 = new html_table();
$kpitable1->head = ['Target Population Scope', "Active Pool (Within Range)"];
$kpitable1->data = [[$totalusers, $activeusers]];
echo html_writer::table($kpitable1);

if ($is_admin || $is_manager) {
    $depttable = new html_table();
    $depttable->head = ['Department Name', 'User Count'];
    $depttable->data = [];
    foreach ($departments as $dept) {
        $name = ($dept->dept_name == $nodepartmentstring) ? html_writer::tag('strong', $dept->dept_name, ['class' => 'text-danger']) : $dept->dept_name;
        $depttable->data[] = [$name, $dept->user_count];
    }
    echo html_writer::table($depttable);
}


// --- RENDER DOMAIN 2: COURSE COMPLETIONS ---
echo html_writer::tag('h3', 'Domain 2: Course Completions (Time Isolated)', ['class' => 'mt-5 border-bottom pb-2']);
$kpitable2 = new html_table();
$kpitable2->head = ['Total Active Enrollments', 'Completions (Within Range)', 'Raw Conversion Rate'];
$conversion = ($totalenrollments > 0) ? round(($totalcompletions / $totalenrollments) * 100, 1) . '%' : '0%';
$kpitable2->data = [[$totalenrollments, $totalcompletions, $conversion]];
echo html_writer::table($kpitable2);

// Only show the system-wide tracking health to admins
if ($is_admin) {
    echo html_writer::start_div('row mt-4');
    
    // Tracking Enabled Column
    echo html_writer::start_div('col-md-6');
    echo html_writer::tag('h5', 'Tracking Enabled (Working)', ['class' => 'text-success']);
    $enabled_list = html_writer::start_tag('ul');
    foreach ($tracking_enabled as $course) { $enabled_list .= html_writer::tag('li', $course->fullname); }
    $enabled_list .= html_writer::end_tag('ul');
    echo $enabled_list ?: '<p>No courses found.</p>';
    echo html_writer::end_div();

    // Tracking Disabled Column
    echo html_writer::start_div('col-md-6');
    echo html_writer::tag('h5', 'Tracking Disabled (Breaking Analytics)', ['class' => 'text-danger']);
    $disabled_list = html_writer::start_tag('ul');
    foreach ($tracking_disabled as $course) { $disabled_list .= html_writer::tag('li', $course->fullname); }
    $disabled_list .= html_writer::end_tag('ul');
    echo $disabled_list ?: '<p>No courses found.</p>';
    echo html_writer::end_div();
    
    echo html_writer::end_div();
}

// --- RENDER DOMAIN 3: HYBRID COURSE SCORES (LIVE EVALUATION FEED) ---
echo html_writer::tag('h3', 'Domain 3: Hybrid Course Scores (Live Feed)', ['class' => 'mt-5 border-bottom pb-2']);

// 1. Determine Scope based on Role (RBAC)
$d3_params = [];
if ($is_admin) {
    // Admin sees all enrollments globally
    $d3_where = "ue.status = 0";
} elseif ($is_manager) {
    // Manager sees only their department
    $d3_where = "ue.status = 0 AND u.department = :dept";
    $d3_params['dept'] = $dept_param;
} else {
    // Learner sees only their own
    $d3_where = "ue.status = 0 AND u.id = :userid";
    $d3_params['userid'] = $userid;
}

// 2. Fetch Active Enrollments
// LIMIT 50 is critical here! Live grade math for 10k users will crash the database.
$sql_enrolled_courses = "
    SELECT ue.id as uniqueid, u.id as learnerid, u.firstname, u.lastname, c.id as courseid, c.fullname, c.enablecompletion
    FROM {course} c
    JOIN {enrol} e ON e.courseid = c.id
    JOIN {user_enrolments} ue ON ue.enrolid = e.id
    JOIN {user} u ON ue.userid = u.id
    WHERE $d3_where
    ORDER BY ue.timecreated DESC
";
$live_enrollments = $DB->get_records_sql($sql_enrolled_courses, $d3_params, 0, 50);

// 3. Prepare the Output Table
$scoretable = new html_table();
// We added 'Learner' to the table head
$scoretable->head = ['Learner', 'Course Name', 'Evaluation Mode', 'Calculated Score / Progress', 'Status Badge'];
$scoretable->data = [];

foreach ($live_enrollments as $enrolment) {
    $mode = '';
    $score_display = '';
    $badge = '';

    // Step A: Check for a Final Grade
    $grade_sql = "
        SELECT gg.finalgrade, gi.grademax 
        FROM {grade_items} gi 
        JOIN {grade_grades} gg ON gg.itemid = gi.id 
        WHERE gi.courseid = ? AND gi.itemtype = 'course' AND gg.userid = ?
    ";
    $final_grade = $DB->get_record_sql($grade_sql, [$enrolment->courseid, $enrolment->learnerid]);

    // Step B: Check for Activity Completion Progress
    $progress_sql = "
        SELECT 
            COUNT(cm.id) as total_activities,
            SUM(CASE WHEN cmc.completionstate IN (1,2) THEN 1 ELSE 0 END) as completed_activities
        FROM {course_modules} cm
        LEFT JOIN {course_modules_completion} cmc ON cmc.coursemoduleid = cm.id AND cmc.userid = ?
        WHERE cm.course = ? AND cm.completion > 0
    ";
    $progress = $DB->get_record_sql($progress_sql, [$enrolment->learnerid, $enrolment->courseid]);

    // Step C: The Hybrid Logic Engine
    if ($final_grade && !is_null($final_grade->finalgrade)) {
        $mode = 'Gradebook';
        $percentage = round(($final_grade->finalgrade / $final_grade->grademax) * 100, 1);
        $score_display = $percentage . '% (' . round($final_grade->finalgrade, 1) . '/' . round($final_grade->grademax, 1) . ')';
        
        $badge = ($percentage >= 50) 
            ? html_writer::tag('span', 'Passed [Graded]', ['class' => 'badge badge-success']) 
            : html_writer::tag('span', 'Failing [Graded]', ['class' => 'badge badge-danger']);
            
    } elseif ($enrolment->enablecompletion == 1 && $progress->total_activities > 0) {
        $mode = 'Activity Progress';
        $completion_percentage = round(($progress->completed_activities / $progress->total_activities) * 100, 1);
        $score_display = $completion_percentage . '% (' . $progress->completed_activities . '/' . $progress->total_activities . ' Activities)';
        
        if ($completion_percentage == 100) {
            $badge = html_writer::tag('span', 'Completed (No Grade)', ['class' => 'badge badge-primary']);
        } else {
            $badge = html_writer::tag('span', 'In-Progress', ['class' => 'badge badge-info']);
        }
    } else {
        $mode = 'None';
        $score_display = 'N/A';
        $badge = html_writer::tag('span', 'Non-Graded / Untracked', ['class' => 'badge badge-secondary']);
    }

    // Format Learner Name
    $learner_name = $enrolment->firstname . ' ' . $enrolment->lastname;
    if (!$is_admin && !$is_manager) {
         $learner_name = "You"; // Make it friendly if a student looks at it
    }

    $scoretable->data[] = [$learner_name, $enrolment->fullname, $mode, $score_display, $badge];
}

if (empty($scoretable->data)) {
    echo html_writer::tag('p', 'No active course enrollments found in this context.', ['class' => 'alert alert-warning']);
} else {
    echo html_writer::table($scoretable);
    // Add a warning note for Admins so they know why it caps at 50
    if ($is_admin || $is_manager) {
        echo html_writer::tag('small', '* Showing the 50 most recent active enrollments to prevent live-calculation server overload.', ['class' => 'text-muted']);
    }
}


// --- RENDER DOMAIN 4: QUIZ PERFORMANCE ---
echo html_writer::tag('h3', 'Domain 4: Recent Quiz Activity (Time Filtered)', ['class' => 'mt-5 border-bottom pb-2']);

// 1. Setup RBAC Contexts for the Quiz Query
$quiz_params = ['timestart1' => $timestart, 'timeend' => $timeend, 'timestart2' => $timestart];

// Notice we now use :timestart1 and :timestart2
$quiz_where = "(qa.timefinish >= :timestart1 AND qa.timefinish <= :timeend) OR (qa.state = 'inprogress' AND qa.timemodified >= :timestart2)";

if ($is_admin) {
    // Admin sees all recent attempts globally
} elseif ($is_manager) {
    // Manager only sees attempts from their department
    $quiz_where .= " AND u.department = :dept";
    $quiz_params['dept'] = $dept_param; 
} else {
    // Learner strictly sees their own attempts
    $quiz_where .= " AND u.id = :userid";
    $quiz_params['userid'] = $userid;
}

// 2. The Heavy-Lifting SQL
$quiz_sql = "
    SELECT qa.id, u.firstname, u.lastname, q.name AS quizname, c.fullname AS coursename, 
           qa.state, qa.sumgrades, q.sumgrades AS maxgrade, qa.timefinish, qa.timemodified
    FROM {quiz_attempts} qa
    JOIN {quiz} q ON qa.quiz = q.id
    JOIN {course} c ON q.course = c.id
    JOIN {user} u ON qa.userid = u.id
    WHERE $quiz_where
    ORDER BY COALESCE(NULLIF(qa.timefinish, 0), qa.timemodified) DESC
";

// Limit to 50 records so the debug workspace doesn't crash on a massive production site
$recent_attempts = $DB->get_records_sql($quiz_sql, $quiz_params, 0, 50);

// 3. Prepare Output Table
$quiztable = new html_table();
$quiztable->head = ['Learner', 'Quiz Name', 'Parent Course', 'Attempt Status', 'Score', 'Timestamp'];
$quiztable->data = [];

foreach ($recent_attempts as $attempt) {
    // Formatting the Learner Name
    $learner_name = $attempt->firstname . ' ' . $attempt->lastname;
    
    // Formatting the Status Badge
    switch ($attempt->state) {
        case 'finished':
            $status_badge = html_writer::tag('span', 'Finished', ['class' => 'badge badge-success']);
            break;
        case 'inprogress':
            $status_badge = html_writer::tag('span', 'In Progress', ['class' => 'badge badge-info']);
            break;
        case 'abandoned':
            $status_badge = html_writer::tag('span', 'Abandoned', ['class' => 'badge badge-warning text-dark']);
            break;
        case 'overdue':
            $status_badge = html_writer::tag('span', 'Overdue', ['class' => 'badge badge-danger']);
            break;
        default:
            $status_badge = html_writer::tag('span', $attempt->state, ['class' => 'badge badge-secondary']);
    }

    // Formatting the Score
    if ($attempt->state == 'finished' && !is_null($attempt->sumgrades)) {
        $score = round($attempt->sumgrades, 2) . ' / ' . round($attempt->maxgrade, 2);
    } else {
        $score = 'N/A';
    }

    // Formatting Timestamp
    $display_time = userdate($attempt->timefinish ?: $attempt->timemodified, get_string('strftimedatetimeshort', 'core_langconfig'));

    $quiztable->data[] = [
        $learner_name,
        $attempt->quizname,
        $attempt->coursename,
        $status_badge,
        $score,
        $display_time
    ];
}

if (empty($quiztable->data)) {
    echo html_writer::tag('p', 'No quiz activity found within this time range for the current scope.', ['class' => 'alert alert-info']);
} else {
    echo html_writer::table($quiztable);
    echo html_writer::tag('small', '* Showing up to 50 most recent attempts matching the filter constraints.', ['class' => 'text-muted']);
}

// --- RENDER DOMAIN 5: ACTIVE TIME SPENT (LIVE TRACKER) ---
echo html_writer::tag('h3', 'Domain 5: Active Time Spent Tracker', ['class' => 'mt-5 border-bottom pb-2']);

// 1. Fetch current stored time from our custom database table
// We use courseid 0 to represent "Site-wide / Dashboard" browsing time for this debug view
$tracked_course_id = 0; 
$record = $DB->get_record('local_adv_time_spent', ['userid' => $userid, 'courseid' => $tracked_course_id]);

$total_seconds = $record ? $record->timespent : 0;
$last_ping = $record ? userdate($record->lastping) : 'Never';

// Math to make it look pretty (Hours, Minutes, Seconds)
$hours = intdiv($total_seconds, 3600);
$minutes = intdiv($total_seconds % 3600, 60);
$seconds = $total_seconds % 60;

$formatted_time = sprintf('%02d Hours, %02d Minutes, %02d Seconds', $hours, $minutes, $seconds);


// 2. Render the UI
echo html_writer::start_div('row');
echo html_writer::start_div('col-md-6');

// The Live Stats Panel
echo html_writer::start_div('card p-3 shadow-sm');
echo html_writer::tag('h5', 'Current Tracking Context: Site-Wide');
echo html_writer::tag('p', '<strong>Tracker Status:</strong> <span id="tracker-status" class="badge badge-success">Active</span>');
echo html_writer::tag('p', '<strong>Last Ping Received:</strong> ' . $last_ping);
echo html_writer::tag('p', '<strong>Total Formatted Time:</strong> ' . $formatted_time);

// This is the specific ID our JavaScript will update every 10 seconds
echo html_writer::tag('h4', $total_seconds . ' seconds', [
    'id' => 'live-time-spent-display', 
    'class' => 'text-primary mt-3 font-weight-bold'
]);
echo html_writer::end_div();

echo html_writer::end_div(); // End col
echo html_writer::end_div(); // End row

// 3. INJECT THE JAVASCRIPT
// This tells Moodle to load your timespent.js AMD module and call the 'init' function, passing the course ID to track.
$PAGE->requires->js_call_amd('local_advancedanalytics/timespent', 'init', [$tracked_course_id]);


echo $OUTPUT->footer();