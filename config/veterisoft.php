<?php
return [
    'flow_url'=>env('FLOW_API_URL','https://sandbox.flow.cl/api'),
    'flow_key'=>env('FLOW_API_KEY'), 'flow_secret'=>env('FLOW_SECRET_KEY'),
    'checkout_enabled'=>(bool)env('CHECKOUT_ENABLED',false),
    'timezone'=>'America/Santiago',
];
