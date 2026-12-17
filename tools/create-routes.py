#!/usr/bin/env python3
"""
tools/create-routes.py
Genereert alle route-bestanden in /tmp/routes/.
Gebruik: python3 tools/create-routes.py
Daarna:  bash tools/deploy-routes.sh
"""
import os, subprocess, sys

BASE = '/tmp/routes'
os.makedirs(BASE, exist_ok=True)

files = {}

files['auth.php'] = """\
<?php
/** routes/auth.php */
$router->post('/api/v1/auth/login',   'AuthController@login');
$router->post('/api/v1/auth/register','AuthController@register');
$router->post('/api/v1/auth/refresh', 'AuthController@refresh');
$router->post('/api/v1/auth/logout',  'AuthController@logout');
$router->get('/api/v1/search',        'SearchController@search');
$router->get('/api/v1/search/quick',  'SearchController@quickSearch');
"""

files['suppliers.php'] = """\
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
$router->post('/api/v1/webhooks/supplier/{supplierId}','WebhookController@handleSupplierWebhook');
"""

files['customers.php'] = """\
<?php
/** routes/customers.php */
$router->get('/api/v1/customers',                  'CustomerController@index');
$router->get('/api/v1/customers/search',           'CustomerController@search');
$router->post('/api/v1/customers',                 'CustomerController@store');
$router->get('/api/v1/customers/{id}',             'CustomerController@show');
$router->put('/api/v1/customers/{id}',             'CustomerController@update');
$router->delete('/api/v1/customers/{id}',          'CustomerController@destroy');
$router->post('/api/v1/customers/{id}/gdpr-erase', 'CustomerController@gdprErase');
$router->get('/api/v1/customers/{id}/gdpr-export', 'CustomerController@gdprExport');
"""

files['vehicles.php'] = """\
<?php
/** routes/vehicles.php */
$router->get('/api/v1/vehicles',         'VehicleController@index');
$router->get('/api/v1/vehicles/search',  'VehicleController@search');
$router->post('/api/v1/vehicles',        'VehicleController@store');
$router->get('/api/v1/vehicles/{id}',    'VehicleController@show');
$router->put('/api/v1/vehicles/{id}',    'VehicleController@update');
$router->delete('/api/v1/vehicles/{id}', 'VehicleController@destroy');
$router->get('/api/v1/replacement-vehicles',         'ReplacementVehicleController@index');
$router->post('/api/v1/replacement-vehicles',        'ReplacementVehicleController@store');
$router->get('/api/v1/replacement-vehicles/{id}',    'ReplacementVehicleController@show');
$router->put('/api/v1/replacement-vehicles/{id}',    'ReplacementVehicleController@update');
$router->delete('/api/v1/replacement-vehicles/{id}', 'ReplacementVehicleController@destroy');
"""

files['workorders.php'] = """\
<?php
/** routes/workorders.php */
$router->get('/api/v1/workorders',         'WorkorderController@index');
$router->get('/api/v1/workorders/search',  'WorkorderController@search');
$router->post('/api/v1/workorders',        'WorkorderController@store');
$router->get('/api/v1/workorders/{id}',    'WorkorderController@show');
$router->put('/api/v1/workorders/{id}',    'WorkorderController@update');
$router->delete('/api/v1/workorders/{id}', 'WorkorderController@destroy');
$router->post('/api/v1/workorders/{id}/change-status',      'WorkorderController@changeStatus');
$router->get('/api/v1/workorders/{id}/available-statuses',  'WorkorderController@getAvailableStatuses');
$router->get('/api/v1/workorders/{id}/status-history',      'WorkorderController@getStatusHistory');
$router->get('/api/v1/workorder-lines',          'WorkorderLineController@index');
$router->post('/api/v1/workorder-lines',         'WorkorderLineController@store');
$router->put('/api/v1/workorder-lines/{id}',     'WorkorderLineController@update');
$router->delete('/api/v1/workorder-lines/{id}',  'WorkorderLineController@destroy');
$router->get('/api/v1/workorder-revisions/by-workorder/{workorder_id}','WorkorderRevisionController@getByWorkorder');
$router->get('/api/v1/workorder-revisions',          'WorkorderRevisionController@index');
$router->post('/api/v1/workorder-revisions',         'WorkorderRevisionController@store');
$router->get('/api/v1/workorder-revisions/{id}',     'WorkorderRevisionController@show');
$router->put('/api/v1/workorder-revisions/{id}',     'WorkorderRevisionController@update');
$router->delete('/api/v1/workorder-revisions/{id}',  'WorkorderRevisionController@destroy');
$router->post('/api/v1/workorder-revisions/{id}/approve','WorkorderRevisionController@approve');
$router->post('/api/v1/workorder-revisions/{id}/reject', 'WorkorderRevisionController@reject');
"""

files['invoices.php'] = """\
<?php
/** routes/invoices.php */
$router->get('/api/v1/invoices',          'InvoiceController@index');
$router->get('/api/v1/invoices/search',   'InvoiceController@search');
$router->post('/api/v1/invoices',         'InvoiceController@store');
$router->get('/api/v1/invoices/{id}',     'InvoiceController@show');
$router->put('/api/v1/invoices/{id}',     'InvoiceController@update');
$router->delete('/api/v1/invoices/{id}',  'InvoiceController@destroy');
$router->get('/api/v1/invoice-lines',         'InvoiceLineController@index');
$router->post('/api/v1/invoice-lines',        'InvoiceLineController@store');
$router->put('/api/v1/invoice-lines/{id}',    'InvoiceLineController@update');
$router->delete('/api/v1/invoice-lines/{id}', 'InvoiceLineController@destroy');
"""

files['stock.php'] = """\
<?php
/** routes/stock.php */
$router->get('/api/v1/stock',          'StockController@index');
$router->get('/api/v1/stock/search',   'StockController@search');
$router->post('/api/v1/stock',         'StockController@store');
$router->get('/api/v1/stock/{id}',     'StockController@show');
$router->put('/api/v1/stock/{id}',     'StockController@update');
$router->delete('/api/v1/stock/{id}',  'StockController@destroy');
"""

files['employees.php'] = """\
<?php
/** routes/employees.php */
$router->get('/api/v1/employees',          'EmployeeController@index');
$router->get('/api/v1/employees/search',   'EmployeeController@search');
$router->post('/api/v1/employees',         'EmployeeController@store');
$router->get('/api/v1/employees/{id}',     'EmployeeController@show');
$router->put('/api/v1/employees/{id}',     'EmployeeController@update');
$router->delete('/api/v1/employees/{id}',  'EmployeeController@destroy');
$router->get('/api/v1/time-entries',          'TimeEntryController@index');
$router->post('/api/v1/time-entries',         'TimeEntryController@store');
$router->get('/api/v1/time-entries/{id}',     'TimeEntryController@show');
$router->put('/api/v1/time-entries/{id}',     'TimeEntryController@update');
$router->delete('/api/v1/time-entries/{id}',  'TimeEntryController@destroy');
$router->get('/api/v1/planning',          'PlanningController@index');
$router->post('/api/v1/planning',         'PlanningController@store');
$router->get('/api/v1/planning/{id}',     'PlanningController@show');
$router->put('/api/v1/planning/{id}',     'PlanningController@update');
$router->delete('/api/v1/planning/{id}',  'PlanningController@destroy');
"""

files['fleet.php'] = """\
<?php
/** routes/fleet.php */
$router->get('/api/v1/fleet',          'FleetController@index');
$router->post('/api/v1/fleet',         'FleetController@store');
$router->get('/api/v1/fleet/{id}',     'FleetController@show');
$router->put('/api/v1/fleet/{id}',     'FleetController@update');
$router->delete('/api/v1/fleet/{id}',  'FleetController@destroy');
$router->get('/api/v1/car-hotel',          'CarHotelController@index');
$router->post('/api/v1/car-hotel',         'CarHotelController@store');
$router->get('/api/v1/car-hotel/{id}',     'CarHotelController@show');
$router->put('/api/v1/car-hotel/{id}',     'CarHotelController@update');
$router->delete('/api/v1/car-hotel/{id}',  'CarHotelController@destroy');
$router->get('/api/v1/contracts',          'ContractController@index');
$router->get('/api/v1/contracts/search',   'ContractController@search');
$router->post('/api/v1/contracts',         'ContractController@store');
$router->get('/api/v1/contracts/{id}',     'ContractController@show');
$router->put('/api/v1/contracts/{id}',     'ContractController@update');
$router->delete('/api/v1/contracts/{id}',  'ContractController@destroy');
$router->get('/api/v1/cashbook',          'CashbookController@index');
$router->post('/api/v1/cashbook',         'CashbookController@store');
$router->get('/api/v1/cashbook/{id}',     'CashbookController@show');
$router->put('/api/v1/cashbook/{id}',     'CashbookController@update');
$router->delete('/api/v1/cashbook/{id}',  'CashbookController@destroy');
$router->get('/api/v1/garage-register',              'GarageRegisterController@index');
$router->post('/api/v1/garage-register',             'GarageRegisterController@store');
$router->get('/api/v1/garage-register/{id}',         'GarageRegisterController@show');
$router->put('/api/v1/garage-register/{id}',         'GarageRegisterController@update');
$router->delete('/api/v1/garage-register/{id}',      'GarageRegisterController@destroy');
$router->patch('/api/v1/garage-register/{id}/lock',  'GarageRegisterController@lock');
$router->get('/api/v1/garage-register/{id}/audit',   'GarageRegisterController@getAudit');
"""

files['users.php'] = """\
<?php
/** routes/users.php */
$router->get('/api/v1/users',          'UserController@index');
$router->post('/api/v1/users',         'UserController@store');
$router->get('/api/v1/users/{id}',     'UserController@show');
$router->put('/api/v1/users/{id}',     'UserController@update');
$router->delete('/api/v1/users/{id}',  'UserController@destroy');
$router->get('/api/v1/backup',          'BackupController@export');
$router->post('/api/v1/restore',        'BackupController@restore');
$router->get('/api/v1/backup/history',  'BackupController@history');
"""

files['integrations.php'] = """\
<?php
/** routes/integrations.php */
$router->get('/api/v1/google/status',        'GoogleCalendarController@status');
$router->get('/api/v1/google/auth',          'GoogleCalendarController@auth');
$router->get('/api/v1/google/callback',      'GoogleCalendarController@callback');
$router->post('/api/v1/google/sync',         'GoogleCalendarController@syncAll');
$router->post('/api/v1/google/sync/{id}',    'GoogleCalendarController@syncOne');
$router->post('/api/v1/google/import',       'GoogleCalendarController@import');
$router->delete('/api/v1/google/disconnect', 'GoogleCalendarController@disconnect');
$router->get('/api/v1/email/status',   'EmailController@status');
$router->post('/api/v1/email/send',    'EmailController@send');
$router->post('/api/v1/notifications/process-reminders',  'NotificationController@processReminders');
$router->post('/api/v1/notifications/werkorder-status',   'NotificationController@werkorderStatus');
$router->get('/api/v1/notifications/history/{type}/{id}', 'NotificationController@history');
$router->get('/api/v1/notifications/log',                  'NotificationController@log');
$router->get('/api/v1/peppol/settings',    'PeppolController@getSettings');
$router->put('/api/v1/peppol/settings',    'PeppolController@updateSettings');
$router->post('/api/v1/peppol/test',       'PeppolController@testConnection');
$router->post('/api/v1/peppol/send/{id}',  'PeppolController@send');
$router->get('/api/v1/peppol/status/{id}', 'PeppolController@status');
$router->get('/api/v1/peppol/log/{id}',    'PeppolController@log');
$router->get('/api/v1/carpass/settings',              'CarPassController@getSettings');
$router->put('/api/v1/carpass/settings',              'CarPassController@updateSettings');
$router->post('/api/v1/carpass/test',                 'CarPassController@testConnection');
$router->post('/api/v1/carpass/submit/{id}',          'CarPassController@submit');
$router->get('/api/v1/carpass/status/{guid}',         'CarPassController@status');
$router->post('/api/v1/carpass/description/{guid}',   'CarPassController@submitDescription');
$router->post('/api/v1/carpass/correction/{guid}',    'CarPassController@correction');
$router->post('/api/v1/carpass/confirm/{guid}',       'CarPassController@confirm');
$router->get('/api/v1/carpass/observations/{id}',     'CarPassController@observations');
$router->get('/api/v1/carpass/activities',             'CarPassController@activities');
$router->get('/api/v1/carpass/vhr/{guid}',             'CarPassController@vehicleHistory');
$router->get('/api/v1/sepay/settings',          'SepayController@getSettings');
$router->put('/api/v1/sepay/settings',          'SepayController@updateSettings');
$router->post('/api/v1/sepay/generate-keys',    'SepayController@generateKeys');
$router->post('/api/v1/sepay/test',             'SepayController@testConnection');
$router->post('/api/v1/sepay/pay',              'SepayController@startPayment');
$router->get('/api/v1/sepay/status/{ref}',      'SepayController@getStatus');
$router->post('/api/v1/sepay/cancel/{ref}',     'SepayController@cancelPayment');
$router->get('/api/v1/sepay/transactions',      'SepayController@getTransactions');
"""

files['status.php'] = """\
<?php
/** routes/status.php */
$router->get('/api/v1/statuses/pipeline',                   'StatusController@getPipeline');
$router->get('/api/v1/statuses/transitions/{from_status}',  'StatusController@getTransitions');
$router->get('/api/v1/statuses/buttons/{workorder_id}',     'StatusController@getStatusButtons');
$router->get('/api/v1/statuses',                            'StatusController@index');
$router->get('/api/v1/statuses/{status_code}',              'StatusController@show');
$router->get('/api/v1/autocomplete/customers',   'AutocompleteController@customers');
$router->get('/api/v1/autocomplete/vehicles',    'AutocompleteController@vehicles');
$router->get('/api/v1/autocomplete/suppliers',   'AutocompleteController@suppliers');
$router->get('/api/v1/autocomplete/products',    'AutocompleteController@products');
$router->get('/api/v1/autocomplete/employees',   'AutocompleteController@employees');
$router->get('/api/v1/autocomplete/workorders',  'AutocompleteController@workorders');
"""

files['portal.php'] = """\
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
"""

for name, content in files.items():
    path = os.path.join(BASE, name)
    with open(path, 'w') as f:
        f.write(content)

print(f"Aangemaakt: {len(files)} bestanden in {BASE}")
for f in sorted(os.listdir(BASE)):
    print(f"  {f}")
