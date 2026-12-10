<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Bella Vista </title>
    <!-- Main stylesheet -->
    <link rel="stylesheet" href="Design.css">
    <!-- Background music script -->
    <script src="music.js"></script>
</head>
<body>

<!-- Login form section -->
<section class="form-section">

    <h1>Welcome Back!</h1>
    <p>Login to your Bella Vista account.</p>

    <!-- Show a message depending on what the URL says (just registered / password reset / login failed) -->
    <?php
    if (isset($_GET['registered'])) {
        echo "<p>Your account was created. Please log in.</p>";
    }
    if (isset($_GET['reset'])) {
        echo "<p class='success'>Your password was changed. Please log in with your new password.</p>";
    }
    if (isset($_GET['error'])) {
        echo "<p class='error'>Invalid email or password.</p>";
    }
    ?>

    <!-- Login form: sends the email and password to login_process.php -->
    <form action="login_process.php" method="POST">

        <label>Email Address</label>
        <input type="email" name="email" required>

        <label>Password</label>
        <input type="password" name="password" required>

        <!-- Link to the password reset page -->
        <a href="forgot_password.php" class="forgot-link">Forgot password?</a>

        <button type="submit" class="btn">
            Login
        </button>

    </form>

    <!-- Links for new users and to go back home -->
    <p>Don't have an account?</p>

    <p><a href="register.php">Create an Account</a></p>

    <p><a href="Homepage.php">Back to Homepage</a></p>

</section>

<!-- Script for the show/hide password button -->
<script src="password_toggle.js"></script>
<!-- Script for the chat assistant -->
<script src="chatbot.js"></script>
</body>
</html>