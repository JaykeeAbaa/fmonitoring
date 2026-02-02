<?php
/**
 * UI Components Helper Functions
 * 
 * Reusable PHP functions for generating UI components
 * 
 * @package MonitoringSystem
 * @author DICT SDS
 */

/**
 * Generate a toast notification (for server-side use)
 * 
 * @param string $message Message to display
 * @param string $type Type: success, error, warning, info
 * @param int $duration Duration in milliseconds
 * @return string JavaScript code
 */
function showToast($message, $type = 'info', $duration = 5000) {
    $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    return "<script>toast.{$type}('{$message}', {$duration});</script>";
}

/**
 * Generate a loading overlay
 * 
 * @param string $id Unique ID
 * @param string $message Loading message
 * @return string HTML/JavaScript
 */
function showLoading($id = 'default', $message = 'Loading...') {
    $message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    return "<script>loading.show('{$id}', '{$message}');</script>";
}

/**
 * Hide loading overlay
 * 
 * @param string $id Loading ID
 * @return string JavaScript code
 */
function hideLoading($id = 'default') {
    return "<script>loading.hide('{$id}');</script>";
}

/**
 * Generate a badge
 * 
 * @param string $text Badge text
 * @param string $type Type: success, error, warning, info
 * @return string HTML
 */
function badge($text, $type = 'info') {
    $types = [
        'success' => 'badge-success',
        'error' => 'badge-error',
        'warning' => 'badge-warning',
        'info' => 'badge-info'
    ];
    $class = $types[$type] ?? $types['info'];
    $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    return "<span class='badge {$class}'>{$text}</span>";
}

/**
 * Generate an empty state
 * 
 * @param string $title Title text
 * @param string $description Description text
 * @param string $icon Icon name (lucide)
 * @return string HTML
 */
function emptyState($title, $description = '', $icon = 'inbox') {
    $title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $description = htmlspecialchars($description, ENT_QUOTES, 'UTF-8');
    return "
        <div class='empty-state'>
            <div class='empty-state-icon'>
                <i data-lucide='{$icon}' class='w-16 h-16'></i>
            </div>
            <h3 class='empty-state-title'>{$title}</h3>
            " . ($description ? "<p class='empty-state-description'>{$description}</p>" : "") . "
        </div>
    ";
}

/**
 * Generate pagination HTML
 * 
 * @param int $currentPage Current page number
 * @param int $totalPages Total number of pages
 * @param string $baseUrl Base URL for pagination links
 * @return string HTML
 */
function pagination($currentPage, $totalPages, $baseUrl = '') {
    if ($totalPages <= 1) return '';
    
    $html = '<div class="flex items-center justify-between border-t border-zinc-200 bg-white px-4 py-3 sm:px-6">';
    $html .= '<div class="flex flex-1 justify-between sm:hidden">';
    
    // Previous button (mobile)
    if ($currentPage > 1) {
        $prevUrl = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . ($currentPage - 1);
        $html .= "<a href='{$prevUrl}' class='relative inline-flex items-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50'>Previous</a>";
    } else {
        $html .= '<span class="relative inline-flex items-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-400 cursor-not-allowed">Previous</span>';
    }
    
    // Next button (mobile)
    if ($currentPage < $totalPages) {
        $nextUrl = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . ($currentPage + 1);
        $html .= "<a href='{$nextUrl}' class='relative ml-3 inline-flex items-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50'>Next</a>";
    } else {
        $html .= '<span class="relative ml-3 inline-flex items-center rounded-md border border-zinc-300 bg-white px-4 py-2 text-sm font-medium text-zinc-400 cursor-not-allowed">Next</span>';
    }
    
    $html .= '</div>';
    $html .= '<div class="hidden sm:flex sm:flex-1 sm:items-center sm:justify-between">';
    $html .= '<div><p class="text-sm text-zinc-700">Page <span class="font-medium">' . $currentPage . '</span> of <span class="font-medium">' . $totalPages . '</span></p></div>';
    $html .= '<div><nav class="isolate inline-flex -space-x-px rounded-md shadow-sm" aria-label="Pagination">';
    
    // Previous button
    if ($currentPage > 1) {
        $prevUrl = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . ($currentPage - 1);
        $html .= "<a href='{$prevUrl}' class='relative inline-flex items-center rounded-l-md px-2 py-2 text-zinc-400 ring-1 ring-inset ring-zinc-300 hover:bg-zinc-50 focus:z-20 focus:outline-offset-0'><i data-lucide='chevron-left' class='w-5 h-5'></i></a>";
    }
    
    // Page numbers
    $start = max(1, $currentPage - 2);
    $end = min($totalPages, $currentPage + 2);
    
    if ($start > 1) {
        $url = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=1';
        $html .= "<a href='{$url}' class='relative inline-flex items-center px-4 py-2 text-sm font-semibold text-zinc-900 ring-1 ring-inset ring-zinc-300 hover:bg-zinc-50 focus:z-20 focus:outline-offset-0'>1</a>";
        if ($start > 2) {
            $html .= '<span class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-zinc-700 ring-1 ring-inset ring-zinc-300">...</span>';
        }
    }
    
    for ($i = $start; $i <= $end; $i++) {
        if ($i == $currentPage) {
            $html .= "<span class='relative z-10 inline-flex items-center bg-black px-4 py-2 text-sm font-semibold text-white focus:z-20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-black'>{$i}</span>";
        } else {
            $url = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . $i;
            $html .= "<a href='{$url}' class='relative inline-flex items-center px-4 py-2 text-sm font-semibold text-zinc-900 ring-1 ring-inset ring-zinc-300 hover:bg-zinc-50 focus:z-20 focus:outline-offset-0'>{$i}</a>";
        }
    }
    
    if ($end < $totalPages) {
        if ($end < $totalPages - 1) {
            $html .= '<span class="relative inline-flex items-center px-4 py-2 text-sm font-semibold text-zinc-700 ring-1 ring-inset ring-zinc-300">...</span>';
        }
        $url = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . $totalPages;
        $html .= "<a href='{$url}' class='relative inline-flex items-center px-4 py-2 text-sm font-semibold text-zinc-900 ring-1 ring-inset ring-zinc-300 hover:bg-zinc-50 focus:z-20 focus:outline-offset-0'>{$totalPages}</a>";
    }
    
    // Next button
    if ($currentPage < $totalPages) {
        $nextUrl = $baseUrl . (strpos($baseUrl, '?') !== false ? '&' : '?') . 'page=' . ($currentPage + 1);
        $html .= "<a href='{$nextUrl}' class='relative inline-flex items-center rounded-r-md px-2 py-2 text-zinc-400 ring-1 ring-inset ring-zinc-300 hover:bg-zinc-50 focus:z-20 focus:outline-offset-0'><i data-lucide='chevron-right' class='w-5 h-5'></i></a>";
    }
    
    $html .= '</nav></div></div></div>';
    
    return $html;
}

/**
 * Include UI enhancement scripts and styles
 * 
 * @return string HTML
 */
function includeUIEnhancements() {
    // Determine base path relative to document root
    $scriptPath = $_SERVER['SCRIPT_NAME'];
    $basePath = dirname($scriptPath);
    if ($basePath === '/' || $basePath === '\\') {
        $basePath = '';
    }
    
    return "
        <!-- UI Enhancement Styles -->
        <link rel='stylesheet' href='{$basePath}/assets/css/ui-enhancements.css'>
        
        <!-- UI Enhancement Scripts -->
        <script src='{$basePath}/assets/js/toast.js'></script>
        <script src='{$basePath}/assets/js/loading.js'></script>
        <script src='{$basePath}/assets/js/form-validation.js'></script>
        <script src='{$basePath}/assets/js/enhanced-modal.js'></script>
        <script src='{$basePath}/assets/js/enhanced-search.js'></script>
    ";
}
