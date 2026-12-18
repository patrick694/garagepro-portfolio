<?php

/** @var \GaragePro\Core\Router $router */
/** routes/integrations.php */

$router->get('/api/v1/google/status', 'GoogleCalendarController@status');
$router->get('/api/v1/google/auth', 'GoogleCalendarController@auth');
$router->get('/api/v1/google/callback', 'GoogleCalendarController@callback');
$router->post('/api/v1/google/sync', 'GoogleCalendarController@syncAll');
$router->post('/api/v1/google/sync/{id}', 'GoogleCalendarController@syncOne');
$router->post('/api/v1/google/import', 'GoogleCalendarController@import');
$router->delete('/api/v1/google/disconnect', 'GoogleCalendarController@disconnect');
$router->get('/api/v1/email/status', 'EmailController@status');
$router->post('/api/v1/email/send', 'EmailController@send');
$router->post('/api/v1/notifications/process-reminders', 'NotificationController@processReminders');
$router->post('/api/v1/notifications/werkorder-status', 'NotificationController@werkorderStatus');
$router->get('/api/v1/notifications/history/{type}/{id}', 'NotificationController@history');
$router->get('/api/v1/notifications/log', 'NotificationController@log');
$router->get('/api/v1/peppol/settings', 'PeppolController@getSettings');
$router->put('/api/v1/peppol/settings', 'PeppolController@updateSettings');
$router->post('/api/v1/peppol/test', 'PeppolController@testConnection');
$router->post('/api/v1/peppol/send/{id}', 'PeppolController@send');
$router->get('/api/v1/peppol/status/{id}', 'PeppolController@status');
$router->get('/api/v1/peppol/log/{id}', 'PeppolController@log');
$router->post('/api/v1/peppol/validate/{id}', 'PeppolController@validate');
$router->get('/api/v1/peppol/ubl/{id}', 'PeppolController@ubl');
$router->post('/api/v1/peppol/queue/{id}', 'PeppolController@queue');
$router->post('/api/v1/peppol/retry/{id}', 'PeppolController@retry');
$router->get('/api/v1/peppol/lookup', 'PeppolController@lookup');
$router->post('/api/v1/peppol/incoming', 'PeppolController@importIncoming');
$router->get('/api/v1/peppol/incoming', 'PeppolController@listIncoming');
$router->get('/api/v1/peppol/incoming/{id}', 'PeppolController@showIncoming');
$router->get('/api/v1/carpass/settings', 'CarPassController@getSettings');
$router->put('/api/v1/carpass/settings', 'CarPassController@updateSettings');
$router->post('/api/v1/carpass/test', 'CarPassController@testConnection');
$router->post('/api/v1/carpass/submit/{id}', 'CarPassController@submit');
$router->get('/api/v1/carpass/status/{guid}', 'CarPassController@status');
$router->post('/api/v1/carpass/description/{guid}', 'CarPassController@submitDescription');
$router->post('/api/v1/carpass/correction/{guid}', 'CarPassController@correction');
$router->post('/api/v1/carpass/confirm/{guid}', 'CarPassController@confirm');
$router->get('/api/v1/carpass/observations/{id}', 'CarPassController@observations');
$router->get('/api/v1/carpass/standard-terms', 'CarPassController@standardTerms');
$router->post('/api/v1/carpass/queue/{id}', 'CarPassController@queue');
$router->post('/api/v1/carpass/retry/{id}', 'CarPassController@retry');
$router->get('/api/v1/carpass/workorder-status/{id}', 'CarPassController@workorderStatus');
// ── Cross-referentie (gekoppelde data per entiteit) ──
$router->get('/api/v1/cross-reference/workorder/{id}', 'CrossReferenceController@workorder');
$router->get('/api/v1/cross-reference/vehicle/{id}', 'CrossReferenceController@vehicle');
$router->get('/api/v1/cross-reference/planning/{id}', 'CrossReferenceController@planning');
$router->get('/api/v1/cross-reference/invoice/{id}', 'CrossReferenceController@invoice');
$router->get('/api/v1/cross-reference/customer/{id}', 'CrossReferenceController@customer');
$router->get('/api/v1/cross-reference/search', 'CrossReferenceController@search');
$router->get('/api/v1/cross-reference/dashboard', 'CrossReferenceController@dashboard');
// ── In-app notificaties ──
$router->get('/api/v1/app-notifications', 'InAppNotificationController@index');
$router->get('/api/v1/app-notifications/unread-count', 'InAppNotificationController@unreadCount');
$router->post('/api/v1/app-notifications/{id}/read', 'InAppNotificationController@markRead');
$router->post('/api/v1/app-notifications/read-all', 'InAppNotificationController@markAllRead');
$router->delete('/api/v1/app-notifications/{id}', 'InAppNotificationController@delete');
$router->post('/api/v1/app-notifications/generate', 'InAppNotificationController@generate');
$router->post('/api/v1/app-notifications/cleanup', 'InAppNotificationController@cleanup');
$router->get('/api/v1/carpass/activities', 'CarPassController@activities');
$router->get('/api/v1/carpass/vhr/{guid}', 'CarPassController@vehicleHistory');
$router->get('/api/v1/sepay/settings', 'SepayController@getSettings');
$router->put('/api/v1/sepay/settings', 'SepayController@updateSettings');
$router->post('/api/v1/sepay/generate-keys', 'SepayController@generateKeys');
$router->post('/api/v1/sepay/test', 'SepayController@testConnection');
$router->post('/api/v1/sepay/pay', 'SepayController@startPayment');
$router->get('/api/v1/sepay/status/{ref}', 'SepayController@getStatus');
$router->post('/api/v1/sepay/cancel/{ref}', 'SepayController@cancelPayment');
$router->get('/api/v1/sepay/transactions', 'SepayController@getTransactions');
$router->get('/api/v1/div/settings', 'DivController@getSettings');
$router->put('/api/v1/div/settings', 'DivController@updateSettings');
$router->post('/api/v1/div/test', 'DivController@testConnection');
$router->get('/api/v1/audit-log', 'AuditLogController@index');
