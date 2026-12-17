<?php
/** routes/users.php */

// ── Bedrijfsinstellingen ──────────────────────────────────────────────────────
$router->get('/api/v1/settings',       'SettingsController@get');
$router->put('/api/v1/settings',       'SettingsController@update');

// ── Gebruikers & backup ───────────────────────────────────────────────────────
$router->get('/api/v1/users',          'UserController@index');
$router->post('/api/v1/users',         'UserController@store');
$router->get('/api/v1/users/{id}',     'UserController@show');
$router->put('/api/v1/users/{id}',     'UserController@update');
$router->delete('/api/v1/users/{id}',  'UserController@destroy');
$router->get('/api/v1/backup',          'BackupController@export');
$router->post('/api/v1/restore',        'BackupController@restore');
$router->get('/api/v1/backup/history',  'BackupController@history');
