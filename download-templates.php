<?php

function shouldExtractTemplateEntry(string $entry): bool
{
    static $exactFiles = [
        'templates/css/styles.min.css' => true,
        'templates/css/icons.css' => true,
        'templates/js/defaultmenu.min.js' => true,
        'templates/js/main.js' => true,
        'templates/js/i18n/id.json' => true,
        'templates/libs/bootstrap/css/bootstrap.min.css' => true,
        'templates/libs/bootstrap/js/bootstrap.min.js' => true,
        'templates/libs/sweetalert2/sweetalert2.min.css' => true,
        'templates/libs/sweetalert2/sweetalert2.min.js' => true,
        'templates/libs/jquery/dist/jquery.min.js' => true,
        'templates/libs/moment/moment.js' => true,
        'templates/libs/@popperjs/core/umd/popper.min.js' => true,
        'templates/libs/choices.js/public/assets/styles/choices.min.css' => true,
        'templates/libs/choices.js/public/assets/scripts/choices.min.js' => true,
        'templates/libs/cleave.js/cleave.min.js' => true,
        'templates/libs/apexcharts/apexcharts.min.js' => true,
        'templates/libs/datatables/datatables.min.js' => true,
        'templates/libs/datatables/datatables.min.css' => true,
        'templates/icon-fonts/bootstrap-icons/icons/font/bootstrap-icons.css' => true,
        'templates/icon-fonts/boxicons/css/boxicons.css' => true,
        'templates/icon-fonts/feather/feather.css' => true,
        'templates/icon-fonts/fontawesome-free/css/all.min.css' => true,
        'templates/icon-fonts/ionicons/css/ionicons.min.css' => true,
        'templates/icon-fonts/line-awesome/1.3.0/css/line-awesome.css' => true,
        'templates/icon-fonts/materialdesignicons/css/materialdesignicons.css' => true,
        'templates/icon-fonts/RemixIcons/fonts/remixicon.css' => true,
        'templates/icon-fonts/simple-line-icons/simple-line-icons.css' => true,
        'templates/icon-fonts/tabler-icons/iconfont/tabler-icons.css' => true,
        'templates/icon-fonts/themify/themify.css' => true,
        'templates/icon-fonts/typicons.font/typicons.css' => true,
    ];

    static $fontDirs = [
        'templates/icon-fonts/bootstrap-icons/icons/font/fonts/' => true,
        'templates/icon-fonts/boxicons/fonts/' => true,
        'templates/icon-fonts/feather/fonts/feather/' => true,
        'templates/icon-fonts/fontawesome-free/webfonts/' => true,
        'templates/icon-fonts/ionicons/fonts/' => true,
        'templates/icon-fonts/line-awesome/1.3.0/fonts/' => true,
        'templates/icon-fonts/materialdesignicons/fonts/' => true,
        'templates/icon-fonts/RemixIcons/fonts/' => true,
        'templates/icon-fonts/simple-line-icons/fonts/' => true,
        'templates/icon-fonts/tabler-icons/iconfont/fonts/' => true,
        'templates/icon-fonts/themify/fonts/' => true,
        'templates/icon-fonts/typicons.font/' => true,
    ];

    static $fontExtensions = ['woff2', 'woff', 'ttf'];

    $normalized = str_replace('\\', '/', $entry);
    if (
        $normalized === '' ||
        str_ends_with($normalized, '/') ||
        str_contains($normalized, '..') ||
        str_contains($normalized, 'Zone.Identifier')
    ) {
        return false;
    }

    $path = ltrim($normalized, './');
    if (isset($exactFiles[$path])) {
        return true;
    }

    $dir = dirname($path) . '/';
    if (!isset($fontDirs[$dir])) {
        return false;
    }

    return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $fontExtensions, true);
}

/**
 * Extract only the allowlisted template files from the zip archive.
 *
 * @return array{count: int, bytes: int}
 */
function extractTemplates(string $zipFile, string $publicDir): array
{
    $zip = new ZipArchive;
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException('Failed to open zip archive.');
    }

    $baseDir = rtrim($publicDir, '/');
    $count = 0;
    $bytes = 0;

    try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            if ($rawName === false || !shouldExtractTemplateEntry($rawName)) {
                continue;
            }

            $path = ltrim(str_replace('\\', '/', $rawName), './');
            $dest = $baseDir . '/' . $path;
            $parentDir = dirname($dest);

            if (!is_dir($parentDir) && !mkdir($parentDir, 0755, true) && !is_dir($parentDir)) {
                throw new RuntimeException("Failed to create directory: $parentDir");
            }

            $in = $zip->getStream($rawName);
            if ($in === false) {
                throw new RuntimeException("Failed to read zip entry: $rawName");
            }

            $out = fopen($dest, 'wb');
            if ($out === false) {
                fclose($in);
                throw new RuntimeException("Failed to open destination file: $dest");
            }

            $copied = stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);

            if ($copied === false) {
                throw new RuntimeException("Failed to write destination file: $dest");
            }

            $count++;
            $bytes += $copied;
        }
    } finally {
        $zip->close();
    }

    return ['count' => $count, 'bytes' => $bytes];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $targetDir = __DIR__ . '/public/templates';
    $checkFile = $targetDir . '/js/main.js';

    if (file_exists($checkFile)) {
        echo "Templates already present at public/templates, skipping download.\n";
        exit(0);
    }

    echo "=== Downloading templates from Google Drive ===\n";

    $fileId = '1JWO4uBdn4bjp7cZk75SNBzyx-DHZNGPZ';
    $cookieFile = sys_get_temp_dir() . '/gdrive_cookies_' . uniqid() . '.txt';
    $zipFile = sys_get_temp_dir() . '/templates_' . uniqid() . '.zip';

    $url = 'https://drive.google.com/uc?export=download&id=' . $fileId;

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
    $html = curl_exec($ch);
    curl_close($ch);

    if (preg_match('/name="uuid" value="([^"]+)"/', $html, $matches)) {
        $uuid = $matches[1];
        $downloadUrl = 'https://drive.usercontent.google.com/download?id=' . $fileId . '&export=download&confirm=t&uuid=' . $uuid;
    } else {
        $downloadUrl = $url;
    }

    echo "Downloading archive...\n";

    $fp = fopen($zipFile, 'w+');
    $ch = curl_init($downloadUrl);
    curl_setopt($ch, CURLOPT_TIMEOUT, 300);
    curl_setopt($ch, CURLOPT_FILE, $fp);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
    curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    fclose($fp);
    @unlink($cookieFile);

    if (!file_exists($zipFile) || filesize($zipFile) < 1000000) {
        echo "ERROR: Download failed or file too small (HTTP $httpCode).\n";
        @unlink($zipFile);
        exit(1);
    }

    echo "Downloaded " . round(filesize($zipFile) / (1024 * 1024), 2) . " MB. Extracting required assets...\n";

    try {
        $result = extractTemplates($zipFile, __DIR__ . '/public');
    } catch (RuntimeException $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
        @unlink($zipFile);
        exit(1);
    }

    @unlink($zipFile);

    if ($result['count'] === 0 || !file_exists($checkFile)) {
        echo "ERROR: Extracted templates are incomplete ({$result['count']} files).\n";
        exit(1);
    }

    $extractedMb = round($result['bytes'] / (1024 * 1024), 2);
    echo "Extracted {$result['count']} template files ({$extractedMb} MB) to public/templates!\n";
}
