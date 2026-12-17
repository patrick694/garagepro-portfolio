<?php
/** routes/automation.php — Automation & geplande taken routes */

// Status en globale run
$router->get('/api/v1/automation/status',          'AutomationController@status');
$router->post('/api/v1/automation/run',            'AutomationController@runAll');

// Individuele automations (handmatig triggeren)
$router->post('/api/v1/automation/keuring-reminders', 'AutomationController@keuringReminders');
$router->post('/api/v1/automation/overdue-invoices',  'AutomationController@overdueInvoices');
$router->post('/api/v1/automation/contract-expiry',  'AutomationController@contractExpiry');
$router->post('/api/v1/automation/low-stock',        'AutomationController@lowStock');
$router->post('/api/v1/automation/backup',           'AutomationController@backup');
$router->post('/api/v1/automation/cleanup',          'AutomationController@cleanup');

// ── Async job queue (worker endpoints) ──────────────────────────────────────
// Beveiligd met X-Cron-Key header OF admin JWT.
$router->post('/api/v1/jobs/work',           'JobWorkerController@work');
$router->post('/api/v1/jobs/work/{queue}',   'JobWorkerController@workQueue');
$router->get('/api/v1/jobs/stats',           'JobWorkerController@stats');
$router->get('/api/v1/jobs/failed',          'JobWorkerController@failed');
$router->post('/api/v1/jobs/retry/{id}',     'JobWorkerController@retry');
$router->delete('/api/v1/jobs/purge',        'JobWorkerController@purge');

// ── Health checks ────────────────────────────────────────────────────────────
$router->get('/api/v1/health',      'HealthController@check');   // auth vereist
$router->get('/api/v1/health/ping', 'HealthController@ping');    // geen auth
