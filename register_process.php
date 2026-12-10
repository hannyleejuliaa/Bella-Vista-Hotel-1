<?php

// Handles the Create Account form. Start the session and load the database and password rules.
session_start();

include __DIR__ . "/database.php";
include __DIR__ . "/password_rules.php";


// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: register.php");
    exit();
}

// Get form data
$firstName  = trim($_POST['first_name'] ?? '');
$middleName = trim($_POST['middle_name'] ?? '');
$lastName   = trim($_POST['last_name'] ?? '');
$email      = trim($_POST['email'] ?? '');
$password   = $_POST['password'] ?? '';
$confirm    = $_POST['confirm_password'] ?? '';

// Allowed name format: letters, spaces, dots, apostrophes and hyphens
$nameRe = '/^\p{L}[\p{L} .\'\-]+$/u';
// Collects any validation errors
$errors = [];

// Validate first name (required)
if ($firstName === '') {
    $errors['first_name'] = 'Please add your first name. Example: Juan';
} elseif (!preg_match($nameRe, $firstName)) {
    $errors['first_name'] = 'Please enter a valid first name. Example: Juan';
}

// Validate middle name
// Middle name is optional, but must be valid if it is filled in
if ($middleName !== '' && !preg_match($nameRe, $middleName)) {
    $errors['middle_name'] = 'Please enter a valid middle name, or leave it blank. Example: Santos';
}

// Validate last name (required)
if ($lastName === '') {
    $errors['last_name'] = 'Please add your last name. Example: Dela Cruz';
} elseif (!preg_match($nameRe, $lastName)) {
    $errors['last_name'] = 'Please enter a valid last name. Example: Dela Cruz';
}

// Validate email (valid format and must end in .com)
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/\.com$/i', $email)) {
    $errors['email'] = 'Please enter a valid email address ending in .com. Example: juan@gmail.com';
}

// Validate password using the shared password rules
if ($pwError = password_rule_error($password)) {
    $errors['password'] = $pwError;
}

// Check that both password boxes match
if ($password !== $confirm) {
    $errors['confirm_password'] = 'Passwords do not match.';
}

// The account stores one full name: First Middle Last
$fullname = trim(implode(' ', array_filter([$firstName, $middleName, $lastName], 'strlen')));

// Make sure the full name fits in the database column
if (!$errors && strlen($fullname) > 100) {
    $errors['general'] = 'Your name is too long. Please shorten it.';
}

// Send the person back to the form with the messages and what they typed
function back_with_errors($errors)
{
    $_SESSION['register_errors'] = $errors;
    $_SESSION['register_old'] = [
        'first_name'  => $_POST['first_name'] ?? '',
        'middle_name' => $_POST['middle_name'] ?? '',
        'last_name'   => $_POST['last_name'] ?? '',
        'email'       => $_POST['email'] ?? '',
    ];
    header("Location: register.php");
    exit();
}

// If there is any error, go back to the form
if ($errors) {
    back_with_errors($errors);
}

// Check if email already exists
$stmt = $conn->prepare(
    "SELECT user_id FROM users WHERE email = ?"
);

$stmt->bind_param("s", $email);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    $stmt->close();
    back_with_errors(['email' => 'Email already registered. Please use another email.']);
}

$stmt->close();

// Hash password
$hashedPassword = password_hash(
    $password,
    PASSWORD_DEFAULT
);

// Insert new account
$stmt = $conn->prepare(
    "INSERT INTO users 
    (fullname, email, password, user_type)
    VALUES (?, ?, ?, 'member')"
);

$stmt->bind_param(
    "sss",
    $fullname,
    $email,
    $hashedPassword
);

// Execute query
if ($stmt->execute()) {

    $stmt->close();
    $conn->close();

    header("Location: login.php?registered=success");
    exit();

} else {

    die("Registration failed: " . $stmt->error);

}

?>