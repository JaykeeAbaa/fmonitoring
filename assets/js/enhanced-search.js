/**
 * Enhanced Search with Autocomplete
 * 
 * Provides improved search experience with suggestions
 */

class EnhancedSearch {
    constructor(input, options = {}) {
        this.input = typeof input === 'string' ? document.querySelector(input) : input;
        this.options = {
            minLength: 2,
            debounce: 300,
            maxResults: 10,
            showOnFocus: true,
            ...options
        };
        
        if (!this.input) {
            console.error('Search input not found');
            return;
        }

        this.results = [];
        this.selectedIndex = -1;
        this.dropdown = null;
        this.debounceTimer = null;
        
        this.init();
    }

    init() {
        // Create dropdown container
        this.createDropdown();
        
        // Event listeners
        this.input.addEventListener('input', (e) => this.handleInput(e));
        this.input.addEventListener('focus', () => {
            if (this.options.showOnFocus && this.input.value.length >= this.options.minLength) {
                this.showDropdown();
            }
        });
        this.input.addEventListener('keydown', (e) => this.handleKeydown(e));
        this.input.addEventListener('blur', () => {
            // Delay to allow click on dropdown items
            setTimeout(() => this.hideDropdown(), 200);
        });

        // Load initial results if needed
        if (this.options.loadOnInit) {
            this.search(this.input.value);
        }
    }

    createDropdown() {
        this.dropdown = document.createElement('div');
        this.dropdown.className = 'absolute z-50 w-full mt-1 bg-white border border-zinc-200 rounded-lg shadow-lg max-h-60 overflow-y-auto hidden';
        this.dropdown.setAttribute('role', 'listbox');
        this.input.parentNode.style.position = 'relative';
        this.input.parentNode.appendChild(this.dropdown);
    }

    async handleInput(e) {
        const query = e.target.value.trim();
        
        if (query.length < this.options.minLength) {
            this.hideDropdown();
            return;
        }

        // Debounce search
        clearTimeout(this.debounceTimer);
        this.debounceTimer = setTimeout(() => {
            this.search(query);
        }, this.options.debounce);
    }

    async search(query) {
        if (this.options.onSearch) {
            try {
                loading.show('search', 'Searching...', { spinner: false });
                const results = await this.options.onSearch(query);
                this.displayResults(results);
                loading.hide('search');
            } catch (error) {
                console.error('Search error:', error);
                loading.hide('search');
                this.displayError('Search failed. Please try again.');
            }
        }
    }

    displayResults(results) {
        this.results = results.slice(0, this.options.maxResults);
        this.selectedIndex = -1;
        
        if (this.results.length === 0) {
            this.dropdown.innerHTML = `
                <div class="p-4 text-center text-sm text-zinc-500">
                    No results found
                </div>
            `;
            this.showDropdown();
            return;
        }

        const html = this.results.map((result, index) => {
            const item = this.options.formatResult ? 
                this.options.formatResult(result, index) : 
                this.defaultFormatResult(result, index);
            
            return `
                <div class="search-result-item px-4 py-2 cursor-pointer hover:bg-zinc-50 transition-colors ${index === 0 ? 'bg-zinc-50' : ''}" 
                     data-index="${index}"
                     role="option"
                     aria-selected="${index === 0}">
                    ${item}
                </div>
            `;
        }).join('');

        this.dropdown.innerHTML = html;
        this.showDropdown();

        // Add click handlers
        this.dropdown.querySelectorAll('.search-result-item').forEach((item, index) => {
            item.addEventListener('click', () => {
                this.selectResult(this.results[index]);
            });
        });
    }

    defaultFormatResult(result, index) {
        if (typeof result === 'string') {
            return `<div class="text-sm text-zinc-900">${this.highlightMatch(result, this.input.value)}</div>`;
        }
        
        if (result.title) {
            return `
                <div class="text-sm font-medium text-zinc-900">${this.highlightMatch(result.title, this.input.value)}</div>
                ${result.description ? `<div class="text-xs text-zinc-500 mt-1">${result.description}</div>` : ''}
            `;
        }
        
        return `<div class="text-sm text-zinc-900">${JSON.stringify(result)}</div>`;
    }

    highlightMatch(text, query) {
        if (!query) return this.escapeHtml(text);
        
        const regex = new RegExp(`(${this.escapeRegex(query)})`, 'gi');
        return this.escapeHtml(text).replace(regex, '<mark class="bg-amber-200">$1</mark>');
    }

    handleKeydown(e) {
        if (!this.dropdown.classList.contains('hidden')) {
            const items = this.dropdown.querySelectorAll('.search-result-item');
            
            switch (e.key) {
                case 'ArrowDown':
                    e.preventDefault();
                    this.selectedIndex = Math.min(this.selectedIndex + 1, items.length - 1);
                    this.updateSelection(items);
                    break;
                
                case 'ArrowUp':
                    e.preventDefault();
                    this.selectedIndex = Math.max(this.selectedIndex - 1, -1);
                    this.updateSelection(items);
                    break;
                
                case 'Enter':
                    e.preventDefault();
                    if (this.selectedIndex >= 0 && this.results[this.selectedIndex]) {
                        this.selectResult(this.results[this.selectedIndex]);
                    }
                    break;
                
                case 'Escape':
                    this.hideDropdown();
                    break;
            }
        }
    }

    updateSelection(items) {
        items.forEach((item, index) => {
            if (index === this.selectedIndex) {
                item.classList.add('bg-zinc-50');
                item.setAttribute('aria-selected', 'true');
                item.scrollIntoView({ block: 'nearest' });
            } else {
                item.classList.remove('bg-zinc-50');
                item.setAttribute('aria-selected', 'false');
            }
        });
    }

    selectResult(result) {
        if (this.options.onSelect) {
            this.options.onSelect(result);
        }
        this.hideDropdown();
    }

    displayError(message) {
        this.dropdown.innerHTML = `
            <div class="p-4 text-center text-sm text-rose-600">
                <i data-lucide="alert-circle" class="w-4 h-4 inline-block mr-2"></i>
                ${this.escapeHtml(message)}
            </div>
        `;
        this.showDropdown();
        
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    }

    showDropdown() {
        this.dropdown.classList.remove('hidden');
    }

    hideDropdown() {
        this.dropdown.classList.add('hidden');
    }

    escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    escapeRegex(text) {
        return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }
}

window.EnhancedSearch = EnhancedSearch;
