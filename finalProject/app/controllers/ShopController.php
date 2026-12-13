<?php
/*
 * AI Contribution: 40%
 * Independent Contribution: 60%
 *
 * AI-assisted sections:
 * - Request handling, input checks and access control for each page.
 *
 * Independently developed:
 * - Built on the weekly lab outline code and refactored into this MVC structure.
 * - Business rules (delivery paid to courier, 48-hour return window from pickup).
 * - Integration testing of every route in the browser and fixing issues found.
 */
declare(strict_types=1);

/*
 * ShopController.php: the pages anyone can visit (no login needed).
 * Each public method builds one page: it asks the Catalogue model for data, then hands that data to a view.
 */
final class ShopController
{
    /** Home page: hero, category links and the latest products. */
    public function home(): void
    {
        render('home', [
            'categories' => Catalogue::topCategories(),      // the category chips under the headline
            'featured' => Catalogue::search([], 8, 0),       // the 8 newest products, in-stock ones first
        ], [
            'title' => 'Skincare and body care, delivered across Ghana',
            'description' => 'Browse skincare, body care and supplements from Pamfet Glow. Check what is in stock and order without creating an account.',
        ]);
    }

    /** Shop page: searchable, filterable list of products, 12 per page. */
    public function shop(): void
    {
        $q = mb_substr(query('q'), 0, 80);                   // the search words, limited to 80 characters
        $category = preg_replace('/[^a-z0-9-]/', '', strtolower(query('category'))); // category slug: only letters, numbers and dashes
        $brand = preg_replace('/[^a-z0-9-]/', '', strtolower(query('brand')));       // brand slug, cleaned the same way
        $filter = ['q' => $q, 'category' => $category, 'brand' => $brand];

        $total = Catalogue::count($filter);                  // how many products match
        $pages = max(1, (int) ceil($total / Catalogue::PER_PAGE)); // how many pages that makes
        $page = min(max(1, (int) query('page')), $pages);    // the requested page, kept between 1 and the last page
        $products = Catalogue::search($filter, Catalogue::PER_PAGE, ($page - 1) * Catalogue::PER_PAGE);
        $activeCategory = $category !== '' ? Catalogue::findCategory($category) : null; // used for the page heading
        $activeBrand = $brand !== '' ? Catalogue::findBrand($brand) : null;

        render('shop', [
            'products' => $products, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'q' => $q, 'category' => $category, 'activeCategory' => $activeCategory,
            'brand' => $brand, 'activeBrand' => $activeBrand,
            'categories' => Catalogue::allCategories(),      // the category list in the side panel
            'brands' => Catalogue::shopBrands(),             // the brand list in the side panel
        ], [
            'title' => $activeCategory['name'] ?? $activeBrand['name'] ?? ($q !== '' ? 'Search results' : 'Shop all products'),
            'noindex' => $q !== '',                          // search result pages should not be listed by search engines
        ]);
    }

    /**
     * The skin quiz. The answers travel in the address (GET), because the quiz only reads data and changes nothing,
     * and it means a customer can share their result link with a friend.
     */
    public function skinQuiz(): void
    {
        $attributes = SkinQuiz::attributes();
        $answers = SkinQuiz::readAnswers($_GET, $attributes);  // only real options survive
        $submitted = isset($_GET['skin']);
        $error = null;
        if ($submitted && $answers['skin'] === '') {
            $error = 'Choose your skin type to see your routine.';
        } elseif (is_array($_GET['concerns'] ?? null) && count($_GET['concerns']) > SkinQuiz::MAX_CONCERNS) {
            $error = 'Choose up to ' . SkinQuiz::MAX_CONCERNS . ' things you would like help with.'; // say so instead of silently dropping one
        }
        $result = ($submitted && $error === null) ? SkinQuiz::recommend($answers, $attributes) : null;

        render('skin_quiz', [
            'attributes' => $attributes,
            'answers' => $answers,
            'error' => $error,
            'result' => $result,
        ], [
            'title' => 'Skin quiz: find your routine',
            'description' => 'Answer a few questions about your skin and get a simple routine from products in stock.',
            'noindex' => $submitted,                         // result pages stay out of search engines
        ]);
    }

    /** One product page, reached by its slug (for example /product/glow-body-lotion). */
    public function product(string $slug): void
    {
        $product = Catalogue::findProduct($slug)             // look the product up
            ?? abort(404, 'Page not found', 'We could not find that product.'); // not found, or not active: 404
        render('product', [
            'product' => $product,
            'variants' => Catalogue::variants((int) $product['id']), // its sizes or shades with stock
        ], [
            'title' => $product['name'],
            'description' => mb_substr((string) $product['description'], 0, 160), // used when the link is shared
            'image' => product_image($product['image_path']),
            'og_type' => 'product',
            'canonical' => url('product/' . $product['slug']),
        ]);
    }

    /** Privacy Notice page. */
    public function privacy(): void
    {
        render('privacy', [], [
            'title' => 'Privacy Notice',
            'description' => 'How Pamfet Glow Skincare collects, uses, and protects your personal information.',
        ]);
    }

    /** Delivery and Returns Policy page. */
    public function deliveryReturns(): void
    {
        render('delivery_returns', [], [
            'title' => 'Delivery and Returns Policy',
            'description' => 'Courier delivery across Ghana, Accra pickup, and our 48-hour return and exchange policy.',
        ]);
    }

    /** Development-only setup checker. Open /health to see what is missing. It does not exist on a live site. */
    public function health(): void
    {
        if (!is_debug()) {                                   // on a live site this page must not exist
            abort(404, 'Page not found', 'We could not find that page.');
        }
        header('Content-Type: text/plain; charset=utf-8');   // plain text is enough for a checklist
        $line = static function (bool $ok, string $label, string $detail = ''): void { // one result line: OK or FAIL
            echo ($ok ? '[ OK ]  ' : '[FAIL]  ') . $label . ($detail !== '' ? '   ' . $detail : '') . "\n";
        };

        $line(version_compare(PHP_VERSION, '8.1.0', '>='), 'PHP 8.1 or newer', '(running ' . PHP_VERSION . ')');
        $line(extension_loaded('pdo_mysql'), 'PHP extension pdo_mysql');
        $line(extension_loaded('mbstring'), 'PHP extension mbstring');
        $line(extension_loaded('curl'), 'PHP extension curl (for Paystack)');
        $line(is_file(BASE_PATH . '/public/assets/style.css'), 'Stylesheet file found', '(public/assets/style.css)');
        $line(is_file(BASE_PATH . '/public/assets/script.js'), 'Script file found', '(public/assets/script.js)');
        echo (is_file(BASE_PATH . '/.env') ? '[ OK ]  .env file found' : '[INFO]  No .env file, so built-in defaults are used') . "\n";
        echo (Paystack::isConfigured() ? '[ OK ]  Paystack secret key configured' : '[INFO]  PAYSTACK_SECRET_KEY not set yet (required for checkout payment)') . "\n";

        try {
            $pdo = Database::pdo();                          // can I connect?
            $line(true, 'Connected to the database', '(' . env('DB_NAME', 'pamfet_glow') . ')');
        } catch (Throwable $e) {
            $line(false, 'Connected to the database', $e->getMessage());
            echo "\nWhat to do: " . $this->databaseHint($e->getMessage()) . "\n";
            return;                                          // no point checking tables without a connection
        }

        $existing = array_column($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM), 0); // every table and view in the database
        $missing = [];
        foreach (['brands', 'categories', 'products', 'product_variants', 'stock_batches', 'stock_movements', 'customers', 'orders', 'order_items', 'order_status_history', 'payments', 'webhook_events', 'subscribers', 'admins', 'email_log', 'auth_tokens', 'login_attempts'] as $table) {
            $found = in_array($table, $existing, true);
            $line($found, 'Table ' . $table);
            if (!$found) {
                $missing[] = $table;
            }
        }
        if ($missing) {
            echo "\nWhat to do: import database/schema.sql into this database (phpMyAdmin > Import).\n";
            return;
        }
        $count = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        $line($count > 0, 'Products in the catalogue', '(' . $count . ')');
        if ($count === 0) {
            echo "\nWhat to do: import database/seed.sql to add the sample products.\n";
        }
    }

    /** Plain-English fix for the most common database errors. */
    private function databaseHint(string $message): string
    {
        return match (true) {
            str_contains($message, 'Unknown database') => 'The database named in DB_NAME does not exist. Create it in phpMyAdmin, then import database/schema.sql and database/seed.sql.',
            str_contains($message, '1044') => 'The database named in DB_NAME does not exist, or this user is not allowed to use it. Create it in phpMyAdmin, then import database/schema.sql and database/seed.sql.',
            str_contains($message, 'Access denied') => 'DB_USER or DB_PASS is wrong. XAMPP\'s default is user root with an empty password.',
            str_contains($message, '2002'), str_contains($message, 'Connection refused') => 'MySQL is not running. Start MySQL in the XAMPP Control Panel.',
            str_contains($message, 'could not find driver') => 'Enable pdo_mysql in php.ini (remove the semicolon before extension=pdo_mysql) and restart Apache.',
            default => 'Read the message above and check the DB_ settings in .env.',
        };
    }
}
