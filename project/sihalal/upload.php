<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $target_dir = "uploads/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0755, true);
    }

    $uploaded_files = [];
    $errors = [];
    $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
    $allowed_mime = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($_FILES['file']['name']) || !is_array($_FILES['file']['name'])) {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "No files uploaded."]);
        exit;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    foreach ($_FILES['file']['name'] as $key => $name) {
        $upload_error = $_FILES['file']['error'][$key] ?? UPLOAD_ERR_NO_FILE;
        $file_size = $_FILES['file']['size'][$key] ?? 0;
        $file_tmp = $_FILES['file']['tmp_name'][$key] ?? '';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if ($upload_error !== UPLOAD_ERR_OK || !is_uploaded_file($file_tmp)) {
            $errors[] = ["status" => "error", "message" => "Upload failed for a file."];
            continue;
        }

        if ($file_size > 2000000) {
            $errors[] = ["status" => "error", "message" => "File is too large (max 2MB)."];
            continue;
        }

        if (!in_array($ext, $allowed_ext, true)) {
            $errors[] = ["status" => "error", "message" => "Invalid image extension."];
            continue;
        }

        $detected_mime = $finfo->file($file_tmp);
        if (!isset($allowed_mime[$detected_mime]) || @getimagesize($file_tmp) === false) {
            $errors[] = ["status" => "error", "message" => "Invalid image content."];
            continue;
        }

        $safe_filename = bin2hex(random_bytes(16)) . '.' . $allowed_mime[$detected_mime];
        $target_file = $target_dir . $safe_filename;

        if (move_uploaded_file($file_tmp, $target_file)) {
            $uploaded_files[] = ["status" => "success", "message" => "File uploaded successfully.", "url" => $target_file];
        } else {
            $errors[] = ["status" => "error", "message" => "There was an error saving the file."];
        }
    }

    echo json_encode(["uploaded_files" => $uploaded_files, "errors" => $errors]);
} else {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Invalid request."]);
}
