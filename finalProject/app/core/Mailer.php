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

use PHPMailer\PHPMailer\PHPMailer; // I use the PHPMailer library to talk to the SMTP mail server

/*
 * Mailer.php: everything about email in one place.
 * I call Mailer::send('welcome', ...) and it builds the message, sends it (or saves a preview file while I develop)
 * and records the result in the email_log table.
 */
final class Mailer
{
    /**
     * I send one email. It never throws, because a mail problem must not undo an order or a sign-up.
     * It returns false when sending failed, and the failure is kept in email_log and the PHP error log.
     */
    public static function send(string $toEmail, string $toName, string $template, array $data = [], ?int $orderId = null): bool
    {
        $subject = $template;                                // placeholder for the log if building the message fails
        $status = 'failed';                                  // I assume failure until it works
        $error = null;
        try {
            [$subject, $body] = self::template($template, $data); // the subject and message for this kind of email
            $html = self::frame($subject, $body);            // wrapped in the shared branded layout
            if (env('MAIL_DRIVER', 'log') === 'smtp') {      // MAIL_DRIVER=smtp means really send it
                self::deliver($toEmail, $toName, $subject, $html);
                $status = 'sent';
            } else {                                         // MAIL_DRIVER=log means just save it as a file I can open
                self::savePreview($toEmail, $html);
                $status = 'logged';
            }
        } catch (Throwable $e) {
            error_log('Email "' . $template . '" to ' . $toEmail . ' failed: ' . $e->getMessage()); // I keep the reason for myself
            $error = mb_substr($e->getMessage(), 0, 250);
        }
        self::record($toEmail, $template, $subject, $status, $error, $orderId); // one log row per attempt
        return $status !== 'failed';
    }

    // ===================== THE EMAIL TEXTS =====================

    /** I return [subject, body] for each kind of email. Adding a new email means adding one line here. */
    private static function template(string $name, array $d): array
    {
        return match ($name) {
            'welcome' => ['Welcome to Pamfet Glow',
                self::heading('Welcome to Pamfet Glow, ' . e($d['name']))
                . self::para('Your account is ready. Please confirm your email address so we know it is really you.')
                . self::button($d['verifyUrl'], 'Confirm my email')
                . self::para('The link works for 48 hours. If the button does not work, copy this address into your browser:<br>' . e($d['verifyUrl']), true)
                . self::para('If you did not create this account, you can ignore this email.', true)],

            'password_reset' => ['Reset your Pamfet Glow password',
                self::heading('Reset your password')
                . self::para('Hi ' . e($d['name']) . ', we received a request to reset the password for your Pamfet Glow account.')
                . self::button($d['resetUrl'], 'Choose a new password')
                . self::para('This link works once and expires in 60 minutes. If the button does not work, copy this address into your browser:<br>' . e($d['resetUrl']), true)
                . self::para('If you did not ask for this, you can ignore this email. Your password has not changed.', true)],

            'password_changed' => ['Your Pamfet Glow password was changed',
                self::heading('Your password was changed')
                . self::para('Hi ' . e($d['name']) . ', the password for your Pamfet Glow account was changed on ' . e($d['when']) . '.')
                . self::para('If this was you, there is nothing more to do.')
                . self::para('If it was not you, <a href="' . e($d['forgotUrl']) . '" style="color:#7A1F45;">reset your password now</a> and message us on WhatsApp.')],

            'order_confirmation' => ['Your Pamfet Glow order ' . $d['order']['public_ref'] . ' is confirmed',
                self::orderConfirmationBody($d['order'], $d['items'], $d['trackingUrl'] ?? null)],

            'owner_new_order' => ['New paid order ' . $d['order']['public_ref'] . ' (' . money($d['order']['total_charged']) . ')',
                self::ownerNewOrderBody($d['order'], $d['items'])],

            'owner_refund_needed' => ['Refund needed: order ' . $d['order']['public_ref'] . ' was paid but an item sold out',
                self::heading('Refund needed for ' . e($d['order']['public_ref']))
                . self::para(e($d['order']['customer_name']) . ' paid ' . e(money($d['order']['total_charged']))
                    . ', but an item sold out before the payment finished, so the order was cancelled and no stock was taken.')
                . self::para('<strong>Phone:</strong> ' . e($d['order']['phone']) . '<br><strong>Email:</strong> ' . e($d['order']['email']))
                . self::para('Please refund the full amount from your Paystack dashboard (Transactions, then Refund), then contact the customer.')],

            'order_dispatched' => ($d['order']['fulfilment_method'] ?? '') === 'pickup'
                ? ['Your Pamfet Glow order is ready for pickup',             // pickup orders: no courier, no courier fee
                    self::heading('Your order is ready for pickup')
                    . self::para('Hi ' . e($d['order']['customer_name']) . ', order <strong>' . e($d['order']['public_ref']) . '</strong> is packed and ready to collect in ' . e(business_location()) . '.')
                    . self::para('Message us on WhatsApp to arrange a time, and bring your order reference with you.')
                    . self::para('If something is wrong with your order, you can ask for a return or exchange within 48 hours of collecting it.')]
                : ['Your Pamfet Glow order is on its way',
                    self::heading('Your order is on its way')
                    . self::para('Hi ' . e($d['order']['customer_name']) . ', order <strong>' . e($d['order']['public_ref']) . '</strong> is out for delivery'
                        . (!empty($d['courierName']) ? ' with ' . e($d['courierName']) : '') . '.')
                    . (!empty($d['trackingRef']) ? self::para('Courier tracking reference: <strong>' . e($d['trackingRef']) . '</strong>') : '')
                    . self::para('Please keep your phone on. Pay the courier\'s fee directly to the courier when your order arrives.')
                    . self::para('If something is wrong with your order, you can ask for a return or exchange within 48 hours of today.')],

            'order_delivered' => ['Your Pamfet Glow order ' . $d['order']['public_ref'] . ' has been ' . (($d['order']['fulfilment_method'] ?? '') === 'pickup' ? 'collected' : 'delivered'),
                self::heading(($d['order']['fulfilment_method'] ?? '') === 'pickup' ? 'Order collected' : 'Order delivered')
                . self::para('Hi ' . e($d['order']['customer_name']) . ', your order <strong>' . e($d['order']['public_ref']) . '</strong> has been marked as ' . (($d['order']['fulfilment_method'] ?? '') === 'pickup' ? 'collected' : 'delivered') . '.')
                . (($d['order']['fulfilment_method'] ?? '') === 'pickup'
                    ? self::para('If something is wrong with your order, you can ask for a return or exchange within 48 hours from now, on your order page.')
                    : '')
                . self::para('Thank you for shopping with Pamfet Glow Skincare! If you need anything, message us on WhatsApp.')],

            'return_requested' => ['We received your ' . $d['type'] . ' request for ' . $d['order']['public_ref'],
                self::heading(ucfirst($d['type']) . ' request received')
                . self::para('Hi ' . e($d['order']['customer_name']) . ', we have received your ' . e($d['type']) . ' request for order <strong>' . e($d['order']['public_ref']) . '</strong>.')
                . self::para('Reason submitted: ' . e($d['reason']))
                . self::para('The owner will review your request and send you an update by email soon.')],

            'owner_return_request' => ['New ' . $d['type'] . ' request for order ' . $d['order']['public_ref'],
                self::heading('New ' . e($d['type']) . ' request')
                . self::para('<strong>Order:</strong> ' . e($d['order']['public_ref']) . '<br>'
                    . '<strong>Customer:</strong> ' . e($d['order']['customer_name']) . ' (' . e($d['order']['phone']) . ')<br>'
                    . '<strong>Reason:</strong> ' . e($d['reason']))
                . self::para('Review and approve or reject this request in the Admin Returns page.')],

            'return_status' => ['Update on your ' . $d['type'] . ' request (' . $d['order']['public_ref'] . ')',
                self::heading(ucfirst($d['type']) . ' request ' . e($d['status']))
                . self::para('Hi ' . e($d['order']['customer_name']) . ', your ' . e($d['type']) . ' request for order <strong>' . e($d['order']['public_ref']) . '</strong> is now <strong>' . e($d['status']) . '</strong>.')
                . self::para($d['status'] === 'approved'
                    ? 'Please message us on WhatsApp with your order reference so we can arrange the return or exchange.'
                    : ($d['status'] === 'completed'
                        ? 'Your return or exchange has been completed. Thank you for shopping with Pamfet Glow.'
                        : 'If you have questions about this decision, message us on WhatsApp with your order reference.'))],

            default => throw new InvalidArgumentException('Unknown email template: ' . $name), // a typo in a template name fails loudly
        };
    }

    /** The order confirmation has a table of items, so I build it in its own method. */
    private static function orderConfirmationBody(array $order, array $items, ?string $trackingUrl = null): string
    {
        $cell = 'padding:8px 0;border-bottom:1px solid #DDD0E8;font-size:15px;'; // the same cell style for every row
        $rows = '';
        foreach ($items as $item) {                          // one table row per product bought
            $rows .= '<tr><td style="' . $cell . '">' . e($item['product_name']) . ' (' . e($item['variant_label']) . ') &times; ' . (int) $item['qty'] . '</td>'
                . '<td align="right" style="' . $cell . '">' . e(money($item['line_total'])) . '</td></tr>';
        }
        $where = $order['fulfilment_method'] === 'delivery'  // the text depends on delivery or pickup
            ? self::heading('Delivery', 17)
                . self::para('We will send your order to ' . e($order['address_line']) . ', ' . e($order['city']) . (!empty($order['region']) ? ', ' . e($order['region']) : '') . '.')
                . self::para('A courier delivers your order. The courier\'s fee depends on your location and you pay the courier directly, so it is not part of the total above.')
            : self::heading('Pickup', 17)
                . self::para('You chose to pick up your order. We will message you when it is ready.');
        $trackBlock = $trackingUrl ? self::button($trackingUrl, 'Track your order') : '';
        return self::heading('Thank you, ' . e($order['customer_name']) . '. We have your order.')
            . self::para('Your payment went through and order <strong>' . e($order['public_ref']) . '</strong> is being prepared.')
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows
            . '<tr><td style="padding:12px 0;font-weight:bold;">Total paid online</td>'
            . '<td align="right" style="padding:12px 0;font-weight:bold;">' . e(money($order['total_charged'])) . '</td></tr></table>'
            . $where
            . $trackBlock
            . self::para('Returns and exchanges are accepted within 48 hours of dispatch.');
    }

    private static function ownerNewOrderBody(array $order, array $items): string
    {
        $cell = 'padding:8px 0;border-bottom:1px solid #DDD0E8;font-size:15px;';
        $rows = '';
        foreach ($items as $item) {
            $rows .= '<tr><td style="' . $cell . '">' . e($item['product_name']) . ' (' . e($item['variant_label']) . ') &times; ' . (int) $item['qty'] . '</td>'
                . '<td align="right" style="' . $cell . '">' . e(money($item['line_total'])) . '</td></tr>';
        }
        $fulfilment = $order['fulfilment_method'] === 'delivery'
            ? 'Delivery to ' . e($order['address_line']) . ', ' . e($order['city']) . ', ' . e((string) $order['region'])
                . (!empty($order['digital_address']) ? ' (' . e($order['digital_address']) . ')' : '')
            : 'Pickup in ' . e(business_location());
        return self::heading('New paid order: ' . e($order['public_ref']))
            . self::para('<strong>Customer:</strong> ' . e($order['customer_name']) . '<br>'
                . '<strong>Phone:</strong> ' . e($order['phone']) . '<br>'
                . '<strong>Email:</strong> ' . e($order['email']) . '<br>'
                . '<strong>Fulfilment:</strong> ' . $fulfilment
                . (!empty($order['notes']) ? '<br><strong>Notes:</strong> ' . e($order['notes']) : ''))
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows
            . '<tr><td style="padding:12px 0;font-weight:bold;">Paid online</td>'
            . '<td align="right" style="padding:12px 0;font-weight:bold;">' . e(money($order['total_charged'])) . '</td></tr></table>';
    }

    // ===================== SMALL HTML PIECES (email clients need inline styles) =====================

    private static function heading(string $html, int $size = 22): string
    {
        return "  <h1 style=\"margin:16px 0 12px;font-size:" . $size . "px;color:#5E1636;\">" . $html . "</h1>\n";
    }

    private static function para(string $html, bool $small = false): string
    {
        return "  <p style=\"margin:0 0 14px;" . ($small ? 'font-size:14px;color:#5F5069;' : '') . "\">" . $html . "</p>\n";
    }

    private static function button(string $url, string $label): string
    {
        return "  <p style=\"margin:0 0 20px;\"><a href=\"" . e($url) . "\" style=\"display:inline-block;background:#7A1F45;color:#FFFFFF;"
            . "text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:999px;\">" . e($label) . "</a></p>\n";
    }

    /** The branded frame around every email: burgundy top bar, content, and a footer with contact details. */
    private static function frame(string $subject, string $body): string
    {
        return "<!doctype html>\n"
            . "<html lang=\"en\">\n"
            . "<head>\n"
            . "  <meta charset=\"utf-8\">\n"
            . "  <meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n"
            . "  <title>" . e($subject) . "</title>\n"
            . "</head>\n"
            . "<body style=\"margin:0;padding:0;background:#F0E8F6;font-family:Arial,Helvetica,sans-serif;color:#241B2F;\">\n"
            . "  <table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\" style=\"background:#F0E8F6;\">\n"
            . "    <tr>\n"
            . "      <td align=\"center\" style=\"padding:24px 12px;\">\n"
            . "        <table role=\"presentation\" width=\"600\" cellpadding=\"0\" cellspacing=\"0\" style=\"max-width:600px;width:100%;background:#FFFFFF;border-radius:12px;overflow:hidden;\">\n"
            . "          <tr>\n"
            . "            <td style=\"background:#5E1636;padding:20px 28px;color:#FBF8FC;font-size:22px;font-weight:bold;\">Pamfet Glow</td>\n"
            . "          </tr>\n"
            . "          <tr>\n"
            . "            <td style=\"padding:12px 28px 20px;font-size:16px;line-height:1.6;\">\n"
            . $body
            . "            </td>\n"
            . "          </tr>\n"
            . "          <tr>\n"
            . "            <td style=\"padding:18px 28px;background:#FBF8FC;font-size:13px;line-height:1.5;color:#5F5069;\">\n"
            . "              Questions? Message us on <a href=\"" . e(whatsapp_link()) . "\" style=\"color:#7A1F45;\">WhatsApp</a>.<br>\n"
            . "              Pamfet Glow Skincare, " . e(business_location()) . "\n"
            . "            </td>\n"
            . "          </tr>\n"
            . "        </table>\n"
            . "      </td>\n"
            . "    </tr>\n"
            . "  </table>\n"
            . "</body>\n"
            . "</html>\n";
    }

    // ===================== SENDING, PREVIEW AND LOG =====================

    /** I send through the SMTP server named in .env using PHPMailer. */
    private static function deliver(string $toEmail, string $toName, string $subject, string $html): void
    {
        $mail = new PHPMailer(true);                         // true makes PHPMailer throw exceptions on failure
        $mail->isSMTP();                                     // send through an SMTP server
        $mail->Host = (string) env('MAIL_HOST', '');         // the server address
        $mail->Port = (int) env('MAIL_PORT', '587');         // its port
        $mail->Timeout = 10;                                 // I never keep a customer waiting more than 10 seconds for a mail server

        $encryption = strtolower((string) env('MAIL_ENCRYPTION', 'tls')); // tls, ssl or none
        $mail->SMTPSecure = match ($encryption) {
            'ssl' => PHPMailer::ENCRYPTION_SMTPS,            // port 465
            'tls' => PHPMailer::ENCRYPTION_STARTTLS,         // port 587
            default => '',                                   // no encryption, only for local test servers
        };
        $mail->SMTPAutoTLS = $encryption === 'tls';

        $username = (string) env('MAIL_USERNAME', '');
        $mail->SMTPAuth = $username !== '';                  // log in only when a username is configured
        $mail->Username = $username;
        $mail->Password = (string) env('MAIL_PASSWORD', '');

        $from = (string) env('MAIL_FROM_ADDRESS', 'orders@example.com');
        $mail->CharSet = 'UTF-8';                            // so names like Akosua and symbols like GH₵ arrive correctly
        $mail->setFrom($from, (string) env('MAIL_FROM_NAME', 'Pamfet Glow Skincare'));
        $mail->addReplyTo($from);                            // replies come back to the shop
        $mail->addAddress($toEmail, $toName);                // PHPMailer rejects addresses that try to inject extra headers

        $mail->isHTML(true);                                 // the body is HTML
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = self::toText($html);                // a plain-text version for mail apps that do not show HTML
        $mail->send();
    }

    /** I turn the HTML email into readable plain text. */
    private static function toText(string $html): string
    {
        $html = preg_replace('#<style.*?</style>#is', '', $html);                // drop style blocks
        $html = preg_replace('#<a[^>]+href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html); // links become "text (address)"
        $html = preg_replace('#<(br\s*/?|/p|/tr|/h[1-3]|/li)>#i', "\n", $html);   // line breaks where blocks end
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');       // remove the tags
        $text = preg_replace("/[ \t]+\n/", "\n", $text);                          // trim line ends
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));                     // at most one blank line in a row
    }

    /** While developing I save each email as an HTML file in storage/mail, so I can open it in a browser. */
    private static function savePreview(string $toEmail, string $html): void
    {
        $folder = BASE_PATH . '/storage/mail';
        if (!is_dir($folder)) {                              // create the folder if it is missing
            mkdir($folder, 0775, true);
        }
        $name = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 6) . '-' . preg_replace('/[^a-z0-9]+/i', '-', $toEmail) . '.html';
        file_put_contents($folder . '/' . $name, $html);
    }

    /** I record every attempt in email_log, so I can show the owner what was sent and what failed. */
    private static function record(string $toEmail, string $template, string $subject, string $status, ?string $error, ?int $orderId): void
    {
        safely(fn () => Database::run(                       // a logging problem must never break the page, so it is wrapped
            'INSERT INTO email_log (order_id, to_email, template, subject, status, error) VALUES (:order_id, :to_email, :template, :subject, :status, :error)',
            ['order_id' => $orderId, 'to_email' => $toEmail, 'template' => $template, 'subject' => mb_substr($subject, 0, 200), 'status' => $status, 'error' => $error]
        ), null);
    }
}
