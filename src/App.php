<?php
// This file is part of eportal-mock-mexcbt.
//
// eportal-mock-mexcbt is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// eportal-mock-mexcbt is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with eportal-mock-mexcbt.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Application container and router.
 *
 * @package    eportal_mock_mexcbt
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace MockMexcbt;

use MockMexcbt\Admin\MockController;
use MockMexcbt\Http\HttpClient;
use MockMexcbt\Http\Request;
use MockMexcbt\Http\Response;
use MockMexcbt\Http\StreamHttpClient;
use MockMexcbt\Jwt\Jwks;
use MockMexcbt\Lti\DeepLinkController;
use MockMexcbt\Lti\LaunchController;
use MockMexcbt\Lti\LoginController;
use MockMexcbt\StudyLog\MetaInfoController;
use MockMexcbt\StudyLog\StatementsController;
use MockMexcbt\StudyLog\TokenController;

/**
 * Wires config, store, keys and controllers, and routes one request.
 */
final class App {
    /** @var Jwks Key material. */
    public readonly Jwks $jwks;

    /** @var View Templates. */
    public readonly View $view;

    /** @var \Closure():int Clock in milliseconds. */
    private \Closure $clockms;

    /**
     * Constructor.
     *
     * @param Config $config Config.
     * @param Store $store Store.
     * @param HttpClient $http Outgoing client.
     * @param \Closure():int|null $clockms Clock in ms (tests freeze it); null = real time.
     */
    public function __construct(
        public readonly Config $config,
        public readonly Store $store,
        public readonly HttpClient $http,
        ?\Closure $clockms = null,
    ) {
        $this->clockms = $clockms ?? static fn(): int => Util::now_ms();
        $this->jwks = new Jwks($config, $store, $http, fn(): int => $this->now());
        $this->view = new View(dirname(__DIR__) . '/templates');
    }

    /**
     * Builds the app from the repository root and environment.
     *
     * @param string $root Repository root.
     * @return self
     */
    public static function from_environment(string $root): self {
        $config = Config::load($root);
        $store = Store::open($config->var_dir());
        $http = new StreamHttpClient((bool) $config->get('verify_tls', true));
        return new self($config, $store, $http);
    }

    /**
     * Unix time.
     *
     * @return int
     */
    public function now(): int {
        return intdiv(($this->clockms)(), 1000);
    }

    /**
     * Milliseconds since the epoch.
     *
     * @return int
     */
    public function now_ms(): int {
        return ($this->clockms)();
    }

    /**
     * Renders an HTML page.
     *
     * @param string $template Template.
     * @param array<string,mixed> $vars Variables.
     * @param string $title Title.
     * @param int $status Status.
     * @return Response
     */
    public function page(string $template, array $vars, string $title, int $status = 200): Response {
        return Response::html($this->view->render($template, $vars + ['base' => $this->config->base_url()], $title),
            $status);
    }

    /**
     * Renders the Japanese error page.
     *
     * @param string $message Message (plain text).
     * @param int $status Status.
     * @param array<string,mixed>|null $report Optional check report.
     * @return Response
     */
    public function error_page(string $message, int $status = 400, ?array $report = null): Response {
        return $this->page('error', ['message' => $message, 'report' => $report], 'エラー', $status);
    }

    /**
     * Routes a request.
     *
     * @param Request $request Request.
     * @return Response
     */
    public function handle(Request $request): Response {
        $path = rtrim($request->path, '/') ?: '/';
        $method = $request->method === 'HEAD' ? 'HEAD' : $request->method;
        try {
            if (preg_match('#^/api/Lti/AccessToken/([^/]+)$#', $path, $m)) {
                return $this->only($method, ['POST'])
                    ?? (new TokenController($this))->token($request, rawurldecode($m[1]));
            }
            switch ($path) {
                case '/':
                    return $this->only($method, ['GET', 'HEAD']) ?? $this->page('home', [
                        'config' => $this->config,
                        'tests' => $this->config->tests(),
                    ], 'モック MEXCBT');
                case '/lti/login':
                    return $this->only($method, ['GET', 'POST']) ?? (new LoginController($this))->login($request);
                case '/lti/launch':
                    return $this->only($method, ['POST']) ?? (new LaunchController($this))->launch($request);
                case '/lti/submit':
                    return $this->only($method, ['POST']) ?? (new LaunchController($this))->submit($request);
                case '/lti/deeplink/select':
                    return $this->only($method, ['POST']) ?? (new DeepLinkController($this))->select($request);
                case '/.well-known/jwks.json':
                    return $this->only($method, ['GET', 'HEAD'])
                        ?? Response::json($this->jwks->tool_jwks(), 200, ['Cache-Control' => 'max-age=300']);
                case '/v2/xAPI/statements':
                    return $this->only($method, ['GET', 'HEAD']) ?? (new StatementsController($this))->get($request);
                case '/mjk/apis/getMetaInfo':
                    return $this->only($method, ['GET']) ?? (new MetaInfoController($this))->get($request);
                case '/_mock/checks/last':
                    return $this->only($method, ['GET']) ?? (new MockController($this))->last_checks($request);
                case '/_mock/status':
                    return $this->only($method, ['GET']) ?? (new MockController($this))->status($request);
                case '/_mock/reset':
                    return $this->only($method, ['POST']) ?? (new MockController($this))->reset($request);
                case '/_mock/statements':
                    return $this->only($method, ['POST']) ?? (new MockController($this))->add_statements($request);
                case LaunchController::PATH_TEST:
                case LaunchController::PATH_REVIEW:
                case '/deep-linking-launch':
                    return $this->error_page('このURLは LTI 1.3 起動の target_link_uri です。学習eポータルから起動してください。'
                        . '（This URL is an LTI target_link_uri; launch it from the platform.）', 400);
            }
            return Response::json(['error' => 'not_found', 'path' => $path], 404);
        } catch (\Throwable $e) {
            error_log('eportal-mock-mexcbt: ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile()
                . ':' . $e->getLine());
            // The detail can hold file paths or SQL errors: send it only when config `debug` is true.
            $body = ['error' => 'server_error', 'detail' => 'internal error; see the PHP error log'];
            if ($this->config->get('debug', false) === true) {
                $body['detail'] = $e->getMessage();
            }
            return Response::json($body, 500);
        }
    }

    /**
     * Returns a 405 response when the method is not allowed, else null.
     *
     * @param string $method Method.
     * @param array<int,string> $allowed Allowed methods.
     * @return Response|null
     */
    private function only(string $method, array $allowed): ?Response {
        if (in_array($method, $allowed, true)) {
            return null;
        }
        return Response::json(['error' => 'method_not_allowed'], 405, ['Allow' => implode(', ', $allowed)]);
    }
}
