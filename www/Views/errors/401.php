<?php
http_response_code(401);
$view = new \App\Core\View();
$view->layout('layouts/public', ['title' => __('401 - Unauthorized')]);
$view->render('errors/_card', [
    'code' => '401',
    'heading' => __('Unauthorized'),
    'message' => __('You need to sign in to access this page.'),
]);
