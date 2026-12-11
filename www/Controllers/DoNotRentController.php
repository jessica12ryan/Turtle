<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Validator;
use App\Core\View;

class DoNotRentController
{
    private function requireStaff(): array
    {
        $user = Auth::instance()->user();
        if (!$user || !is_staff_access_user($user)) {
            http_response_code(403);
            require base_path('www/Views/errors/403.php');
            exit;
        }
        return $user;
    }

    public function index(): void
    {
        $user = $this->requireStaff();
        $entries = Database::fetchAll(
            "SELECT d.*, u.name as created_by_name, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
             FROM do_not_rent_entries d JOIN users u ON u.id = d.created_by
             ORDER BY d.name ASC, d.created_at DESC"
        );

        $view = new View();
        $view->layout('layouts/main', ['title' => 'Do Not Rent List']);
        $view->render('do_not_rent/index', compact('entries', 'user'));
    }

    public function create(): void
    {
        $this->requireStaff();
        $canViewId = can('dnr.view_id');
        $canViewComments = can('dnr.view_comments');
        $view = new View();
        $view->layout('layouts/main', ['title' => 'Add to Do Not Rent List']);
        $view->render('do_not_rent/create', compact('canViewId', 'canViewComments'));
    }

    public function store(): void
    {
        $user = $this->requireStaff();
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
                'name' => 'required|max:255',
                'comment' => 'max:5000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/do-not-rent/create');
        }

        $name = trim((string)($_POST['name'] ?? ''));
        $comment = can('dnr.view_comments') ? trim((string)($_POST['comment'] ?? '')) : '';

        try {
            $id = Database::insert(
                "INSERT INTO do_not_rent_entries (name, comment, created_by, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())",
                [$name, $comment, (int)$user['id']]
            );
        } catch (\Throwable $e) {
            \App\Core\Logger::error('DoNotRentController@store insert failed: ' . $e->getMessage());
            flash('error', __('Failed to add entry. Please try again.'));
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/do-not-rent/create');
        }

        if (can('dnr.view_id') && $this->hasUploadedIdFile()) {
            $file = $this->storeIdFile((int)$id);
            if ($file === null) {
                Database::execute("DELETE FROM do_not_rent_entries WHERE id = ?", [$id]);
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/do-not-rent/create');
            }
            Database::execute(
                "UPDATE do_not_rent_entries SET id_file_path = ?, original_name = ?, mime_type = ?, file_size = ? WHERE id = ?",
                [$file['file_path'], $file['original_name'], $file['mime_type'], $file['file_size'], $id]
            );
        }

        log_activity('do_not_rent.created', "Do Not Rent entry '{$name}' added");
        flash('success', __('Entry added to Do Not Rent list.'));
        redirect('/do-not-rent');
    }

    public function edit(int $id): void
    {
        $this->requireStaff();
        $entry = $this->findEntry($id);
        if (!$entry) {
            $this->notFound();
            return;
        }
        if (!can_modify_resource($entry)) {
            $this->forbidden();
            return;
        }

        $canViewId = can('dnr.view_id');
        $canViewComments = can('dnr.view_comments');
        $view = new View();
        $view->layout('layouts/main', ['title' => 'Edit Do Not Rent Entry']);
        $view->render('do_not_rent/edit', compact('entry', 'canViewId', 'canViewComments'));
    }

    public function update(int $id): void
    {
        $this->requireStaff();
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $entry = $this->findEntry($id);
        if (!$entry) {
            $this->notFound();
            return;
        }
        if (!can_modify_resource($entry)) {
            $this->forbidden();
            return;
        }
        $canViewId = can('dnr.view_id');
        $canViewComments = can('dnr.view_comments');

        $validator = new Validator();
        if (
            !$validator->validate($_POST, [
                'name' => 'required|max:255',
                'comment' => 'max:5000',
            ])
        ) {
            $_SESSION['_errors'] = $validator->errors();
            $_SESSION['_old'] = safe_old_input($_POST);
            redirect('/do-not-rent/' . $id . '/edit');
        }

        $name = trim((string)($_POST['name'] ?? ''));
        $comment = $canViewComments ? trim((string)($_POST['comment'] ?? '')) : (string) ($entry['comment'] ?? '');
        $filePath = $entry['id_file_path'] ?? null;
        $originalName = $entry['original_name'] ?? null;
        $mimeType = $entry['mime_type'] ?? null;
        $fileSize = $entry['file_size'] ?? null;

        $removeId = $canViewId && !empty($_POST['remove_id_file']);
        if ($removeId && $filePath) {
            $this->deleteIdFile($entry);
            $filePath = $originalName = $mimeType = $fileSize = null;
        }

        if ($canViewId && $this->hasUploadedIdFile()) {
            $file = $this->storeIdFile($id);
            if ($file === null) {
                $_SESSION['_old'] = safe_old_input($_POST);
                redirect('/do-not-rent/' . $id . '/edit');
            }
            if (!empty($entry['id_file_path'])) {
                $this->deleteIdFile($entry);
            }
            $filePath = $file['file_path'];
            $originalName = $file['original_name'];
            $mimeType = $file['mime_type'];
            $fileSize = $file['file_size'];
        }

        Database::execute(
            "UPDATE do_not_rent_entries SET name = ?, comment = ?, id_file_path = ?, original_name = ?, mime_type = ?, file_size = ?, updated_at = NOW() WHERE id = ?",
            [$name, $comment, $filePath, $originalName, $mimeType, $fileSize, $id]
        );

        log_activity('do_not_rent.updated', "Do Not Rent entry '{$name}' updated");
        flash('success', __('Do Not Rent entry updated.'));
        redirect('/do-not-rent');
    }

    public function destroy(int $id): void
    {
        $this->requireStaff();
        if (!verify_csrf($_POST['_csrf'] ?? '')) {
            flash('error', __('Invalid form token. Please try again.'));
            redirectBack();
        }
        $entry = $this->findEntry($id);
        if (!$entry) {
            $this->notFound();
            return;
        }
        if (!can_modify_resource($entry)) {
            $this->forbidden();
            return;
        }

        log_activity('do_not_rent.deleted', "Do Not Rent entry '" . ($entry['name'] ?? '') . "' deleted");
        $this->deleteIdFile($entry);
        Database::execute("DELETE FROM do_not_rent_entries WHERE id = ?", [$id]);
        flash('success', __('Do Not Rent entry deleted.'));
        redirect('/do-not-rent');
    }

    public function view(int $id): void
    {
        $this->requireStaff();
        if (!can('dnr.view_id')) {
            $this->forbidden();
            return;
        }
        $entry = Database::fetch("SELECT * FROM do_not_rent_entries WHERE id = ?", [$id]);
        if (!$entry) {
            $this->notFound();
            return;
        }
        $realFull = $this->resolveEntryFile($entry);
        if ($realFull === null) {
            $this->notFound();
            return;
        }
        $this->serveFile($realFull, $entry, 'inline');
    }

    public function download(int $id): void
    {
        $this->requireStaff();
        if (!can('dnr.view_id')) {
            $this->forbidden();
            return;
        }
        $entry = Database::fetch("SELECT * FROM do_not_rent_entries WHERE id = ?", [$id]);
        if (!$entry) {
            $this->notFound();
            return;
        }
        $realFull = $this->resolveEntryFile($entry);
        if ($realFull === null) {
            $this->notFound();
            return;
        }
        $this->serveFile($realFull, $entry, 'attachment');
    }

    public function comment(int $id): void
    {
        $this->requireStaff();
        if (!can('dnr.view_comments')) {
            $this->forbidden();
            return;
        }
        $entry = Database::fetch("SELECT comment FROM do_not_rent_entries WHERE id = ?", [$id]);
        if (!$entry) {
            $this->notFound();
            return;
        }
        header('Content-Type: text/plain; charset=UTF-8');
        echo (string)($entry['comment'] ?? '');
    }

    private function serveFile(string $realFull, array $entry, string $disposition): void
    {
        $mime = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($realFull)));
        if ($mime === '' || str_contains($mime, "\r") || str_contains($mime, "\n")) {
            $mime = 'application/octet-stream';
        }
        $name = sanitize_filename((string)($entry['original_name'] ?? basename($realFull)));
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . $disposition . '; filename="' . str_replace('"', '', $name) . '"');
        header('Content-Length: ' . (string)filesize($realFull));
        readfile($realFull);
        exit;
    }

    private function findEntry(int $id): ?array
    {
        $entry = Database::fetch(
            "SELECT d.*, u.role as created_by_role, u.secondary_roles as created_by_secondary_roles
             FROM do_not_rent_entries d
             LEFT JOIN users u ON u.id = d.created_by
             WHERE d.id = ?",
            [$id]
        );
        return $entry ?: null;
    }

    private function resolveEntryFile(array $entry): ?string
    {
        $path = (string)($entry['id_file_path'] ?? '');
        if ($path === '') {
            return null;
        }
        return resolve_secure_path($path, base_path('storage/uploads/do_not_rent'));
    }

    private function hasUploadedIdFile(): bool
    {
        return isset($_FILES['id_file'])
            && is_array($_FILES['id_file'])
            && (int)($_FILES['id_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
            && (string)($_FILES['id_file']['name'] ?? '') !== '';
    }

    private function storeIdFile(int $entryId): ?array
    {
        if (!$this->hasUploadedIdFile()) {
            return null;
        }

        $file = $_FILES['id_file'];
        $name = (string)($file['name'] ?? '');
        $tmpName = (string)($file['tmp_name'] ?? '');
        $size = (int)($file['size'] ?? 0);

        $actualSize = @filesize($tmpName);
        if ($size > 10 * 1024 * 1024 || $actualSize === false || $actualSize > 10 * 1024 * 1024) {
            flash('error', __('File must be smaller than 10 MB.'));
            return null;
        }

        $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'pdf'];
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true)) {
            flash('error', __('ID file must be an image or PDF.'));
            return null;
        }

        $prepared = prepare_image_upload(['tmp_name' => $tmpName]);
        if ($prepared === null) {
            $detectedType = strtolower((string)((new \finfo(FILEINFO_MIME_TYPE))->file($tmpName)));
            $allowedMimes = ['application/pdf', 'image/heic', 'image/heif'];
            if (!in_array($detectedType, $allowedMimes, true)) {
                flash('error', __('ID file must be an image or PDF.'));
                return null;
            }
            $prepared = ['tmp_name' => $tmpName, 'mime' => $detectedType, 'ext' => $ext, 'converted' => false];
        }

        $uploadDir = base_path('storage/uploads/do_not_rent/' . $entryId);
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
            'file_path' => 'storage/uploads/do_not_rent/' . $entryId . '/' . $filename,
            'original_name' => $name,
            'mime_type' => $prepared['mime'],
            'file_size' => $actualSize,
        ];
    }

    private function deleteIdFile(array $entry): void
    {
        $filePath = (string)($entry['id_file_path'] ?? '');
        if ($filePath === '') {
            return;
        }
        $fullPath = base_path($filePath);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
        $dir = dirname($fullPath);
        if (is_dir($dir)) {
            @rmdir($dir);
        }
    }

    private function notFound(): void
    {
        http_response_code(404);
        require base_path('www/Views/errors/404.php');
    }

    private function forbidden(): void
    {
        http_response_code(403);
        require base_path('www/Views/errors/403.php');
    }
}
