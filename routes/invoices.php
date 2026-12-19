<?php

/** @var \GaragePro\Core\Router $router */
/** routes/invoices.php */

$router->get('/api/v1/invoices', 'InvoiceController@index');
$router->get('/api/v1/invoices/search', 'InvoiceController@search');
$router->post('/api/v1/invoices/from-workorder/{wo_id}', 'InvoiceController@createFromWorkOrder');
$router->post('/api/v1/invoices', 'InvoiceController@store');
$router->get('/api/v1/invoices/archive-export', 'InvoiceController@archiveExport');
$router->get('/api/v1/invoices/{id}', 'InvoiceController@show');
$router->put('/api/v1/invoices/{id}', 'InvoiceController@update');
$router->delete('/api/v1/invoices/{id}', 'InvoiceController@destroy');
$router->post('/api/v1/invoices/{id}/send', 'InvoiceController@sendEmail');
$router->get('/api/v1/invoices/{id}/pdf', 'InvoiceController@pdf');
$router->get('/api/v1/invoices/{id}/legal', 'InvoiceController@legal');
$router->post('/api/v1/invoices/{id}/credit-note', 'InvoiceController@creditNote');
$router->post('/api/v1/invoices/{id}/reverse-payment', 'InvoiceController@reversePayment');
$router->get('/api/v1/invoices/{id}/peppol-lookup', 'PeppolController@invoiceLookup');
$router->post('/api/v1/invoices/{id}/payment-link', 'PublicPaymentController@createLink');
$router->delete('/api/v1/invoices/{id}/payment-link', 'PublicPaymentController@revokeLink');
$router->get('/api/v1/public/payment/{token}', 'PublicPaymentController@show');
$router->post('/api/v1/public/payment', 'PublicPaymentController@show');
$router->get('/api/v1/invoice-lines', 'InvoiceLineController@index');
$router->post('/api/v1/invoice-lines', 'InvoiceLineController@store');
$router->put('/api/v1/invoice-lines/{id}', 'InvoiceLineController@update');
$router->delete('/api/v1/invoice-lines/{id}', 'InvoiceLineController@destroy');
