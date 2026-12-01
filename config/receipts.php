<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Online receipt base URL
    |--------------------------------------------------------------------------
    |
    | The domain online receipts are served from, e.g. https://abc.com gives
    | links like https://abc.com/n/hsgA78 (printed at the bottom of receipts).
    | Point that domain at this app; only the receipt pages answer on it.
    | Leave empty to serve them from APP_URL instead.
    |
    */

    'public_url' => env('RECEIPT_PUBLIC_URL'),

];
