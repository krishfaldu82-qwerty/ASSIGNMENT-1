<?php
// Sign out of THIS device only. Photos and the visitor code are kept, so the visitor can sign in again later.
require __DIR__ . '/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    forget_device();
    flash('success', 'You are signed out. Your photos are still saved.');
}
redirect('login.php');
