# UI/UX Enhancements Guide

This guide explains how to use the new UI/UX enhancements implemented in the system.

## Features Implemented

1. **Toast Notification System** - Beautiful, accessible toast notifications
2. **Loading States** - Loading overlays and skeleton loaders
3. **Form Validation** - Real-time form validation with visual feedback
4. **Enhanced Modals** - Accessible, animated modals
5. **Enhanced Search** - Search with autocomplete and suggestions
6. **UI Components** - Reusable UI components and helpers
7. **CSS Enhancements** - Additional styles for better UX

## Quick Start

### 1. Include the Enhancement Files

Add to your page's `<head>` section:

```php
<?php require_once __DIR__ . '/includes/ui-components.php'; ?>
<?php echo includeUIEnhancements(); ?>
```

Or manually include:

```html
<!-- Styles -->
<link rel="stylesheet" href="assets/css/ui-enhancements.css">

<!-- Scripts -->
<script src="assets/js/toast.js"></script>
<script src="assets/js/loading.js"></script>
<script src="assets/js/form-validation.js"></script>
<script src="assets/js/enhanced-modal.js"></script>
<script src="assets/js/enhanced-search.js"></script>
```

## Usage Examples

### Toast Notifications

Show success, error, warning, or info messages:

```javascript
// Success message
toast.success('Participant added successfully!');

// Error message
toast.error('Failed to save data. Please try again.');

// Warning message
toast.warning('Your session will expire soon.');

// Info message
toast.info('New updates available.');

// Custom duration
toast.success('Saved!', 3000); // 3 seconds

// With action button
toast.success('File uploaded!', 5000, {
    action: {
        label: 'View',
        callback: 'window.location.href="/files"'
    }
});
```

**PHP Usage:**

```php
<?php
if ($success) {
    echo showToast('Data saved successfully!', 'success');
}
if ($error) {
    echo showToast($error, 'error');
}
?>
```

### Loading States

Show loading overlays:

```javascript
// Show loading
loading.show('save', 'Saving data...');

// Hide loading
loading.hide('save');

// Show button loading state
const button = document.querySelector('#save-btn');
loading.showButtonLoading(button, 'Save');
// ... after operation
loading.hideButtonLoading(button);

// Show skeleton loader
const container = document.querySelector('#data-container');
loading.showSkeleton(container, 'table'); // or 'card', 'list', 'text'
```

**PHP Usage:**

```php
<?php
echo showLoading('save', 'Saving participant...');
// ... do operation
echo hideLoading('save');
?>
```

### Form Validation

Enable real-time form validation:

```html
<form data-validate>
    <div class="space-y-2">
        <label>Email</label>
        <input type="email" 
               name="email" 
               required 
               data-email-message="Please enter a valid email"
               class="input-enhanced">
    </div>
    
    <div class="space-y-2">
        <label>Phone</label>
        <input type="tel" 
               name="phone" 
               data-validate='{"phone": true}'
               data-phone-message="Please enter a valid phone number"
               class="input-enhanced">
    </div>
    
    <button type="submit" class="btn-primary">Submit</button>
</form>
```

Or initialize manually:

```javascript
const validator = new FormValidator('#my-form', {
    validateOnBlur: true,
    validateOnInput: false,
    showErrorsInline: true
});
```

### Enhanced Modals

Create beautiful, accessible modals:

```javascript
// Simple modal
const modalId = enhancedModal.open(`
    <p>This is modal content</p>
`, {
    title: 'My Modal',
    footer: `
        <button onclick="enhancedModal.close('${modalId}')" class="btn-secondary">Cancel</button>
        <button onclick="saveData()" class="btn-primary">Save</button>
    `
});

// Confirm dialog
enhancedModal.confirm('Are you sure you want to delete this?', {
    title: 'Confirm Delete',
    confirmText: 'Delete',
    cancelText: 'Cancel'
}).then(result => {
    if (result) {
        // User confirmed
        deleteItem();
    }
});

// Close modal
enhancedModal.close(modalId);
```

### Enhanced Search

Add autocomplete search:

```javascript
const search = new EnhancedSearch('#search-input', {
    minLength: 2,
    debounce: 300,
    maxResults: 10,
    onSearch: async (query) => {
        // Perform search
        const response = await fetch(`/api/search?q=${query}`);
        const data = await response.json();
        return data.results;
    },
    formatResult: (result, index) => {
        return `
            <div class="text-sm font-medium">${result.name}</div>
            <div class="text-xs text-zinc-500">${result.description}</div>
        `;
    },
    onSelect: (result) => {
        // Handle selection
        console.log('Selected:', result);
    }
});
```

### UI Components (PHP)

Use PHP helper functions:

```php
<?php
// Badge
echo badge('Active', 'success');
echo badge('Pending', 'warning');
echo badge('Error', 'error');

// Empty state
echo emptyState('No participants found', 'Try adjusting your search filters', 'users');

// Pagination
echo pagination($currentPage, $totalPages, 'participants.php');

// Toast (server-side)
if ($success) {
    echo showToast('Success!', 'success');
}
?>
```

## CSS Classes

### Buttons

```html
<button class="btn-primary">Primary Button</button>
<button class="btn-secondary">Secondary Button</button>
<button class="btn-danger">Danger Button</button>
```

### Cards

```html
<div class="card">Basic Card</div>
<div class="card-hover">Hoverable Card</div>
```

### Inputs

```html
<input type="text" class="input-enhanced" placeholder="Enter text">
```

### Badges

```html
<span class="badge badge-success">Success</span>
<span class="badge badge-error">Error</span>
<span class="badge badge-warning">Warning</span>
<span class="badge badge-info">Info</span>
```

### Animations

```html
<div class="animate-slide-in-up">Slides in from bottom</div>
<div class="animate-fade-in">Fades in</div>
<div class="hover-lift">Lifts on hover</div>
<div class="hover-scale">Scales on hover</div>
```

## Integration Examples

### Example 1: Form Submission with Loading and Toast

```javascript
document.querySelector('#participant-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    
    const formData = new FormData(e.target);
    const button = e.target.querySelector('button[type="submit"]');
    
    // Show loading
    loading.showButtonLoading(button, 'Save');
    
    try {
        const response = await fetch('actions/add_participant.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            toast.success('Participant added successfully!');
            e.target.reset();
        } else {
            toast.error(result.message || 'Failed to add participant');
        }
    } catch (error) {
        toast.error('An error occurred. Please try again.');
    } finally {
        loading.hideButtonLoading(button);
    }
});
```

### Example 2: Delete with Confirmation

```javascript
function deleteParticipant(id) {
    enhancedModal.confirm('Are you sure you want to delete this participant?', {
        title: 'Confirm Delete',
        confirmText: 'Delete',
        cancelText: 'Cancel'
    }).then(confirmed => {
        if (confirmed) {
            loading.show('delete', 'Deleting...');
            
            fetch(`actions/delete_participant.php?id=${id}`, {
                method: 'POST'
            })
            .then(response => response.json())
            .then(result => {
                loading.hide('delete');
                if (result.success) {
                    toast.success('Participant deleted successfully');
                    // Reload or remove from DOM
                    location.reload();
                } else {
                    toast.error(result.message || 'Failed to delete');
                }
            });
        }
    });
}
```

### Example 3: Search with Autocomplete

```html
<div class="relative">
    <input type="text" 
           id="participant-search" 
           placeholder="Search participants..."
           class="input-enhanced">
</div>

<script>
new EnhancedSearch('#participant-search', {
    onSearch: async (query) => {
        const response = await fetch(`api/search_participants.php?q=${encodeURIComponent(query)}`);
        const data = await response.json();
        return data.results;
    },
    formatResult: (result) => {
        return `
            <div class="font-medium">${result.name}</div>
            <div class="text-xs text-zinc-500">${result.email}</div>
        `;
    },
    onSelect: (result) => {
        window.location.href = `participants.php?id=${result.id}`;
    }
});
</script>
```

## Best Practices

1. **Always show feedback**: Use toasts for user actions
2. **Show loading states**: Use loading indicators for async operations
3. **Validate forms**: Enable real-time validation for better UX
4. **Use confirmations**: Use modals for destructive actions
5. **Provide empty states**: Show helpful messages when no data
6. **Make it accessible**: Use proper ARIA labels and keyboard navigation
7. **Mobile first**: Ensure components work on mobile devices

## Accessibility

All components include:
- ARIA labels and roles
- Keyboard navigation support
- Focus management
- Screen reader support
- High contrast support

## Browser Support

- Chrome/Edge (latest)
- Firefox (latest)
- Safari (latest)
- Mobile browsers (iOS Safari, Chrome Mobile)

## Troubleshooting

### Icons not showing
Make sure Lucide icons are loaded:
```html
<script src="https://unpkg.com/lucide@latest"></script>
<script>lucide.createIcons();</script>
```

### Styles not applying
Check that `ui-enhancements.css` is loaded and Tailwind CSS is available.

### JavaScript errors
Ensure all script files are loaded in the correct order and check browser console for errors.

## Next Steps

1. Integrate toast notifications in your forms
2. Add loading states to async operations
3. Enable form validation on existing forms
4. Replace existing modals with enhanced modals
5. Add search autocomplete where appropriate
6. Use UI components for consistency
