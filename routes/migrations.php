<?php

/**
 * Migration routes — admin only
 */

declare(strict_types=1);

/** @var \GaragePro\Core\Router $router */

$router->get('/api/v1/migrations/status', 'MigrationController@status');
$router->post('/api/v1/migrations/run', 'MigrationController@run');
$router->post('/api/v1/migrations/mark-all', 'MigrationController@markAll');
