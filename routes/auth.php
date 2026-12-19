<?php

/** @var \GaragePro\Core\Router $router */
/** routes/auth.php */

$router->post('/api/v1/auth/login', 'AuthController@login');
$router->post('/api/v1/auth/register', 'AuthController@register');
$router->post('/api/v1/auth/refresh', 'AuthController@refresh');
$router->post('/api/v1/auth/logout', 'AuthController@logout');
$router->post('/api/v1/auth/change-password', 'AuthController@changePassword');
$router->get('/api/v1/auth/me', 'AuthController@me');
$router->post('/api/v1/auth/2fa/setup', 'TwoFactorController@setup');
$router->post('/api/v1/auth/2fa/enable', 'TwoFactorController@enable');
$router->post('/api/v1/auth/2fa/disable', 'TwoFactorController@disable');
$router->get('/api/v1/auth/2fa/status', 'TwoFactorController@status');
$router->post('/api/v1/auth/2fa/verify', 'TwoFactorController@verify');
$router->get('/api/v1/search', 'SearchController@search');
$router->get('/api/v1/search/quick', 'SearchController@quickSearch');
