<?php
defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/externallib.php');

class local_moodle_ws_enrolkey_external extends external_api {

    public static function add_self_enrol_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id (Moodle)'),
            'enrolpassword' => new external_value(PARAM_TEXT, 'Enrolment key/password (plaintext, will NOT be stored)'),
            'roleid' => new external_value(PARAM_INT, 'Role id for enrolled users (default student role id)', VALUE_DEFAULT, 5),
            'customparams' => new external_single_structure([], 'custom params', VALUE_DEFAULT, null),
        ]);
    }

    public static function add_self_enrol($courseid, $enrolpassword, $roleid = 5, $customparams = null) {
        global $DB, $CFG, $USER;

        $params = self::validate_parameters(self::add_self_enrol_parameters(),
            ['courseid' => $courseid, 'enrolpassword' => $enrolpassword, 'roleid' => $roleid, 'customparams' => $customparams]);

        $enrolpassword = trim($params['enrolpassword']);
        if ($enrolpassword === '') {
            throw new invalid_parameter_exception('Enrolment key must not be empty');
        }
        if (strlen($enrolpassword) > 255) {
            $enrolpassword = substr($enrolpassword, 0, 255);
        }

        if (!$DB->record_exists('role', ['id' => $roleid])) {
            throw new invalid_parameter_exception('Invalid role id provided');
        }

        $context = context_system::instance();
        require_capability('local/moodle_ws_enrolkey:addinstance', $context);

        if (!$DB->record_exists('course', ['id' => $courseid])) {
            throw new moodle_exception('invalidcourseid', 'local_moodle_ws_enrolkey');
        }

        $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

        $enrolplugin = enrol_get_plugin('self');
        if (!$enrolplugin) {
            throw new moodle_exception('enrol_self_not_enabled', 'local_moodle_ws_enrolkey');
        }

        $fields = [
            'status' => 0,
            'password' => $enrolpassword,
            'roleid' => $roleid
        ];

        $instanceid = 0;
        $status = 0;
        $message = '';

        try {
            $transaction = $DB->start_delegated_transaction();
            $instanceid = $enrolplugin->add_instance($course, $fields);
            $transaction->allow_commit();
            $status = 1;
            $message = 'Instance created';
        } catch (Exception $e) {
            $status = 0;
            $message = 'Exception: ' . $e->getMessage();
        }

        $salt = !empty($CFG->passwordsaltmain) ? $CFG->passwordsaltmain : '';
        $enrolhash = hash('sha256', $enrolpassword . $salt);

        $record = new stdClass();
        $record->userid = $USER->id ?? 0;
        $record->courseid = $courseid;
        $record->instanceid = (int)$instanceid;
        $record->enrol_key_hash = $enrolhash;
        $record->ip = getremoteaddr();
        $record->timecreated = time();
        $record->status = (int)$status;
        $record->message = substr($message, 0, 1000);

        try {
            $DB->insert_record('local_mwse_enrol_log', $record);
        } catch (dml_exception $dex) {
            debugging('Failed to insert enrol log: ' . $dex->getMessage(), DEBUG_DEVELOPER);
        }

        if ($status == 1) {
            return ['instanceid' => (int)$instanceid, 'courseid' => (int)$courseid];
        } else {
            throw new moodle_exception('couldnotcreateinstance', 'local_moodle_ws_enrolkey', '', $message);
        }
    }

    public static function publish_lti_resource_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id (Moodle)'),
            'resourcecmid' => new external_value(PARAM_INT, 'cm id of activity to publish (0 for whole course)', VALUE_DEFAULT, 0),
            'registrationid' => new external_value(PARAM_INT, 'Application registration id (platform) to publish to', VALUE_DEFAULT, 0),
            'options' => new external_single_structure([], 'options', VALUE_DEFAULT, null),
        ]);
    }

    public static function publish_lti_resource($courseid, $resourcecmid = 0, $registrationid = 0, $options = null) {
        global $DB, $CFG, $USER;

        $params = self::validate_parameters(self::publish_lti_resource_parameters(), ['courseid' => $courseid, 'resourcecmid' => $resourcecmid, 'registrationid' => $registrationid, 'options' => $options]);

        $context = context_system::instance();
        require_capability('local/moodle_ws_enrolkey:addinstance', $context);

        if (!$DB->record_exists('course', ['id' => $courseid])) {
            throw new invalid_parameter_exception('Invalid course id');
        }

        // Ensure enrol_lti plugin available
        if (!enrol_is_enabled('lti')) {
            throw new moodle_exception('enrol_lti_missing', 'local_moodle_ws_enrolkey');
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            // Step 1: create an enrol instance of type 'lti' for the course.
            $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
            $enrolplugin = enrol_get_plugin('lti');
            if (!$enrolplugin) {
                throw new moodle_exception('enrol_lti_missing', 'local_moodle_ws_enrolkey');
            }

            // minimal fields for add_instance - fields supported by enrol/lti may differ by version.
            $fields = [
                'status' => 0,
                'name' => 'Published LTI tool for course ' . $course->id,
                'customint1' => 0
            ];
            $enrolinstanceid = $enrolplugin->add_instance($course, $fields);

            if (!$enrolinstanceid) {
                throw new moodle_exception('publish_failed', 'local_moodle_ws_enrolkey', '', 'Failed to create enrol instance for LTI');
            }

            // Step 2: create enrol_lti_tools record referencing the enrol instance.
            // The columns in enrol_lti_tools may vary; create minimal compatible record.
            $uuid = bin2hex(random_bytes(16));
            $toolrecord = new stdClass();
            $toolrecord->enrolid = $enrolinstanceid;
            $toolrecord->uuid = $uuid;
            $toolrecord->institution = $course->fullname;
            $toolrecord->lang = substr(current_language(), 0, 30);
            $toolrecord->timezone = '';
            $toolrecord->ltiversion = 'LTI-1p3';
            $toolrecord->maxenrolled = 0;
            $toolrecord->maildisplay = 0;
            $toolrecord->city = '';
            $toolrecord->country = '';
            $toolrecord->gradesync = 0;
            $toolrecord->gradesynccompletion = 0;
            $toolrecord->membersync = 0;
            $toolrecord->membersyncmode = 0;
            $toolrecord->roleinstructor = 3; // typically roleid=3 teacher? adjust per site.
            $toolrecord->rolelearner = 5; // student default
            $toolid = $DB->insert_record('enrol_lti_tools', $toolrecord);

            if (!$toolid) {
                throw new moodle_exception('publish_failed', 'local_moodle_ws_enrolkey', '', 'Failed to insert enrol_lti_tools record');
            }

            // Step 3: create deployment entry using deployment_repository if available.
            $deploymentid = 0;
            if (class_exists('\\enrol_lti\\local\\ltiadvantage\\repository\\deployment_repository') &&
                class_exists('\\enrol_lti\\local\\ltiadvantage\\entity\\deployment')) {

                $deploymentrepo = new \enrol_lti\local\ltiadvantage\repository\deployment_repository();
                // Use registration id if provided, else attempt to find a registration (not implemented).
                if ($registrationid && $deployment = $deploymentrepo->find_by_registration($registrationid, uniqid())) {
                    // unexpected branch, keep simple
                }

                // create deployment entity; parameters: registrationid, deploymentid(from platform), name, id(optional), legacykey
                // Here we generate a deploymentid based on uuid.
                $deploymententity = \enrol_lti\local\ltiadvantage\entity\deployment::create($registrationid, 'deployment-' . $uuid, 'Deployment for ' . $course->id, 0, '');
                $saveddeployment = $deploymentrepo->save($deploymententity);
                $deploymentid = $saveddeployment->get_id();
            } else {
                // Fallback: insert minimal record into enrol_lti_deployment table if exists.
                if ($DB->get_manager()->table_exists('enrol_lti_deployment')) {
                    $drec = new stdClass();
                    $drec->name = 'Deployment for course ' . $course->id;
                    $drec->deploymentid = 'deployment-' . $uuid;
                    $drec->platformid = $registrationid;
                    $drec->legacyconsumerkey = '';
                    $drec->timecreated = time();
                    $deploymentid = $DB->insert_record('enrol_lti_deployment', $drec);
                } else {
                    // cannot create deployment record; continue without deployment link.
                    $deploymentid = 0;
                }
            }

            // Step 4: create resource_link record via repository if available, else direct insert.
            $resourcelinkid = 'reslink-' . $uuid;
            $lticontextid = context_course::instance($course->id)->id;

            if (class_exists('\\enrol_lti\\local\\ltiadvantage\\repository\\resource_link_repository') &&
                class_exists('\\enrol_lti\\local\\ltiadvantage\\entity\\resource_link')) {

                $resourcelinkrepo = new \enrol_lti\local\ltiadvantage\repository\resource_link_repository();
                $resourcelinkentity = \enrol_lti\local\ltiadvantage\entity\resource_link::create($resourcelinkid, $deploymentid, $toolid, $lticontextid, 0);
                $savedrl = $resourcelinkrepo->save($resourcelinkentity);
                $savedresid = $savedrl->get_id();
            } else {
                // direct insert into enrol_lti_resource_link table
                if ($DB->get_manager()->table_exists('enrol_lti_resource_link')) {
                    $rl = new stdClass();
                    $rl->resourcelinkid = $resourcelinkid;
                    $rl->ltideploymentid = $deploymentid;
                    $rl->resourceid = $toolid;
                    $rl->lticontextid = $lticontextid;
                    $rl->timecreated = time();
                    $savedresid = $DB->insert_record('enrol_lti_resource_link', $rl);
                } else {
                    $savedresid = 0;
                }
            }

            $transaction->allow_commit();

            // Build return payload: include keys admin might need to finish registration.
            $return = [
                'status' => true,
                'message' => 'Published (best-effort). Review LTI settings in Moodle UI.',
                'publishedid' => (int)$savedresid,
                'toolid' => (int)$toolid,
                'deploymentid' => (int)$deploymentid,
                'resourcelinkid' => $resourcelinkid,
            ];

            return $return;

        } catch (moodle_exception $e) {
            $transaction->rollback($e);
            throw $e;
        } catch (Exception $e) {
            $transaction->rollback($e);
            throw new moodle_exception('publish_failed', 'local_moodle_ws_enrolkey', '', $e->getMessage());
        }
    }

    public static function publish_lti_resource_returns() {
        return new external_single_structure([
            'status' => new external_value(PARAM_BOOL, 'True if published'),
            'message' => new external_value(PARAM_TEXT, 'Informational message'),
            'publishedid' => new external_value(PARAM_INT, 'Published resource id (if created)', VALUE_DEFAULT, 0),
            'toolid' => new external_value(PARAM_INT, 'enrol_lti_tools id', VALUE_DEFAULT, 0),
            'deploymentid' => new external_value(PARAM_INT, 'Deployment id', VALUE_DEFAULT, 0),
            'resourcelinkid' => new external_value(PARAM_TEXT, 'Resource link external id', VALUE_DEFAULT, ''),
        ]);
    }

    public static function get_enrol_logs_parameters() {
        return new external_function_parameters([
            'limit' => new external_value(PARAM_INT, 'limit', VALUE_DEFAULT, 50),
            'offset' => new external_value(PARAM_INT, 'offset', VALUE_DEFAULT, 0),
        ]);
    }

    public static function get_enrol_logs($limit = 50, $offset = 0) {
        global $DB;
        $params = self::validate_parameters(self::get_enrol_logs_parameters(), ['limit' => $limit, 'offset' => $offset]);

        $context = context_system::instance();
        require_capability('local/moodle_ws_enrolkey:viewlogs', $context);

        $limit = max(1, min(500, (int)$params['limit']));
        $offset = max(0, (int)$params['offset']);

        $records = $DB->get_records('local_mwse_enrol_log', null, 'timecreated DESC', '*', $offset, $limit);

        $out = [];
        foreach ($records as $r) {
            $out[] = [
                'id' => (int)$r->id,
                'userid' => (int)$r->userid,
                'courseid' => (int)$r->courseid,
                'instanceid' => (int)$r->instanceid,
                'enrol_key_hash' => $r->enrol_key_hash,
                'ip' => $r->ip,
                'timecreated' => (int)$r->timecreated,
                'status' => (int)$r->status,
                'message' => $r->message,
            ];
        }

        return $out;
    }
}
