<?php

/** @var \GaragePro\Core\Router $router */
/** routes/vehicles.php */

$router->get('/api/v1/vehicles', 'VehicleController@index');
$router->get('/api/v1/vehicles/search', 'VehicleController@search');
$router->post('/api/v1/vehicles', 'VehicleController@store');
$router->get('/api/v1/vehicles/{id}', 'VehicleController@show');
$router->put('/api/v1/vehicles/{id}', 'VehicleController@update');
$router->patch('/api/v1/vehicles/{id}', 'VehicleController@update'); // PATCH-alias van PUT
$router->delete('/api/v1/vehicles/{id}', 'VehicleController@destroy');
$router->get('/api/v1/replacement-vehicles', 'ReplacementVehicleController@index');
$router->post('/api/v1/replacement-vehicles', 'ReplacementVehicleController@store');
$router->get('/api/v1/replacement-vehicles/{id}', 'ReplacementVehicleController@show');
$router->put('/api/v1/replacement-vehicles/{id}', 'ReplacementVehicleController@update');
$router->delete('/api/v1/replacement-vehicles/{id}', 'ReplacementVehicleController@destroy');
