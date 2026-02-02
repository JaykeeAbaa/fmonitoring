<?php
/**
 * CSRF Protection Helper Functions
 * 
 * Usage:
 * - Generate token: <?php echo generateCSRFToken(); ?>
 * - Validate in POST: validateCSRFToken($_POST['csrf_token'])
 */

/**
 * Generate or retrieve CSRF token
 * @return string CSRF token
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_time'] = time();
    }
    
    // Regenerate token if expired (1 hour)
    $tokenLifetime = 3600; // 1 hour
    if (isset($_SESSION['csrf_token_time']) && 
        (time() - $_SESSION['csrf_token_time']) > $tokenLifetime) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_time'] = time();
    }
    
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 * @param string $token Token to validate
 * @return bool True if valid, false otherwise
 */
function validateCSRFToken($token) {
    if (!isset($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    
    // Check token lifetime (1 hour)
    $tokenLifetime = 3600;
    if (isset($_SESSION['csrf_token_time']) && 
        (time() - $_SESSION['csrf_token_time']) > $tokenLifetime) {
        return false;
    }
    
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Get CSRF token field for forms
 * @return string HTML hidden input field
 */
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validate CSRF token from POST request
 * Throws exception if invalid
 * @throws Exception If CSRF token is invalid
 */
function requireCSRFToken() {
    $token = $_POST['csrf_token'] ?? '';
    if (!validateCSRFToken($token)) {
        throw new Exception('Invalid or expired CSRF token. Please refresh the page and try again.');
    }
}
