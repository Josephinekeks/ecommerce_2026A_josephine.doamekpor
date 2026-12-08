# Pamfet Glow Skincare: online store

PHP 8 + MySQL, MVC structure, no framework. The bag is in place. Checkout and Paystack are the next stage.

## Run it on XAMPP
1. Put this folder in `C:\xampp\htdocs\pamfet-glow`.
2. Start Apache and MySQL in the XAMPP Control Panel.
3. In phpMyAdmin create a database called `pamfet_glow`, then import `database/schema.sql` and then `database/seed.sql`.
4. Open `http://localhost/pamfet-glow/`. No `.env` is needed on localhost. If something is wrong, open `http://localhost/pamfet-glow/health`.
5. For real email later: `composer require phpmailer/phpmailer`, then copy `.env.example` to `.env` and set `MAIL_DRIVER=smtp` with your SMTP details.

## Structure
- `public/`            web root: `index.php` (front controller and route map), `assets/style.css`, `assets/script.js`
- `app/helpers.php`    reusable functions (settings, links, forms, icons, product card)
- `app/core/`          Database, Router, Security (Csrf, Validator, Auth, RateLimit), Mailer
- `app/models/`        Catalogue (products), Accounts (customers and login tokens), Bag (session cart)
- `app/controllers/`   ShopController (public pages), AccountController (sign up, login, reset), CartController (the bag)
- `app/views/`         one template per page, plus the shared layout
- `database/`          schema.sql and seed.sql
