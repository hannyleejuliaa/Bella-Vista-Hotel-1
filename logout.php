<?php

// Logs the customer out: resume the session so it can be cleared
session_start();

// Empty all stored login data (user_id, fullname, etc.)
$_SESSION = [];

// Destroy the session completely
session_destroy();

// Send the visitor back to the homepage
header("Location: Homepage.php");
exit;

?>
