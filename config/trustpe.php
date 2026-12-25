<?php

/*
| TrustPe payment gateway (non-seamless: the member is sent to TrustPe's payment page and comes back).
| OFF until TRUSTPE_ENABLED=true and the merchant keys from TrustPe are in .env (set-trustpe.bat on the local PC).
| Keys are never shown in the app or the logs.
|
| Each society's OWN MID and keys are set in Admin > Payment Gateway (saved encrypted in the database) and do not need
| anything here. The MID and keys below are the COMMON account: used for a society without its own keys only when
| TRUSTPE_COMMON_FALLBACK=true, and to settle the orders that were opened with it.
*/
return [
    'enabled' => (bool) env('TRUSTPE_ENABLED', false),
    'common_fallback' => (bool) env('TRUSTPE_COMMON_FALLBACK', false),
    'mid' => env('TRUSTPE_MID', ''),
    'secret_key' => env('TRUSTPE_SECRET_KEY', ''),
    'salt_key' => env('TRUSTPE_SALT_KEY', ''),
    'pay_url' => env('TRUSTPE_PAY_URL', 'https://ipg.trustpe.in/RequestPG'),
    'status_url' => env('TRUSTPE_STATUS_URL', 'https://pgexe.trustpe.in/apis/seamless/txnStatus'),
    // response codes TrustPe uses for a successful payment (confirm with TrustPe; comma separated)
    'success_codes' => array_filter(array_map('trim', explode(',', env('TRUSTPE_SUCCESS_CODES', '000,0000,00,0,200,SUCCESS')))),
    // response codes that mean "the bank has not decided yet" (kept pending and checked again); a message with
    // "pending" / "processing" / "in progress" counts too, so this list may stay empty
    'pending_codes' => array_filter(array_map('trim', explode(',', env('TRUSTPE_PENDING_CODES', '')))),
    // TrustPe's payment page refuses a request without address, city, state and pincode ("Invalid Address" /
    // "Invalid City"). The address and a 6-digit pincode in it are taken from the society; these fill the rest.
    'city' => env('TRUSTPE_CITY', 'Mumbai'),
    'state' => env('TRUSTPE_STATE', 'Maharashtra'),
    'pincode' => env('TRUSTPE_PINCODE', '400001'),
    // largest single online payment the app allows (rupees)
    'max_amount' => (float) env('TRUSTPE_MAX_AMOUNT', 200000),
];
