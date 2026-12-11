<?php
http_response_code(429);
$view = new \App\Core\View();
$view->layout('layouts/public', ['title' => __('429 - Too Many Requests')]);
$view->render('errors/_card', [
    'code' => '429',
    'heading' => __('Too Many Requests'),
    'message' => __('You have made too many requests. Please try again later.'),
]);
