<?php
namespace Gemvc\Stcms\Core;

use Gemvc\Stcms\Auth\AuthSession;
use Gemvc\Stcms\Auth\AuthRoutes;
use Gemvc\Stcms\Service\ResponseProfile;
use Gemvc\Stcms\Service\ServiceGateway;
use Gemvc\Stcms\Service\Upstream;

class Application
{
    private Router $router;
    private TemplateEngine $templateEngine;
    private AuthSession $session;
    private ?ApiClient $apiClient;
    private ?ServiceGateway $serviceGateway;

    public function __construct(Router $router, TemplateEngine $templateEngine, ?ApiClient $apiClient = null, ?ServiceGateway $serviceGateway = null)
    {
        $this->router = $router;
        $this->templateEngine = $templateEngine;
        $this->apiClient = $apiClient;
        $this->serviceGateway = $serviceGateway;

        // Insecure cookies are permitted only by explicit opt-in for local development.
        $secure = !(($_ENV['APP_ENV'] ?? 'production') === 'development'
            && ($_ENV['STCMS_SESSION_COOKIE_SECURE'] ?? 'true') === 'false');
        $this->session = new AuthSession($secure);
    }

    public function run(): void
    {
        try {
            $request = $this->createRequest();
            if (AuthRoutes::isReserved($request->getPath())) {
                $response = ($_ENV['STCMS_AUTH_ENABLED'] ?? 'false') === 'true'
                    ? (new AuthRoutes($this->session, $this->getApiClient()))->handle($request->getMethod(), $request->getPath())
                    : AuthRoutes::error('NOT_FOUND', 404);
            } else {
                $response = $this->router->handle($request, $this);
            }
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
        return $this->session->data();
    }

    public function setSession(string $key, $value): void
    {
        if ($key === 'jwt') {
            if ($value === null || $value === '') {
                $this->clearJwt();
            } elseif (is_string($value)) {
                $this->setJwt($value);
            } else {
                throw new \InvalidArgumentException('Invalid JWT session value.');
            }
            return;
        }
        $this->session->set($key, $value);
    }

    public function getJwt(): ?string
    {
        return $this->session->token();
    }

    public function setJwt(#[\SensitiveParameter] string $jwt): void
    {
        $this->session->signIn($jwt);
    }

    public function clearJwt(): void
    {
        $this->session->signOut();
    }

    public function getAuthSession(): AuthSession
    {
        return $this->session;
    }

    public function getCsrfToken(): string
    {
        return $this->session->csrfToken();
    }

    public function verifyCsrfToken(#[\SensitiveParameter] ?string $token): bool
    {
        return $this->session->verifyCsrf($token);
    }

    /** Local session state only; the upstream remains the authorization authority. */
    public function isAuthenticated(): bool
    {
        return $this->getJwt() !== null;
    }
} 
