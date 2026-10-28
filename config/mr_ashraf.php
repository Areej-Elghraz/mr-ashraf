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
    | Admin SPA session authentication (Sanctum stateful). Read ONLY through
    | App\Support\AuthPolicy (bounded like the values above). `origins` are the exact React Admin
    | origins (scheme + host [+ port]); they are also the Sanctum stateful domains and the only
    | origins that receive CORS credentials. Disabled ⇒ no request ever becomes stateful.
    */
    'admin_session' => [
        'enabled' => (bool) env('AUTH_SESSION_ENABLED', true),
        'origins' => array_values(array_filter(array_map(
            fn (string $origin) => rtrim(trim($origin), '/'),
            explode(',', (string) env('ADMIN_SPA_ORIGINS', 'https://manage8.mrashraf.net'))
        ))),
        'idle_minutes' => env('ADMIN_SESSION_IDLE_MINUTES', 30),
        'absolute_minutes' => env('ADMIN_SESSION_ABSOLUTE_MINUTES', 720),
        'remember_idle_minutes' => env('ADMIN_SESSION_REMEMBER_IDLE_MINUTES', 10080),
        'remember_absolute_minutes' => env('ADMIN_SESSION_REMEMBER_ABSOLUTE_MINUTES', 43200),
        'pending_minutes' => env('ADMIN_SESSION_PENDING_MINUTES', 5),
        'recent_auth_minutes' => env('ADMIN_SESSION_RECENT_AUTH_MINUTES', 10),
        'same_site' => env('ADMIN_SESSION_SAME_SITE', 'strict'),
    ],

    /*
    | Mandatory Email OTP for every Admin login (SPA, Bearer) and for step-up confirmation. The
    | code lifetime, resend cooldown and attempts per code are the shared OTP settings above.
    | Read ONLY through App\Support\AuthPolicy. `lockout_*`: wrong codes per account (all
    | challenges) before a temporary lockout; `max_resends`: re-issues per challenge;
    | `sends_per_hour`: codes mailed per account and hour (mail-bomb guard).
    */
    'login_otp' => [
        'lockout_failures' => env('LOGIN_OTP_LOCKOUT_FAILURES', 10),
        'lockout_minutes' => env('LOGIN_OTP_LOCKOUT_MINUTES', 15),
        'max_resends' => env('LOGIN_OTP_MAX_RESENDS', 5),
        'sends_per_hour' => env('LOGIN_OTP_SENDS_PER_HOUR', 6),
    ],

    /*
    | Failed logins per identifier (any IP), on top of the per-IP `auth-login` limiter.
    */
    'login_identifier_max_attempts' => env('LOGIN_IDENTIFIER_MAX_ATTEMPTS', 10),
    'login_identifier_decay_minutes' => env('LOGIN_IDENTIFIER_DECAY_MINUTES', 15),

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
    | Public read API (routes/api.php `public/*`, except the catalog routes, which keep their own
    | limits): requests per minute per client IP across all those endpoints (named limiter
    | `public-api`, AppServiceProvider). Index filter bounds (LimitPolicy): `search` length and
    | the item count of `supplier_ids[]` / `category_ids[]` / `price_ranges[]`.
    */
    'public_api' => [
        'rate_limit_per_minute' => (int) env('PUBLIC_API_RATE_LIMIT_PER_MINUTE', 120),
    ],
    'index_filters' => [
        'search_max_length' => 100,
        'array_max_items' => 50,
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
        // Hard limits on every upload (App\Rules\CatalogSafeImage, metadata only, no decoding).
        // Stricter than the catalog preparer (catalog.images.max_side 8000 / max_pixels 16M), so
        // every accepted image can be used by the catalog. Business rules, not env settings.
        'max_width' => 6000,
        'max_height' => 6000,
        'max_pixels' => 16_000_000,
        // Informational only (never validated): a sensible longest side to resize to before upload.
        'recommended_max_side' => 2560,
    ],

    /*
    | Maximum length (characters) of Admin-editable content, enforced by the Create AND
    | Update Form Requests. Each value is clamped to [1, column capacity] so a bad env value
    | can neither disable the rule nor let input overflow the column: Hero title/description,
    | Category name, Product name, Supplier name and the Product specification values are
    | VARCHAR(255) or wider (255 is the narrowest specification column); Supplier and Product
    | descriptions are TEXT (65,535 bytes => 16,383 4-byte chars; Product description also keeps
    | its MaxUtf8Bytes byte bound).
    |
    | `product_specification_value` applies to each of the six specification VALUES
    | (Product::SPECIFICATION_FIELDS); `category_name` to Parent and Child Categories. On
    | Update all of them except the Hero limits keep legacy data editable: a value identical
    | to the stored one passes even when it exceeds the limit (App\Rules\MaxLengthUnlessUnchanged);
    | stored values are never truncated. `php artisan content:audit-limits` lists the existing over-limit values.
    */
    'content_limits' => [
        'supplier_description' => max(1, min(16383, (int) env('SUPPLIER_DESCRIPTION_MAX_LENGTH', 180))),
        'hero_title' => max(1, min(255, (int) env('HERO_TITLE_MAX_LENGTH', 30))),
        'hero_description' => max(1, min(255, (int) env('HERO_DESCRIPTION_MAX_LENGTH', 70))),
        'product_specification_value' => max(1, min(255, (int) env('PRODUCT_SPECIFICATION_VALUE_MAX_LENGTH', 40))),
        'category_name' => max(1, min(255, (int) env('CATEGORY_NAME_MAX_LENGTH', 20))),
        'product_name' => max(1, min(255, (int) env('PRODUCT_NAME_MAX_LENGTH', 50))),
        'supplier_name' => max(1, min(255, (int) env('SUPPLIER_NAME_MAX_LENGTH', 50))),
        'product_description' => max(1, min(16383, (int) env('PRODUCT_DESCRIPTION_MAX_LENGTH', 180))),
        // Phone / WhatsApp numbers (App\Rules\PhoneNumber): characters including a leading `+`.
        'phone' => max(1, min(255, (int) env('PHONE_MAX_LENGTH', 20))),
    ],

    /*
    | Stable input rules shared by several Form Requests and GET admin/validation-limits (one
    | source, so the dashboard cannot drift from the backend). Business rules / column capacities,
    | deliberately NOT env-driven. Character counts are Unicode code points (`max:` / mb_strlen).
    | Longer legacy values stay editable on Update while unchanged (MaxLengthUnlessUnchanged).
    */
    'validation' => [
        'faq_question_max' => 255,        // faqs.question VARCHAR(255)
        'faq_answer_max' => 2000,         // faqs.answer TEXT (2000 x 4 bytes fits)
        'about_name_max' => 255,          // abouts.name VARCHAR(255)
        'about_bio_max' => 5000,          // abouts.bio TEXT (5000 x 4 bytes fits)
        'about_experience_start_year_min' => 1900, // max = the current year
        'product_images_min' => 1,        // domain invariant (ProductService keeps >= 1 image, one primary): reported, not tunable
        'supplier_manager_max' => 255,    // suppliers.manager VARCHAR(255)
        'contact_email_max' => 255,       // contact_information.email VARCHAR(255)
        'contact_location_max' => 500,    // contact_information.location VARCHAR(500)
        'link_url_max' => 255,            // social_links.url / app_links.url VARCHAR(255)
        'price_max' => 99999999.99,       // products.price DECIMAL(10,2)
        'password_min' => 8,              // change / reset password (login keeps min:6 for legacy passwords)
    ],

    /*
    | Supplier catalog PDF (App\Support\Catalog). Off until the catalog is ready for release.
    | `min_products` and `featured_max_images` are approved business rules (8 publicly eligible
    | Products; Featured page = hero + up to 4 gallery images), not deployment settings.
    */
    'catalog' => [
        'enabled' => (bool) env('CATALOG_ENABLED', false),
        'min_products' => 8,
        'featured_max_images' => 5,
        // Cover year (generation year) is taken in this timezone from the evaluation time.
        'timezone' => 'Africa/Cairo',

        // Catalog-only image derivatives (App\Support\Catalog\Images). Originals are never modified;
        // a source that cannot be processed within these limits is never embedded as-is.
        'images' => [
            'jpeg_quality' => 82,
            'retry_quality' => 72,
            'scale' => 2,
            // Per-role scale overriding `scale` (derivative = CSS slot x scale, never upscaled):
            // the supplier logo (40px inner area => 240px square) and TOC thumbnails (80px => 240px).
            'role_scale' => [
                'supplier_logo' => 6,
                'toc_thumb' => 3,
            ],
            'max_input_bytes' => 10 * 1024 * 1024,
            'max_pixels' => 16_000_000,
            'max_side' => 8000,
            'max_output_bytes' => 1536 * 1024,
            // null => PHP memory_limit; decoding is refused when the estimate does not fit.
            'memory_limit_bytes' => null,
            'cache_directory' => 'catalog-cache/images',
            'cache_max_bytes' => 512 * 1024 * 1024,
            'cache_ttl_days' => 30,
            'cache_grace_minutes' => 120,
            'tmp_max_age_minutes' => 60,
        ],
        'max_html_bytes' => 20 * 1024 * 1024,

        // catalogs:generate (App\Services\CatalogGenerationService): one generation attempt per run.
        'generation' => [
            'lease_seconds' => (int) env('CATALOG_LEASE_SECONDS', 600),
            'worker_lock_seconds' => (int) env('CATALOG_WORKER_LOCK_SECONDS', 900),
            'max_attempts' => (int) env('CATALOG_MAX_ATTEMPTS', 4),
            // Delay before attempt 2, 3, 4 after a retryable failure.
            'backoff_seconds' => [60, 300, 900],
            // A failed catalog accepts a new request only after this cooldown.
            'failed_cooldown_seconds' => (int) env('CATALOG_FAILED_COOLDOWN_SECONDS', 3600),
            // Renders discarded because the content changed meanwhile, before the row fails.
            'max_churn' => (int) env('CATALOG_MAX_CHURN', 3),
            // Image preparation + HTML must end this long after the claim, or no request is sent.
            'prepare_deadline_seconds' => (int) env('CATALOG_PREPARE_DEADLINE_SECONDS', 240),
            // Image decoding budget of a worker run; never above the PHP memory_limit.
            'image_memory_limit_bytes' => (int) env('CATALOG_IMAGE_MEMORY_LIMIT_MB', 512) * 1024 * 1024,
        ],

        // Private PDF storage (disk `catalogs`, never served publicly).
        'storage' => [
            'disk' => 'catalogs',
            'max_pdf_bytes' => 50 * 1024 * 1024,
            // catalogs:clean keeps unreferenced PDFs and temp files younger than this.
            'grace_minutes' => (int) env('CATALOG_CLEAN_GRACE_MINUTES', 60),
        ],

        // Cloudflare Browser Run PDF (credentials: config/services.php `cloudflare_browser_run`).
        'renderer' => [
            'connect_timeout' => 10,
            'timeout' => 120,
            // REST pacing (Free plan: 1 request / 10 s).
            'min_interval_seconds' => 10,
            // Local daily browser-time budget (UTC day), below the Free plan's 10 minutes.
            'daily_budget_ms' => (int) env('CATALOG_RENDER_DAILY_BUDGET_SECONDS', 540) * 1000,
            // Reservation before a request: base + per page; settled with x-browser-ms-used.
            'estimate_base_ms' => 2000,
            'estimate_per_page_ms' => 200,
            // Used when a budget is exhausted: wait until the next UTC day plus this delay.
            'budget_reset_delay_seconds' => 300,
            // 429 without Retry-After: 60 s doubling up to 1 h.
            'rate_limit_backoff_seconds' => ['min' => 60, 'max' => 3600],
            // 401 / 403: no request for this long (configuration problem).
            'auth_failure_pause_seconds' => 3600,
        ],

        // Public catalog API (App\Services\CatalogDeliveryService, App\Support\CatalogDelivery):
        // request / status (Smart Polling) / verified download. Operational starting points, not
        // guarantees about generation time; revisit with S8 measurements.
        'public' => [
            // poll_after_seconds hint: never below the minimum, never above the maximum.
            'poll_interval_seconds' => 5,
            'max_poll_interval_seconds' => 30,
            // The frontend polling window: a queued request whose KNOWN minimum wait (backoff,
            // renderer pause, queue position) exceeds it is reported as `delayed` (stop polling).
            'delayed_threshold_seconds' => 600,
            // catalogs:generate makes one attempt per cron minute: minimum wait per catalog ahead.
            'seconds_per_queued_catalog' => 60,
            // No worker opportunity for this long (no claim, transition or publication since the
            // row, a pause end or a lease became due), or a lease expired this long ago: the
            // worker is not running.
            'stall_threshold_seconds' => 180,
            // At most one repair of an unusable published file per Supplier in this period.
            'repair_cooldown_seconds' => 600,
            // Per-Supplier lock around every CatalogGenerationService::request() call.
            'request_lock_seconds' => 10,
            'request_lock_wait_seconds' => 3,
            // Requests per minute per client IP + Supplier (initial V1 values).
            'rate_limits' => [
                'status' => 120,
                'eligibility' => 30,
                'request' => 6,
                'download' => 10,
            ],
            // Requests per minute per client IP across all Suppliers (both limits apply).
            'client_rate_limits' => [
                'status' => 240,
                'eligibility' => 120,
                'request' => 20,
                'download' => 30,
            ],
        ],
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
    | files:clean-orphans (App\Services\OrphanImageCleaner): unreferenced public images are moved
    | to a private quarantine (storage/app/private/orphan-quarantine) and purged after
    | quarantine_days. Off by default; see docs/deployment.md for the dry-run / approval /
    | activation procedure. Only `enabled` and `grace_hours` come from .env; the limits are
    | provisional until staging measurements (S8) confirm them.
    */
    'orphan_cleanup' => [
        'enabled' => filter_var(env('ORPHAN_CLEANUP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        // Minimum age of an orphan (the later of mtime and ctime); never below 24 (enforced in code).
        'grace_hours' => (int) env('ORPHAN_FILE_GRACE_HOURS', 24),
        'quarantine_days' => 7,
        'max_quarantine_per_run' => 200,
        'max_purge_per_run' => 1000,
        // More files than this in the image directories stops the run (provisional).
        'max_scan_files' => 50000,
        // Allowance = max(1, floor(ratio x n)); candidates block new moves, missing references
        // block moves and purge.
        'candidate_ratio' => 0.20,
        'missing_ratio' => 0.10,
        // No destructive step starts after this many seconds (provisional).
        'deadline_seconds' => 120,
        'lock_seconds' => 600,
        'min_free_bytes' => 10 * 1024 * 1024,
        'recheck_chunk' => 100,
    ],

    /*
    | maintenance:prune-cache (App\Console\Commands\PruneExpiredCache): deletes only EXPIRED rows of
    | the database cache store, in bounded batches (scheduled 03:15 UTC once schedule:run runs).
    */
    'maintenance' => [
        'cache_prune' => [
            'batch' => 500,
            'max_batches' => 200,
            'deadline_seconds' => 60,
        ],
    ],

    /*
    | notifications:push (App\Services\NotificationPushService); FCM credentials are in
    | config/services.php `fcm`. A published notification is pushed at most once, within
    | `max_age_minutes` of its publication; ambiguous outcomes are never retried.
    |
    | Topic guard: in the production environment the configured FCM topic (FCM_TOPIC) must be
    | `production_topic`, in every other environment `testing_topic`, and outside production
    | the production topic is refused even if these values are changed. Anything else blocks
    | pushing before any token request, claim or HTTP request. The two topic names are fixed
    | here on purpose (no env override).
    */
    'push' => [
        'max_age_minutes' => (int) env('PUSH_MAX_AGE_MINUTES', 60),
        'max_attempts' => (int) env('PUSH_MAX_ATTEMPTS', 5),
        'batch_size' => (int) env('PUSH_BATCH_SIZE', 20),
        // Delay before attempt 2, 3, 4, 5 after a DEFINITE (not sent) failure.
        'backoff_minutes' => [1, 2, 5, 10],
        'stale_sending_minutes' => (int) env('PUSH_STALE_SENDING_MINUTES', 5),
        'run_deadline_seconds' => (int) env('PUSH_RUN_DEADLINE_SECONDS', 45),
        'breaker_failures' => (int) env('PUSH_BREAKER_FAILURES', 3),
        'production_topic' => 'mr_ashraf_updates',
        'testing_topic' => 'mr_ashraf_testing',
        'android_channel_id' => env('FCM_ANDROID_CHANNEL_ID', 'mr_ashraf_notifications'),
        'ios_sound' => env('FCM_IOS_SOUND', 'default'),
    ],
];
