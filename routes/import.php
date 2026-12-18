<?php

/** @var \GaragePro\Core\Router $router */
/** routes/import.php — Factuur import routes (PDF/XML/LEGACY Excel) */

// Upload & single-file parse
$router->post('/api/v1/import/upload', 'ImportController@upload');
$router->post('/api/v1/import/parse-file', 'ImportController@parseFile');

// Incoming directory beheer & batch-parse
$router->get('/api/v1/import/incoming', 'ImportIncomingController@incoming');
$router->get('/api/v1/import/backup-files', 'ImportIncomingController@backupFiles');
$router->post('/api/v1/import/batch-parse', 'ImportIncomingController@batchParse');

// LEGACY Excel imports
$router->post('/api/v1/import/legacy-invoices', 'ImportLegacyController@legacyInvoices');
$router->post('/api/v1/import/legacy-incoming', 'ImportLegacyController@legacyIncoming');
