<?php

return [
    // Validity of a signing link, in hours. Renewal is done through a resend (CDC 6.3).
    'token_ttl_hours' => (int) env('SIGN_TOKEN_TTL_HOURS', 168),
];
