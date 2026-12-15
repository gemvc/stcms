<?php
declare(strict_types=1);

namespace Gemvc\Stcms\Integration;

use Gemvc\Http\Request;
use Gemvc\Response\Html\HtmlResponse;
use Gemvc\Stcms\Rendering\TwigPageRenderer;

/**
 * Opt-in public GET pages only. Unmatched requests remain with the host runtime.
 * Route keys and template names must be developer-controlled configuration.
 * Never use this handler for authenticated pages or mutations.
 */
final class NativePageHandler
{
    /** @param array<string, string> $pages */
    public function __construct(
        private readonly TwigPageRenderer $renderer,
        private readonly array $pages,
    ) {
        foreach ($pages as $path => $template) {
            if (!is_string($path) || !preg_match('~^/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?$~D', $path)
                || preg_match('~^/api(?:/|$)~i', $path)
                || !is_string($template) || $template === '') {
                throw new \InvalidArgumentException('Invalid public page configuration.');
            }
        }
    }

    /** @param array<string, mixed> $viewData Presentation-safe data only. */
    public function handle(Request $request, array $viewData = []): ?HtmlResponse
    {
        if ($request->requestMethod !== 'GET') {
            return null;
        }
        $path = explode('?', $request->requestedUrl, 2)[0];
        if (!isset($this->pages[$path])) {
            return null;
        }
        try {
            return $this->renderer->render($this->pages[$path], $viewData);
        } catch (\Throwable $error) {
            error_log('STCMS page rendering failed: ' . $error::class);
            return HtmlResponse::error('<h1>Internal Server Error</h1>', 500, [
                'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }
    }
}
