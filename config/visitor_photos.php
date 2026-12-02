<?php

/*
 * Visitor live photos (gate). Society-wise values in the gate_photo_settings table override these defaults.
 * The pictures are files on the private disk - never stored in MySQL.
 */
return [
    'disk' => env('VISITOR_PHOTO_DISK', 'local'),        // private disk (storage/app/private); an S3-compatible private disk also works
    'dir' => 'visitor-photos',
    'max_upload_kb' => 5120,                              // hard limit the server accepts
    'target_kb' => (int) env('VISITOR_PHOTO_TARGET_KB', 150),   // the app compresses to about this size
    'max_side' => 1280,                                   // longest side kept on the server (px)
    'thumb_side' => 240,                                  // list thumbnail (px)
    'approved_days' => (int) env('VISITOR_PHOTO_APPROVED_DAYS', 30),   // allowed / inside / out
    'rejected_days' => (int) env('VISITOR_PHOTO_REJECTED_DAYS', 7),    // denied / cancelled
    'log_views' => true,                                  // log full-size photo views (who / when / IP)
];
