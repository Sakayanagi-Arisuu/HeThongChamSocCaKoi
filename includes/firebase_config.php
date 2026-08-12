<?php
declare(strict_types=1);

require_once __DIR__ . '/site_config.php';

$projectId = kcs_config_env('FIREBASE_PROJECT_ID', 'koicares-51016');

return [
    'project_id' => $projectId,
    'verify_ssl' => kcs_config_env('FIREBASE_VERIFY_SSL', '1') !== '0',
    'web' => [
        'apiKey' => kcs_config_env('FIREBASE_WEB_API_KEY'),
        'authDomain' => kcs_config_env('FIREBASE_AUTH_DOMAIN', $projectId . '.firebaseapp.com'),
        'projectId' => $projectId,
        'storageBucket' => kcs_config_env('FIREBASE_STORAGE_BUCKET', $projectId . '.firebasestorage.app'),
        'messagingSenderId' => kcs_config_env('FIREBASE_MESSAGING_SENDER_ID'),
        'appId' => kcs_config_env('FIREBASE_APP_ID'),
        'measurementId' => kcs_config_env('FIREBASE_MEASUREMENT_ID'),
    ],
];
