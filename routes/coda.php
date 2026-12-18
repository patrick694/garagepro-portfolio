<?php
/** routes/coda.php — CODA bank-import routes */

// Instellingen
$router->get('/api/v1/coda/settings',        'CodaController@getSettings');
$router->get('/api/v1/coda/export',          'CodaController@export');
$router->put('/api/v1/coda/settings',        'CodaController@updateSettings');

// Import & statistieken
$router->post('/api/v1/coda/import',         'CodaController@import');
$router->get('/api/v1/coda/stats',           'CodaController@stats');

// Bestanden
$router->get('/api/v1/coda/files',           'CodaController@files');
$router->get('/api/v1/coda/files/{id}',      'CodaController@fileDetail');
$router->get('/api/v1/coda/files/{id}/download', 'CodaController@downloadFile');
$router->delete('/api/v1/coda/files/{id}',   'CodaController@deleteFile');

// Transacties
$router->get('/api/v1/coda/transactions',                        'CodaController@transactions');
$router->get('/api/v1/coda/transactions/unreconciled',           'CodaController@unreconciled');
$router->get('/api/v1/coda/statements/{id}/transactions',        'CodaController@statementTransactions');
$router->post('/api/v1/coda/transactions/{id}/match',            'CodaController@match');
$router->post('/api/v1/coda/transactions/{id}/unmatch',          'CodaController@unmatch');

// Vereffening (reconciliation)
$router->post('/api/v1/coda/statements/{id}/reconcile',          'CodaController@reconcile');
$router->post('/api/v1/coda/statements/{id}/unreconcile',        'CodaController@unreconcile');
