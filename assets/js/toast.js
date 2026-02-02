/**
 * Toast Notification System
 * 
 * Provides beautiful, accessible toast notifications for user feedback
 */

class Toast {
    constructor() {
        this.container = null;
        this.init();
    }

    init() {
        // Create toast container if it doesn't exist
        if (!document.getElementById('toast-container')) {
            this.container = document.createElement('div');
            this.container.id = 'toast-container';
            this.container.className = 'fixed top-4 right-4 z-[9999] flex flex-col gap-3 max-w-md w-full pointer-events-none';
            document.body.appendChild(this.container);
        } else {
            this.container = document.getElementById('toast-container');
        }
    }

    /**
     * Show a toast notification
     * @param {string} message - Toast message
     * @param {string} type - Type: 'success', 'error', 'warning', 'info'
     * @param {number} duration - Duration in milliseconds (default: 5000)
     * @param {object} options - Additional options
     */
    show(message, type = 'info', duration = 5000, options = {}) {
        const toast = document.createElement('div');
        const id = 'toast-' + Date.now() + '-' + Math.random().toString(36).substr(2, 9);
        
        const icons = {
            success: 'check-circle',
            error: 'alert-circle',
            warning: 'alert-triangle',
            info: 'info'
        };

        const colors = {
            success: {
                bg: 'bg-emerald-50',
                border: 'border-emerald-200',
                text: 'text-emerald-800',
                icon: 'text-emerald-600',
                button: 'text-emerald-600 hover:text-emerald-800'
            },
            error: {
                bg: 'bg-rose-50',
                border: 'border-rose-200',
                text: 'text-rose-800',
                icon: 'text-rose-600',
                button: 'text-rose-600 hover:text-rose-800'
            },
            warning: {
                bg: 'bg-amber-50',
                border: 'border-amber-200',
                text: 'text-amber-800',
                icon: 'text-amber-600',
                button: 'text-amber-600 hover:text-amber-800'
            },
            info: {
                bg: 'bg-blue-50',
                border: 'border-blue-200',
                text: 'text-blue-800',
                icon: 'text-blue-600',
                button: 'text-blue-600 hover:text-blue-800'
            }
        };

        const color = colors[type] || colors.info;
        const icon = icons[type] || icons.info;

        toast.id = id;
        toast.className = `${color.bg} ${color.border} border rounded-xl p-4 shadow-lg pointer-events-auto transform transition-all duration-300 ease-out translate-x-full opacity-0 flex items-start gap-3`;
        toast.setAttribute('role', 'alert');
        toast.setAttribute('aria-live', type === 'error' ? 'assertive' : 'polite');
        
        toast.innerHTML = `
            <div class="flex-shrink-0 ${color.icon}">
                <i data-lucide="${icon}" class="w-5 h-5"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium ${color.text}">${this.escapeHtml(message)}</p>
                ${options.action ? `
                    <button onclick="${options.action.callback}" class="mt-2 text-xs font-semibold ${color.button} underline">
                        ${options.action.label}
                    </button>
                ` : ''}
            </div>
            <button onclick="toast.close('${id}')" class="flex-shrink-0 ${color.button} ml-2" aria-label="Close">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        `;

        this.container.appendChild(toast);

        // Animate in
        requestAnimationFrame(() => {
            toast.classList.remove('translate-x-full', 'opacity-0');
            toast.classList.add('translate-x-0', 'opacity-100');
        });

        // Initialize icons
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        // Auto dismiss
        if (duration > 0) {
            const timeout = setTimeout(() => {
                this.close(id);
            }, duration);

            // Pause on hover
            toast.addEventListener('mouseenter', () => {
                clearTimeout(timeout);
            });

            toast.addEventListener('mouseleave', () => {
                setTimeout(() => {
                    this.close(id);
                }, 1000);
            });
        }

        return id;
    }

    /**
     * Close a toast
     * @param {string} id - Toast ID
     */
    close(id) {
        const toast = document.getElementById(id);
        if (!toast) return;

        toast.classList.add('translate-x-full', 'opacity-0');
        
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 300);
    }

    /**
     * Close all toasts
     */
    closeAll() {
        const toasts = this.container.querySelectorAll('[id^="toast-"]');
        toasts.forEach(toast => {
            this.close(toast.id);
        });
    }

    /**
     * Escape HTML to prevent XSS
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Convenience methods
    success(message, duration, options) {
        return this.show(message, 'success', duration, options);
    }

    error(message, duration, options) {
        return this.show(message, 'error', duration, options);
    }

    warning(message, duration, options) {
        return this.show(message, 'warning', duration, options);
    }

    info(message, duration, options) {
        return this.show(message, 'info', duration, options);
    }
}

// Initialize toast system
const toast = new Toast();

// Make it globally available
window.toast = toast;
