# EyBook — Camera Rental Web App

A responsive camera & gear rental site built with PHP, HTML, CSS, JavaScript and MySQL, with an AI rental assistant powered by Google Gemini (free tier).

## Team
- Name 1
- Name 2

## Features
- Browse and search cameras, lenses, drones by category
- Sign up / log in (hashed passwords, CSRF protection)
- Request rentals by date with availability check and auto-computed total
- "My Rentals" page with status (pending → approved → out → returned)
- **AI assistant** (bottom-right "Ask AI") that recommends gear from the live catalog based on the shoot and budget

## Setup (XAMPP)
1. Clone into `C:\xampp\htdocs\EY-BOOK-WebApp`
2. Start Apache and MySQL
3. In phpMyAdmin, import `database/schema.sql` (creates the `camera_rental` database with sample gear)
4. Copy `config/db.example.php` to `config/db.php` and edit if needed
5. For AI: copy `config/ai.example.php` to `config/ai.php` and paste your free Gemini API key (get one at https://aistudio.google.com/apikey). Make sure the `curl` extension is enabled in `php.ini`.
6. Open `http://localhost/EY-BOOK-WebApp`

`config/db.php` and `config/ai.php` are git-ignored — never commit your keys.
