<?php

/*
 * Phone notifications (Firebase Cloud Messaging, HTTP v1).
 * Put the two files from the Firebase console on the SERVER (never in git, never in the app):
 *   storage/app/private/firebase/service-account.json   (Project settings > Service accounts > Generate new private key)
 *   storage/app/private/firebase/google-services.json   (Project settings > Your apps > Android app > google-services.json)
 * No .env change is needed. Without the files, push is simply off and the apps work as before.
 */
return [
    'service_account' => env('FCM_SERVICE_ACCOUNT', storage_path('app/private/firebase/service-account.json')),
    'android_config' => env('FCM_ANDROID_CONFIG', storage_path('app/private/firebase/google-services.json')),
    'android_package' => 'in.societynew.elt_society',
    'timeout' => 5,
];
