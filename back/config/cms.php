<?php

return [
    'management_snapshot' => env('CMS_MANAGEMENT_SNAPSHOT'),
    'admin' => [
        'name' => env('ADMIN_NAME', 'SafeTech Admin'),
        'email' => env('ADMIN_EMAIL', 'safetechgeorgia@gmail.com'),
        'password' => env('ADMIN_PASSWORD'),
    ],
];
