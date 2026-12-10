<?php
declare(strict_types=1);

/*
 * AdminController.php: separate owner and staff portal with email MFA,
 * role-based access control, products/variants/private-expiry batches, and order fulfilment.
 */
final class AdminController
{
    private const DUMMY_HASH = '$2y$10$hWdRg22uiX/KVPRn3CXI7uclwxEi0NetbgcuCmwDzHbIYncSwDktq';

    // ===================== AUTH & EMAIL MFA =====================

    public function showLogin(): void
    {
        if (AdminAuth::check()) {
            redirect('admin');
        }
        render_private('admin/login', ['email' => '', 'error' => null], 'Admin login');
    }

    public function login(): void
    {
        if (AdminAuth::check()) {
            redirect('admin');
        }
        $email = Validator::cleanEmail(post('email'));
        $password = post('password', false);
        $error = null;

        if ($email === '' || $password === '' || trim($password) === '') {
            $error = 'Enter your admin email address and password.';
        } elseif (AdminAuth::isLocked($email)) {
            $error = 'Too many unsuccessful attempts. Please wait 15 minutes.';
        } else {
            $admin = AdminUser::findByEmail($email);
            $ok = password_verify($password, $admin['password_hash'] ?? self::DUMMY_HASH);
            if ($admin !== null && $ok && (int) $admin['is_active'] === 1) {
                if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                    Database::run('UPDATE admins SET password_hash = :hash WHERE id = :id', [
                        'hash' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => (int) $admin['id'],
                    ]);
                }
                AdminAuth::clearFailures($email);
                $code = AdminAuth::startMfa($admin);
                Mailer::send((string) $admin['email'], (string) $admin['name'], 'admin_login_code', [
                    'name' => $admin['name'],
                    'code' => $code,
                ]);
                flash('Input verification digits sent to your email.', 'info');
                redirect('admin/verify');
            }
            AdminAuth::recordFailure($email);
            $error = 'The email or password is not correct.';
        }

        render_private('admin/login', ['email' => $email, 'error' => $error], 'Admin login');
    }

    public function showVerify(): void
    {
        $pending = AdminAuth::pendingAdmin();
        if ($pending === null) {
            flash('Start by entering your admin email and password.', 'info');
            redirect('admin/login');
        }
        render_private('admin/verify', ['email' => $pending['email'], 'error' => null], 'Verify login code');
    }

    public function verify(): void
    {
        $pending = AdminAuth::pendingAdmin();
        if ($pending === null) {
            flash('Your login session expired. Please log in again.', 'error');
            redirect('admin/login');
        }
        if (!RateLimit::allow('admin_mfa', 10, 300)) {
            render_private('admin/verify', ['email' => $pending['email'], 'error' => 'Too many attempts. Please wait a few minutes.'], 'Verify login code');
            return;
        }

        $code = preg_replace('/\s+/', '', post('code'));
        $result = AdminAuth::verifyMfaCode((int) $pending['id'], $code);
        if (!$result['ok']) {
            if (!empty($result['expired'])) {
                flash($result['error'], 'error');
                redirect('admin/login');
            }
            render_private('admin/verify', ['email' => $pending['email'], 'error' => $result['error']], 'Verify login code');
            return;
        }

        flash('Welcome back, ' . explode(' ', (string) $pending['name'])[0] . '.');
        redirect('admin');
    }

    public function logout(): void
    {
        AdminAuth::logout();
        flash('You have logged out of the admin portal.', 'info');
        redirect('admin/login');
    }

        /**
     * The dashboard, the first page after login. Everyone sees the stock alerts and the orders waiting to be packed.
     * Sales money (revenue, chart, best sellers) is only loaded for the owner, so staff never receive it.
     */
    public function home(): void
    {
        $admin = AdminAuth::requireAdmin();
        $isOwner = $admin['role'] === 'owner';
        render_private('admin/dashboard', [
            'admin' => $admin,
            'isOwner' => $isOwner,
            'summary' => Dashboard::summary(),
            'lowStock' => Dashboard::lowStock(),
            'nearExpiry' => Dashboard::nearExpiry(),
            'daily' => $isOwner ? Dashboard::dailySales() : [],
            'bestSellers' => $isOwner ? Dashboard::bestSellers() : [],
        ], 'Admin: Dashboard');
    }

    // ===================== ORDERS =====================

    public function orders(): void
    {
        $admin = AdminAuth::requireAdmin();
        $status = query('status');
        $q = mb_substr(query('q'), 0, 80);
        render_private('admin/orders', [
            'admin' => $admin,
            'orders' => AdminOrders::list($status, $q),
            'status' => $status,
            'q' => $q,
        ], 'Admin: Orders');
    }

    public function orderDetail(string $id): void
    {
        $admin = AdminAuth::requireAdmin();
        $orderId = Validator::wholeNumber($id, 99999999);
        $order = $orderId !== null ? AdminOrders::find($orderId) : null;
        if ($order === null) {
            abort(404, 'Order not found', 'We could not find that order.');
        }

        render_private('admin/order_detail', [
            'admin' => $admin,
            'order' => $order,
            'items' => Order::items((int) $order['id']),
            'history' => Order::history((int) $order['id']),
            'payment' => AdminOrders::paymentForOrder((int) $order['id']),
        ], 'Order ' . $order['public_ref']);
    }

    public function updateOrderStatus(string $id): void
    {
        $admin = AdminAuth::requireAdmin();
        $orderId = Validator::wholeNumber($id, 99999999);
        $order = $orderId !== null ? AdminOrders::find($orderId) : null;
        if ($order === null) {
            abort(404, 'Order not found', 'We could not find that order.');
        }

        $toStatus = post('to_status');
        $isPickup = $order['fulfilment_method'] === 'pickup';
        $courierName = $isPickup ? '' : Validator::cleanText(post('courier_name'), 80);       // pickup orders have no courier
        $trackingRef = $isPickup ? '' : Validator::cleanText(post('courier_tracking_ref'), 80);

        if ($toStatus === 'dispatched' && $order['fulfilment_method'] === 'delivery') {
            $err = Validator::requiredText($courierName, 'the courier name', 2, 80);
            if ($err !== null) {
                flash($err, 'error');
                redirect('admin/orders/' . $orderId);
            }
        }

        $res = AdminOrders::updateStatus($orderId, $toStatus, (int) $admin['id'], $courierName, $trackingRef);
        if (!$res['ok']) {
            flash($res['error'] ?? 'Could not update order status.', 'error');
            redirect('admin/orders/' . $orderId);
        }

        $updated = $res['order'];
        if ($toStatus === 'dispatched') {
            Mailer::send((string) $updated['email'], (string) $updated['customer_name'], 'order_dispatched', [
                'order' => $updated,
                'courierName' => $courierName,
                'trackingRef' => $trackingRef,
            ], $orderId);
        } elseif ($toStatus === 'delivered') {
            Mailer::send((string) $updated['email'], (string) $updated['customer_name'], 'order_delivered', [
                'order' => $updated,
            ], $orderId);
        }

        $label = match ($toStatus) {
            'dispatched' => $isPickup ? 'ready for pickup' : 'dispatched',
            'delivered' => $isPickup ? 'collected' : 'delivered',
            default => str_replace('_', ' ', $toStatus),
        };
        flash('Order ' . $updated['public_ref'] . ' marked as ' . $label . '.' . (in_array($toStatus, ['dispatched', 'delivered'], true) ? ' The customer has been emailed.' : ''));
        redirect('admin/orders/' . $orderId);
    }

    // ===================== PRODUCTS & STOCK BATCHES =====================

    public function products(): void
    {
        $admin = AdminAuth::requireAdmin();
        render_private('admin/products', [
            'admin' => $admin,
            'products' => AdminCatalog::allProducts(),
        ], 'Admin: Products & Stock');
    }

    public function newProduct(): void
    {
        $admin = AdminAuth::requireOwner();
        $this->renderProductForm($admin, null, [
            'name' => '', 'brand_id' => '', 'new_brand' => '', 'category_id' => '',
            'description' => '', 'ingredients' => '', 'how_to_use' => '', 'is_active' => true, 'image_path' => null,
        ], []);
    }

    public function createProduct(): void
    {
        $admin = AdminAuth::requireOwner();
        $this->saveProductForm($admin, null);
    }

    public function editProduct(string $id): void
    {
        $admin = AdminAuth::requireAdmin();
        $productId = Validator::wholeNumber($id, 99999999);
        $product = $productId !== null ? AdminCatalog::findProduct($productId) : null;
        if ($product === null) {
            abort(404, 'Product not found', 'We could not find that product.');
        }

        $this->renderProductForm($admin, $product, $product + ['new_brand' => ''], []);
    }

    public function updateProduct(string $id): void
    {
        $admin = AdminAuth::requireOwner();
        $productId = Validator::wholeNumber($id, 99999999);
        $product = $productId !== null ? AdminCatalog::findProduct($productId) : null;
        if ($product === null) {
            abort(404, 'Product not found', 'We could not find that product.');
        }

        $this->saveProductForm($admin, $product);
    }

    public function addVariant(string $id): void
    {
        AdminAuth::requireOwner();
        $productId = Validator::wholeNumber($id, 99999999);
        if ($productId === null || AdminCatalog::findProduct($productId) === null) {
            abort(404, 'Product not found', 'We could not find that product.');
        }

        $label = Validator::cleanText(post('label'), 80);
        $sku = Validator::cleanText(post('sku'), 60);
        $priceRaw = post('price');
        $low = Validator::wholeNumber(post('low_stock_threshold') !== '' ? post('low_stock_threshold') : '3', 1000) ?? 3;

        $err = Validator::requiredText($label, 'a size or shade label', 1, 80)
            ?? Validator::requiredText($sku, 'a SKU code', 2, 60);
        if ($err === null && (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $priceRaw) || (float) $priceRaw <= 0)) {
            $err = 'Enter a valid price greater than 0.';
        }
        if ($err === null && !preg_match('/^[A-Za-z0-9_-]{2,60}$/', $sku)) {
            $err = 'SKU may contain only letters, numbers, dashes and underscores.';
        }
        if ($err !== null) {
            flash($err, 'error');
            redirect('admin/products/' . $productId);
        }

        if (!AdminCatalog::addVariant($productId, $label, $sku, (float) $priceRaw, $low)) {
            flash('That SKU already exists. Choose a unique SKU.', 'error');
            redirect('admin/products/' . $productId);
        }
        flash('Added option "' . $label . '".');
        redirect('admin/products/' . $productId);
    }

    public function updateVariant(string $id): void
    {
        AdminAuth::requireOwner();
        $productId = Validator::wholeNumber($id, 99999999);
        $variantId = Validator::wholeNumber(post('variant_id'), 99999999);
        $priceRaw = post('price');
        $low = Validator::wholeNumber(post('low_stock_threshold'), 1000);
        $active = !empty($_POST['is_active']);

        if ($productId === null || $variantId === null || $low === null || !preg_match('/^\d{1,7}(\.\d{1,2})?$/', $priceRaw) || (float) $priceRaw <= 0) {
            flash('Enter valid variant price and low-stock threshold values.', 'error');
            redirect('admin/products/' . (int) $id);
        }

        AdminCatalog::updateVariant($variantId, $productId, (float) $priceRaw, $low, $active);
        flash('Option updated.');
        redirect('admin/products/' . $productId);
    }

    public function addBatch(string $id): void
    {
        $admin = AdminAuth::requireAdmin();
        $productId = Validator::wholeNumber($id, 99999999);
        if ($productId === null || AdminCatalog::findProduct($productId) === null) {
            abort(404, 'Product not found', 'We could not find that product.');
        }

        $variantId = Validator::wholeNumber(post('variant_id'), 99999999);
        $qty = Validator::wholeNumber(post('qty_received'), 100000);
        $batchCode = Validator::cleanText(post('batch_code'), 60);
        $expiry = post('expiry_date');

        if ($variantId === null || $qty === null) {
            flash('Choose a variant and enter a valid whole-number quantity.', 'error');
            redirect('admin/products/' . $productId);
        }
        if ($expiry !== '') {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', $expiry);
            if ($dt === false || $dt->format('Y-m-d') !== $expiry) {
                flash('Enter a valid expiry date (YYYY-MM-DD), or leave it blank.', 'error');
                redirect('admin/products/' . $productId);
            }
            if ($dt->format('Y-m-d') <= date('Y-m-d')) {     // stock that expires today or earlier can never be sold
                flash('That expiry date has already passed. Expired stock cannot be added for sale.', 'error');
                redirect('admin/products/' . $productId);
            }
        }

        if (!AdminCatalog::addBatch($variantId, $productId, $batchCode ?: null, $expiry ?: null, $qty, (int) $admin['id'])) {
            flash('Could not add stock batch for that option.', 'error');
            redirect('admin/products/' . $productId);
        }
        flash('Stock batch recorded (' . $qty . ' units).');
        redirect('admin/products/' . $productId);
    }
        /** Owner only: the skin quiz tags for one product (skin types, concerns, goals, ingredients it contains). */
    public function saveTags(string $id): void
    {
        AdminAuth::requireOwner();
        $productId = Validator::wholeNumber($id, 99999999);
        if ($productId === null || AdminCatalog::findProduct($productId) === null) {
            abort(404, 'Product not found', 'We could not find that product.');
        }
        $ids = is_array($_POST['tags'] ?? null) ? $_POST['tags'] : []; // no box ticked means no tags
        SkinQuiz::saveTags($productId, $ids);              // the model drops any id that is not a real tag
        flash('Skin quiz tags saved.');
        redirect('admin/products/' . $productId);
    }


    public function writeOffBatch(string $id): void
    {
        $admin = AdminAuth::requireOwner();
        $productId = Validator::wholeNumber($id, 99999999);
        $batchId = Validator::wholeNumber(post('batch_id'), 99999999);
        if ($productId === null || $batchId === null || !AdminCatalog::writeOffBatch($batchId, $productId, (int) $admin['id'])) {
            flash('Could not write off that batch.', 'error');
        } else {
            flash('Batch written off to 0 remaining units.', 'info');
        }
        redirect('admin/products/' . (int) $id);
    }

    // ===================== STAFF MANAGEMENT (OWNER ONLY) =====================

    public function returns(): void
    {
        $admin = AdminAuth::requireOwner();
        render_private('admin/returns', [
            'admin' => $admin,
            'requests' => AdminOrders::returnRequests(),
        ], 'Admin: Returns & Exchanges');
    }

    public function decideReturn(string $id): void
    {
        $owner = AdminAuth::requireOwner();
        $reqId = Validator::wholeNumber($id, 99999999);
        $decision = post('decision');
        $res = $reqId !== null ? AdminOrders::decideReturn($reqId, $decision, (int) $owner['id']) : null;
        if ($res === null || empty($res['order'])) {
            flash('Could not update return request.', 'error');
            redirect('admin/returns');
        }

        $order = $res['order'];
        Mailer::send((string) $order['email'], (string) $order['customer_name'], 'return_status', [
            'order' => $order,
            'type' => $res['request']['type'],
            'status' => $res['status'],
        ], (int) $order['id']);

        flash('Return request for ' . $order['public_ref'] . ' marked as ' . $res['status'] . '.');
        redirect('admin/returns');
    }

    public function staff(): void
    {
        $admin = AdminAuth::requireOwner();
        render_private('admin/staff', [
            'admin' => $admin,
            'staff' => AdminUser::all(),
            'values' => ['name' => '', 'email' => '', 'role' => 'staff'],
            'errors' => [],
        ], 'Admin: Staff');
    }

    public function createStaff(): void
    {
        $admin = AdminAuth::requireOwner();
        $values = [
            'name' => Validator::cleanName(post('name')),
            'email' => Validator::cleanEmail(post('email')),
            'role' => in_array(post('role'), ['owner', 'staff'], true) ? post('role') : 'staff',
        ];
        $password = post('password', false);

        $errors = array_filter([
            'name' => Validator::name($values['name']),
            'email' => Validator::email($values['email']),
            'password' => Validator::password($password, post('password_confirm', false), $values['email'], $values['name']),
        ]);

        if (!$errors) {
            $id = AdminUser::create($values['name'], $values['email'], password_hash($password, PASSWORD_DEFAULT), $values['role']);
            if ($id === 0) {
                $errors['email'] = 'An admin or staff account with this email already exists.';
            }
        }
        if ($errors) {
            render_private('admin/staff', [
                'admin' => $admin,
                'staff' => AdminUser::all(),
                'values' => $values,
                'errors' => $errors,
            ], 'Admin: Staff');
            return;
        }

        flash('Staff account created for ' . $values['name'] . '.');
        redirect('admin/staff');
    }

    public function toggleStaff(): void
    {
        $owner = AdminAuth::requireOwner();
        $targetId = Validator::wholeNumber(post('admin_id'), 99999999);
        if ($targetId === null || $targetId === (int) $owner['id']) {
            flash('You cannot deactivate your own owner account.', 'error');
            redirect('admin/staff');
        }
        $target = AdminUser::findById($targetId);
        if ($target === null) {
            flash('Staff account not found.', 'error');
            redirect('admin/staff');
        }
        AdminUser::setActive($targetId, (int) $target['is_active'] !== 1);
        flash('Updated account status for ' . $target['name'] . '.');
        redirect('admin/staff');
    }

    // ===================== HELPERS =====================

    private function renderProductForm(array $admin, ?array $product, array $values, array $errors): void
    {
        $productId = $product ? (int) $product['id'] : null;
        render_private('admin/product_form', [
            'admin' => $admin,
            'product' => $product,
            'values' => $values,
            'errors' => $errors,
            'brands' => AdminCatalog::brands(),
            'categories' => AdminCatalog::categories(),
            'variants' => $productId ? AdminCatalog::variants($productId) : [],
            'batches' => $productId ? AdminCatalog::batches($productId) : [],
                        'skinAttributes' => $productId ? SkinQuiz::attributes() : [],
            'tagIds' => $productId ? SkinQuiz::tagIds($productId) : [],
        ], $product ? 'Edit: ' . $product['name'] : 'Add product');
    }

    private function saveProductForm(array $admin, ?array $existing): void
    {
        $values = [
            'name' => Validator::cleanText(post('name'), 200),
            'brand_id' => post('brand_id'),
            'new_brand' => Validator::cleanText(post('new_brand'), 120),
            'category_id' => post('category_id'),
            'description' => Validator::cleanText(post('description'), 2000),
            'ingredients' => Validator::cleanText(post('ingredients'), 2000),
            'how_to_use' => Validator::cleanText(post('how_to_use'), 2000),
            'is_active' => !empty($_POST['is_active']),
            'image_path' => $existing['image_path'] ?? null,
        ];

        $errors = [
            'name' => Validator::requiredText($values['name'], 'a product name', 2, 200),
        ];

        $catId = Validator::wholeNumber((string) $values['category_id'], 99999999);
        if ($catId === null || Database::one('SELECT id FROM categories WHERE id = :id', ['id' => $catId]) === null) {
            $errors['category_id'] = 'Choose a valid category.';
        }

        $brandId = null;
        if ($values['new_brand'] !== '') {
            $brandId = AdminCatalog::findOrCreateBrand($values['new_brand']);
        } else {
            $bid = Validator::wholeNumber((string) $values['brand_id'], 99999999);
            if ($bid === null || Database::one('SELECT id FROM brands WHERE id = :id', ['id' => $bid]) === null) {
                $errors['brand_id'] = 'Choose a brand or enter a new brand name.';
            } else {
                $brandId = $bid;
            }
        }

        $uploadedPath = null;
        if (!empty($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = $this->handleImageUpload($_FILES['image']);
            if (!$upload['ok']) {
                $errors['image'] = $upload['error'];
            } else {
                $uploadedPath = $upload['filename'];
            }
        }

        $errors = array_filter($errors);
        if ($errors) {
            if ($uploadedPath !== null) {
                @unlink(BASE_PATH . '/public/uploads/products/' . $uploadedPath);
            }
            $this->renderProductForm($admin, $existing, $values, $errors);
            return;
        }

        if ($uploadedPath !== null) {
            if (!empty($existing['image_path'])) {
                @unlink(BASE_PATH . '/public/uploads/products/' . basename((string) $existing['image_path']));
            }
            $values['image_path'] = $uploadedPath;
        }

        $savedId = AdminCatalog::saveProduct($existing ? (int) $existing['id'] : null, [
            'brand_id' => $brandId,
            'category_id' => $catId,
            'name' => $values['name'],
            'description' => $values['description'],
            'ingredients' => $values['ingredients'],
            'how_to_use' => $values['how_to_use'],
            'image_path' => $values['image_path'],
            'is_active' => $values['is_active'],
        ]);

        flash($existing ? 'Product updated.' : 'Product created. Add at least one size or shade and stock batch below.');
        redirect('admin/products/' . $savedId);
    }

    /** Securely validate and save an uploaded product photo (MIME + getimagesize + random filename). */
    private function handleImageUpload(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Photo upload failed. Try a smaller image.'];
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Invalid file upload.'];
        }
        if ((int) ($file['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['ok' => false, 'error' => 'Photo must be 2 MB or smaller.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        if ($ext === null || @getimagesize($tmp) === false) {
            return ['ok' => false, 'error' => 'Upload a valid JPG, PNG or WebP image.'];
        }

        $dir = BASE_PATH . '/public/uploads/products';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($tmp, $dir . '/' . $filename)) {
            return ['ok' => false, 'error' => 'Could not save uploaded photo.'];
        }
        return ['ok' => true, 'filename' => $filename];
    }
}
