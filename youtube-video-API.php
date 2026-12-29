<?php

$apiKey = getenv('YOUTUBE_API_KEY') ?: '';
$channelId = 'UCIIwrwKxcrTXlyYlRmBV7hg';
$resultsNumber = 5;

if ($apiKey === '') {
    error_log('YOUTUBE_API_KEY environment variable is not set.');
    echo '<div class="youtube-channel-videos error"><p>No videos are available at this time from the channel specified!</p></div>';
    return;
}

$requestUrl = 'https://www.googleapis.com/youtube/v3/search?key=' . rawurlencode($apiKey)
    . '&channelId=' . rawurlencode($channelId)
    . '&part=snippet,id&maxResults=' . $resultsNumber
    . '&order=date';

$json_response = null;

if (function_exists('curl_init')) {
    $curl = curl_init();
    curl_setopt($curl, CURLOPT_URL, $requestUrl);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
    curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
    curl_setopt($curl, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($curl);
    curl_close($curl);
    if ($response !== false) {
        $json_response = json_decode($response, true);
    }
} elseif (ini_get('allow_url_fopen')) {
    $context = stream_context_create([
        'http' => ['timeout' => 10],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $response = @file_get_contents($requestUrl, false, $context);
    if ($response !== false) {
        $json_response = json_decode($response, true);
    }
}

// If there's a JSON response
if (is_array($json_response) && !empty($json_response['items'])) {
    $i = 1;
    echo '<div class="youtube-channel-videos">';
    foreach ($json_response['items'] as $item) {
        $videoTitle = $item['snippet']['title'] ?? '';
        $videoID = $item['id']['videoId'] ?? '';

        if ($videoTitle !== '' && preg_match('/^[a-zA-Z0-9_-]{6,20}$/', $videoID)) {
            $safeTitle = htmlspecialchars($videoTitle, ENT_QUOTES, 'UTF-8');
            $safeId = htmlspecialchars($videoID, ENT_QUOTES, 'UTF-8');
            echo '<div class="youtube-channel-video-embed vid-' . $safeId . ' video-' . $i++ . '">
            <iframe width="500" height="300" src="https://www.youtube.com/embed/' . $safeId . '" frameborder="0" allowfullscreen title="' . $safeTitle . '"></iframe></div>';
        }
    }
    echo '</div><!-- .youtube-channel-videos -->';
} else {
    echo '<div class="youtube-channel-videos error"><p>No videos are available at this time from the channel specified!</p></div>';
}