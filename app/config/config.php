<?php
/**
 * General application settings.
 */
return [
    'app_name'      => 'SR Prints Management System',
    'business_name' => 'SR Prints',
    'timezone'      => 'Asia/Manila',
    // Off by default. Enable locally with the environment variable APP_DEBUG=1
    // (or true/on/yes). Never enable it on a deployed instance.
    'debug'         => (bool) filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'session_name'  => 'srprints_session',
];
