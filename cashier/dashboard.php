<?php
// Role-specific page; rendered by the central controller.
if (!defined('CAR_RENTAL_ENTRY') || ($role ?? '') !== 'cashier') { http_response_code(403); exit('Access denied.'); }
require dirname(__DIR__) . '/includes/templates/dashboard.php';
