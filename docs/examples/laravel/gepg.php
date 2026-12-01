<?php

return [
    'key' => env('GEPG_SIGN_KEY'),
    'certificate' => env('GEPG_VERIFY_CERT'),
    'sp_code' => env('GEPG_SP_CODE'),
    'hash' => env('GEPG_SIGNATURE_HASH'),
    'bill_url' => env('GEPG_BILL_URL'),
    'bill_ack' => env('GEPG_BILL_ACK'),
    'code' => env('GEPG_CODE'),
    'com' => env('GEPG_COM'),
];
