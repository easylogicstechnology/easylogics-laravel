<?php

/*
| TrustPe payment gateway (non-seamless: the member is sent to TrustPe's payment page and comes back).
| OFF until TRUSTPE_ENABLED=true and the merchant keys from TrustPe are in .env (set-trustpe.bat on the local PC).
| Keys are never shown in the app or the logs.
*/
return [
    'enabled' => (bool) env('TRUSTPE_ENABLED', false),
    'mid' => env('TRUSTPE_MID', ''),
    'secret_key' => env('TRUSTPE_SECRET_KEY', ''),
    'salt_key' => env('TRUSTPE_SALT_KEY', ''),
    'pay_url' => env('TRUSTPE_PAY_URL', 'https://ipg.trustpe.in/RequestPG'),
    'status_url' => env('TRUSTPE_STATUS_URL', 'https://pgexe.trustpe.in/apis/seamless/txnStatus'),
    // response codes TrustPe uses for a successful payment (confirm with TrustPe; comma separated)
    'success_codes' => array_filter(array_map('trim', explode(',', env('TRUSTPE_SUCCESS_CODES', '000,0000,00,0,200,SUCCESS')))),
    // largest single online payment the app allows (rupees)
    'max_amount' => (float) env('TRUSTPE_MAX_AMOUNT', 200000),
];
