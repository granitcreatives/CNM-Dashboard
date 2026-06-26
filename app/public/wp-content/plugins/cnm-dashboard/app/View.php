<?php
namespace CNM\Dashboard\App;

use Exception;
use Throwable;

/**
 * View Renderer
 * 
 * Renders PHP templates with local variable scopes and layout support.
 */
class View {
    /**
     * Path to directory containing templates.
     *
     * @var string
     */
    protected string $templatesPath;

    /**
     * Constructor.
     *
     * @param string $templatesPath
     */
    public function __construct(string $templatesPath) {
        $this->templatesPath = rtrim($templatesPath, '/\\');
    }

    /**
     * Render a view file inside an optional layout frame.
     *
     * @param string      $view   Name of the view file (without extension).
     * @param array       $data   Variables to extract into view scope.
     * @param string|null $layout Optional layout wrapper file name.
     * @return string
     * @throws Exception|Throwable
     */
    public function render(string $view, array $data = [], ?string $layout = null): string {
        $content = $this->renderViewOnly($view, $data);

        if ($layout !== null) {
            $layoutData = array_merge($data, ['content' => $content]);
            return $this->renderViewOnly($layout, $layoutData);
        }

        return $content;
    }

    /**
     * Render a raw template file and return compiled content.
     *
     * @param string $view Name of the view file (without extension).
     * @param array  $data Variables to extract.
     * @return string
     * @throws Exception|Throwable
     */
    public function renderViewOnly(string $view, array $data = []): string {
        $file = $this->templatesPath . DIRECTORY_SEPARATOR . ltrim($view, '/\\') . '.php';

        if (!file_exists($file)) {
            throw new Exception("Template file not found: [{$file}]");
        }

        // Safeguard scope variable extractions
        extract($data, EXTR_SKIP);

        ob_start();
        try {
            include $file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }

        return ob_get_clean();
    }
}
