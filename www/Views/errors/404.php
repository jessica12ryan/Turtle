<?php
http_response_code(404);
$view = new \App\Core\View();
$view->layout('layouts/public', ['title' => __('404 - Not Found')]);
$view->render('errors/_card', [
    'code' => '404',
    'heading' => __('Page Not Found'),
    'message' => __("The page you're looking for doesn't exist."),
]);
