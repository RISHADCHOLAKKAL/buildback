<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

logout_user();
session_start();
set_flash('info', 'You have been signed out securely.');
redirect(BASE_URL . '/index.php');

