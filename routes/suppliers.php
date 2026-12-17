<?php
/** routes/suppliers.php */
$router->get('/api/v1/suppliers',                              'SupplierController@index');
$router->get('/api/v1/suppliers/search',                       'SupplierController@search');
$router->get('/api/v1/suppliers/categories',                   'SupplierController@categories');
$router->post('/api/v1/suppliers',                             'SupplierController@store');
$router->get('/api/v1/suppliers/{id}',                         'SupplierController@show');
$router->put('/api/v1/suppliers/{id}',                         'SupplierController@update');
$router->delete('/api/v1/suppliers/{id}',                      'SupplierController@destroy');
$router->get('/api/v1/suppliers/{id}/credentials',             'SupplierController@getCredentials');
$router->put('/api/v1/suppliers/{id}/credentials',             'SupplierController@saveCredentials');
$router->get('/api/v1/suppliers/{id}/contacts',                'SupplierController@getContacts');
$router->post('/api/v1/suppliers/{id}/contacts',               'SupplierController@addContact');
$router->delete('/api/v1/suppliers/{id}/contacts/{contactId}', 'SupplierController@deleteContact');
$router->get('/api/v1/orders',                    'OrderController@index');
$router->post('/api/v1/orders',                   'OrderController@store');
$router->get('/api/v1/orders/{id}',               'OrderController@show');
$router->put('/api/v1/orders/{id}',               'OrderController@update');
$router->patch('/api/v1/orders/{id}/status',      'OrderController@updateStatus');
$router->get('/api/v1/orders/{id}/status-history','OrderController@statusHistory');
$router->delete('/api/v1/orders/{id}',            'OrderController@destroy');
$router->get('/api/v1/orders/{id}/items',         'OrderController@getItems');
$router->post('/api/v1/orders/{id}/items',        'OrderController@addItem');
$router->put('/api/v1/orders/{id}/items/{itemId}','OrderController@updateItem');
$router->delete('/api/v1/orders/{id}/items/{itemId}','OrderController@removeItem');
$router->post('/api/v1/orders/{id}/receive',      'OrderController@receiveItems');
$router->post('/api/v1/orders/from-workorder/{id}', 'OrderController@createFromWorkorder');
$router->post('/api/v1/webhooks/supplier/{supplierId}','WebhookController@handleSupplierWebhook');
