<?php
/**
 * Mobile Navigation Component
 * 
 * Reusable mobile navigation menu for all module pages
 * 
 * @package MonitoringSystem
 * @author DICT SDS
 */

// Determine current module
$scriptPath = $_SERVER['SCRIPT_NAME'];
$pathParts = explode('/', trim($scriptPath, '/'));
$currentModule = '';

// Check if we're in a module directory
if (in_array('modules', $pathParts)) {
    $modulesIndex = array_search('modules', $pathParts);
    if (isset($pathParts[$modulesIndex + 1])) {
        $currentModule = $pathParts[$modulesIndex + 1];
    }
}

// Check if we're on dashboard
$isDashboard = (basename($scriptPath) === 'index.php' && !in_array('modules', $pathParts));

// Navigation links
$navLinks = [
    ['href' => '../../index.php', 'label' => 'Dashboard', 'active' => $isDashboard],
    ['href' => '../spark/index.php', 'label' => 'SPARK', 'active' => $currentModule === 'spark'],
    ['href' => '../tmd/index.php', 'label' => 'TMD', 'active' => $currentModule === 'tmd'],
    ['href' => '../tech4ed/index.php', 'label' => 'Tech4ED', 'active' => $currentModule === 'tech4ed'],
    ['href' => '../epmd/index.php', 'label' => 'EPMD', 'active' => $currentModule === 'epmd'],
    ['href' => '../competency/index.php', 'label' => 'Competency', 'active' => $currentModule === 'competency'],
    ['href' => '../click/index.php', 'label' => 'CLICK', 'active' => $currentModule === 'click'],
];

// Adjust paths for dashboard
if ($isDashboard) {
    foreach ($navLinks as &$link) {
        $link['href'] = str_replace('../../', '', $link['href']);
        $link['href'] = str_replace('../', 'modules/', $link['href']);
    }
}
?>

<!-- Mobile Menu Button -->
<button id="mobileMenuButton" class="md:hidden w-10 h-10 rounded-full bg-zinc-900 flex items-center justify-center hover:bg-zinc-800 transition" aria-label="Toggle menu">
    <i data-lucide="menu" class="w-5 h-5 text-zinc-400" id="menuIcon"></i>
</button>

<!-- Mobile Menu Overlay -->
<div id="mobileMenuOverlay" class="fixed inset-0 bg-black/60 backdrop-blur-sm z-[9998] hidden md:hidden" onclick="closeMobileMenu()"></div>

<!-- Mobile Menu -->
<div id="mobileMenu" class="fixed top-0 left-0 h-full w-64 bg-black border-r border-zinc-800 z-[9999] transform -translate-x-full transition-transform duration-300 md:hidden">
    <div class="flex flex-col h-full">
        <!-- Mobile Menu Header -->
        <div class="flex items-center justify-between p-6 border-b border-zinc-800">
            <div class="flex items-center gap-2">
                <img src="<?php echo $isDashboard ? 'assets/img/logo.png' : '../../assets/img/logo.png'; ?>" alt="DICT Logo" class="h-8 w-auto">
                <span class="text-lg font-medium tracking-tight text-white">DICT SDS</span>
            </div>
            <button onclick="closeMobileMenu()" class="w-8 h-8 rounded-full bg-zinc-900 flex items-center justify-center hover:bg-zinc-800 transition">
                <i data-lucide="x" class="w-5 h-5 text-zinc-400"></i>
            </button>
        </div>
        
        <!-- Mobile Menu Navigation -->
        <nav class="flex-1 overflow-y-auto p-4 space-y-2">
            <?php foreach ($navLinks as $link): ?>
                <a href="<?php echo htmlspecialchars($link['href'], ENT_QUOTES, 'UTF-8'); ?>" 
                   class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm transition-colors <?php echo $link['active'] ? 'bg-zinc-900 text-white' : 'text-zinc-400 hover:bg-zinc-900 hover:text-white'; ?>"
                   onclick="closeMobileMenu()">
                    <?php if ($link['active']): ?>
                        <i data-lucide="circle" class="w-2 h-2 text-white"></i>
                    <?php else: ?>
                        <i data-lucide="circle" class="w-2 h-2 text-transparent"></i>
                    <?php endif; ?>
                    <span><?php echo htmlspecialchars($link['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        
        <!-- Mobile Menu Footer -->
        <div class="p-4 border-t border-zinc-800">
            <a href="<?php echo $isDashboard ? 'logout.php' : '../../logout.php'; ?>" 
               class="flex items-center gap-3 px-4 py-3 rounded-lg text-sm text-zinc-400 hover:bg-zinc-900 hover:text-white transition-colors">
                <i data-lucide="log-out" class="w-5 h-5"></i>
                <span>Logout</span>
            </a>
        </div>
    </div>
</div>

<script>
function toggleMobileMenu() {
    const menu = document.getElementById('mobileMenu');
    const overlay = document.getElementById('mobileMenuOverlay');
    const icon = document.getElementById('menuIcon');
    
    if (menu.classList.contains('-translate-x-full')) {
        // Open menu
        menu.classList.remove('-translate-x-full');
        overlay.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        icon.setAttribute('data-lucide', 'x');
    } else {
        // Close menu
        closeMobileMenu();
    }
    
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
}

function closeMobileMenu() {
    const menu = document.getElementById('mobileMenu');
    const overlay = document.getElementById('mobileMenuOverlay');
    const icon = document.getElementById('menuIcon');
    
    menu.classList.add('-translate-x-full');
    overlay.classList.add('hidden');
    document.body.style.overflow = '';
    icon.setAttribute('data-lucide', 'menu');
    
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }
}

// Initialize mobile menu button
document.addEventListener('DOMContentLoaded', function() {
    const menuButton = document.getElementById('mobileMenuButton');
    if (menuButton) {
        menuButton.addEventListener('click', toggleMobileMenu);
    }
    
    // Close menu on escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeMobileMenu();
        }
    });
});
</script>
