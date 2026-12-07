<?php

namespace App\Controllers;

use App\Core\View;

class SitePolicyController
{
    public function privacy(): void
    {
        $hasListedProperties = (bool) (\App\Core\Database::fetch(
            "SELECT 1 AS ok FROM properties WHERE listed = 1 AND archived_at IS NULL LIMIT 1"
        ) ?? false);

        $layout = [
            'title' => __('Privacy Policy'),
            'hasListedProperties' => $hasListedProperties,
            'applicationsEnabled' => applications_enabled(),
        ];

        if (!privacy_policy_enabled()) {
            http_response_code(404);
            $view = new View();
            $view->layout('layouts/public', $layout);
            $view->render('errors/404');
            return;
        }

        $view = new View();
        $view->layout('layouts/public', $layout);
        $view->render('site/privacy-policy', [
            'content' => privacy_policy_content(),
        ]);
    }
}
