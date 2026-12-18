<?php

/** @var \GaragePro\Core\Router $router */
/** routes/fleet.php */

$router->get('/api/v1/fleet', 'FleetController@index');
$router->post('/api/v1/fleet', 'FleetController@store');
$router->get('/api/v1/fleet/{id}', 'FleetController@show');
$router->put('/api/v1/fleet/{id}', 'FleetController@update');
$router->delete('/api/v1/fleet/{id}', 'FleetController@destroy');
$router->get('/api/v1/car-hotel', 'CarHotelController@index');
$router->post('/api/v1/car-hotel', 'CarHotelController@store');
$router->get('/api/v1/car-hotel/{id}', 'CarHotelController@show');
$router->put('/api/v1/car-hotel/{id}', 'CarHotelController@update');
$router->delete('/api/v1/car-hotel/{id}', 'CarHotelController@destroy');
$router->get('/api/v1/contracts', 'ContractController@index');
$router->get('/api/v1/contracts/search', 'ContractController@search');
$router->post('/api/v1/contracts', 'ContractController@store');
$router->get('/api/v1/contracts/{id}', 'ContractController@show');
$router->put('/api/v1/contracts/{id}', 'ContractController@update');
$router->delete('/api/v1/contracts/{id}', 'ContractController@destroy');
$router->get('/api/v1/cashbook', 'CashbookController@index');
$router->post('/api/v1/cashbook', 'CashbookController@store');
$router->get('/api/v1/cashbook/{id}', 'CashbookController@show');
$router->put('/api/v1/cashbook/{id}', 'CashbookController@update');
$router->delete('/api/v1/cashbook/{id}', 'CashbookController@destroy');
$router->get('/api/v1/garage-register', 'GarageRegisterController@index');
$router->post('/api/v1/garage-register', 'GarageRegisterController@store');
$router->get('/api/v1/garage-register/export', 'GarageRegisterController@export');
$router->get('/api/v1/garage-register/{id}', 'GarageRegisterController@show');
$router->put('/api/v1/garage-register/{id}', 'GarageRegisterController@update');
$router->delete('/api/v1/garage-register/{id}', 'GarageRegisterController@destroy');
$router->patch('/api/v1/garage-register/{id}/lock', 'GarageRegisterController@lock');
$router->get('/api/v1/garage-register/{id}/audit', 'GarageRegisterController@getAudit');
$router->post('/api/v1/garage-register/{id}/correction', 'GarageRegisterController@correction');
