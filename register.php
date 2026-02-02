<?php
session_start();
require 'config/config.php';
require_once 'includes/csrf.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    try {
        requireCSRFToken();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    
    if (empty($error)) {
        $full_name = $_POST['full_name'] ?? '';
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (!empty($full_name) && !empty($email) && !empty($password)) {
            if ($password !== $confirm_password) {
                $error = "Passwords do not match.";
            } else {
                try {
                    // Check if email exists
                    $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                    $check->execute([$email]);
                    if ($check->fetch()) {
                        $error = "Email is already registered.";
                    } else {
                        $hashed = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'user')");
                        if ($stmt->execute([$full_name, $email, $hashed])) {
                            $success = "Registration successful! You can now login.";
                            header("refresh:2;url=login.php");
                        }
                    }
                } catch (PDOException $e) {
                    error_log("Registration error: " . $e->getMessage());
                    $error = "An error occurred during registration. Please try again.";
                }
            }
        } else {
            $error = "Please fill in all fields.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - DICT Monitoring System</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .glass { background: rgba(255, 255, 255, 0.8); backdrop-filter: blur(20px); }
        .bg-mesh {
            background-color: #ffffff;
            background-image: radial-gradient(at 0% 0%, hsla(161,64%,91%,1) 0, transparent 50%), 
                              radial-gradient(at 100% 100%, hsla(217,100%,94%,1) 0, transparent 50%);
        }
    </style>
</head>
<body class="bg-mesh min-h-screen flex items-center justify-center p-6">
    <div class="w-full max-w-[400px]">
        <!-- Logo/Header -->
        <div class="flex items-center justify-center gap-5 mb-8">
            <img src="assets/img/logo.png" alt="Logo" class="h-14 drop-shadow-lg transition-transform hover:scale-105 duration-300">
            <div class="text-left">
                <h1 class="text-2xl font-bold text-zinc-900 leading-none">DICT ILCDB SDS</h1>
                <p class="text-zinc-500 text-sm mt-1.5">Surigao del Sur Office</p>
            </div>
        </div>

        <!-- Card -->
        <div class="glass border border-white/50 rounded-[24px] p-6 shadow-2xl shadow-zinc-200/50 animate-in fade-in slide-in-from-bottom-4 duration-700">
            <?php if ($error): ?>
                <div class="mb-6 p-4 bg-rose-50 border border-rose-100 rounded-2xl flex items-center gap-3 text-rose-600 animate-in fade-in zoom-in duration-300">
                    <i data-lucide="alert-circle" class="w-5 h-5"></i>
                    <p class="text-sm font-medium"><?php echo $error; ?></p>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="mb-6 p-4 bg-emerald-50 border border-emerald-100 rounded-2xl flex items-center gap-3 text-emerald-600 animate-in fade-in zoom-in duration-300">
                    <i data-lucide="check-circle" class="w-5 h-5"></i>
                    <p class="text-sm font-medium"><?php echo $success; ?></p>
                </div>
            <?php endif; ?>

            <form action="" method="POST" class="space-y-5">
                <?php echo csrfField(); ?>
                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Full Name</label>
                    <div class="relative group">
                        <i data-lucide="user" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 group-focus-within:text-black transition-colors"></i>
                        <input type="text" name="full_name" required placeholder="John Doe" 
                            class="w-full bg-white/50 border border-zinc-200 rounded-2xl py-3 pl-12 pr-4 text-sm focus:outline-none focus:border-black focus:ring-4 focus:ring-black/5 transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Email Address</label>
                    <div class="relative group">
                        <i data-lucide="mail" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 group-focus-within:text-black transition-colors"></i>
                        <input type="email" name="email" required placeholder="name@dict.gov.ph" 
                            class="w-full bg-white/50 border border-zinc-200 rounded-2xl py-3 pl-12 pr-4 text-sm focus:outline-none focus:border-black focus:ring-4 focus:ring-black/5 transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Password</label>
                    <div class="relative group">
                        <i data-lucide="lock" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 group-focus-within:text-black transition-colors"></i>
                        <input type="password" name="password" required placeholder="••••••••" 
                            class="w-full bg-white/50 border border-zinc-200 rounded-2xl py-3 pl-12 pr-4 text-sm focus:outline-none focus:border-black focus:ring-4 focus:ring-black/5 transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-1.5">
                    <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Confirm Password</label>
                    <div class="relative group">
                        <i data-lucide="lock-keyhole" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 group-focus-within:text-black transition-colors"></i>
                        <input type="password" name="confirm_password" required placeholder="••••••••" 
                            class="w-full bg-white/50 border border-zinc-200 rounded-2xl py-3 pl-12 pr-4 text-sm focus:outline-none focus:border-black focus:ring-4 focus:ring-black/5 transition-all outline-none">
                    </div>
                </div>

                <div class="pt-1">
                    <button type="submit" class="w-full bg-black text-white rounded-xl py-3 font-bold text-sm shadow-xl shadow-black/10 hover:bg-zinc-800 transition-all flex items-center justify-center gap-2 group">
                        Create Account
                        <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-1 transition-transform"></i>
                    </button>
                </div>
            </form>

            <div class="mt-6 pt-6 border-t border-zinc-100 text-center">
                <p class="text-sm text-zinc-500">
                    Already have an account? 
                    <a href="login.php" class="text-black font-bold hover:underline">Sign in</a>
                </p>
            </div>
        </div>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
