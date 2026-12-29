<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Image Viewer and Downloader</title>
</head>

<body>
    <h1>Image Viewer and Downloader</h1>
    <form method="post" action="">
        <label for="base_url">Base URL (without index):</label><br>
        <input type="url" id="base_url" name="base_url" placeholder="https://example.com/image" required><br><br>

        <label for="image_count">Number of Images (max 20):</label><br>
        <input type="number" id="image_count" name="image_count" min="1" max="20" required><br><br>

        <label for="extension">Image Extension:</label><br>
        <select id="extension" name="extension" required>
            <option value="jpg">JPG</option>
            <option value="png">PNG</option>
            <option value="webp">WEBP</option>
            <option value="gif">GIF</option>
        </select><br><br>

        <button type="submit">Generate</button>
    </form>

    <?php
    function isSafeExternalUrl($url)
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        $host = $parts['host'] ?? '';
        if ($host === '') {
            return false;
        }
        // Reject private/reserved/loopback IPs to prevent SSRF
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        return true;
    }

    function fetch_image($url)
    {
        if (!isSafeExternalUrl($url)) {
            return false;
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        curl_setopt($ch, CURLOPT_USERAGENT, "Mozilla/5.0");

        $image_content = curl_exec($ch);

        if (curl_errno($ch)) {
            error_log('image-downloader cURL error: ' . curl_error($ch));
            curl_close($ch);
            return false;
        }

        $content_type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        curl_close($ch);

        $allowed_types = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        $mime_only = strtolower(trim(explode(';', $content_type)[0]));
        if (!in_array($mime_only, $allowed_types, true)) {
            return false;
        }

        return $image_content;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $base_url = rtrim(trim($_POST['base_url'] ?? ''), '/');
        $image_count = max(1, min(20, (int) ($_POST['image_count'] ?? 0)));
        $extension = strtolower($_POST['extension'] ?? '');
        $allowed_extensions = ['jpg', 'png', 'webp', 'gif'];

        if (!in_array($extension, $allowed_extensions, true)) {
            echo "<p style='color: red;'>Invalid extension.</p>";
        } elseif (!isSafeExternalUrl($base_url)) {
            echo "<p style='color: red;'>Invalid or disallowed base URL.</p>";
        } else {
            echo "<h2>Generated Images:</h2>";
            echo "<div style='display: flex; flex-wrap: wrap;'>";

            $image_urls = [];
            for ($i = 1; $i <= $image_count; $i++) {
                $image_url = $base_url . "/" . $i . "." . $extension;
                $image_urls[] = $image_url;
                $safe_url = htmlspecialchars($image_url, ENT_QUOTES, 'UTF-8');
                echo "<div style='margin: 10px;'>";
                echo "<img src='$safe_url' alt='Image $i' style='width: 150px; height: auto; display: block;'>";
                echo "</div>";
            }

            echo "</div>";

            $zip_file = 'images_' . bin2hex(random_bytes(8)) . '.zip';
            $zip = new ZipArchive;

            if ($zip->open($zip_file, ZipArchive::CREATE) === TRUE) {
                foreach ($image_urls as $index => $url) {
                    $image_content = fetch_image($url);
                    if ($image_content !== false) {
                        $zip->addFromString("image-" . ($index + 1) . ".$extension", $image_content);
                    } else {
                        $safe_url = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
                        echo "<p style='color: red;'>Failed to fetch valid image: $safe_url</p>";
                    }
                }
                $zip->close();

                $safe_zip = htmlspecialchars($zip_file, ENT_QUOTES, 'UTF-8');
                echo "<a href='$safe_zip' download>Download All Images</a>";
            } else {
                echo "<p style='color: red;'>Failed to create zip file.</p>";
            }
        }
    }
    ?>
</body>

</html>
