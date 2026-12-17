<?php
/**
 * Rename this file to reviews-config.php inside /public_html/forms/ on cPanel
 * and paste your Google Places API Key + Place ID below.
 * This file is blocked from HTTP access by /forms/.htaccess and is never overwritten by future dist/ uploads.
 */
return [
    'api_key'   => '', // Google Cloud Places API (New) key
    'place_id'  => '', // Google Place ID for The Printing Connection (starts with ChIJ...)
    'cache_ttl' => 86400, // 24 hours (~30 API calls/month)
    'max_items' => 4,
];
