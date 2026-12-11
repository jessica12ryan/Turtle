<?php
http_response_code(500);

try {
    if (class_exists(\App\Core\View::class)) {
        $view = new \App\Core\View();
        $view->layout('layouts/public', ['title' => __('500 - Server Error')]);
        $view->render('errors/_card', [
            'code' => '500',
            'heading' => __('Something went wrong'),
            'message' => __('An unexpected error occurred. Please try again later.'),
        ]);
        return;
    }
} catch (\Throwable $e) {
    // Fall through to the dependency-safe static page below.
}

$year = date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <base href="/">
    <link rel="icon" type="image/svg+xml" href="/assets/logo-icon.svg">
    <link rel="icon" type="image/x-icon" href="/assets/favicon.ico" sizes="any">
    <link rel="stylesheet" href="/assets/css/turtle.css">
    <title>500 - Server Error</title>
</head>
<body class="bg-gray-100 min-h-screen flex flex-col">
    <header class="bg-white shadow-sm">
        <div class="max-w-6xl mx-auto px-4 py-4 flex items-center justify-between gap-4">
            <a href="/listings" class="flex items-center space-x-3 min-w-0">
                <img src="/assets/logo.svg" alt="Turtle" class="h-10 flex-shrink-0">
            </a>
            <nav class="flex items-center gap-3 sm:gap-5 text-sm">
                <a href="/home" class="bg-blue-600 text-white px-4 py-2 rounded-lg font-medium hover:bg-blue-700">Dashboard</a>
                <a href="/login" class="border border-gray-300 text-gray-700 px-3 py-2 rounded-lg font-medium hover:bg-gray-50">Sign In</a>
            </nav>
        </div>
    </header>
    <main class="flex-1 w-full max-w-6xl mx-auto px-4 py-10">
        <div class="text-center py-10">
            <h1 class="text-8xl sm:text-9xl font-bold text-gray-300">500</h1>
            <p class="text-2xl text-gray-600 mt-4">Something went wrong</p>
            <p class="text-gray-500 mt-2 max-w-xl mx-auto">An unexpected error occurred. Please try again later.</p>
            <div class="mt-8 flex items-center justify-center gap-4 flex-wrap">
                <a href="javascript:history.back()" class="bg-gray-200 text-gray-700 px-6 py-3 rounded-lg hover:bg-gray-300">Go Back</a>
                <a href="/home" class="bg-blue-600 text-white px-6 py-3 rounded-lg hover:bg-blue-700">Go to Home</a>
            </div>
        </div>
    </main>
    <footer class="text-center text-xs text-gray-600 py-6">
        <span>Copyright &copy; <?= $year ?> Turtle</span>
    </footer>
</body>
</html>
