<?php
/** routes/customers.php */
$router->get('/api/v1/customers',                  'CustomerController@index');
$router->get('/api/v1/customers/search',           'CustomerController@search');
$router->post('/api/v1/customers',                 'CustomerController@store');
$router->get('/api/v1/customers/{id}',             'CustomerController@show');
$router->put('/api/v1/customers/{id}',             'CustomerController@update');
$router->patch('/api/v1/customers/{id}', 'CustomerController@update'); // PATCH-alias van PUT
$router->delete('/api/v1/customers/{id}',          'CustomerController@destroy');
$router->post('/api/v1/customers/{id}/gdpr-erase', 'CustomerController@gdprErase');
$router->get('/api/v1/customers/{id}/gdpr-export', 'CustomerController@gdprExport');
