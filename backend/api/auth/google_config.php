<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/site_config.php';

return [
    'client_id' => kcs_config_env('GOOGLE_OAUTH_CLIENT_ID'),
    'client_secret' => kcs_config_env('GOOGLE_OAUTH_CLIENT_SECRET'),
    'redirect_uri' => kcs_config_env(
        'GOOGLE_OAUTH_REDIRECT_URI',
        kcs_public_url('/backend/api/auth/google_callback.php')
    ),
];
