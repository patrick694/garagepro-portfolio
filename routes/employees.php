<?php

/** @var \GaragePro\Core\Router $router */
/** routes/employees.php */

$router->get('/api/v1/employees', 'EmployeeController@index');
$router->get('/api/v1/employees/search', 'EmployeeController@search');
$router->post('/api/v1/employees', 'EmployeeController@store');
$router->get('/api/v1/employees/{id}', 'EmployeeController@show');
$router->put('/api/v1/employees/{id}', 'EmployeeController@update');
$router->patch('/api/v1/employees/{id}', 'EmployeeController@update'); // PATCH-alias van PUT
$router->delete('/api/v1/employees/{id}', 'EmployeeController@destroy');
$router->get('/api/v1/time-entries', 'TimeEntryController@index');
$router->post('/api/v1/time-entries', 'TimeEntryController@store');
$router->get('/api/v1/time-entries/{id}', 'TimeEntryController@show');
$router->put('/api/v1/time-entries/{id}', 'TimeEntryController@update');
$router->patch('/api/v1/time-entries/{id}', 'TimeEntryController@update'); // PATCH-alias van PUT
$router->delete('/api/v1/time-entries/{id}', 'TimeEntryController@destroy');
$router->get('/api/v1/planning', 'PlanningController@index');
$router->post('/api/v1/planning', 'PlanningController@store');
$router->get('/api/v1/planning/{id}', 'PlanningController@show');
$router->put('/api/v1/planning/{id}', 'PlanningController@update');
$router->delete('/api/v1/planning/{id}', 'PlanningController@destroy');
$router->get('/api/v1/public/booking/slots', 'BookingController@slots');
$router->post('/api/v1/public/booking', 'BookingController@create');
$router->get('/api/v1/bookings', 'BookingController@index');
$router->put('/api/v1/bookings/{id}', 'BookingController@update');
