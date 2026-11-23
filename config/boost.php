<?php

return [
    /*
    | Browser log forwarding can be enabled temporarily with
    | BOOST_BROWSER_LOGS_WATCHER=true when debugging the UI.
    */
    'browser_logs_watcher' => env('BOOST_BROWSER_LOGS_WATCHER', false),

    /* Keep error reporting available when the watcher is enabled. */
    'browser_log_levels' => explode(',', env('BOOST_BROWSER_LOG_LEVELS', 'error')),
];
