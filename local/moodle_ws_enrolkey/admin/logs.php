<?php
require_once(__DIR__ . '/../../config.php');
require_login();
$context = context_system::instance();
require_capability('local/moodle_ws_enrolkey:viewlogs', $context);

$PAGE->set_url(new moodle_url('/local/moodle_ws_enrolkey/admin/logs.php'));
$PAGE->set_context($context);
$PAGE->set_title(get_string('pluginname', 'local_moodle_ws_enrolkey') . ' - Logs');
$PAGE->set_heading(get_string('pluginname', 'local_moodle_ws_enrolkey') . ' - Logs');

echo $OUTPUT->header();

global $DB, $PAGE, $OUTPUT;
$limit = optional_param('limit', 50, PARAM_INT);
$offset = optional_param('offset', 0, PARAM_INT);

$records = $DB->get_records('local_mwse_enrol_log', null, 'timecreated DESC', '*', $offset, $limit);

echo html_writer::tag('h2', get_string('enrol_logs_heading', 'local_moodle_ws_enrolkey'));

$table = new html_table();
$table->head = [get_string('id', 'local_moodle_ws_enrolkey'), get_string('userid', 'local_moodle_ws_enrolkey'), get_string('courseid', 'local_moodle_ws_enrolkey'), get_string('instanceid', 'local_moodle_ws_enrolkey'), get_string('enrol_key_hash','local_moodle_ws_enrolkey'), get_string('ip','local_moodle_ws_enrolkey'), get_string('timecreated','local_moodle_ws_enrolkey'), get_string('status','local_moodle_ws_enrolkey'), get_string('message','local_moodle_ws_enrolkey')];

foreach ($records as $r) {
    $row = [];
    $row[] = $r->id;
    $row[] = $r->userid;
    $row[] = $r->courseid;
    $row[] = $r->instanceid;
    $row[] = $r->enrol_key_hash;
    $row[] = $r->ip;
    $row[] = userdate($r->timecreated);
    $row[] = $r->status;
    $row[] = s($r->message);
    $table->data[] = $row;
}

echo html_writer::table($table);

echo $OUTPUT->footer();
