<?php
// Copy this file to config.local.php and adjust for your machine.
// Only the keys you set here override config.php.

return [
    'base_url' => '',     // '/agriplex/public' if served from http://localhost/agriplex/public
    'debug'    => true,

    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'agriplex',
        'user'     => 'root',
        'password' => '',
    ],
];
