<?php
/**
 * Form Handler Class
 * File: includes/class-form-handler.php
 */

if (!defined('ABSPATH')) {
    exit;
}

class GCS_Form_Handler {
    
    public function __construct() {
        // Add form to gift card content
        add_filter('the_content', array($this, 'add_form_to_content'));
        
        // Handle form submission
        add_action('template_redirect', array($this, 'handle_submission'));
        
        // Register shortcode
        add_shortcode('gift_card_form', array($this, 'render_form_shortcode'));
    }
    
    public function add_form_to_content($content) {
        if (is_singular('gift_card') && in_the_loop() && is_main_query()) {
            $content .= $this->render_form();
        }
        return $content;
    }
    
    public function render_form_shortcode($atts) {
        $atts = shortcode_atts(array(
            'id' => get_the_ID()
        ), $atts);
        
        return $this->render_form($atts['id']);
    }
    
    public function render_form($post_id = null) {
        if (!$post_id) {
            $post_id = get_the_ID();
        }
        
        $min_price = get_post_meta($post_id, '_gift_card_min_price', true);
        $min_price = $min_price ? $min_price : 10;
        
        ob_start();
        ?>
        
        <div class="gcs-form-wrapper">
            <form method="post" class="gcs-gift-card-form" id="gcs-form">
                <?php wp_nonce_field('gcs_submit_form', 'gcs_nonce'); ?>
                <input type="hidden" name="gcs_action" value="submit_order">
                <input type="hidden" name="gift_card_id" value="<?php echo esc_attr($post_id); ?>">
                
                <!-- Price -->
                <div class="gcs-form-group">
                    <label for="gcs_price">Kies bedrag *</label>
                    <div class="gcs-price-input">
                        <span class="gcs-currency">€</span>
                        <input type="number" id="gcs_price" name="price" 
                               min="<?php echo esc_attr($min_price); ?>" 
                               step="0.01" required>
                    </div>
                    <small>Minimum: €<?php echo esc_html($min_price); ?></small>
                </div>
                
                <!-- Delivery Options -->
                <div class="gcs-form-group">
                    <label>Bezorgoptie *</label>
                    <div class="gcs-radio-group">
                        <label class="gcs-radio-label">
                            <input type="radio" name="delivery_option" value="pickup" checked>
                            <span>Afhalen in atelier (gratis)</span>
                        </label>
                        <label class="gcs-radio-label">
                            <input type="radio" name="delivery_option" value="shipping">
                            <span>Verzenden per post (+€2.95)</span>
                        </label>
                    </div>
                </div>
                
                <!-- Pickup Details (conditional) -->
                <div id="gcs-pickup-details" class="gcs-conditional-section">
                    <h3>Afhaalgegevens</h3>
                    
                    <div class="gcs-form-group">
                        <label for="pickup_day">Gewenste afhaaldag *</label>
                        <input type="date" id="pickup_day" name="pickup_day">
                    </div>
                    
                    <div class="gcs-form-group">
                        <label for="pickup_time">Gewenste afhaaltijd *</label>
                        <select id="pickup_time" name="pickup_time">
                            <option value="">Selecteer een tijd</option>
                            <option value="10:00-12:00">10:00 - 12:00</option>
                            <option value="12:00-14:00">12:00 - 14:00</option>
                            <option value="14:00-16:00">14:00 - 16:00</option>
                            <option value="16:00-18:00">16:00 - 18:00</option>
                        </select>
                    </div>
                </div>
                
                <!-- Gift Details -->
                <div class="gcs-form-section">
                    <h3>Cadeaugegevens</h3>
                    
                    <div class="gcs-form-group">
                        <label for="gift_for">Voor wie is het cadeau? *</label>
                        <input type="text" id="gift_for" name="gift_for" required>
                    </div>
                    
                    <div class="gcs-form-group">
                        <label for="gift_from">Van wie is het cadeau? *</label>
                        <input type="text" id="gift_from" name="gift_from" required>
                    </div>
                    
                    <div class="gcs-form-group">
                        <label for="message">Persoonlijke boodschap (optioneel)</label>
                        <textarea id="message" name="message" rows="4" 
                                  placeholder="Voeg een persoonlijke boodschap toe..."></textarea>
                    </div>
                </div>
                
                <!-- Customer Details -->
                <div class="gcs-form-section">
                    <h3>Jouw gegevens</h3>
                    
                    <div class="gcs-form-group">
                        <label for="customer_name">Naam *</label>
                        <input type="text" id="customer_name" name="customer_name" required>
                    </div>
                    
                    <div class="gcs-form-group">
                        <label for="customer_email">E-mail *</label>
                        <input type="email" id="customer_email" name="customer_email" required>
                    </div>
                    
                    <div class="gcs-form-group">
                        <label for="customer_phone">Telefoon *</label>
                        <input type="tel" id="customer_phone" name="customer_phone" required>
                    </div>
                </div>
                
                <!-- Company Details (optional) -->
                <div class="gcs-form-section">
                    <h3>Bedrijfsgegevens (optioneel)</h3>
                    
                    <div class="gcs-form-group">
                        <label for="company_name">Bedrijfsnaam</label>
                        <input type="text" id="company_name" name="company_name">
                    </div>
                    
                    <div class="gcs-form-group">
                        <label for="company_vat">BTW-nummer</label>
                        <input type="text" id="company_vat" name="company_vat">
                    </div>
                </div>
                
                <!-- Total Price -->
                <div class="gcs-total-section">
                    <div class="gcs-total-row">
                        <span>Cadeaubon bedrag:</span>
                        <span id="gcs-card-amount">€0.00</span>
                    </div>
                    <div class="gcs-total-row">
                        <span>Verzendkosten:</span>
                        <span id="gcs-shipping-cost">€0.00</span>
                    </div>
                    <div class="gcs-total-row gcs-total-final">
                        <strong>Totaal:</strong>
                        <strong id="gcs-total-price">€0.00</strong>
                    </div>
                </div>
                
                <!-- Submit Button -->
                <div class="gcs-form-group">
                    <button type="submit" class="gcs-submit-btn">
                        Bestelling plaatsen
                    </button>
                </div>
            </form>
        </div>
        
        <?php
        return ob_get_clean();
    }
    
    public function handle_submission() {
        if (!isset($_POST['gcs_action']) || $_POST['gcs_action'] !== 'submit_order') {
            return;
        }
        
        if (!isset($_POST['gcs_nonce']) || !wp_verify_nonce($_POST['gcs_nonce'], 'gcs_submit_form')) {
            wp_die('Security check failed');
        }
        
        // Sanitize and validate data
        $data = array(
            'gift_card_id' => intval($_POST['gift_card_id']),
            'price' => floatval($_POST['price']),
            'delivery_option' => sanitize_text_field($_POST['delivery_option']),
            'pickup_day' => sanitize_text_field($_POST['pickup_day'] ?? ''),
            'pickup_time' => sanitize_text_field($_POST['pickup_time'] ?? ''),
            'gift_for' => sanitize_text_field($_POST['gift_for']),
            'gift_from' => sanitize_text_field($_POST['gift_from']),
            'customer_name' => sanitize_text_field($_POST['customer_name']),
            'customer_email' => sanitize_email($_POST['customer_email']),
            'customer_phone' => sanitize_text_field($_POST['customer_phone']),
            'company_name' => sanitize_text_field($_POST['company_name'] ?? ''),
            'company_vat' => sanitize_text_field($_POST['company_vat'] ?? ''),
            'message' => sanitize_textarea_field($_POST['message'] ?? ''),
        );
        
        // Calculate total price
        $shipping_cost = ($data['delivery_option'] === 'shipping') ? 2.95 : 0;
        $data['total_price'] = $data['price'] + $shipping_cost;
        
        // Save to database
        global $wpdb;
        $table_name = $wpdb->prefix . 'gift_card_orders';
        
        $inserted = $wpdb->insert(
            $table_name,
            $data,
            array('%d', '%f', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f')
        );
        
        if ($inserted) {
            $order_id = $wpdb->insert_id;
            
            // Send email notification
            $this->send_order_email($order_id, $data);
            
            // Redirect to thank you page
            wp_redirect(add_query_arg('order_success', $order_id, get_permalink($data['gift_card_id'])));
            exit;
        }
    }
    
    private function send_order_email($order_id, $data) {
        $subject = 'New Gift Card Order #' . $order_id;
        $message = "New gift card order received:\n\n";
        $message .= "Order ID: " . $order_id . "\n";
        $message .= "Amount: €" . number_format($data['price'], 2) . "\n";
        $message .= "Customer: " . $data['customer_name'] . "\n";
        $message .= "Email: " . $data['customer_email'] . "\n";
        
        wp_mail(get_option('admin_email'), $subject, $message);
    }
}