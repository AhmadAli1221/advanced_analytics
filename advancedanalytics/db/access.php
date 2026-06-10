<?php
defined('MOODLE_INTERNAL') || die();

$capabilities = [
    // Changed from local_advancedanalytics:viewall to local/advancedanalytics:viewall
    'local/advancedanalytics:viewall' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'manager' => CAP_ALLOW,
            'editingteacher' => CAP_PREVENT,
            'student' => CAP_PREVENT,
        ]
    ],

    // Changed from local_advancedanalytics:viewdepartment to local/advancedanalytics:viewdepartment
    'local/advancedanalytics:viewdepartment' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'editingteacher' => CAP_ALLOW,
            'student' => CAP_PREVENT,
        ]
    ],

    // Changed from local_advancedanalytics:viewown to local/advancedanalytics:viewown
    'local/advancedanalytics:viewown' => [
        'captype' => 'read',
        'contextlevel' => CONTEXT_USER,
        'archetypes' => [
            'student' => CAP_ALLOW,
            'user' => CAP_ALLOW,
        ]
    ],
];