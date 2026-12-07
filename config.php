<?php
/**
 * Dashboard settings. Values can also be set as environment variables.
 */
return [
    // "cups" = real CUPS server, "demo" = simulated printers, "auto" = CUPS if lpstat exists
    'backend'        => getenv('PRINT_BACKEND') ?: 'auto',

    // Change this before using the dashboard on a real network!
    'admin_password' => getenv('ADMIN_PASSWORD') ?: 'admin123',

    'allowed_types'  => ['pdf', 'txt', 'png', 'jpg', 'jpeg', 'ps'],
    'max_upload_mb'  => 20,
    'max_copies'     => 50,

    // Where demo mode keeps its simulated printers and jobs
    'demo_state'     => __DIR__ . '/data/demo_state.json',
    'timezone'       => 'Asia/Dhaka',
];
