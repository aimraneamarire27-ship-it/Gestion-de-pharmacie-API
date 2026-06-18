<?php
class fileHandler
{
    public static function profileImageHandle($image)
    {
        if (!isset($image) || $image['error'] !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmp_path = $image['tmp_name'];
        $extension = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($extension, $allowed_extensions)) {
            return null;
        }

        $unique_id = bin2hex(random_bytes(16));
        $clean_name = $unique_id . "." . $extension;
        $output = __DIR__ . "/../../upload/profiles/" . $clean_name;

        if (move_uploaded_file($tmp_path, $output)) {
            return "upload/profiles/" . $clean_name;
        }
        return null;
    }

    public static function productImageHandle($image)
    {
        if (!isset($image) || $image['error'] !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmp_path = $image['tmp_name'];
        $extension = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($extension, $allowed_extensions)) {
            return null;
        }

        $unique_id = bin2hex(random_bytes(16));
        $clean_name = $unique_id . "." . $extension;
        $output = __DIR__ . "/../../upload/product/" . $clean_name;

        if (move_uploaded_file($tmp_path, $output)) {
            return "upload/product/" . $clean_name;
        }
        return null;
    }

    public static function categoryImageHandle($image)
    {
        if (!isset($image) || $image['error'] !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmp_path = $image['tmp_name'];
        $extension = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($extension, $allowed_extensions)) {
            return null;
        }

        $unique_id = bin2hex(random_bytes(16));
        $clean_name = $unique_id . "." . $extension;
        $output = __DIR__ . "/../../upload/categorie/" . $clean_name;

        if (move_uploaded_file($tmp_path, $output)) {
            return "upload/categorie/" . $clean_name;
        }
        return null;
    }
}
