<?php
/** routes/status.php */
$router->get('/api/v1/statuses/pipeline',                   'StatusController@getPipeline');
$router->get('/api/v1/statuses/transitions/{from_status}',  'StatusController@getTransitions');
$router->get('/api/v1/statuses/buttons/{workorder_id}',     'StatusController@getStatusButtons');
$router->post('/api/v1/statuses/cache/clear',          'StatusController@clearCache');
$router->get('/api/v1/statuses',                            'StatusController@index');
$router->get('/api/v1/statuses/{status_code}',              'StatusController@show');
$router->get('/api/v1/status-registry',                      'StatusController@registry');
$router->get('/api/v1/autocomplete/customers',   'AutocompleteController@customers');
$router->get('/api/v1/autocomplete/vehicles',    'AutocompleteController@vehicles');
$router->get('/api/v1/autocomplete/suppliers',   'AutocompleteController@suppliers');
$router->get('/api/v1/autocomplete/products',    'AutocompleteController@products');
$router->get('/api/v1/autocomplete/employees',   'AutocompleteController@employees');
$router->get('/api/v1/autocomplete/workorders',  'AutocompleteController@workorders');
