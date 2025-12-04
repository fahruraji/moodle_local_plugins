<?php
namespace local_simdiklatwebhook\external;

defined('MOODLE_INTERNAL') || die();
require_once($CFG->libdir.'/externallib.php');

use external_api;
use external_function_parameters;
use external_value;
use external_multiple_structure;
use external_single_structure;

class push_progress extends external_api {

    public static function send_progress_parameters() {
        return new external_function_parameters([
            'events' => new external_multiple_structure(
                new external_single_structure([
                    'moodle_userid' => new external_value(PARAM_INT, 'User'),
                    'courseid'      => new external_value(PARAM_INT, 'Course'),
                    'event'         => new external_value(PARAM_TEXT,'Event'),
                    'grade'         => new external_value(PARAM_FLOAT,'Grade', VALUE_OPTIONAL),
                    'maxgrade'      => new external_value(PARAM_FLOAT,'Max grade', VALUE_OPTIONAL),
                ])
            )
        ]);
    }

    public static function send_progress($events) {
        global $CFG;

        $log = [
            'received_at'=> time(),
            'events'=>$events
        ];
        file_put_contents($CFG->dataroot.'/simdiklatwebhook.log',
            json_encode($log, JSON_PRETTY_PRINT)."\n", FILE_APPEND);

        return ['status'=>'ok', 'received'=>count($events)];
    }

    public static function send_progress_returns() {
        return new external_single_structure([
            'status'=> new external_value(PARAM_TEXT,'Status'),
            'received'=> new external_value(PARAM_INT,'Count'),
        ]);
    }
}
