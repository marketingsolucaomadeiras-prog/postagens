<?php
require_once __DIR__ . '/includes/auth.php';

if (currentUser()) {
    header('Location: ' . BASE_URL . '/dashboard.php');
} else {
    header('Location: ' . BASE_URL . '/login.php');
}
exit;
