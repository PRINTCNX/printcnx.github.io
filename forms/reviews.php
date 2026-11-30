<?php
/**
 * TPC Website — 5-Star Google Reviews Live Feed (cPanel PHP)
 * Deploy to: /forms/reviews.php alongside /forms/reviews-config.php
 *
 * Fetches Google Places API (New) reviews server-side, filters strictly to
 * 5-star reviews with written text, and caches the normalized JSON for 24 hours.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: public, max-age=3600');

$configFile = __DIR__ . '/reviews-config.php';
$cacheFile  = __DIR__ . '/reviews-cache.json';

if (!file_exists($configFile)) {
    echo json_encode(['ok' => false, 'configured' => false, 'reviews' => []]);
    exit;
}

$cfg = require $configFile;
$apiKey   = trim((string)($cfg['api_key'] ?? ''));
$placeId  = trim((string)($cfg['place_id'] ?? ''));
$cacheTtl = max(3600, (int)($cfg['cache_ttl'] ?? 86400));
$maxItems = max(1, min(10, (int)($cfg['max_items'] ?? 4)));

if ($apiKey === '' || $placeId === '') {
    echo json_encode(['ok' => false, 'configured' => false, 'reviews' => []]);
    exit;
}

// Serve fresh cache if valid
if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTtl) {
    $cached = @file_get_contents($cacheFile);
    if ($cached !== false && $cached !== '') {
        echo $cached;
        exit;
    }
}

$url = 'https://places.googleapis.com/v1/places/' . rawurlencode($placeId);
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_HTTPHEADER     => [
        'X-Goog-Api-Key: ' . $apiKey,
        'X-Goog-FieldMask: rating,userRatingCount,reviews,googleMapsUri',
    ],
]);

$raw      = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($raw === false || $httpCode !== 200) {
    // Fall back to stale cache if available rather than failing
    if (file_exists($cacheFile)) {
        $stale = @file_get_contents($cacheFile);
        if ($stale !== false && $stale !== '') {
            echo $stale;
            exit;
        }
    }
    echo json_encode([
        'ok'      => false,
        'error'   => $curlErr ?: ('HTTP ' . $httpCode),
        'reviews' => [],
    ]);
    exit;
}

$data = json_decode($raw, true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid API JSON', 'reviews' => []]);
    exit;
}

$fiveStar = [];
foreach (($data['reviews'] ?? []) as $rev) {
    $rating = (int)($rev['rating'] ?? 0);
    if ($rating !== 5) {
        continue;
    }
    $text = trim((string)($rev['originalText']['text'] ?? $rev['text']['text'] ?? ''));
    $len  = function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
    if ($len < 12) {
        continue;
    }
    if ($len > 280) {
        $slice = function_exists('mb_substr') ? mb_substr($text, 0, 277) : substr($text, 0, 277);
        $text  = rtrim($slice, " \t\n\r.,;:-") . '...';
    }

    $author = trim((string)($rev['authorAttribution']['displayName'] ?? 'Verified Client'));
    if ($author === '') {
        $author = 'Verified Client';
    }
    $parts    = preg_split('/\s+/', $author) ?: [$author];
    $initials = strtoupper(
        substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : '')
    );

    $fiveStar[] = [
        'author'       => $author,
        'initials'     => $initials ?: 'GP',
        'rating'       => 5,
        'text'         => $text,
        'relativeTime' => trim((string)($rev['relativePublishTimeDescription'] ?? '')),
        'publishTime'  => trim((string)($rev['publishTime'] ?? '')),
    ];

    if (count($fiveStar) >= $maxItems) {
        break;
    }
}

$payload = json_encode([
    'ok'           => true,
    'source'       => 'google',
    'rating'       => isset($data['rating']) ? round((float)$data['rating'], 1) : null,
    'totalReviews' => isset($data['userRatingCount']) ? (int)$data['userRatingCount'] : null,
    'reviews'      => $fiveStar,
    'cachedAt'     => gmdate('c'),
]);

if ($payload !== false) {
    @file_put_contents($cacheFile, $payload, LOCK_EX);
    echo $payload;
} else {
    echo json_encode(['ok' => false, 'error' => 'JSON encode failure', 'reviews' => []]);
}
