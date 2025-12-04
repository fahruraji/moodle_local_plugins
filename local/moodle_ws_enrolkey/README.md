# Moodle local_moodle_ws_enrolkey plugin (v1.3)

This plugin exposes webservice functions:
- `local_moodle_ws_enrolkey_add_self_enrol`
- `local_moodle_ws_publish_lti_resource` — best-effort automatic publisher that will try to create enrol instance, enrol_lti_tools record, deployment and resource_link using repositories when available.
- `local_moodle_ws_get_enrol_logs` — read enrol log entries via webservice (admin only).

v1.3 notes:
- publish_lti_resource attempts to use enrol plugin 'lti' to create an enrol instance and then attempts to create the necessary enrol_lti tables entries. Because internal APIs vary across Moodle minor versions, this function uses repositories when available and falls back to cautious direct DB inserts. After running it, always review the published resource in Moodle UI and adjust settings (security, deployment details, keys).
- If you want fully automated publishing tailored to your minor Moodle release, provide the enrol/lti classes or exact Moodle minor version and I will adapt the implementation.
