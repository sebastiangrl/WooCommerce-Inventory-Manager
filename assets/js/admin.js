/**
 * WooCommerce Inventory Manager - Admin JavaScript
 */

(function($) {
    'use strict';

    class WIMInventoryManager {
        constructor() {
            this.currentPage = 1;
            this.perPage = 50;
            this.expandedRows = new Set();
            this.init();
        }

        init() {
            this.bindEvents();
            this.loadProducts();
        }

        bindEvents() {
            // Filter events
            $('#wim-apply-filters').on('click', () => this.applyFilters());
            
            // Enter key on filter inputs
            $('.wim-filters input').on('keypress', (e) => {
                if (e.which === 13) {
                    this.applyFilters();
                }
            });

            // Real-time search (debounced)
            let searchTimeout;
            $('#wim-search-filter').on('input', () => {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => this.applyFilters(), 500);
            });

            // Expandable rows
            $(document).on('click', '.wim-expandable-row', (e) => {
                if ($(e.target).is('input, select, button')) return;
                this.toggleVariations(e.currentTarget);
            });

            // Stock updates
            $(document).on('change', '.wim-stock-input', (e) => {
                this.updateStock(e.target);
            });

            $(document).on('change', '.wim-manage-stock-checkbox', (e) => {
                this.toggleManageStock(e.target);
            });

            $(document).on('change', '.wim-stock-status-select', (e) => {
                this.updateStockStatus(e.target);
            });

            // Pagination
            $(document).on('click', '.wim-page-btn:not([disabled])', (e) => {
                e.preventDefault();
                const page = $(e.target).data('page');
                if (page) {
                    this.currentPage = page;
                    this.loadProducts();
                }
            });
        }

        applyFilters() {
            this.currentPage = 1;
            this.loadProducts();
        }

        loadProducts() {
            const $loading = $('#wim-loading');
            const $table = $('#wim-products-table');
            
            $loading.show();
            $table.hide();

            const filters = this.getFilters();

            $.post(wimAjax.ajaxurl, {
                action: 'wim_get_products',
                nonce: wimAjax.nonce,
                page: this.currentPage,
                per_page: this.perPage,
                ...filters
            })
            .done((response) => {
                if (response.success) {
                    this.renderProducts(response.data.products);
                    this.updateStats(response.data.stats);
                    this.renderPagination(response.data.pagination);
                    
                    $loading.hide();
                    $table.show();
                } else {
                    this.showNotification('Error loading products', 'error');
                }
            })
            .fail(() => {
                this.showNotification('Failed to load products', 'error');
                $loading.hide();
            });
        }

        getFilters() {
            return {
                search: $('#wim-search-filter').val() || '',
                sku: $('#wim-sku-filter').val() || '',
                category: $('#wim-category-filter').val() || '',
                type: $('#wim-type-filter').val() || '',
                stock_status: $('#wim-stock-filter').val() || ''
            };
        }

        renderProducts(products) {
            const $tbody = $('#wim-products-tbody');
            $tbody.empty();

            if (!products || products.length === 0) {
                $tbody.html('<tr><td colspan="11" style="text-align: center; padding: 40px;">No products found</td></tr>');
                return;
            }

            products.forEach(product => {
                $tbody.append(this.createProductRow(product));
                
                if (product.variations && product.variations.length > 0) {
                    product.variations.forEach(variation => {
                        const $variationRow = this.createVariationRow(variation, product.id);
                        $variationRow.hide();
                        $tbody.append($variationRow);
                    });
                }
            });
        }

        createProductRow(product) {
            const isVariable = product.type === 'variable';
            const hasVariations = product.variations && product.variations.length > 0;
            
            const row = document.createElement('tr');
            row.className = isVariable && hasVariations ? 'wim-expandable-row' : '';
            row.setAttribute('data-product-id', product.id);
            
            row.innerHTML = `
                <td>
                    ${product.image_url ? 
                        `<img src="${this.escapeHtml(product.image_url)}" alt="${this.escapeHtml(product.name)}" class="wim-product-image">` : 
                        '<div class="wim-product-image" style="background:#f3f4f6;display:flex;align-items:center;justify-content:center;font-size:20px;">📦</div>'
                    }
                </td>
                <td>
                    <a href="/wp-admin/post.php?post=${product.id}&action=edit" target="_blank" class="wim-product-link">
                        #${product.id}
                    </a>
                </td>
                <td>
                    ${isVariable && hasVariations ? 
                        '<span class="wim-expand-icon">▶</span>' : ''
                    }
                    <span class="wim-product-type wim-type-${product.type}">
                        ${product.type}${hasVariations ? ` (${product.variations.length})` : ''}
                    </span>
                </td>
                <td>
                    <input type="text" value="${this.escapeHtml(product.sku || '')}" 
                           class="wim-input wim-sku-input" 
                           data-product-id="${product.id}" 
                           placeholder="No SKU">
                </td>
                <td>
                    <strong>${this.escapeHtml(product.name)}</strong>
                </td>
                <td>
                    <div class="wim-price">
                        ${this.formatPrice(product.price)}
                    </div>
                    ${product.regular_price && product.price !== product.regular_price ? 
                        `<div class="wim-regular-price">${this.formatPrice(product.regular_price)}</div>` : ''
                    }
                </td>
                <td>
                    ${product.sale_price ? 
                        `<div class="wim-sale-price">${this.formatPrice(product.sale_price)}</div>` : 
                        '<span class="wim-text-muted">—</span>'
                    }
                </td>
                <td>
                    ${!isVariable ? `
                        <input type="checkbox" 
                               class="wim-checkbox wim-manage-stock-checkbox" 
                               data-product-id="${product.id}"
                               ${product.manage_stock ? 'checked' : ''}>
                    ` : '<span class="wim-text-muted">Variable</span>'}
                </td>
                <td>
                    ${!isVariable ? `
                        <select class="wim-select wim-stock-status-select" 
                                data-product-id="${product.id}">
                            <option value="instock" ${product.stock_status === 'instock' ? 'selected' : ''}>In Stock</option>
                            <option value="outofstock" ${product.stock_status === 'outofstock' ? 'selected' : ''}>Out of Stock</option>
                            <option value="onbackorder" ${product.stock_status === 'onbackorder' ? 'selected' : ''}>On Backorder</option>
                        </select>
                    ` : `
                        <span class="wim-stock-status wim-status-${product.stock_status}">
                            ${this.getStatusLabel(product.stock_status)}
                        </span>
                    `}
                </td>
                <td>
                    ${!isVariable && product.manage_stock ? `
                        <input type="number" 
                               value="${product.stock_quantity || 0}" 
                               class="wim-input wim-stock-input" 
                               data-product-id="${product.id}" 
                               min="0" step="1">
                    ` : '<span class="wim-text-muted">—</span>'}
                </td>
                <td>
                    <button class="wim-btn wim-btn-sm wim-btn-primary" 
                            onclick="window.open('/wp-admin/post.php?post=${product.id}&action=edit', '_blank')">
                        Edit
                    </button>
                </td>
            `;

            return $(row);
        }

        createVariationRow(variation, parentId) {
            const attributes = Object.entries(variation.attributes || {})
                .map(([key, value]) => {
                    const cleanKey = key.replace('attribute_pa_', '').replace('attribute_', '');
                    const capitalizedKey = this.capitalizeWords(cleanKey);
                    const capitalizedValue = this.capitalizeWords(value);
                    return `${capitalizedKey}: ${capitalizedValue}`;
                })
                .join(', ');

            const row = document.createElement('tr');
            row.className = 'wim-variation-row';
            row.setAttribute('data-variation-id', variation.id);
            row.setAttribute('data-parent-id', parentId);
            row.style.display = 'none';

            row.innerHTML = `
                <td>
                    ${variation.image_url ? 
                        `<img src="${this.escapeHtml(variation.image_url)}" alt="Variation" class="wim-product-image">` : 
                        '<div class="wim-product-image" style="background:#f3f4f6;display:flex;align-items:center;justify-content:center;font-size:16px;">🔄</div>'
                    }
                </td>
                <td>
                    <a href="/wp-admin/post.php?post=${variation.id}&action=edit" target="_blank" class="wim-product-link">
                        #${variation.id}
                    </a>
                </td>
                <td>
                    <span class="wim-product-type wim-type-variation">
                        Variation
                    </span>
                </td>
                <td>
                    <input type="text" value="${this.escapeHtml(variation.sku || '')}" 
                           class="wim-input wim-sku-input" 
                           data-product-id="${variation.id}" 
                           placeholder="No SKU">
                </td>
                <td>
                    <div style="font-size: 0.9rem; color: var(--wim-text-muted);">
                        ${this.escapeHtml(attributes)}
                    </div>
                </td>
                <td>
                    <div class="wim-price">
                        ${this.formatPrice(variation.price)}
                    </div>
                    ${variation.regular_price && variation.price !== variation.regular_price ? 
                        `<div class="wim-regular-price">${this.formatPrice(variation.regular_price)}</div>` : ''
                    }
                </td>
                <td>
                    ${variation.sale_price ? 
                        `<div class="wim-sale-price">${this.formatPrice(variation.sale_price)}</div>` : 
                        '<span class="wim-text-muted">—</span>'
                    }
                </td>
                <td>
                    <input type="checkbox" 
                           class="wim-checkbox wim-manage-stock-checkbox" 
                           data-product-id="${variation.id}"
                           ${variation.manage_stock ? 'checked' : ''}>
                </td>
                <td>
                    <select class="wim-select wim-stock-status-select" 
                            data-product-id="${variation.id}">
                        <option value="instock" ${variation.stock_status === 'instock' ? 'selected' : ''}>In Stock</option>
                        <option value="outofstock" ${variation.stock_status === 'outofstock' ? 'selected' : ''}>Out of Stock</option>
                        <option value="onbackorder" ${variation.stock_status === 'onbackorder' ? 'selected' : ''}>On Backorder</option>
                    </select>
                </td>
                <td>
                    ${variation.manage_stock ? `
                        <input type="number" 
                               value="${variation.stock_quantity || 0}" 
                               class="wim-input wim-stock-input" 
                               data-product-id="${variation.id}" 
                               min="0" step="1">
                    ` : '<span class="wim-text-muted">—</span>'}
                </td>
                <td>
                    <button class="wim-btn wim-btn-sm wim-btn-primary" 
                            onclick="window.open('/wp-admin/post.php?post=${variation.id}&action=edit', '_blank')">
                        Edit
                    </button>
                </td>
            `;

            return $(row);
        }

        toggleVariations(row) {
            const $row = $(row);
            const productId = $row.data('product-id');
            const $icon = $row.find('.wim-expand-icon');
            const $variations = $(`tr[data-parent-id="${productId}"]`);

            if (this.expandedRows.has(productId)) {
                // Collapse
                $variations.hide();
                $icon.removeClass('expanded');
                this.expandedRows.delete(productId);
            } else {
                // Expand
                $variations.show();
                $icon.addClass('expanded');
                this.expandedRows.add(productId);
            }
        }

        updateStock(input) {
            const $input = $(input);
            const productId = $input.data('product-id');
            const stockQuantity = parseInt($input.val()) || 0;

            // Store original value
            if (!$input.data('original-value')) {
                $input.data('original-value', $input.val());
            }

            // Show loading state
            $input.prop('disabled', true).css('opacity', '0.6');

            $.post(wimAjax.ajaxurl, {
                action: 'wim_update_stock',
                nonce: wimAjax.nonce,
                product_id: productId,
                stock_quantity: stockQuantity,
                manage_stock: true,
                stock_status: stockQuantity > 0 ? 'instock' : 'outofstock'
            })
            .done((response) => {
                if (response.success) {
                    this.showNotification('Stock updated successfully', 'success');
                    // Update stock status select if quantity changed to 0 or from 0
                    const $statusSelect = $(`select[data-product-id="${productId}"]`);
                    if (stockQuantity === 0) {
                        $statusSelect.val('outofstock');
                    } else if ($statusSelect.val() === 'outofstock') {
                        $statusSelect.val('instock');
                    }
                    $input.data('original-value', stockQuantity);
                } else {
                    this.showNotification('Failed to update stock', 'error');
                    $input.val($input.data('original-value') || 0);
                }
            })
            .fail(() => {
                this.showNotification('Error updating stock', 'error');
                $input.val($input.data('original-value') || 0);
            })
            .always(() => {
                $input.prop('disabled', false).css('opacity', '1');
            });
        }

        toggleManageStock(checkbox) {
            const $checkbox = $(checkbox);
            const productId = $checkbox.data('product-id');
            const manageStock = $checkbox.is(':checked');
            const $quantityInput = $(`input.wim-stock-input[data-product-id="${productId}"]`);
            const $row = $checkbox.closest('tr');

            if (manageStock) {
                // Enable stock management - show quantity input
                if ($quantityInput.length === 0) {
                    const $quantityCell = $row.find('td').eq(9);
                    $quantityCell.html(`
                        <input type="number" 
                               value="0" 
                               class="wim-input wim-stock-input" 
                               data-product-id="${productId}" 
                               min="0" step="1">
                    `);
                }
            } else {
                // Disable stock management - hide quantity input
                const $quantityCell = $row.find('td').eq(9);
                $quantityCell.html('<span class="wim-text-muted">—</span>');
            }

            // Update via AJAX
            $.post(wimAjax.ajaxurl, {
                action: 'wim_update_stock',
                nonce: wimAjax.nonce,
                product_id: productId,
                manage_stock: manageStock,
                stock_quantity: manageStock ? 0 : null,
                stock_status: 'instock'
            })
            .done((response) => {
                if (response.success) {
                    this.showNotification('Stock management updated', 'success');
                } else {
                    this.showNotification('Failed to update stock management', 'error');
                    $checkbox.prop('checked', !manageStock);
                }
            })
            .fail(() => {
                this.showNotification('Error updating stock management', 'error');
                $checkbox.prop('checked', !manageStock);
            });
        }

        updateStockStatus(select) {
            const $select = $(select);
            const productId = $select.data('product-id');
            const stockStatus = $select.val();

            $.post(wimAjax.ajaxurl, {
                action: 'wim_update_stock',
                nonce: wimAjax.nonce,
                product_id: productId,
                stock_status: stockStatus,
                manage_stock: false
            })
            .done((response) => {
                if (response.success) {
                    this.showNotification('Stock status updated', 'success');
                } else {
                    this.showNotification('Failed to update stock status', 'error');
                }
            })
            .fail(() => {
                this.showNotification('Error updating stock status', 'error');
            });
        }

        updateStats(stats) {
            $('#wim-total-products').text((stats.total || 0).toLocaleString());
            $('#wim-in-stock').text((stats.in_stock || 0).toLocaleString());
            $('#wim-out-stock').text((stats.out_of_stock || 0).toLocaleString());
            $('#wim-low-stock').text((stats.low_stock || 0).toLocaleString());
        }

        renderPagination(pagination) {
            const $container = $('#wim-pagination');
            
            if (!pagination || pagination.total_pages <= 1) {
                $container.hide();
                return;
            }

            $container.show();

            const start = ((pagination.current_page - 1) * pagination.per_page) + 1;
            const end = Math.min(pagination.current_page * pagination.per_page, pagination.total);

            let html = `
                <div class="wim-pagination-info">
                    Showing ${start.toLocaleString()} to ${end.toLocaleString()} of ${pagination.total.toLocaleString()} products
                </div>
                <div class="wim-pagination-controls">
            `;

            // Previous button
            html += `
                <button class="wim-page-btn" data-page="${pagination.current_page - 1}" 
                        ${pagination.current_page <= 1 ? 'disabled' : ''}>
                    ‹ Previous
                </button>
            `;

            // Page numbers
            const startPage = Math.max(1, pagination.current_page - 2);
            const endPage = Math.min(pagination.total_pages, pagination.current_page + 2);

            if (startPage > 1) {
                html += `<button class="wim-page-btn" data-page="1">1</button>`;
                if (startPage > 2) {
                    html += `<span class="wim-pagination-ellipsis">...</span>`;
                }
            }

            for (let i = startPage; i <= endPage; i++) {
                html += `
                    <button class="wim-page-btn ${i === pagination.current_page ? 'current' : ''}" 
                            data-page="${i}">
                        ${i}
                    </button>
                `;
            }

            if (endPage < pagination.total_pages) {
                if (endPage < pagination.total_pages - 1) {
                    html += `<span class="wim-pagination-ellipsis">...</span>`;
                }
                html += `<button class="wim-page-btn" data-page="${pagination.total_pages}">${pagination.total_pages}</button>`;
            }

            // Next button
            html += `
                <button class="wim-page-btn" data-page="${pagination.current_page + 1}" 
                        ${pagination.current_page >= pagination.total_pages ? 'disabled' : ''}>
                    Next ›
                </button>
            `;

            html += '</div>';

            $container.html(html);
        }

        showNotification(message, type = 'success') {
            // Remove existing notifications
            $('.wim-notification').remove();
            
            const icon = type === 'success' ? '✓' : '✗';
            const $notification = $(`
                <div class="wim-notification ${type}">
                    <span>${icon}</span>
                    <span>${this.escapeHtml(message)}</span>
                </div>
            `);

            $('body').append($notification);

            setTimeout(() => {
                $notification.fadeOut(() => $notification.remove());
            }, 3000);
        }

        formatPrice(price) {
            if (!price || price === '0' || price === 0) return '—';
            
            // Format for Colombian Pesos (COP) without decimal places
            const numericPrice = parseFloat(price);
            const formattedPrice = Math.round(numericPrice).toLocaleString('es-CO');
            
            return `$${formattedPrice}`;
        }

        getStatusLabel(status) {
            const labels = {
                'instock': 'In Stock',
                'outofstock': 'Out of Stock',
                'onbackorder': 'On Backorder'
            };
            return labels[status] || status;
        }

        escapeHtml(text) {
            if (typeof text !== 'string') return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        capitalizeWords(text) {
            if (typeof text !== 'string') return '';
            return text
                .split(/[\s-_]+/) // Separar por espacios, guiones y guiones bajos
                .map(word => {
                    if (word.length === 0) return word;
                    // Capitalizar la primera letra y convertir el resto a minúsculas
                    return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
                })
                .join(' '); // Unir con espacios
        }
    }

    // Initialize when document is ready
    $(document).ready(function() {
        // Avoid conflicts with other plugins
        $.noConflict();
        
        if ($('.wim-container').length) {
            try {
                new WIMInventoryManager();
            } catch (error) {
                console.error('WIM Initialization Error:', error);
            }
        }
    });

})(jQuery);