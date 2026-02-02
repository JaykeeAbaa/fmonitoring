/**
 * Loading States and Skeleton Loaders
 * 
 * Provides loading indicators and skeleton screens for better UX
 */

class LoadingManager {
    constructor() {
        this.loadingOverlays = new Map();
    }

    /**
     * Show loading overlay
     * @param {string} id - Unique ID for the loading overlay
     * @param {string} message - Loading message
     * @param {object} options - Options
     */
    show(id = 'default', message = 'Loading...', options = {}) {
        const existing = document.getElementById(`loading-${id}`);
        if (existing) {
            return;
        }

        const overlay = document.createElement('div');
        overlay.id = `loading-${id}`;
        overlay.className = 'fixed inset-0 bg-black/50 backdrop-blur-sm z-[9998] flex items-center justify-center';
        overlay.setAttribute('aria-live', 'polite');
        overlay.setAttribute('aria-busy', 'true');

        const spinner = options.spinner !== false ? `
            <div class="animate-spin rounded-full h-12 w-12 border-4 border-white border-t-transparent mb-4"></div>
        ` : '';

        overlay.innerHTML = `
            <div class="bg-white rounded-2xl p-8 shadow-2xl flex flex-col items-center max-w-sm mx-4">
                ${spinner}
                <p class="text-zinc-900 font-medium text-sm">${this.escapeHtml(message)}</p>
            </div>
        `;

        document.body.appendChild(overlay);
        this.loadingOverlays.set(id, overlay);

        // Animate in
        requestAnimationFrame(() => {
            overlay.style.opacity = '0';
            overlay.style.transition = 'opacity 0.2s ease-out';
            requestAnimationFrame(() => {
                overlay.style.opacity = '1';
            });
        });
    }

    /**
     * Hide loading overlay
     * @param {string} id - Loading overlay ID
     */
    hide(id = 'default') {
        const overlay = document.getElementById(`loading-${id}`);
        if (!overlay) return;

        overlay.style.opacity = '0';
        overlay.style.transition = 'opacity 0.2s ease-out';

        setTimeout(() => {
            if (overlay.parentNode) {
                overlay.parentNode.removeChild(overlay);
            }
            this.loadingOverlays.delete(id);
        }, 200);
    }

    /**
     * Show skeleton loader
     * @param {HTMLElement} container - Container element
     * @param {string} type - Skeleton type: 'table', 'card', 'list', 'text'
     */
    showSkeleton(container, type = 'card') {
        const skeleton = document.createElement('div');
        skeleton.className = 'skeleton-loader';
        skeleton.setAttribute('aria-hidden', 'true');

        const skeletons = {
            table: `
                <div class="space-y-3">
                    ${Array(5).fill(0).map(() => `
                        <div class="flex gap-4">
                            <div class="h-4 bg-zinc-200 rounded flex-1 animate-pulse"></div>
                            <div class="h-4 bg-zinc-200 rounded w-24 animate-pulse"></div>
                            <div class="h-4 bg-zinc-200 rounded w-32 animate-pulse"></div>
                        </div>
                    `).join('')}
                </div>
            `,
            card: `
                <div class="space-y-4">
                    <div class="h-6 bg-zinc-200 rounded w-3/4 animate-pulse"></div>
                    <div class="h-4 bg-zinc-200 rounded w-full animate-pulse"></div>
                    <div class="h-4 bg-zinc-200 rounded w-5/6 animate-pulse"></div>
                </div>
            `,
            list: `
                <div class="space-y-2">
                    ${Array(6).fill(0).map(() => `
                        <div class="h-4 bg-zinc-200 rounded animate-pulse"></div>
                    `).join('')}
                </div>
            `,
            text: `
                <div class="space-y-2">
                    <div class="h-4 bg-zinc-200 rounded w-full animate-pulse"></div>
                    <div class="h-4 bg-zinc-200 rounded w-full animate-pulse"></div>
                    <div class="h-4 bg-zinc-200 rounded w-3/4 animate-pulse"></div>
                </div>
            `
        };

        skeleton.innerHTML = skeletons[type] || skeletons.card;
        container.innerHTML = '';
        container.appendChild(skeleton);
    }

    /**
     * Show button loading state
     * @param {HTMLElement} button - Button element
     * @param {string} originalText - Original button text
     */
    showButtonLoading(button, originalText = null) {
        if (!button) return;

        button.dataset.originalText = originalText || button.textContent;
        button.disabled = true;
        button.classList.add('opacity-75', 'cursor-not-allowed');
        
        const spinner = document.createElement('span');
        spinner.className = 'inline-block animate-spin mr-2';
        spinner.innerHTML = '⟳';
        
        button.insertBefore(spinner, button.firstChild);
        button.textContent = 'Loading...';
    }

    /**
     * Hide button loading state
     * @param {HTMLElement} button - Button element
     */
    hideButtonLoading(button) {
        if (!button) return;

        button.disabled = false;
        button.classList.remove('opacity-75', 'cursor-not-allowed');
        
        const spinner = button.querySelector('.animate-spin');
        if (spinner) {
            spinner.remove();
        }

        if (button.dataset.originalText) {
            button.textContent = button.dataset.originalText;
            delete button.dataset.originalText;
        }
    }

    /**
     * Escape HTML
     */
    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize loading manager
const loading = new LoadingManager();
window.loading = loading;
