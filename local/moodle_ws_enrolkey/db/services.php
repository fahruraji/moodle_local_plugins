<?php
defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_moodle_ws_enrolkey_add_self_enrol' => [
        'classname'   => 'local_moodle_ws_enrolkey_external',
        'methodname'  => 'add_self_enrol',
        'classpath'   => 'local/moodle_ws_enrolkey/externallib.php',
        'description' => 'Add a self enrolment instance to a course and set enrolment key (secure, logs masked key hash).',
        'type'        => 'write',
        'ajax'        => false,
    ],
    'local_moodle_ws_publish_lti_resource' => [
        'classname'   => 'local_moodle_ws_enrolkey_external',
        'methodname'  => 'publish_lti_resource',
        'classpath'   => 'local/moodle_ws_enrolkey/externallib.php',
        'description' => 'Publish a course or activity as LTI resource (best-effort automatic).',
        'type'        => 'write',
        'ajax'        => false,
    ],
    'local_moodle_ws_get_enrol_logs' => [
        'classname'   => 'local_moodle_ws_enrolkey_external',
        'methodname'  => 'get_enrol_logs',
        'classpath'   => 'local/moodle_ws_enrolkey/externallib.php',
        'description' => 'Retrieve plugin enrol logs (admin/webservice)',
        'type'        => 'read',
        'ajax'        => false,
    ],
];

$services = [
    'Moodle WS enrol key service' => [
        'functions' => array_keys($functions),
        'restrictedusers' => 0,
        'enabled' => 1,
    ],
];
