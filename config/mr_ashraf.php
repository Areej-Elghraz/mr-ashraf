<?php

return [
    'otp_expiration_minutes' => (int) env('PASSWORD_RESET_OTP_EXPIRATION', 5),
    'otp_resend_cooldown_minutes' => (int) env('PASSWORD_RESET_OTP_COOLDOWN', 2),
    'product_new_duration_days' => (int) env('PRODUCT_NEW_DURATION_DAYS', 3),
];
