<?php

declare(strict_types=1);

/**
 * Migration routes — admin only
 */

$router->get('/api/v1/migrations/status',   'MigrationController@status');
$router->post('/api/v1/migrations/run',     'MigrationController@run');
$router->post('/api/v1/migrations/mark-all','MigrationController@markAll');
