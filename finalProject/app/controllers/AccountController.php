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
 * AccountController.php: everything about customer accounts.
 * Sign up, log in, log out, forgot and reset password, confirm email, and the account page.
 * Guest checkout stays possible, so none of this is forced on a customer.
 */
final class AccountController
{
    /**
     * A valid bcrypt hash of a throw-away string. When an email is unknown I still check the typed password against it,
     * so the page takes the same time and cannot be used to find out which emails have accounts.
     */
    private const DUMMY_HASH = '$2y$10$hWdRg22uiX/KVPRn3CXI7uclwxEi0NetbgcuCmwDzHbIYncSwDktq';

    // ===================== LOG IN =====================

    public function showLogin(): void
    {
        if (Auth::check()) {                                 // already logged in, so there is nothing to do here
            redirect('account');
        }
        $this->showAuth('login', 'Log in', ['values' => ['email' => '']]);
    }

    public function login(): void
    {
        $email = Validator::cleanEmail(post('email'));       // I normalise the email
        $password = post('password', false);                 // the password is read untouched
        $error = null;

        if ($email === '' || $password === '' || trim($password) === '') {
            $error = 'Enter your email address and password.'; // spaces alone do not count as a login attempt
        } elseif (Auth::isLocked($email) || AdminAuth::isLocked($email)) { // too many wrong attempts recently
            $error = 'Too many unsuccessful attempts. Please wait 15 minutes, or reset your password.';
        } else {
            $customer = Customer::findByEmail($email);       // null when there is no such account
            $passwordOk = password_verify($password, $customer['password_hash'] ?? self::DUMMY_HASH); // always do the check, even for unknown emails

            if ($customer !== null && $passwordOk && (int) $customer['is_active'] === 1) { // everything is right
                if (password_needs_rehash($customer['password_hash'], PASSWORD_DEFAULT)) { // PHP raised its recommended strength
                    Customer::updatePassword((int) $customer['id'], password_hash($password, PASSWORD_DEFAULT));
                }
                Auth::clearFailures($email);                 // the success resets the failure count
                Auth::login((int) $customer['id']);          // new session id and remember the customer
                flash('Welcome back, ' . explode(' ', $customer['name'])[0] . '.'); // greet by first name
                redirect(next_page() !== '' ? next_page() : 'account'); // go to the page they wanted, or the account page
            }

            // Owner and staff can also sign in from the main login page; they land on the admin dashboard
            $admin = AdminUser::findByEmail($email);
            $adminOk = password_verify($password, $admin['password_hash'] ?? self::DUMMY_HASH);
            if ($admin !== null && $adminOk && (int) $admin['is_active'] === 1) {
                if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                    Database::run('UPDATE admins SET password_hash = :hash WHERE id = :id', [
                        'hash' => password_hash($password, PASSWORD_DEFAULT),
                        'id' => (int) $admin['id'],
                    ]);
                }
                Auth::clearFailures($email);
                AdminAuth::clearFailures($email);
                AdminAuth::completeLogin((int) $admin['id']); // owner and staff go straight to the dashboard
                flash('Welcome back, ' . explode(' ', (string) $admin['name'])[0] . '.');
                redirect('admin');
            }

            Auth::recordFailure($email);                     // count this failure
            $error = 'The email or password is not correct.'; // the same message for a wrong password and an unknown email
        }
        $this->showAuth('login', 'Log in', ['values' => ['email' => $email], 'error' => $error]);
    }

    // ===================== CREATE ACCOUNT =====================

    public function showRegister(): void
    {
        if (Auth::check()) {
            redirect('account');
        }
        $this->showAuth('register', 'Create an account', ['values' => ['name' => '', 'email' => '', 'phone' => '', 'privacy' => false, 'marketing' => false]]);
    }

    public function register(): void
    {
        $values = [                                          // what the visitor typed, kept so I can show it again after an error
            'name' => Validator::cleanName(post('name')),
            'email' => Validator::cleanEmail(post('email')),
            'phone' => post('phone'),
            'privacy' => !empty($_POST['privacy']),          // mandatory privacy notice consent
            'marketing' => !empty($_POST['marketing']),      // the optional "email me about new products" tick-box
        ];
        if (!RateLimit::allow('register', 10, 600)) {
            $this->showAuth('register', 'Create an account', ['values' => $values, 'error' => 'Too many sign-up attempts. Please wait a few minutes and try again.']);
            return;
        }
        $password = post('password', false);
        $errors = array_filter([                             // array_filter drops the null results, leaving only real errors
            'name' => Validator::name($values['name']),
            'email' => Validator::email($values['email']),
            'phone' => Validator::phone($values['phone']),
            'password' => Validator::password($password, post('password_confirm', false), $values['email'], $values['name']),
            'privacy' => $values['privacy'] ? null : 'Please read and accept the Privacy Notice to create an account.',
        ]);

        $id = 0;
        if (!$errors) {                                      // the input is valid, so I try to create the account
            $id = Customer::create($values['name'], $values['email'], $values['phone'], password_hash($password, PASSWORD_DEFAULT), $values['marketing']); // I store only a hash, never the password
            if ($id === 0) {                                 // the email is already registered
                $errors['email'] = 'An account with this email already exists. Log in, or reset your password.';
            }
        }
        if ($errors) {                                       // show the form again with the messages
            $this->showAuth('register', 'Create an account', ['values' => $values, 'errors' => $errors]);
            return;
        }

        Auth::login($id);                                    // the new customer is logged in straight away
        $this->emailTokenLink(['id' => $id, 'name' => $values['name'], 'email' => $values['email']], 'email_verify', 60 * 48, 'welcome', 'verify-email', 'verifyUrl');
        flash('Your account is ready. We emailed you a link to confirm your email address.');
        redirect(next_page() !== '' ? next_page() : 'account');
    }

    // ===================== LOG OUT (a POST, so another website cannot log a customer out with a link) =====================

    public function logout(): void
    {
        Auth::logout();
        flash('You are logged out.', 'info');
        redirect('/');
    }

    // ===================== FORGOT PASSWORD =====================

    public function showForgot(): void
    {
        $this->showAuth('forgot', 'Reset your password', ['values' => ['email' => '']]);
    }

    public function forgot(): void
    {
        $email = Validator::cleanEmail(post('email'));
        if (!RateLimit::allow('forgot', 6, 300)) {
            $this->showAuth('forgot', 'Reset your password', ['values' => ['email' => $email], 'error' => 'Too many reset requests. Please wait a few minutes and try again.']);
            return;
        }
        $error = Validator::email($email);                   // null when the email looks valid

        if ($error === null) {
            $customer = Customer::findByEmail($email);
            // I send at most one reset email every 2 minutes per account, so nobody can flood a customer's inbox
            if ($customer !== null && (int) $customer['is_active'] === 1
                && !AuthToken::recentlyIssued('customer', (int) $customer['id'], 'password_reset', 2)) {
                $this->emailTokenLink($customer, 'password_reset', 60, 'password_reset', 'reset-password', 'resetUrl');
            }
        }
        // I give the same answer whether or not the email has an account, so this form cannot reveal who is registered
        $this->showAuth('forgot', 'Reset your password', ['values' => ['email' => $email], 'errors' => ['email' => $error], 'sent' => $error === null]);
    }

    // ===================== RESET PASSWORD (from the emailed link) =====================

    public function showReset(string $token): void
    {
        $this->showAuth('reset', 'Choose a new password', ['token' => $token, 'valid' => AuthToken::isValid('customer', 'password_reset', $token)]);
    }

    public function reset(): void
    {
        $token = post('token');
        $password = post('password', false);
        $ownerId = AuthToken::accountId('customer', 'password_reset', $token); // whose link is this? (does not use it up)
        $owner = $ownerId !== null ? Customer::findById($ownerId) : null;
        $problem = Validator::password($password, post('password_confirm', false), $owner['email'] ?? null, $owner['name'] ?? null);
        if ($problem !== null) {                             // show the form again WITHOUT using the link up
            $this->showAuth('reset', 'Choose a new password', ['token' => $token, 'valid' => AuthToken::isValid('customer', 'password_reset', $token), 'errors' => ['password' => $problem]]);
            return;
        }

        $id = AuthToken::consume('customer', 'password_reset', $token); // use the token up; null when invalid or expired
        $customer = $id !== null ? Customer::findById($id) : null;
        if ($customer === null) {
            $this->showAuth('reset', 'Choose a new password', ['token' => $token, 'valid' => false]);
            return;
        }

        Customer::updatePassword($id, password_hash($password, PASSWORD_DEFAULT)); // save the new password as a hash
        $this->sendPasswordChanged($customer);               // tell the owner of the account it changed
        flash('Your password has been changed. Log in with your new password.');
        redirect('login');
    }

    // ===================== CONFIRM EMAIL (from the emailed link) =====================

    public function verifyEmail(string $token): void
    {
        $id = AuthToken::consume('customer', 'email_verify', $token);
        if ($id !== null) {                                  // a valid, unused, unexpired link
            Customer::markVerified($id);
            flash('Thank you. Your email address is confirmed.');
        } else {
            flash('That confirmation link is not valid, or it has expired.', 'error');
        }
        redirect(Auth::check() ? 'account' : 'login');
    }

    // ===================== ACCOUNT PAGE =====================

    public function account(): void
    {
        Auth::requireLogin('/account');                      // guests are sent to log in first
        $this->showAccount([]);
    }

    public function changePassword(): void
    {
        Auth::requireLogin('/account');
        $customer = Auth::customer();
        $errors = [];

        if (Auth::isLocked($customer['email'])) {            // the current-password box is also protected against guessing
            $errors['current_password'] = 'Too many unsuccessful attempts. Please wait 15 minutes.';
        } elseif (!password_verify(post('current_password', false), $customer['password_hash'])) {
            Auth::recordFailure($customer['email']);
            $errors['current_password'] = 'That is not your current password.';
        }
        $newPassword = post('new_password', false);
        $problem = Validator::password($newPassword, post('new_password_confirm', false), $customer['email'], $customer['name']);
        if ($problem !== null) {
            $errors['new_password'] = $problem;
        } elseif (password_verify($newPassword, $customer['password_hash'])) {
            $errors['new_password'] = 'Choose a new password that is different from your current password.';
        }
        if ($errors) {
            $this->showAccount($errors);
            return;
        }

        Auth::clearFailures($customer['email']);
        Customer::updatePassword((int) $customer['id'], password_hash($newPassword, PASSWORD_DEFAULT));
        session_regenerate_id(true);                         // a new session id after a password change
        $this->sendPasswordChanged($customer);
        flash('Your password has been changed.');
        redirect('account');
    }

    // ===================== SMALL SHARED HELPERS =====================

    /** I show one of the four forms of the auth.php template. $extra carries values, errors and so on. */
    private function showAuth(string $form, string $title, array $extra): void
    {
        render_private('auth', $extra + ['form' => $form, 'next' => next_page(), 'values' => [], 'errors' => [], 'error' => null], $title);
    }

    private function showAccount(array $errors): void
    {
        $customer = Auth::customer();
        render_private('account', [
            'customer' => $customer,
            'orders' => Customer::recentOrders((int) $customer['id']),
            'errors' => $errors,
        ], 'Your account');
    }

    /** I make a one-time token and email its link. The welcome email and the reset email both use this. */
    private function emailTokenLink(array $customer, string $purpose, int $minutes, string $template, string $route, string $urlKey): void
    {
        try {
            $token = AuthToken::create('customer', (int) $customer['id'], $purpose, $minutes);
            Mailer::send($customer['email'], $customer['name'], $template, [
                'name' => $customer['name'],
                $urlKey => trusted_url($route . '/' . $token), // the link must be built from APP_URL, not the request
            ]);
        } catch (Throwable $e) {
            error_log('Email "' . $template . '" not sent: ' . $e->getMessage()); // a mail problem must never block the customer
        }
    }

    /** I email "your password was changed", so the owner of the account notices if it was not them. */
    private function sendPasswordChanged(array $customer): void
    {
        try {
            Mailer::send($customer['email'], $customer['name'], 'password_changed', [
                'name' => $customer['name'],
                'when' => date('j F Y, g:i a'),
                'forgotUrl' => trusted_url('forgot-password'),
            ]);
        } catch (Throwable $e) {
            error_log('Password changed email not sent: ' . $e->getMessage());
        }
    }
}
