<?php
return [
    'flow_url'=>env('FLOW_API_URL','https://sandbox.flow.cl/api'),
    'flow_key'=>env('FLOW_API_KEY'), 'flow_secret'=>env('FLOW_SECRET_KEY'),
    'checkout_enabled'=>(bool)env('CHECKOUT_ENABLED',false),
    'timezone'=>'America/Santiago',
    'platform_email'=>env('PLATFORM_EMAIL'), 'platform_password_hash'=>env('PLATFORM_PASSWORD_HASH'),
    'mail_ready'=>(bool)env('MAIL_HOST'),
];
