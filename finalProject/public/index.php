<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Front controller and route map, styling and small client-side scripts.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Look and feel choices (colours, branding), testing on different screen sizes.
 */
declare(strict_types=1);

/*
 * public/index.php is the front controller: every page request enters the site here.
 * The .htaccess file sends all addresses to this file, which loads my code, sets the site up,
 * lists the routes (the map of the whole site) and runs the one that matches.
 */

// When I test with PHP's built-in server (php -S), real files such as the stylesheet must be served as they are.
// Apache does this by itself through .htaccess, so this line only matters on my own computer.
if (PHP_SAPI === 'cli-server' && is_file(__DIR__ . rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)))) {
    return false;
}

define('BASE_PATH', dirname(__DIR__));                       // I save the project folder once so every file can build paths from it

// ---------- 1. load my code (helpers first, because everything else uses them) ----------
require BASE_PATH . '/app/helpers.php';                      // the toolbox of small reusable functions
require BASE_PATH . '/app/core/Database.php';                // MySQL connection
require BASE_PATH . '/app/core/Router.php';                  // address to controller matching
require BASE_PATH . '/app/core/Security.php';                // Csrf, Validator and Auth
require BASE_PATH . '/app/core/AdminAuth.php';               // separate admin/staff login & roles
require BASE_PATH . '/app/core/Mailer.php';                  // email
require BASE_PATH . '/app/core/Paystack.php';                // Paystack API & webhook verification
require BASE_PATH . '/app/models/Catalogue.php';             // products and categories
require BASE_PATH . '/app/models/Accounts.php';              // customers and login tokens
require BASE_PATH . '/app/models/Bag.php';                   // the shopping bag kept in the session
require BASE_PATH . '/app/models/Orders.php';                // orders, payments and stock deduction
require BASE_PATH . '/app/models/Admin.php';                 // admin products, batches, orders & staff
require BASE_PATH . '/app/models/Dashboard.php';             // admin dashboard: stock alerts and sales figures
require BASE_PATH . '/app/models/CategoryBrand.php';         // owner tools: add, rename and remove categories and brands
require BASE_PATH . '/app/models/SkinQuiz.php';              // skin quiz, routine rules and product tags
require BASE_PATH . '/app/controllers/ShopController.php';   // public pages
require BASE_PATH . '/app/controllers/AccountController.php'; // customer accounts
require BASE_PATH . '/app/controllers/CartController.php';   // bag: add, change, remove
require BASE_PATH . '/app/controllers/CheckoutController.php'; // checkout, Paystack and order tracking
require BASE_PATH . '/app/controllers/AdminController.php';  // owner & staff portal
if (is_file(BASE_PATH . '/vendor/autoload.php')) {           // PHPMailer, installed with Composer
    require BASE_PATH . '/vendor/autoload.php';
}

// ---------- 2. general settings ----------
$debug = is_debug();                                         // true only on my own computer, unless .env says otherwise
error_reporting(E_ALL);                                      // I want to hear about every problem
ini_set('display_errors', $debug ? '1' : '0');               // visitors never see technical errors on a live site
ini_set('log_errors', '1');                                  // but every error is still written to a log file
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');
date_default_timezone_set('Africa/Accra');                   // the shop works on Ghana time

start_session();                                             // the session remembers the bag and who is logged in
send_security_headers();                                     // browser protection headers on every page

// ---------- 3. what happens when something unexpected breaks ----------
set_exception_handler(static function (Throwable $e) use ($debug): void {
    error_log((string) $e);                                  // always keep the full details in the log
    if ($debug) {                                            // on my computer I want to see the real reason
        if (!headers_sent()) {
            http_response_code(500);
        }
        $hint = $e instanceof PDOException ? "DATABASE PROBLEM. Check that MySQL is running, that the database exists and was imported\nfrom database/schema.sql, and that DB_NAME, DB_USER and DB_PASS in .env are correct.\n\n" : '';
        echo '<pre style="white-space:pre-wrap;padding:1rem;font:14px/1.5 monospace">'
            . e($hint . get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine()) . '</pre>';
        return;
    }
    abort(500, 'Something went wrong', 'We could not load this page. Please try again in a moment.'); // visitors get a friendly page
});

// ---------- 4. the routes: this list is the map of the whole site ----------
$router = new Router();
// shop pages
$router->get('/', [ShopController::class, 'home']);
$router->get('/shop', [ShopController::class, 'shop']);
$router->get('/product/{slug}', [ShopController::class, 'product']);
$router->get('/skin-quiz', [ShopController::class, 'skinQuiz']);
$router->get('/privacy', [ShopController::class, 'privacy']);
$router->get('/delivery-and-returns', [ShopController::class, 'deliveryReturns']);
$router->get('/cart', [CartController::class, 'show']);
$router->post('/cart/add', [CartController::class, 'add']);
$router->post('/cart/update', [CartController::class, 'update']);
$router->post('/cart/remove', [CartController::class, 'remove']);
$router->get('/checkout', [CheckoutController::class, 'show']);
$router->post('/checkout', [CheckoutController::class, 'place']);
$router->get('/payment/callback', [CheckoutController::class, 'callback']);
$router->post('/payment/webhook', [CheckoutController::class, 'webhook'], false); // verified via HMAC-SHA512 X-Paystack-Signature
$router->post('/order/{ref}/return', [CheckoutController::class, 'requestReturn']);
$router->get('/order/{ref}', [CheckoutController::class, 'order']);
$router->get('/health', [ShopController::class, 'health']);
// customer accounts
$router->get('/login', [AccountController::class, 'showLogin']);
$router->post('/login', [AccountController::class, 'login']);
$router->get('/register', [AccountController::class, 'showRegister']);
$router->post('/register', [AccountController::class, 'register']);
$router->post('/logout', [AccountController::class, 'logout']);
$router->get('/forgot-password', [AccountController::class, 'showForgot']);
$router->post('/forgot-password', [AccountController::class, 'forgot']);
$router->get('/reset-password/{token}', [AccountController::class, 'showReset']);
$router->post('/reset-password', [AccountController::class, 'reset']);
$router->get('/verify-email/{token}', [AccountController::class, 'verifyEmail']);
$router->get('/account', [AccountController::class, 'account']);
$router->post('/account/password', [AccountController::class, 'changePassword']);
// admin portal (owner & staff, password login + roles)
$router->get('/admin', [AdminController::class, 'home']);   // the dashboard
$router->get('/admin/login', [AdminController::class, 'showLogin']);
$router->post('/admin/login', [AdminController::class, 'login']);
$router->post('/admin/logout', [AdminController::class, 'logout']);
$router->get('/admin/orders', [AdminController::class, 'orders']);
$router->get('/admin/orders/{id}', [AdminController::class, 'orderDetail']);
$router->post('/admin/orders/{id}/status', [AdminController::class, 'updateOrderStatus']);
$router->get('/admin/products', [AdminController::class, 'products']);
$router->get('/admin/products/new', [AdminController::class, 'newProduct']);
$router->post('/admin/products/new', [AdminController::class, 'createProduct']);
$router->get('/admin/products/{id}', [AdminController::class, 'editProduct']);
$router->post('/admin/products/{id}', [AdminController::class, 'updateProduct']);
$router->post('/admin/products/{id}/variant', [AdminController::class, 'addVariant']);
$router->post('/admin/products/{id}/variant/update', [AdminController::class, 'updateVariant']);
$router->post('/admin/products/{id}/batch', [AdminController::class, 'addBatch']);
$router->post('/admin/products/{id}/tags', [AdminController::class, 'saveTags']);
$router->post('/admin/products/{id}/batch/writeoff', [AdminController::class, 'writeOffBatch']);
$router->get('/admin/returns', [AdminController::class, 'returns']);
$router->post('/admin/returns/{id}/decide', [AdminController::class, 'decideReturn']);
// categories and brands (owner only); every POST is checked for the CSRF token by the router
$router->get('/admin/categories', [AdminController::class, 'categories']);
$router->post('/admin/categories', [AdminController::class, 'createCategory']);
$router->get('/admin/categories/{id}', [AdminController::class, 'editCategory']);
$router->post('/admin/categories/{id}', [AdminController::class, 'updateCategory']);
$router->post('/admin/categories/{id}/delete', [AdminController::class, 'deleteCategory']);
$router->get('/admin/brands', [AdminController::class, 'brands']);
$router->post('/admin/brands', [AdminController::class, 'createBrand']);
$router->get('/admin/brands/{id}', [AdminController::class, 'editBrand']);
$router->post('/admin/brands/{id}', [AdminController::class, 'updateBrand']);
$router->post('/admin/brands/{id}/delete', [AdminController::class, 'deleteBrand']);
$router->get('/admin/staff', [AdminController::class, 'staff']);
$router->post('/admin/staff', [AdminController::class, 'createStaff']);
$router->post('/admin/staff/toggle', [AdminController::class, 'toggleStaff']);

// ---------- 5. run the route that matches this request ----------
$router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET');
