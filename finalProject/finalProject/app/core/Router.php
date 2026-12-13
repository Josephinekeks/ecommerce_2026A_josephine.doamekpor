<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Security layer: CSRF tokens, input validation and whitespace trimming, rate limiting, login lockout, password rules, security headers.
 * - Database, mail and payment wrapper classes and routing.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules decided with the owner (password policy, admin sign-in without an email code).
 * - Configuration (.env, Paystack test keys, APP_KEY), testing in the browser and on the school server.
 */
declare(strict_types=1);

/*
 * Router.php: matches the address a visitor asked for to the controller method that builds that page.
 * I list the routes once in public/index.php, so that file reads like a map of the whole site.
 */
final class Router
{
    private array $routes = [];                              // every route I register is kept here

    /** A GET route only shows a page, so it needs no CSRF token. */
    public function get(string $path, array $handler): void
    {
        $this->add('GET', $path, $handler, false);
    }

    /** A POST route changes data, so by default it must carry a valid CSRF token. */
    public function post(string $path, array $handler, bool $csrf = true): void
    {
        $this->add('POST', $path, $handler, $csrf);
    }

    /** I turn a path like /product/{slug} into a pattern and store it. */
    private function add(string $method, string $path, array $handler, bool $csrf): void
    {
        $pattern = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[A-Za-z0-9_-]+)', $path) . '$#'; // {slug} becomes "letters, numbers, - or _"
        $this->routes[] = ['method' => $method, 'pattern' => $pattern, 'handler' => $handler, 'csrf' => $csrf];
    }

    /** I find the route for this request and run it. */
    public function dispatch(string $method): void
    {
        $path = current_path();                              // the page being asked for, relative to my site folder
        $pathExists = false;                                 // I remember if the path exists under another method

        foreach ($this->routes as $route) {                  // I try every route in turn
            if (!preg_match($route['pattern'], $path, $matches)) {
                continue;                                    // the path does not match, so I try the next one
            }
            $pathExists = true;                              // the path is known
            if ($route['method'] !== $method) {
                continue;                                    // but this route is for a different method
            }
            if ($route['csrf'] && !Csrf::verify($_POST['_csrf'] ?? null)) { // a form without a valid token is rejected
                abort(419, 'Session expired', 'Please go back, refresh the page and try again.');
            }
            $params = array_values(array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY)); // the {slug} style values from the address
            [$class, $action] = $route['handler'];           // for example ShopController and 'product'
            (new $class())->$action(...$params);             // I create the controller and call the method
            return;
        }

        if ($pathExists) {                                   // the path exists but not for this method
            abort(405, 'Method not allowed', 'That action is not available on this page.');
        }
        abort(404, 'Page not found', 'We could not find that page. It may have moved, or the link may be wrong.');
    }
}
