<?php
session_start();
require 'config/config.php';
require_once 'includes/csrf.php';

// If already logged in, redirect to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    try {
        requireCSRFToken();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    
    if (empty($error)) {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';

        if (!empty($email) && !empty($password)) {
            try {
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, $user['password'])) {
                    // Regenerate session ID for security
                    session_regenerate_id(true);
                    
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['show_welcome'] = true;

                    header("Location: index.php");
                    exit;
                } else {
                    $error = "Invalid email or password.";
                }
            } catch (PDOException $e) {
                error_log("Login error: " . $e->getMessage());
                $error = "An error occurred. Please try again.";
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
    <title>Login - DICT Monitoring System</title>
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
                <h1 class="text-2xl font-bold text-zinc-900 tracking-tight leading-none">DICT ILCDB SDS</h1>
                <p class="text-zinc-500 text-sm mt-1.5">Surigao del Sur Office</p>
            </div>
        </div>

        <!-- Login Card -->
        <div class="glass border border-white/50 rounded-[24px] p-6 shadow-2xl shadow-zinc-200/50 animate-in fade-in slide-in-from-bottom-4 duration-700">
            <?php if ($error): ?>
                <div class="mb-6 p-4 bg-rose-50 border border-rose-100 rounded-2xl flex items-center gap-3 text-rose-600 animate-in fade-in zoom-in duration-300">
                    <i data-lucide="alert-circle" class="w-5 h-5"></i>
                    <p class="text-sm font-medium"><?php echo $error; ?></p>
                </div>
            <?php endif; ?>

            <form action="" method="POST" class="space-y-6">
                <?php echo csrfField(); ?>
                <div class="space-y-2">
                    <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest ml-1">Email Address</label>
                    <div class="relative group">
                        <i data-lucide="mail" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 group-focus-within:text-black transition-colors"></i>
                        <input type="email" name="email" required placeholder="name@dict.gov.ph" 
                            class="w-full bg-white/50 border border-zinc-200 rounded-2xl py-3.5 pl-12 pr-4 text-sm focus:outline-none focus:border-black focus:ring-4 focus:ring-black/5 transition-all outline-none">
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex items-center justify-between ml-1">
                        <label class="text-xs font-bold text-zinc-400 uppercase tracking-widest">Password</label>
                        <a href="#" class="text-xs font-bold text-black hover:underline">Forgot?</a>
                    </div>
                    <div class="relative group">
                        <i data-lucide="lock" class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 group-focus-within:text-black transition-colors"></i>
                        <input type="password" name="password" required placeholder="••••••••" 
                            class="w-full bg-white/50 border border-zinc-200 rounded-2xl py-3.5 pl-12 pr-4 text-sm focus:outline-none focus:border-black focus:ring-4 focus:ring-black/5 transition-all outline-none">
                    </div>
                </div>

                <div class="flex items-center gap-3 ml-1">
                    <input type="checkbox" id="remember" class="w-4 h-4 rounded border-zinc-300 text-black focus:ring-black">
                    <label for="remember" class="text-sm text-zinc-500 select-none">Remember me for 30 days</label>
                </div>

                <button type="submit" class="w-full bg-black text-white rounded-xl py-3 font-bold text-sm shadow-xl shadow-black/10 hover:bg-zinc-800 transition-all hover:translate-y-[-2px] active:translate-y-0 flex items-center justify-center gap-2 group">
                    Sign In
                    <i data-lucide="arrow-right" class="w-4 h-4 group-hover:translate-x-1 transition-transform"></i>
                </button>
            </form>

            <div class="mt-6 pt-6 border-t border-zinc-100 text-center">
                <p class="text-sm text-zinc-500">
                    Don't have an account? 
                    <a href="register.php" class="text-black font-bold hover:underline">Create one</a>
                </p>
            </div>
        </div>

        <p class="text-center text-[10px] text-zinc-400 mt-6 uppercase tracking-widest opacity-50">
            &copy; 2026 DICT monitoring system
        </p>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
