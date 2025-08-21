<?php
/**
 * Plugin Name: WooCommerce Inventory Manager
 * Plugin URI: https://www.jsebastiangonzalez.com/plugins/
 * Description: Advanced inventory management plugin for WooCommerce with modern interface and variable product support.
 * Version: 1.0.1
 * Author: Sebastián González
 * Author URI: https://www.jsebastiangonzalez.com/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: woo-inventory-manager
 * Domain Path: /languages
 * Requires at least: 6.8
 * Tested up to: 6.8.2
 * WC requires at least: 10.0
 * WC tested up to: 10.1.1
 * Requires PHP: 8.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WIM_VERSION', '1.0.1');
define('WIM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WIM_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WIM_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Declare HPOS compatibility before WooCommerce init
add_action('before_woocommerce_init', function() {
    if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('orders_cache', __FILE__, true);
    }
});

/**
 * Main WooCommerce Inventory Manager Class
 */
class WooInventoryManager {
    
    /**
     * Single instance of the class
     */
    private static $instance = null;
    
    /**
     * Constructor
     */
    private function __construct() {
        add_action('init', array($this, 'init'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Get single instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }
        
        // Check WooCommerce version compatibility
        if (version_compare(WC_VERSION, '10.0.0', '<')) {
            add_action('admin_notices', array($this, 'woocommerce_version_notice'));
            return;
        }
        
        // Load plugin text domain
        load_plugin_textdomain('woo-inventory-manager', false, dirname(WIM_PLUGIN_BASENAME) . '/languages');
        
        // Initialize components
        $this->init_hooks();
        $this->init_admin();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
        add_action('wp_ajax_wim_get_products', array($this, 'ajax_get_products'));
        add_action('wp_ajax_wim_update_stock', array($this, 'ajax_update_stock'));
        add_action('wp_ajax_wim_get_product_variations', array($this, 'ajax_get_product_variations'));
    }
    
    /**
     * Initialize admin interface
     */
    private function init_admin() {
        add_action('admin_menu', array($this, 'admin_menu'));
    }
    
    /**
     * Add admin menu
     */
    public function admin_menu() {
        $page_hook = add_menu_page(
            __('Stock', 'woo-inventory-manager'),
            __('Stock', 'woo-inventory-manager'),
            'manage_woocommerce',
            'wim-inventory',
            array($this, 'admin_page'),
            'dashicons-clipboard',
            56
        );
        
        add_action('load-' . $page_hook, array($this, 'admin_page_init'));
    }
    
    /**
     * Initialize admin page
     */
    public function admin_page_init() {
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function admin_enqueue_scripts($hook) {
        if ('toplevel_page_wim-inventory' !== $hook) {
            return;
        }
        
        // Dequeue conflicting scripts
        wp_dequeue_script('jquery-ui-datepicker');
        
        wp_enqueue_script(
            'wim-admin-js',
            WIM_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            WIM_VERSION,
            true
        );
        
        wp_enqueue_style(
            'wim-admin-css',
            WIM_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            WIM_VERSION
        );
        
        // Localize script
        wp_localize_script('wim-admin-js', 'wimAjax', array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wim_nonce'),
            'strings' => array(
                'loading' => __('Loading...', 'woo-inventory-manager'),
                'error' => __('An error occurred', 'woo-inventory-manager'),
                'success' => __('Updated successfully', 'woo-inventory-manager'),
                'confirm_update' => __('Are you sure you want to update this stock?', 'woo-inventory-manager'),
            )
        ));
    }
    
    /**
     * Admin page HTML
     */
    public function admin_page() {
        ?>
        <div class="wim-container">
            <div class="wim-header">
                <h1 class="wim-title">
                    <span class="wim-icon">📦</span>
                    <?php _e('Inventory Manager', 'woo-inventory-manager'); ?>
                </h1>
                <p class="wim-subtitle"><?php _e('Manage your WooCommerce inventory with ease', 'woo-inventory-manager'); ?></p>
            </div>
            
            <div class="wim-filters">
                <div class="wim-filter-group">
                    <label for="wim-sku-filter"><?php _e('SKU:', 'woo-inventory-manager'); ?></label>
                    <input type="text" id="wim-sku-filter" placeholder="<?php _e('Search by SKU', 'woo-inventory-manager'); ?>">
                </div>
                
                <div class="wim-filter-group">
                    <label for="wim-search-filter"><?php _e('Search:', 'woo-inventory-manager'); ?></label>
                    <input type="text" id="wim-search-filter" placeholder="<?php _e('Search products', 'woo-inventory-manager'); ?>">
                </div>
                
                <div class="wim-filter-group">
                    <label for="wim-category-filter"><?php _e('Category:', 'woo-inventory-manager'); ?></label>
                    <select id="wim-category-filter">
                        <option value=""><?php _e('All Categories', 'woo-inventory-manager'); ?></option>
                        <?php
                        $categories = get_terms(array(
                            'taxonomy' => 'product_cat',
                            'hide_empty' => false,
                        ));
                        if (!is_wp_error($categories) && !empty($categories)) {
                            foreach ($categories as $category) {
                                echo '<option value="' . esc_attr($category->term_id) . '">' . esc_html($category->name) . '</option>';
                            }
                        }
                        ?>
                    </select>
                </div>
                
                <div class="wim-filter-group">
                    <label for="wim-type-filter"><?php _e('Type:', 'woo-inventory-manager'); ?></label>
                    <select id="wim-type-filter">
                        <option value=""><?php _e('All Types', 'woo-inventory-manager'); ?></option>
                        <option value="simple"><?php _e('Simple', 'woo-inventory-manager'); ?></option>
                        <option value="variable"><?php _e('Variable', 'woo-inventory-manager'); ?></option>
                    </select>
                </div>
                
                <div class="wim-filter-group">
                    <label for="wim-stock-filter"><?php _e('Stock Status:', 'woo-inventory-manager'); ?></label>
                    <select id="wim-stock-filter">
                        <option value=""><?php _e('All Status', 'woo-inventory-manager'); ?></option>
                        <option value="instock"><?php _e('In Stock', 'woo-inventory-manager'); ?></option>
                        <option value="outofstock"><?php _e('Out of Stock', 'woo-inventory-manager'); ?></option>
                        <option value="onbackorder"><?php _e('On Backorder', 'woo-inventory-manager'); ?></option>
                    </select>
                </div>
                
                <button id="wim-apply-filters" class="wim-btn wim-btn-primary">
                    <?php _e('Apply Filters', 'woo-inventory-manager'); ?>
                </button>
            </div>
            
            <div class="wim-stats">
                <div class="wim-stat-card">
                    <div class="wim-stat-icon">📊</div>
                    <div class="wim-stat-content">
                        <h3 id="wim-total-products">-</h3>
                        <p><?php _e('Total Products', 'woo-inventory-manager'); ?></p>
                    </div>
                </div>
                
                <div class="wim-stat-card">
                    <div class="wim-stat-icon">✅</div>
                    <div class="wim-stat-content">
                        <h3 id="wim-in-stock">-</h3>
                        <p><?php _e('In Stock', 'woo-inventory-manager'); ?></p>
                    </div>
                </div>
                
                <div class="wim-stat-card">
                    <div class="wim-stat-icon">❌</div>
                    <div class="wim-stat-content">
                        <h3 id="wim-out-stock">-</h3>
                        <p><?php _e('Out of Stock', 'woo-inventory-manager'); ?></p>
                    </div>
                </div>
                
                <div class="wim-stat-card">
                    <div class="wim-stat-icon">⚠️</div>
                    <div class="wim-stat-content">
                        <h3 id="wim-low-stock">-</h3>
                        <p><?php _e('Low Stock', 'woo-inventory-manager'); ?></p>
                    </div>
                </div>
            </div>
            
            <div class="wim-table-container">
                <div class="wim-loading" id="wim-loading">
                    <div class="wim-spinner"></div>
                    <p><?php _e('Loading products...', 'woo-inventory-manager'); ?></p>
                </div>
                
                <table class="wim-table" id="wim-products-table" style="display: none;">
                    <thead>
                        <tr>
                            <th class="wim-th-image"><?php _e('Image', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-id"><?php _e('ID', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-type"><?php _e('Product Type', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-sku"><?php _e('SKU', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-name"><?php _e('Product Name', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-price"><?php _e('Price', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-sale"><?php _e('Sale Price', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-manage"><?php _e('Manage Stock', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-stock"><?php _e('Stock Status', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-quantity"><?php _e('Quantity', 'woo-inventory-manager'); ?></th>
                            <th class="wim-th-actions"><?php _e('Actions', 'woo-inventory-manager'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="wim-products-tbody">
                        <!-- Products will be loaded here via AJAX -->
                    </tbody>
                </table>
                
                <div class="wim-pagination" id="wim-pagination">
                    <!-- Pagination will be loaded here -->
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * AJAX: Get products
     */
    public function ajax_get_products() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wim_nonce')) {
            wp_send_json_error(__('Invalid nonce', 'woo-inventory-manager'));
        }
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Permission denied', 'woo-inventory-manager'));
        }
        
        try {
            $page = intval($_POST['page'] ?? 1);
            $per_page = min(intval($_POST['per_page'] ?? 50), 100); // Limit to 100 max
            $search = sanitize_text_field($_POST['search'] ?? '');
            $sku = sanitize_text_field($_POST['sku'] ?? '');
            $category = intval($_POST['category'] ?? 0);
            $type = sanitize_text_field($_POST['type'] ?? '');
            $stock_status = sanitize_text_field($_POST['stock_status'] ?? '');
            
            $args = array(
                'post_type' => 'product',
                'post_status' => 'publish',
                'posts_per_page' => $per_page,
                'paged' => $page,
                'meta_query' => array(),
                'tax_query' => array(),
                'orderby' => 'ID',
                'order' => 'DESC'
            );
            
            // Search filter
            if (!empty($search)) {
                $args['s'] = $search;
            }
            
            // SKU filter
            if (!empty($sku)) {
                $args['meta_query'][] = array(
                    'key' => '_sku',
                    'value' => $sku,
                    'compare' => 'LIKE'
                );
            }
            
            // Category filter
            if (!empty($category)) {
                $args['tax_query'][] = array(
                    'taxonomy' => 'product_cat',
                    'field' => 'term_id',
                    'terms' => $category,
                );
            }
            
            // Type filter
            if (!empty($type)) {
                $args['tax_query'][] = array(
                    'taxonomy' => 'product_type',
                    'field' => 'slug',
                    'terms' => $type,
                );
            }
            
            // Stock status filter
            if (!empty($stock_status)) {
                $args['meta_query'][] = array(
                    'key' => '_stock_status',
                    'value' => $stock_status,
                    'compare' => '='
                );
            }
            
            $query = new WP_Query($args);
            $products = array();
            $stats = array(
                'total' => 0,
                'in_stock' => 0,
                'out_of_stock' => 0,
                'low_stock' => 0
            );
            
            if ($query->have_posts()) {
                while ($query->have_posts()) {
                    $query->the_post();
                    $product_id = get_the_ID();
                    $product = wc_get_product($product_id);
                    
                    if (!$product) continue;
                    
                    $product_data = array(
                        'id' => $product_id,
                        'name' => $product->get_name(),
                        'sku' => $product->get_sku() ?: '',
                        'type' => $product->get_type(),
                        'price' => $product->get_price() ?: '',
                        'sale_price' => $product->get_sale_price() ?: '',
                        'regular_price' => $product->get_regular_price() ?: '',
                        'manage_stock' => $product->get_manage_stock(),
                        'stock_status' => $product->get_stock_status(),
                        'stock_quantity' => $product->get_stock_quantity(),
                        'image_url' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
                        'variations' => array()
                    );
                    
                    // Get variations for variable products
                    if ($product->is_type('variable')) {
                        $variations = $product->get_children();
                        if (!empty($variations)) {
                            foreach ($variations as $variation_id) {
                                $variation_obj = wc_get_product($variation_id);
                                if ($variation_obj) {
                                    $attributes = array();
                                    foreach ($variation_obj->get_variation_attributes() as $attr_key => $attr_value) {
                                        $attributes[$attr_key] = $attr_value;
                                    }
                                    
                                    $product_data['variations'][] = array(
                                        'id' => $variation_id,
                                        'attributes' => $attributes,
                                        'sku' => $variation_obj->get_sku() ?: '',
                                        'price' => $variation_obj->get_price() ?: '',
                                        'sale_price' => $variation_obj->get_sale_price() ?: '',
                                        'regular_price' => $variation_obj->get_regular_price() ?: '',
                                        'manage_stock' => $variation_obj->get_manage_stock(),
                                        'stock_status' => $variation_obj->get_stock_status(),
                                        'stock_quantity' => $variation_obj->get_stock_quantity(),
                                        'image_url' => wp_get_attachment_image_url($variation_obj->get_image_id(), 'thumbnail') ?: $product_data['image_url']
                                    );
                                }
                            }
                        }
                    }
                    
                    $products[] = $product_data;
                    
                    // Update stats
                    $stats['total']++;
                    if ($product->is_in_stock()) {
                        $stats['in_stock']++;
                    } else {
                        $stats['out_of_stock']++;
                    }
                    
                    $low_stock_threshold = get_option('woocommerce_notify_low_stock_amount', 2);
                    if ($product->get_manage_stock() && $product->get_stock_quantity() !== null && $product->get_stock_quantity() <= $low_stock_threshold) {
                        $stats['low_stock']++;
                    }
                }
            }
            
            wp_reset_postdata();
            
            wp_send_json_success(array(
                'products' => $products,
                'stats' => $stats,
                'pagination' => array(
                    'total' => $query->found_posts,
                    'per_page' => $per_page,
                    'current_page' => $page,
                    'total_pages' => $query->max_num_pages
                )
            ));
            
        } catch (Exception $e) {
            error_log('WIM Error: ' . $e->getMessage());
            wp_send_json_error(__('An error occurred while loading products', 'woo-inventory-manager'));
        }
    }
    
    /**
     * AJAX: Update stock
     */
    public function ajax_update_stock() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wim_nonce')) {
            wp_send_json_error(__('Invalid nonce', 'woo-inventory-manager'));
        }
        
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(__('Permission denied', 'woo-inventory-manager'));
        }
        
        try {
            $product_id = intval($_POST['product_id'] ?? 0);
            $stock_quantity = isset($_POST['stock_quantity']) ? intval($_POST['stock_quantity']) : null;
            $manage_stock = isset($_POST['manage_stock']) ? ($_POST['manage_stock'] === 'true' || $_POST['manage_stock'] === true) : null;
            $stock_status = sanitize_text_field($_POST['stock_status'] ?? '');
            
            if (!$product_id) {
                wp_send_json_error(__('Invalid product ID', 'woo-inventory-manager'));
            }
            
            $product = wc_get_product($product_id);
            
            if (!$product) {
                wp_send_json_error(__('Product not found', 'woo-inventory-manager'));
            }
            
            // Update manage stock setting
            if ($manage_stock !== null) {
                $product->set_manage_stock($manage_stock);
            }
            
            // Update stock status
            if (!empty($stock_status)) {
                $product->set_stock_status($stock_status);
            }
            
            // Update stock quantity if manage stock is enabled
            if ($manage_stock && $stock_quantity !== null) {
                $product->set_stock_quantity($stock_quantity);
                
                // Auto-update stock status based on quantity
                if ($stock_quantity <= 0) {
                    $product->set_stock_status('outofstock');
                } else {
                    $product->set_stock_status('instock');
                }
            }
            
            $product->save();
            
            wp_send_json_success(__('Stock updated successfully', 'woo-inventory-manager'));
            
        } catch (Exception $e) {
            error_log('WIM Stock Update Error: ' . $e->getMessage());
            wp_send_json_error(__('An error occurred while updating stock', 'woo-inventory-manager'));
        }
    }
    
    /**
     * Plugin activation
     */
    public function activate() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            deactivate_plugins(WIM_PLUGIN_BASENAME);
            wp_die(
                __('WooCommerce Inventory Manager requires WooCommerce to be installed and active.', 'woo-inventory-manager'),
                __('Plugin Activation Error', 'woo-inventory-manager'),
                array('back_link' => true)
            );
        }
        
        // Check WooCommerce version
        if (defined('WC_VERSION') && version_compare(WC_VERSION, '10.0.0', '<')) {
            deactivate_plugins(WIM_PLUGIN_BASENAME);
            wp_die(
                sprintf(__('WooCommerce Inventory Manager requires WooCommerce version 10.0.0 or higher. You are running version %s.', 'woo-inventory-manager'), WC_VERSION),
                __('Plugin Activation Error', 'woo-inventory-manager'),
                array('back_link' => true)
            );
        }
        
        // Check PHP version
        if (version_compare(PHP_VERSION, '8.0.0', '<')) {
            deactivate_plugins(WIM_PLUGIN_BASENAME);
            wp_die(
                sprintf(__('WooCommerce Inventory Manager requires PHP version 8.0.0 or higher. You are running version %s.', 'woo-inventory-manager'), PHP_VERSION),
                __('Plugin Activation Error', 'woo-inventory-manager'),
                array('back_link' => true)
            );
        }
        
        // Create plugin options
        add_option('wim_version', WIM_VERSION);
        
        // Clear any cached data
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clean up if needed
        wp_cache_flush();
    }
    
    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php _e('WooCommerce Inventory Manager requires WooCommerce to be installed and active.', 'woo-inventory-manager'); ?></p>
        </div>
        <?php
    }
    
    /**
     * WooCommerce version notice
     */
    public function woocommerce_version_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php printf(__('WooCommerce Inventory Manager requires WooCommerce version 10.0.0 or higher. You are running version %s.', 'woo-inventory-manager'), WC_VERSION); ?></p>
        </div>
        <?php
    }
}

// Initialize the plugin
WooInventoryManager::get_instance();