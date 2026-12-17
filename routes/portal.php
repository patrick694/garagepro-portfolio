<?php
/** routes/portal.php */
$router->post('/api/v1/portal/auth/login',           'CustomerPortalAuthController@login');
$router->post('/api/v1/portal/auth/activate',        'CustomerPortalAuthController@activate');
$router->post('/api/v1/portal/auth/forgot-password', 'CustomerPortalAuthController@forgotPassword');
$router->post('/api/v1/portal/auth/reset-password',  'CustomerPortalAuthController@resetPassword');
$router->get('/api/v1/portal/dashboard',          'CustomerPortalController@dashboard');
$router->get('/api/v1/portal/invoices',           'CustomerPortalController@invoices');
$router->get('/api/v1/portal/invoices/{id}',      'CustomerPortalController@invoiceDetail');
$router->get('/api/v1/portal/quotes',             'CustomerPortalController@quotes');
$router->get('/api/v1/portal/quotes/{id}',        'CustomerPortalController@quoteDetail');
$router->post('/api/v1/portal/quotes/{id}/sign',  'CustomerPortalController@signQuote');
$router->get('/api/v1/portal/profile',            'CustomerPortalController@profile');
$router->post('/api/v1/portal/change-password',   'CustomerPortalController@changePassword');
$router->post('/api/v1/portal-admin/invite',                        'CustomerPortalAdminController@invite');
$router->get('/api/v1/portal-admin/accounts',                       'CustomerPortalAdminController@accounts');
$router->delete('/api/v1/portal-admin/accounts/{id}',               'CustomerPortalAdminController@deactivateAccount');
$router->post('/api/v1/portal-admin/request-signature/{invoiceId}', 'CustomerPortalAdminController@requestSignature');
$router->patch('/api/v1/portal-admin/invoices/{id}/visibility',     'CustomerPortalAdminController@toggleVisibility');
$router->get('/api/v1/portal-admin/signatures/{invoiceId}',         'CustomerPortalAdminController@getSignature');
$router->get('/api/v1/portal-admin/log',                            'CustomerPortalAdminController@activityLog');
