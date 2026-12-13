<?php
require_once __DIR__ . '/../lib/session.php';

do_logout();
header('Location: login.php');
