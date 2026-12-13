<?php
require_once __DIR__ . '/../lib/session.php';

header('Location: ' . (current_nick() !== null ? 'dashboard.php' : 'login.php'));
