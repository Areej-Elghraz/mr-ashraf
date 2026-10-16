<?php

return [
    /*
    | Authentication / OTP. Read ONLY through App\Support\AuthPolicy. The raw env values are
    | passed through uncast on purpose: AuthPolicy turns a malformed value (e.g. "abc") into
    | the documented default and clamps an out-of-range integer into its safe bounds, so no
    | value can disable a control. The OTP settings apply to every OTP purpose (password
    | reset, change email, change phone).
    */
    'otp_expiration_minutes' => env('PASSWORD_RESET_OTP_EXPIRATION', 5),
    'otp_resend_cooldown_minutes' => env('PASSWORD_RESET_OTP_COOLDOWN', 2),
    'otp_max_failed_attempts' => env('OTP_MAX_FAILED_ATTEMPTS', 5),
    'reset_grant_expiration_minutes' => env('PASSWORD_RESET_GRANT_EXPIRATION', 10),

    'auth_tokens' => [
        'access_expiration_minutes' => env('ACCESS_TOKEN_EXPIRATION_MINUTES', 120),
        'refresh_expiration_days' => env('REFRESH_TOKEN_EXPIRATION_DAYS', 14),
    ],

    /*
    | Product "New" window length in hours, measured from products.new_started_at
    | (App\Models\Product::isNewAt is the single definition).
    */
    'product_new_duration_hours' => (int) env('PRODUCT_NEW_DURATION_HOURS', 72),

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

    /*
    | Canonical image policy (App\Support\ImagePolicy) for every standard V1 image input.
    | Formats are validated by file CONTENT (MIME), not by extension; SVG is NOT accepted
    | (removed by client decision; see ImagePolicy and docs/deployment.md for stored legacy files).
    | Uploaded bytes are stored unchanged (no compression / resizing / re-encoding).
    |
    | `product_max_count` is the ONE source of the per-Product image limit (Store request,
    | add-image endpoint and ProductService all read it through ImagePolicy).
    |
    | Deployment: PHP upload_max_filesize = 3M (slightly above the 2 MB business limit, so
    | Laravel returns its Arabic 422), post_max_size = 20M (Product: up to 7 × 2 MB images),
    | and the web-server request-body limit = 20 MB. See docs/deployment.md.
    */
    'images' => [
        'mimes' => ['jpeg', 'jpg', 'png', 'gif', 'webp'],
        'max_kb' => (int) env('IMAGE_MAX_SIZE_KB', 2048),
        'product_max_count' => (int) env('PRODUCT_MAX_IMAGES', 7),
    ],

    /*
    | The single V1 Admin created by DatabaseSeeder. No defaults on purpose: seeding fails
    | when any value is missing/invalid instead of creating an Admin with weak credentials.
    */
    'admin_seed' => [
        'email' => env('ADMIN_SEED_EMAIL'),
        'phone' => env('ADMIN_SEED_PHONE'),
        'password' => env('ADMIN_SEED_PASSWORD'),
    ],

    /*
    | files:clean-orphans deletes unreferenced image files older than this many hours.
    */
    'orphan_file_grace_hours' => (int) env('ORPHAN_FILE_GRACE_HOURS', 24),
];
