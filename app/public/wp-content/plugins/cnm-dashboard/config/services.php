<?php
/**
 * Core Service Providers Registration
 */

return [
    'providers' => [
        \CNM\Dashboard\Services\DatabaseServiceProvider::class,
        \CNM\Dashboard\Services\RouteServiceProvider::class,
        \CNM\Dashboard\Services\DashboardServiceProvider::class,
    ],
];
