<?php

declare(strict_types=1);

namespace Gemvc\Stcms\Rendering;

use Gemvc\Response\Html\HtmlResponse;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Renders developer-owned templates into native GEMVC responses.
 * Construct per request. Never pass credentials or request objects as view data.
 * User-authored CMS content must be treated as data, not executable Twig.
 */
final class TwigPageRenderer
{
    private Environment $twig;

    public function __construct(string $viewsPath)
    {
        $this->twig = new Environment(new FilesystemLoader($viewsPath), [
            'autoescape' => 'html',
            'strict_variables' => true,
            'debug' => false,
            'cache' => false,
        ]);
    }

    /** @param array<string, mixed> $data Explicit, presentation-safe view data. */
    public function render(string $template, array $data = [], int $status = 200): HtmlResponse
    {
        return HtmlResponse::create(
            $this->twig->render($template, $data),
            $status,
            ['Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
