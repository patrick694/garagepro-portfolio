<?php

/** @var \GaragePro\Core\Router $router */
/** routes/stock.php */

$router->get('/api/v1/stock', 'StockController@index');
$router->get('/api/v1/stock/search', 'StockController@search');
$router->post('/api/v1/stock', 'StockController@store');
$router->get('/api/v1/stock/{id}', 'StockController@show');
$router->put('/api/v1/stock/{id}', 'StockController@update');
$router->patch('/api/v1/stock/{id}', 'StockController@update'); // PATCH-alias van PUT
$router->delete('/api/v1/stock/{id}', 'StockController@destroy');
