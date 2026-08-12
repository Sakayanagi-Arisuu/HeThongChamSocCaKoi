<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/site_config.php';

return [
    'app_id' => kcs_config_env('FACEBOOK_APP_ID'),
    'app_secret' => kcs_config_env('FACEBOOK_APP_SECRET'),
    'redirect_uri' => kcs_config_env(
        'FACEBOOK_REDIRECT_URI',
        kcs_public_url('/backend/api/auth/facebook_callback.php')
    ),
    'graph_version' => kcs_config_env('FACEBOOK_GRAPH_VERSION', 'v19.0'),
];
