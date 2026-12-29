<?php
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (isset($data['filenames']) && is_array($data['filenames'])) {
        $target_dir = __DIR__ . '/uploads/';
        $real_base = realpath($target_dir);
        $allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
        $deleted_files = [];
        $errors = [];

        foreach ($data['filenames'] as $filename) {
            if (!is_string($filename)) {
                $errors[] = ["status" => "error", "message" => "Invalid filename."];
                continue;
            }
            $clean_name = basename($filename);
            $ext = strtolower(pathinfo($clean_name, PATHINFO_EXTENSION));
            if ($clean_name === '' || $clean_name[0] === '.' || !in_array($ext, $allowed_ext, true)) {
                $errors[] = ["status" => "error", "message" => "Invalid filename."];
                continue;
            }

            $target_file = $target_dir . $clean_name;
            $real_target = realpath($target_file);

            if ($real_base !== false && $real_target !== false && strpos($real_target, $real_base . DIRECTORY_SEPARATOR) === 0 && is_file($real_target)) {
                if (unlink($real_target)) {
                    $deleted_files[] = ["status" => "success", "message" => "File deleted successfully."];
                } else {
                    $errors[] = ["status" => "error", "message" => "Could not delete file."];
                }
            } else {
                $errors[] = ["status" => "error", "message" => "File does not exist."];
            }
        }

        echo json_encode(["deleted_files" => $deleted_files, "errors" => $errors]);
    } else {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "No filenames specified or invalid format."]);
    }
} else {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Invalid request."]);
}
