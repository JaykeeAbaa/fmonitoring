/**
 * Enhanced Modal System
 * 
 * Provides accessible, animated modals with better UX
 */

class EnhancedModal {
    constructor(options = {}) {
        this.options = {
            closeOnBackdrop: true,
            closeOnEscape: true,
            animate: true,
            focusTrap: true,
            ...options
        };
        this.modals = new Map();
        this.activeModal = null;
        this.focusableElements = 'button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])';
        
        this.init();
    }

    init() {
        // Handle escape key
        if (this.options.closeOnEscape) {
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.activeModal) {
                    this.close(this.activeModal);
                }
            });
        }
    }

    /**
     * Open a modal
     * @param {string|HTMLElement} content - Modal content or selector
     * @param {object} options - Modal options
     */
    open(content, options = {}) {
        const config = { ...this.options, ...options };
        const id = 'modal-' + Date.now() + '-' + Math.random().toString(36).substr(2, 9);
        
        // Close existing modal if any
        if (this.activeModal) {
            this.close(this.activeModal);
        }

        const modal = document.createElement('div');
        modal.id = id;
        modal.className = 'fixed inset-0 z-[9999] flex items-center justify-center p-4';
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', `modal-title-${id}`);

        // Backdrop
        const backdrop = document.createElement('div');
        backdrop.className = 'absolute inset-0 bg-black/60 backdrop-blur-sm transition-opacity';
        if (config.closeOnBackdrop) {
            backdrop.addEventListener('click', () => this.close(id));
        }
        modal.appendChild(backdrop);

        // Modal content
        const modalContent = document.createElement('div');
        modalContent.className = 'relative bg-white rounded-2xl shadow-2xl max-w-2xl w-full max-h-[90vh] overflow-hidden flex flex-col transform transition-all';
        
        if (config.animate) {
            modalContent.classList.add('scale-95', 'opacity-0');
        }

        // Get content
        let contentHtml = '';
        if (typeof content === 'string') {
            const element = document.querySelector(content);
            if (element) {
                contentHtml = element.innerHTML;
            } else {
                contentHtml = content;
            }
        } else if (content instanceof HTMLElement) {
            contentHtml = content.innerHTML;
        }

        modalContent.innerHTML = `
            <div class="flex items-center justify-between p-6 border-b border-zinc-200">
                <h2 id="modal-title-${id}" class="text-xl font-semibold text-zinc-900">${config.title || 'Modal'}</h2>
                <button onclick="enhancedModal.close('${id}')" class="p-2 hover:bg-zinc-100 rounded-lg transition-colors" aria-label="Close modal">
                    <i data-lucide="x" class="w-5 h-5 text-zinc-600"></i>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto p-6">
                ${contentHtml}
            </div>
            ${config.footer ? `
                <div class="p-6 border-t border-zinc-200 flex items-center justify-end gap-3">
                    ${config.footer}
                </div>
            ` : ''}
        `;

        modal.appendChild(modalContent);
        document.body.appendChild(modal);
        
        // Prevent body scroll
        document.body.style.overflow = 'hidden';

        // Animate in
        if (config.animate) {
            requestAnimationFrame(() => {
                modalContent.classList.remove('scale-95', 'opacity-0');
                modalContent.classList.add('scale-100', 'opacity-100');
            });
        }

        // Focus trap
        if (config.focusTrap) {
            this.trapFocus(modalContent);
        }

        // Focus first element
        const firstFocusable = modalContent.querySelector(this.focusableElements);
        if (firstFocusable) {
            firstFocusable.focus();
        }

        this.modals.set(id, modal);
        this.activeModal = id;

        // Initialize icons
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        return id;
    }

    /**
     * Close a modal
     * @param {string} id - Modal ID
     */
    close(id) {
        const modal = this.modals.get(id);
        if (!modal) return;

        const modalContent = modal.querySelector('.relative');
        
        if (this.options.animate) {
            modalContent.classList.add('scale-95', 'opacity-0');
            modalContent.classList.remove('scale-100', 'opacity-100');
            
            setTimeout(() => {
                if (modal.parentNode) {
                    modal.parentNode.removeChild(modal);
                }
                this.modals.delete(id);
                
                if (this.activeModal === id) {
                    this.activeModal = null;
                }
                
                // Restore body scroll
                if (this.modals.size === 0) {
                    document.body.style.overflow = '';
                }
            }, 200);
        } else {
            if (modal.parentNode) {
                modal.parentNode.removeChild(modal);
            }
            this.modals.delete(id);
            
            if (this.activeModal === id) {
                this.activeModal = null;
            }
            
            if (this.modals.size === 0) {
                document.body.style.overflow = '';
            }
        }
    }

    /**
     * Trap focus within modal
     */
    trapFocus(modalContent) {
        const focusableElements = modalContent.querySelectorAll(this.focusableElements);
        const firstElement = focusableElements[0];
        const lastElement = focusableElements[focusableElements.length - 1];

        modalContent.addEventListener('keydown', (e) => {
            if (e.key !== 'Tab') return;

            if (e.shiftKey) {
                if (document.activeElement === firstElement) {
                    e.preventDefault();
                    lastElement.focus();
                }
            } else {
                if (document.activeElement === lastElement) {
                    e.preventDefault();
                    firstElement.focus();
                }
            }
        });
    }

    /**
     * Confirm dialog
     * @param {string} message - Confirmation message
     * @param {object} options - Options
     */
    confirm(message, options = {}) {
        return new Promise((resolve) => {
            const id = this.open(`
                <p class="text-zinc-700">${this.escapeHtml(message)}</p>
            `, {
                title: options.title || 'Confirm',
                footer: `
                    <button onclick="enhancedModal.close('${id}'); window.__modalConfirmResult = false;" 
                            class="px-4 py-2 border border-zinc-300 rounded-lg text-zinc-700 hover:bg-zinc-50 transition">
                        ${options.cancelText || 'Cancel'}
                    </button>
                    <button onclick="enhancedModal.close('${id}'); window.__modalConfirmResult = true;" 
                            class="px-4 py-2 bg-black text-white rounded-lg hover:bg-zinc-800 transition">
                        ${options.confirmText || 'Confirm'}
                    </button>
                `,
                ...options
            });

            // Wait for result
            const checkResult = setInterval(() => {
                if (window.__modalConfirmResult !== undefined) {
                    clearInterval(checkResult);
                    const result = window.__modalConfirmResult;
                    delete window.__modalConfirmResult;
                    resolve(result);
                }
            }, 100);
        });
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Initialize enhanced modal
const enhancedModal = new EnhancedModal();
window.enhancedModal = enhancedModal;
