<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Core\Validator;

class ResourceController
{
    private ?string $tableCreateError = null;

    private function ensureTableExists(): void
    {
        $pdo = \App\Core\Database::instance()->getConnection();

        try {
            Database::execute("SELECT 1 FROM resources LIMIT 1");
        } catch (\Throwable $e) {
            try {
                $pdo->exec("CREATE TABLE IF NOT EXISTS resources (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    title VARCHAR(255) NOT NULL,
                    url VARCHAR(500) DEFAULT NULL,
                    description TEXT,
                    type VARCHAR(20) NOT NULL DEFAULT 'general',
                    file_path VARCHAR(500) DEFAULT NULL,
                    original_name VARCHAR(255) DEFAULT NULL,
                    mime_type VARCHAR(100) DEFAULT NULL,
                    file_size INT UNSIGNED DEFAULT NULL,
                    created_by INT NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (\Throwable $e2) {
                $this->tableCreateError = $e2->getMessage();
                \App\Core\Logger::error('ResourceController ensureTableExists failed: ' . $e2->getMessage());
                return;
            }

            try {
                $pdo->exec("ALTER TABLE resources ADD CONSTRAINT fk_resources_created_by FOREIGN KEY (created_by) REFERENCES users(id)");
            } catch (\Throwable $e4) {
                \App\Core\Logger::error('ResourceController ensureTableExists FK failed: ' . $e4->getMessage());
            }
        }

        // Idempotent column upgrades for existing installs.
        $alters = [
            "ALTER TABLE resources ADD COLUMN type VARCHAR(20) NOT NULL DEFAULT 'general' AFTER description",
            "ALTER TABLE resources MODIFY COLUMN url VARCHAR(500) DEFAULT NULL",
            "ALTER TABLE resources ADD COLUMN file_path VARCHAR(500) DEFAULT NULL AFTER type",
            "ALTER TABLE resources ADD COLUMN original_name VARCHAR(255) DEFAULT NULL AFTER file_path",
            "ALTER TABLE resources ADD COLUMN mime_type VARCHAR(100) DEFAULT NULL AFTER original_name",
            "ALTER TABLE resources ADD COLUMN file_size INT UNSIGNED DEFAULT NULL AFTER mime_type",
        ];
        foreach ($alters as $sql) {
            try {
                $pdo->exec($sql);
            } catch (\Throwable $e) {
                // Column may already exist / be in desired form.
            }
        }
    }

    public function index(): void
    {
        try {
            $this->ensureTableExists();
            $generalLinks = Database::fetchAll(
                "SELECT r.*, u.name as created_by_name, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
                 FROM resources r JOIN users u ON u.id = r.created_by
                 WHERE r.type = 'general' ORDER BY r.title"
            );
            $staffLinks = Database::fetchAll(
                "SELECT r.*, u.name as created_by_name, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
                 FROM resources r JOIN users u ON u.id = r.created_by
                 WHERE r.type = 'staff' ORDER BY r.title"
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('ResourceController@index query failed: ' . $e->getMessage());
            $generalLinks = [];
            $staffLinks = [];
        }

        $auth = \App\Core\Auth::instance();
        $user = $auth->user();
        $isStaff = $user && is_staff_access_user($user);

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Resources']);
        $view->render('resources/index', compact('generalLinks', 'staffLinks', 'isStaff'));
    }

    public function create(): void
    {
        $view = new View();
        $view->layout('layouts/main', ['title' => 'Add Resource']);
        $view->render('resources/create');
    }

    public function store(): void
    {
        $this->ensureTableExists();
        if (!isset($_POST['_csrf']) || !verify_csrf($_POST['_csrf'])) {
            flash('error', __('Invalid security token.'));
            redirect('/resources/create');
        }

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'title' => 'required|max:255',
            'url' => 'max:500',
            'description' => 'max:1000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/resources/create');
        }

        $url = trim((string)($_POST['url'] ?? ''));
        $hasFile = $this->hasUploadedResourceFile();
        if ($url === '' && !$hasFile) {
            flash('error', __('Please provide a URL or upload a file.'));
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/resources/create');
        }

        if ($url !== '') {
            if (!preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }
            if (strlen($url) > 500) {
                flash('error', __('URL must not exceed 500 characters.'));
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/resources/create');
            }
        } else {
            $url = null;
        }

        $userId = Auth::instance()->id();
        if (!$userId) {
            flash('error', __('Your session has expired. Please log in again.'));
            redirect('/login');
        }

        $type = in_array($_POST['type'] ?? '', ['general', 'staff']) ? $_POST['type'] : 'general';

        try {
            $resourceId = Database::insert(
                "INSERT INTO resources (title, url, description, type, file_path, original_name, mime_type, file_size, created_by) VALUES (?, ?, ?, ?, NULL, NULL, NULL, NULL, ?)",
                [$_POST['title'], $url, $_POST['description'] ?? '', $type, $userId]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('ResourceController@store insert failed: ' . $e->getMessage());
            if ($this->tableCreateError) {
                \App\Core\Logger::error('ResourceController@store table creation error: ' . $this->tableCreateError);
            }
            flash('error', __('Failed to add resource. Please try again.'));
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/resources/create');
        }

        if ($hasFile) {
            $file = $this->storeResourceFile((int)$resourceId);
            if ($file === null) {
                Database::execute("DELETE FROM resources WHERE id = ?", [$resourceId]);
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/resources/create');
            }
            Database::execute(
                "UPDATE resources SET url = NULL, file_path = ?, original_name = ?, mime_type = ?, file_size = ? WHERE id = ?",
                [$file['file_path'], $file['original_name'], $file['mime_type'], $file['file_size'], $resourceId]
            );
        }

        log_activity('resource.created', "Resource '{$_POST['title']}' added");
        flash('success', __('Resource added successfully.'));
        redirect('/resources');
    }

    public function edit(int $id): void
    {
        $this->ensureTableExists();
        $link = Database::fetch(
            "SELECT r.*, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
             FROM resources r LEFT JOIN users u ON u.id = r.created_by
             WHERE r.id = ?",
            [$id]
        );
        if (!$link) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        if (!can_modify_resource($link)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Edit Resource']);
        $view->render('resources/edit', compact('link'));
    }

    public function update(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTableExists();
        $link = Database::fetch(
            "SELECT r.*, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
             FROM resources r LEFT JOIN users u ON u.id = r.created_by
             WHERE r.id = ?",
            [$id]
        );
        if (!$link) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        if (!can_modify_resource($link)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
            'title' => 'required|max:255',
            'url' => 'max:500',
            'description' => 'max:1000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/resources/' . $id . '/edit');
        }

        $hasFile = $this->hasUploadedResourceFile();
        $url = trim((string)($_POST['url'] ?? ''));
        $existingFile = (string)($link['file_path'] ?? '');
        $existingUrl = trim((string)($link['url'] ?? ''));

        if ($url !== '') {
            if (!preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }
            if (strlen($url) > 500) {
                flash('error', __('URL must not exceed 500 characters.'));
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/resources/' . $id . '/edit');
            }
        }

        if (!$hasFile && $url === '' && $existingFile === '' && $existingUrl === '') {
            flash('error', __('Please provide a URL or upload a file.'));
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/resources/' . $id . '/edit');
        }

        $type = in_array($_POST['type'] ?? '', ['general', 'staff']) ? $_POST['type'] : 'general';

        $filePath = $link['file_path'] ?? null;
        $originalName = $link['original_name'] ?? null;
        $mimeType = $link['mime_type'] ?? null;
        $fileSize = $link['file_size'] ?? null;
        $finalUrl = $url !== '' ? $url : ($existingUrl !== '' ? $existingUrl : null);

        if ($hasFile) {
            $file = $this->storeResourceFile($id);
            if ($file === null) {
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/resources/' . $id . '/edit');
            }
            $this->deleteResourceFile($link);
            $filePath = $file['file_path'];
            $originalName = $file['original_name'];
            $mimeType = $file['mime_type'];
            $fileSize = $file['file_size'];
            $finalUrl = null;
        } elseif ($url !== '') {
            if ($existingFile !== '') {
                $this->deleteResourceFile($link);
            }
            $filePath = null;
            $originalName = null;
            $mimeType = null;
            $fileSize = null;
            $finalUrl = $url;
        }

        try {
            Database::execute(
                "UPDATE resources SET title = ?, url = ?, description = ?, type = ?, file_path = ?, original_name = ?, mime_type = ?, file_size = ?, updated_at = NOW() WHERE id = ?",
                [$_POST['title'], $finalUrl, $_POST['description'] ?? '', $type, $filePath, $originalName, $mimeType, $fileSize, $id]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('ResourceController@update failed: ' . $e->getMessage());
            flash('error', __('Failed to update resource. Please try again.'));
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/resources/' . $id . '/edit');
        }

        log_activity('resource.updated', "Resource '{$_POST['title']}' updated");
        flash('success', __('Resource updated successfully.'));
        redirect('/resources');
    }

    public function destroy(int $id): void
    {
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $this->ensureTableExists();
        $link = Database::fetch(
            "SELECT r.*, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
             FROM resources r LEFT JOIN users u ON u.id = r.created_by
             WHERE r.id = ?",
            [$id]
        );
        if (!$link) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }
        if (!can_modify_resource($link)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        log_activity('resource.deleted', "Resource '" . ($link['title'] ?? '') . "' deleted");
        $this->deleteResourceFile($link);
        Database::execute("DELETE FROM resources WHERE id = ?", [$id]);
        flash('success', __('Resource deleted successfully.'));
        redirect('/resources');
    }

    public function download(int $id): void
    {
        $this->ensureTableExists();
        $link = Database::fetch("SELECT * FROM resources WHERE id = ?", [$id]);
        if (!$link) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $viewer = Auth::instance()->user();
        if (($link['type'] ?? 'general') === 'staff' && !$viewer) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }
        if (($link['type'] ?? 'general') === 'staff' && !is_staff_access_user($viewer)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $filePath = (string)($link['file_path'] ?? '');
        if ($filePath === '') {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $fullPath = base_path(ltrim($filePath, '/'));
        $allowedBase = realpath(base_path('storage/uploads/resources'));
        $realFull = realpath($fullPath);
        if (
            $allowedBase === false
            || $realFull === false
            || !is_file($realFull)
            || !str_starts_with($realFull, rtrim($allowedBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        ) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $name = sanitize_filename((string)($link['original_name'] ?? basename($realFull)));
        $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($realFull)));
        if ($mime === '' || str_contains($mime, "\r") || str_contains($mime, "\n")) {
            $mime = 'application/octet-stream';
        }
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $name) . '"');
        header('Content-Length: ' . (string)filesize($realFull));
        readfile($realFull);
        exit;
    }

    public function view(int $id): void
    {
        $this->ensureTableExists();
        $link = Database::fetch("SELECT * FROM resources WHERE id = ?", [$id]);
        if (!$link) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $viewer = Auth::instance()->user();
        if (($link['type'] ?? 'general') === 'staff' && !$viewer) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }
        if (($link['type'] ?? 'general') === 'staff' && !is_staff_access_user($viewer)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            return;
        }

        $filePath = (string)($link['file_path'] ?? '');
        if ($filePath === '') {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $fullPath = base_path(ltrim($filePath, '/'));
        $allowedBase = realpath(base_path('storage/uploads/resources'));
        $realFull = realpath($fullPath);
        if (
            $allowedBase === false
            || $realFull === false
            || !is_file($realFull)
            || !str_starts_with($realFull, rtrim($allowedBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)
        ) {
            http_response_code(404);
            require base_path('www/Views/errors/404.php');
            return;
        }

        $name = sanitize_filename((string)($link['original_name'] ?? basename($realFull)));
        $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($realFull)));
        if ($mime === '' || str_contains($mime, "\r") || str_contains($mime, "\n")) {
            $mime = 'application/octet-stream';
        }
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $name) . '"');
        header('Content-Length: ' . (string)filesize($realFull));
        readfile($realFull);
        exit;
    }

    private function hasUploadedResourceFile(): bool
    {
        return isset($_FILES['resource_file'])
            && is_array($_FILES['resource_file'])
            && (int)($_FILES['resource_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && (string)($_FILES['resource_file']['name'] ?? '') !== '';
    }

    private function storeResourceFile(int $resourceId): ?array
    {
        if (!$this->hasUploadedResourceFile()) {
            return null;
        }

        $file = $_FILES['resource_file'];
        $name = (string)($file['name'] ?? '');
        $tmpName = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);

        $actualSize = @filesize($tmpName);
        if ($size > 10 * 1024 * 1024 || $actualSize === false || $actualSize > 10 * 1024 * 1024) {
            flash('error', __('File must be smaller than 10 MB.'));
            return null;
        }

        $allowedExts = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'txt', 'heic', 'heif'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            flash('error', __('File type is not allowed.'));
            return null;
        }

        $prepared = prepare_image_upload(['tmp_name' => $tmpName]);
        if ($prepared === null) {
            $detectedType = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmpName)));
            $allowedMimes = [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'text/plain',
            ];
            if (!in_array($detectedType, $allowedMimes, true)) {
                flash('error', __('File type is not allowed.'));
                return null;
            }
            $prepared = ['tmp_name' => $tmpName, 'mime' => $detectedType, 'ext' => $ext, 'converted' => false];
        }

        $uploadDir = base_path('storage/uploads/resources/' . $resourceId);
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            flash('error', __('Failed to store uploaded file.'));
            return null;
        }

        $filename = uniqid('', true) . '.' . $prepared['ext'];
        $destPath = $uploadDir . '/' . $filename;
        if (!store_image_upload($prepared, $destPath)) {
            flash('error', __('Failed to store uploaded file.'));
            return null;
        }

        return [
            'file_path' => 'storage/uploads/resources/' . $resourceId . '/' . $filename,
            'original_name' => $name,
            'mime_type' => $prepared['mime'],
            'file_size' => $actualSize,
        ];
    }

    private function deleteResourceFile(array $resource): void
    {
        $filePath = (string)($resource['file_path'] ?? '');
        if ($filePath === '') {
            return;
        }
        $fullPath = base_path($filePath);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
        $dir = dirname($fullPath);
        if (is_dir($dir)) {
            @rmdir($dir); // remove only if empty
        }
    }
}
