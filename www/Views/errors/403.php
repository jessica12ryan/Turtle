<?php
http_response_code(403);
$view = new \App\Core\View();
$view->layout('layouts/public', ['title' => __('403 - Forbidden')]);
$view->render('errors/_card', [
    'code' => '403',
    'heading' => __('Access Denied'),
    'message' => __("You don't have permission to access this page."),
]);
