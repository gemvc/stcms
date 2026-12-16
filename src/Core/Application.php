<?php
namespace Gemvc\Stcms\Core;

use Gemvc\Stcms\Service\ResponseProfile;
use Gemvc\Stcms\Service\ServiceGateway;
use Gemvc\Stcms\Service\Upstream;

class Application
{
    private Router $router;
    private TemplateEngine $templateEngine;
    private array $session;
    private ?ApiClient $apiClient;
    private ?ServiceGateway $serviceGateway;

    public function __construct(Router $router, TemplateEngine $templateEngine, ?ApiClient $apiClient = null, ?ServiceGateway $serviceGateway = null)
    {
        $this->router = $router;
        $this->templateEngine = $templateEngine;
        $this->apiClient = $apiClient;
        $this->serviceGateway = $serviceGateway;

        // Read persisted session values only after PHP has restored the session.
        if (session_status() === PHP_SESSION_NONE && !session_start()) {
            throw new \RuntimeException('Unable to start STCMS session.');
        }
        $this->session = $_SESSION ?? [];
    }

    public function run(): void
    {
        try {
            $request = $this->createRequest();
            $response = $this->router->handle($request, $this);
            $this->sendResponse($response);
        } catch (\Throwable $e) {
            $this->handleError($e);
        }
    }

    private function createRequest(): Request
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        // Parse URL and extract only the path (without query string)
        $path = parse_url($uri, PHP_URL_PATH) ?? '/';
        
        return new Request(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $path,
            $_GET,
            $_POST,
            $_SERVER['HTTP_AUTHORIZATION'] ?? null
        );
    }

    private function sendResponse(Response $response): void
    {
        // Set headers
        foreach ($response->getHeaders() as $name => $value) {
            header("$name: $value");
        }

        // Set status code
        http_response_code($response->getStatusCode());

        // Output content
        echo $response->getContent();
    }

    private function handleError(\Throwable $e): void
    {
        http_response_code(500);
        error_log('STCMS request failed: ' . get_class($e));
        echo 'Internal Server Error';
    }

    public function getTemplateEngine(): TemplateEngine
    {
        return $this->templateEngine;
    }

    public function getApiClient(): ApiClient
    {
        return $this->apiClient ??= new ApiClient(
            $_ENV['API_BASE_URL'] ?? $_ENV['API_EXAMPLE_URL'] ?? 'http://localhost:80'
        );
    }

    public function getServiceGateway(): ServiceGateway
    {
        return $this->serviceGateway ??= new ServiceGateway([
            'default' => new Upstream($this->getApiClient()->getBaseUrl(), ResponseProfile::Json),
        ]);
    }

    public function getSession(): array
    {
        return $this->session;
    }

    public function setSession(string $key, $value): void
    {
        $this->session[$key] = $value;
        $_SESSION[$key] = $value;
    }

    public function getJwt(): ?string
    {
        $jwt = $this->session['jwt'] ?? null;
        return is_string($jwt) && $jwt !== '' ? $jwt : null;
    }

    public function setJwt(string $jwt): void
    {
        $this->setSession('jwt', $jwt);
    }

    public function isAuthenticated(): bool
    {
        return $this->getJwt() !== null;
    }
} 
