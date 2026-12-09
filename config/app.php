<?php
// App-wide settings. Safe to commit (no secrets here).

// URL path where the app lives.
//   XAMPP in htdocs/yourapp  ->  '/yourapp'
//   Hosted at the site root  ->  ''
define('BASE_URL', '/yourapp');

define('APP_NAME', 'EyBook');

// Where uploaded files are saved (profile photos, IDs, review photos)
define('UPLOAD_DIR', __DIR__ . '/../uploads');
define('UPLOAD_URL', BASE_URL . '/uploads');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB

date_default_timezone_set('Asia/Manila');
