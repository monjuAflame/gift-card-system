<?php

/**
 * Plugin Name: Gift Card System
 * Plugin URI: https://yourwebsite.com
 * Description: Multi-step gift card ordering system like Gifty
 * Version: 3.2.2
 * Author: Your Name
 * Text Domain: gift-card-system
 * Requires at least: 5.0
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) exit;

define('GCS_VERSION', '3.2.2');
define('GCS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('GCS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('GCS_PLUGIN_FILE', __FILE__);

class Gift_Card_System
{
    private static $instance = null;
    private $new_order_count = 0; // Fix: declare property to avoid PHP 8.2 deprecation

    public static function get_instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        register_activation_hook(GCS_PLUGIN_FILE, array($this, 'activate'));
        add_action('init', array($this, 'register_post_type'), 0);
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post_gift_card', array($this, 'save_meta_boxes'), 10, 2);

        // Shortcode
        add_shortcode('gift_card_form', array($this, 'shortcode_gift_card_form'));

        // Elementor widget
        add_action('elementor/widgets/register', array($this, 'register_elementor_widget'));

        // AJAX Handlers
        add_action('wp_ajax_gcs_submit_order', array($this, 'handle_ajax_order'));
        add_action('wp_ajax_nopriv_gcs_submit_order', array($this, 'handle_ajax_order'));
        add_action('wp_ajax_gcs_update_status', array($this, 'handle_status_update'));

        add_action('admin_init', array($this, 'manual_db_check'));

        // New order notification — 10 priority, 2 accepted args
        add_action('gcs_new_order_created', array($this, 'send_admin_notification'), 10, 2);

        // Admin menu with badge count
        add_action('admin_menu', array($this, 'add_admin_menu_with_count'));
        add_action('admin_init', array($this, 'check_new_orders'));
    }

    // =========================================================
    // ACTIVATION
    // =========================================================

    public function activate()
    {
        $this->create_database_table();
        $this->register_post_type();
        flush_rewrite_rules();

        $upload_dir  = wp_upload_dir();
        $invoice_dir = $upload_dir['basedir'] . '/gcs-invoices/';
        if (!file_exists($invoice_dir)) {
            wp_mkdir_p($invoice_dir);
        }
    }

    // =========================================================
    // DATABASE
    // =========================================================

    private function create_database_table()
    {
        global $wpdb;
        $table_name      = $wpdb->prefix . 'gift_card_orders';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            gift_card_id bigint(20) NOT NULL,
            amount decimal(10,2) NOT NULL DEFAULT '0.00',
            quantity int(11) NOT NULL DEFAULT 1,
            message_option varchar(10) DEFAULT 'no',
            message_text text DEFAULT NULL,
            message_cost decimal(10,2) DEFAULT 0.00,
            delivery_method varchar(20) NOT NULL DEFAULT 'pickup',
            delivery_cost decimal(10,2) DEFAULT 0.00,
            pickup_day varchar(50) DEFAULT NULL,
            pickup_time varchar(20) DEFAULT NULL,
            gift_for varchar(255) NOT NULL,
            gift_from varchar(255) NOT NULL,
            email_address varchar(100) NOT NULL,
            phone_number varchar(50) NOT NULL,
            invoice_requested tinyint(1) DEFAULT 0,
            invoice_name varchar(255) DEFAULT NULL,
            invoice_company varchar(255) DEFAULT NULL,
            invoice_vat varchar(50) DEFAULT NULL,
            invoice_address text DEFAULT NULL,
            invoice_postcode varchar(20) DEFAULT NULL,
            invoice_city varchar(100) DEFAULT NULL,
            invoice_path varchar(255) DEFAULT NULL,
            total_amount decimal(10,2) NOT NULL DEFAULT '0.00',
            status varchar(20) DEFAULT 'pending',
            order_number varchar(50) DEFAULT NULL,
            notified tinyint(1) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY gift_card_id (gift_card_id),
            KEY order_number (order_number)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    public function manual_db_check()
    {
        global $wpdb;
        $table_name   = $wpdb->prefix . 'gift_card_orders';
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'");
        if ($table_exists != $table_name) {
            $this->create_database_table();
        }
    }

    // =========================================================
    // POST TYPE
    // =========================================================

    public function register_post_type()
    {
        $labels = array(
            'name'          => 'Gift Cards',
            'singular_name' => 'Gift Card',
            'menu_name'     => 'Gift Cards',
            'add_new'       => 'Add New',
            'add_new_item'  => 'Add New Gift Card',
            'edit_item'     => 'Edit Gift Card',
            'view_item'     => 'View Gift Card',
        );
        $args = array(
            'labels'        => $labels,
            'public'        => true,
            'show_ui'       => true,
            'menu_icon'     => 'dashicons-tickets-alt',
            'menu_position' => 25,
            'supports'      => array('title', 'editor', 'thumbnail'),
            'rewrite'       => array('slug' => 'cadeaubon'),
            'has_archive'   => true,
        );
        register_post_type('gift_card', $args);
    }

    // =========================================================
    // ADMIN MENU + BADGE COUNT
    // =========================================================

    public function add_admin_menu()
    {
        add_submenu_page(
            'edit.php?post_type=gift_card',
            'Orders',
            'Orders',
            'manage_options',
            'gcs-orders',
            array($this, 'render_orders_page')
        );
    }

    public function add_admin_menu_with_count()
    {
        remove_submenu_page('edit.php?post_type=gift_card', 'gcs-orders');

        $count = $this->get_new_order_count();
        $badge = $count > 0
            ? ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . $count . '</span></span>'
            : '';

        add_submenu_page(
            'edit.php?post_type=gift_card',
            'Orders',
            'Orders' . $badge,
            'manage_options',
            'gcs-orders',
            array($this, 'render_orders_page')
        );
    }

    public function check_new_orders()
    {
        $this->new_order_count = $this->get_new_order_count();
        add_action('admin_head', array($this, 'update_menu_count'));
    }

    public function update_menu_count()
    {
        global $menu;
        $count = $this->get_new_order_count();
        foreach ($menu as $key => $item) {
            if (isset($item[2]) && $item[2] === 'edit.php?post_type=gift_card') {
                // Strip any existing badge then re-add
                $clean = preg_replace('/<span class="awaiting-mod[^>]*>.*?<\/span>/s', '', $menu[$key][0]);
                if ($count > 0) {
                    $clean .= ' <span class="awaiting-mod count-' . $count . '"><span class="pending-count">' . $count . '</span></span>';
                }
                $menu[$key][0] = $clean;
                break;
            }
        }
    }

    public function get_new_order_count()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'gift_card_orders';
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table_name WHERE status = %s AND notified = 0",
            'pending'
        ));
    }

    /**
     * Mark all unseen pending orders as seen.
     * Called when admin opens the Orders page — resets badge to 0.
     */
    private function mark_orders_as_seen()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'gift_card_orders';
        $wpdb->query($wpdb->prepare(
            "UPDATE $table_name SET notified = 1 WHERE status = %s AND notified = 0",
            'pending'
        ));
    }

    // =========================================================
    // META BOX
    // =========================================================

    public function add_meta_boxes()
    {
        add_meta_box(
            'gcs_settings',
            'Gift Card Settings',
            array($this, 'render_meta_box'),
            'gift_card',
            'normal',
            'high'
        );
    }

    public function render_meta_box($post)
    {
        wp_nonce_field('gcs_meta', 'gcs_meta_nonce');
        $amounts = get_post_meta($post->ID, '_gcs_amounts', true);
        if (empty($amounts)) $amounts = '25,50,75,100,125';
?>
        <table class="form-table">
            <tr>
                <th><label for="gcs_amounts">Preset Amounts (€)</label></th>
                <td>
                    <input type="text" id="gcs_amounts" name="gcs_amounts"
                        value="<?php echo esc_attr($amounts); ?>" class="regular-text">
                    <p class="description">Comma separated values (e.g., 25,50,75,100,125)</p>
                </td>
            </tr>
        </table>
    <?php
    }

    public function save_meta_boxes($post_id, $post)
    {
        if (!isset($_POST['gcs_meta_nonce']) || !wp_verify_nonce($_POST['gcs_meta_nonce'], 'gcs_meta')) return;
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
        if (!current_user_can('edit_post', $post_id)) return;
        if (isset($_POST['gcs_amounts'])) {
            update_post_meta($post_id, '_gcs_amounts', sanitize_text_field($_POST['gcs_amounts']));
        }
    }

    // =========================================================
    // SHORTCODE + ELEMENTOR
    // =========================================================

    public function shortcode_gift_card_form($atts)
    {
        $atts = shortcode_atts(array(
            'id'      => 0,
            'amounts' => '25,50,75,100,125'
        ), $atts);

        $this->enqueue_assets();

        $gift_card_id = intval($atts['id']);
        if ($gift_card_id > 0 && get_post_type($gift_card_id) === 'gift_card') {
            return $this->render_multi_step_form($gift_card_id);
        }
        return $this->render_multi_step_form(0, $atts['amounts']);
    }

    public function register_elementor_widget($widgets_manager)
    {
        if (!class_exists('Elementor\Widget_Base')) return;
        require_once GCS_PLUGIN_DIR . 'includes/elementor-widget.php';
        $widgets_manager->register(new \GCS_Elementor_Widget());
    }

    // =========================================================
    // MULTI-STEP FORM
    // =========================================================

    public function render_multi_step_form($post_id, $custom_amounts = null)
    {
        if ($custom_amounts) {
            $amounts = $custom_amounts;
        } elseif ($post_id > 0) {
            $amounts = get_post_meta($post_id, '_gcs_amounts', true);
            if (empty($amounts)) $amounts = '25,50,75,100,125';
        } else {
            $amounts = '25,50,75,100,125';
        }

        $amounts_array = array_map('trim', explode(',', $amounts));

        ob_start();
    ?>
        <div id="gcs-app" class="gcs-container">
            <!-- Step Indicator -->
            <div class="gcs-steps">
                <div class="gcs-step active" data-step="1">
                    <div class="gcs-step-icon">1</div>
                    <div class="gcs-step-text">Order</div>
                </div>
                <div class="gcs-step" data-step="2">
                    <div class="gcs-step-icon">2</div>
                    <div class="gcs-step-text">Delivery</div>
                </div>
                <div class="gcs-step" data-step="3">
                    <div class="gcs-step-icon">3</div>
                    <div class="gcs-step-text">Details</div>
                </div>
                <div class="gcs-step" data-step="4">
                    <div class="gcs-step-icon">4</div>
                    <div class="gcs-step-text">Checkout</div>
                </div>
            </div>

            <!-- Step 1: Order -->
            <div class="gcs-form-step active" data-step="1">
                <h2>Order one or more gift vouchers</h2>
                <p class="gcs-subtitle">Choose an amount and get our gift voucher instantly via email or through your letterbox.</p>
                <div class="gcs-amounts">
                    <?php foreach ($amounts_array as $amount): ?>
                        <button type="button" class="gcs-amount-btn" data-amount="<?php echo esc_attr($amount); ?>">
                            <span class="gcs-currency">€</span> <?php echo esc_html($amount); ?>
                        </button>
                    <?php endforeach; ?>
                    <button type="button" class="gcs-amount-btn" data-amount="other">Other</button>
                </div>
                <div id="gcs-custom-amount" class="gcs-custom-amount" style="display:none;">
                    <label>Custom Amount (€)</label>
                    <input type="number" id="gcs-custom-input" min="10" step="0.01" placeholder="Enter amount">
                </div>
                <div class="gcs-summary">
                    <div class="gcs-summary-row">
                        <span>Gift voucher</span>
                        <span id="gcs-voucher-amount">€ 0,00</span>
                    </div>
                    <div class="gcs-quantity-control">
                        <button type="button" class="gcs-qty-btn" id="gcs-qty-minus">-</button>
                        <input type="number" id="gcs-quantity" value="1" min="1" max="10" readonly>
                        <button type="button" class="gcs-qty-btn" id="gcs-qty-plus">+</button>
                    </div>
                    <div class="gcs-summary-row gcs-total">
                        <strong>Total</strong>
                        <strong id="gcs-step1-total">€ 0,00</strong>
                    </div>
                </div>
                <button type="button" class="gcs-btn gcs-btn-primary gcs-next-btn" disabled>
                    NEXT <span class="gcs-arrow">→</span>
                </button>
            </div>

            <!-- Step 2: Delivery -->
            <div class="gcs-form-step" data-step="2">
                <h2>Delivery option</h2>
                <p class="gcs-subtitle">Choose how you would like to receive your gift card.</p>
                <div class="gcs-delivery-options">
                    <button type="button" class="gcs-delivery-option" data-delivery="pickup">
                        <div class="gcs-option-icon">🏪</div>
                        <div class="gcs-option-text">Afhalen</div>
                        <div class="gcs-option-price">€0</div>
                    </button>
                    <button type="button" class="gcs-delivery-option" data-delivery="post">
                        <div class="gcs-option-icon">📮</div>
                        <div class="gcs-option-text">Verzenden</div>
                        <div class="gcs-option-price">+€2.95</div>
                    </button>
                </div>
                <div id="gcs-pickup-details" class="gcs-conditional-section" style="display:none;">
                    <div class="gcs-pickup-fields">
                        <div class="gcs-field">
                            <label for="pickup_day">Preferred pickup day *</label>
                            <input type="date" id="pickup_day" name="pickup_day">
                        </div>
                        <div class="gcs-field">
                            <label for="pickup_time">Preferred pickup time *</label>
                            <select id="pickup_time" name="pickup_time">
                                <option value="">Select a time</option>
                                <option value="09:00-10:00">09:00 - 10:00</option>
                                <option value="10:00-11:00">10:00 - 11:00</option>
                                <option value="11:00-12:00">11:00 - 12:00</option>
                                <option value="12:00-13:00">12:00 - 13:00</option>
                                <option value="13:00-14:00">13:00 - 14:00</option>
                                <option value="14:00-15:00">14:00 - 15:00</option>
                                <option value="15:00-16:00">15:00 - 16:00</option>
                                <option value="16:00-17:00">16:00 - 17:00</option>
                                <option value="17:00-18:00">17:00 - 18:00</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="gcs-nav-buttons">
                    <button type="button" class="gcs-btn gcs-btn-secondary gcs-prev-btn">← BACK</button>
                    <button type="button" class="gcs-btn gcs-btn-primary gcs-next-btn">NEXT <span class="gcs-arrow">→</span></button>
                </div>
            </div>

            <!-- Step 3: Personalization -->
            <div class="gcs-form-step" data-step="3">
                <h2>Personalization</h2>
                <p class="gcs-subtitle">Add personal details to your gift card.</p>
                <div class="gcs-details-section">
                    <div class="gcs-field">
                        <label for="gift_for">For whom is the gift card? *</label>
                        <input type="text" id="gift_for" name="gift_for" placeholder="Recipient name" required>
                    </div>
                    <div class="gcs-field">
                        <label for="gift_from">From whom? *</label>
                        <input type="text" id="gift_from" name="gift_from" placeholder="Your name" required>
                    </div>
                    <label class="gcs-checkbox">
                        <input type="checkbox" id="gcs-invoice-check"> I would like an invoice
                    </label>
                    <div id="gcs-invoice-details" style="display:none;">
                        <h3>Invoice Details</h3>
                        <div class="gcs-field"><label for="invoice_name">NAME *</label><input type="text" id="invoice_name" name="invoice_name"></div>
                        <div class="gcs-field"><label for="invoice_company">COMPANY (optional)</label><input type="text" id="invoice_company" name="invoice_company"></div>
                        <div class="gcs-field"><label for="invoice_vat">VAT NUMBER (optional)</label><input type="text" id="invoice_vat" name="invoice_vat"></div>
                        <div class="gcs-field"><label for="invoice_address">ADDRESS *</label><textarea id="invoice_address" name="invoice_address" rows="3"></textarea></div>
                        <div class="gcs-field" style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                            <div><label for="invoice_postcode">POSTCODE *</label><input type="number" id="invoice_postcode" name="invoice_postcode"></div>
                            <div><label for="invoice_city">CITY *</label><input type="text" id="invoice_city" name="invoice_city"></div>
                        </div>
                    </div>
                </div>
                <div class="gcs-nav-buttons">
                    <button type="button" class="gcs-btn gcs-btn-secondary gcs-prev-btn">← BACK</button>
                    <button type="button" class="gcs-btn gcs-btn-primary gcs-next-btn">CHECKOUT <span class="gcs-arrow">→</span></button>
                </div>
            </div>

            <!-- Step 4: Checkout -->
            <div class="gcs-form-step" data-step="4">
                <h2>Order Summary</h2>
                <div class="gcs-checkout-summary">
                    <div class="gcs-summary-item">
                        <span>Gift voucher (×<span id="checkout-qty">1</span>)</span>
                        <span id="checkout-amount">€ 0,00</span>
                    </div>
                    <div class="gcs-summary-item" id="checkout-delivery-row">
                        <span id="checkout-delivery-label">Delivery</span>
                        <span id="checkout-delivery">€ 0,00</span>
                    </div>
                    <div class="gcs-summary-item gcs-summary-total">
                        <strong>Total</strong>
                        <strong id="checkout-total">€ 0,00</strong>
                    </div>
                </div>
                <div class="gcs-checkout-contact">
                    <h3>Contact Details</h3>
                    <div class="gcs-field"><label for="customer_email">EMAIL ADDRESS *</label><input type="email" id="customer_email" name="customer_email" required></div>
                    <div class="gcs-field"><label for="customer_phone">PHONE NUMBER *</label><input type="tel" id="customer_phone" name="customer_phone" required></div>
                </div>
                <div class="gcs-nav-buttons">
                    <button type="button" class="gcs-btn gcs-btn-secondary gcs-prev-btn">← BACK</button>
                    <button type="button" class="gcs-btn gcs-btn-primary" id="gcs-submit-order">PLACE ORDER ✓</button>
                </div>
            </div>

            <!-- Success -->
            <div class="gcs-success-screen" style="display:none;">
                <div class="gcs-success-icon">✓</div>
                <h2>Thank you for your order!</h2>
                <p>Order number: <strong id="gcs-order-number"></strong></p>
                <p id="gcs-invoice-msg"></p>
                <button type="button" class="gcs-btn gcs-btn-primary" onclick="location.reload()">Order Another Gift Card</button>
            </div>
        </div>

        <input type="hidden" id="gcs-post-id" value="<?php echo esc_attr($post_id); ?>">
        <input type="hidden" id="gcs-nonce" value="<?php echo wp_create_nonce('gcs_order_nonce'); ?>">
        <input type="hidden" id="gcs-amounts" value="<?php echo esc_attr($amounts); ?>">
    <?php
        return ob_get_clean();
    }

    // =========================================================
    // AJAX: SUBMIT ORDER
    // =========================================================

    public function handle_ajax_order()
    {
        try {
            check_ajax_referer('gcs_order_nonce', 'nonce');

            global $wpdb;
            $table_name   = $wpdb->prefix . 'gift_card_orders';
            $order_number = 'GC' . date('Ymd') . rand(1000, 9999);

            $amount_input        = str_replace(',', '.', sanitize_text_field($_POST['amount'] ?? '0'));
            $total_amount_input  = str_replace(',', '.', sanitize_text_field($_POST['total_amount'] ?? '0'));
            $delivery_cost_input = str_replace(',', '.', sanitize_text_field($_POST['delivery_cost'] ?? '0'));

            $data = array(
                'gift_card_id'      => intval($_POST['gift_card_id'] ?? 0),
                'amount'            => floatval($amount_input),
                'quantity'          => intval($_POST['quantity'] ?? 1),
                'message_option'    => 'no',
                'message_text'      => '',
                'message_cost'      => 0.00,
                'delivery_method'   => sanitize_text_field($_POST['delivery_method'] ?? 'pickup'),
                'delivery_cost'     => floatval($delivery_cost_input),
                'pickup_day'        => sanitize_text_field($_POST['pickup_day'] ?? ''),
                'pickup_time'       => sanitize_text_field($_POST['pickup_time'] ?? ''),
                'gift_for'          => sanitize_text_field($_POST['gift_for'] ?? ''),
                'gift_from'         => sanitize_text_field($_POST['gift_from'] ?? ''),
                'email_address'     => sanitize_email($_POST['email'] ?? ''),
                'phone_number'      => sanitize_text_field($_POST['phone'] ?? ''),
                'invoice_requested' => isset($_POST['invoice_requested']) ? 1 : 0,
                'invoice_name'      => sanitize_text_field($_POST['invoice_name'] ?? ''),
                'invoice_company'   => sanitize_text_field($_POST['invoice_company'] ?? ''),
                'invoice_vat'       => sanitize_text_field($_POST['invoice_vat'] ?? ''),
                'invoice_address'   => sanitize_textarea_field($_POST['invoice_address'] ?? ''),
                'invoice_postcode'  => sanitize_text_field($_POST['invoice_postcode'] ?? ''),
                'invoice_city'      => sanitize_text_field($_POST['invoice_city'] ?? ''),
                'total_amount'      => floatval($total_amount_input),
                'order_number'      => $order_number,
                'status'            => 'pending',
                'notified'          => 0,
            );

            $inserted = $wpdb->insert($table_name, $data);
            $order_id = $wpdb->insert_id;

            if (!$inserted) {
                throw new Exception('Database insert failed: ' . $wpdb->last_error);
            }

            // Fire notification hook (sends admin email)
            do_action('gcs_new_order_created', $order_id, $data);

            // Generate invoice if requested
            $invoice_url = '';
            if ($data['invoice_requested'] == 1) {
                $invoice_url = $this->generate_invoice_pdf($order_id, $data, $order_number);
                if ($invoice_url) {
                    $wpdb->update($table_name, array('invoice_path' => $invoice_url), array('id' => $order_id));
                }
            }

            wp_send_json_success(array(
                'order_number' => $order_number,
                'invoice_url'  => $invoice_url,
                'message'      => __('Order created successfully!', 'gift-card-system'),
            ));
        } catch (Exception $e) {
            error_log('GCS: AJAX order error - ' . $e->getMessage());
            wp_send_json_error(array(
                'message' => __('Connection error. Please try again.', 'gift-card-system'),
                'debug'   => $e->getMessage(),
            ));
        }
    }

    // =========================================================
    // ADMIN NOTIFICATION EMAIL
    // =========================================================

    public function send_admin_notification($order_id, $order_data)
    {
        try {
            global $wpdb;
            $table_name = $wpdb->prefix . 'gift_card_orders';

            if (!get_option('gcs_enable_admin_notifications', true)) {
                $wpdb->update($table_name, array('notified' => 1), array('id' => $order_id));
                return;
            }

            $admin_email = get_option('admin_email');
            if (empty($admin_email)) {
                $wpdb->update($table_name, array('notified' => 1), array('id' => $order_id));
                return;
            }

            $subject = sprintf(
                __('New Gift Card Order: %s', 'gift-card-system'),
                $order_data['order_number']
            );

            $message  = '<h2>New Gift Card Order</h2>';
            $message .= '<p>A new gift card order has been placed:</p><ul>';
            $message .= '<li><strong>Order Number:</strong> ' . esc_html($order_data['order_number']) . '</li>';
            $message .= '<li><strong>Amount:</strong> €' . number_format($order_data['total_amount'], 2) . '</li>';
            $message .= '<li><strong>Delivery:</strong> ' . ucfirst($order_data['delivery_method']) . '</li>';
            $message .= '<li><strong>For:</strong> ' . esc_html($order_data['gift_for']) . '</li>';
            $message .= '<li><strong>From:</strong> ' . esc_html($order_data['gift_from']) . '</li>';
            $message .= '<li><strong>Email:</strong> ' . esc_html($order_data['email_address']) . '</li>';
            $message .= '<li><strong>Phone:</strong> ' . esc_html($order_data['phone_number']) . '</li>';
            $message .= '</ul>';
            $message .= '<p><a href="' . admin_url('edit.php?post_type=gift_card&page=gcs-orders') . '">View Orders in Admin</a></p>';

            $headers    = array('Content-Type: text/html; charset=UTF-8');
            $email_sent = wp_mail($admin_email, $subject, $message, $headers);

            if (!$email_sent) {
                error_log('GCS: wp_mail() failed for order #' . $order_id);
            }

            // Always mark notified — badge count is driven by this flag
            // Badge resets when admin opens the Orders page (mark_orders_as_seen)
            $wpdb->update($table_name, array('notified' => 1), array('id' => $order_id));
        } catch (Exception $e) {
            error_log('GCS: Admin notification error - ' . $e->getMessage());
            global $wpdb;
            $table_name = $wpdb->prefix . 'gift_card_orders';
            $wpdb->update($table_name, array('notified' => 1), array('id' => $order_id));
        }
    }

    // =========================================================
    // AJAX: UPDATE STATUS
    // =========================================================

    public function handle_status_update()
    {
        check_ajax_referer('gcs_order_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Unauthorized'));
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'gift_card_orders';
        $order_id   = intval($_POST['order_id']);
        $new_status = sanitize_text_field($_POST['status']);

        $updated = $wpdb->update($table_name, array('status' => $new_status), array('id' => $order_id));

        if ($updated !== false) {
            wp_send_json_success(array('status' => $new_status));
        } else {
            wp_send_json_error(array('message' => 'Failed to update status'));
        }
    }

    // =========================================================
    // INVOICE GENERATOR (no ob_start — plain string build)
    // =========================================================

    private function generate_invoice_pdf($order_id, $data, $order_number)
    {
        $upload_dir  = wp_upload_dir();
        $invoice_dir = $upload_dir['basedir'] . '/gcs-invoices/';

        if (!file_exists($invoice_dir)) {
            wp_mkdir_p($invoice_dir);
        }

        $filename = 'invoice-' . $order_number . '.html';
        $filepath = $invoice_dir . $filename;

        $html  = '<!DOCTYPE html><html><head><meta charset="UTF-8">';
        $html .= '<title>Invoice ' . esc_html($order_number) . '</title>';
        $html .= '<style>
            body{font-family:Arial,sans-serif;max-width:800px;margin:0 auto;padding:40px;color:#333;}
            h1{color:#FCBC5B;border-bottom:2px solid #191919;padding-bottom:10px;}
            .details{display:flex;justify-content:space-between;margin:30px 0;}
            .box{border:1px solid #ddd;padding:20px;border-radius:8px;background:#f9f9f9;}
            table{width:100%;border-collapse:collapse;margin-top:20px;}
            th,td{border-bottom:1px solid #ddd;padding:12px;text-align:left;}
            th{background:#eee;font-weight:700;color:#555;}
            .total{font-size:1.2em;font-weight:bold;color:#FCBC5B;}
            .footer{margin-top:50px;font-size:.9em;color:#777;text-align:center;border-top:1px solid #eee;padding-top:20px;}
        </style></head><body>';

        $html .= '<h1>INVOICE #' . esc_html($order_number) . '</h1>';
        $html .= '<div class="details"><div class="box"><h3>Billed To</h3>';
        $html .= '<p><strong>' . esc_html($data['invoice_name']) . '</strong></p>';
        if ($data['invoice_company']) $html .= '<p>' . esc_html($data['invoice_company']) . '</p>';
        $html .= '<p>' . nl2br(esc_html($data['invoice_address'])) . '</p>';
        $html .= '<p>' . esc_html($data['invoice_postcode']) . ' ' . esc_html($data['invoice_city']) . '</p>';
        if ($data['invoice_vat']) $html .= '<p>VAT: ' . esc_html($data['invoice_vat']) . '</p>';
        $html .= '</div><div style="text-align:right;"><p><strong>Date:</strong> ' . date('d-m-Y') . '</p></div></div>';

        $html .= '<table><thead><tr><th>Description</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>';
        $html .= '<tr><td>Gift Card (For: ' . esc_html($data['gift_for']) . ')</td>';
        $html .= '<td>' . intval($data['quantity']) . '</td>';
        $html .= '<td>€ ' . number_format($data['amount'], 2) . '</td>';
        $html .= '<td>€ ' . number_format($data['amount'] * $data['quantity'], 2) . '</td></tr>';
        $html .= '<tr><td>Delivery (' . ucfirst($data['delivery_method']) . ')</td>';
        $html .= '<td>1</td>';
        $html .= '<td>€ ' . number_format($data['delivery_cost'], 2) . '</td>';
        $html .= '<td>€ ' . number_format($data['delivery_cost'], 2) . '</td></tr>';
        $html .= '</tbody></table>';
        $html .= '<div style="text-align:right;margin-top:20px;"><p>Total Due: <span class="total">€ ' . number_format($data['total_amount'], 2) . '</span></p></div>';
        $html .= '<div class="footer"><p>Thank you for your order!</p></div></body></html>';

        $write_success = file_put_contents($filepath, $html);

        if (!$write_success) {
            error_log('GCS: Invoice write FAILED for order #' . $order_id);
            return false;
        }

        return $upload_dir['baseurl'] . '/gcs-invoices/' . $filename;
    }

    // =========================================================
    // ADMIN ORDERS PAGE
    // =========================================================

    public function render_orders_page()
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'gift_card_orders';

        // *** Reset badge: mark all unseen pending orders as seen ***
        $this->mark_orders_as_seen();

        $all_orders    = $wpdb->get_results("SELECT * FROM $table_name ORDER BY created_at DESC LIMIT 100");
        $total_revenue = 0;
        $pending_count = 0;

        foreach ($all_orders as $order) {
            if ($order->status === 'completed') $total_revenue += $order->total_amount;
            if ($order->status === 'pending')   $pending_count++;
        }
    ?>
        <div class="wrap gcs-admin-wrapper">

            <div class="gcs-admin-header">
                <h1>Gift Card Orders</h1>
                <div class="gcs-stats-row">
                    <div class="gcs-stat-card gcs-revenue">
                        <span class="gcs-stat-label">Total Revenue</span>
                        <span class="gcs-stat-value">€ <?php echo number_format($total_revenue, 2); ?></span>
                    </div>
                    <div class="gcs-stat-card gcs-orders">
                        <span class="gcs-stat-label">Total Orders</span>
                        <span class="gcs-stat-value"><?php echo count($all_orders); ?></span>
                    </div>
                    <div class="gcs-stat-card gcs-pending">
                        <span class="gcs-stat-label">Pending</span>
                        <span class="gcs-stat-value"><?php echo $pending_count; ?></span>
                    </div>
                </div>
            </div>

            <div class="gcs-table-container">
                <table class="wp-list-table widefat fixed striped gcs-custom-table">
                    <thead>
                        <tr>
                            <th style="width:50px;">ID</th>
                            <th>Order Info</th>
                            <th>Personalization</th>
                            <th>Delivery</th>
                            <th>Invoice</th>
                            <th style="width:150px;">Status</th>
                            <th style="width:80px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($all_orders)): ?>
                            <tr>
                                <td colspan="7" style="text-align:center;padding:40px;color:#777;">No orders found.</td>
                            </tr>
                            <?php else: foreach ($all_orders as $order): ?>
                                <tr>
                                    <td><span class="gcs-id-badge">#<?php echo $order->id; ?></span></td>

                                    <td class="gcs-info-col">
                                        <div class="gcs-order-number"><?php echo esc_html($order->order_number); ?></div>
                                        <div class="gcs-order-date">
                                            <?php echo date('d M Y', strtotime($order->created_at)); ?>
                                            <span class="gcs-time"><?php echo date('H:i', strtotime($order->created_at)); ?></span>
                                        </div>
                                        <div class="gcs-total-price">€ <?php echo number_format($order->total_amount, 2); ?></div>
                                    </td>

                                    <td>
                                        <div class="gcs-personal-data">
                                            <strong>For:</strong> <?php echo esc_html($order->gift_for); ?><br>
                                            <strong>From:</strong> <?php echo esc_html($order->gift_from); ?><br>
                                            <small class="gcs-contact-info"><?php echo esc_html($order->email_address); ?></small>
                                        </div>
                                    </td>

                                    <td>
                                        <?php
                                        $cls  = ($order->delivery_method === 'pickup') ? 'gcs-tag-pickup' : 'gcs-tag-post';
                                        $txt  = ($order->delivery_method === 'pickup') ? 'Afhalen' : 'Verzenden';
                                        ?>
                                        <span class="gcs-tag <?php echo $cls; ?>"><?php echo $txt; ?></span>
                                        <?php if ($order->delivery_method === 'pickup' && $order->pickup_day): ?>
                                            <div class="gcs-pickup-info">
                                                <span>📅 <?php echo esc_html($order->pickup_day); ?></span>
                                                <span>🕒 <?php echo esc_html($order->pickup_time); ?></span>
                                            </div>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($order->invoice_requested == 1): ?>
                                            <?php if ($order->invoice_path): ?>
                                                <a href="<?php echo esc_url($order->invoice_path); ?>" target="_blank" class="gcs-btn-download">
                                                    <span class="dashicons dashicons-media-document"></span> PDF
                                                </a>
                                            <?php else: ?>
                                                <span class="gcs-no-invoice">Pending Gen...</span>
                                            <?php endif; ?>
                                            <div class="gcs-invoice-mini"><small><?php echo esc_html($order->invoice_name); ?></small></div>
                                        <?php else: ?>
                                            <span class="gcs-no-invoice">No</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <form class="gcs-status-form" data-id="<?php echo $order->id; ?>">
                                            <select name="status" class="gcs-status-select">
                                                <option value="pending" <?php selected($order->status, 'pending'); ?>>Pending</option>
                                                <option value="completed" <?php selected($order->status, 'completed'); ?>>Completed</option>
                                                <option value="cancelled" <?php selected($order->status, 'cancelled'); ?>>Cancelled</option>
                                            </select>
                                            <div class="gcs-status-feedback"></div>
                                        </form>
                                    </td>

                                    <td>
                                        <button type="button" class="button button-secondary gcs-btn-view"
                                            onclick="gcsOpenModal(<?php echo $order->id; ?>)">View</button>
                                    </td>
                                </tr>
                        <?php endforeach;
                        endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MODAL -->
        <div id="gcs-modal-overlay" onclick="gcsCloseModal()" style="display:none;"></div>
        <div id="gcs-modal-box" style="display:none;">
            <div class="gcs-modal-header">
                <h2>Order Details</h2>
                <button type="button" class="gcs-modal-close" onclick="gcsCloseModal()">×</button>
            </div>
            <div class="gcs-modal-body" id="modal-content"></div>
        </div>

        <style>
            .gcs-admin-wrapper {
                max-width: 1400px;
                margin: 0 auto;
                padding-top: 20px;
            }

            .gcs-stats-row {
                display: flex;
                gap: 20px;
                margin-bottom: 30px;
                flex-wrap: wrap;
            }

            .gcs-stat-card {
                flex: 1;
                min-width: 200px;
                background: #fff;
                border: 1px solid #c3c4c7;
                padding: 20px;
                border-radius: 8px;
                box-shadow: 0 2px 5px rgba(0, 0, 0, .05);
                display: flex;
                flex-direction: column;
            }

            .gcs-stat-label {
                font-size: 12px;
                text-transform: uppercase;
                color: #646970;
                font-weight: 600;
                margin-bottom: 5px;
            }

            .gcs-stat-value {
                font-size: 28px;
                font-weight: 700;
                color: #1d2327;
            }

            .gcs-revenue {
                border-left: 4px solid #2271b1;
            }

            .gcs-orders {
                border-left: 4px solid #d63638;
            }

            .gcs-pending {
                border-left: 4px solid #dba617;
            }

            .gcs-table-container {
                background: #fff;
                border: 1px solid #c3c4c7;
                border-radius: 8px;
                overflow: hidden;
            }

            .gcs-custom-table {
                border: none;
                box-shadow: none;
            }

            .gcs-custom-table thead th {
                background: #f0f0f1;
                border-bottom: 1px solid #c3c4c7;
                font-weight: 600;
                color: #1d2327;
                text-transform: uppercase;
                font-size: 12px;
                padding: 15px 10px;
            }

            .gcs-custom-table tbody tr {
                border-bottom: 1px solid #c3c4c7;
                transition: background .2s;
            }

            .gcs-custom-table tbody tr:hover {
                background: #f6f7f7;
            }

            .gcs-custom-table td {
                vertical-align: middle;
                padding: 15px 10px;
                color: #3c434a;
            }

            .gcs-id-badge {
                background: #e5e7eb;
                color: #374151;
                font-weight: bold;
                padding: 5px 10px;
                border-radius: 20px;
                font-size: 12px;
                display: inline-block;
            }

            .gcs-info-col {
                min-width: 200px;
            }

            .gcs-order-number {
                font-weight: 700;
                font-size: 14px;
                margin-bottom: 2px;
            }

            .gcs-order-date {
                font-size: 12px;
                color: #6b7280;
                margin-bottom: 5px;
            }

            .gcs-time {
                font-weight: 600;
                color: #1d2327;
                margin-left: 5px;
            }

            .gcs-total-price {
                font-weight: 700;
                color: #059669;
                font-size: 14px;
                background: #d1fae5;
                padding: 2px 8px;
                border-radius: 4px;
                display: inline-block;
            }

            .gcs-personal-data {
                font-size: 13px;
                line-height: 1.5;
            }

            .gcs-contact-info {
                display: block;
                color: #9ca3af;
                margin-top: 5px;
            }

            .gcs-tag {
                display: inline-block;
                padding: 4px 10px;
                border-radius: 15px;
                font-size: 11px;
                font-weight: 700;
                text-transform: uppercase;
            }

            .gcs-tag-pickup {
                background: #e0f2fe;
                color: #0073aa;
            }

            .gcs-tag-post {
                background: #f6e7ff;
                color: #6200ea;
            }

            .gcs-pickup-info {
                margin-top: 8px;
                font-size: 12px;
                color: #4b5563;
                background: #f3f4f6;
                padding: 5px 8px;
                border-radius: 4px;
                display: inline-flex;
                gap: 8px;
            }

            .gcs-status-select {
                width: 100%;
                padding: 6px;
                border-radius: 4px;
                border: 1px solid #8c8f94;
                font-size: 13px;
                cursor: pointer;
                margin-bottom: 5px;
            }

            .gcs-status-feedback {
                font-size: 11px;
                color: #059669;
                font-weight: bold;
                opacity: 0;
                transition: .3s;
                height: 14px;
            }

            .gcs-btn-view {
                width: 100%;
                margin-top: 5px;
            }

            .gcs-btn-download {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                text-decoration: none;
                font-size: 12px;
                padding: 6px 12px;
                border-radius: 4px;
                background: #fff;
                border: 1px solid #dcdfe4;
                color: #1d2327;
                transition: .2s;
            }

            .gcs-btn-download:hover {
                background: #f6f7f7;
                border-color: #1d2327;
            }

            .gcs-no-invoice {
                color: #c3c4c7;
                font-size: 12px;
                font-style: italic;
            }

            #gcs-modal-overlay {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, .5);
                z-index: 9999;
            }

            #gcs-modal-box {
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                background: #fff;
                width: 90%;
                max-width: 800px;
                max-height: 90vh;
                overflow-y: auto;
                border-radius: 12px;
                box-shadow: 0 10px 30px rgba(0, 0, 0, .2);
                z-index: 10000;
            }

            .gcs-modal-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 20px;
                border-bottom: 1px solid #eee;
            }

            .gcs-modal-header h2 {
                margin: 0;
                font-size: 20px;
            }

            .gcs-modal-close {
                background: none;
                border: none;
                font-size: 30px;
                cursor: pointer;
                color: #999;
                line-height: 1;
            }

            .gcs-modal-close:hover {
                color: #000;
            }

            .gcs-modal-body {
                padding: 25px;
            }

            .gcs-modal-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 20px;
                margin-bottom: 20px;
            }

            .gcs-modal-section {
                background: #f9f9f9;
                padding: 15px;
                border-radius: 8px;
            }

            .gcs-modal-section h4 {
                margin-top: 0;
                color: #666;
                border-bottom: 2px solid #ddd;
                padding-bottom: 5px;
                margin-bottom: 10px;
            }

            .gcs-row {
                margin-bottom: 8px;
                font-size: 14px;
            }

            .gcs-row strong {
                color: #333;
                width: 100px;
                display: inline-block;
            }

            @media(max-width:1200px) {
                .gcs-modal-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>

        <script type="text/javascript">
            var gcsOrdersData = <?php echo json_encode($all_orders); ?>;

            function gcsOpenModal(id) {
                var order = gcsOrdersData.find(function(o) {
                    return o.id == id;
                });
                if (!order) return;

                var c = '<div class="gcs-modal-grid">';
                c += '<div>';
                c += '<div class="gcs-modal-section"><h4>Customer Details</h4>';
                c += '<div class="gcs-row"><strong>Name:</strong> ' + (order.invoice_name || order.gift_for) + '</div>';
                c += '<div class="gcs-row"><strong>Company:</strong> ' + (order.invoice_company || '-') + '</div>';
                c += '<div class="gcs-row"><strong>Email:</strong> ' + order.email_address + '</div>';
                c += '<div class="gcs-row"><strong>Phone:</strong> ' + order.phone_number + '</div></div>';
                c += '<div class="gcs-modal-section" style="margin-top:20px;"><h4>Personalization</h4>';
                c += '<div class="gcs-row"><strong>For:</strong> ' + order.gift_for + '</div>';
                c += '<div class="gcs-row"><strong>From:</strong> ' + order.gift_from + '</div></div>';
                c += '</div>';

                c += '<div>';
                c += '<div class="gcs-modal-section"><h4>Order Details</h4>';
                c += '<div class="gcs-row"><strong>Order #:</strong> ' + order.order_number + '</div>';
                c += '<div class="gcs-row"><strong>Date:</strong> ' + order.created_at + '</div>';
                c += '<div class="gcs-row"><strong>Method:</strong> ' + order.delivery_method.toUpperCase() + '</div>';
                c += '<div class="gcs-row"><strong>Amount:</strong> €' + parseFloat(order.amount).toFixed(2) + ' x ' + order.quantity + '</div>';
                c += '<div class="gcs-row"><strong>Delivery:</strong> €' + parseFloat(order.delivery_cost).toFixed(2) + '</div>';
                c += '<div class="gcs-row"><strong>Total:</strong> €' + parseFloat(order.total_amount).toFixed(2) + '</div></div>';

                if (order.delivery_method === 'pickup' && order.pickup_day) {
                    c += '<div class="gcs-modal-section" style="margin-top:20px;"><h4>Pickup</h4>';
                    c += '<div class="gcs-row"><strong>Day:</strong> ' + order.pickup_day + '</div>';
                    c += '<div class="gcs-row"><strong>Time:</strong> ' + order.pickup_time + '</div></div>';
                }

                if (parseInt(order.invoice_requested) === 1) {
                    c += '<div class="gcs-modal-section" style="margin-top:20px;"><h4>Invoice Address</h4>';
                    c += '<div class="gcs-row"><strong>Address:</strong> ' + (order.invoice_address || '').replace(/\n/g, '<br>') + '</div>';
                    c += '<div class="gcs-row"><strong>City:</strong> ' + (order.invoice_city || '') + '</div>';
                    c += '<div class="gcs-row"><strong>Postcode:</strong> ' + (order.invoice_postcode || '') + '</div>';
                    c += '<div class="gcs-row"><strong>VAT:</strong> ' + (order.invoice_vat || '-') + '</div></div>';
                }

                c += '</div></div>';

                document.getElementById('modal-content').innerHTML = c;
                document.getElementById('gcs-modal-overlay').style.display = 'block';
                document.getElementById('gcs-modal-box').style.display = 'block';
            }

            function gcsCloseModal() {
                document.getElementById('gcs-modal-overlay').style.display = 'none';
                document.getElementById('gcs-modal-box').style.display = 'none';
            }

            jQuery(document).ready(function($) {
                $('.gcs-status-form').on('change', 'select', function() {
                    var form = $(this).closest('form');
                    var orderId = form.data('id');
                    var status = form.find('select').val();
                    var feedback = form.find('.gcs-status-feedback');

                    feedback.text('Saving...').css('opacity', 1);

                    $.ajax({
                        url: ajaxurl,
                        type: 'POST',
                        data: {
                            action: 'gcs_update_status',
                            nonce: '<?php echo wp_create_nonce('gcs_order_nonce'); ?>',
                            order_id: orderId,
                            status: status
                        },
                        success: function(response) {
                            if (response.success) {
                                feedback.text('Saved!').fadeOut(2000);
                            } else {
                                feedback.text('Error').css({
                                    'color': 'red',
                                    'opacity': 1
                                });
                            }
                        }
                    });
                });
            });
        </script>
<?php
    }

    // =========================================================
    // ENQUEUE ASSETS
    // =========================================================

    public function enqueue_assets()
    {
        $post = get_post();
        $load = is_singular('gift_card')
            || is_singular('elementor_library')
            || ($post && is_page() && has_shortcode($post->post_content, 'gift_card_form'));

        if ($load) {
            wp_enqueue_style('gcs-style', GCS_PLUGIN_URL . 'assets/css/style.css', array(), GCS_VERSION);
            wp_enqueue_script('gcs-script', GCS_PLUGIN_URL . 'assets/js/script.js', array('jquery'), GCS_VERSION, true);
            wp_localize_script('gcs-script', 'gcsData', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
            ));
        }
    }
}

add_action('plugins_loaded', array('Gift_Card_System', 'get_instance'), 0);
