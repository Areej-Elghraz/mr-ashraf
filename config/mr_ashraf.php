<?php

return [
    'otp_expiration_minutes' => (int) env('PASSWORD_RESET_OTP_EXPIRATION', 5),
    'otp_resend_cooldown_minutes' => (int) env('PASSWORD_RESET_OTP_COOLDOWN', 2),
    'product_new_duration_days' => (int) env('PRODUCT_NEW_DURATION_DAYS', 3),

    /*
    | Policy A — top-level collection endpoints (`limit`), paginated or paginate=0.
    */
    'collection_limit' => [
        'default' => (int) env('COLLECTION_LIMIT_DEFAULT', 4),
        'max' => (int) env('COLLECTION_LIMIT_MAX', 16),
    ],

    /*
    | Policy B — bounded embedded to-many relationship previews (`<relation>_limit`).
    | Kept separate from Policy A on purpose: the two may diverge.
    */
    'relationship_preview_limit' => [
        'default' => (int) env('RELATIONSHIP_PREVIEW_LIMIT_DEFAULT', 4),
        'max' => (int) env('RELATIONSHIP_PREVIEW_LIMIT_MAX', 16),
    ],
];
