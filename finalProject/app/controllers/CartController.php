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
 * CartController.php: the bag page and the three actions that change it.
 * Every change is a POST with a CSRF token. Quantities are whole numbers checked again against live stock.
 */
final class CartController
{
    public function show(): void
    {
        $lines = Bag::sync()['lines'];
        render_private('cart', [
            'lines' => $lines,
            'notices' => Bag::notices(),
            'subtotal' => Bag::subtotal($lines),
        ], 'Your bag');
    }

    public function add(): void
    {
        if (!self::allowed()) {
            return;
        }
        $variantId = Validator::wholeNumber(post('variant_id'), 9999999);
        $qty = Validator::wholeNumber(post('qty'), 9999999);
        $back = self::returnPath();
        if ($variantId === null || $qty === null) {
            flash('Enter a whole number of items. Spaces, decimals and words are not a quantity.', 'error');
            redirect($back);
        }
        $result = Bag::add($variantId, $qty);
        flash($result['message'], $result['ok'] ? 'success' : 'error');
        redirect($result['ok'] ? 'cart' : $back);
    }

    public function update(): void
    {
        if (!self::allowed()) {
            return;
        }
        $variantId = Validator::wholeNumber(post('variant_id'), 9999999);
        $qty = Validator::wholeNumber(post('qty'), 9999999);
        if ($variantId === null || $qty === null) {
            flash('Enter a whole number of items. Spaces, decimals and words are not a quantity.', 'error');
            redirect('cart');
        }
        $result = Bag::update($variantId, $qty);
        flash($result['message'], $result['ok'] ? 'success' : 'error');
        redirect('cart');
    }

    public function remove(): void
    {
        if (!self::allowed()) {
            return;
        }
        $variantId = Validator::wholeNumber(post('variant_id'), 9999999);
        if ($variantId === null) {
            flash('That item could not be removed.', 'error');
            redirect('cart');
        }
        $result = Bag::remove($variantId);
        flash($result['message'], $result['ok'] ? 'success' : 'error');
        redirect('cart');
    }

    /** Thirty bag changes in five minutes is enough for a person and tight for a script. */
    private static function allowed(): bool
    {
        if (RateLimit::allow('bag', 30, 300)) {
            return true;
        }
        flash('Too many bag updates. Please wait a few minutes and try again.', 'error');
        redirect('cart');
    }

    /** After adding, I only send the visitor back to a product page or the bag, never to another site. */
    private static function returnPath(): string
    {
        $path = Validator::localPath(post('return'));
        if ($path === 'cart' || str_starts_with($path, 'product/')) {
            return $path;
        }
        return 'shop';
    }
}
