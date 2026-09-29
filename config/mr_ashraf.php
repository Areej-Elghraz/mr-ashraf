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

    /*
    | Canonical image policy (App\Support\ImagePolicy) for every standard V1 image input.
    | Formats are validated by file CONTENT (MIME), not by extension; SVG is explicitly allowed.
    | Uploaded bytes are stored unchanged (no compression / resizing / re-encoding).
    |
    | Deployment: PHP upload_max_filesize >= 10M, post_max_size >= 48M (Product: up to 4 images),
    | and the web-server request-body limit >= 48 MB. See README "Deployment requirements".
    */
    'images' => [
        'mimes' => ['jpeg', 'jpg', 'png', 'gif', 'svg', 'webp'],
        'max_kb' => (int) env('IMAGE_MAX_SIZE_KB', 10240),
    ],

    /*
    | files:clean-orphans deletes unreferenced image files older than this many hours.
    */
    'orphan_file_grace_hours' => (int) env('ORPHAN_FILE_GRACE_HOURS', 24),
];
