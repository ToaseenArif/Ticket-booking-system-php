# Wayfare — PHP + MySQL Ticket Booking Web Application

A full-stack travel booking application built with **PHP**, **MySQL (PDO)**, **HTML5**, **CSS3**, and **Vanilla JavaScript**.

---

## 🚀 Quick Setup with XAMPP (Step-by-Step)

### 1. Copy the Project to XAMPP `htdocs`
Copy this `wayfare-php` folder to your XAMPP web root:
- Windows default path: `C:\xampp\htdocs\wayfare-php`

### 2. Start Apache and MySQL
1. Open the **XAMPP Control Panel**.
2. Click **Start** next to **Apache**.
3. Click **Start** next to **MySQL**.

### 3. Import the Database in phpMyAdmin
1. Open your browser and go to: [http://localhost/phpmyadmin](http://localhost/phpmyadmin)
2. Click on the **Import** tab at the top.
3. Click **Choose File** and select:
   `C:\xampp\htdocs\wayfare-php\database\wayfare.sql`
4. Scroll down and click **Import** (or **Go**).
5. The `wayfare` database and all 5 tables will be created automatically with seed routes and a demo account.

*(Alternative via MySQL CLI in XAMPP Shell: `mysql -u root -p < database/wayfare.sql`)*

### 4. Verify Database Configuration (`config.php`)
By default, XAMPP uses:
- **Host**: `localhost`
- **Database**: `wayfare`
- **User**: `root`
- **Password**: `""` (blank/empty)

If your MySQL setup has a password, update line 13 in `config.php`:
```php
const DB_HOST = 'localhost';
const DB_NAME = 'wayfare';
const DB_USER = 'root';
const DB_PASS = ''; // Enter your MySQL password here if any
```

### 5. Launch the Application
Open your browser and visit:
👉 **[http://localhost/wayfare-php/](http://localhost/wayfare-php/)**

---

## 🔑 Demo Login Account

You can use the pre-configured demo account to test sign in and booking:
- **Email**: `demo@wayfare.pk`
- **Password**: `password123`

Or register a new account on the **Sign In / Sign Up** page.

---

## 📂 Project Structure & Backend Features

| File / Folder | Purpose & Backend Logic |
|---|---|
| [`config.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/config.php) | PDO MySQL database connection, session handling, and helper functions (`h()`, `is_logged_in()`). |
| [`database/wayfare.sql`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/database/wayfare.sql) | Full database schema & seed data (`users`, `routes`, `bookings`, `newsletter_subscribers`, `partners`). |
| [`index.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/index.php) | Homepage with dynamic route search, live popular routes from DB, deals slider, FAQs, and newsletter subscription handler. |
| [`results.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/results.php) | Live search results for Bus, Train, and Flight tickets. Handles instant ticket booking into `bookings` table. |
| [`my_bookings.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/my_bookings.php) | User dashboard displaying all booked tickets with route details, travel date, passengers, and booking cancellation option. |
| [`signin.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/signin.php) | User authentication (Sign In & Sign Up) with secure password hashing (`password_hash` / `password_verify`). |
| [`logout.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/logout.php) | Clears session and logs out user. |
| [`partner.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/partner.php) | Partner application submission form with server-side validation and database persistence. |
| [`events.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/events.php) | Events coming soon page. |
| [`includes/header.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/includes/header.php) | Auth-aware sticky navigation bar with active user greeting and quick links. |
| [`includes/footer_full.php`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/includes/footer_full.php) | Standard website footer. |
| [`style.css`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/style.css) | Custom styling with glassmorphism, responsive grid, and modern UI tokens. |
| [`script.js`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/script.js) | Homepage interactive features (tab switching, deals slider, datepicker constraint, FAQ accordion). |
| [`auth.js`](file:///c:/Users/hp/Downloads/wayfare-php/wayfare-php/auth.js) | Tab switching between Sign in and Sign up forms. |

---

## 🗄️ Database Tables Overview

1. **`users`**: User registration and login credentials (`id`, `name`, `email`, `password_hash`, `created_at`).
2. **`routes`**: Inventory of bus, train, and flight routes with prices, schedules, and operators.
3. **`bookings`**: Records of tickets booked by users with route ID, travel date, passenger count, and timestamps.
4. **`newsletter_subscribers`**: Email addresses subscribed to weekly fare drops.
5. **`partners`**: Business partner onboarding applications.
