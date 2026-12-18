<?php

/** @var \GaragePro\Core\Router $router */
/** routes/reports.php */

// Financiële maandrapportage
// GET /api/v1/reports/monthly                              — JSON (laatste 12 maanden)
// GET /api/v1/reports/monthly?month=2&year=2026            — JSON (specifieke maand)
// GET /api/v1/reports/monthly?format=csv                   — CSV-download
// GET /api/v1/reports/monthly?month=2&year=2026&format=csv — CSV specifieke maand
$router->get('/api/v1/reports/monthly', 'ReportController@monthly');
$router->get('/api/v1/reports/dashboard', 'ReportController@dashboard');
$router->get('/api/v1/reports/e-reporting', 'ReportController@eReporting');
