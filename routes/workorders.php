<?php

/** @var \GaragePro\Core\Router $router */
/** routes/workorders.php */

$router->get('/api/v1/workorders', 'WorkorderController@index');
$router->get('/api/v1/workorders/search', 'WorkorderController@search');
$router->post('/api/v1/workorders', 'WorkorderController@store');
$router->get('/api/v1/workorders/{id}', 'WorkorderController@show');
$router->put('/api/v1/workorders/{id}', 'WorkorderController@update');
$router->patch('/api/v1/workorders/{id}', 'WorkorderController@update'); // PATCH-alias van PUT
$router->delete('/api/v1/workorders/{id}', 'WorkorderController@destroy');
$router->post('/api/v1/workorders/{id}/change-status', 'WorkorderController@changeStatus');
$router->patch('/api/v1/workorders/{id}/status', 'WorkorderController@changeStatus'); // PATCH-alias
$router->get('/api/v1/workorders/{id}/available-statuses', 'WorkorderController@getAvailableStatuses');
$router->get('/api/v1/workorders/{id}/status-history', 'WorkorderController@getStatusHistory');
$router->get('/api/v1/workorders/{id}/closure-checklist', 'WorkorderController@closureChecklist');
$router->post('/api/v1/workorders/{id}/deliver', 'WorkorderController@deliver');
$router->post('/api/v1/workorders/{id}/notify-ready', 'WorkorderController@notifyReady');
$router->get('/api/v1/workorders/{id}/payment-link', 'WorkorderController@paymentLink');
$router->post('/api/v1/workorders/{id}/inspection', 'WorkorderController@inspection');
$router->get('/api/v1/workorders/{id}/inspection/photos/{filename}', 'WorkorderController@inspectionPhoto');
$router->get('/api/v1/workorder-lines', 'WorkorderLineController@index');
$router->post('/api/v1/workorder-lines', 'WorkorderLineController@store');
$router->put('/api/v1/workorder-lines/{id}', 'WorkorderLineController@update');
$router->delete('/api/v1/workorder-lines/{id}', 'WorkorderLineController@destroy');
$router->post('/api/v1/workorder-lines/{id}/from-stock', 'WorkorderLineController@fromStock');
// Vaste segmenten vóór {id}, anders schaduwt {id} summary/sync-all.
$router->get('/api/v1/workorder-costs/summary', 'WorkorderCostController@summary');
$router->post('/api/v1/workorder-costs/sync-all', 'WorkorderCostController@syncAll');
$router->get('/api/v1/workorder-costs/{id}', 'WorkorderCostController@cost');
$router->post('/api/v1/workorder-costs/{id}/sync-time', 'WorkorderCostController@syncTime');
$router->get('/api/v1/workorder-revisions/by-workorder/{workorder_id}', 'WorkorderRevisionController@getByWorkorder');
$router->get('/api/v1/workorder-revisions', 'WorkorderRevisionController@index');
$router->post('/api/v1/workorder-revisions', 'WorkorderRevisionController@store');
$router->get('/api/v1/workorder-revisions/{id}', 'WorkorderRevisionController@show');
$router->put('/api/v1/workorder-revisions/{id}', 'WorkorderRevisionController@update');
$router->delete('/api/v1/workorder-revisions/{id}', 'WorkorderRevisionController@destroy');
$router->post('/api/v1/workorder-revisions/{id}/approve', 'WorkorderRevisionController@approve');
$router->post('/api/v1/workorder-revisions/{id}/reject', 'WorkorderRevisionController@reject');
