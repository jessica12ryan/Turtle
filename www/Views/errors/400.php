<?php
http_response_code(400);
$view = new \App\Core\View();
$view->layout('layouts/public', ['title' => __('400 - Bad Request')]);
$view->render('errors/_card', [
    'code' => '400',
    'heading' => __('Bad Request'),
    'message' => __('The request could not be understood. Please check your input and try again.'),
]);
