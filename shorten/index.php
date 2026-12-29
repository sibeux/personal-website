<?php

include '../database/db.php';

function generateShortCode($length = 6)
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $maxIndex = strlen($characters) - 1;
    $shortCode = '';
    for ($i = 0; $i < $length; $i++) {
        $shortCode .= $characters[random_int(0, $maxIndex)];
    }
    return $shortCode;
}

function isSafeHttpUrl($url)
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

$messageHtml = '';

if (!$db) {
    $messageHtml = '<p style="color: red;">Database is currently unavailable.</p>';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $longUrl = trim($_POST['long_url'] ?? '');

    if (!isSafeHttpUrl($longUrl)) {
        http_response_code(400);
        $messageHtml = '<p style="color: red;">Invalid URL. Only http:// and https:// URLs are allowed.</p>';
    } else {
        $shortCode = generateShortCode();

        $stmt = $db->prepare("INSERT INTO shorten_urls (long_url, short_code) VALUES (?, ?)");
        if ($stmt) {
            $stmt->bind_param("ss", $longUrl, $shortCode);
            if ($stmt->execute()) {
                $safeUrl = htmlspecialchars("https://sibeux.my.id/shorten/$shortCode", ENT_QUOTES, 'UTF-8');
                $messageHtml = "Shortened URL: <a href='$safeUrl'>$safeUrl</a>";
            } else {
                error_log('Shorten insert failed: ' . $stmt->error);
                http_response_code(500);
                $messageHtml = '<p style="color: red;">Failed to shorten URL.</p>';
            }
            $stmt->close();
        } else {
            error_log('Shorten prepare failed: ' . $db->error);
            http_response_code(500);
            $messageHtml = '<p style="color: red;">Failed to shorten URL.</p>';
        }
    }
} else {
    // Mendapatkan kode dari URL
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $parts = explode('/', trim($requestPath, '/'));
    $shortCode = end($parts);

    if (!empty($shortCode) && $shortCode !== 'shorten' && $shortCode !== 'index.php') {
        $stmt = $db->prepare("SELECT long_url FROM shorten_urls WHERE short_code = ?");
        if ($stmt) {
            $stmt->bind_param("s", $shortCode);
            $stmt->execute();
            $stmt->bind_result($longUrl);

            if ($stmt->fetch() && isSafeHttpUrl($longUrl)) {
                $stmt->close();
                $db->close();
                header("Location: " . $longUrl, true, 302);
                exit();
            } else {
                http_response_code(404);
                $messageHtml = '<p>URL not found</p>';
            }
            $stmt->close();
        }
    }
}

if ($db instanceof mysqli) {
    $db->close();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>URL Shortener</title>
</head>

<body>
    <h1>URL Shortener</h1>
    <?php echo $messageHtml; ?>
    <form method="POST" action="">
        <input type="url" name="long_url" placeholder="https://example.com" required>
        <button type="submit">Shorten</button>
    </form>
</body>

</html>
