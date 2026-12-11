<?php
/**
 * Base Controller
 *
 * Provides a shared view() helper for rendering templates from app/Views/
 * without introducing namespaces or breaking existing global helpers.
 */

declare(strict_types=1);

class Controller
{
    /**
     * Render a view template from app/Views/{name}.php with extracted variables.
     */
    protected function view(string $viewName, array $data = []): void
    {
        $viewPath = APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views'
            . DIRECTORY_SEPARATOR . $viewName . '.php';

        if (!is_file($viewPath)) {
            throw new RuntimeException('View not found: ' . $viewName);
        }

        extract($data, EXTR_SKIP);
        require $viewPath;
    }
}
