<?php
defined('MOODLE_INTERNAL') || die();

function local_advancedanalytics_extend_navigation(global_navigation $navigation) {
    // Only show this link to administrators.
    if (is_siteadmin()) {
        $node = $navigation->add(
            get_string('debugworkspace', 'local_advancedanalytics'),
            new moodle_url('/local/advancedanalytics/index.php'),
            navigation_node::TYPE_CUSTOM,
            null,
            'advancedanalytics_debug',
            new pix_icon('i/report', '')
        );
    }
}