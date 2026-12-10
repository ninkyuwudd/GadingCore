<?php

return [
    /*
     * Uploaded photos are resized and re-compressed before they are stored,
     * so the server stays light. Change via .env, then `php artisan config:clear`.
     */

    // Longest side in pixels; larger photos are scaled down.
    'image_max_px' => (int) env('UPLOAD_IMAGE_MAX_PX', 1280),

    // JPEG / WebP quality 1–100 (PNG is lossless and only resized).
    'image_quality' => (int) env('UPLOAD_IMAGE_QUALITY', 55),

    // Optional storage limit for uploaded photos, in MB. Shown in the admin
    // dashboard as a usage bar. Leave empty for "not set".
    'photo_limit_mb' => env('UPLOAD_PHOTO_LIMIT_MB') !== null && env('UPLOAD_PHOTO_LIMIT_MB') !== ''
        ? (int) env('UPLOAD_PHOTO_LIMIT_MB')
        : null,
];
