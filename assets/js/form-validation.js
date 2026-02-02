/**
 * Enhanced Form Validation with Real-time Feedback
 * 
 * Provides client-side validation with beautiful UI feedback
 */

class FormValidator {
    constructor(form, options = {}) {
        this.form = typeof form === 'string' ? document.querySelector(form) : form;
        this.options = {
            validateOnBlur: true,
            validateOnInput: false,
            showErrorsInline: true,
            errorClass: 'border-rose-500 focus:border-rose-500 focus:ring-rose-500',
            successClass: 'border-emerald-500 focus:border-emerald-500 focus:ring-emerald-500',
            ...options
        };
        
        if (!this.form) {
            console.error('Form not found');
            return;
        }

        this.init();
    }

    init() {
        // Add validation rules as data attributes
        const inputs = this.form.querySelectorAll('input, textarea, select');
        
        inputs.forEach(input => {
            // Add validation event listeners
            if (this.options.validateOnBlur) {
                input.addEventListener('blur', () => this.validateField(input));
            }
            
            if (this.options.validateOnInput) {
                input.addEventListener('input', () => {
                    if (input.classList.contains('error')) {
                        this.validateField(input);
                    }
                });
            }

            // Clear error on input
            input.addEventListener('input', () => {
                if (input.classList.contains('error')) {
                    this.clearError(input);
                }
            });
        });

        // Validate on submit
        this.form.addEventListener('submit', (e) => {
            if (!this.validate()) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    }

    /**
     * Validate entire form
     */
    validate() {
        const inputs = this.form.querySelectorAll('input[required], textarea[required], select[required]');
        let isValid = true;

        inputs.forEach(input => {
            if (!this.validateField(input)) {
                isValid = false;
            }
        });

        return isValid;
    }

    /**
     * Validate a single field
     */
    validateField(field) {
        const value = field.value.trim();
        const rules = this.getRules(field);
        let isValid = true;
        let errorMessage = '';

        // Required validation
        if (field.hasAttribute('required') && !value) {
            isValid = false;
            errorMessage = field.dataset.requiredMessage || `${this.getFieldLabel(field)} is required`;
        }

        // Type validation
        if (isValid && value) {
            const type = field.type || field.tagName.toLowerCase();
            
            switch (type) {
                case 'email':
                    if (!this.isValidEmail(value)) {
                        isValid = false;
                        errorMessage = field.dataset.emailMessage || 'Please enter a valid email address';
                    }
                    break;
                
                case 'tel':
                case 'phone':
                    if (rules.phone && !this.isValidPhone(value)) {
                        isValid = false;
                        errorMessage = field.dataset.phoneMessage || 'Please enter a valid phone number';
                    }
                    break;
                
                case 'url':
                    if (!this.isValidUrl(value)) {
                        isValid = false;
                        errorMessage = field.dataset.urlMessage || 'Please enter a valid URL';
                    }
                    break;
            }

            // Pattern validation
            if (isValid && field.pattern) {
                const regex = new RegExp(field.pattern);
                if (!regex.test(value)) {
                    isValid = false;
                    errorMessage = field.dataset.patternMessage || field.title || 'Invalid format';
                }
            }

            // Min/Max length
            if (isValid && field.minLength && value.length < field.minLength) {
                isValid = false;
                errorMessage = field.dataset.minLengthMessage || `Minimum length is ${field.minLength} characters`;
            }

            if (isValid && field.maxLength && value.length > field.maxLength) {
                isValid = false;
                errorMessage = field.dataset.maxLengthMessage || `Maximum length is ${field.maxLength} characters`;
            }

            // Min/Max values
            if (isValid && field.min && parseFloat(value) < parseFloat(field.min)) {
                isValid = false;
                errorMessage = field.dataset.minMessage || `Minimum value is ${field.min}`;
            }

            if (isValid && field.max && parseFloat(value) > parseFloat(field.max)) {
                isValid = false;
                errorMessage = field.dataset.maxMessage || `Maximum value is ${field.max}`;
            }

            // Custom validation
            if (isValid && rules.custom) {
                const customResult = rules.custom(value, field);
                if (customResult !== true) {
                    isValid = false;
                    errorMessage = typeof customResult === 'string' ? customResult : 'Invalid value';
                }
            }
        }

        // Show/hide error
        if (isValid) {
            this.showSuccess(field);
        } else {
            this.showError(field, errorMessage);
        }

        return isValid;
    }

    /**
     * Show error state
     */
    showError(field, message) {
        field.classList.add('error');
        field.classList.remove('success');
        
        // Add error styling
        const errorClasses = this.options.errorClass.split(' ');
        field.classList.add(...errorClasses);

        // Remove success classes
        const successClasses = this.options.successClass.split(' ');
        field.classList.remove(...successClasses);

        // Show error message
        if (this.options.showErrorsInline) {
            this.showErrorMessage(field, message);
        }
    }

    /**
     * Show success state
     */
    showSuccess(field) {
        field.classList.remove('error');
        field.classList.add('success');
        
        // Add success styling
        const successClasses = this.options.successClass.split(' ');
        field.classList.add(...successClasses);

        // Remove error classes
        const errorClasses = this.options.errorClass.split(' ');
        field.classList.remove(...errorClasses);

        // Remove error message
        this.removeErrorMessage(field);
    }

    /**
     * Clear error state
     */
    clearError(field) {
        field.classList.remove('error');
        const errorClasses = this.options.errorClass.split(' ');
        field.classList.remove(...errorClasses);
        this.removeErrorMessage(field);
    }

    /**
     * Show error message
     */
    showErrorMessage(field, message) {
        this.removeErrorMessage(field);

        const errorDiv = document.createElement('div');
        errorDiv.className = 'error-message text-rose-600 text-xs mt-1 flex items-center gap-1';
        errorDiv.innerHTML = `
            <i data-lucide="alert-circle" class="w-3 h-3"></i>
            <span>${this.escapeHtml(message)}</span>
        `;

        field.parentNode.appendChild(errorDiv);
        
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    }

    /**
     * Remove error message
     */
    removeErrorMessage(field) {
        const errorMsg = field.parentNode.querySelector('.error-message');
        if (errorMsg) {
            errorMsg.remove();
        }
    }

    /**
     * Get validation rules from field
     */
    getRules(field) {
        const rules = {};
        
        if (field.dataset.validate) {
            try {
                Object.assign(rules, JSON.parse(field.dataset.validate));
            } catch (e) {
                console.error('Invalid validation rules', e);
            }
        }

        return rules;
    }

    /**
     * Get field label
     */
    getFieldLabel(field) {
        const label = field.closest('.space-y-2, .form-group')?.querySelector('label');
        if (label) {
            return label.textContent.trim().replace('*', '');
        }
        return field.name || field.id || 'This field';
    }

    // Validation helpers
    isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }

    isValidPhone(phone) {
        return /^(\+?63|0)?[0-9]{10}$/.test(phone.replace(/[\s\-\(\)]/g, ''));
    }

    isValidUrl(url) {
        try {
            new URL(url);
            return true;
        } catch {
            return false;
        }
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
}

// Auto-initialize forms with data-validate attribute
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('form[data-validate]').forEach(form => {
        new FormValidator(form);
    });
});

window.FormValidator = FormValidator;
